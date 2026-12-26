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

        $this->actingAs($this->trader)->getJson(route('chart.data.replay', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1s',
            'as_of' => $baseMs / 1000 + 10,
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');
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
    }
}
