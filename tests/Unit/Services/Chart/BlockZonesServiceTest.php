<?php

namespace Tests\Unit\Services\Chart;

use App\Services\Chart\BlockZonesService;
use App\Services\Chart\FvgZonesService;
use PHPUnit\Framework\TestCase;

class BlockZonesServiceTest extends TestCase
{
    private const BASE_TIME = 1700000000;

    private function service(): BlockZonesService
    {
        return new BlockZonesService(new FvgZonesService);
    }

    /**
     * @param  array<int, array{0:float,1:float,2:float,3:float}>  $overrides  bar index => [open, high, low, close]
     * @return array<int, array{time:int, open:float, high:float, low:float, close:float}>
     */
    private function candles(array $overrides = [], int $count = 20): array
    {
        $bars = [];

        for ($i = 0; $i < $count; $i++) {
            $bars[$i] = ['open' => 100.0, 'high' => 101.0, 'low' => 100.0, 'close' => 101.0];
        }

        foreach ($overrides as $index => $bar) {
            $bars[$index] = ['open' => (float) $bar[0], 'high' => (float) $bar[1], 'low' => (float) $bar[2], 'close' => (float) $bar[3]];
        }

        $candles = [];

        foreach ($bars as $i => $bar) {
            $candles[] = [
                'time' => self::BASE_TIME + $i * 60,
                'open' => $bar['open'],
                'high' => $bar['high'],
                'low' => $bar['low'],
                'close' => $bar['close'],
                'volume' => 1,
            ];
        }

        return $candles;
    }

    private function findBlock(array $blocks, int $barIndex): ?array
    {
        foreach ($blocks as $block) {
            if ($block['bar_index'] === $barIndex) {
                return $block;
            }
        }

        return null;
    }

    public function test_detects_bullish_order_block_demand_zone_and_marks_first_sweep(): void
    {
        $blocks = $this->service()->compute($this->candles([
            5 => [100, 101, 98, 99],
            6 => [104, 106, 103, 105],
            7 => [105, 109, 103, 108],
        ]));

        $block = $this->findBlock($blocks, 5);

        $this->assertNotNull($block);
        $this->assertSame('OB_BULL', $block['type']);
        $this->assertSame('OB_BULL', $block['origin_type']);
        $this->assertSame(self::BASE_TIME + 5 * 60, $block['time']);
        $this->assertSame(self::BASE_TIME + 5 * 60, $block['time_start']);
        $this->assertEquals(100.0, $block['top']);
        $this->assertEquals(98.0, $block['bottom']);
        $this->assertEquals(99.0, $block['mid']);
        $this->assertEquals(99.0, $block['mid_price']);
        $this->assertSame(self::BASE_TIME + 8 * 60, $block['mitigation_time']);
        $this->assertTrue($block['mitigated']);
        $this->assertTrue($block['is_mitigated']);
    }

    public function test_inverts_bullish_order_block_to_bearish_breaker_on_body_close_below_zone(): void
    {
        $blocks = $this->service()->compute($this->candles([
            5 => [100, 101, 98, 99],
            6 => [104, 106, 103, 105],
            7 => [105, 109, 103, 108],
            8 => [102, 102.5, 101.5, 102],
            9 => [96, 101, 95, 96],
        ]));

        $block = $this->findBlock($blocks, 5);

        $this->assertNotNull($block);
        $this->assertSame('BREAKER_BEAR', $block['type']);
        $this->assertSame('OB_BULL', $block['origin_type']);
        $this->assertEquals(100.0, $block['top']);
        $this->assertEquals(98.0, $block['bottom']);
        $this->assertSame(self::BASE_TIME + 9 * 60, $block['mitigation_time']);
        $this->assertTrue($block['mitigated']);
    }

    public function test_detects_bearish_order_block_supply_zone(): void
    {
        $blocks = $this->service()->compute($this->candles([
            5 => [100, 103, 99, 102],
            6 => [95, 96, 94, 95.5],
            7 => [96, 98, 95, 97],
            8 => [98.5, 99, 98, 98.8],
            9 => [99, 100.5, 98.5, 99],
        ]));

        $block = $this->findBlock($blocks, 5);

        $this->assertNotNull($block);
        $this->assertSame('OB_BEAR', $block['type']);
        $this->assertEquals(103.0, $block['top']);
        $this->assertEquals(100.0, $block['bottom']);
        $this->assertEquals(101.5, $block['mid']);
        $this->assertSame(self::BASE_TIME + 9 * 60, $block['mitigation_time']);
        $this->assertTrue($block['mitigated']);
    }

