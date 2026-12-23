<?php

namespace App\Console\Commands;

use App\Enums\SyncStatus;
use App\Jobs\MarketData\BackfillCandlesJob;
use App\Models\DataSyncRun;
use App\Models\Symbol;
use App\Services\MarketData\BackfillService;
use App\Services\MarketData\Exceptions\MarketDataException;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class MarketBackfillCommand extends Command
{
    protected $signature = 'market:backfill
        {symbol? : Symbol code, e.g. XAUUSD or BTCUSDT}
        {--timeframe=1m : Base timeframe to backfill}
        {--from= : UTC start (default: configured lookback before --to)}
        {--to= : UTC end (default: now)}
        {--max-chunks= : Maximum provider batches to fetch in this run}
        {--run= : Resume an existing sync run id instead of starting a new one}
        {--queue : Dispatch to the queue instead of running inline}';

    protected $description = 'Backfill historical candles into market_candles (chunked, resumable, idempotent)';

    public function handle(BackfillService $service): int
    {
        $maxChunks = $this->option('max-chunks') !== null ? (int) $this->option('max-chunks') : null;

        try {
            $runId = $this->option('run');

            if ($runId !== null) {
                return $this->resumeRun($service, (int) $runId, $maxChunks);
            }

            $code = strtoupper((string) $this->argument('symbol'));

            if ($code === '') {
                $this->error('Provide a symbol code (e.g. market:backfill XAUUSD) or resume with --run=<id>.');

                return self::FAILURE;
            }

            $symbol = Symbol::with('source')->where('code', $code)->first();

            if (! $symbol) {
                $this->error("Symbol [{$code}] not found. Seed market metadata first: php artisan db:seed --class=MarketDataSeeder");

                return self::FAILURE;
            }

            $timeframe = (string) $this->option('timeframe');

            if (! array_key_exists($timeframe, (array) config('market.timeframes', []))) {
                $this->error("Timeframe [{$timeframe}] is not standard. Backfill stores standard candles; custom timeframes are aggregated later.");

                return self::FAILURE;
            }

            $to = $this->parseDate($this->option('to')) ?? CarbonImmutable::now('UTC');
            $from = $this->parseDate($this->option('from')) ?? $to->subDays((int) config('market.backfill.default_lookback_days', 3));

            if ($from->greaterThanOrEqualTo($to)) {
                $this->error('The --from time must be before --to.');

                return self::FAILURE;
            }

            $this->line("Backfill {$symbol->code} ({$symbol->source->code}) {$timeframe} · {$from->toIso8601String()} → {$to->toIso8601String()}");

            if ($this->option('queue')) {
                $run = $service->createRun($symbol, $timeframe, $from, $to);
                BackfillCandlesJob::dispatch($run->id, $maxChunks);
                $this->info("Dispatched BackfillCandlesJob for run #{$run->id}.");

                return self::SUCCESS;
            }

            return $this->report($service->start($symbol, $timeframe, $from, $to, $maxChunks));
        } catch (MarketDataException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Invalid input or unexpected error: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    protected function resumeRun(BackfillService $service, int $runId, ?int $maxChunks): int
    {
        $run = DataSyncRun::find($runId);

        if (! $run) {
            $this->error("Sync run #{$runId} not found.");

            return self::FAILURE;
        }

        if ($this->option('queue')) {
            BackfillCandlesJob::dispatch($run->id, $maxChunks);
            $this->info("Dispatched BackfillCandlesJob to resume run #{$run->id}.");

            return self::SUCCESS;
        }

        return $this->report($service->run($run, $maxChunks));
    }

    protected function parseDate(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value, 'UTC')->utc();
    }

    protected function report(DataSyncRun $run): int
    {
        $run->loadMissing('symbol');

        $summary = 'Run #'.$run->id.' · '.$run->symbol->code.' '.$run->timeframe
            .' · chunks: '.$run->chunks_done
            .' · candles written: '.$run->rows_imported
            .' · cursor: '.($run->next_cursor?->toIso8601String() ?? '—');

        if ($run->status === SyncStatus::Completed) {
            $this->info('Backfill completed. '.$summary);

            return self::SUCCESS;
        }

        if ($run->status === SyncStatus::Running) {
            $this->warn('Backfill paused at checkpoint. '.$summary);
            $this->line("Resume with: php artisan market:backfill --run={$run->id}");

            return self::SUCCESS;
        }

        $this->error('Backfill failed. '.$summary.' · '.($run->last_error ?? 'unknown error'));

        return self::FAILURE;
    }
}
