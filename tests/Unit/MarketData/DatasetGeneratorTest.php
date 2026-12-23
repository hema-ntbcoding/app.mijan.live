<?php

namespace Tests\Unit\MarketData;

use App\Enums\BidAskSource;
use App\Services\Datasets\DatasetGenerator;
use App\Services\MarketData\DTO\CandleData;
use App\Support\MarketData\Timeframe;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Tests\TestCase;

class DatasetGeneratorTest extends TestCase
{
    private function generator(): DatasetGenerator
    {
        return app(DatasetGenerator::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<int, CandleData>
     */
    private function generateCandles(array $overrides = []): array
    {
        $spec = array_merge([
            'start_at' => CarbonImmutable::parse('1995-01-02 00:00:00', 'UTC'),
            'count' => 50,
            'seed' => 42,
            'generator_type' => 'random_walk',
            'params' => [],
            'timeframe' => Timeframe::parse('1m'),
        ], $overrides);

        return iterator_to_array($this->generator()->stream($spec), false);
    }

    /**
     * @param  array<int, CandleData>  $candles
     * @return array<int, array<int, mixed>>
     */
    private function fingerprint(array $candles): array
    {
        return array_map(fn (CandleData $c) => [
            $c->time->format('Y-m-d H:i:s'),
            $c->open, $c->high, $c->low, $c->close,
            $c->askOpen, $c->askHigh, $c->askLow, $c->askClose,
            $c->spreadPoints, $c->spreadPrice,
            $c->tickVolume, $c->realVolume, $c->tradesCount,
            $c->bidAskSource->value, $c->isFinal, $c->extra,
        ], $candles);
    }

    public function test_same_seed_produces_identical_candles(): void
    {
        $this->assertSame($this->fingerprint($this->generateCandles()), $this->fingerprint($this->generateCandles()));
    }

    public function test_different_seed_produces_different_candles(): void
    {
        $this->assertNotSame($this->fingerprint($this->generateCandles()), $this->fingerprint($this->generateCandles(['seed' => 43])));
    }

    public function test_random_walk_respects_ohlc_invariants_bid_ask_and_volumes(): void
    {
        $start = CarbonImmutable::parse('1995-01-02 00:00:00', 'UTC');
        $candles = $this->generateCandles(['count' => 80, 'params' => ['start_price' => 1000, 'spread_price' => 0.2, 'spread_points' => 20, 'volatility' => 0.002]]);

        $this->assertCount(80, $candles);
        $this->assertSame('1995-01-02 00:00:00', $candles[0]->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(1000.0, $candles[0]->open, 0.000001);

        foreach ($candles as $i => $candle) {
            $this->assertSame($start->addMinutes($i)->format('Y-m-d H:i:s'), $candle->time->format('Y-m-d H:i:s'));
            $this->assertGreaterThan(0, $candle->low);
            $this->assertGreaterThanOrEqual(max($candle->open, $candle->close), $candle->high);
            $this->assertLessThanOrEqual(min($candle->open, $candle->close), $candle->low);
            $this->assertGreaterThanOrEqual($candle->low, $candle->high);

            // continuous price path: each candle opens at the previous close (no gaps unless injected)
            if ($i > 0) {
                $this->assertEqualsWithDelta($candles[$i - 1]->close, $candle->open, 0.000001);
            }

            $this->assertEqualsWithDelta($candle->open + 0.2, $candle->askOpen, 0.000001);
            $this->assertEqualsWithDelta($candle->high + 0.2, $candle->askHigh, 0.000001);
            $this->assertEqualsWithDelta($candle->low + 0.2, $candle->askLow, 0.000001);
            $this->assertEqualsWithDelta($candle->close + 0.2, $candle->askClose, 0.000001);
            $this->assertSame(20, $candle->spreadPoints);
            $this->assertEqualsWithDelta(0.2, $candle->spreadPrice, 0.000001);
            $this->assertSame(BidAskSource::Derived, $candle->bidAskSource);
            $this->assertTrue($candle->hasAskSide());
            $this->assertGreaterThan(0, $candle->realVolume);
            $this->assertGreaterThanOrEqual(1, $candle->tickVolume);
            $this->assertGreaterThanOrEqual(1, $candle->tradesCount);
            $this->assertTrue($candle->isFinal);
            $this->assertSame('random_walk', $candle->extra['generator']);
        }
    }

    public function test_zero_spread_produces_bid_only_candles(): void
    {
        $candles = $this->generateCandles(['count' => 5, 'params' => ['spread_price' => 0]]);

        foreach ($candles as $candle) {
            $this->assertNull($candle->askOpen);
            $this->assertNull($candle->askHigh);
            $this->assertNull($candle->askLow);
            $this->assertNull($candle->askClose);
            $this->assertNull($candle->spreadPrice);
            $this->assertNull($candle->spreadPoints);
            $this->assertSame(BidAskSource::None, $candle->bidAskSource);
            $this->assertFalse($candle->hasAskSide());
        }
    }

    public function test_trend_presets_move_price_in_their_direction(): void
    {
        $seed = 7;
        $up = $this->generateCandles(['count' => 200, 'seed' => $seed, 'generator_type' => 'trend_up']);
        $down = $this->generateCandles(['count' => 200, 'seed' => $seed, 'generator_type' => 'trend_down']);

        $this->assertGreaterThan(1000.0, end($up)->close);
        $this->assertLessThan(1000.0, end($down)->close);
        $this->assertGreaterThan(end($down)->close, end($up)->close);
    }

    public function test_ranging_preset_stays_stable_around_start_price(): void
    {
        $candles = $this->generateCandles(['count' => 300, 'seed' => 11, 'generator_type' => 'ranging']);

        foreach ($candles as $candle) {
            $this->assertLessThan(0.12, abs($candle->close / 1000.0 - 1.0));
        }
    }

    public function test_crash_preset_injects_a_flash_crash_with_recovery_gap(): void
    {
        $candles = $this->generateCandles(['count' => 100, 'seed' => 21, 'generator_type' => 'crash']);

        $crashIndex = (int) floor(0.6 * 99);
        $crash = $candles[$crashIndex];

        $this->assertEqualsWithDelta($crash->open * 0.92, $crash->close, 0.0001);
        $this->assertLessThanOrEqual($crash->close, $crash->low);

        // revert 30% of the crash via the next candle's open gap
        $next = $candles[$crashIndex + 1];
        $this->assertEqualsWithDelta($crash->close * (1 + 0.08 * 0.3), $next->open, 0.0001);
    }

    public function test_events_can_inject_gap_and_crash_at_specific_candles_and_fraction(): void
    {
        $candles = $this->generateCandles([
            'count' => 30,
            'params' => [
                'events' => [
                    ['type' => 'gap_down', 'at_candle' => 5, 'pct' => 0.05],
                    ['type' => 'flash_crash', 'at_candle' => 12, 'pct' => 0.08],
                    ['type' => 'pump', 'at_fraction' => 0.5, 'pct' => 0.1],
                ],
            ],
        ]);

        // gap down: candle opens 5% below previous close
        $this->assertEqualsWithDelta($candles[4]->close * 0.95, $candles[5]->open, 0.0001);

        // flash crash: body closes 8% below open, wick extends lower
        $crash = $candles[12];
        $this->assertEqualsWithDelta($crash->open * 0.92, $crash->close, 0.0001);
        $this->assertLessThan($crash->close, $crash->low);

        // pump at 50% of 30 candles → index floor(0.5 * 29) = 14
        $pump = $candles[14];
        $this->assertEqualsWithDelta($pump->open * 1.1, $pump->close, 0.0001);
    }

    public function test_rejects_unknown_type_invalid_events_and_bad_counts(): void
    {
        $cases = [
            ['generator_type' => 'moon_shot'],
            ['count' => 0],
            ['params' => ['events' => [['type' => 'rug_pull', 'at_candle' => 1, 'pct' => 0.1]]]],
            ['params' => ['events' => [['type' => 'gap_down', 'at_candle' => 1, 'pct' => 0]]]],
            ['params' => ['events' => [['type' => 'gap_down', 'at_candle' => 99, 'pct' => 0.1]]]],
            ['params' => ['events' => [['type' => 'gap_down', 'pct' => 0.1]]]],
        ];

        foreach ($cases as $override) {
            try {
                $this->generateCandles($override);
                $this->fail('Invalid dataset spec was accepted: '.json_encode($override));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
