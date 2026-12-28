<?php

namespace Tests\Feature\Chart;

use App\Models\Symbol;
use App\Models\User;
use App\Services\Chart\ChartDataService;
use App\Services\MarketData\TickStore;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MicroCandleTest extends TestCase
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
     * @param  array<int, float>  $prices
     */
    private function storePrices(Symbol $symbol, int $baseMs, array $prices): void
    {
        $ticks = [];

        foreach ($prices as $index => $price) {
            $ticks[] = [$baseMs + $index * 250, $price, $price + 0.2, 0.0, 1, 134, 0.0];
        }

        app(TickStore::class)->store($symbol->id, $ticks);
    }

    public function test_tick_bars_build_from_raw_ticks_with_before_pagination(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $prices = [];

        for ($i = 0; $i < 25; $i++) {
            $prices[] = 100 + $i * 0.1;
        }

        $this->storePrices($symbol, $baseMs, $prices);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 2,
            'candle_type' => 'ticks',
            'candle_size' => 10,
        ]))->assertOk()
            ->assertJsonPath('candle_type', 'ticks')
            ->assertJsonPath('candle_size', 10)
            ->assertJsonPath('has_more', true);

        $candles = $response->json('candles');
        $this->assertCount(2, $candles);
        $this->assertSame(10, (int) $candles[0]['volume']);
        $this->assertSame(5, (int) $candles[1]['volume']);
        $this->assertFalse($candles[1]['is_final']);
        $this->assertLessThan($candles[1]['time'], $candles[0]['time']);

        $older = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 2,
            'before' => $candles[0]['time'],
            'candle_type' => 'ticks',
            'candle_size' => 10,
        ]))->assertOk()->json();

        $this->assertCount(1, $older['candles']);
        $this->assertSame(10, (int) $older['candles'][0]['volume']);
        $this->assertSame(100.0, (float) $older['candles'][0]['open']);
        $this->assertSame(100.9, (float) $older['candles'][0]['close']);
        $this->assertFalse($older['has_more']);
    }

    public function test_live_tick_bars_incrementally_match_full_rebuild(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $first = [];

        for ($i = 0; $i < 12; $i++) {
            $first[] = 100 + $i * 0.1;
        }

        $this->storePrices($symbol, $baseMs, $first);

        $live = $this->actingAs($this->trader)->getJson(route('chart.data.live', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 50,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()
            ->assertJsonPath('candle_type', 'ticks')
            ->assertJsonPath('candle_size', 5)
            ->json();

        $this->assertCount(3, $live['candles']);
        $this->assertSame(5, (int) $live['candles'][0]['volume']);
        $this->assertSame(5, (int) $live['candles'][1]['volume']);
        $this->assertSame(2, (int) $live['candles'][2]['volume']);
        $this->assertFalse($live['candles'][2]['is_final']);

        $second = [];

        for ($i = 12; $i < 16; $i++) {
            $second[] = 100 + $i * 0.1;
        }

        $this->storePrices($symbol, $baseMs + 12 * 250, $second);

        $live = $this->actingAs($this->trader)->getJson(route('chart.data.live', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 50,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()->json();

        $full = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 50,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()->json();

        $this->assertCount(4, $live['candles']);
        $this->assertSame(5, (int) $live['candles'][2]['volume']);
        $this->assertTrue($live['candles'][2]['is_final']);
        $this->assertSame(1, (int) $live['candles'][3]['volume']);
        $this->assertSame($full['candles'], $live['candles']);
    }

    public function test_live_range_bars_incrementally_match_full_rebuild(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $this->storePrices($symbol, $baseMs, [100.0, 100.5]);

        $live = $this->actingAs($this->trader)->getJson(route('chart.data.live', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 50,
            'candle_type' => 'range',
            'candle_size' => 1.0,
        ]))->assertOk()->json();

        $this->assertCount(1, $live['candles']);
        $this->assertFalse($live['candles'][0]['is_final']);

        $this->storePrices($symbol, $baseMs + 2 * 250, [101.2, 101.0, 100.3, 100.8]);

        $live = $this->actingAs($this->trader)->getJson(route('chart.data.live', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 50,
            'candle_type' => 'range',
            'candle_size' => 1.0,
        ]))->assertOk()->json();

        $full = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 50,
            'candle_type' => 'range',
            'candle_size' => 1.0,
        ]))->assertOk()->json();

        $this->assertCount(2, $live['candles']);
        $this->assertTrue($live['candles'][0]['is_final']);
        $this->assertFalse($live['candles'][1]['is_final']);
        $this->assertSame($full['candles'], $live['candles']);
    }

    public function test_range_bars_close_when_price_range_is_hit_and_support_auto_size(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $this->storePrices($symbol, $baseMs, [100.0, 100.5, 101.2, 101.0, 100.3, 100.8]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 10,
            'candle_type' => 'range',
            'candle_size' => 1.0,
        ]))->assertOk()
            ->assertJsonPath('candle_type', 'range');

        $this->assertSame(1.0, (float) $response->json('candle_size'));

        $candles = $response->json('candles');
        $this->assertCount(2, $candles);
        $this->assertSame(100.0, (float) $candles[0]['open']);
        $this->assertSame(101.0, (float) $candles[0]['high']);
        $this->assertSame(100.0, (float) $candles[0]['low']);
        $this->assertSame(101.0, (float) $candles[0]['close']);
        $this->assertSame(1.0, round((float) $candles[0]['high'] - (float) $candles[0]['low'], 8));
        $this->assertSame(2, (int) $candles[0]['volume']);
        $this->assertTrue($candles[0]['is_final']);
        $this->assertSame(101.0, (float) $candles[1]['open']);
        $this->assertSame(101.2, (float) $candles[1]['high']);
        $this->assertSame(100.3, (float) $candles[1]['low']);
        $this->assertSame(100.8, (float) $candles[1]['close']);
        $this->assertSame(4, (int) $candles[1]['volume']);
        $this->assertFalse($candles[1]['is_final']);

        $auto = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 10,
            'candle_type' => 'range',
        ]))->assertOk();

        $this->assertGreaterThan(0, (float) $auto->json('candle_size'));
    }

    public function test_micro_candles_reject_symbols_without_ticks_and_invalid_size(): void
    {
        $btc = Symbol::where('code', 'BTCUSDT')->firstOrFail();

        $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$btc->id,
            'timeframe' => '1m',
            'candle_type' => 'ticks',
            'candle_size' => 100,
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $gold = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $this->storePrices($gold, $baseMs, [100.0, 100.5]);

        $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$gold->id,
            'timeframe' => '1m',
            'candle_type' => 'range',
            'candle_size' => 0.00001,
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $this->assertSame(0, DB::table('market_second_candles')->count());
    }

    public function test_chart_config_exposes_candle_type_defaults(): void
    {
        $config = app(ChartDataService::class)->chartConfig($this->trader);

        $this->assertSame('time', $config['candle_types']['default']);
        $this->assertSame(100, $config['candle_types']['ticks']['default']);
        $this->assertSame([5, 10, 25, 50, 100, 250, 500, 1000, 2000], $config['candle_types']['ticks']['presets']);
        $this->assertSame(5, $config['candle_types']['ticks']['min']);
        $this->assertSame(5000, $config['candle_types']['ticks']['max']);
        $this->assertContains(1.0, $config['candle_types']['range']['presets']);
        $this->assertSame(0.25, (float) $config['candle_types']['range']['min_multiplier']);
        $this->assertSame(50.0, (float) $config['candle_types']['range']['max_multiplier']);
    }

    public function test_custom_tick_count_builds_bars_within_configured_limits(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $prices = [];

        for ($i = 0; $i < 12; $i++) {
            $prices[] = 100 + $i * 0.1;
        }

        $this->storePrices($symbol, $baseMs, $prices);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 10,
            'candle_type' => 'ticks',
            'candle_size' => 7,
        ]))->assertOk()
            ->assertJsonPath('candle_type', 'ticks')
            ->assertJsonPath('candle_size', 7);

        $candles = $response->json('candles');
        $this->assertCount(2, $candles);
        $this->assertSame(7, (int) $candles[0]['volume']);
        $this->assertSame(5, (int) $candles[1]['volume']);
    }

    public function test_custom_range_size_builds_bars_within_configured_limits(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $this->storePrices($symbol, $baseMs, [100.0, 100.5, 101.2, 101.0, 100.3, 100.8]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 10,
            'candle_type' => 'range',
            'candle_size' => 0.8,
        ]))->assertOk()
            ->assertJsonPath('candle_type', 'range');

        $this->assertSame(0.8, (float) $response->json('candle_size'));
        $candles = $response->json('candles');
        $this->assertCount(3, $candles);
        $this->assertSame(100.8, (float) $candles[0]['close']);
        $this->assertSame(2, (int) $candles[0]['volume']);
        $this->assertSame(0.8, round((float) $candles[0]['high'] - (float) $candles[0]['low'], 8));
        $this->assertSame(100.8, (float) $candles[1]['open']);
        $this->assertSame(100.4, (float) $candles[1]['close']);
        $this->assertSame(2, (int) $candles[1]['volume']);
        $this->assertSame(0.8, round((float) $candles[1]['high'] - (float) $candles[1]['low'], 8));
        $this->assertSame(100.8, (float) $candles[2]['close']);
        $this->assertSame(2, (int) $candles[2]['volume']);
        $this->assertFalse($candles[2]['is_final']);
    }

    public function test_five_tick_preset_builds_valid_bars(): void
    {
        $symbol = $this->gold();
        $baseMs = CarbonImmutable::parse('2026-12-23 12:00:00', 'UTC')->getTimestamp() * 1000;
        $this->storePrices($symbol, $baseMs, [100.0, 100.1, 100.2, 100.3, 100.4, 100.5, 100.6]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 10,
            'candle_type' => 'ticks',
            'candle_size' => 5,
        ]))->assertOk()
            ->assertJsonPath('candle_type', 'ticks')
            ->assertJsonPath('candle_size', 5);

        $candles = $response->json('candles');
        $this->assertCount(2, $candles);
        $this->assertSame(5, (int) $candles[0]['volume']);
        $this->assertSame(2, (int) $candles[1]['volume']);
    }
}
