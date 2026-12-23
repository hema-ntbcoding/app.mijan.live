<?php

namespace App\Jobs\MarketData;

use App\Enums\SyncStatus;
use App\Models\DataSyncRun;
use App\Services\MarketData\BackfillService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs a bounded slice of a backfill run and re-dispatches itself until the
 * checkpoint reaches the end of the range (keeps each queue job short).
 */
class BackfillCandlesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $runId, public ?int $maxChunks = null) {}

    public function handle(BackfillService $service): void
    {
        $run = DataSyncRun::find($this->runId);

        if (! $run || $run->status === SyncStatus::Completed) {
            return;
        }

        $maxChunks = $this->maxChunks ?? (int) config('market.backfill.chunks_per_job', 25);
        $run = $service->run($run, $maxChunks);

        if ($run->status === SyncStatus::Running) {
            static::dispatch($run->id, $this->maxChunks);
        }
    }
}
