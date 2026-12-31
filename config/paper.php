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

    // Soft cap on active (non-archived) accounts per trader.
    'max_accounts_per_trader' => (int) env('PAPER_MAX_ACCOUNTS_PER_TRADER', 20),

    'name_max' => 60,
    'purpose_max' => 200,

    'balance_min' => 100,
    'balance_max' => 10_000_000,
    'balance_presets' => [1_000, 10_000, 50_000, 100_000],
    'default_balance' => 10_000,

    'leverage_min' => 1,
    'leverage_max' => 500,
    'leverage_presets' => [10, 25, 50, 100, 200, 300, 500],
    'default_leverage' => 100,

];
