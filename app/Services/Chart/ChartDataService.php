<?php

namespace App\Services\Chart;

use App\Enums\DatasetVisibility;
use App\Models\ChartDataset;
use App\Models\MarketCandle;
use App\Models\MarketQuote;
use App\Models\Symbol;
use App\Models\User;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\MarketOnDemandService;
use App\Services\MarketData\TimeframeAggregator;
use App\Support\MarketData\Timeframe;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Single source of chart payloads for the UI (symbols + synthetic datasets, any standard/custom timeframe).
 */
class ChartDataService
{
    public function __construct(
        protected TimeframeAggregator $aggregator,
        protected MarketOnDemandService $onDemand,
    ) {}

    /**
     * Instruments + timeframes available for the chart picker.
     *
     * @return array<string, mixed>
     */
    public function instruments(?User $user = null): array
    {
        $symbols = Symbol::with('source')
            ->active()
            ->whereHas('source', fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get()
            ->map(fn (Symbol $symbol) => $this->instrumentPayload($symbol))
            ->values();

        $datasets = $this->accessibleDatasets($user)
            ->orderByDesc('id')
            ->get()
            ->map(fn (ChartDataset $dataset) => $this->datasetPayload($dataset))
            ->values();

        return [
            'symbols' => $symbols->all(),
            'datasets' => $datasets->all(),
            'timeframes' => array_keys((array) config('market.timeframes', [])),
            'default_instrument' => $this->defaultInstrument($symbols, $datasets),
            'default_timeframe' => (string) config('market.chart.default_timeframe', '1m'),
            'limits' => [
                'default' => (int) config('market.candles.default_limit', 300),
                'max' => (int) config('market.candles.max_limit', 1500),
            ],
            'custom_timeframes' => $this->customTimeframeConfig(),
        ];
    }

    /**
     * Enabled flag + max amount per custom unit for the timeframe builder (m/h/d/w/M/Y).
     *
     * @return array<string, mixed>
     */
    protected function customTimeframeConfig(): array
    {
        $limits = (array) config('market.custom_timeframes', []);
        $maxMinutes = (int) ($limits['max_minutes'] ?? 525600);

        return [
            'enabled' => ! empty($limits['enabled']),
            'limits' => [
                'm' => min(9999, max(1, $maxMinutes)),
                'h' => min(9999, max(1, intdiv($maxMinutes, 60))),
                'd' => min(9999, max(1, intdiv($maxMinutes, 1440))),
                'w' => min(9999, max(1, intdiv($maxMinutes, 10080))),
                'M' => min(9999, max(1, (int) ($limits['max_months'] ?? 120))),
                'Y' => min(9999, max(1, (int) ($limits['max_years'] ?? 20))),
            ],
        ];
    }

    /**
     * Start of the candle window for a timeframe (calendar-aware for month / year tokens).
     */
    protected function windowStart(CarbonImmutable $to, Timeframe $tf, int $buckets): CarbonImmutable
    {
        return match ($tf->unit) {
            'M' => $to->subMonthsNoOverflow($tf->amount * $buckets),
            'Y' => $to->subYearsNoOverflow($tf->amount * $buckets),
            default => $to->subMinutes($tf->minutes * $buckets),
        };
    }

    /**
     * Chart candles payload for a symbol or dataset instrument, newest window of $limit buckets.
     *
     * @return array<string, mixed>
     */
    public function candles(
        string $instrumentKey,
        string $timeframeToken,
        int $limit = 300,
        ?CarbonInterface $before = null,
        ?User $user = null,
        bool $ensureHistory = true,
    ): array {
        [$type, $id] = $this->parseKey($instrumentKey);

        $tf = Timeframe::parse($timeframeToken);
        $limit = max(1, min($limit, (int) config('market.candles.max_limit', 1500)));

        // "before" is exclusive: the returned window ends just before that timestamp (lazy history loading)
        $beforeUtc = $before ? CarbonImmutable::instance($before)->utc() : null;

        if ($type === 'symbol') {
            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($ensureHistory && ! $beforeUtc) {
                $this->onDemand->ensureHistory($symbol);
            }

            $to = $beforeUtc ? $beforeUtc->subSecond() : CarbonImmutable::now('UTC');
            $from = $this->windowStart($to, $tf, $limit + 2);

            $all = $this->aggregator->aggregate($symbol, $tf, $from, $to);

            if ($all->isEmpty() && ! $beforeUtc) {
                $latest = MarketCandle::query()
                    ->where('symbol_id', $symbol->id)
                    ->where('timeframe', '1m')
                    ->where('time', '<=', $to)
                    ->max('time');

                if ($latest) {
                    $to = CarbonImmutable::parse($latest, 'UTC');
                    $from = $this->windowStart($to, $tf, $limit + 2);
                    $all = $this->aggregator->aggregate($symbol, $tf, $from, $to);
                }
            }

            $instrument = $this->instrumentPayload($symbol);
            $quote = MarketQuote::where('symbol_id', $symbol->id)->first();
            $quotePayload = $quote ? [
                'bid' => (float) $quote->bid,
                'ask' => (float) $quote->ask,
                'spread' => (float) $quote->spread,
                'time' => $quote->quoted_at->getTimestamp(),
            ] : null;
        } else {
            $dataset = $this->accessibleDatasets($user)->find($id);

            if (! $dataset) {
                throw new InvalidArgumentException("Unknown or inaccessible dataset [{$instrumentKey}].");
            }

            // Historical synthetic datasets open at their own end time, not "now"
            $datasetEnd = $dataset->end_at ? CarbonImmutable::instance($dataset->end_at)->utc() : CarbonImmutable::now('UTC');
            $to = $beforeUtc ? $beforeUtc->subSecond() : $datasetEnd;
            $from = $this->windowStart($to, $tf, $limit + 2);

            $all = $this->aggregator->aggregateDataset($dataset, $tf, $from, $to);
            $instrument = $this->datasetPayload($dataset);
            $quotePayload = null;
        }

        $hasMore = $all->count() > $limit;
        $window = $hasMore ? $all->take(-$limit)->values() : $all->values();

        return [
            'instrument' => $instrument,
            'timeframe' => $tf->token,
            'candles' => $window->map(fn (CandleData $candle) => $this->candlePayload($candle))->all(),
            'has_more' => $hasMore,
            'quote' => $quotePayload,
        ];
    }

    protected function parseKey(string $key): array
    {
        if (! preg_match('/^(symbol|dataset):(\d+)$/', $key, $parts)) {
            throw new InvalidArgumentException("Invalid instrument key [{$key}]. Expected symbol:{id} or dataset:{id}.");
        }

        return [$parts[1], (int) $parts[2]];
    }

    /**
     * @return Builder<ChartDataset>
     */
    protected function accessibleDatasets(?User $user): Builder
    {
        return ChartDataset::query()
            ->ready()
            ->where(function (Builder $query) use ($user) {
                $query->where('visibility', DatasetVisibility::Public)->orWhereNull('user_id');

                if ($user) {
                    $query->orWhere('user_id', $user->id);

                    if ($user->isAdmin()) {
                        $query->orWhereNotNull('user_id');
                    }
                }
            });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $symbols
     * @param  Collection<int, array<string, mixed>>  $datasets
     */
    protected function defaultInstrument(Collection $symbols, Collection $datasets): ?string
    {
        $withCandles = MarketCandle::query()->distinct()->pluck('symbol_id')->map(fn ($id) => (int) $id)->all();

        foreach ($symbols as $symbol) {
            if (in_array($symbol['id'], $withCandles, true)) {
                return $symbol['key'];
            }
        }

        $preferred = strtoupper((string) config('market.default_symbol', ''));
        $match = $symbols->first(fn (array $symbol) => $symbol['code'] === $preferred);

        return $match['key'] ?? $symbols->first()['key'] ?? $datasets->first()['key'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function instrumentPayload(Symbol $symbol): array
    {
        return [
            'key' => 'symbol:'.$symbol->id,
            'type' => 'symbol',
            'id' => $symbol->id,
            'code' => $symbol->code,
            'name' => $symbol->name,
            'source' => $symbol->source?->code,
            'source_name' => $symbol->source?->name,
            'digits' => (int) $symbol->digits,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function datasetPayload(ChartDataset $dataset): array
    {
        return [
            'key' => 'dataset:'.$dataset->id,
            'type' => 'dataset',
            'id' => $dataset->id,
            'code' => strtoupper((string) $dataset->symbol_label),
            'name' => $dataset->name,
            'source' => 'custom',
            'source_name' => 'Custom / Generated',
            'digits' => 2,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function candlePayload(CandleData $candle): array
    {
        return [
            'time' => $candle->time->getTimestamp(),
            'open' => $candle->open,
            'high' => $candle->high,
            'low' => $candle->low,
            'close' => $candle->close,
            'volume' => $candle->realVolume ?? ($candle->tickVolume !== null ? (float) $candle->tickVolume : null),
            'is_final' => $candle->isFinal,
        ];
    }
}
