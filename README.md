# app.mijan.live

Mijan — Trading Platform

We are starting the development of **app.mijan.live**, a trading-related web platform.

## Status

- Project setup started: 24 December 2026
- Current stage: Auth + Admin/Trader panels + Market data foundation (Step 1) — Laravel 13, Livewire 4, Tailwind CSS 4, Alpine.js, MySQL 8

## Roles & panels

| Role | Panel | Routes |
|---|---|---|
| `admin` | Admin Console | `/admin/dashboard`, `/admin/traders` |
| `trader` | Trader Console | `/trader/dashboard` |

- `/` → redirects to login (guests) or the user's panel (authenticated)
- Admin can create / edit / block / suspend / soft-delete trader accounts, toggle login access, and impersonate (login as) a trader
- Both roles can update their profile and change password from the profile menu (header)
- Demo accounts (seeded): `admin@mijan.live` / `password`, `trader@mijan.live` / `password`

## Market data foundation (Step 1)

Multi-source data layer — a chart can be driven by **Exness**, **Binance**, a **custom generated dataset**, or the **local DB archive**:

| Table | Purpose |
|---|---|
| `data_sources` | Source registry — `exness` (broker), `binance` (exchange), `custom` (synthetic) |
| `symbols` | Instruments per source with precision / contract metadata (seeded: `XAUUSD` @ Exness, `BTCUSDT` & `ETHUSDT` @ Binance; `ExnessSymbolSeeder` adds the real Exness catalog — `XAUUSD`, `EURUSD`, `GBPUSD`, `USDJPY`, `XAGUSD`, `BTCUSD`, `ETHUSD` @ Exness) |
| `market_candles` | Bid OHLC + ask OHLC + spread (points & price) + tick/real volume, unique per symbol + timeframe + UTC time |
| `data_sync_runs` | Resumable sync checkpoints for backfill / incremental / live ingestion |
| `market_quotes` | Latest bid/ask snapshot per symbol (overwritten by the live recorder) |
| `chart_datasets` + `chart_dataset_candles` | Synthetic datasets (any date range) for experiments & strategy testing |

- Standard timeframes and limits live in `config/market.php` (canonical base timeframe `1m`; custom timeframes are aggregated from it)
- Seed market metadata: `php artisan db:seed --class=MarketDataSeeder`

### Providers (Step 2)

- `App\Services\MarketData\MarketDataManager` resolves a driver per `data_sources.code` (mapped in `config/market.php` → `providers`)
- Contract: `App\Services\MarketData\Contracts\MarketDataProvider` → `fetchCandles()` (normalised `CandleData`) + `fetchQuote()` (`QuoteData` bid/ask)
- **Binance** — live public market data (klines + book ticker). No API key needed; optional `BINANCE_API_KEY` only lifts rate limits. Base URL override: `BINANCE_API_BASE_URL` (default `https://data-api.binance.vision`)
- **Exness** — **real live MT5 data** through the local MetaTrader 5 bridge (`ExnessProvider` → `http://127.0.0.1:8765`, see below). No API key needed — Exness has no public REST market-data API; its feed is the MT5 terminal
- Other provider env: `MARKET_HTTP_TIMEOUT`, `MARKET_HTTP_RETRIES`

### Exness MT5 bridge (real live data)

Exness data comes straight from the logged-in **Exness MetaTrader 5 terminal** on this Windows machine through the official `MetaTrader5` Python package, wrapped in a tiny localhost JSON API (`tools/mt5-bridge/bridge.py`) that `ExnessProvider` talks to.

| Piece | Detail |
|---|---|
| Terminal | `C:\Program Files\MetaTrader 5\terminal64.exe` (logged in to Exness — here trial `473228586 @ Exness-MT5Trial16`) — must stay running while collecting |
| Python | 3.12 (`%LOCALAPPDATA%\Programs\Python\Python312`) + `pip install MetaTrader5` (see `tools/mt5-bridge/requirements.txt`) |
| Start bridge | `tools\mt5-bridge\start-bridge.cmd` (or `python tools\mt5-bridge\bridge.py`) — prints `connected … · account …` then listens on `http://127.0.0.1:8765` |
| Env | `MT5_TERMINAL_PATH` (terminal exe override), `MT5_BRIDGE_HOST` / `MT5_BRIDGE_PORT` (default `127.0.0.1:8765`), `MT5_BRIDGE_TOKEN` (optional shared secret → sent as `X-Bridge-Token`, Laravel side `EXNESS_BRIDGE_TOKEN`) |
| Endpoints | `GET /health` (terminal + account) · `GET /symbols?pattern=*XAU*` · `GET /symbols/{name}` · `GET /quote?symbol=XAUUSDm` (bid/ask/time/spread) · `GET /rates?symbol=XAUUSDm&timeframe=1m&from=<unix>&to=<unix>&count=5000` |
| Candles | MT5 `copy_rates_range` read forward in windows (skips weekend/market-closed gaps until `count` bars or `to`), so `BackfillService` / `LiveRecorder` chunking works unchanged; `real_volume = 0` on CFDs falls back to MT5 **tick volume**; spread in points stored per candle |
| Symbols | `config('market.providers.exness.symbol_map')` maps platform codes to broker names (`XAUUSD → XAUUSDm`, `EURUSD → EURUSDm`, … — Exness Standard accounts suffix `m`). Broker time equals UTC (verified from live ticks), so the Exness catalog is seeded with `UTC` trading sessions |
| Seed catalog | `php artisan db:seed --class=ExnessSymbolSeeder` (7 symbols; updates `XAUUSD` sessions to UTC) |
| History + live | `php artisan market:backfill XAUUSD --from="<30 days ago UTC>" --to="<now UTC>"` (≈6s per symbol, 30k–43k 1m candles) then `php artisan market:collect --interval=5` — polls every configured symbol (Exness + Binance together) |

