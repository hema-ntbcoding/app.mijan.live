<?php

namespace Database\Seeders;

use App\Enums\MarketType;
use App\Enums\SourceType;
use App\Models\DataSource;
use App\Models\Symbol;
use Illuminate\Database\Seeder;

class MarketDataSeeder extends Seeder
{
    public function run(): void
    {
        $exness = DataSource::updateOrCreate(
            ['code' => 'exness'],
            [
                'name' => 'Exness',
                'type' => SourceType::Broker,
                'description' => 'Exness MT5 — live and historical bid/ask for FX and metals',
                'is_active' => true,
                'config' => [
                    'server_timezone' => 'Europe/Athens',
                    'account_type' => 'raw_spread',
                ],
            ]
        );

        $binance = DataSource::updateOrCreate(
            ['code' => 'binance'],
            [
                'name' => 'Binance',
                'type' => SourceType::Exchange,
                'description' => 'Binance public market data — crypto spot pairs',
                'is_active' => true,
                'config' => [
                    'timezone' => 'UTC',
                ],
            ]
        );

        DataSource::updateOrCreate(
            ['code' => 'custom'],
            [
                'name' => 'Custom / Generated',
                'type' => SourceType::Synthetic,
                'description' => 'Synthetic datasets generated for experiments and strategy testing',
                'is_active' => true,
                'config' => null,
            ]
        );

        Symbol::updateOrCreate(
            ['data_source_id' => $exness->id, 'code' => 'XAUUSD'],
            [
                'name' => 'Gold vs US Dollar',
                'market_type' => MarketType::Metal,
                'digits' => 3,
                'point' => 0.001,
                'tick_size' => 0.001,
                'contract_size' => 100,
                'base_currency' => 'XAU',
                'quote_currency' => 'USD',
                'trading_sessions' => [
                    'timezone' => 'Europe/Athens',
                    'days' => [1, 2, 3, 4, 5],
                ],
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        Symbol::updateOrCreate(
            ['data_source_id' => $binance->id, 'code' => 'BTCUSDT'],
            [
                'name' => 'Bitcoin vs Tether',
                'market_type' => MarketType::Crypto,
                'digits' => 2,
                'point' => 0.01,
                'tick_size' => 0.01,
                'contract_size' => 1,
                'base_currency' => 'BTC',
                'quote_currency' => 'USDT',
                'trading_sessions' => [
                    'timezone' => 'UTC',
                    'days' => [1, 2, 3, 4, 5, 6, 7],
                ],
                'is_active' => true,
                'sort_order' => 2,
            ]
        );

        Symbol::updateOrCreate(
            ['data_source_id' => $binance->id, 'code' => 'ETHUSDT'],
            [
                'name' => 'Ethereum vs Tether',
                'market_type' => MarketType::Crypto,
                'digits' => 2,
                'point' => 0.01,
                'tick_size' => 0.01,
                'contract_size' => 1,
                'base_currency' => 'ETH',
                'quote_currency' => 'USDT',
                'trading_sessions' => [
                    'timezone' => 'UTC',
                    'days' => [1, 2, 3, 4, 5, 6, 7],
                ],
                'is_active' => true,
                'sort_order' => 3,
            ]
        );
    }
}
