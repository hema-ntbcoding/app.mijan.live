<?php

namespace Tests\Feature\Chart;

use App\Enums\BidAskSource;
use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Models\User;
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
}
