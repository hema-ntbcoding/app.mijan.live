<?php

namespace App\Services\Chart;

/**
 * Server-side parity port of the MQL5 SMC Visual Engine institutional blocks
 * detector (SMC_Engine/Core/OrderBlocks.mqh): validated bullish/bearish order
 * blocks (demand / supply), breaker blocks (order-block inversion on a body
 * close beyond the zone) and rejection blocks (wick absorption), with MQL
 * ray-traced mitigation starting two bars after the origin candle.
 */
class BlockZonesService
{
    public const TYPES = ['OB_BULL', 'OB_BEAR', 'BREAKER_BULL', 'BREAKER_BEAR', 'REJECT_BULL', 'REJECT_BEAR'];

    private const DEMAND_TYPES = ['OB_BULL' => true, 'BREAKER_BULL' => true, 'REJECT_BULL' => true];

    private const SUPPLY_TYPES = ['OB_BEAR' => true, 'BREAKER_BEAR' => true, 'REJECT_BEAR' => true];

    public function __construct(private readonly FvgZonesService $fvgZones) {}

    /**
     * @param  array<int, mixed>  $candles  chronological (oldest → newest)
     * @return array<int, array<string, mixed>> blocks oldest → newest (MQL scan order)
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

        if ($total < 14) {
            return [];
        }

        usort($valid, fn (array $a, array $b) => $a['time'] <=> $b['time']);

        $maxBars = max(1, $maxBars);
        $limit = min($total - 4, $maxBars);

        if ($limit < 10) {
            return [];
        }

        $latestTime = $valid[$total - 1]['time'];

        $confirmedFvg = [];

        foreach ($this->fvgZones->compute($valid, $maxBars) as $zone) {
            $type = (string) ($zone['type'] ?? '');

            if ($type !== 'FVG_BULL' && $type !== 'FVG_BEAR') {
                continue;
            }

            $timeStart = $zone['timeStart'] ?? $zone['time_start'] ?? $zone['time'] ?? null;

            if (is_numeric($timeStart)) {
                $confirmedFvg[$type.'@'.(int) $timeStart] = true;
            }
        }

        $blocks = [];

        // Mirrors the MQL5 series loop i = limit..3 (oldest → newest; three newest bars stay reserved).
        for ($i = $limit; $i >= 3; $i--) {
            $center = $total - 1 - $i;
            $bar = $valid[$center];
            $next1 = $valid[$center + 1];
            $next2 = $valid[$center + 2];

            // 1) Bullish Order Block (Demand): bearish candle before a confirmed bullish FVG.
            if ($bar['close'] < $bar['open']) {
                if ($next1['close'] > $bar['high'] || $next2['close'] > $bar['high']) {
                    if (isset($confirmedFvg['FVG_BULL@'.$next1['time']])) {
                        $blocks[] = $this->addBlock($valid, $total, $latestTime, $center, max($bar['open'], $bar['close']), $bar['low'], 'OB_BULL');
                    }
                }
            }

            // 2) Bearish Order Block (Supply): bullish candle before a confirmed bearish FVG.
            if ($bar['close'] > $bar['open']) {
                if ($next1['close'] < $bar['low'] || $next2['close'] < $bar['low']) {
                    if (isset($confirmedFvg['FVG_BEAR@'.$next1['time']])) {
                        $blocks[] = $this->addBlock($valid, $total, $latestTime, $center, $bar['high'], min($bar['open'], $bar['close']), 'OB_BEAR');
                    }
                }
            }

            // 3) Rejection Blocks (wick absorption): body/range ratio ≥ 2.5 with a dominant wick.
            $bodyRange = abs($bar['close'] - $bar['open']);
            $totalRange = $bar['high'] - $bar['low'];

            if ($bodyRange > 0 && ($totalRange / $bodyRange) >= 2.5) {
                $upperWick = $bar['high'] - max($bar['open'], $bar['close']);
                $lowerWick = min($bar['open'], $bar['close']) - $bar['low'];

                if ($upperWick > ($totalRange * 0.5)) {
                    $blocks[] = $this->addBlock($valid, $total, $latestTime, $center, $bar['high'], max($bar['open'], $bar['close']), 'REJECT_BEAR');
                } elseif ($lowerWick > ($totalRange * 0.5)) {
                    $blocks[] = $this->addBlock($valid, $total, $latestTime, $center, min($bar['open'], $bar['close']), $bar['low'], 'REJECT_BULL');
                }
            }
        }

        return $blocks;
    }

    /**
     * @param  array<int, array{time:int,open:float,high:float,low:float,close:float}>  $bars
     * @return array<string, mixed>
     */
    protected function addBlock(array $bars, int $total, int $latestTime, int $center, float $top, float $bottom, string $initialType): array
    {
        $type = $initialType;
        $mitigationTime = $latestTime;
        $mitigated = false;
        $demand = isset(self::DEMAND_TYPES[$initialType]);
        $supply = isset(self::SUPPLY_TYPES[$initialType]);

        // MQL ray-trace starts two series bars after the origin candle.
        for ($j = $center + 2; $j < $total; $j++) {
            if ($demand) {
                if ($bars[$j]['low'] <= $top) {
                    $mitigationTime = $bars[$j]['time'];
                    $mitigated = true;

                    if ($initialType === 'OB_BULL' && $bars[$j]['close'] < $bottom) {
                        $type = 'BREAKER_BEAR';
                    }

                    break;
                }
            } elseif ($supply && $bars[$j]['high'] >= $bottom) {
                $mitigationTime = $bars[$j]['time'];
                $mitigated = true;

                if ($initialType === 'OB_BEAR' && $bars[$j]['close'] > $top) {
                    $type = 'BREAKER_BULL';
                }

                break;
            }
        }

        $mid = ($top + $bottom) / 2.0;

        return [
            'type' => $type,
            'origin_type' => $initialType,
            'originType' => $initialType,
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
            'isMitigated' => $mitigated,
            'bar_index' => $center,
            'barIndex' => $center,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array<string, int>
     */
    public function summarize(array $blocks): array
    {
        $counts = array_fill_keys(self::TYPES, 0);

        foreach ($blocks as $block) {
            $type = (string) ($block['type'] ?? '');

            if (array_key_exists($type, $counts)) {
                $counts[$type]++;
            }
        }

        return $counts;
    }

    /**
     * @param  array<int, mixed>  $candles
     * @return array{blocks: array<int, array<string, mixed>>, counts: array<string, int>, total: int, candles: int}
     */
    public function payload(array $candles, int $maxBars = 1000): array
    {
        $blocks = $this->compute($candles, $maxBars);

        return [
            'blocks' => $blocks,
            'counts' => $this->summarize($blocks),
            'total' => count($blocks),
            'candles' => count($candles),
        ];
    }
}
