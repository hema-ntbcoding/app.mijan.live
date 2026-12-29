<?php

use App\Services\MarketData\Providers\BinanceProvider;
use App\Services\MarketData\Providers\ExnessProvider;
use App\Services\MarketData\Providers\FyersProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | Standard Chart Timeframes (minutes)
    |--------------------------------------------------------------------------
    | Custom timeframes (e.g. 7m, 90m, 3D) are parsed at runtime and aggregated
    | from the canonical base timeframe below.
    */
    'timeframes' => [
        '1m' => 1,
        '3m' => 3,
        '5m' => 5,
        '15m' => 15,
        '30m' => 30,
        '1h' => 60,
        '2h' => 120,
        '4h' => 240,
        '6h' => 360,
        '8h' => 480,
        '12h' => 720,
        '1D' => 1440,
        '3D' => 4320,
        '1W' => 10080,
    ],

    /*
    | Native second timeframes built from raw broker ticks (market_second_candles).
    */
    'second_timeframes' => [
        '1s' => 1,
        '2s' => 2,
        '3s' => 3,
        '4s' => 4,
        '5s' => 5,
        '10s' => 10,
        '12s' => 12,
        '15s' => 15,
        '20s' => 20,
        '30s' => 30,
        '45s' => 45,
    ],

    /*
    | Non-time candle builders derived from raw broker ticks (market_ticks).
    | Range presets are multipliers of an instrument-aware auto base range.
    */
    'candle_types' => [
        'replay_tick_tolerance_ms' => 2000,
        'ticks' => [
            'enabled' => true,
            'default' => 100,
            'presets' => [5, 10, 25, 50, 100, 250, 500, 1000, 2000],
            'min' => 5,
            'max' => 5000,
        ],
        'range' => [
            'enabled' => true,
            'presets' => [0.5, 1, 2, 5, 10],
            'min_multiplier' => 0.25,
            'max_multiplier' => 50,
            'price_factor' => 0.00025,
        ],
    ],

    /*
    | Canonical timeframe stored in the database — every higher timeframe is
    | aggregated from it so live, replay and backtests always see same data.
    */
    'base_timeframe' => '1m',

    'custom_timeframes' => [
        'enabled' => true,
        'min_seconds' => 1,
        'max_seconds' => 300,
        'min_minutes' => 1,
        'max_minutes' => 525600, // 1 year worth of m/h/d/w (e.g. up to 52W / 365D)
        'max_months' => 120,     // up to 10 years of calendar months (1M, 2M, 3M ...)
        'max_years' => 20,       // up to 20 calendar years (1Y, 2Y ...)
    ],

    'replay' => [
        // Higher timeframes served from stored native candles (current partial bucket still built from 1m).
        'stored_timeframes' => ['1h', '2h', '4h', '6h', '8h', '12h', '1D', '1W'],
    ],

    /*
    | Chart data API limits.
    */
    'candles' => [
        'default_limit' => 300,
        'max_limit' => 1500,
    ],

    /*
    | Backfill job tuning.
    */
    'backfill' => [
        // Default --from when not provided: now minus this many days
        'default_lookback_days' => (int) env('MARKET_BACKFILL_LOOKBACK_DAYS', 3),
        // Safety cap for a single inline run
        'max_chunks_per_run' => (int) env('MARKET_BACKFILL_MAX_CHUNKS', 500),
        // Provider batches per queued job slice (job re-dispatches itself until the range completes)
        'chunks_per_job' => (int) env('MARKET_BACKFILL_CHUNKS_PER_JOB', 25),
    ],

    /*
    | Live recorder tuning (market:collect).
    */
    'live' => [
        // Sources polled continuously by `market:collect` (Fyers' 145k+ symbol catalog is served
        // on-demand per chart instead of being hydrated/polled as a live polling list).
        'sources' => array_values(array_filter(array_map(
            fn ($source) => strtolower(trim($source)),
            explode(',', (string) env('MARKET_LIVE_SOURCES', 'exness,binance'))
        ))),
        // Seconds between polling cycles
        'poll_interval_seconds' => (int) env('MARKET_LIVE_POLL_INTERVAL', 5),
        // Each poll refreshes candles from now - lookback (heals small gaps + finalises the running candle)
        'poll_lookback_minutes' => (int) env('MARKET_LIVE_LOOKBACK_MINUTES', 5),
        // Cold start catch-up window when no candles are stored yet
        'catchup_lookback_minutes' => (int) env('MARKET_LIVE_CATCHUP_MINUTES', 60),
        // Safety cap for the catch-up incremental run
        'catchup_max_chunks' => (int) env('MARKET_LIVE_CATCHUP_MAX_CHUNKS', 50),
    ],

    /*
    | Real-time tick feed (market:collect-ticks). Polls the MT5 bridge for raw ticks at a
    | sub-second cadence and keeps the forming 1m candle + latest bid/ask quote in sync so
    | charts can reflect price movement almost immediately.
    */
    'tick_feed' => [
        'poll_interval_ms' => (int) env('MARKET_TICK_POLL_INTERVAL_MS', 250),
        'sync_quote' => (bool) env('MARKET_TICK_SYNC_QUOTE', true),
        'sync_candles' => (bool) env('MARKET_TICK_SYNC_CANDLES', true),
    ],

    /*
    | Chart on-demand data: auto backfill when a symbol is first opened, then live poll
    | while the chart is open. Enabled per provider so existing local-only charts stay untouched.
    */
    'on_demand' => [
        'enabled' => (bool) env('MARKET_ON_DEMAND_ENABLED', true),
        'sources' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('MARKET_ON_DEMAND_SOURCES', 'fyers'))
        ))),
        // History pulled the first time an empty symbol is opened.
        'lookback_days' => (int) env('MARKET_ON_DEMAND_LOOKBACK_DAYS', 7),
        // Safety cap for the inline on-demand backfill.
        'max_chunks' => (int) env('MARKET_ON_DEMAND_MAX_CHUNKS', 20),
        // How long before an empty symbol may be retried (also throttles failed provider attempts).
        'cooldown_seconds' => (int) env('MARKET_ON_DEMAND_COOLDOWN', 60),
        // Existing history older than this gets an incremental catch-up before polling.
        'stale_after_minutes' => (int) env('MARKET_ON_DEMAND_STALE_MINUTES', 60),
        // Minimum gap between chart live polls hitting the provider.
        'live_refresh_seconds' => (int) env('MARKET_ON_DEMAND_LIVE_REFRESH', 4),
        // Deep-history caps (Fyers serves roughly one year of 1m and ~5 years of daily/weekly).
        'max_base_lookback_days' => (int) env('MARKET_ON_DEMAND_MAX_BASE_DAYS', 365),
        'older_chunk_days' => (int) env('MARKET_ON_DEMAND_OLDER_CHUNK_DAYS', 30),
        'older_chunk_days_intraday' => (int) env('MARKET_ON_DEMAND_OLDER_CHUNK_DAYS_INTRADAY', 90),
        // Daily / weekly are stored as provider-native candles for deep TradingView-like history.
        'native_timeframes' => ['1D', '1W'],
        'native_initial_years' => (int) env('MARKET_ON_DEMAND_NATIVE_INITIAL_YEARS', 2),
        'native_max_years' => (int) env('MARKET_ON_DEMAND_NATIVE_MAX_YEARS', 5),
    ],

    /*
    | Synthetic dataset engine tuning (Step 6).
    */
    'datasets' => [
        // Upper bound for a single generated dataset (candles)
        'max_candles' => (int) env('MARKET_DATASET_MAX_CANDLES', 1500000),
        // Rows per bulk insert while generating
        'insert_chunk_size' => (int) env('MARKET_DATASET_CHUNK_SIZE', 1000),
    ],

    /*
    | Symbol pre-selected in chart pickers until the user chooses their own.
    */
    'default_symbol' => 'XAUUSD',

    /*
    | Chart UI defaults (Step 7).
    */
    'chart' => [
        'default_timeframe' => (string) env('MARKET_CHART_DEFAULT_TIMEFRAME', '1m'),
        // Live chart refresh cadence (ms): minute+ / seconds timeframes. The tick collector
        // updates the forming candle + quote server-side every tick_feed.poll_interval_ms, so all
        // timeframes (1m…1D) can share the same sub-second poll and stay in sync with MT5.
        'live_poll_ms' => (int) env('MARKET_CHART_LIVE_POLL_MS', 500),
        'live_seconds_poll_ms' => (int) env('MARKET_CHART_LIVE_SECONDS_POLL_MS', 500),
        // Ticks/Range candles are served from an incremental cached tick processor, so they can
        // poll at sub-second cadence and return a wider tail (multiple bars may close per poll).
        'micro_poll_ms' => (int) env('MARKET_CHART_MICRO_POLL_MS', 500),
        'micro_live_limit' => (int) env('MARKET_CHART_MICRO_LIVE_LIMIT', 50),

        // Drawing engine guards (Step 9)
        'drawings' => [
            'max_per_instrument' => (int) env('MARKET_CHART_DRAWINGS_MAX', 500),
            'max_brush_points' => (int) env('MARKET_CHART_DRAWINGS_MAX_BRUSH_POINTS', 400),
            'max_text_length' => (int) env('MARKET_CHART_DRAWINGS_MAX_TEXT_LENGTH', 200),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Market Data Providers
    |--------------------------------------------------------------------------
    | Each data_sources.code resolves to a driver implementing
    | App\Services\MarketData\Contracts\MarketDataProvider.
    | A null driver means the source is not wired yet (credentials / API contract pending).
    */
    'providers' => [
        'binance' => [
            'driver' => BinanceProvider::class,
            'base_url' => env('BINANCE_API_BASE_URL', 'https://data-api.binance.vision'),
            'api_key' => env('BINANCE_API_KEY'),
            'timeout' => (int) env('MARKET_HTTP_TIMEOUT', 15),
            'retries' => (int) env('MARKET_HTTP_RETRIES', 2),
        ],

        // Exness: real MT5 data through the local MetaTrader 5 bridge (tools/mt5-bridge/bridge.py)
        // running next to the logged-in Exness terminal. No API key — it talks to 127.0.0.1 only.
        'exness' => [
            'driver' => ExnessProvider::class,
            'base_url' => env('EXNESS_API_BASE_URL') ?: 'http://127.0.0.1:8765',
            'token' => env('EXNESS_BRIDGE_TOKEN'),
            // A cold MT5 terminal relaunch can take up to the bridge's 20s initialize window.
            'timeout' => (int) env('EXNESS_BRIDGE_TIMEOUT', 35),
            'retries' => (int) env('MARKET_HTTP_RETRIES', 2),
            // Exness Standard accounts suffix every symbol with "m" (XAUUSD → XAUUSDm).
            'symbol_map' => [
                'XAUUSD' => 'XAUUSDm',
                'XAGUSD' => 'XAGUSDm',
                'EURUSD' => 'EURUSDm',
                'GBPUSD' => 'GBPUSDm',
                'USDJPY' => 'USDJPYm',
                'BTCUSD' => 'BTCUSDm',
                'ETHUSD' => 'ETHUSDm',
            ],
        ],

        // Fyers API v3 (admin shared OAuth connection, data-only non-trading app).
        'fyers' => [
            'driver' => FyersProvider::class,
            'base_url' => env('FYERS_API_BASE_URL', 'https://api-t1.fyers.in'),
            'client_id' => env('FYERS_CLIENT_ID'),
            'secret_key' => env('FYERS_SECRET_KEY'),
            'redirect_uri' => env('FYERS_REDIRECT_URI', 'https://trade.fyers.in/api-login/redirect-uri/index.html'),
            'timeout' => (int) env('MARKET_HTTP_TIMEOUT', 15),
            'retries' => (int) env('MARKET_HTTP_RETRIES', 2),
            // Fyers Standard plan allows 50 requests/minute per app. Keep a local sliding-window
            // budget below it so chart polling + backfills can never trigger Fyers' rate limit.
            'max_requests_per_minute' => (int) env('FYERS_MAX_REQUESTS_PER_MINUTE', 40),
            // Live quote/candle refresh cadence for Fyers charts (global on-demand default is 4s).
            'live_refresh_seconds' => (int) env('FYERS_LIVE_REFRESH', 8),
            // How long to stay quiet after Fyers answers with a per-minute / plan limit error.
            'rate_limit_cooldown_seconds' => (int) env('FYERS_RATE_LIMIT_COOLDOWN', 60),
            'segments' => [
                'NSE_CM' => 'https://public.fyers.in/sym_details/NSE_CM_sym_master.json',
                'NSE_FO' => 'https://public.fyers.in/sym_details/NSE_FO_sym_master.json',
                'NSE_CD' => 'https://public.fyers.in/sym_details/NSE_CD_sym_master.json',
                'BSE_CM' => 'https://public.fyers.in/sym_details/BSE_CM_sym_master.json',
                'MCX_COM' => 'https://public.fyers.in/sym_details/MCX_COM_sym_master.json',
            ],
        ],
    ],

];
