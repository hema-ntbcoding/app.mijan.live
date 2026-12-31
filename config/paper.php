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

];
