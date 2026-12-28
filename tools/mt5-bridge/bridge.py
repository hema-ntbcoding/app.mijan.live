#!/usr/bin/env python3
"""Local MetaTrader 5 bridge for the Mijan trading platform.

Exposes the Exness MT5 terminal (official MetaTrader5 Python package) over a tiny
localhost JSON API that Laravel's ExnessProvider talks to:

    GET /health
    GET /reconnect
    GET /symbols?pattern=*XAU*
    GET /symbols/<name>
    GET /quote?symbol=XAUUSDm
    GET /rates?symbol=XAUUSDm&timeframe=1m&from=<unix>&to=<unix>&count=5000
    GET /ticks?symbol=XAUUSDm&from_msc=<ms>&to_msc=<ms>

Environment:
    MT5_TERMINAL_PATH   terminal64.exe of the logged-in terminal (default: Program Files\\MetaTrader 5)
    MT5_BRIDGE_HOST     default 127.0.0.1
    MT5_BRIDGE_PORT     default 8765
    MT5_BRIDGE_TOKEN    optional shared secret (sent by Laravel as X-Bridge-Token)
"""
from __future__ import annotations

import datetime as dt
import json
import os
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

import MetaTrader5 as mt5

TERMINAL_PATH = os.environ.get("MT5_TERMINAL_PATH", r"C:\Program Files\MetaTrader 5\terminal64.exe")
HOST = os.environ.get("MT5_BRIDGE_HOST", "127.0.0.1")
PORT = int(os.environ.get("MT5_BRIDGE_PORT", "8765"))
TOKEN = os.environ.get("MT5_BRIDGE_TOKEN", "").strip()
MAX_COUNT = 50000
DEFAULT_COUNT = 5000
TICK_WAIT_SECONDS = 2.5

TIMEFRAMES = {
    "1m": mt5.TIMEFRAME_M1,
    "3m": mt5.TIMEFRAME_M3,
    "5m": mt5.TIMEFRAME_M5,
    "15m": mt5.TIMEFRAME_M15,
    "30m": mt5.TIMEFRAME_M30,
    "1h": mt5.TIMEFRAME_H1,
    "2h": mt5.TIMEFRAME_H2,
    "4h": mt5.TIMEFRAME_H4,
    "6h": mt5.TIMEFRAME_H6,
    "8h": mt5.TIMEFRAME_H8,
    "12h": mt5.TIMEFRAME_H12,
    "1D": mt5.TIMEFRAME_D1,
    "1W": mt5.TIMEFRAME_W1,
}

# The MetaTrader5 package is not thread-safe — every terminal call goes through this lock.
LOCK = threading.Lock()


class BridgeError(Exception):
    def __init__(self, status: int, message: str):
        super().__init__(message)
        self.status = status
        self.message = message


def local_naive(timestamp: int) -> dt.datetime:
    """The MetaTrader5 package reads naive datetimes as local wall-clock time, so hand it local time for an exact epoch."""
    return dt.datetime.fromtimestamp(int(timestamp))


def timeframe_seconds(token: str) -> int:
    unit = token[-1]
    amount = int(token[:-1]) if unit in ("m", "h") else (1 if unit == "D" else 1)

    if unit == "m":
        return amount * 60

    if unit == "h":
        return amount * 3600

    if unit == "D":
        return 86400

    return 7 * 86400


def ensure_terminal():
    info = mt5.terminal_info()

    if info is not None and info.connected:
        return info

    if info is not None:
        mt5.shutdown()

    if not mt5.initialize(path=TERMINAL_PATH, timeout=20000):
        raise BridgeError(502, f"MT5 terminal disconnected and reconnect failed: {mt5.last_error()}")

    info = mt5.terminal_info()

    if info is None or not info.connected:
        raise BridgeError(502, "MT5 terminal is not connected")

    return info


def terminal_payload() -> dict:
    info = ensure_terminal()
    account = mt5.account_info()

    return {
        "terminal": {
            "name": info.name,
            "company": info.company,
            "path": info.path,
            "connected": bool(info.connected),
            "build": info.build,
        },
        "account": {
            "login": account.login,
            "server": account.server,
            "company": account.company,
            "currency": account.currency,
            "leverage": account.leverage,
            "type": "demo" if account.trade_mode == 0 else "live",
        } if account else None,
        "server_time": dt.datetime.now(dt.UTC).strftime("%Y-%m-%d %H:%M:%S"),
    }


