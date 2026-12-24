<?php

namespace Database\Seeders;

use App\Enums\MarketType;
use App\Models\DataSource;
use App\Models\Symbol;
use Illuminate\Database\Seeder;

/**
 * Real Exness MT5 (Standard account) instrument catalog served by the local MT5 bridge.
 *
 * Codes stay clean (XAUUSD) — ExnessProvider maps them to broker names (XAUUSDm) through
 * config('market.providers.exness.symbol_map'). Exness MT5 server time equals UTC, so the
 * trading sessions use UTC and daily/weekly aggregation aligns with the broker's own bars.
 */
class ExnessSymbolSeeder extends Seeder
{
    public function run(): void
    {
        $exness = DataSource::where('code', 'exness')->firstOrFail();

        $symbols = [
            ['code' => 'XAUUSD', 'name' => 'Gold vs US Dollar', 'market_type' => MarketType::Metal, 'digits' => 3, 'point' => '0.001', 'contract_size' => '100', 'base' => 'XAU', 'quote' => 'USD', 'days' => [1, 2, 3, 4, 5]],
            ['code' => 'EURUSD', 'name' => 'Euro vs US Dollar', 'market_type' => MarketType::Forex, 'digits' => 5, 'point' => '0.00001', 'contract_size' => '100000', 'base' => 'EUR', 'quote' => 'USD', 'days' => [1, 2, 3, 4, 5]],
            ['code' => 'GBPUSD', 'name' => 'Great Britain Pound vs US Dollar', 'market_type' => MarketType::Forex, 'digits' => 5, 'point' => '0.00001', 'contract_size' => '100000', 'base' => 'GBP', 'quote' => 'USD', 'days' => [1, 2, 3, 4, 5]],
            ['code' => 'USDJPY', 'name' => 'US Dollar vs Japanese Yen', 'market_type' => MarketType::Forex, 'digits' => 3, 'point' => '0.001', 'contract_size' => '100000', 'base' => 'USD', 'quote' => 'JPY', 'days' => [1, 2, 3, 4, 5]],
            ['code' => 'XAGUSD', 'name' => 'Silver vs US Dollar', 'market_type' => MarketType::Metal, 'digits' => 3, 'point' => '0.001', 'contract_size' => '5000', 'base' => 'XAG', 'quote' => 'USD', 'days' => [1, 2, 3, 4, 5]],
            ['code' => 'BTCUSD', 'name' => 'Bitcoin vs US Dollar', 'market_type' => MarketType::Crypto, 'digits' => 2, 'point' => '0.01', 'contract_size' => '1', 'base' => 'BTC', 'quote' => 'USD', 'days' => [1, 2, 3, 4, 5, 6, 7]],
            ['code' => 'ETHUSD', 'name' => 'Ethereum vs US Dollar', 'market_type' => MarketType::Crypto, 'digits' => 2, 'point' => '0.01', 'contract_size' => '1', 'base' => 'ETH', 'quote' => 'USD', 'days' => [1, 2, 3, 4, 5, 6, 7]],
        ];

        foreach ($symbols as $index => $symbol) {
            Symbol::updateOrCreate(
                ['data_source_id' => $exness->id, 'code' => $symbol['code']],
                [
                    'name' => $symbol['name'],
                    'market_type' => $symbol['market_type'],
                    'digits' => $symbol['digits'],
                    'point' => $symbol['point'],
                    'tick_size' => $symbol['point'],
                    'contract_size' => $symbol['contract_size'],
                    'base_currency' => $symbol['base'],
                    'quote_currency' => $symbol['quote'],
                    'trading_sessions' => [
                        'timezone' => 'UTC',
                        'days' => $symbol['days'],
                    ],
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ]
            );
        }
    }
}
