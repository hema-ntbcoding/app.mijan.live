<?php

namespace Tests\Feature\MarketData;

use App\Enums\BidAskSource;
use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Jobs\MarketData\BackfillCandlesJob;
use App\Models\DataSyncRun;
use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Services\MarketData\BackfillService;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use App\Services\MarketData\MarketDataManager;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\MarketData\FakeMarketDataProvider;
use Tests\TestCase;

class BackfillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);

        config()->set('market.providers.binance.driver', FakeMarketDataProvider::class);
        // Keep the suite hermetic: Exness is wired to a real local bridge in production, tests treat it as unconfigured.
        config()->set('market.providers.exness.driver', null);
        app(MarketDataManager::class)->forget();
        FakeMarketDataProvider::reset();
    }

    protected function tearDown(): void
    {
        FakeMarketDataProvider::reset();

        parent::tearDown();
    }

    private function btc(): Symbol
    {
        return Symbol::with('source')->where('code', 'BTCUSDT')->firstOrFail();
    }

    private function service(): BackfillService
    {
        return app(BackfillService::class);
    }

    private function at(string $utc): CarbonImmutable
    {
        return CarbonImmutable::parse($utc, 'UTC');
    }

    /**
     * @return array<int, CandleData>
     */
    private function candles(int $count, string $start = '2026-12-03 03:30:00', float $base = 100.0): array
    {
        $t = $this->at($start);

        return collect(range(0, $count - 1))->map(function (int $i) use ($t, $base) {
            $open = $base + $i;

            return new CandleData(
                time: $t->addMinutes($i),
                open: $open,
                high: $open + 0.5,
                low: $open - 0.5,
                close: $open + 0.25,
                realVolume: 10.5 + $i,
                tradesCount: 100 + $i,
                bidAskSource: BidAskSource::None,
                isFinal: true,
                extra: ['quote_volume' => '1.0'],
            );
        })->all();
    }

    public function test_backfill_stores_normalised_candles_and_completes_the_run(): void
    {
        FakeMarketDataProvider::serve($this->candles(5));

        $run = $this->service()->start($this->btc(), '1m', $this->at('2026-12-03 03:30:00'), $this->at('2026-12-03 04:00:00'));

        $this->assertSame(SyncStatus::Completed, $run->status);
        $this->assertSame(SyncType::Backfill, $run->type);
        $this->assertSame(5, $run->rows_imported);
        $this->assertSame(1, $run->chunks_done);
        $this->assertNotNull($run->started_at);
        $this->assertNotNull($run->finished_at);
        $this->assertNull($run->last_error);
        $this->assertSame('2026-12-03 03:34:01', $run->next_cursor->format('Y-m-d H:i:s'));

        $this->assertSame(5, MarketCandle::count());

        $candle = MarketCandle::forSymbol($this->btc()->id, '1m')->orderBy('time')->firstOrFail();
        $this->assertSame('2026-12-03 03:30:00', $candle->time->format('Y-m-d H:i:s'));
        $this->assertSame('100.00000000', $candle->open);
        $this->assertSame('100.50000000', $candle->high);
        $this->assertSame('99.50000000', $candle->low);
        $this->assertSame('100.25000000', $candle->close);
        $this->assertSame('10.50000000', $candle->real_volume);
        $this->assertSame(100, $candle->trades_count);
        $this->assertSame(BidAskSource::None, $candle->bid_ask_source);
        $this->assertSame('backfill', $candle->origin);
        $this->assertTrue($candle->is_final);
        $this->assertSame(['quote_volume' => '1.0'], $candle->extra);
        $this->assertNull($candle->ask_open);
    }

    public function test_backfill_advances_cursor_across_multiple_provider_batches(): void
    {
        FakeMarketDataProvider::serve($this->candles(5), batchSize: 2);

        $run = $this->service()->start($this->btc(), '1m', $this->at('2026-12-03 03:30:00'), $this->at('2026-12-03 04:00:00'));

        $this->assertSame(SyncStatus::Completed, $run->status);
        $this->assertSame(5, $run->rows_imported);
        $this->assertSame(3, $run->chunks_done);
        $this->assertSame(5, MarketCandle::count());

        // 3 data batches (2 + 2 + 1) followed by one empty call that closes the run
        $this->assertCount(4, FakeMarketDataProvider::$calls);
        $this->assertSame('2026-12-03 03:30:00', FakeMarketDataProvider::$calls[0]['from']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 03:31:01', FakeMarketDataProvider::$calls[1]['from']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 03:33:01', FakeMarketDataProvider::$calls[2]['from']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 03:34:01', FakeMarketDataProvider::$calls[3]['from']->format('Y-m-d H:i:s'));
    }

    public function test_backfill_pauses_at_checkpoint_and_resumes_without_gaps_or_duplicates(): void
    {
        FakeMarketDataProvider::serve($this->candles(5), batchSize: 2);
        $from = $this->at('2026-12-03 03:30:00');
        $to = $this->at('2026-12-03 04:00:00');

        $run = $this->service()->start($this->btc(), '1m', $from, $to, maxChunks: 1);

        $this->assertSame(SyncStatus::Running, $run->status);
        $this->assertSame(2, $run->rows_imported);
        $this->assertSame(1, $run->chunks_done);
        $this->assertSame('2026-12-03 03:31:01', $run->next_cursor->format('Y-m-d H:i:s'));
        $this->assertNull($run->finished_at);
        $this->assertSame(2, MarketCandle::count());

        $resumed = $this->service()->run($run);

        $this->assertSame(SyncStatus::Completed, $resumed->status);
        $this->assertSame(5, $resumed->rows_imported);
        $this->assertSame(3, $resumed->chunks_done);
        $this->assertNotNull($resumed->finished_at);
        $this->assertSame(5, MarketCandle::count());

        // first call of the resumed pass starts exactly where the checkpoint was left
        $this->assertSame('2026-12-03 03:31:01', FakeMarketDataProvider::$calls[1]['from']->format('Y-m-d H:i:s'));
    }

    public function test_rerunning_backfill_is_idempotent_and_updates_existing_candles(): void
    {
        FakeMarketDataProvider::serve($this->candles(3));
        $from = $this->at('2026-12-03 03:30:00');
        $to = $this->at('2026-12-03 03:40:00');

        $this->service()->start($this->btc(), '1m', $from, $to);
        $this->assertSame(3, MarketCandle::count());
        $this->assertSame('100.25000000', MarketCandle::orderBy('time')->firstOrFail()->close);

        // Same range again, with a corrected close on the first candle
        $updated = $this->candles(3);
        $updated[0] = new CandleData(
            time: $this->at('2026-12-03 03:30:00'),
            open: 100,
            high: 112,
            low: 99,
            close: 111.75,
            realVolume: 25.0,
            tradesCount: 500,
            bidAskSource: BidAskSource::None,
            isFinal: true,
        );
        FakeMarketDataProvider::serve($updated);

        $second = $this->service()->start($this->btc(), '1m', $from, $to);

        $this->assertSame(SyncStatus::Completed, $second->status);
        $this->assertSame(3, MarketCandle::count());
        $first = MarketCandle::orderBy('time')->firstOrFail();
        $this->assertSame('111.75000000', $first->close);
        $this->assertSame(500, $first->trades_count);
    }

    public function test_backfill_marks_run_failed_when_provider_throws(): void
    {
        FakeMarketDataProvider::$exception = new MarketDataRequestException('Binance API error (500): upstream boom');

        $run = $this->service()->start($this->btc(), '1m', $this->at('2026-12-03 03:30:00'), $this->at('2026-12-03 04:00:00'));

        $this->assertSame(SyncStatus::Failed, $run->status);
        $this->assertSame('Binance API error (500): upstream boom', $run->last_error);
        $this->assertSame(0, $run->rows_imported);
        $this->assertNotNull($run->finished_at);
        $this->assertSame(0, MarketCandle::count());
    }

    public function test_backfill_fails_cleanly_when_provider_is_not_configured(): void
    {
        $gold = Symbol::with('source')->where('code', 'XAUUSD')->firstOrFail();

        $run = $this->service()->start($gold, '1m', $this->at('2026-12-03 03:30:00'), $this->at('2026-12-03 04:00:00'));

        $this->assertSame(SyncStatus::Failed, $run->status);
        $this->assertStringContainsString('[exness]', (string) $run->last_error);
        $this->assertSame(0, $run->rows_imported);
    }

    public function test_backfill_completes_when_provider_returns_no_candles(): void
    {
        FakeMarketDataProvider::serve([]);

        $run = $this->service()->start($this->btc(), '1m', $this->at('2026-12-03 03:30:00'), $this->at('2026-12-03 04:00:00'));

        $this->assertSame(SyncStatus::Completed, $run->status);
        $this->assertSame(0, $run->rows_imported);
        $this->assertSame(0, $run->chunks_done);
        $this->assertCount(1, FakeMarketDataProvider::$calls);
    }

    public function test_backfill_stops_at_range_end_without_an_extra_provider_call(): void
    {
        FakeMarketDataProvider::serve($this->candles(3));

        $run = $this->service()->start($this->btc(), '1m', $this->at('2026-12-03 03:30:00'), $this->at('2026-12-03 03:32:00'));

        $this->assertSame(SyncStatus::Completed, $run->status);
        $this->assertSame(3, $run->rows_imported);
        $this->assertSame(1, $run->chunks_done);
        $this->assertCount(1, FakeMarketDataProvider::$calls);
        $this->assertSame('2026-12-03 03:32:01', $run->next_cursor->format('Y-m-d H:i:s'));
    }

    public function test_backfill_command_runs_inline_and_reports_summary(): void
    {
        FakeMarketDataProvider::serve($this->candles(3));

        $this->artisan('market:backfill', [
            'symbol' => 'BTCUSDT',
            '--from' => '2026-12-03 03:30:00',
            '--to' => '2026-12-03 03:40:00',
        ])
            ->expectsOutputToContain('Backfill completed')
            ->expectsOutputToContain('candles written: 3')
            ->assertSuccessful();

        $this->assertSame(3, MarketCandle::count());
    }

    public function test_backfill_command_reports_checkpoint_and_resumes_via_run_option(): void
    {
        FakeMarketDataProvider::serve($this->candles(5), batchSize: 2);

        $this->artisan('market:backfill', [
            'symbol' => 'BTCUSDT',
            '--from' => '2026-12-03 03:30:00',
            '--to' => '2026-12-03 04:00:00',
            '--max-chunks' => '1',
        ])
            ->expectsOutputToContain('paused at checkpoint')
            ->expectsOutputToContain('market:backfill --run=')
            ->assertSuccessful();

        $run = DataSyncRun::firstOrFail();
        $this->assertSame(SyncStatus::Running, $run->status);

        $this->artisan('market:backfill', ['--run' => (string) $run->id])
            ->expectsOutputToContain('Backfill completed')
            ->assertSuccessful();

        $this->assertSame(SyncStatus::Completed, $run->fresh()->status);
        $this->assertSame(5, MarketCandle::count());
    }

    public function test_backfill_command_fails_for_unconfigured_provider_and_unknown_symbol(): void
    {
        $this->artisan('market:backfill', [
            'symbol' => 'XAUUSD',
            '--from' => '2026-12-03 03:30:00',
            '--to' => '2026-12-03 03:40:00',
        ])
            ->expectsOutputToContain('not configured')
            ->assertFailed();

        $this->artisan('market:backfill', ['symbol' => 'NOPE'])
            ->expectsOutputToContain('not found')
            ->assertFailed();

        $this->artisan('market:backfill', ['symbol' => 'BTCUSDT', '--timeframe' => '7m'])
            ->expectsOutputToContain('not standard')
            ->assertFailed();
    }

    public function test_job_processes_bounded_slices_and_redispatches_itself_until_complete(): void
    {
        Queue::fake();
        FakeMarketDataProvider::serve($this->candles(5), batchSize: 2);

        $run = $this->service()->createRun($this->btc(), '1m', $this->at('2026-12-03 03:30:00'), $this->at('2026-12-03 04:00:00'));

        (new BackfillCandlesJob($run->id, 1))->handle($this->service());

        $run->refresh();
        $this->assertSame(SyncStatus::Running, $run->status);
        $this->assertSame(2, $run->rows_imported);
        Queue::assertPushed(BackfillCandlesJob::class, fn (BackfillCandlesJob $job) => $job->runId === $run->id && $job->maxChunks === 1);

        // Faked continuation jobs are not executed — drive them manually until the range completes
        $guard = 0;
        while ($run->fresh()->status !== SyncStatus::Completed && $guard++ < 10) {
            (new BackfillCandlesJob($run->id, 1))->handle($this->service());
        }

        $this->assertSame(SyncStatus::Completed, $run->fresh()->status);
        $this->assertSame(5, MarketCandle::count());
        Queue::assertPushed(BackfillCandlesJob::class, 3);
    }
}