def symbol_payload(symbol) -> dict:
    return {
        "name": symbol.name,
        "description": symbol.description,
        "path": symbol.path,
        "digits": symbol.digits,
        "point": symbol.point,
        "spread": symbol.spread,
        "contract_size": symbol.trade_contract_size,
        "tick_size": symbol.trade_tick_size,
        "base_currency": symbol.currency_base,
        "quote_currency": symbol.currency_profit,
        "visible": bool(symbol.visible),
    }


def ensure_symbol(name: str):
    if not name:
        raise BridgeError(400, "Missing symbol")

    # Market endpoints must self-heal too: when the MT5 terminal has exited, mt5.symbol_info()
    # returns None, which previously surfaced as a misleading 404 "Unknown broker symbol".
    ensure_terminal()
    info = mt5.symbol_info(name)

    if info is None:
        raise BridgeError(404, f"Unknown broker symbol [{name}]")

    if not info.visible:
        if not mt5.symbol_select(name, True):
            raise BridgeError(502, f"symbol_select failed for [{name}]: {mt5.last_error()}")

        info = mt5.symbol_info(name)

    return info


def api_health(_params: dict) -> dict:
    return {"ok": True, **terminal_payload()}


def api_reconnect(_params: dict) -> dict:
    info = mt5.terminal_info()

    if info is not None:
        mt5.shutdown()

    return {"ok": True, **terminal_payload()}


def api_symbols(params: dict) -> dict:
    ensure_terminal()
    pattern = params.get("pattern") or "*"
    symbols = mt5.symbols_get(pattern)

    if symbols is None:
        raise BridgeError(502, f"symbols_get failed: {mt5.last_error()}")

    return {"ok": True, "count": len(symbols), "symbols": [symbol_payload(s) for s in symbols]}


def api_symbol(_params: dict, name: str) -> dict:
    return {"ok": True, "symbol": symbol_payload(ensure_symbol(name))}


def api_quote(params: dict) -> dict:
    name = params.get("symbol") or ""
    info = ensure_symbol(name)
    tick = mt5.symbol_info_tick(name)
    deadline = time.monotonic() + TICK_WAIT_SECONDS

    while (tick is None or tick.time == 0) and time.monotonic() < deadline:
        time.sleep(0.1)
        tick = mt5.symbol_info_tick(name)

    if tick is None or tick.time == 0:
        raise BridgeError(502, f"No tick received yet for [{name}] (market closed or symbol not subscribed)")

    return {
        "ok": True,
        "symbol": name,
        "bid": float(tick.bid),
        "ask": float(tick.ask),
        "last": float(tick.last),
        "time": int(tick.time),
        "time_msc": int(tick.time_msc),
        "spread_points": int(info.spread),
        "digits": int(info.digits),
        "point": float(info.point),
    }


def api_rates(params: dict) -> dict:
    name = params.get("symbol") or ""
    token = params.get("timeframe") or "1m"

    if token not in TIMEFRAMES:
        raise BridgeError(400, f"Unsupported timeframe [{token}]")

    try:
        from_ts = int(params["from"])
    except (KeyError, TypeError, ValueError):
        raise BridgeError(400, "Missing or invalid 'from' (unix seconds)")

    to_ts = None

    if params.get("to") not in (None, ""):
        try:
            to_ts = int(params["to"])
        except (TypeError, ValueError):
            raise BridgeError(400, "Invalid 'to' (unix seconds)")

    try:
        count = int(params.get("count") or DEFAULT_COUNT)
    except (TypeError, ValueError):
        raise BridgeError(400, "Invalid 'count'")

    count = max(1, min(count, MAX_COUNT))
    end_ts = to_ts if to_ts is not None else int(time.time())
    timeframe = TIMEFRAMES[token]
    span = count * timeframe_seconds(token)
    ensure_symbol(name)

    rows = []
    cursor = from_ts

    # MT5's copy_rates_from walks backwards from a date, so read forward with copy_rates_range
    # in windows and skip market-closed gaps until `count` bars are collected or `to` is reached.
    while cursor <= end_ts and len(rows) < count:
        window_end = min(end_ts, cursor + span)
        rates = mt5.copy_rates_range(name, timeframe, local_naive(cursor), local_naive(window_end))

        if rates is None:
            raise BridgeError(502, f"copy_rates_range failed for [{name}]: {mt5.last_error()}")

        for rate in rates:
            opened = int(rate["time"])

            if opened < cursor or opened > end_ts:
                continue

            rows.append({
                "time": opened,
                "open": float(rate["open"]),
                "high": float(rate["high"]),
                "low": float(rate["low"]),
                "close": float(rate["close"]),
                "tick_volume": int(rate["tick_volume"]),
                "spread": int(rate["spread"]),
                "real_volume": int(rate["real_volume"]),
            })

            if len(rows) >= count:
                break

        cursor = window_end + 1

    return {"ok": True, "symbol": name, "timeframe": token, "count": len(rows), "rates": rows}