### Backfill (Step 3)

```powershell
php artisan market:backfill BTCUSDT --from="2026-12-22 21:00:00" --to="2026-12-23 21:00:00"
```

- Chunked (provider batches), **resumable** via `data_sync_runs.next_cursor`, **idempotent** upsert into `market_candles`
- Paused at a checkpoint? `php artisan market:backfill --run=<id>` (or `--queue` to run `BackfillCandlesJob`, which re-dispatches itself until the range completes)
- Other options: `--timeframe=1m`, `--max-chunks=N`

### Live recorder (Step 4)

```powershell
php artisan market:collect BTCUSDT ETHUSDT --once   # single cycle (cron / tests)
php artisan market:collect --interval=5             # continuous polling for all configured symbols
```

- Startup **catch-up**: fills candles missed while offline as an `incremental` run from the last final candle (cold start: bounded lookback)
- Each **poll**: refreshes recent candles (running candle stored with `is_final=false`, finalised when it closes) and overwrites the symbol's latest **bid/ask** quote in `market_quotes`
- Provider errors are reported per cycle without crashing the loop (`--once` exits non-zero when a cycle failed)
- Options: `--timeframe=1m`, `--interval=N`, `--max-polls=N`

### Timeframe aggregation (Step 5)

- `TimeframeAggregator::aggregate($symbol, $timeframe, $from, $to)` derives candles on demand from the stored `1m` base — e.g. `5m`, `4h`, `1D`, `7m`, `90m`, `2D`, `2W`, `2M`, `1Y`
- **Minutes / hours** → UTC epoch-aligned buckets · **Days / weeks** → aligned to the symbol's trading timezone (`trading_sessions.timezone`, e.g. `Europe/Athens` for XAUUSD; weeks start Monday) · **Months (`M`) / years (`Y`)** → calendar buckets in the symbol's timezone, anchored at 1970-01 (`calendarBucketStart`; e.g. `2M` → Jan–Feb, Mar–Apr …; `2Y` → 2026–2027), `nextBucketStart` rolls to the following month/year start
- Aggregates bid + ask OHLC, spread, tick/real volume, trades; `is_final` is true only when the bucket is fully covered by final base candles
- **Performance:** higher timeframes read the `1m` base rows through the raw query builder (no Eloquent hydration) and UTC-timezone instruments (Exness) bucket with plain epoch arithmetic — `1D`/`1W` over 30 days of real Exness candles load in ~0.9–1.0s (was ~6–7s)
- `App\Support\MarketData\Timeframe` parses standard + custom tokens (`7m`, `90m`, `2D`, `2W`, `2M`, `1Y`; aliases like `60m → 1h`, `24h → 1D`) — `m` = minute vs `M` = month is case-sensitive; custom limits: `max_minutes` 525600 (up to 52W / 365D), `max_months` 120, `max_years` 20. `ChartDataService::candles()` walks back calendar months/years for the request window (`windowStart`) and the instruments payload exposes `custom_timeframes.limits` for the picker

### Dataset engine (Step 6)

Synthetic "dummy" charts for experiments & testing — **any date range** (e.g. 1995), reproducible by seed:

- `DatasetGenerator::stream($spec)` — presets `random_walk · trend_up · trend_down · ranging · high_volatility · crash`; params `start_price`, `volatility`, `drift`, `reversion`, `spread_price` / `spread_points`, `volume_base`, `volume_jitter`, `tick_volume_base`, `tick_volume_jitter`; **events** `flash_crash · pump · gap_down · gap_up` (`at_candle` or `at_fraction`, `pct`, optional `revert`)
- `DatasetService::create()` / `generate()` / `createAndGenerate()` — stores `chart_datasets` + `chart_dataset_candles` (chunked upsert, status `pending → generating → ready/failed`, `last_error`)
- `GenerateDatasetJob` (queue) · CLI: `php artisan dataset:generate {id}`
- Candles carry bid + derived ask (`spread_price`), tick/real volume, trades — same shape as real market candles

