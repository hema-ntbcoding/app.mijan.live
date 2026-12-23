<?php

namespace App\Services\Datasets;

use App\Enums\BidAskSource;
use App\Services\MarketData\DTO\CandleData;
use App\Support\MarketData\Timeframe;
use Carbon\CarbonImmutable;
use Generator;
use InvalidArgumentException;

/**
 * Deterministic synthetic OHLCV generator (dummy charts for experiments / testing).
 *
 * generator_type presets: random_walk, trend_up, trend_down, ranging, high_volatility, crash
 * params (all optional): start_price, volatility, drift, reversion, spread_price, spread_points,
 *                        volume_base, volume_jitter, tick_volume_base, tick_volume_jitter, events[]
 * events: [{type: flash_crash|pump|gap_down|gap_up, at_candle|at_fraction, pct (0..1), revert?}]
 */
class DatasetGenerator
{
    public const TYPES = ['random_walk', 'trend_up', 'trend_down', 'ranging', 'high_volatility', 'crash'];

    private const PRESETS = [
        'random_walk' => ['drift' => 0.00005, 'volatility' => 0.0015, 'reversion' => 0.0],
        'trend_up' => ['drift' => 0.00040, 'volatility' => 0.0020, 'reversion' => 0.0],
        'trend_down' => ['drift' => -0.00040, 'volatility' => 0.0020, 'reversion' => 0.0],
        'ranging' => ['drift' => 0.0, 'volatility' => 0.0018, 'reversion' => 0.03],
        'high_volatility' => ['drift' => 0.0, 'volatility' => 0.0060, 'reversion' => 0.0],
        'crash' => ['drift' => -0.00010, 'volatility' => 0.0030, 'reversion' => 0.0],
    ];

    /**
     * @param  array{start_at: CarbonImmutable, count: int, seed: int, generator_type: string, params?: array<string, mixed>, timeframe: Timeframe}  $spec
     * @return Generator<int, CandleData>
     */
    public function stream(array $spec): Generator
    {
        $type = (string) $spec['generator_type'];

        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown dataset generator type [$type]. Allowed: ".implode(', ', self::TYPES).'.');
        }

        $count = (int) $spec['count'];

        if ($count < 1) {
            throw new InvalidArgumentException('Dataset must contain at least one candle.');
        }

        $params = array_merge(self::PRESETS[$type], (array) ($spec['params'] ?? []));

        $startPrice = max(0.000001, (float) ($params['start_price'] ?? 1000.0));
        $volatility = max(0.0, (float) ($params['volatility'] ?? 0.0015));
        $baseDrift = (float) ($params['drift'] ?? 0.0);
        $reversion = max(0.0, (float) ($params['reversion'] ?? 0.0));
        $spreadPrice = max(0.0, (float) ($params['spread_price'] ?? 0.2));
        $spreadPoints = $spreadPrice > 0 ? (int) ($params['spread_points'] ?? 20) : null;
        $volumeBase = max(0.0, (float) ($params['volume_base'] ?? 100.0));
        $volumeJitter = min(1.0, max(0.0, (float) ($params['volume_jitter'] ?? 0.5)));
        $tickBase = max(1.0, (float) ($params['tick_volume_base'] ?? 500.0));
        $tickJitter = min(1.0, max(0.0, (float) ($params['tick_volume_jitter'] ?? 0.4)));

        $events = $this->normalizeEvents((array) ($params['events'] ?? []), $count);

        if ($type === 'crash' && $events === []) {
            $events = $this->normalizeEvents([
                ['type' => 'flash_crash', 'at_fraction' => 0.6, 'pct' => 0.08, 'revert' => 0.3],
            ], $count);
        }

        $rng = new SeededRandom((int) $spec['seed']);
        $timeframe = $spec['timeframe'];
        $time = CarbonImmutable::instance($spec['start_at'])->utc();
        $price = $startPrice;
        $pendingGap = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $event = $events[$i] ?? null;
            $eventType = $event['type'] ?? null;
            $pct = (float) ($event['pct'] ?? 0.0);

            $open = $price;

            if ($pendingGap != 0.0) {
                $open = $price * (1 + $pendingGap);
                $pendingGap = 0.0;
            }

