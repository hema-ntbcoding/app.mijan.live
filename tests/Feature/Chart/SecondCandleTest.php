<?php

namespace Tests\Feature\Chart;

use App\Models\Symbol;
use App\Models\User;
use App\Services\MarketData\SecondCandleService;
use App\Services\MarketData\TickStore;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecondCandleTest extends TestCase
{
    use RefreshDatabase;

    private User $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
        $this->trader = User::factory()->create(['role' => 'admin']);
    }

    private function gold(): Symbol
    {
        return Symbol::with('source')->where('code', 'XAUUSD')->firstOrFail();
    }

    /**
     * @return array<int, array<int, int|float>>
     */
    private function sampleTicks(int $baseMs): array
    {
        return [
            [$baseMs + 100, 100.0, 100.2, 0.0, 10, 134, 0.0],
            [$baseMs + 400, 100.4, 100.8, 0.0, 20, 134, 0.0],
            [$baseMs + 900, 99.8, 100.0, 0.0, 30, 134, 0.0],
            [$baseMs + 1200, 100.1, 100.3, 0.0, 40, 134, 0.0],
            [$baseMs + 1500, 100.6, 100.8, 0.0, 50, 134, 0.0],
        ];
    }

    public function test_ticks_store_dedupes_and_roll_up_exact_1s_candles(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $store = app(TickStore::class);

        $this->assertSame(5, $store->store($symbol->id, $this->sampleTicks($baseMs)));
        $this->assertSame(0, $store->store($symbol->id, $this->sampleTicks($baseMs)));
        $this->assertSame(5, DB::table('market_ticks')->count());

        $written = app(SecondCandleService::class)->rollup($symbol->id, $baseMs, $baseMs + 5000, 1);
        $this->assertSame(2, $written);

        $rows = DB::table('market_second_candles')->orderBy('time')->get();
        $this->assertCount(2, $rows);

        $first = $rows[0];
        $this->assertSame('2026-12-23 12:00:00', $first->time);
        $this->assertSame(100.0, (float) $first->open); // Exness/MT5 bid OHLC (matches market_candles)
        $this->assertSame(100.4, (float) $first->high);
        $this->assertSame(99.8, (float) $first->low);
        $this->assertSame(99.8, (float) $first->close);
        $this->assertSame(3, (int) $first->tick_volume);
        $this->assertSame(0.2, (float) $first->spread_open);
        $this->assertSame(0.4, (float) $first->spread_high);
        $this->assertSame(0.2, (float) $first->spread_low);
        $this->assertSame(0.2667, (float) $first->spread_avg);

        $second = $rows[1];
        $this->assertSame('2026-12-23 12:00:01', $second->time);
        $this->assertSame(100.1, (float) $second->open);
        $this->assertSame(100.6, (float) $second->high);
        $this->assertSame(100.1, (float) $second->low);
        $this->assertSame(100.6, (float) $second->close);
        $this->assertSame(2, (int) $second->tick_volume);
    }

    public function test_seconds_candles_api_supports_standard_custom_and_before_pagination(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        app(TickStore::class)->store($symbol->id, $this->sampleTicks($baseMs));
        app(SecondCandleService::class)->rollup($symbol->id, $baseMs, $baseMs + 5000, 1);

        $oneSecond = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1s',
            'limit' => 10,
        ]))->assertOk()->assertJsonPath('timeframe', '1s');

        $this->assertCount(2, $oneSecond->json('candles'));
        $this->assertSame($baseMs / 1000, $oneSecond->json('candles.0.time'));
        $this->assertSame(100.4, (float) $oneSecond->json('candles.0.high'));
        $this->assertSame(99.8, (float) $oneSecond->json('candles.0.low'));
        $this->assertSame($baseMs / 1000 + 1, $oneSecond->json('bucket_start'));
        $this->assertSame($baseMs / 1000 + 2, $oneSecond->json('bucket_end'));
        $this->assertSame('UTC', $oneSecond->json('bucket_timezone'));
        $this->assertIsInt($oneSecond->json('server_time_ms'));

        $older = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1s',
            'limit' => 10,
            'before' => $baseMs / 1000 + 1,
        ]))->assertOk()->json();

        $this->assertCount(1, $older['candles']);
        $this->assertSame($baseMs / 1000, $older['candles'][0]['time']);
        $this->assertFalse($older['has_more']);

        $fiveSeconds = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '5s',
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertCount(1, $fiveSeconds['candles']);
        $this->assertSame($baseMs / 1000, $fiveSeconds['candles'][0]['time']);
        $this->assertSame(100.0, (float) $fiveSeconds['candles'][0]['open']);
        $this->assertSame(100.6, (float) $fiveSeconds['candles'][0]['high']);
        $this->assertSame(99.8, (float) $fiveSeconds['candles'][0]['low']);
        $this->assertSame(100.6, (float) $fiveSeconds['candles'][0]['close']);
        $this->assertSame(5.0, (float) $fiveSeconds['candles'][0]['volume']);
        $this->assertSame($baseMs / 1000, $fiveSeconds['bucket_start']);
        $this->assertSame($baseMs / 1000 + 5, $fiveSeconds['bucket_end']);

        $custom = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '45s',
            'limit' => 10,
        ]))->assertOk()->assertJsonPath('timeframe', '45s');
        $this->assertCount(1, $custom->json('candles'));

        $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '301s',
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $baseSeconds = (int) ($baseMs / 1000);
        $oneSecondReplay = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1s',
            'as_of' => $baseSeconds + 2,
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertSame('1s', $oneSecondReplay['timeframe']);
        $this->assertCount(2, $oneSecondReplay['candles']);
        $this->assertSame($baseSeconds, $oneSecondReplay['candles'][0]['time']);
        $this->assertSame($baseSeconds + 1, $oneSecondReplay['candles'][1]['time']);
        $this->assertTrue($oneSecondReplay['candles'][0]['is_final']);
        $this->assertSame(1, $oneSecondReplay['replay']['base_step_seconds']);
        $this->assertSame($baseSeconds + 2, $oneSecondReplay['replay']['bucket_start']);
        $this->assertSame($baseSeconds + 3, $oneSecondReplay['replay']['bucket_end']);
        $this->assertSame(1, $oneSecondReplay['replay']['remaining_seconds']);
        $this->assertFalse($oneSecondReplay['replay']['partial']);

        $fiveSecondReplay = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '5s',
            'as_of' => $baseSeconds + 2,
            'limit' => 10,
        ]))->assertOk()->json();

        $this->assertCount(1, $fiveSecondReplay['candles']);
        $this->assertSame($baseSeconds, $fiveSecondReplay['candles'][0]['time']);
        $this->assertSame(100.0, (float) $fiveSecondReplay['candles'][0]['open']);
        $this->assertSame(100.6, (float) $fiveSecondReplay['candles'][0]['high']);
        $this->assertSame(99.8, (float) $fiveSecondReplay['candles'][0]['low']);
        $this->assertSame(100.6, (float) $fiveSecondReplay['candles'][0]['close']);
        $this->assertSame(5.0, (float) $fiveSecondReplay['candles'][0]['volume']);
        $this->assertFalse($fiveSecondReplay['candles'][0]['is_final']);
        $this->assertTrue($fiveSecondReplay['replay']['partial']);
        $this->assertSame($baseSeconds, $fiveSecondReplay['replay']['bucket_start']);
        $this->assertSame($baseSeconds + 5, $fiveSecondReplay['replay']['bucket_end']);
        $this->assertSame(3, $fiveSecondReplay['replay']['remaining_seconds']);

        $bounds = $this->actingAs($this->trader)->getJson(route('chart.data.replay.bounds', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '5s',
        ]))->assertOk()->json();
        $this->assertSame('s', $bounds['unit']);
        $this->assertSame($baseSeconds, $bounds['min']);
        $this->assertSame($baseSeconds + 1, $bounds['max']);

        $availability = $this->actingAs($this->trader)->getJson(route('chart.data.replay.availability', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '5s',
            'at' => $baseSeconds + 1,
        ]))->assertOk()->json();
        $this->assertTrue($availability['available']);
        $this->assertTrue($availability['in_bounds']);
        $this->assertSame($baseSeconds, $availability['min']);
        $this->assertSame($baseSeconds + 1, $availability['max']);
    }

    public function test_seconds_replay_reveals_each_second_and_never_leaks_future_base_candles(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $ticks = [];

        for ($second = 0; $second < 12; $second++) {
            $price = 100 + $second;
            $ticks[] = [$baseMs + $second * 1000 + 100, $price, $price + 0.2, 0.0, 10, 134, 0.0];
        }

        app(TickStore::class)->store($symbol->id, $ticks);
        app(SecondCandleService::class)->rollup($symbol->id, $baseMs, $baseMs + 12000, 1);
        $baseSeconds = (int) ($baseMs / 1000);

        $partial = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '5s',
            'as_of' => $baseSeconds + 3,
            'limit' => 2,
        ]))->assertOk()->json();

        $this->assertCount(1, $partial['candles']);
        $this->assertSame($baseSeconds, $partial['candles'][0]['time']);
        $this->assertSame(100.0, (float) $partial['candles'][0]['open']);
        $this->assertSame(102.0, (float) $partial['candles'][0]['close']);
        $this->assertFalse($partial['candles'][0]['is_final']);
        $this->assertSame(2, $partial['replay']['remaining_seconds']);
        $this->assertTrue($partial['replay']['partial']);
        $this->assertSame($baseSeconds + 3, $partial['replay']['next_time']);

        $complete = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '5s',
            'as_of' => $baseSeconds + 5,
            'limit' => 2,
        ]))->assertOk()->json();

        $this->assertCount(1, $complete['candles']);
        $this->assertSame($baseSeconds, $complete['candles'][0]['time']);
        $this->assertSame(104.0, (float) $complete['candles'][0]['close']);
        $this->assertTrue($complete['candles'][0]['is_final']);
        $this->assertFalse($complete['replay']['partial']);
        $this->assertSame(5, $complete['replay']['remaining_seconds']);

        $nextPartial = $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '5s',
            'as_of' => $baseSeconds + 7,
            'limit' => 2,
        ]))->assertOk()->json();

        $this->assertCount(2, $nextPartial['candles']);
        $this->assertSame($baseSeconds + 5, $nextPartial['candles'][1]['time']);
        $this->assertSame(105.0, (float) $nextPartial['candles'][1]['open']);
        $this->assertSame(106.0, (float) $nextPartial['candles'][1]['close']);
        $this->assertFalse($nextPartial['candles'][1]['is_final']);
        $this->assertSame(3, $nextPartial['replay']['remaining_seconds']);
        $this->assertTrue($nextPartial['replay']['partial']);
        $this->assertSame($baseSeconds + 7, $nextPartial['replay']['next_time']);
    }

    public function test_tick_collector_catches_up_the_missed_gap_and_keeps_boundary_sequence_clean(): void
    {
        $symbol = $this->gold();
        $nowMs = (int) floor(microtime(true) * 1000);
        $oldMs = $nowMs - 20 * 60 * 1000;
        $middleMs = $oldMs + 5 * 60 * 1000;
        $recentMs = $nowMs - 1000;

        app(TickStore::class)->store($symbol->id, [[$oldMs, 100.0, 100.2, 0.0, 1, 134, 0.0]]);

        Http::fake(function ($request) use ($oldMs, $middleMs, $recentMs) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $from = (int) ($query['from_msc'] ?? 0);
            $to = (int) ($query['to_msc'] ?? 0);
            $ticks = [];

            if ($from <= $oldMs && $oldMs <= $to) {
                $ticks[] = [$oldMs, 100.0, 100.2, 0.0, 1, 134, 0.0];
            }

            if ($from <= $middleMs && $middleMs <= $to) {
                $ticks[] = [$middleMs, 101.0, 101.2, 0.0, 2, 134, 0.0];
            }

            if ($from <= $recentMs && $recentMs <= $to) {
                $ticks[] = [$recentMs, 102.0, 102.2, 0.0, 3, 134, 0.0];
            }

            return Http::response(['ok' => true, 'symbol' => 'XAUUSDm', 'count' => count($ticks), 'ticks' => $ticks]);
        });

        $this->artisan('market:collect-ticks', ['symbol' => 'XAUUSD', '--once' => true])
            ->expectsOutputToContain('catch-up XAUUSD')
            ->assertSuccessful();

        $this->assertSame(3, DB::table('market_ticks')->where('symbol_id', $symbol->id)->count());
        $this->assertSame(1, DB::table('market_ticks')->where('symbol_id', $symbol->id)->where('time_msc', $oldMs)->count());
        $this->assertSame(0, (int) DB::table('market_ticks')->where('symbol_id', $symbol->id)->where('time_msc', $middleMs)->value('seq'));
        $this->assertTrue(DB::table('market_second_candles')
            ->where('symbol_id', $symbol->id)
            ->where('interval_seconds', 1)
            ->where('time', gmdate('Y-m-d H:i:s', intdiv($middleMs, 1000)))
            ->exists());
    }

    public function test_tick_import_command_and_live_collector_once_use_bridge_ticks(): void
    {
        $symbol = $this->gold();
        $nowMs = (int) floor(microtime(true) * 1000);
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $ticks = $this->sampleTicks($baseMs);

        Http::fake(function ($request) use ($baseMs, $nowMs, $ticks) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $fromMs = (int) ($query['from_msc'] ?? 0);
            $responseTicks = $fromMs === $baseMs
                ? $ticks
                : [
                    [$nowMs - 500, 101.0, 101.2, 0.0, 5, 134, 0.0],
                    [$nowMs - 200, 101.1, 101.3, 0.0, 6, 134, 0.0],
                ];

            return Http::response([
                'ok' => true,
                'symbol' => 'XAUUSDm',
                'count' => count($responseTicks),
                'ticks' => $responseTicks,
            ]);
        });

        $this->artisan('market:import-ticks', [
            'symbol' => 'XAUUSD',
            '--from' => '2026-12-23 12:00:00',
            '--to' => '2026-12-23 12:01:00',
            '--window' => 1,
        ])->assertSuccessful();

        $this->assertSame(5, DB::table('market_ticks')->where('symbol_id', $symbol->id)->count());

        $this->artisan('market:collect-ticks', [
            'symbol' => 'XAUUSD',
            '--once' => true,
        ])->assertSuccessful();

        $this->assertGreaterThanOrEqual(5, DB::table('market_ticks')->where('symbol_id', $symbol->id)->count());
        $this->assertGreaterThan(0, DB::table('market_second_candles')->where('symbol_id', $symbol->id)->count());

        $quote = DB::table('market_quotes')->where('symbol_id', $symbol->id)->first();
        $this->assertNotNull($quote);
        $this->assertEqualsWithDelta(101.1, (float) $quote->bid, 0.0000001);
        $this->assertEqualsWithDelta(101.3, (float) $quote->ask, 0.0000001);

        $liveCandle = DB::table('market_candles')
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1m')
            ->where('time', gmdate('Y-m-d H:i:00', intdiv($nowMs - 200, 60000) * 60))
            ->first();
        $this->assertNotNull($liveCandle);
        $this->assertEqualsWithDelta(101.1, (float) $liveCandle->close, 0.0000001);
        $this->assertSame('live', $liveCandle->origin);
    }
}