### Chart workspace v1 (Step 7)

- **Data API (session auth):** `/chart/data/instruments` + `/chart/data/candles?instrument=symbol:{id}|dataset:{id}&timeframe=15m|7m|…&limit=300&before=<ts>`
  - `ChartDataService` resolves any instrument (live symbols or ready datasets), aggregates on the fly, embeds latest bid/ask quote for symbols, `before` cursor for lazy history, limit clamped to `market.candles.max_limit`
- **Chart engine:** `resources/js/chart/*` on **lightweight-charts v5** (candlestick + volume histogram, autoSize)
  - auto-init via `[data-chart-workspace]`, cleaned up + re-initialised on `livewire:navigated`
  - **instrument picker** — the toolbar trigger is now compact and shows **only the selected symbol** (`XAUUSD`) with a **search icon** in place of the old dropdown arrow (the source badge is removed), and clicking it opens the shared **`<x-popup>` drawer** (`name="chart-instrument-picker"`, `:drawer="true" :mobile-sheet="true"`, same drawer system as the timeframe picker — `resources/js/chart/instrument-picker.js` drives content/state only): right-side full-height drawer on desktop (`sm:w-80`, body scroll lock, search auto-focused after the slide-in settles) and draggable bottom sheet on phones (handle bar, blurred backdrop, swipe-down / backdrop click / X / Esc close). Inside: live filter over live symbols + custom datasets as you type — word-prefix on code/name/source, code substring like `usdt`; grouped results (**Live market data** / **Custom datasets**), selected check, header `Chart symbol · currently <selected>`, keyboard ↑ / ↓ / Enter / Esc (Escape returns focus to the trigger), Tab closes, empty-state message, 16px search input + taller touch rows on phones · **timeframe picker** — the old header `<select>` dropdown is gone; the toolbar now has a **Timeframe button** (`data-chart-timeframe-trigger`, current token like `15m` + chevron, opens with the same emerald active state as the OHLC button) that opens the shared **`<x-popup>` component** (`name="chart-timeframe-picker"`, `:drawer="true" :mobile-sheet="true"`, the same drawer system as Drawing properties — `resources/js/chart/timeframe-picker.js` only drives content/state, no custom popover/backdrop code): on desktop it slides in as a **right-side drawer** (`sm:w-80` full-height, no radius, blurred overlay via `$store.popup`) and on phones (≤639px) it automatically becomes a **draggable bottom-sheet drawer** — rounded-t-[32px], drag-handle bar, dark blurred backdrop, body scroll lock, hidden scrollbar, 16px inputs/selects — and its built-in touch handlers let you **pull/swipe the sheet down to close** (`translateY` follows the finger; releasing past 120px closes it; gesture ignored while the inner list is scrolled). Open/close goes through `Alpine.store('popup')` (`open` / `close` / `isOpen`), the picker listens for `popup-closed` to reset the trigger's `aria-expanded` / active state, and it also closes from backdrop click, the header X button, or Esc. The chart opens on **`1m` by default** (`market.chart.default_timeframe` / `MARKET_CHART_DEFAULT_TIMEFRAME`, fallback `1m` in config, API payload, Blade trigger + active preset and the JS workspace/picker). Inside: grouped preset buttons — **Minutes** `1m 2m 3m 5m 10m 15m 30m 45m` · **Hours** `1h 2h 3h 4h 6h 8h 12h` · **Days** `1D 2D 3D` · **Weeks** `1W 2W` (active token highlighted, click applies & closes) — plus **Your custom** saved chips (click to apply, `×` to remove) and a **Custom timeframe** builder: number input + unit dropdown **Minute / Hour / Day / Week / Month / Year** + **Set**. Validation mirrors the server limits (`chartConfig.custom_timeframes.limits`: Minute ≤ 9999, Hour ≤ 8760, Day ≤ 365, Week ≤ 52, Month ≤ 120, Year ≤ 20) with an inline error; aliases canonicalise to matching presets (`60 Minute → 1h`, `180 Minute → 3h`, `24 Hour → 1D`, `1440 Minute → 1D`). Every created custom timeframe is **saved in `localStorage` (`mijan:chart:custom-timeframes`, max 24, deduped)** and listed as a chip for one-tap reuse across reloads; a failed load reverts to the last valid timeframe. Calendar `M`/`Y` tokens work end-to-end (`1M` returns calendar-month candles, countdown uses real bucket length e.g. 31 days for December, `timeframeCloseAt` rolls to the next UTC month/year) · **volume toggle** — header icon shows/hides the volume histogram; when hidden the candles reclaim the bottom band (price-scale margin shrinks); state remembered in `localStorage` · **OHLC toggle** — the `OHLC` button in the header shows/hides the OHLC legend strip under the header (emerald active state, `aria-pressed`, remembered in `localStorage` `mijan:chart:legend`); when hidden the chart reclaims the row · no quote strip and **no header price chip** — the toolbar only holds chart controls (live price stays on the ASK/BID lines + axis tags, and the candle close in the OHLC strip; the candle-close countdown lives on the chart next to the lines, see Step 8) · lazy history on scroll-left · light/dark theme sync · fullscreen (Fullscreen API + expanded fallback) · fully responsive down to **300px** and across phone / tablet / landscape-phone heights (no horizontal overflow at any width; the header toolbar (`data-chart-toolbar`) is a single-row strip (`data-chart-toolbar-scroll`, scrollbar hidden) that scrolls horizontally on narrow screens with **prev / next arrow buttons** (`data-chart-toolbar-prev` / `data-chart-toolbar-next`) that step **one control at a time** (`data-chart-toolbar-item` — arrows appear only while the strip actually overflows and disable at either end; the instrument picker panel is `position: fixed` under its trigger and follows toolbar/page scroll/resize so it is never clipped by the strip), legend bar typography is fluid ≤480px (single line from 300px up), drawing hint lifts above the bottom-right view controls ≤560px; workspace fits landscape phones with no outer scroll — min height 220px + app-frame floor 300px; the picker list caps itself to the space left inside the workspace on short viewports; touch devices get 16px search / custom-TF-unit / text-note fields so iOS Safari never focus-zooms)
