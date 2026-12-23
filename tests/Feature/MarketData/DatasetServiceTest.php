<?php

namespace Tests\Feature\MarketData;

use App\Enums\BidAskSource;
use App\Enums\DatasetStatus;
use App\Enums\DatasetVisibility;
use App\Jobs\Datasets\GenerateDatasetJob;
use App\Models\ChartDataset;
use App\Models\ChartDatasetCandle;
use App\Models\User;
use App\Services\Datasets\DatasetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class DatasetServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): DatasetService
    {
        return app(DatasetService::class);
    }

    public function test_create_derives_end_at_seed_and_defaults(): void
    {
        $user = User::factory()->create();

        $dataset = $this->service()->create([
            'name' => 'Gold Crash Practice',
            'symbol_label' => 'testxau',
            'start_at' => '1995-01-02 00:00:00',
            'candle_count' => 120,
            'generator_type' => 'crash',
            'visibility' => 'public',
        ], $user);

        $this->assertSame(DatasetStatus::Pending, $dataset->status);
        $this->assertSame(DatasetVisibility::Public, $dataset->visibility);
        $this->assertSame('TESTXAU', $dataset->symbol_label);
        $this->assertSame('1m', $dataset->base_timeframe);
        $this->assertSame(120, $dataset->candle_count);
        $this->assertSame('1995-01-02 00:00:00', $dataset->start_at->format('Y-m-d H:i:s'));
        $this->assertSame('1995-01-02 02:00:00', $dataset->end_at->format('Y-m-d H:i:s'));
        $this->assertGreaterThan(0, $dataset->seed);
        $this->assertSame($user->id, $dataset->user->id);
    }

    public function test_create_can_derive_candle_count_from_end_at(): void
    {
        $dataset = $this->service()->create([
            'start_at' => '2005-03-01 00:00:00',
            'end_at' => '2005-03-01 10:00:00',
            'generator_type' => 'random_walk',
        ]);

        $this->assertSame(600, $dataset->candle_count);
        $this->assertSame('2005-03-01 10:00:00', $dataset->end_at->format('Y-m-d H:i:s'));
    }

    public function test_create_rejects_unknown_generator_type_and_out_of_range_counts(): void
    {
        try {
            $this->service()->create(['generator_type' => 'moon_shot', 'candle_count' => 10]);
            $this->fail('Unknown generator type was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Unknown dataset generator type', $e->getMessage());
        }

        try {
            $this->service()->create(['candle_count' => 0]);
            $this->fail('Zero candle count was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('between 1 and', $e->getMessage());
        }

        config()->set('market.datasets.max_candles', 50);

        try {
            $this->service()->create(['candle_count' => 51]);
            $this->fail('Count above the configured maximum was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('between 1 and 50', $e->getMessage());
        }
    }

    public function test_generate_materialises_old_range_candles_and_marks_dataset_ready(): void
    {
        $dataset = $this->service()->create([
            'name' => 'Ancient Gold',
            'start_at' => '1990-01-02 00:00:00',
            'candle_count' => 30,
            'generator_type' => 'random_walk',
            'seed' => 777,
            'generator_params' => ['start_price' => 400, 'spread_price' => 0.2, 'spread_points' => 20],
        ]);

        $result = $this->service()->generate($dataset);

        $this->assertSame(DatasetStatus::Ready, $result->status);
        $this->assertNull($result->last_error);
        $this->assertSame(30, $result->candle_count);
        $this->assertSame('1990-01-02 00:00:00', $result->start_at->format('Y-m-d H:i:s'));
        $this->assertSame('1990-01-02 00:30:00', $result->end_at->format('Y-m-d H:i:s'));

        $candles = $result->candles()->orderBy('time')->get();
        $this->assertCount(30, $candles);

        $first = $candles->first();
        $this->assertSame('1990-01-02 00:00:00', $first->time->format('Y-m-d H:i:s'));
        $this->assertEqualsWithDelta(400.0, (float) $first->open, 0.0001);
        $this->assertEqualsWithDelta((float) $first->open + 0.2, (float) $first->ask_open, 0.0001);
        $this->assertEqualsWithDelta((float) $first->close + 0.2, (float) $first->ask_close, 0.0001);
        $this->assertSame(20, $first->spread_points);
        $this->assertEqualsWithDelta(0.2, (float) $first->spread_price, 0.0001);
        $this->assertSame(BidAskSource::Derived, $first->bid_ask_source);
        $this->assertTrue($first->is_final);
        $this->assertSame('random_walk', $first->extra['generator']);
        $this->assertGreaterThan(0, $first->tick_volume);
        $this->assertGreaterThan(0, (float) $first->real_volume);

        $this->assertSame('1990-01-02 00:29:00', $candles->last()->time->format('Y-m-d H:i:s'));
    }

    public function test_generate_chunks_large_inserts(): void
    {
        config()->set('market.datasets.insert_chunk_size', 100);

        $dataset = $this->service()->create([
            'start_at' => '2001-01-01 00:00:00',
            'candle_count' => 250,
            'seed' => 11,
        ]);

        $result = $this->service()->generate($dataset);

        $this->assertSame(DatasetStatus::Ready, $result->status);
        $this->assertSame(250, $result->candle_count);
        $this->assertSame(250, ChartDatasetCandle::count());
    }

    public function test_regenerate_replaces_candles_with_identical_deterministic_output(): void
    {
        $dataset = $this->service()->create([
            'start_at' => '2000-01-01 00:00:00',
            'candle_count' => 25,
            'generator_type' => 'trend_up',
            'seed' => 123,
        ]);

        $this->service()->generate($dataset);
        $firstRun = ChartDatasetCandle::orderBy('time')->get(['time', 'open', 'high', 'low', 'close', 'ask_close', 'tick_volume'])->toArray();

        $again = $this->service()->generate($dataset->fresh());
        $secondRun = ChartDatasetCandle::orderBy('time')->get(['time', 'open', 'high', 'low', 'close', 'ask_close', 'tick_volume'])->toArray();

        $this->assertSame(DatasetStatus::Ready, $again->status);
        $this->assertSame(25, ChartDatasetCandle::count());
        $this->assertSame($firstRun, $secondRun);
    }

    public function test_generate_marks_dataset_failed_and_records_error(): void
    {
        $dataset = $this->service()->create(['candle_count' => 10, 'seed' => 5]);
        $dataset->update(['generator_type' => 'broken_type']);

        $result = $this->service()->generate($dataset);

        $this->assertSame(DatasetStatus::Failed, $result->status);
        $this->assertStringContainsString('Unknown dataset generator type', (string) $result->last_error);
        $this->assertSame(0, ChartDatasetCandle::count());
    }

    public function test_job_generates_pending_dataset_and_skips_ready_ones(): void
    {
        $dataset = $this->service()->create(['candle_count' => 15, 'seed' => 9]);

        (new GenerateDatasetJob($dataset->id))->handle($this->service());

        $dataset->refresh();
        $this->assertSame(DatasetStatus::Ready, $dataset->status);
        $this->assertSame(15, $dataset->candles()->count());

        // Running the job again on a ready dataset is a no-op
        (new GenerateDatasetJob($dataset->id))->handle($this->service());
        $this->assertSame(15, $dataset->fresh()->candles()->count());
    }

    public function test_command_generates_dataset_and_reports_unknown_ids(): void
    {
        $dataset = $this->service()->create([
            'name' => 'CLI Dataset',
            'start_at' => '1999-12-31 00:00:00',
            'candle_count' => 20,
            'seed' => 3,
        ]);

        $this->artisan('dataset:generate', ['dataset' => $dataset->id])
            ->expectsOutputToContain('Dataset #'.$dataset->id.' ready')
            ->expectsOutputToContain('candles: 20')
            ->assertSuccessful();

        $this->assertSame(DatasetStatus::Ready, $dataset->fresh()->status);

        $this->artisan('dataset:generate', ['dataset' => 999999])
            ->expectsOutputToContain('not found')
            ->assertFailed();
    }

    public function test_create_and_generate_helper_returns_ready_dataset(): void
    {
        $dataset = $this->service()->createAndGenerate([
            'start_at' => '1985-06-01 00:00:00',
            'candle_count' => 12,
            'generator_type' => 'high_volatility',
            'seed' => 55,
        ]);

        $this->assertTrue($dataset->isReady());
        $this->assertSame(12, $dataset->candles()->count());
        $this->assertSame(1, ChartDataset::where('status', DatasetStatus::Ready)->count());
    }
}
