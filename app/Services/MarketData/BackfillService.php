<?php

namespace App\Services\MarketData;

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Models\DataSyncRun;
use App\Models\Symbol;
use App\Services\MarketData\Exceptions\MarketDataException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Pulls historical candles from a symbol's provider into market_candles.
 * Chunked, resumable (checkpoint in data_sync_runs.next_cursor) and idempotent (CandleStore upsert).
 */
class BackfillService
{
    public function __construct(
        protected MarketDataManager $manager,
        protected CandleStore $store,
    ) {}

    public function createRun(Symbol $symbol, string $timeframe, CarbonInterface $from, CarbonInterface $to, SyncType $type = SyncType::Backfill): DataSyncRun
    {
        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();

        return DataSyncRun::create([
            'symbol_id' => $symbol->id,
            'timeframe' => $timeframe,
            'type' => $type,
            'range_from' => $fromUtc,
            'range_to' => $toUtc,
            'next_cursor' => $fromUtc,
            'status' => SyncStatus::Pending,
        ]);
    }

    public function start(Symbol $symbol, string $timeframe, CarbonInterface $from, CarbonInterface $to, ?int $maxChunks = null, SyncType $type = SyncType::Backfill): DataSyncRun
    {
        return $this->run($this->createRun($symbol, $timeframe, $from, $to, $type), $maxChunks);
    }

    /**
     * Process up to $maxChunks provider batches. Leaves the run in "running" state (with a saved
     * checkpoint) when the range is not finished yet — calling run() again resumes from there.
     */
    public function run(DataSyncRun $run, ?int $maxChunks = null): DataSyncRun
    {
        $run->refresh();

        if ($run->status === SyncStatus::Completed) {
            return $run;
        }

        $run->loadMissing('symbol.source');
        $symbol = $run->symbol;

        try {
            $provider = $this->manager->forSource($symbol->source);
        } catch (MarketDataException $e) {
            $run->update([
                'status' => SyncStatus::Failed,
                'last_error' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            return $run->refresh();
        }

        $maxChunks ??= (int) config('market.backfill.max_chunks_per_run', 500);
        $cursor = ($run->next_cursor ?? $run->range_from)->toImmutable()->utc();
        $rangeEnd = ($run->range_to ?? CarbonImmutable::now('UTC'))->toImmutable()->utc();

        $run->update([
            'status' => SyncStatus::Running,
            'started_at' => $run->started_at ?? now(),
            'last_error' => null,
            'finished_at' => null,
        ]);

        for ($chunk = 0; $chunk < $maxChunks; $chunk++) {
            if ($cursor->greaterThanOrEqualTo($rangeEnd)) {
                return $this->complete($run);
            }

            try {
                $candles = $provider->fetchCandles($symbol, $run->timeframe, $cursor, $rangeEnd);
            } catch (Throwable $e) {
                $run->update([
                    'status' => SyncStatus::Failed,
                    'last_error' => $e->getMessage(),
                    'finished_at' => now(),
                ]);

                return $run->refresh();
            }

            if ($candles->isEmpty()) {
                return $this->complete($run);
            }

            $written = $this->store->upsert($symbol, $run->timeframe, $candles, $run->type->value);

            // Candle open times are minute-aligned, so +1 second moves past the last candle safely.
            $cursor = $this->afterCandle($candles->last()->time);

            $run->update([
                'next_cursor' => $cursor,
                'rows_imported' => $run->rows_imported + $written,
                'chunks_done' => $run->chunks_done + 1,
            ]);
        }

        return $run->refresh();
    }

    protected function afterCandle(CarbonInterface $lastCandleTime): CarbonImmutable
    {
        return CarbonImmutable::instance($lastCandleTime)->utc()->addSecond();
    }

    protected function complete(DataSyncRun $run): DataSyncRun
    {
        $run->update([
            'status' => SyncStatus::Completed,
            'finished_at' => now(),
        ]);

        return $run->refresh();
    }
}