- **Pages:** `/trader/chart` and `/admin/chart` (sidebar → Chart)

### Live updates, countdown & legend (Step 8)

- **OHLC legend strip** — a slim dedicated row (`[data-chart-legend]`, `chart-legend-bar`) sits **directly under the header toolbar** (between the toolbar border and the chart canvas, full width — no longer an overlay on the candles): `O · H · L · C` + absolute and % change vs previous close; **volume is not shown in the legend** (the histogram has its own toolbar toggle). It follows the crosshair candle and falls back to the latest candle when the pointer leaves the chart (change vs open for the first candle); toggling the header **OHLC** button hides the row and the chart immediately reclaims that height. **Always one line** from 300px phones to desktop: desktop keeps the `·` separators at 10px; on phones (≤480px) the separator dots are hidden and the type/gap scale fluidly with the viewport (`font-size: clamp(8.5px, 2.8vw, 10px)`, `gap: clamp(3px, 1.1vw, 8px)`) so all five values stay on a single line with spare room even at 300px (verified XAUUSD, EURUSD, BTC 300→975px, no clipping, no horizontal page overflow). The old bottom-right date/time (timezone) chip was removed — candle time stays readable on the time axis and its crosshair label
- **Candle close countdown + live spread — compact two-line card** — `QuoteLayer.drawQuotePill()` paints one small card (~54×28px, roughly half the old ~90px horizontal footprint) right between the ASK/BID lines: the **progress ring** sits on the left, vertically centred between the two stacked values on its right — **time left on top** (`mm:ss`, or `h:mm:ss` for ≥1h timeframes; `00:00` at zero so the card width stays stable through rollover and the reserved candle gap never jumps) and the **live spread price below** (formatted with the symbol's digits, points suffix dropped). The ring fills as the candle progresses (fraction = `1 − seconds/total`, `total` = timeframe minutes; `RING_RADIUS = 5`). Stacking the timer above the spread cuts the width the card blocks over the chart while keeping both values readable together. The card rides the midpoint of the two lines so it moves up/down with price, is clamped inside the pane and stays right-aligned near the axis. Updated every 250ms via `QuoteLayer.redraw()`; in the last **10 seconds the whole card turns amber/orange** (`URGENT_SECONDS`) and the countdown forces a refresh once the bucket expires; hidden for datasets (no quote → no lines → no card). Without a countdown (transient state) only the spread is shown in a slim single-line card
- **Live polling** — for live symbols the workspace re-fetches the latest candles (`limit=2`) in the background; interval scales with the timeframe (1m → 5s, 5m → 8s, 15m → 10s, 1h → 15s, 4h → 20s, ≥1D → 30s). The running candle is updated in place, a newly opened bucket is appended (auto-shifted when Auto mode is following, otherwise the visible range is preserved) and polls pause while the tab is hidden or a request is in flight
- **Bid/ask lines + live spread** — the latest quote shows as **thin green (ASK) and red (BID) dotted lines running right across the chart**, painted by **`QuoteLayer`** (`resources/js/chart/quote-layer.js`, a series primitive reading `series.priceToCoordinate()` every frame — so they follow zoom, pan, resize and Free mode). Native price lines only carry the **coloured price tags on the price scale (just the number — no ASK/BID words, `title: ''`, `lineVisible: false`)**, updated in place via `applyOptions` so tags glide instead of flicker; the series' own grey last-price line **and its last-value axis tag are hidden while quote lines are on** (`priceLineVisible: false`, `lastValueVisible: false` — the scale shows exactly **two** price labels: green ask + red bid) and both come back for datasets (no quote → no lines). Dots are deliberately light (`DOT_WIDTH = 1.35`, dash `[0.1, 4.2]`, round caps). When the spread is narrower than a dot (e.g. gold 0.20) the two lines fan out to a **5px gap** around their true midpoint so both stay readable; otherwise they sit on their exact prices. The **live spread** is shown in the compact countdown pill between the two lines (`0.200`), so the trader always sees the current spread before taking a trade
- **View controls** — a compact floating group at the bottom-right of the chart (above the time axis, kept clear of the price/time axes by `updateTimezonePosition()`) holding two elements: **Jump to latest** and a single **Auto ⇄ Free toggle switch**:
  - **Jump to latest + live gap keeping** (arrow-to-line icon) — appears whenever the latest candle is not in its proper view: scrolled out of view **or** pushed too close to / under the floating countdown-spread card. `requiredRightBars()` converts the card footprint (`QUOTE_PILL_EDGE = 8` + `QuoteLayer.pillWidth()` + `QUOTE_CARD_GAP = 28`) into bars using the same `width / (to − from)` spacing convention as `latestVisibleRange()`, and `isAtRightEdge()` requires `range.to >= len − 1 + requiredRightBars()` (no off-by-one tolerance drift). One click glides back via the 220ms eased `animateVisibleRange()` to `latestVisibleRange()`, which **keeps the current zoom / bar spacing** (current visible slot count, clamped to `minBarSpacing`) and reserves exactly those bars on the right — so the newest candle lands **left of the timer/spread card with the same ~28–30px gap** at every zoom / viewport. **While Auto-follow is on** (Auto mode and the user has not scrolled back — tracked by `scrolledBack`, never by the momentarily changing card width), every new live candle re-anchors the range with `to = latestIndex + requiredRightBars` while preserving the zoom span, so the latest candle stays at the same screen position and the gap **never shrinks as candles keep forming**; `ensureFollowingGap()` additionally restores the gap if the quote card widens mid-candle (spread/timer digits), but leaves a user who scrolled left alone (jump button stays available). The countdown shows `00:00` at zero so the card width stays stable through the rollover. The same `latestVisibleRange()` drives the initial `focusRecent()` — the visible slot count is now **responsive to the chart width** via `defaultFocusSlots()` (`round(timeScaleWidth / DEFAULT_BAR_SPACING)` with `DEFAULT_BAR_SPACING = 10` px, clamped to `MIN_FOCUS_BARS = 12` … `DEFAULT_FOCUS_BARS = 140`), then the right-side placeholder bars are added for the quote card (`latestRightBars()`); so every fresh load / refresh / timeframe-instrument switch opens with comfortably wide candles (~10px bar spacing) at any viewport instead of a fixed 140 bars that looked squished on phones — e.g. 300px → ~14 candles, 390px → ~23, 768px → ~60, 1280px → ~85 — while `jumpToLatest()` still keeps the user's current zoom (5 default bars when there is no quote card, e.g. datasets). Cancelled by any wheel / pointer-down on the chart. Available in both modes
  - **Auto / Free switch** (`role="switch"`, `aria-checked` true = Auto, remembered in `localStorage` `mijan:chart:view-mode`) — one iOS-style track with a sliding thumb: **Auto** (emerald, left) = price scale `autoScale` on + auto-follow (new candles shift the view by the appended bars so the chart stays pinned to the right edge; the library's own `shiftVisibleRangeOnNewBar` is disabled so the workspace owns this; manually scrolling back pauses following, returning to the right edge or clicking Jump resumes it). **Free** (amber, right) = `autoScale` off, vertical dragging enabled (`handleScroll.vertTouchDrag` + vertical mouse drag) and auto-follow off — move the chart up/down freely, stretch/compress the price scale by dragging the price axis, and the chart never moves on its own; switching back to Auto restores auto-fit instantly (and jumps to latest if scrolled back). Interaction is centralised in `applyInteractionOptions()` so drawing placement still locks panning correctly
  - Works with mouse + touch; on narrow screens (≤ ~390px) the bottom-centre **Edit** pill lifts itself above this group so nothing overlaps
- No backend changes in this step — polling reuses `/chart/data/candles`

### Drawing engine & tools (Step 9)

- **Personal drawings API (session auth):** `GET /chart/data/drawings?instrument=…`, `POST /chart/data/drawings`, `PUT/DELETE /chart/data/drawings/{id}` — stored per user + instrument (`symbol:{id}` | `dataset:{id}`) in `chart_drawings` (`DrawingService`, `ChartDrawingController`, `DrawingTool` enum)
  - Anchors are **data coordinates** (`{ time: unix seconds, price }`) — never pixels or bar indexes — so a drawing created on one timeframe stays glued to the same time/price on every timeframe and zoom level. `TimePriceMapper` maps timestamps to fractional bar indexes (interpolating between bars, extrapolating into the right offset) and calibrates pixels with the chart's own transform
  - `timeframe = null` → visible on **all timeframes**; a token (`15m`, `1h`, `7m` …) → visible **only on that timeframe** (toggle from the toolbar on the selected drawing)
  - Validation: per-tool anchor count, finite in-range prices/times, hex colors, line width 1–4, fill boolean, text 1–200 chars, position `amount` (0 < x ≤ 1e12) + `slMode` / `tpMode` ∈ `points|percent|amount`, brush ≤ 400 points, max 500 drawings per instrument (all tunable in `config/market.php` → `chart.drawings`)
- **Engine (`resources/js/chart/drawings/`):** `engine.js` (state machine, undo/redo, persistence), `layer.js` (lightweight-charts v5 **series primitive** — the chart repaints the scene itself every frame, so drawings never lag behind candles while panning/zooming), `painter.js` (canvas rendering), `mapper.js` (time/price ⇄ pixel), `geometry.js` (hit testing), `tools.js` (tool registry)
- **11 tools:** trend line · horizontal line (price tag) · vertical line (time tag) · price range / measure (Δ price, %, bars, duration) · long & short position (entry → target → stop zones + Target / Stop / Open P&L / Qty / Risk-Reward pills) · fib retracement (0 · .236 · .382 · .5 · .618 · .786 · 1) · rectangle · ellipse · brush (smoothed freehand) · text note (inline editor, double-click to edit)
- **Interaction:** click-click or press-drag placement · click to select (handles) · drag handles to resize · drag body to move · `Delete`/`Backspace` deletes the selected drawing · dock **trash button** (`deleteAll()`) removes **every** drawing on the instrument in one click — enabled whenever any drawing exists and its tooltip shows the count (`Remove all drawings (10) — Ctrl+Z to undo`), one undoable step that restores them all, also covers drawings whose save was still in flight, toast confirms `N drawings removed · Ctrl+Z to undo` · right-click / `Esc` to cancel a draft or tool · `Ctrl+Z` / `Ctrl+Shift+Z` / `Ctrl+Y` undo-redo (last 60 actions) · optimistic UI with server persistence + error toast · chart pan/zoom is paused only while placing/dragging · works in fullscreen and light/dark themes
- **Keyboard shortcuts (hold `Space` + key, plots at the mouse cursor)** — `Space+B` long position · `Space+S` short position · `Space+H` horizontal line · `Space+V` vertical line · `Space+R` rectangle · `Space+T` text note (opens the inline editor at the cursor) · plus `Space+L` trend line · `Space+F` fib retracement · `Space+E` ellipse · `Space+M` price range (`TOOL_SHORTCUTS` in `engine.js`, `placeToolAtCursor()`). The drawing is dropped right where the pointer is (pane centre when the cursor is outside the chart) with a sensible default size — positions get a 1:2 box, 2-point tools an up-right box — selected with handles + Edit pill, undoable with `Ctrl+Z`; near the right edge the box flips left. Ignored while typing in inputs; plain `Space` does nothing (page scroll / focused-button activation suppressed). Dock tooltips list each shortcut
- **Tools dock:** floating vertical toolbar on the chart's left side, centred (no dedicated toolbar row — that height stays with the chart) · collapses to a single toggle button that shows a **chevron-right (`>`)** icon (the expanded state shows chevron-left `<` to collapse) and parks at the **bottom-left corner above the time axis** (`.chart-draw-dock.is-collapsed`: `bottom: 2.125rem`, `left: 0.5rem`, Translate cleared — vertically aligned with the Auto / Free view controls on the bottom-right), so it never sits in the middle of the chart or blocks candles; state remembered in `localStorage` · scrolls when the tools don't fit the chart height with no visible scrollbar — a tiny chevron hints at more tools below/above (wheel over the dock never zooms the chart) · drawing hint slides right while the dock is open · collapsing exits the active tool
- Each instrument (live symbol or dataset) keeps its own drawing list; drawings reload with the chart on every visit

### Drawing properties (Step 10)

- **Properties panel via `x-popup`** — new `mobileSheet` prop on `x-popup` (with `:drawer="true"`): on desktop it opens as a **right-side drawer** (320px, full height); on mobile it slides up as a **bottom sheet** (rounded top, grab handle, swipe-down > 120px to close). Backdrop click / Done / ✕ close it, body scroll is locked while open
- **Opening:** selecting any drawing shows a floating **Edit** pill at the **bottom centre of the chart** — the same spot for every tool instead of following the drawing (`publishQuickEditAnchor` only signals "something is selected" → `positionQuickEdit` / `applyQuickEdit` / `placeQuickEdit`). It is horizontally centred in the chart wrapper, sits just above the time axis (`chart.timeScale().height() + 8px`), lifts itself above the Auto/Free view controls when the two would overlap on narrow screens (≤ ~390px), re-places itself on resize / time-axis height changes, works for all 11 tools incl. text notes, is hidden while the panel is open, and is dark-mode/touch styled — one click opens the properties panel, so the panel is reachable even when the tools dock is scrolled · dock also has a **Properties** button (enabled while a drawing is selected) · **double-click** any non-text drawing also opens it (double-click on a text note keeps inline editing) · panel closes automatically if the drawing is deleted or the selection is cleared, and resets when the instrument/timeframe changes
- **Controls (driven by the `TOOL_STYLE` capability map in `tools.js`):**
  - **Color** — 10-swatch palette (`COLOR_PALETTE`) + native custom colour picker + hex readout (any `#rrggbb`)
  - **Line width** — 1 · 2 · 3 · 4 chips (trend/vertical/horizontal lines, rectangle, ellipse, brush)
  - **Fill area** — on/off toggle for rectangle, ellipse and fib retracement (new `settings.fill` boolean, validated server-side; default on)
  - **Text notes** — note text (1–200 chars, empty input reverts) and **font size** slider (10–32px)
  - **Position & risk** (long / short position tools, `position.js`) — **Entry amount** (account-currency position value, default `1000`, ≤ 1e12), **Risk : Reward** live badge + **1:1 · 1:2 · 1:3 · 1:4 preset chips** (one click re-places TP from the current SL: `entry ± ratio × risk`), and editable **Stop loss** / **Take profit** levels in any unit — **Pts** (absolute price distance), **%** (of entry) or **Amt** (account amount at the entered position size). Each level shows a live hint `SL @ price · % · amount`; the active unit is saved in `settings.slMode` / `settings.tpMode`. Invalid / empty inputs (≤ 0, non-numeric) revert to the current value, amount edits re-derive the amount hints without moving the levels
  - **On-chart labels (TradingView-style pills)** — a **green Target pill** outside the target edge (`Target: 891.42 (1.919%) 89,142, Amount: 1,019.19, P&L: 19.19`), a **red Stop pill** outside the stop edge (`Stop: 594.28 (1.279%) 59,428, Amount: 987.21, P&L: -12.79`) and a centered **two-line info pill** anchored at the entry line (`Open P&L: 32.68, Qty: 0.02153` / `Risk/Reward Ratio: 1.5`, coloured by direction). Distances use instrument digits, `%` up to 3 decimals, ticks = `distance × 10^digits`, `Amount` = entry amount ± P&L, **Open P&L** uses the live last close (`env.lastPrice`), `Qty` = amount ÷ entry. **Zoom-aware typography** — pill font size follows the drawing's on-screen width (`Math.round(width / 26)`, clamped 8–13px) and paddings scale with it, so labels stay proportional while zooming in/out; the text detail level follows the available width too: **full** (Target/Stop with ticks + Amount + P&L, wrapped to fit the position width) → **compact** (`Target: 891.42 (1.919%)`, no ticks/amounts) → **tiny** (`891.42 (1.919%)`), and the info pill steps down from `Open P&L: …, Qty: … / Risk/Reward Ratio: …` to `Open P&L: … / R:R …`. Target & Stop pills always share the same detail level, and the measuring width never drops below `POSITION_MIN_TEXT_WIDTH` (66px) — so shrinking the box keeps the compact labels (info pill included) visible instead of dropping them; they may simply overhang the box. Layout: the **Target / Stop pills sit at their own ends** (outside the target / stop edge) and the **two-line info pill is pinned to the middle of the entry line** (horizontally centred on the box, vertically centred on the entry price line), never merged into one line, clamped inside the pane while staying clear of the floating tools dock (`paneInsetLeft()`); pills whose anchor edge is off-screen are skipped
  - **Price axis labels** — drawing price labels render as **native price-axis tags on the price scale itself, exactly like the ASK/BID markers**, so they no longer sit on top of the candles: `DrawingEngine.publishAxisLabels(env)` collects them on every paint frame (position **entry** slate `#475569`, **target** green `#0a9981`, **stop** red `#f23545` unless `settings.showAxisLabels` is off; every visible **horizontal line** in its drawing colour), skips labels that are off-pane or within 15px of a label already placed, and hands the list to the workspace (`queueDrawingAxisLabels` → rAF-deferred `applyDrawingAxisLabels`), which diffs it and syncs lightweight-charts price lines (`lineVisible: false`, `axisLabelVisible: true`, `axisLabelColor`, white text) — so tags follow drags / undo / zoom live. The previous in-pane right-edge tags (`drawTag`) were removed. Both label groups are per-drawing toggles in the properties panel → **Labels** section: **Chart labels** (`settings.showLabels`) and **Price axis labels** (`settings.showAxisLabels`), default on, validated server-side (`DrawingService::sanitizeSettings`), included in Reset and the coalesced properties undo
    - **Live progress fill (TradingView-style)** — the left part of a position box fills as price moves, so you can see at a glance how far the trade has travelled: `paintPositionProgress()` in `painter.js` draws a stronger-shaded band **between the entry line and the live last close** (`env.lastPrice`) — **green** when price is on the profit side (long above entry / short below entry) heading toward **target**, **red** when it is on the loss side heading toward **stop** — while the rest of the zone stays light. The band is clamped at the zone edges, so once price reaches or overshoots target / stop the whole box fills; a long and a short mirror each other automatically (`direction = ±1`). Fill alpha `0.30` light / `0.34` dark over the base zone fill (`0.16`). It is recomputed on every paint, so it follows live candle polls, drags, coordinate edits, undo and zoom without any new setting
  - **One box while resizing** — a position has a single left edge (entry column) and a single shared right edge (target + stop column). Dragging the target or stop handle horizontally moves that whole edge (`DrawingEngine.constrainPositionDrag`), editing Target/Stop **time** in the panel keeps both in sync (`applySelectedPoint`), and the painter draws profit zone, loss zone and entry line across the same left/right columns — so the shape always stays one aligned box instead of splitting into pieces. Boxes saved before this fix are healed on load (`normalizeDrawing` aligns target & stop times)
  - Tools with nothing stylable (price range) show a short "no style options" note instead of empty controls · **Reset** restores the tool defaults (text content is kept; position tools also reset amount `1000` and both units to `%`)
  - **Coordinates** (`TOOL_COORDS` in `tools.js`) — every tool with meaningful anchors gets numeric **Price** + **Time (UTC)** fields per point: two-point tools → Point 1 / Point 2, long & short positions → Entry / Target / Stop, text note → Position; horizontal line edits **price only**, vertical line **time only**, brush has none. Editing a field moves the anchor live (position R:R, fib levels, measure ranges, levels all recompute), invalid / empty values revert to the current value, time is minute-precision UTC — persisted through the same PUT and folded into the same coalesced undo action as style tweaks
- **Engine:** `previewSelectedSettings()` (slider / colour picker drag → repaint only), `applySelectedSettings()` (optimistic update + `PUT /chart/data/drawings/{id}`), `commitSelectedSettings()` (flush a pending preview on close) and `resetSelectedSettings()`. Consecutive tweaks on the same drawing collapse into **one undo action** (`coalesce: 'settings'`), so a single `Ctrl+Z` reverts the whole properties session; undo/redo re-sync the open panel live
- Works in light/dark themes, fullscreen and touch (16px note field on coarse pointers prevents iOS focus-zoom)

## Stack

- **Backend:** Laravel 13 (PHP 8.6) + Livewire 4
- **Frontend:** Tailwind CSS 4, Alpine.js 3 (Livewire bundled), Vite 8
- **Database:** MySQL 8 (`utf8mb4_unicode_ci`)
- **Charts / UI libs:** lightweight-charts, flatpickr, dayjs, html2canvas-pro, jspdf
- **Icons:** blade-heroicons (`<x-heroicon-* />`)
- **Brand mark:** bot logo in `<x-brand-logo />` (inline SVG); PWA icons, `favicon.ico` and `favicon.png` are generated from the same geometry via `npm run icons`
- **Testing:** PHPUnit 13
- **Code style:** Laravel Pint

## Local setup

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
```

## Run (dev)

```powershell
php artisan serve --host=127.0.0.1 --port=8010
npm run dev
```

## Troubleshooting

- Layout / component changes not showing after pulling or copying views? Run `php artisan view:clear` — Blade serves cached compiled views until cleared (stale views can break the responsive shell).
