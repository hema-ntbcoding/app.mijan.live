<?php

namespace Tests\Unit\Services\Chart;

use App\Services\Chart\FvgZonesService;
use PHPUnit\Framework\TestCase;

class FvgZonesServiceTest extends TestCase
{
    private const BASE_TIME = 1700000000;

    private function candles(array $bars): array
    {
        $out = [];

        foreach ($bars as $i => $bar) {
            $out[] = [
                'time' => self::BASE_TIME + $i * 60,
                'open' => (float) $bar[0],
                'high' => (float) $bar[1],
                'low' => (float) $bar[2],
                'close' => (float) $bar[3],
                'volume' => 1,
            ];
        }

        return $out;
    }

    private function bullOpenFixture(): array
    {
        return $this->candles([
            [99, 100, 98, 99],
            [99, 100, 99, 99.5],
            [105, 110, 104, 109],
            [109, 116, 105, 115],
            [115, 118, 106, 117],
            [117, 120, 107, 119],
            [119, 121, 108, 120],
            [120, 122, 109, 121],
        ]);
    }

    public function test_detects_bullish_fvg_and_extends_unmitigated_zone_to_latest_candle(): void
    {
        $zones = (new FvgZonesService)->compute($this->bullOpenFixture());

        $this->assertCount(1, $zones);
        $this->assertSame('FVG_BULL', $zones[0]['type']);
        $this->assertSame(2, $zones[0]['bar_index']);
        $this->assertSame(self::BASE_TIME + 2 * 60, $zones[0]['time']);
        $this->assertSame(self::BASE_TIME + 2 * 60, $zones[0]['time_start']);
        $this->assertEquals(105.0, $zones[0]['top']);
        $this->assertEquals(100.0, $zones[0]['bottom']);
        $this->assertEquals(102.5, $zones[0]['mid']);
        $this->assertEquals(102.5, $zones[0]['mid_price']);
        $this->assertSame(self::BASE_TIME + 7 * 60, $zones[0]['mitigation_time']);
        $this->assertFalse($zones[0]['mitigated']);
        $this->assertFalse($zones[0]['is_mitigated']);
    }

    public function test_detects_bearish_fvg(): void
    {
        $zones = (new FvgZonesService)->compute($this->candles([
            [101, 102, 100, 101],
            [101, 102, 100, 101],
            [95, 96, 88, 90],
            [90, 95, 89, 90.5],
            [94, 94.5, 87, 89],
            [94, 94.5, 87, 89],
            [94, 94.5, 87, 89],
            [94, 94.5, 87, 89],
        ]));

        $zone = collect($zones)->first(fn (array $zone) => $zone['bar_index'] === 2 && $zone['type'] === 'FVG_BEAR');

        $this->assertNotNull($zone);
        $this->assertEquals(100.0, $zone['top']);
        $this->assertEquals(95.0, $zone['bottom']);
        $this->assertEquals(97.5, $zone['mid']);
        $this->assertSame(self::BASE_TIME + 7 * 60, $zone['mitigation_time']);
        $this->assertFalse($zone['mitigated']);
    }

    public function test_inverts_bullish_fvg_to_resistance_when_body_closes_below_zone(): void
    {
        $zones = (new FvgZonesService)->compute($this->candles([
            [99, 100, 98, 99],
            [99, 100, 99, 99.5],
            [105, 110, 104, 109],
            [109, 116, 105, 115],
            [105, 106, 99, 98],
            [98, 100, 97, 99],
            [99, 100, 97, 99],
            [99, 100, 97, 99],
        ]));

        $zone = collect($zones)->first(fn (array $zone) => $zone['bar_index'] === 2);

        $this->assertSame('IFVG_BEAR', $zone['type']);
        $this->assertEquals(105.0, $zone['top']);
        $this->assertEquals(100.0, $zone['bottom']);
        $this->assertSame(self::BASE_TIME + 4 * 60, $zone['mitigation_time']);
        $this->assertTrue($zone['mitigated']);
        $this->assertTrue($zone['is_mitigated']);
    }

    public function test_inverts_bearish_fvg_to_support_when_body_closes_above_zone(): void
    {
        $zones = (new FvgZonesService)->compute($this->candles([
            [101, 102, 100, 101],
            [101, 102, 100, 101],
            [95, 96, 88, 90],
            [90, 95, 89, 90.5],
            [96, 102, 95, 101],
            [101, 103, 99, 102],
            [102, 103, 100, 102],
            [102, 103, 100, 102],
        ]));

        $zone = collect($zones)->first(fn (array $zone) => $zone['bar_index'] === 2);

        $this->assertSame('IFVG_BULL', $zone['type']);
        $this->assertEquals(100.0, $zone['top']);
        $this->assertEquals(95.0, $zone['bottom']);
        $this->assertSame(self::BASE_TIME + 4 * 60, $zone['mitigation_time']);
        $this->assertTrue($zone['mitigated']);
    }

