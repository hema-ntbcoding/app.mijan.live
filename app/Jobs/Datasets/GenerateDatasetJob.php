<?php

namespace App\Jobs\Datasets;

use App\Enums\DatasetStatus;
use App\Models\ChartDataset;
use App\Services\Datasets\DatasetService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Generates the synthetic candles of a chart dataset on the queue.
 */
class GenerateDatasetJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public int $datasetId) {}

    public function handle(DatasetService $service): void
    {
        $dataset = ChartDataset::find($this->datasetId);

        if (! $dataset || $dataset->status === DatasetStatus::Ready) {
            return;
        }

        $service->generate($dataset);
    }
}
