<?php

namespace Tests\Feature\MarketData;

use App\Enums\BidAskSource;
use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Services\MarketData\TimeframeAggregator;
use App\Support\MarketData\Timeframe;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimeframeAggregatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
    }

    private function aggregator(): TimeframeAggregator
    {
        return app(TimeframeAggregator::class);
    }

    private function btc(): Symbol
    {
        return Symbol::with('source')->where('code', 'BTCUSDT')->firstOrFail();
    }

    private function gold(): Symbol
    {
        return Symbol::with('source')->where('code', 'XAUUSD')->firstOrFail();
    }

    private function at(string $utc): CarbonImmutable
    {
        return CarbonImmutable::parse($utc, 'UTC');
    }

    private function baseCandle(Symbol $symbol, CarbonImmutable $time, array $overrides = []): MarketCandle
    {
        return MarketCandle::create(array_merge([
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'time' => $time->format('Y-m-d H:i:s'),
            'open' => 100,
            'high' => 101,
            'low' => 99,
            'close' => 100.5,
            'ask_open' => 100.2,
            'ask_high' => 101.2,
            'ask_low' => 99.2,
            'ask_close' => 100.7,
            'spread_points' => 20,
            'spread_price' => 0.2,
            'tick_volume' => 10,
            'real_volume' => 100,
            'trades_count' => 5,
            'bid_ask_source' => BidAskSource::Derived,
            'origin' => 'backfill',
            'is_final' => true,
        ], $overrides));
    }

    private function seedIncrementalCandles(Symbol $symbol, CarbonImmutable $start, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $open = 100 + $i;

            $this->baseCandle($symbol, $start->addMinutes($i), [
                'open' => $open,
                'high' => $open + 0.8,
                'low' => $open - 0.6,
                'close' => $open + 0.4,
                'ask_open' => $open + 0.2,
                'ask_high' => $open + 1.0,
                'ask_low' => $open - 0.4,
                'ask_close' => $open + 0.6,
                'tick_volume' => 10 + $i,
                'real_volume' => 100 + $i,
                'trades_count' => 5 + $i,
            ]);
        }
    }

    public function test_aggregates_base_candles_into_5m_buckets_with_bid_ask_volume_and_finality(): void
    {
        $symbol = $this->btc();
        $start = $this->at('2026-12-03 10:00:00');
        $this->seedIncrementalCandles($symbol, $start, 8); // 10:00 .. 10:07

        $candles = $this->aggregator()->aggregate($symbol, '5m', $start, $this->at('2026-12-03 10:07:00'));

        $this->assertCount(2, $candles);

        $first = $candles[0];
        $this->assertSame('2026-12-03 10:00:00', $first->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(100.0, $first->open, 0.000001);
        $this->assertEqualsWithDelta(104.8, $first->high, 0.000001);
        $this->assertEqualsWithDelta(99.4, $first->low, 0.000001);
        $this->assertEqualsWithDelta(104.4, $first->close, 0.000001);
        $this->assertEqualsWithDelta(100.2, $first->askOpen, 0.000001);
        $this->assertEqualsWithDelta(105.0, $first->askHigh, 0.000001);
        $this->assertEqualsWithDelta(99.6, $first->askLow, 0.000001);
        $this->assertEqualsWithDelta(104.6, $first->askClose, 0.000001);
        $this->assertSame(20, $first->spreadPoints);
        $this->assertEqualsWithDelta(0.2, $first->spreadPrice, 0.000001);
        $this->assertSame(60, $first->tickVolume);
        $this->assertEqualsWithDelta(510.0, $first->realVolume, 0.000001);
        $this->assertSame(35, $first->tradesCount);
        $this->assertSame(BidAskSource::Derived, $first->bidAskSource);
        $this->assertTrue($first->isFinal);
        $this->assertSame(['base_timeframe' => '1m', 'base_candles' => 5], $first->extra);

        $second = $candles[1];
        $this->assertSame('2026-12-03 10:05:00', $second->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(105.0, $second->open, 0.000001);
        $this->assertEqualsWithDelta(107.8, $second->high, 0.000001);
        $this->assertEqualsWithDelta(104.4, $second->low, 0.000001);
        $this->assertEqualsWithDelta(107.4, $second->close, 0.000001);
        $this->assertEqualsWithDelta(105.2, $second->askOpen, 0.000001);
        $this->assertEqualsWithDelta(108.0, $second->askHigh, 0.000001);
        $this->assertEqualsWithDelta(104.6, $second->askLow, 0.000001);
        $this->assertEqualsWithDelta(107.6, $second->askClose, 0.000001);
        $this->assertSame(48, $second->tickVolume);
        $this->assertEqualsWithDelta(318.0, $second->realVolume, 0.000001);
        $this->assertSame(33, $second->tradesCount);
        $this->assertFalse($second->isFinal); // bucket not fully covered yet (only up to 10:07)
        $this->assertSame(3, $second->extra['base_candles']);
    }

    public function test_aggregates_custom_minute_timeframe_with_epoch_alignment(): void
    {
        $symbol = $this->btc();

        // Anchor to an epoch-aligned 7 minute boundary so bucket starts are deterministic
        $anchor = CarbonImmutable::createFromTimestampUTC(
            intdiv($this->at('2026-12-03 10:00:00')->getTimestamp(), 420) * 420
        );

        $this->seedIncrementalCandles($symbol, $anchor, 21);

        $candles = $this->aggregator()->aggregate($symbol, '7m', $anchor, $anchor->addMinutes(20));

        $this->assertCount(3, $candles);
        $this->assertSame($anchor->format('Y-m-d H:i:s'), $candles[0]->time->format('Y-m-d H:i:s'));
        $this->assertSame($anchor->addMinutes(7)->format('Y-m-d H:i:s'), $candles[1]->time->format('Y-m-d H:i:s'));
        $this->assertSame($anchor->addMinutes(14)->format('Y-m-d H:i:s'), $candles[2]->time->format('Y-m-d H:i:s'));

        foreach ($candles as $bucket) {
            $this->assertSame(7, $bucket->extra['base_candles']);
        }

        $this->assertTrue($candles[0]->isFinal);
        $this->assertTrue($candles[1]->isFinal);
        $this->assertTrue($candles[2]->isFinal); // last base candle at anchor+20 closes exactly at anchor+21
    }

    public function test_aggregates_custom_90m_timeframe_on_utc_epoch_boundaries(): void
    {
        $symbol = $this->btc();
        $start = $this->at('2026-12-03 00:00:00');

        foreach (['00:00', '00:01', '01:29', '01:30', '02:59'] as $offset => $hhmm) {
            $this->baseCandle($symbol, $this->at("2026-12-03 {$hhmm}:00"), [
                'open' => 100 + $offset,
                'close' => 100.5 + $offset,
            ]);
        }

        $candles = $this->aggregator()->aggregate($symbol, '90m', $start, $this->at('2026-12-03 02:59:00'));

        $this->assertCount(2, $candles);
        $this->assertSame('2026-12-03 00:00:00', $candles[0]->time->format('Y-m-d H:i:s'));
        $this->assertSame(3, $candles[0]->extra['base_candles']); // 00:00, 00:01, 01:29
        $this->assertSame('2026-12-03 01:30:00', $candles[1]->time->format('Y-m-d H:i:s'));
        $this->assertSame(2, $candles[1]->extra['base_candles']); // 01:30, 02:59
    }

    public function test_daily_buckets_follow_the_symbol_trading_timezone(): void
    {
        $gold = $this->gold(); // trading timezone: Europe/Athens (UTC+2 in December)

        // 21:59 UTC = 23:59 EET on Dec 3 · 22:00 UTC = 00:00 EET on Dec 4
        $this->baseCandle($gold, $this->at('2026-12-03 21:59:00'), ['open' => 10, 'close' => 11]);
        $this->baseCandle($gold, $this->at('2026-12-03 22:00:00'), ['open' => 20, 'close' => 21]);
        $this->baseCandle($gold, $this->at('2026-12-03 22:01:00'), ['open' => 30, 'close' => 31]);

        $candles = $this->aggregator()->aggregate($gold, '1D', $this->at('2026-12-03 21:00:00'), $this->at('2026-12-03 22:30:00'));

        $this->assertCount(2, $candles);

        // Trading day Dec 3 (EET) starts at 2026-12-02 22:00 UTC
        $this->assertSame('2026-12-02 22:00:00', $candles[0]->time->format('Y-m-d H:i:s'));
        $this->assertSame(1, $candles[0]->extra['base_candles']);
        $this->assertEqualsWithDelta(10.0, $candles[0]->open, 0.000001);
        $this->assertTrue($candles[0]->isFinal);

        // Trading day Dec 4 (EET) starts at 2026-12-03 22:00 UTC
        $this->assertSame('2026-12-03 22:00:00', $candles[1]->time->format('Y-m-d H:i:s'));
        $this->assertSame(2, $candles[1]->extra['base_candles']);
        $this->assertEqualsWithDelta(20.0, $candles[1]->open, 0.000001);
        $this->assertEqualsWithDelta(31.0, $candles[1]->close, 0.000001);
        $this->assertFalse($candles[1]->isFinal);
    }

    public function test_utc_symbol_keeps_same_date_candles_in_one_daily_bucket(): void
    {
        $btc = $this->btc(); // timezone UTC

        $this->baseCandle($btc, $this->at('2026-12-03 21:59:00'));
        $this->baseCandle($btc, $this->at('2026-12-03 22:00:00'));
        $this->baseCandle($btc, $this->at('2026-12-03 22:01:00'));

        $candles = $this->aggregator()->aggregate($btc, '1D', $this->at('2026-12-03 21:00:00'), $this->at('2026-12-03 22:30:00'));

        $this->assertCount(1, $candles);
        $this->assertSame('2026-12-03 00:00:00', $candles[0]->time->format('Y-m-d H:i:s'));
        $this->assertSame(3, $candles[0]->extra['base_candles']);
    }

    public function test_weekly_buckets_start_on_monday(): void
    {
        $btc = $this->btc();

        $this->baseCandle($btc, $this->at('2026-12-02 12:00:00')); // Wednesday
        $this->baseCandle($btc, $this->at('2026-12-07 00:00:00')); // Monday

        $candles = $this->aggregator()->aggregate($btc, '1W', $this->at('2026-12-01 00:00:00'), $this->at('2026-12-10 00:00:00'));

        $this->assertCount(2, $candles);

        $firstMonday = $this->at('2026-12-02 12:00:00')->startOfWeek(Carbon::MONDAY);
        $secondMonday = $this->at('2026-12-07 00:00:00')->startOfWeek(Carbon::MONDAY);

        $this->assertSame($firstMonday->format('Y-m-d H:i:s'), $candles[0]->time->format('Y-m-d H:i:s'));
        $this->assertSame($secondMonday->format('Y-m-d H:i:s'), $candles[1]->time->format('Y-m-d H:i:s'));
        $this->assertSame(1, $candles[0]->extra['base_candles']);
        $this->assertSame(1, $candles[1]->extra['base_candles']);
    }

    public function test_large_timeframes_reuse_stored_hourly_history_and_rebuild_only_the_tail(): void
    {
        $symbol = $this->btc();
        $dayStart = $this->at('2026-12-23 00:00:00');

        for ($hour = 0; $hour < 24; $hour++) {
            MarketCandle::create([
                'symbol_id' => $symbol->id,
                'timeframe' => '1h',
                'time' => $dayStart->addHours($hour)->format('Y-m-d H:i:s'),
                'open' => 100 + $hour,
                'high' => 101 + $hour,
                'low' => 99 + $hour,
                'close' => 100.5 + $hour,
                'tick_volume' => 10,
                'bid_ask_source' => BidAskSource::None,
                'origin' => 'backfill',
                'is_final' => true,
            ]);
        }

        for ($minute = 0; $minute < 60; $minute++) {
            $this->baseCandle($symbol, $this->at('2026-12-24 00:00:00')->addMinutes($minute), [
                'open' => 200 + $minute,
                'high' => 201 + $minute,
                'low' => 199 + $minute,
                'close' => 200.5 + $minute,
                'tick_volume' => 10,
            ]);
        }

        $candles = $this->aggregator()->aggregate($symbol, '1D', $dayStart, $this->at('2026-12-24 01:00:00'));

        $this->assertCount(2, $candles);

        $first = $candles[0];
        $this->assertSame('2026-12-23 00:00:00', $first->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(100.0, $first->open, 0.000001);
        $this->assertEqualsWithDelta(124.0, $first->high, 0.000001);
        $this->assertEqualsWithDelta(99.0, $first->low, 0.000001);
        $this->assertEqualsWithDelta(123.5, $first->close, 0.000001);
        $this->assertSame(240, $first->tickVolume);
        $this->assertTrue($first->isFinal);

        $tail = $candles[1];
        $this->assertSame('2026-12-24 00:00:00', $tail->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(200.0, $tail->open, 0.000001);
        $this->assertEqualsWithDelta(260.0, $tail->high, 0.000001);
        $this->assertEqualsWithDelta(199.0, $tail->low, 0.000001);
        $this->assertEqualsWithDelta(259.5, $tail->close, 0.000001);
        $this->assertSame(600, $tail->tickVolume);
        $this->assertFalse($tail->isFinal);

        $replay = $this->aggregator()->aggregateAsOf($symbol, '1D', $dayStart, $this->at('2026-12-24 00:30:00'));

        $this->assertCount(2, $replay);
        $this->assertEqualsWithDelta(229.5, $replay[1]->close, 0.000001);
        $this->assertEqualsWithDelta(230.0, $replay[1]->high, 0.000001);
        $this->assertSame(300, $replay[1]->tickVolume);
        $this->assertFalse($replay[1]->isFinal);
    }

    public function test_mixed_ask_data_degrades_to_derived_and_bid_only_buckets_to_none(): void
    {
        $symbol = $this->btc();
        $start = $this->at('2026-12-03 11:00:00');

        // Bucket 11:00 → one candle with derived ask + one bid-only candle
        $this->baseCandle($symbol, $start, ['ask_open' => 100.2, 'ask_high' => 101.2, 'ask_low' => 99.2, 'ask_close' => 100.7]);
        $this->baseCandle($symbol, $start->addMinute(), [
            'ask_open' => null, 'ask_high' => null, 'ask_low' => null, 'ask_close' => null,
            'spread_points' => null, 'spread_price' => null,
            'bid_ask_source' => BidAskSource::None,
        ]);

        // Bucket 11:05 → bid-only candles
        foreach ([5, 6, 7, 8, 9] as $minute) {
            $this->baseCandle($symbol, $start->addMinutes($minute), [
                'ask_open' => null, 'ask_high' => null, 'ask_low' => null, 'ask_close' => null,
                'spread_points' => null, 'spread_price' => null,
                'bid_ask_source' => BidAskSource::None,
                'tick_volume' => null, 'real_volume' => null, 'trades_count' => null,
            ]);
        }

        $candles = $this->aggregator()->aggregate($symbol, '5m', $start, $start->addMinutes(9));

        $this->assertCount(2, $candles);

        $mixed = $candles[0];
        $this->assertSame(BidAskSource::Derived, $mixed->bidAskSource);
        $this->assertTrue($mixed->hasAskSide());
        $this->assertEqualsWithDelta(100.2, $mixed->askOpen, 0.000001);
        $this->assertEqualsWithDelta(101.2, $mixed->askHigh, 0.000001);
        $this->assertEqualsWithDelta(100.7, $mixed->askClose, 0.000001);
        $this->assertSame(20, $mixed->spreadPoints);

        $bidOnly = $candles[1];
        $this->assertSame(BidAskSource::None, $bidOnly->bidAskSource);
        $this->assertFalse($bidOnly->hasAskSide());
        $this->assertNull($bidOnly->askOpen);
        $this->assertNull($bidOnly->spreadPrice);
        $this->assertNull($bidOnly->tickVolume);
        $this->assertNull($bidOnly->realVolume);
        $this->assertNull($bidOnly->tradesCount);
        $this->assertTrue($bidOnly->isFinal);
    }

    public function test_base_timeframe_returns_stored_candles_unchanged(): void
    {
        $symbol = $this->btc();
        $start = $this->at('2026-12-03 12:00:00');

        $this->baseCandle($symbol, $start, ['is_final' => true]);
        $this->baseCandle($symbol, $start->addMinute(), ['is_final' => false]);

        $candles = $this->aggregator()->aggregate($symbol, '1m', $start, $start->addMinutes(5));

        $this->assertCount(2, $candles);
        $this->assertSame('2026-12-03 12:00:00', $candles[0]->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(100.0, $candles[0]->open, 0.000001);
        $this->assertEqualsWithDelta(100.2, $candles[0]->askOpen, 0.000001);
        $this->assertSame(BidAskSource::Derived, $candles[0]->bidAskSource);
        $this->assertTrue($candles[0]->isFinal);
        $this->assertFalse($candles[1]->isFinal);
        $this->assertSame(['base_timeframe' => '1m', 'base_candles' => 1], $candles[0]->extra);
    }

    public function test_rejects_timeframes_smaller_than_the_configured_base(): void
    {
        config()->set('market.base_timeframe', '5m');

        $this->expectException(UnsupportedTimeframeException::class);
        $this->expectExceptionMessage('smaller than the base timeframe');

        $this->aggregator()->aggregate($this->btc(), '1m', $this->at('2026-12-03 10:00:00'), $this->at('2026-12-03 10:05:00'));
    }

    public function test_aggregates_calendar_month_buckets_across_a_month_boundary(): void
    {
        $symbol = $this->btc();

        $this->baseCandle($symbol, $this->at('2026-01-31 23:58:00'), ['open' => 100, 'high' => 101, 'low' => 99, 'close' => 100.5]);
        $this->baseCandle($symbol, $this->at('2026-01-31 23:59:00'), ['open' => 100.5, 'high' => 102, 'low' => 100, 'close' => 101.5]);
        $this->baseCandle($symbol, $this->at('2026-02-01 00:00:00'), ['open' => 101.5, 'high' => 103, 'low' => 101, 'close' => 102.5]);
        $this->baseCandle($symbol, $this->at('2026-02-01 00:01:00'), ['open' => 102.5, 'high' => 104, 'low' => 102, 'close' => 103.5]);

        $candles = $this->aggregator()->aggregate(
            $symbol,
            '1M',
            $this->at('2026-01-31 23:58:00'),
            $this->at('2026-02-01 00:01:00')
        );

        $this->assertCount(2, $candles);

        $january = $candles[0];
        $this->assertSame('2026-01-01 00:00:00', $january->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(100.0, $january->open, 0.000001);
        $this->assertEqualsWithDelta(102.0, $january->high, 0.000001);
        $this->assertEqualsWithDelta(99.0, $january->low, 0.000001);
        $this->assertEqualsWithDelta(101.5, $january->close, 0.000001);
        $this->assertTrue($january->isFinal);
        $this->assertSame(2, $january->extra['base_candles']);

        $february = $candles[1];
        $this->assertSame('2026-02-01 00:00:00', $february->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(101.5, $february->open, 0.000001);
        $this->assertEqualsWithDelta(104.0, $february->high, 0.000001);
        $this->assertEqualsWithDelta(101.0, $february->low, 0.000001);
        $this->assertEqualsWithDelta(103.5, $february->close, 0.000001);
        $this->assertFalse($february->isFinal);
    }

    public function test_calendar_month_and_year_bucket_alignment(): void
    {
        $aggregator = $this->aggregator();
        $twoMonths = Timeframe::parse('2M');
        $twoYears = Timeframe::parse('2Y');

        $febMid = $this->at('2026-02-15 12:00:00');
        $bucket = $aggregator->bucketStart($febMid, $twoMonths, 'UTC');

        $this->assertSame('2026-01-01 00:00:00', $bucket->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-01 00:00:00', $aggregator->nextBucketStart($bucket, $twoMonths, 'UTC')->format('Y-m-d H:i:s'));

        $yearBucket = $aggregator->bucketStart($this->at('2026-12-25 00:00:00'), $twoYears, 'UTC');

        $this->assertSame('2026-01-01 00:00:00', $yearBucket->format('Y-m-d H:i:s'));
        $this->assertSame('2028-01-01 00:00:00', $aggregator->nextBucketStart($yearBucket, $twoYears, 'UTC')->format('Y-m-d H:i:s'));
    }
}
