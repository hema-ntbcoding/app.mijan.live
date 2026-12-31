<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Paper Trading Accounts
    |--------------------------------------------------------------------------
    | Self-service simulated trading accounts created by traders to test
    | strategies. Every account is isolated (balance, leverage, purpose,
    | positions later) and backed by the internal simulated provider.
    */

    'currency' => 'USD',

    /*
    | USD accounts trade the global feed (Exness + Binance symbols, e.g. XAUUSD, BTCUSD).
    | INR accounts are Fyers accounts (NSE/BSE/MCX segments) with fixed 1x leverage.
    */
    'currencies' => ['USD', 'INR'],
    'default_currency' => 'USD',
    'currency_symbols' => ['USD' => '$', 'INR' => '₹'],

    // Soft cap on active (non-archived) accounts per trader.
    'max_accounts_per_trader' => (int) env('PAPER_MAX_ACCOUNTS_PER_TRADER', 20),

    'name_max' => 60,
    'purpose_max' => 200,

    'balance_min' => 10,
    'balance_max' => 10_000_000,
    'balance_presets' => [100, 200, 500, 1_000, 5_000, 10_000, 50_000, 100_000],
    'default_balance' => 10_000,

    'leverage_min' => 1,
    'leverage_max' => 2_000,
    'leverage_presets' => [10, 20, 30, 50, 100, 200, 500, 2_000],
    'default_leverage' => 100,

    // Data source codes that make up the USD symbol universe.
    'usd_symbol_sources' => ['exness', 'binance'],

    // Leverage for INR (Fyers) accounts — position sizing is handled per chart at trade time.
    'fyers_leverage' => 1,

    // Selectable Fyers segments ('all' = every Fyers market).
    'fyers_markets' => ['all', 'equity', 'futures', 'options', 'index', 'commodity', 'currency'],

    /*
    |--------------------------------------------------------------------------
    | Paper Order Engine
    |--------------------------------------------------------------------------
    | Simulated execution: market orders fill at ask (buy) / bid (sell) from the
    | latest market_quotes snapshot. Every entry opens its own position so fast
    | scalpers can stack multiple tickets and close them all in one tap.
    */

    // Default lot profile per market type; a row in instrument_specs overrides per symbol.
    'lot_profiles' => [
        'forex' => ['lot_min' => 0.01, 'lot_max' => 200, 'lot_step' => 0.01],
        'metal' => ['lot_min' => 0.01, 'lot_max' => 200, 'lot_step' => 0.01],
        'crypto' => ['lot_min' => 0.01, 'lot_max' => 200, 'lot_step' => 0.01],
        'synthetic' => ['lot_min' => 0.01, 'lot_max' => 200, 'lot_step' => 0.01],
        'equity' => ['lot_min' => 1, 'lot_max' => 100000, 'lot_step' => 1],
        'futures' => ['lot_min' => 1, 'lot_max' => 100000, 'lot_step' => 1],
        'options' => ['lot_min' => 1, 'lot_max' => 100000, 'lot_step' => 1],
        'index' => ['lot_min' => 1, 'lot_max' => 100000, 'lot_step' => 1],
        'commodity' => ['lot_min' => 1, 'lot_max' => 100000, 'lot_step' => 1],
        'currency' => ['lot_min' => 1, 'lot_max' => 100000, 'lot_step' => 1],
        'default' => ['lot_min' => 0.01, 'lot_max' => 200, 'lot_step' => 0.01],
    ],

    // Max open positions per symbol per account (fast entry stacking).
    'max_positions_per_symbol' => 200,

    // Working Limit / Stop Limit orders allowed per symbol and per account.
    'max_pending_orders_per_symbol' => 50,
    'max_pending_orders_per_account' => 200,

    // Platform-wide default risk policy (admin overrides live in risk_policies; traders can only tighten).
    'risk' => [
        'max_positions_per_account' => 2000,
        'max_lot_per_order' => null,        // null = instrument lot_max only
        'max_risk_per_trade_pct' => null,   // null = disabled, e.g. 2.0 = max 2% of balance risk per entry
        'max_margin_usage_pct' => null,     // null = disabled, e.g. 80 = max 80% equity as margin
        'require_stop_loss' => false,
    ],

    // Stop-out: equity / margin_used ratio (0.5 = 50% margin level) triggers auto-close.
    'stop_out_margin_level' => 0.5,

    // Default TP distance as R:R multiple of the SL distance (deck suggestion).
    'default_tp_rr' => 2.0,

    // Default SL distance in price units per symbol code (Fast Entry Deck toggle-on default).
    'default_sl_by_symbol' => [
        'XAUUSD' => 5.0,
        'XAGUSD' => 0.30,
        'EURUSD' => 0.0020,
        'GBPUSD' => 0.0020,
        'USDJPY' => 0.30,
        'BTCUSD' => 500.0,
        'BTCUSDT' => 500.0,
        'ETHUSD' => 25.0,
        'ETHUSDT' => 25.0,
    ],

    // Fast Entry Deck (chart floating panel).
    'deck' => [
        'poll_ms' => 1500,
        // Price steppers move by tick_size × multiplier (e.g. XAUUSD 0.001 × 10 = 0.01).
        'price_step_multiplier' => 10,
    ],

];
