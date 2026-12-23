<?php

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
    | Canonical timeframe stored in the database — every higher timeframe is
    | aggregated from it so live, replay and backtests always see same data.
    */
    'base_timeframe' => '1m',

    'custom_timeframes' => [
        'enabled' => true,
        'min_minutes' => 1,
        'max_minutes' => 43200, // 30 days
    ],

    /*
    | Chart data API limits.
    */
    'candles' => [
        'default_limit' => 300,
        'max_limit' => 1500,
    ],

    /*
    | Symbol pre-selected in chart pickers until the user chooses their own.
    */
    'default_symbol' => 'XAUUSD',

];
