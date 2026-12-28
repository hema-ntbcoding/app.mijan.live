<?php

namespace Tests\Feature\Chart;

use App\Enums\BidAskSource;
use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Models\User;
use App\Services\MarketData\TickStore;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChartReplayTest extends TestCase
{
    use RefreshDatabase;

    private User $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
        $this->trader = User::factory()->create(['role' => 'trader']);
    }

    private function btc(): Symbol
    {
        return Symbol::with('source')->where('code', 'BTCUSDT')->firstOrFail();
    }

    private function seedMinuteSeries(CarbonImmutable $start, int $count, float $base = 100.0): void
    {
        $symbol = $this->btc();

        for ($i = 0; $i < $count; $i++) {
            $open = $base + $i;
            $time = $start->addMinutes($i);

            MarketCandle::create([
                'symbol_id' => $symbol->id,
                'timeframe' => '1m',
                'time' => $time->format('Y-m-d H:i:s'),
                'open' => $open,
                'high' => $open + 1,
                'low' => $open - 1,
                'close' => $open + 0.5,
                'tick_volume' => 100 + $i,
                'real_volume' => 10 + $i,
                'bid_ask_source' => BidAskSource::None,
                'origin' => 'backfill',
                'is_final' => true,
            ]);
        }
    }

    private function instrumentKey(): string
    {
        return 'symbol:'.$this->btc()->id;
    }

    public function test_replay_15m_partial_candle_uses_only_revealed_1m_candles(): void
    {
        $start = CarbonImmutable::parse('2025-01-01 11:00:00', 'UTC');
        $this->seedMinuteSeries($start, 15);

        $asOf = $start->addMinutes(11)->getTimestamp(); // 11:11 UTC, 4 minutes left in 11:00–11:15 bucket

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '15m',
            'as_of' => $asOf,
            'limit' => 50,
        ]));

        $response->assertOk();
        $payload = $response->json();

        $this->assertSame('15m', $payload['timeframe']);
        $this->assertTrue($payload['replay']['partial']);
        $this->assertSame(240, $payload['replay']['remaining_seconds']);
        $this->assertSame($start->getTimestamp(), $payload['replay']['bucket_start']);
        $this->assertSame($start->addMinutes(15)->getTimestamp(), $payload['replay']['bucket_end']);
        $this->assertCount(1, $payload['candles']);

        $candle = $payload['candles'][0];
        $this->assertSame($start->getTimestamp(), $candle['time']);
        $this->assertSame(100.0, (float) $candle['open']);
        $this->assertSame(111.0, (float) $candle['high']); // future 11:11–11:14 highs (112–115) excluded
        $this->assertSame(99.0, (float) $candle['low']);
        $this->assertSame(110.5, (float) $candle['close']);
        $this->assertFalse((bool) $candle['is_final']);
    }

    public function test_replay_switching_timeframes_keeps_same_cursor_and_never_leaks_future(): void
    {
        $start = CarbonImmutable::parse('2025-01-01 11:00:00', 'UTC');
        $this->seedMinuteSeries($start, 20);
        $asOf = $start->addMinutes(11)->getTimestamp();

        $oneMinute = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '1m',
            'as_of' => $asOf,
            'limit' => 50,
        ]))->assertOk()->json();

        $this->assertCount(11, $oneMinute['candles']);
        $this->assertSame($start->addMinutes(10)->getTimestamp(), end($oneMinute['candles'])['time']);
        $this->assertSame($asOf, $oneMinute['replay']['as_of']);

        $fiveMinute = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '5m',
            'as_of' => $asOf,
            'limit' => 50,
        ]))->assertOk()->json();

        $this->assertSame($asOf, $fiveMinute['replay']['as_of']);
        $this->assertTrue($fiveMinute['replay']['partial']);
        $this->assertSame($start->addMinutes(10)->getTimestamp(), end($fiveMinute['candles'])['time']);
        $this->assertSame(110.0, (float) end($fiveMinute['candles'])['open']);
        $this->assertSame(110.5, (float) end($fiveMinute['candles'])['close']);
        $this->assertSame(240, $fiveMinute['replay']['remaining_seconds']);
    }

    public function test_replay_pagination_and_bounds_respect_history_range(): void
    {
        $start = CarbonImmutable::parse('2025-01-01 10:50:00', 'UTC');
        $this->seedMinuteSeries($start, 30);

        $bounds = $this->actingAs($this->trader)->getJson(route('chart.data.replay.bounds', [
            'instrument' => $this->instrumentKey(),
        ]))->assertOk()->json();

        $this->assertSame($start->getTimestamp(), $bounds['min']);
        $this->assertSame($start->addMinutes(29)->getTimestamp(), $bounds['max']);
        $this->assertSame($start->addMinutes(28)->getTimestamp(), $bounds['previous']);

        $page = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '1m',
            'as_of' => $start->addMinutes(15)->getTimestamp(),
            'limit' => 3,
        ]))->assertOk()->json();

        $this->assertCount(3, $page['candles']);
        $this->assertSame($start->addMinutes(12)->getTimestamp(), $page['candles'][0]['time']);
        $this->assertSame($start->addMinutes(14)->getTimestamp(), $page['candles'][2]['time']);
        $this->assertTrue($page['has_more']);

        $older = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '1m',
            'as_of' => $start->addMinutes(15)->getTimestamp(),
            'before' => $start->addMinutes(12)->getTimestamp(),
            'limit' => 3,
        ]))->assertOk()->json();

        $this->assertCount(3, $older['candles']);
        $this->assertSame($start->addMinutes(9)->getTimestamp(), $older['candles'][0]['time']);
        $this->assertSame($start->addMinutes(11)->getTimestamp(), $older['candles'][2]['time']);
        $this->assertSame($start->addMinutes(15)->getTimestamp(), $older['replay']['as_of']);
    }

    public function test_replay_uses_stored_completed_candles_and_builds_current_bucket_from_1m(): void
    {
        $symbol = $this->btc();
        $hourStart = CarbonImmutable::parse('2025-01-01 11:00:00', 'UTC');

        MarketCandle::create([
            'symbol_id' => $symbol->id,
            'timeframe' => '1h',
            'time' => $hourStart->subHour()->format('Y-m-d H:i:s'),
            'open' => 500,
            'high' => 510,
            'low' => 490,
            'close' => 505,
            'real_volume' => 50,
            'bid_ask_source' => BidAskSource::None,
            'origin' => 'backfill',
            'is_final' => true,
        ]);

        $this->seedMinuteSeries($hourStart, 15);
        $asOf = $hourStart->addMinutes(11)->getTimestamp();

        $payload = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '1h',
            'as_of' => $asOf,
            'limit' => 5,
        ]))->assertOk()->json();

        $this->assertCount(2, $payload['candles']);
        $this->assertSame($hourStart->subHour()->getTimestamp(), $payload['candles'][0]['time']);
        $this->assertSame(500.0, (float) $payload['candles'][0]['open']);
        $this->assertSame(510.0, (float) $payload['candles'][0]['high']);

        $partial = $payload['candles'][1];
        $this->assertSame($hourStart->getTimestamp(), $partial['time']);
        $this->assertSame(100.0, (float) $partial['open']);
        $this->assertSame(111.0, (float) $partial['high']);
        $this->assertSame(99.0, (float) $partial['low']);
        $this->assertSame(110.5, (float) $partial['close']);
        $this->assertFalse((bool) $partial['is_final']);
        $this->assertTrue($payload['replay']['partial']);
        $this->assertSame(2940, $payload['replay']['remaining_seconds']);
    }

    public function test_replay_falls_back_to_base_aggregation_when_stored_higher_timeframe_is_stale(): void
    {
        $symbol = $this->btc();
        $start = CarbonImmutable::parse('2025-01-01 10:00:00', 'UTC');

        MarketCandle::create([
            'symbol_id' => $symbol->id,
            'timeframe' => '1h',
            'time' => $start->subHour()->format('Y-m-d H:i:s'),
            'open' => 999,
            'high' => 999,
            'low' => 999,
            'close' => 999,
            'bid_ask_source' => BidAskSource::None,
            'origin' => 'backfill',
            'is_final' => true,
        ]);

        $this->seedMinuteSeries($start, 71); // 10:00 .. 11:10
        $asOf = CarbonImmutable::parse('2025-01-01 11:11:00', 'UTC')->getTimestamp();

        $payload = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '1h',
            'as_of' => $asOf,
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertCount(3, $payload['candles']);
        $this->assertSame($start->subHour()->getTimestamp(), $payload['candles'][0]['time']);
        $this->assertSame($start->getTimestamp(), $payload['candles'][1]['time']);
        $this->assertSame(100.0, (float) $payload['candles'][1]['open']);
        $this->assertSame(159.5, (float) $payload['candles'][1]['close']);
        $this->assertSame($start->addHour()->getTimestamp(), $payload['candles'][2]['time']);
        $this->assertFalse((bool) $payload['candles'][2]['is_final']);
    }

    public function test_replay_step_metadata_reports_next_available_candle_and_end_of_history(): void
    {
        $start = CarbonImmutable::parse('2025-01-01 11:00:00', 'UTC');
        $this->seedMinuteSeries($start, 5);

        $step = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '1m',
            'as_of' => $start->addMinutes(3)->getTimestamp(),
            'limit' => 2,
        ]))->assertOk()->json();

        $this->assertSame($start->addMinutes(3)->getTimestamp(), $step['replay']['next_time']);

        MarketCandle::query()
            ->where('symbol_id', $this->btc()->id)
            ->where('timeframe', '1m')
            ->where('time', $start->addMinutes(2)->format('Y-m-d H:i:s'))
            ->delete();

        $gapStep = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '1m',
            'as_of' => $start->addMinutes(3)->getTimestamp(),
            'limit' => 2,
        ]))->assertOk()->json();

        $this->assertSame($start->addMinutes(1)->getTimestamp(), end($gapStep['candles'])['time']);
        $this->assertSame($start->addMinutes(3)->getTimestamp(), $gapStep['replay']['next_time']);

        $endStep = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $this->instrumentKey(),
            'timeframe' => '1m',
            'as_of' => $start->addMinutes(6)->getTimestamp(),
            'limit' => 2,
        ]))->assertOk()->json();

        $this->assertNull($endStep['replay']['next_time']);
    }

    public function test_replay_availability_reports_exact_gaps_and_nearest_candles(): void
    {
        $start = CarbonImmutable::parse('2025-01-01 10:50:00', 'UTC');
        $this->seedMinuteSeries($start, 5);

        $symbol = $this->btc();
        MarketCandle::query()
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1m')
            ->where('time', $start->addMinutes(2)->format('Y-m-d H:i:s'))
            ->delete();

        $url = route('chart.data.replay.availability');

        $exact = $this->actingAs($this->trader)->getJson($url.'?'.http_build_query([
            'instrument' => $this->instrumentKey(),
            'at' => $start->addMinute()->getTimestamp(),
        ]))->assertOk()->json();

        $this->assertTrue($exact['available']);
        $this->assertTrue($exact['in_bounds']);
        $this->assertSame($start->getTimestamp(), $exact['min']);
        $this->assertSame($start->addMinutes(4)->getTimestamp(), $exact['max']);

        $missing = $this->actingAs($this->trader)->getJson($url.'?'.http_build_query([
            'instrument' => $this->instrumentKey(),
            'at' => $start->addMinutes(2)->getTimestamp(),
        ]))->assertOk()->json();

        $this->assertFalse($missing['available']);
        $this->assertTrue($missing['in_bounds']);
        $this->assertSame($start->addMinute()->getTimestamp(), $missing['nearest_before']);
        $this->assertSame($start->addMinutes(3)->getTimestamp(), $missing['nearest_after']);

        $outside = $this->actingAs($this->trader)->getJson($url.'?'.http_build_query([
            'instrument' => $this->instrumentKey(),
            'at' => $start->subMinutes(10)->getTimestamp(),
        ]))->assertOk()->json();

        $this->assertFalse($outside['available']);
        $this->assertFalse($outside['in_bounds']);
        $this->assertNull($outside['nearest_before']);
        $this->assertSame($start->getTimestamp(), $outside['nearest_after']);
    }

    private function gold(): Symbol
    {
        return Symbol::with('source')->where('code', 'XAUUSD')->firstOrFail();
    }

    /**
     * @param  array<int, int>  $offsetsMs
     */
    private function storeGoldTicks(int $baseMs, array $offsetsMs): void
    {
        $ticks = [];

        foreach ($offsetsMs as $index => $offset) {
            $price = 100 + $index * 0.1;
            $ticks[] = [$baseMs + $offset, $price, $price + 0.2, 0.0, 1, 134, 0.0];
        }

        app(TickStore::class)->store($this->gold()->id, $ticks);
    }

    /**
     * @param  array<int, float>  $prices
     */
    private function storeGoldPrices(int $baseMs, array $prices): void
    {
        $ticks = [];

        foreach ($prices as $index => $price) {
            $ticks[] = [$baseMs + $index * 250, $price, $price + 0.2, 0.0, 1, 134, 0.0];
        }

        app(TickStore::class)->store($this->gold()->id, $ticks);
    }

    public function test_ticks_replay_bounds_availability_and_millisecond_snapshot(): void
    {
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $this->storeGoldTicks($baseMs, [0, 250, 500, 750, 1000, 1250, 1500, 1750, 2000, 2250, 2500, 2750]);
        $instrument = 'symbol:'.$this->gold()->id;

        $bounds = $this->actingAs($this->trader)->getJson(route('chart.data.replay.bounds', [
            'instrument' => $instrument,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()->json();

        $this->assertSame('ms', $bounds['unit']);
        $this->assertSame($baseMs, $bounds['min_ms']);
        $this->assertSame($baseMs + 2750, $bounds['max_ms']);
        $this->assertSame($baseMs + 1750, $bounds['previous_ms']);

        $availability = $this->actingAs($this->trader)->getJson(route('chart.data.replay.availability').'?'.http_build_query([
            'instrument' => $instrument,
            'at' => intdiv($baseMs + 2250, 1000),
            'at_ms' => $baseMs + 2250,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()->json();

        $this->assertSame('ms', $availability['unit']);
        $this->assertTrue($availability['available']);
        $this->assertTrue($availability['in_bounds']);
        $this->assertSame($baseMs + 2250, $availability['at_ms']);
        $this->assertSame($baseMs, $availability['min_ms']);
        $this->assertSame($baseMs + 2750, $availability['max_ms']);

        $snapshot = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $instrument,
            'timeframe' => '1m',
            'as_of' => intdiv($baseMs + 2250, 1000),
            'as_of_ms' => $baseMs + 2250,
            'candle_type' => 'ticks',
            'candle_size' => 5,
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertSame('ticks', $snapshot['candle_type']);
        $this->assertSame('ticks', $snapshot['replay']['mode']);
        $this->assertSame('ms', $snapshot['replay']['unit']);
        $this->assertSame($baseMs + 2250, $snapshot['replay']['as_of_ms']);
        $this->assertSame($baseMs + 2750, $snapshot['replay']['next_time_ms']);
        $this->assertCount(2, $snapshot['candles']);
        $this->assertSame(5, (int) $snapshot['candles'][0]['volume']);
        $this->assertSame($baseMs, $snapshot['candles'][0]['open_msc']);
        $this->assertSame($baseMs + 1000, $snapshot['candles'][0]['close_msc']);
        $this->assertSame($baseMs + 1250, $snapshot['candles'][1]['open_msc']);
        $this->assertSame($baseMs + 2250, $snapshot['candles'][1]['close_msc']);

        $step = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $instrument,
            'timeframe' => '1m',
            'as_of' => intdiv($baseMs + 2750, 1000),
            'as_of_ms' => $baseMs + 2750,
            'candle_type' => 'ticks',
            'candle_size' => 5,
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertCount(3, $step['candles']);
        $this->assertSame(2, (int) $step['candles'][2]['volume']);
        $this->assertNull($step['replay']['next_time_ms']);

        $older = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $instrument,
            'timeframe' => '1m',
            'as_of' => intdiv($baseMs + 2750, 1000),
            'as_of_ms' => $baseMs + 2750,
            'before_ms' => $baseMs + 2500,
            'candle_type' => 'ticks',
            'candle_size' => 5,
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertCount(2, $older['candles']);
        $this->assertSame($baseMs, $older['candles'][0]['open_msc']);
        $this->assertSame($baseMs + 1250, $older['candles'][1]['open_msc']);
    }

    public function test_range_replay_reveals_completed_bars_as_of_millisecond_cursor(): void
    {
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $this->storeGoldPrices($baseMs, [100.0, 100.5, 101.2, 101.0, 100.3, 100.8]);
        $instrument = 'symbol:'.$this->gold()->id;

        $snapshot = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $instrument,
            'timeframe' => '1m',
            'as_of' => intdiv($baseMs + 500, 1000),
            'as_of_ms' => $baseMs + 500,
            'candle_type' => 'range',
            'candle_size' => 1.0,
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertSame('range', $snapshot['candle_type']);
        $this->assertSame('range', $snapshot['replay']['mode']);
        $this->assertSame(1.0, (float) $snapshot['candle_size']);
        $this->assertCount(1, $snapshot['candles']);
        $this->assertSame(101.0, (float) $snapshot['candles'][0]['close']);
        $this->assertSame(1.0, round((float) $snapshot['candles'][0]['high'] - (float) $snapshot['candles'][0]['low'], 8));
        $this->assertSame($baseMs + 500, $snapshot['candles'][0]['close_msc']);
        $this->assertGreaterThan($baseMs + 500, $snapshot['replay']['next_time_ms']);

        $next = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => $instrument,
            'timeframe' => '1m',
            'as_of' => intdiv($snapshot['replay']['next_time_ms'], 1000),
            'as_of_ms' => $snapshot['replay']['next_time_ms'],
            'candle_type' => 'range',
            'candle_size' => 1.0,
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertCount(2, $next['candles']);
        $this->assertSame(100.8, (float) $next['candles'][1]['close']);
        $this->assertSame($baseMs + 1250, $next['candles'][1]['close_msc']);
    }

    public function test_micro_replay_availability_reports_millisecond_gaps_and_out_of_bounds(): void
    {
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $this->storeGoldTicks($baseMs, [0, 1000, 10000, 10250]);
        $instrument = 'symbol:'.$this->gold()->id;
        $url = route('chart.data.replay.availability');

        $gap = $this->actingAs($this->trader)->getJson($url.'?'.http_build_query([
            'instrument' => $instrument,
            'at' => intdiv($baseMs + 5000, 1000),
            'at_ms' => $baseMs + 5000,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()->json();

        $this->assertSame('ms', $gap['unit']);
        $this->assertFalse($gap['available']);
        $this->assertTrue($gap['in_bounds']);
        $this->assertSame($baseMs + 5000, $gap['at_ms']);
        $this->assertSame($baseMs + 1000, $gap['nearest_before_ms']);
        $this->assertSame($baseMs + 10000, $gap['nearest_after_ms']);
        $this->assertSame($baseMs, $gap['min_ms']);
        $this->assertSame($baseMs + 10250, $gap['max_ms']);

        $exact = $this->actingAs($this->trader)->getJson($url.'?'.http_build_query([
            'instrument' => $instrument,
            'at' => intdiv($baseMs + 1000, 1000),
            'at_ms' => $baseMs + 1000,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()->json();

        $this->assertTrue($exact['available']);
        $this->assertSame($baseMs + 1000, $exact['at_ms']);

        $outside = $this->actingAs($this->trader)->getJson($url.'?'.http_build_query([
            'instrument' => $instrument,
            'at' => intdiv($baseMs - 5000, 1000),
            'at_ms' => $baseMs - 5000,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()->json();

        $this->assertFalse($outside['available']);
        $this->assertFalse($outside['in_bounds']);
        $this->assertNull($outside['nearest_before_ms']);
        $this->assertSame($baseMs, $outside['nearest_after_ms']);
    }
}
