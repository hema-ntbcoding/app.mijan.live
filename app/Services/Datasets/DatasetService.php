<?php

namespace App\Services\Datasets;

use App\Enums\DatasetStatus;
use App\Enums\DatasetVisibility;
use App\Models\ChartDataset;
use App\Models\User;
use App\Services\MarketData\DTO\CandleData;
use App\Support\MarketData\Timeframe;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Creates chart_datasets records and materialises their synthetic candles in chart_dataset_candles.
 */
class DatasetService
{
    public function __construct(protected DatasetGenerator $generator) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, ?User $user = null): ChartDataset
    {
        $type = (string) ($attributes['generator_type'] ?? 'random_walk');

        if (! in_array($type, DatasetGenerator::TYPES, true)) {
            throw new InvalidArgumentException("Unknown dataset generator type [$type]. Allowed: ".implode(', ', DatasetGenerator::TYPES).'.');
        }

        $timeframe = Timeframe::parse((string) ($attributes['base_timeframe'] ?? config('market.base_timeframe', '1m')));
        $start = CarbonImmutable::parse($attributes['start_at'] ?? CarbonImmutable::now('UTC'), 'UTC')->utc();

        if (isset($attributes['candle_count'])) {
            $count = (int) $attributes['candle_count'];
        } elseif (isset($attributes['end_at'])) {
            $end = CarbonImmutable::parse($attributes['end_at'], 'UTC')->utc();
            $count = (int) floor($start->diffInMinutes($end) / $timeframe->minutes);
        } else {
            $count = 500;
        }

        $max = (int) config('market.datasets.max_candles', 1500000);

        if ($count < 1 || $count > $max) {
            throw new InvalidArgumentException("Dataset candle count must be between 1 and {$max}.");
        }

        $visibility = $attributes['visibility'] ?? DatasetVisibility::Private;

        if (! $visibility instanceof DatasetVisibility) {
            $visibility = DatasetVisibility::from((string) $visibility);
        }

        return ChartDataset::create([
            'user_id' => $user?->id ?? $attributes['user_id'] ?? null,
            'name' => (string) ($attributes['name'] ?? 'Synthetic '.strtoupper(str_replace('_', ' ', $type))),
            'symbol_label' => strtoupper((string) ($attributes['symbol_label'] ?? 'SYNTH')),
            'market_type' => 'synthetic',
            'base_timeframe' => $timeframe->token,
            'start_at' => $start,
            'end_at' => $start->addMinutes($count * $timeframe->minutes),
            'candle_count' => $count,
            'generator_type' => $type,
            'generator_params' => $attributes['generator_params'] ?? [],
            'seed' => isset($attributes['seed']) ? (int) $attributes['seed'] : random_int(1, 2000000000),
            'visibility' => $visibility,
            'status' => DatasetStatus::Pending,
        ]);
    }

    /**
     * Materialise (or regenerate) the dataset candles — deterministic for a given seed/spec.
     */
    public function generate(ChartDataset $dataset): ChartDataset
    {
        $dataset->update(['status' => DatasetStatus::Generating, 'last_error' => null]);

        try {
            $timeframe = Timeframe::parse($dataset->base_timeframe);

            $spec = [
                'start_at' => CarbonImmutable::instance($dataset->start_at)->utc(),
                'count' => (int) $dataset->candle_count,
                'seed' => (int) $dataset->seed,
                'generator_type' => $dataset->generator_type,
                'params' => (array) ($dataset->generator_params ?? []),
                'timeframe' => $timeframe,
            ];

            $dataset->candles()->delete();

            $chunkSize = max(100, (int) config('market.datasets.insert_chunk_size', 1000));
            $now = now()->utc()->format('Y-m-d H:i:s');
            $chunk = [];
            $written = 0;
            $lastTime = null;

            foreach ($this->generator->stream($spec) as $candle) {
                $chunk[] = $this->toRow($dataset->id, $candle, $now);
                $lastTime = $candle->time;

                if (count($chunk) >= $chunkSize) {
                    $this->insert($chunk);
                    $written += count($chunk);
                    $chunk = [];
                }
            }

            if ($chunk !== []) {
                $this->insert($chunk);
                $written += count($chunk);
            }

            $dataset->update([
                'status' => DatasetStatus::Ready,
                'candle_count' => $written,
                'end_at' => $lastTime?->addMinutes($timeframe->minutes),
                'last_error' => null,
            ]);
        } catch (Throwable $e) {
            $dataset->update([
                'status' => DatasetStatus::Failed,
                'last_error' => $e->getMessage(),
            ]);
        }

        return $dataset->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createAndGenerate(array $attributes, ?User $user = null): ChartDataset
    {
        return $this->generate($this->create($attributes, $user));
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function insert(array $rows): void
    {
        DB::table('chart_dataset_candles')->upsert(
            $rows,
            ['chart_dataset_id', 'time'],
            [
                'open', 'high', 'low', 'close',
                'ask_open', 'ask_high', 'ask_low', 'ask_close',
                'spread_points', 'spread_price',
                'tick_volume', 'real_volume', 'trades_count',
                'bid_ask_source', 'is_final', 'extra', 'updated_at',
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function toRow(int $datasetId, CandleData $candle, string $now): array
    {
        $price = fn (?float $value) => $value === null ? null : number_format($value, 8, '.', '');

        return [
            'chart_dataset_id' => $datasetId,
            'time' => $candle->time->utc()->format('Y-m-d H:i:s'),
            'open' => number_format($candle->open, 8, '.', ''),
            'high' => number_format($candle->high, 8, '.', ''),
            'low' => number_format($candle->low, 8, '.', ''),
            'close' => number_format($candle->close, 8, '.', ''),
            'ask_open' => $price($candle->askOpen),
            'ask_high' => $price($candle->askHigh),
            'ask_low' => $price($candle->askLow),
            'ask_close' => $price($candle->askClose),
            'spread_points' => $candle->spreadPoints,
            'spread_price' => $price($candle->spreadPrice),
            'tick_volume' => $candle->tickVolume,
            'real_volume' => $price($candle->realVolume),
            'trades_count' => $candle->tradesCount,
            'bid_ask_source' => $candle->bidAskSource->value,
            'is_final' => $candle->isFinal,
            'extra' => $candle->extra === [] ? null : json_encode($candle->extra, JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
