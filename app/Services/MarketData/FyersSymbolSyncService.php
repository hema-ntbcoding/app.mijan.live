<?php

namespace App\Services\MarketData;

use App\Enums\MarketType;
use App\Enums\SourceType;
use App\Models\DataSource;
use App\Models\Symbol;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sync Fyers public symbol master JSON files into the local symbols catalog.
 */
class FyersSymbolSyncService
{
    /**
     * @param  array<int, string>  $segments
     * @return array<string, array{count: int, skipped: int}|string>
     */
    public function sync(array $segments, int $limitPerSegment = 0, ?callable $onSegment = null): array
    {
        $source = DataSource::updateOrCreate(
            ['code' => 'fyers'],
            [
                'name' => 'Fyers',
                'type' => SourceType::Broker,
                'description' => 'Fyers API v3 - NSE / BSE / MCX market data',
                'is_active' => true,
            ]
        );

        $urls = (array) config('market.providers.fyers.segments', []);
        $results = [];

        foreach ($segments as $segment) {
            $segment = strtoupper(trim($segment));

            if ($segment === '') {
                continue;
            }

            $url = $urls[$segment] ?? null;

            if (! $url) {
                $results[$segment] = 'Unknown segment';

                continue;
            }

            if ($onSegment) {
                $onSegment($segment, 'start');
            }

            try {
                $response = Http::timeout(180)->retry(1, 300, throw: false)->get($url);

                if ($response->failed()) {
                    throw new MarketDataRequestException('HTTP '.$response->status());
                }

                $master = $response->json();

                if (! is_array($master)) {
                    throw new MarketDataRequestException('Invalid symbol master JSON');
                }
            } catch (Throwable $e) {
                $results[$segment] = 'Error: '.$e->getMessage();

                if ($onSegment) {
                    $onSegment($segment, 'error', $e->getMessage());
                }

                continue;
            }

            $rows = [];
            $count = 0;
            $skipped = 0;
            $now = now();
            $index = 0;

            foreach ($master as $fallbackTicker => $item) {
                if (! is_array($item)) {
                    $skipped++;

                    continue;
                }

                $tradeStatus = $item['tradeStatus'] ?? 1;

                if ((int) $tradeStatus !== 1) {
                    $skipped++;

                    continue;
                }

                $ticker = (string) ($item['symTicker'] ?? $fallbackTicker);

                if ($ticker === '') {
                    $skipped++;

                    continue;
                }

                $tick = (float) ($item['tickSize'] ?? 0.01);
                $tick = $tick > 0 ? $tick : 0.01;
                $digits = $this->digitsFor($tick);
                $marketType = $this->marketType($segment, $ticker);
                $name = (string) ($item['symDetails'] ?? $item['exSymName'] ?? $item['display_format_mob'] ?? $ticker);
                $contract = (float) ($item['minLotSize'] ?? 1);
                $index++;
                $rows[] = [
                    'data_source_id' => $source->id,
                    'code' => $this->codeForTicker($ticker),
                    'provider_symbol' => $ticker,
                    'name' => mb_substr($name, 0, 100),
                    'market_type' => $marketType->value,
                    'digits' => $digits,
                    'point' => $tick,
                    'tick_size' => $tick,
                    'contract_size' => $contract > 0 ? $contract : 1,
                    'base_currency' => null,
                    'quote_currency' => $item['currencyCode'] ?? 'INR',
                    'trading_sessions' => null,
                    'is_active' => true,
                    'sort_order' => $index,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $count++;

                if (count($rows) >= 500) {
                    $this->flush($rows);
                    $rows = [];
                }

                if ($limitPerSegment > 0 && $count >= $limitPerSegment) {
                    break;
                }
            }

            if ($rows !== []) {
                $this->flush($rows);
            }

            unset($master);
            $results[$segment] = ['count' => $count, 'skipped' => $skipped];

            if ($onSegment) {
                $onSegment($segment, 'done', $count);
            }
        }

        return $results;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function flush(array $rows): void
    {
        Symbol::query()->upsert(
            $rows,
            ['data_source_id', 'code'],
            [
                'provider_symbol',
                'name',
                'market_type',
                'digits',
                'point',
                'tick_size',
                'contract_size',
                'base_currency',
                'quote_currency',
                'trading_sessions',
                'is_active',
                'sort_order',
                'updated_at',
            ]
        );
    }

    protected function codeForTicker(string $ticker): string
    {
        if (strlen($ticker) <= 32) {
            return $ticker;
        }

        return substr($ticker, 0, 23).':'.substr(hash('crc32b', $ticker), 0, 8);
    }

    protected function digitsFor(float $tick): int
    {
        $formatted = rtrim(rtrim(number_format($tick, 8, '.', ''), '0'), '.');

        if (! str_contains($formatted, '.')) {
            return 0;
        }

        return max(0, min(8, strlen(explode('.', $formatted)[1])));
    }

    protected function marketType(string $segment, string $ticker): MarketType
    {
        $upper = strtoupper($ticker);

        if (str_contains($upper, '-INDEX') || str_contains($upper, 'INDEX-EQ') || str_ends_with($upper, ':INDEX')) {
            return MarketType::Index;
        }

        $derivativeSegment = str_contains($segment, '_FO')
            || str_contains($segment, '_CD')
            || in_array($segment, ['MCX_COM', 'BSE_FO', 'BSE_CD'], true);

        if ($derivativeSegment && preg_match('/(CE|PE)$/', $upper)) {
            return MarketType::Options;
        }

        if (str_contains($segment, '_FO')) {
            return MarketType::Futures;
        }

        if ($segment === 'MCX_COM') {
            return MarketType::Commodity;
        }

        if ($segment === 'NSE_CD') {
            return MarketType::Currency;
        }

        return MarketType::Equity;
    }
}