            if ($eventType === 'gap_down') {
                $open = $price * (1 - $pct);
            } elseif ($eventType === 'gap_up') {
                $open = $price * (1 + $pct);
            }

            $open = max(0.000001, $open);

            if ($eventType === 'flash_crash' || $eventType === 'pump') {
                $direction = $eventType === 'flash_crash' ? -1 : 1;
                $close = max(0.000001, $open * (1 + $direction * $pct));

                if (! empty($event['revert'])) {
                    $pendingGap = -$direction * $pct * (float) $event['revert'];
                }
            } else {
                $effectiveDrift = $baseDrift + ($reversion > 0 ? $reversion * log($startPrice / max($open, 0.000001)) : 0.0);
                $shock = $volatility * $rng->normal();
                $close = max(0.000001, $open * (1 + $effectiveDrift + $shock));
            }

            $bodyHigh = max($open, $close);
            $bodyLow = min($open, $close);

            $wickScale = $open * max($volatility, 0.0005) * $rng->between(0.1, 0.7);
            $high = $bodyHigh + $wickScale * $rng->between(0.4, 1.0);
            $low = $bodyLow - $wickScale * $rng->between(0.4, 1.0);

            if ($eventType === 'flash_crash') {
                $low = $bodyLow - $open * $pct * $rng->between(0.1, 0.3);
            }

            $low = max(0.000001, min($low, $bodyLow));

            // Event candles come with a volume spike
            $spike = $event !== null ? 1.0 + $rng->between(1.5, 3.0) : 1.0;
            $realVolume = $volumeBase * $rng->between(1 - $volumeJitter, 1 + $volumeJitter) * $spike;
            $tickVolume = (int) max(1, round($tickBase * $rng->between(1 - $tickJitter, 1 + $tickJitter) * $spike));
            $trades = (int) max(1, round($tickVolume * $rng->between(0.5, 1.5)));

            $hasAsk = $spreadPrice > 0;

            yield new CandleData(
                time: $time,
                open: $open,
                high: $high,
                low: $low,
                close: $close,
                askOpen: $hasAsk ? $open + $spreadPrice : null,
                askHigh: $hasAsk ? $high + $spreadPrice : null,
                askLow: $hasAsk ? $low + $spreadPrice : null,
                askClose: $hasAsk ? $close + $spreadPrice : null,
                spreadPoints: $hasAsk ? $spreadPoints : null,
                spreadPrice: $hasAsk ? $spreadPrice : null,
                tickVolume: $tickVolume,
                realVolume: round($realVolume, 8),
                tradesCount: $trades,
                bidAskSource: $hasAsk ? BidAskSource::Derived : BidAskSource::None,
                isFinal: true,
                extra: ['generator' => $type],
            );

            $price = $close;
            $time = $time->addMinutes($timeframe->minutes);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @return array<int, array<string, mixed>> keyed by candle index
     */
    protected function normalizeEvents(array $events, int $count): array
    {
        $allowed = ['flash_crash', 'pump', 'gap_down', 'gap_up'];
        $normalized = [];

        foreach ($events as $event) {
            if (! is_array($event) || ! in_array($event['type'] ?? null, $allowed, true)) {
                throw new InvalidArgumentException('Invalid dataset event. Allowed types: '.implode(', ', $allowed).'.');
            }

            $pct = (float) ($event['pct'] ?? 0.0);

            if ($pct <= 0 || $pct >= 1) {
                throw new InvalidArgumentException('Dataset event pct must be between 0 and 1 (exclusive).');
            }

            if (isset($event['at_candle'])) {
                $index = (int) $event['at_candle'];
            } elseif (isset($event['at_fraction'])) {
                $index = (int) floor(max(0.0, min(1.0, (float) $event['at_fraction'])) * ($count - 1));
            } else {
                throw new InvalidArgumentException('Dataset event needs at_candle or at_fraction.');
            }

            if ($index < 0 || $index >= $count) {
                throw new InvalidArgumentException("Dataset event index [$index] is outside the dataset range (0..".($count - 1).').');
            }

            $normalized[$index] = $event;
        }

        ksort($normalized);

        return $normalized;
    }
}
