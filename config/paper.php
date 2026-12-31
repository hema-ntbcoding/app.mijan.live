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
    'balance_presets' => [100, 200, 500, 1_000, 5_000, 10_000, 50_000, 100_000],
    'default_balance' => 10_000,

    'leverage_min' => 1,
    'leverage_max' => 2_000,
    'leverage_presets' => [10, 20, 30, 50, 100, 200, 500, 2_000],
    'default_leverage' => 100,

];