def api_ticks(params: dict) -> dict:
    name = params.get("symbol") or ""

    try:
        from_msc = int(params["from_msc"])
    except (KeyError, TypeError, ValueError):
        raise BridgeError(400, "Missing or invalid 'from_msc' (unix milliseconds)")

    try:
        to_msc = int(params.get("to_msc") or int(time.time() * 1000))
    except (TypeError, ValueError):
        raise BridgeError(400, "Invalid 'to_msc' (unix milliseconds)")

    if from_msc < 0 or to_msc <= from_msc:
        raise BridgeError(400, "Tick range must satisfy 0 <= from_msc < to_msc")

    ensure_symbol(name)
    # Pad the range by a second and filter strictly by time_msc afterwards so boundary ticks are not lost.
    start = local_naive(int(from_msc // 1000) - 1)
    end = local_naive(int(to_msc // 1000) + 2)
    ticks = mt5.copy_ticks_range(name, start, end, mt5.COPY_TICKS_ALL)

    if ticks is None:
        raise BridgeError(502, f"copy_ticks_range failed for [{name}]: {mt5.last_error()}")

    rows = []

    for tick in ticks:
        time_msc = int(tick["time_msc"])

        if time_msc < from_msc or time_msc > to_msc:
            continue

        rows.append([
            time_msc,
            float(tick["bid"]),
            float(tick["ask"]),
            float(tick["last"]),
            int(tick["volume"]),
            int(tick["flags"]),
            float(tick["volume_real"]),
        ])

    return {
        "ok": True,
        "symbol": name,
        "from_msc": from_msc,
        "to_msc": to_msc,
        "count": len(rows),
        "ticks": rows,
    }


class Handler(BaseHTTPRequestHandler):
    server_version = "MijanMT5Bridge/1.0"

    def do_GET(self):  # noqa: N802 (http.server API)
        parsed = urlparse(self.path)
        params = {key: values[-1] for key, values in parse_qs(parsed.query).items()}
        path = parsed.path.rstrip("/") or "/"

        try:
            if TOKEN and not self._authorized(params):
                raise BridgeError(401, "Invalid bridge token")

            with LOCK:
                if path == "/health":
                    payload = api_health(params)
                elif path == "/reconnect":
                    payload = api_reconnect(params)
                elif path == "/symbols":
                    payload = api_symbols(params)
                elif path.startswith("/symbols/"):
                    payload = api_symbol(params, path[len("/symbols/"):])
                elif path == "/quote":
                    payload = api_quote(params)
                elif path == "/rates":
                    payload = api_rates(params)
                elif path == "/ticks":
                    payload = api_ticks(params)
                else:
                    raise BridgeError(404, f"Unknown endpoint [{path}]")

            self._respond(200, payload)
        except BridgeError as error:
            self._respond(error.status, {"ok": False, "error": error.message})
        except Exception as error:  # keep the bridge alive on unexpected failures
            self._respond(500, {"ok": False, "error": f"{type(error).__name__}: {error}"})

    def _authorized(self, params: dict) -> bool:
        return params.get("token") == TOKEN or self.headers.get("X-Bridge-Token") == TOKEN

    def _respond(self, status: int, payload: dict) -> None:
        body = json.dumps(payload, separators=(",", ":")).encode("utf-8")

        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, fmt, *args):
        if os.environ.get("MT5_BRIDGE_VERBOSE"):
            super().log_message(fmt, *args)


class BridgeServer(ThreadingHTTPServer):
    daemon_threads = True
    allow_reuse_address = True
    # Several tick collectors (one per symbol) poll concurrently every 250ms — keep a deep
    # accept backlog so Windows never refuses a connection while the MT5 lock is busy.
    request_queue_size = 128


def main() -> int:
    with LOCK:
        try:
            info = ensure_terminal()
            account = mt5.account_info()
        except BridgeError as error:
            print(f"[mt5-bridge] startup failed: {error.message}", flush=True)
            return 1

    account_text = f"{account.login}@{account.server}" if account else "not logged in"
    print(f"[mt5-bridge] connected to {info.name} ({info.path}) - account {account_text}", flush=True)
    print(f"[mt5-bridge] listening on http://{HOST}:{PORT}", flush=True)

    server = BridgeServer((HOST, PORT), Handler)

    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
