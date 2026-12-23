<?php

namespace App\Console\Commands;

use App\Enums\DatasetStatus;
use App\Models\ChartDataset;
use App\Services\Datasets\DatasetService;
use Illuminate\Console\Command;

class DatasetGenerateCommand extends Command
{
    protected $signature = 'dataset:generate {dataset : Chart dataset id}';

    protected $description = 'Generate (or regenerate) synthetic candles for a chart dataset';

    public function handle(DatasetService $service): int
    {
        $id = (int) $this->argument('dataset');
        $dataset = ChartDataset::find($id);

        if (! $dataset) {
            $this->error("Chart dataset #{$id} not found.");

            return self::FAILURE;
        }

        $this->line("Generating dataset #{$dataset->id} · {$dataset->name} · {$dataset->generator_type} · {$dataset->candle_count} candles from {$dataset->start_at->toIso8601String()}");

        $dataset = $service->generate($dataset);

        if ($dataset->status === DatasetStatus::Ready) {
            $this->info("Dataset #{$dataset->id} ready · candles: {$dataset->candle_count} · range: {$dataset->start_at->toDateString()} → ".($dataset->end_at?->toDateString() ?? '—'));

            return self::SUCCESS;
        }

        $this->error('Dataset generation failed: '.($dataset->last_error ?? 'unknown error'));

        return self::FAILURE;
    }
}
