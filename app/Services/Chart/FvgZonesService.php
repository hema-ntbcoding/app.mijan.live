<?php

namespace App\Services\Chart;

/**
 * Server-side parity port of the MQL5 SMC Visual Engine imbalance detector
 * (SMC_Engine/Core/Imbalance.mqh): standard 3-candle FVG (BISI / SIBI),
 * inversion FVG (IFVG support / resistance flip) and Volume Imbalance (VI),
 * with ray-traced mitigation and 50% Consequent Encroachment midpoint.
 */
class FvgZonesService
{
    public const TYPES = ['FVG_BULL', 'FVG_BEAR', 'IFVG_BULL', 'IFVG_BEAR', 'VOL_IMB'];

    /**
     * @param  array<int, mixed>  $candles  chronological (oldest → newest)
     * @return array<int, array<string, mixed>> zones oldest → newest
     */
    public function compute(array $candles, int $maxBars = 1000): array
    {
        $valid = [];

        foreach ($candles as $candle) {
            if (! is_array($candle)) {
                continue;
            }

            $time = $candle['time'] ?? null;
            $open = $candle['open'] ?? null;
            $high = $candle['high'] ?? null;
            $low = $candle['low'] ?? null;
            $close = $candle['close'] ?? null;

            if (! is_numeric($time) || ! is_numeric($open) || ! is_numeric($high) || ! is_numeric($low) || ! is_numeric($close)) {
                continue;
            }

            $valid[] = [
                'time' => (int) round((float) $time),
                'open' => (float) $open,
                'high' => (float) $high,
                'low' => (float) $low,
                'close' => (float) $close,
            ];
        }

        $total = count($valid);

        if ($total < 5) {
            return [];
        }

        usort($valid, fn (array $a, array $b) => $a['time'] <=> $b['time']);

        $limit = min($total - 3, max(1, $maxBars));

        if ($limit < 5) {
            return [];
        }

        $latestTime = $valid[$total - 1]['time'];
        $zones = [];

        // Mirrors the MQL5 series loop i = limit..2 (oldest → newest; two newest bars are reserved).
        for ($i = $limit; $i >= 2; $i--) {
            $center = $total - 1 - $i;
            $left = $center - 1;
            $right = $center + 1;
            $centerBar = $valid[$center];
            $leftBar = $valid[$left];
            $rightBar = $valid[$right];

            // BISI — Bullish FVG: Candle 1 High < Candle 3 Low.
            if ($rightBar['low'] > $leftBar['high']) {
                $zones[] = $this->addZone($valid, $total, $latestTime, $center, $rightBar['low'], $leftBar['high'], 'FVG_BULL');
            }

            // SIBI — Bearish FVG: Candle 1 Low > Candle 3 High.
            if ($rightBar['high'] < $leftBar['low']) {
                $zones[] = $this->addZone($valid, $total, $latestTime, $center, $leftBar['low'], $rightBar['high'], 'FVG_BEAR');
            }

            // Volume Imbalance: body gap with overlapping wicks (center vs older candle).
            if ($centerBar['open'] > $leftBar['close'] && $centerBar['low'] <= $leftBar['high']) {
                $zones[] = $this->addZone($valid, $total, $latestTime, $center, $centerBar['open'], $leftBar['close'], 'VOL_IMB');
            } elseif ($centerBar['open'] < $leftBar['close'] && $centerBar['high'] >= $leftBar['low']) {
                $zones[] = $this->addZone($valid, $total, $latestTime, $center, $leftBar['close'], $centerBar['open'], 'VOL_IMB');
            }
        }

        return $zones;
    }

    /**
     * @param  array<int, array{time:int,open:float,high:float,low:float,close:float}>  $bars
     * @return array<string, mixed>
     */
    protected function addZone(array $bars, int $total, int $latestTime, int $center, float $top, float $bottom, string $initialType): array
    {
        $type = $initialType;
        $mitigationTime = $latestTime;
        $mitigated = false;

        if ($initialType === 'FVG_BULL' || $initialType === 'FVG_BEAR') {
            // MQL ray-trace starts two series bars after the center candle (bar right after the 3-candle pattern).
            for ($k = $center + 2; $k < $total; $k++) {
                if ($initialType === 'FVG_BULL') {
                    if ($bars[$k]['low'] <= $top) {
                        $mitigationTime = $bars[$k]['time'];
                        $mitigated = true;

                        if ($bars[$k]['close'] < $bottom) {
                            $type = 'IFVG_BEAR';
                        }

                        break;
                    }
                } elseif ($bars[$k]['high'] >= $bottom) {
                    $mitigationTime = $bars[$k]['time'];
                    $mitigated = true;

                    if ($bars[$k]['close'] > $top) {
                        $type = 'IFVG_BULL';
                    }

                    break;
                }
            }
        }

        $mid = ($top + $bottom) / 2.0;

        return [
            'type' => $type,
            'time' => $bars[$center]['time'],
            'time_start' => $bars[$center]['time'],
            'timeStart' => $bars[$center]['time'],
            'top' => $top,
            'bottom' => $bottom,
            'mid' => $mid,
            'mid_price' => $mid,
            'midPrice' => $mid,
            'mitigation_time' => $mitigationTime,
            'mitigationTime' => $mitigationTime,
            'mitigated' => $mitigated,
            'is_mitigated' => $mitigated,
            'bar_index' => $center,
            'barIndex' => $center,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $zones
     * @return array<string, int>
     */
    public function summarize(array $zones): array
    {
        $counts = array_fill_keys(self::TYPES, 0);

        foreach ($zones as $zone) {
            $type = (string) ($zone['type'] ?? '');

            if (array_key_exists($type, $counts)) {
                $counts[$type]++;
            }
        }

        return $counts;
    }

    /**
     * @param  array<int, mixed>  $candles
     * @return array{zones: array<int, array<string, mixed>>, counts: array<string, int>, total: int, candles: int}
     */
    public function payload(array $candles, int $maxBars = 1000): array
    {
        $zones = $this->compute($candles, $maxBars);

        return [
            'zones' => $zones,
            'counts' => $this->summarize($zones),
            'total' => count($zones),
            'candles' => count($candles),
        ];
    }
}
