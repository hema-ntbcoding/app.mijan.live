<?php

namespace Tests\Feature\MarketData;

use App\Enums\BidAskSource;
use App\Enums\DatasetStatus;
use App\Enums\DatasetVisibility;
use App\Enums\MarketType;
use App\Enums\SourceType;
use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Models\ChartDataset;
use App\Models\ChartDatasetCandle;
use App\Models\DataSource;
use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Models\User;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MarketDataSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
    }

    private function xauusd(): Symbol
    {
        return Symbol::where('code', 'XAUUSD')->firstOrFail();
    }

    /**
     * Mirrors a real Exness XAUUSD 1m bar exported from MT5 (bid OHLC + spread 230 points).
     */
    private function candleAttributes(Symbol $symbol, array $overrides = []): array
    {
        return array_merge([
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'time' => '2026-12-03 03:30:00',
            'open' => 3645.180,
            'high' => 3645.420,
            'low' => 3643.630,
            'close' => 3644.420,
            'ask_open' => 3645.410,
            'ask_high' => 3645.650,
            'ask_low' => 3643.860,
            'ask_close' => 3644.650,
            'spread_points' => 230,
            'spread_price' => 0.230,
            'tick_volume' => 550,
            'real_volume' => 0,
            'bid_ask_source' => BidAskSource::Derived,
            'is_final' => true,
        ], $overrides);
    }

    public function test_seeder_registers_exness_binance_and_custom_sources(): void
    {
        $sources = DataSource::orderBy('code')->get()->keyBy('code');

        $this->assertCount(3, $sources);
        $this->assertSame(SourceType::Broker, $sources['exness']->type);
        $this->assertSame(SourceType::Exchange, $sources['binance']->type);
        $this->assertSame(SourceType::Synthetic, $sources['custom']->type);
        $this->assertSame('Europe/Athens', $sources['exness']->config['server_timezone']);
        $this->assertTrue($sources['exness']->is_active);
    }

    public function test_seeder_registers_symbols_with_source_specific_metadata(): void
    {
        $this->assertSame(3, Symbol::count());

        $gold = $this->xauusd();
        $this->assertSame('exness', $gold->source->code);
        $this->assertSame(MarketType::Metal, $gold->market_type);
        $this->assertSame(3, $gold->digits);
        $this->assertSame('0.0010000000', $gold->point);
        $this->assertSame('100.00000000', $gold->contract_size);
        $this->assertSame([1, 2, 3, 4, 5], $gold->trading_sessions['days']);

        $btc = Symbol::where('code', 'BTCUSDT')->firstOrFail();
        $this->assertSame('binance', $btc->source->code);
        $this->assertSame(MarketType::Crypto, $btc->market_type);
        $this->assertSame(2, $btc->digits);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(MarketDataSeeder::class);
        $this->seed(MarketDataSeeder::class);

        $this->assertSame(3, DataSource::count());
        $this->assertSame(3, Symbol::count());
    }

    public function test_symbol_code_is_unique_per_source_only(): void
    {
        $exness = DataSource::where('code', 'exness')->firstOrFail();
        $binance = DataSource::where('code', 'binance')->firstOrFail();

        // Same code on the same source must be rejected
        try {
            Symbol::create(['data_source_id' => $exness->id, 'code' => 'XAUUSD', 'name' => 'Duplicate Gold']);
            $this->fail('Duplicate symbol code on the same source was accepted.');
        } catch (QueryException) {
            // expected
        }

        // Same code on a different source is allowed (XAUUSD on Binance can exist later)
        $clone = Symbol::create(['data_source_id' => $binance->id, 'code' => 'XAUUSD', 'name' => 'Gold on Binance']);
        $this->assertTrue($clone->exists);
        $this->assertSame(MarketType::Forex, $clone->fresh()->market_type);
    }

    public function test_candle_stores_bid_ask_spread_and_volume_with_casts(): void
    {
        $symbol = $this->xauusd();
        $candle = MarketCandle::create($this->candleAttributes($symbol));
        $fresh = $candle->fresh();

        $this->assertSame('1m', $fresh->timeframe);
        $this->assertInstanceOf(Carbon::class, $fresh->time);
        $this->assertSame('2026-12-03 03:30:00', $fresh->time->format('Y-m-d H:i:s'));

        $this->assertSame('3645.18000000', $fresh->open);
        $this->assertSame('3645.42000000', $fresh->high);
        $this->assertSame('3643.63000000', $fresh->low);
        $this->assertSame('3644.42000000', $fresh->close);

        $this->assertSame('3645.41000000', $fresh->ask_open);
        $this->assertSame('3645.65000000', $fresh->ask_high);
        $this->assertSame('3643.86000000', $fresh->ask_low);
        $this->assertSame('3644.65000000', $fresh->ask_close);

        $this->assertSame(230, $fresh->spread_points);
        $this->assertSame('0.23000000', $fresh->spread_price);
        $this->assertSame(550, $fresh->tick_volume);
        $this->assertSame('0.00000000', $fresh->real_volume);
        $this->assertSame(BidAskSource::Derived, $fresh->bid_ask_source);
        $this->assertTrue($fresh->is_final);
        $this->assertSame('backfill', $fresh->origin);
        $this->assertTrue($fresh->hasAskSide());
        $this->assertSame($symbol->id, $fresh->symbol->id);
    }

    public function test_bid_only_candle_reports_no_ask_side(): void
    {
        $candle = MarketCandle::create($this->candleAttributes($this->xauusd(), [
            'ask_open' => null,
            'ask_high' => null,
            'ask_low' => null,
            'ask_close' => null,
            'spread_points' => null,
            'spread_price' => null,
            'bid_ask_source' => BidAskSource::None,
            'tick_volume' => null,
            'real_volume' => null,
        ]));

        $this->assertFalse($candle->fresh()->hasAskSide());
        $this->assertNull($candle->fresh()->ask_close);
        $this->assertNull($candle->fresh()->spread_price);
    }

    public function test_candle_is_unique_per_symbol_timeframe_and_time(): void
    {
        $symbol = $this->xauusd();
        MarketCandle::create($this->candleAttributes($symbol));

        $this->expectException(QueryException::class);
        MarketCandle::create($this->candleAttributes($symbol));
    }

    public function test_same_open_time_is_allowed_on_a_different_timeframe(): void
    {
        $symbol = $this->xauusd();
        MarketCandle::create($this->candleAttributes($symbol));
        MarketCandle::create($this->candleAttributes($symbol, ['timeframe' => '1h']));

        $this->assertSame(1, MarketCandle::forSymbol($symbol->id, '1m')->count());
        $this->assertSame(1, MarketCandle::forSymbol($symbol->id, '1h')->count());
        $this->assertSame(2, $symbol->candles()->count());
    }

    public function test_sync_run_tracks_checkpoint_state_and_relations(): void
    {
        $symbol = $this->xauusd();

        $run = $symbol->syncRuns()->create([
            'timeframe' => '1m',
            'type' => SyncType::Backfill,
            'range_from' => '2026-01-01 00:00:00',
            'range_to' => '2026-12-24 00:00:00',
            'next_cursor' => '2026-06-01 12:00:00',
            'status' => SyncStatus::Running,
            'rows_imported' => 1200,
            'chunks_done' => 2,
        ]);

        $run = $run->fresh();
        $this->assertSame(SyncType::Backfill, $run->type);
        $this->assertSame(SyncStatus::Running, $run->status);
        $this->assertSame('2026-06-01 12:00:00', $run->next_cursor->format('Y-m-d H:i:s'));
        $this->assertSame(1200, $run->rows_imported);
        $this->assertSame(2, $run->chunks_done);
        $this->assertSame($symbol->id, $run->symbol->id);
        $this->assertCount(1, $symbol->fresh()->syncRuns);
    }

    public function test_sync_run_defaults_to_pending_backfill(): void
    {
        $run = $this->xauusd()->syncRuns()->create(['timeframe' => '1m'])->fresh();

        $this->assertSame(SyncStatus::Pending, $run->status);
        $this->assertSame(SyncType::Backfill, $run->type);
        $this->assertSame(0, $run->rows_imported);
        $this->assertNull($run->next_cursor);
    }

    public function test_dataset_stores_generator_state_and_candles(): void
    {
        $user = User::factory()->create();

        $dataset = ChartDataset::create([
            'user_id' => $user->id,
            'name' => 'Gold Crash Test',
            'symbol_label' => 'TESTXAU',
            'base_timeframe' => '1m',
            'start_at' => '2005-01-03 00:00:00',
            'end_at' => '2005-01-03 01:00:00',
            'generator_type' => 'preset_crash',
            'generator_params' => ['volatility' => 0.8],
            'seed' => 42,
            'visibility' => DatasetVisibility::Private,
            'status' => DatasetStatus::Generating,
        ]);

        $this->assertSame(DatasetStatus::Generating, $dataset->status);
        $this->assertSame(DatasetVisibility::Private, $dataset->visibility);
        $this->assertSame(['volatility' => 0.8], $dataset->generator_params);
        $this->assertSame(42, $dataset->seed);
        $this->assertInstanceOf(Carbon::class, $dataset->start_at);
        $this->assertFalse($dataset->isReady());

        $candle = $dataset->candles()->create([
            'time' => '2005-01-03 00:00:00',
            'open' => 2000,
            'high' => 2005,
            'low' => 1998,
            'close' => 2003,
            'ask_open' => 2000.2,
            'ask_high' => 2005.2,
            'ask_low' => 1998.2,
            'ask_close' => 2003.2,
            'spread_points' => 20,
            'spread_price' => 0.2,
            'tick_volume' => 120,
            'bid_ask_source' => BidAskSource::Derived,
        ]);

        $dataset->update(['status' => DatasetStatus::Ready, 'candle_count' => 1]);

        $dataset = $dataset->fresh();
        $this->assertTrue($dataset->isReady());
        $this->assertCount(1, $dataset->candles);
        $this->assertSame($dataset->id, $candle->fresh()->dataset->id);
        $this->assertSame('2000.00000000', $candle->fresh()->open);
        $this->assertSame($user->id, $dataset->user->id);
    }

    public function test_deleting_a_dataset_removes_its_candles(): void
    {
        $dataset = ChartDataset::create(['name' => 'Temp', 'status' => DatasetStatus::Ready]);
        $dataset->candles()->create([
            'time' => '2005-01-03 00:00:00',
            'open' => 1, 'high' => 1, 'low' => 1, 'close' => 1,
        ]);

        $this->assertSame(1, ChartDatasetCandle::count());

        $dataset->delete();

        $this->assertSame(0, ChartDatasetCandle::count());
    }

    public function test_market_config_defines_timeframes_and_limits(): void
    {
        $this->assertSame('1m', config('market.base_timeframe'));

        $timeframes = config('market.timeframes');
        $this->assertSame(1, $timeframes['1m']);
        $this->assertSame(60, $timeframes['1h']);
        $this->assertSame(1440, $timeframes['1D']);

        $this->assertTrue(config('market.custom_timeframes.enabled'));
        $this->assertLessThan(config('market.custom_timeframes.max_minutes'), config('market.custom_timeframes.min_minutes'));
        $this->assertGreaterThan(config('market.candles.default_limit'), config('market.candles.max_limit'));
    }

    public function test_symbol_converts_spread_points_to_price(): void
    {
        $gold = $this->xauusd();
        $this->assertSame('0.230', $gold->pointsToPrice(230));

        $btc = Symbol::where('code', 'BTCUSDT')->firstOrFail();
        $this->assertSame('0.05', $btc->pointsToPrice(5));
    }
}
