<?php

namespace App\Services\Chart;

/**
 * Server-side parity port of the MQL5 SMC Visual Engine swing detector
 * (SMC_Engine/Core/Swings.mqh) used by the chart Levels indicator.
 *
 * Raw fractals → strict high/low alternation → STH/STL → ITH/ITL promotion →
 * LTH/LTL macro promotion, with mitigation timestamp per swing.
 */
class SwingLevelsService
{
    public const TYPES = ['STH', 'STL', 'ITH', 'ITL', 'LTH', 'LTL'];

    private const HIGH_TYPES = ['STH' => true, 'ITH' => true, 'LTH' => true];

    /**
     * @param  array<int, mixed>  $candles  chronological (oldest → newest)
     * @return array<int, array{type:string,time:int,price:float,mitigation_time:int,mitigationTime:int,broken:bool,bar_index:int,barIndex:int}>
     */
    public function compute(array $candles, int $maxBars = 5000): array
    {
        $valid = [];

        foreach ($candles as $candle) {
            $time = is_array($candle) ? ($candle['time'] ?? null) : null;
            $high = is_array($candle) ? ($candle['high'] ?? null) : null;
            $low = is_array($candle) ? ($candle['low'] ?? null) : null;

            if (! is_numeric($time) || ! is_numeric($high) || ! is_numeric($low)) {
                continue;
            }

            $valid[] = [
                'time' => (int) round((float) $time),
                'high' => (float) $high,
                'low' => (float) $low,
            ];
        }

        if (count($valid) < 5) {
            return [];
        }

        usort($valid, fn (array $a, array $b) => $a['time'] <=> $b['time']);

        $maxBars = max(5, $maxBars);
        $bars = count($valid) > $maxBars ? array_slice($valid, -$maxBars) : $valid;
        $total = count($bars);

        if ($total < 5) {
            return [];
        }

        $raw = [];

        // Mirrors the MQL5 series loop i = limit..2 (oldest → newest, skipping oldest and two newest bars).
        for ($j = 1; $j < $total - 2; $j++) {
            $current = $bars[$j];
            $previous = $bars[$j - 1];
            $next = $bars[$j + 1];
            $high = $current['high'];
            $low = $current['low'];

            $isHigh = ($high > $previous['high'] && $high >= $next['high'])
                || ($high >= $previous['high'] && $high > $next['high']);
            $isLow = ($low < $previous['low'] && $low <= $next['low'])
                || ($low <= $previous['low'] && $low < $next['low']);

            if ($isHigh) {
                $raw[] = ['type' => 'STH', 'time' => $current['time'], 'price' => $high, 'barIndex' => $j];
            }

            if ($isLow) {
                $raw[] = ['type' => 'STL', 'time' => $current['time'], 'price' => $low, 'barIndex' => $j];
            }
        }

        if (count($raw) < 2) {
            return [];
        }

        // Strict alternation filter (high → low → high → low).
        $swings = [];

        foreach ($raw as $candidate) {
            if ($swings === []) {
                $swings[] = $candidate;

                continue;
            }

            $last = $swings[count($swings) - 1];
            $lastHigh = isset(self::HIGH_TYPES[$last['type']]);
            $currentHigh = $candidate['type'] === 'STH';

            if ($currentHigh && $lastHigh) {
                if ($candidate['price'] >= $last['price']) {
                    $swings[count($swings) - 1] = $candidate;
                }
            } elseif (! $currentHigh && ! $lastHigh) {
                if ($candidate['price'] <= $last['price']) {
                    $swings[count($swings) - 1] = $candidate;
                }
            } else {
                $swings[] = $candidate;
            }
        }

        if (count($swings) < 3) {
            return [];
        }

        // Mitigation: first newer candle that trades through the level; else latest candle time.
        $latestTime = $bars[$total - 1]['time'];

        foreach ($swings as &$swing) {
            $mitigationTime = $latestTime;
            $broken = false;
            $highSwing = isset(self::HIGH_TYPES[$swing['type']]);

            for ($k = $swing['barIndex'] + 1; $k < $total; $k++) {
                $touched = $highSwing
                    ? $bars[$k]['high'] >= $swing['price']
                    : $bars[$k]['low'] <= $swing['price'];

                if ($touched) {
                    $mitigationTime = $bars[$k]['time'];
                    $broken = true;
                    break;
                }
            }

            $swing['mitigationTime'] = $mitigationTime;
            $swing['broken'] = $broken;
        }
        unset($swing);

        $count = count($swings);

        // Promote STH/STL → ITH/ITL when the swing is a strict extreme of its alternating neighbors.
        for ($i = 2; $i < $count - 2; $i++) {
            $price = $swings[$i]['price'];

            if ($swings[$i]['type'] === 'STH'
                && $price > $swings[$i - 2]['price']
                && $price > $swings[$i + 2]['price']) {
                $swings[$i]['type'] = 'ITH';
            } elseif ($swings[$i]['type'] === 'STL'
                && $price < $swings[$i - 2]['price']
                && $price < $swings[$i + 2]['price']) {
                $swings[$i]['type'] = 'ITL';
            }
        }

        // Promote ITH/ITL → LTH/LTL when they are the extreme among neighboring same-tier swings.
        for ($i = 2; $i < $count - 2; $i++) {
            $type = $swings[$i]['type'];

            if ($type !== 'ITH' && $type !== 'ITL') {
                continue;
            }

            $isHigh = $type === 'ITH';
            $tier = $isHigh ? ['ITH', 'LTH'] : ['ITL', 'LTL'];
            $previousIndex = -1;
            $nextIndex = -1;

            for ($p = $i - 2; $p >= 0; $p -= 2) {
                if (in_array($swings[$p]['type'], $tier, true)) {
                    $previousIndex = $p;
                    break;
                }
            }

            for ($n = $i + 2; $n < $count; $n += 2) {
                if (in_array($swings[$n]['type'], $tier, true)) {
                    $nextIndex = $n;
                    break;
                }
            }

            if ($previousIndex === -1 || $nextIndex === -1) {
                continue;
            }

            $price = $swings[$i]['price'];

            if ($isHigh) {
                if ($price >= $swings[$previousIndex]['price'] && $price >= $swings[$nextIndex]['price']) {
                    $swings[$i]['type'] = 'LTH';
                }
            } elseif ($price <= $swings[$previousIndex]['price'] && $price <= $swings[$nextIndex]['price']) {
                $swings[$i]['type'] = 'LTL';
            }
        }

        return array_map(fn (array $swing) => [
            'type' => $swing['type'],
            'time' => $swing['time'],
            'price' => $swing['price'],
            'mitigation_time' => $swing['mitigationTime'],
            'mitigationTime' => $swing['mitigationTime'],
            'broken' => $swing['broken'],
            'bar_index' => $swing['barIndex'],
            'barIndex' => $swing['barIndex'],
        ], $swings);
    }

    /**
     * @param  array<int, array<string, mixed>>  $levels
     * @return array<string, int>
     */
    public function summarize(array $levels): array
    {
        $counts = array_fill_keys(self::TYPES, 0);

        foreach ($levels as $level) {
            $type = (string) ($level['type'] ?? '');

            if (array_key_exists($type, $counts)) {
                $counts[$type]++;
            }
        }

        return $counts;
    }

    /**
     * @param  array<int, mixed>  $candles
     * @return array{levels: array<int, array<string, mixed>>, counts: array<string, int>, total: int, candles: int}
     */
    public function payload(array $candles, int $maxBars = 5000): array
    {
        $levels = $this->compute($candles, $maxBars);

        return [
            'levels' => $levels,
            'counts' => $this->summarize($levels),
            'total' => count($levels),
            'candles' => count($candles),
        ];
    }
}
