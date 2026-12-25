<?php

namespace Tests\Unit\Services\Chart;

use App\Services\Chart\SwingLevelsService;
use PHPUnit\Framework\TestCase;

class SwingLevelsServiceTest extends TestCase
{
    private const BASE_TIME = 1700000000;

    private function fixture(): array
    {
        $highPeaks = [110, 120, 115, 130, 119, 125, 112];
        $lowTroughs = [95, 90, 93, 85, 92, 88, 96];
        $turning = [];

        for ($k = 0; $k < 7; $k++) {
            $turning[] = ['high' => (float) $highPeaks[$k], 'low' => (float) ($highPeaks[$k] - 2)];
            $turning[] = ['high' => (float) ($lowTroughs[$k] + 3), 'low' => (float) $lowTroughs[$k]];
        }

        $bars = [0 => ['high' => 108.0, 'low' => 104.0]];

        foreach ($turning as $t => $bar) {
            $bars[1 + 2 * $t] = $bar;

            if (isset($turning[$t + 1])) {
                $next = $turning[$t + 1];
                $bars[2 + 2 * $t] = [
                    'high' => ($bar['high'] + $next['high']) / 2,
                    'low' => ($bar['low'] + $next['low']) / 2,
                ];
            }
        }

        $bars[28] = ['high' => 104.0, 'low' => 100.0];
        $bars[29] = ['high' => 104.0, 'low' => 100.0];
        ksort($bars);

        $candles = [];

        foreach ($bars as $i => $bar) {
            $candles[] = [
                'time' => self::BASE_TIME + $i * 60,
                'open' => $bar['low'],
                'high' => $bar['high'],
                'low' => $bar['low'],
                'close' => $bar['high'],
                'volume' => 1,
            ];
        }

        return $candles;
    }

    public function test_detects_all_six_swing_level_types_and_promotes_macro_extremes(): void
    {
        $levels = (new SwingLevelsService)->compute($this->fixture());

        $this->assertSame(
            ['STH', 'STL', 'ITH', 'ITL', 'STH', 'STL', 'LTH', 'LTL', 'STH', 'STL', 'ITH', 'ITL', 'STH', 'STL'],
            array_column($levels, 'type'),
        );
        $this->assertSame(
            [110.0, 95.0, 120.0, 90.0, 115.0, 93.0, 130.0, 85.0, 119.0, 92.0, 125.0, 88.0, 112.0, 96.0],
            array_column($levels, 'price'),
        );
        $this->assertSame(
            [1, 3, 5, 7, 9, 11, 13, 15, 17, 19, 21, 23, 25, 27],
            array_map(fn (array $level) => (int) (($level['time'] - self::BASE_TIME) / 60), $levels),
        );
    }

    public function test_mitigation_marks_first_sweep_and_unmitigated_extends_to_latest_candle(): void
    {
        $levels = (new SwingLevelsService)->compute($this->fixture());

        // STH 110 forms at bar index 1 and is first swept by the 120 peak candle at bar index 5.
        $this->assertSame(1, $levels[0]['bar_index']);
        $this->assertSame(self::BASE_TIME + 5 * 60, $levels[0]['mitigation_time']);
        $this->assertSame($levels[0]['mitigation_time'], $levels[0]['mitigationTime']);
        $this->assertTrue($levels[0]['broken']);

        // STL 95 is swept by the low 90 trough candle at bar index 7.
        $this->assertSame(self::BASE_TIME + 7 * 60, $levels[1]['mitigation_time']);
        $this->assertTrue($levels[1]['broken']);

        // LTH 130 never trades again — mitigated at the latest candle (bar 29) and flagged unbroken.
        $lth = collect($levels)->firstWhere('type', 'LTH');
        $this->assertSame(self::BASE_TIME + 29 * 60, $lth['mitigation_time']);
        $this->assertFalse($lth['broken']);
    }

    public function test_payload_includes_counts_and_limits_history_to_max_bars(): void
    {
        $service = new SwingLevelsService;
        $fixture = $this->fixture();

        $payload = $service->payload($fixture);

        $this->assertSame(14, $payload['total']);
        $this->assertSame(30, $payload['candles']);
        $this->assertSame(
            ['STH' => 4, 'STL' => 4, 'ITH' => 2, 'ITL' => 2, 'LTH' => 1, 'LTL' => 1],
            $payload['counts'],
        );

        $this->assertSame(
            $service->compute(array_slice($fixture, -18), 18),
            $service->compute($fixture, 18),
        );
    }

    public function test_ignores_invalid_or_short_candle_sets_and_sorts_by_time(): void
    {
        $service = new SwingLevelsService;

        $this->assertSame([], $service->compute([]));
        $this->assertSame([], $service->compute(array_slice($this->fixture(), 0, 4)));
        $this->assertSame([], $service->compute([
            ['time' => 1, 'high' => 'n/a', 'low' => 1],
            ['time' => 2, 'high' => 2, 'low' => 1],
        ]));

        $fixture = $this->fixture();
        $shuffled = array_reverse($fixture);

        $this->assertSame($service->compute($fixture), $service->compute($shuffled));
    }
}
