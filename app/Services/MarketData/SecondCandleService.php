<?php

namespace App\Services\MarketData;

use Illuminate\Support\Facades\DB;

/**
 * Builds time-based second candles from raw `market_ticks` (mid price OHLC + bid/ask spread stats).
 */
class SecondCandleService
{
    private const UPDATE_COLUMNS = [
        'open', 'high', 'low', 'close',
        'spread_open', 'spread_high', 'spread_low', 'spread_close', 'spread_avg',
        'tick_volume', 'real_volume', 'is_final', 'origin', 'updated_at',
    ];

    /**
     * @return int number of second buckets written
     */
    public function rollup(
        int $symbolId,
        int $fromMs,
        int $toMs,
        int $intervalSeconds = 1,
        string $origin = 'ticks',
        int $chunkMinutes = 60,
    ): int {
        $intervalSeconds = max(1, $intervalSeconds);
        $intervalMs = $intervalSeconds * 1000;

        if ($toMs <= $fromMs) {
            return 0;
        }

        $fromMs = intdiv($fromMs, $intervalMs) * $intervalMs;
        $chunkMs = max($intervalMs, intdiv(max(1, $chunkMinutes) * 60 * 1000, $intervalMs) * $intervalMs);
        $total = 0;

        for ($cursor = $fromMs; $cursor < $toMs; $cursor += $chunkMs) {
            $windowEnd = min($toMs, $cursor + $chunkMs);
            $total += $this->rollupWindow($symbolId, $cursor, $windowEnd, $intervalSeconds, $intervalMs, $origin);
        }

        return $total;
    }

    protected function rollupWindow(
        int $symbolId,
        int $fromMs,
        int $toMs,
        int $intervalSeconds,
        int $intervalMs,
        string $origin,
    ): int {
        $ticks = DB::table('market_ticks')
            ->where('symbol_id', $symbolId)
            ->where('time_msc', '>=', $fromMs)
            ->where('time_msc', '<', $toMs)
            ->orderBy('time_msc')
            ->orderBy('seq')
            ->get(['time_msc', 'bid', 'ask', 'volume', 'volume_real']);

        if ($ticks->isEmpty()) {
            return 0;
        }

        $nowMs = (int) floor(microtime(true) * 1000);
        $now = now()->utc()->format('Y-m-d H:i:s');
        $buckets = [];

        foreach ($ticks as $tick) {
            $timeMs = (int) $tick->time_msc;
            $bucketMs = intdiv($timeMs, $intervalMs) * $intervalMs;
            $bid = (float) $tick->bid;
            $ask = (float) $tick->ask;

            if ($bid <= 0 || $ask <= 0) {
                continue;
            }

            // Exness MT5 rates (and the main chart archive) are bid OHLC; spread stays a separate stat.
            $price = $bid;
            $spread = $ask - $bid;
            $volume = (int) $tick->volume;
            $realVolume = (float) ($tick->volume_real ?? 0);

            if (! isset($buckets[$bucketMs])) {
                $buckets[$bucketMs] = [
                    'open' => $price,
                    'high' => $price,
                    'low' => $price,
                    'close' => $price,
                    'spread_open' => $spread,
                    'spread_high' => $spread,
                    'spread_low' => $spread,
                    'spread_close' => $spread,
                    'spread_sum' => 0.0,
                    'tick_volume' => 0,
                    'real_volume' => 0.0,
                ];
            }

            $bucket = &$buckets[$bucketMs];
            $bucket['high'] = max($bucket['high'], $price);
            $bucket['low'] = min($bucket['low'], $price);
            $bucket['close'] = $price;
            $bucket['spread_high'] = max($bucket['spread_high'], $spread);
            $bucket['spread_low'] = min($bucket['spread_low'], $spread);
            $bucket['spread_close'] = $spread;
            $bucket['spread_sum'] += $spread;
            $bucket['tick_volume']++;
            $bucket['real_volume'] += $realVolume;
            unset($bucket);
        }

        if ($buckets === []) {
            return 0;
        }

        ksort($buckets);
        $rows = [];

        foreach ($buckets as $bucketMs => $bucket) {
            $count = max(1, $bucket['tick_volume']);
            $rows[] = [
                'symbol_id' => $symbolId,
                'interval_seconds' => $intervalSeconds,
                'time' => gmdate('Y-m-d H:i:s', intdiv((int) $bucketMs, 1000)),
                'open' => number_format($bucket['open'], 8, '.', ''),
                'high' => number_format($bucket['high'], 8, '.', ''),
                'low' => number_format($bucket['low'], 8, '.', ''),
                'close' => number_format($bucket['close'], 8, '.', ''),
                'spread_open' => number_format($bucket['spread_open'], 4, '.', ''),
                'spread_high' => number_format($bucket['spread_high'], 4, '.', ''),
                'spread_low' => number_format($bucket['spread_low'], 4, '.', ''),
                'spread_close' => number_format($bucket['spread_close'], 4, '.', ''),
                'spread_avg' => number_format($bucket['spread_sum'] / $count, 4, '.', ''),
                'tick_volume' => $bucket['tick_volume'],
                'real_volume' => number_format($bucket['real_volume'], 8, '.', ''),
                'is_final' => ((int) $bucketMs + $intervalMs) <= $nowMs,
                'origin' => $origin,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $written = 0;

        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('market_second_candles')->upsert(
                $chunk,
                ['symbol_id', 'interval_seconds', 'time'],
                self::UPDATE_COLUMNS,
            );
            $written += count($chunk);
        }

        return $written;
    }
}