    public function test_mitigated_bearish_fvg_without_body_break_stays_bearish(): void
    {
        $zones = (new FvgZonesService)->compute($this->candles([
            [101, 102, 100, 101],
            [101, 102, 100, 101],
            [95, 96, 88, 90],
            [90, 95, 89, 90.5],
            [96, 97, 94, 98],
            [98, 99, 96, 98.5],
            [98, 99, 96, 98.5],
            [98, 99, 96, 98.5],
        ]));

        $zone = collect($zones)->first(fn (array $zone) => $zone['bar_index'] === 2);

        $this->assertSame('FVG_BEAR', $zone['type']);
        $this->assertSame(self::BASE_TIME + 4 * 60, $zone['mitigation_time']);
        $this->assertTrue($zone['mitigated']);
    }

    public function test_detects_bullish_and_bearish_volume_imbalance_as_unmitigated_mql_zones(): void
    {
        $service = new FvgZonesService;

        $bull = $service->compute($this->candles([
            [100, 101, 99, 100],
            [100, 102, 99, 100.5],
            [102, 104, 101, 103],
            [103, 105, 101, 104],
            [104, 106, 102, 105],
            [105, 107, 103, 106],
            [106, 108, 104, 107],
            [107, 109, 105, 108],
        ]));
        $bullZone = collect($bull)->first(fn (array $zone) => $zone['bar_index'] === 2 && $zone['type'] === 'VOL_IMB');

        $this->assertNotNull($bullZone);
        $this->assertEquals(102.0, $bullZone['top']);
        $this->assertEquals(100.5, $bullZone['bottom']);
        $this->assertEquals(101.25, $bullZone['mid']);
        $this->assertSame(self::BASE_TIME + 7 * 60, $bullZone['mitigation_time']);
        $this->assertFalse($bullZone['mitigated']);

        $bear = $service->compute($this->candles([
            [100, 101, 99.5, 100.5],
            [100, 101, 99.5, 100.5],
            [99, 100.2, 98, 98.5],
            [98.5, 100, 97.5, 99],
            [99, 100, 98, 99.5],
            [99, 100, 98, 99.5],
            [99, 100, 98, 99.5],
            [99, 100, 98, 99.5],
        ]));
        $bearZone = collect($bear)->first(fn (array $zone) => $zone['bar_index'] === 2 && $zone['type'] === 'VOL_IMB');

        $this->assertNotNull($bearZone);
        $this->assertEquals(100.5, $bearZone['top']);
        $this->assertEquals(99.0, $bearZone['bottom']);
        $this->assertEquals(99.75, $bearZone['mid']);
        $this->assertSame(self::BASE_TIME + 7 * 60, $bearZone['mitigation_time']);
        $this->assertFalse($bearZone['mitigated']);
    }

    public function test_payload_summarizes_counts_and_lookback_limits_history(): void
    {
        $service = new FvgZonesService;
        $fixture = $this->bullOpenFixture();

        $payload = $service->payload($fixture);
        $this->assertSame(1, $payload['total']);
        $this->assertSame(8, $payload['candles']);
        $this->assertSame(
            ['FVG_BULL' => 1, 'FVG_BEAR' => 0, 'IFVG_BULL' => 0, 'IFVG_BEAR' => 0, 'VOL_IMB' => 0],
            $payload['counts'],
        );

        $prefix = array_map(fn (array $candle) => [
            ...$candle,
            'time' => $candle['time'] - 4 * 60,
        ], array_slice($fixture, 0, 4));
        $long = array_merge($prefix, $fixture);

        $withoutIndex = fn (array $zones) => array_map(
            fn (array $zone) => array_diff_key($zone, ['bar_index' => true, 'barIndex' => true]),
            $zones,
        );

        $this->assertSame(
            $withoutIndex($service->compute(array_slice($long, -8), 5)),
            $withoutIndex($service->compute($long, 5)),
        );
    }

    public function test_ignores_short_invalid_and_unsorted_candle_sets(): void
    {
        $service = new FvgZonesService;
        $fixture = $this->bullOpenFixture();

        $this->assertSame([], $service->compute([]));
        $this->assertSame([], $service->compute(array_slice($fixture, 0, 7)));
        $this->assertSame([], $service->compute([
            ['time' => 1, 'open' => 1, 'high' => 'n/a', 'low' => 1, 'close' => 1],
            ['time' => 2, 'open' => 1, 'high' => 2, 'low' => 1, 'close' => 2],
        ]));

        $this->assertSame(
            $service->compute($fixture),
            $service->compute(array_reverse($fixture)),
        );
    }
}