    public function test_inverts_bearish_order_block_to_bullish_breaker_on_body_close_above_zone(): void
    {
        $blocks = $this->service()->compute($this->candles([
            5 => [100, 103, 99, 102],
            6 => [95, 96, 94, 95.5],
            7 => [96, 98, 95, 97],
            8 => [98.5, 98.8, 98, 98.6],
            9 => [103, 104, 102, 103.5],
        ]));

        $block = $this->findBlock($blocks, 5);

        $this->assertNotNull($block);
        $this->assertSame('BREAKER_BULL', $block['type']);
        $this->assertSame('OB_BEAR', $block['origin_type']);
        $this->assertEquals(103.0, $block['top']);
        $this->assertEquals(100.0, $block['bottom']);
        $this->assertSame(self::BASE_TIME + 9 * 60, $block['mitigation_time']);
        $this->assertTrue($block['mitigated']);
    }

    public function test_detects_bearish_rejection_block_from_upper_wick_and_keeps_unmitigated_endpoint(): void
    {
        $blocks = $this->service()->compute($this->candles([
            5 => [100, 108, 100, 102],
        ]));

        $this->assertCount(1, $blocks);
        $block = $blocks[0];

        $this->assertSame('REJECT_BEAR', $block['type']);
        $this->assertSame(5, $block['bar_index']);
        $this->assertEquals(108.0, $block['top']);
        $this->assertEquals(102.0, $block['bottom']);
        $this->assertEquals(105.0, $block['mid']);
        $this->assertSame(self::BASE_TIME + 19 * 60, $block['mitigation_time']);
        $this->assertFalse($block['mitigated']);
        $this->assertFalse($block['is_mitigated']);
    }

    public function test_detects_bullish_rejection_block_from_lower_wick_and_mitigates(): void
    {
        $blocks = $this->service()->compute($this->candles([
            5 => [102, 102, 94, 100],
        ]));

        $this->assertCount(1, $blocks);
        $block = $blocks[0];

        $this->assertSame('REJECT_BULL', $block['type']);
        $this->assertSame(5, $block['bar_index']);
        $this->assertEquals(100.0, $block['top']);
        $this->assertEquals(94.0, $block['bottom']);
        $this->assertEquals(97.0, $block['mid']);
        $this->assertSame(self::BASE_TIME + 7 * 60, $block['mitigation_time']);
        $this->assertTrue($block['mitigated']);
    }

    public function test_payload_summarizes_all_six_block_types_and_limits_history(): void
    {
        $service = $this->service();
        $fixture = $this->candles([5 => [100, 108, 100, 102]]);

        $payload = $service->payload($fixture);

        $this->assertSame(1, $payload['total']);
        $this->assertSame(20, $payload['candles']);
        $this->assertSame(
            ['OB_BULL' => 0, 'OB_BEAR' => 0, 'BREAKER_BULL' => 0, 'BREAKER_BEAR' => 0, 'REJECT_BULL' => 0, 'REJECT_BEAR' => 1],
            $payload['counts'],
        );

        $long = $this->candles([
            9 => [100, 108, 100, 102],
            25 => [100, 108, 100, 102],
        ], 40);

        $this->assertCount(2, $service->compute($long, 1000));

        $windowed = $service->compute($long, 20);
        $this->assertCount(1, $windowed);
        $this->assertSame(25, $windowed[0]['bar_index']);
    }

    public function test_ignores_short_invalid_and_unsorted_candle_sets(): void
    {
        $service = $this->service();

        $this->assertSame([], $service->compute([]));
        $this->assertSame([], $service->compute($this->candles([], 13)));
        $this->assertSame([], $service->compute([
            ['time' => 1, 'open' => 1, 'high' => 'n/a', 'low' => 1, 'close' => 1],
            ['time' => 2, 'open' => 1, 'high' => 2, 'low' => 1, 'close' => 2],
        ]));

        $fixture = $this->candles([
            5 => [100, 108, 100, 102],
        ]);

        $this->assertSame(
            $service->compute($fixture),
            $service->compute(array_reverse($fixture)),
        );
    }
}
