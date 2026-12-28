<?php

namespace App\Services\Chart;

use App\Enums\DatasetVisibility;
use App\Enums\MarketType;
use App\Enums\SpecialFeature;
use App\Models\ChartDataset;
use App\Models\ChartDatasetCandle;
use App\Models\DataSource;
use App\Models\MarketCandle;
use App\Models\MarketQuote;
use App\Models\Symbol;
use App\Models\User;
use App\Services\Geo\TimezoneService;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\MarketOnDemandService;
use App\Services\MarketData\TimeframeAggregator;
use App\Support\MarketData\Timeframe;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Single source of chart payloads for the UI (symbols + synthetic datasets, any standard/custom timeframe).
 */
class ChartDataService
{
    public function __construct(
        protected TimeframeAggregator $aggregator,
        protected MarketOnDemandService $onDemand,
        protected MicroCandleService $micro,
    ) {}

    /**
     * Instruments + timeframes available for the chart picker.
     *
     * @return array<string, mixed>
     */
    public function instruments(?User $user = null): array
    {
        // Legacy/list endpoint: bounded so a large synced catalog (100k+ Fyers symbols) never
        // gets hydrated into memory. The chart uses chartConfig() + searchInstruments() instead.
        $allowedTypes = $this->allowedMarketTypes($user);

        $symbols = Symbol::with('source')
            ->active()
            ->whereIn('market_type', $allowedTypes)
            ->whereHas('source', fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('id')
            ->limit(max(1, (int) config('market.chart.instruments_list_limit', 500)))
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
            'timeframes' => $this->timeframeTokens(),
            'default_instrument' => $this->defaultInstrument($symbols, $datasets),
            'default_timeframe' => (string) config('market.chart.default_timeframe', '1m'),
            'limits' => [
                'default' => (int) config('market.candles.default_limit', 300),
                'max' => (int) config('market.candles.max_limit', 1500),
            ],
            'custom_timeframes' => $this->customTimeframeConfig(),
            'candle_types' => $this->candleTypeConfig(),
        ];
    }

    /**
     * Lightweight chart boot config: never embeds the full symbol catalog. The picker loads
     * results through searchInstruments() while a small initial set keeps first paint + tests happy.
     *
     * @return array<string, mixed>
     */
    public function chartConfig(?User $user = null): array
    {
        $allowedTypes = $this->allowedMarketTypes($user);

        $datasets = $this->accessibleDatasets($user)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (ChartDataset $dataset) => $this->datasetPayload($dataset))
            ->values();

        $defaultSymbol = $this->resolveDefaultSymbol($allowedTypes);
        $symbols = Symbol::with('source')
            ->active()
            ->whereIn('market_type', $allowedTypes)
            ->whereHas('source', fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('id')
            ->limit(12)
            ->get()
            ->map(fn (Symbol $symbol) => $this->instrumentPayload($symbol))
            ->values();

        if ($defaultSymbol) {
            $payload = $this->instrumentPayload($defaultSymbol);

            if (! $symbols->contains(fn (array $symbol) => $symbol['key'] === $payload['key'])) {
                $symbols->prepend($payload);
            }
        }

        $defaultInstrument = $defaultSymbol
            ? 'symbol:'.$defaultSymbol->id
            : ($datasets->first()['key'] ?? $symbols->first()['key'] ?? null);

        return [
            'symbols' => $symbols->values()->all(),
            'datasets' => $datasets->all(),
            'market_types' => $allowedTypes,
            'special_features' => $this->allowedSpecialFeatures($user),
            'timeframes' => $this->timeframeTokens(),
            'default_instrument' => $defaultInstrument,
            'default_timeframe' => (string) config('market.chart.default_timeframe', '1m'),
            'live' => [
                'poll_ms' => max(250, (int) config('market.chart.live_poll_ms', 500)),
                'seconds_poll_ms' => max(250, (int) config('market.chart.live_seconds_poll_ms', 500)),
                'micro_poll_ms' => max(250, (int) config('market.chart.micro_poll_ms', 500)),
                'micro_live_limit' => max(2, min(50, (int) config('market.chart.micro_live_limit', 50))),
            ],
            'limits' => [
                'default' => (int) config('market.candles.default_limit', 300),
                'max' => (int) config('market.candles.max_limit', 1500),
            ],
            'custom_timeframes' => $this->customTimeframeConfig(),
            'candle_types' => $this->candleTypeConfig(),
            'timezone' => [
                'profile' => TimezoneService::normalize($user?->timezone ?? 'auto'),
            ],
            'timezones' => array_values(array_diff(TimezoneService::allowed(), ['auto'])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function candleTypeConfig(): array
    {
        $config = (array) config('market.candle_types', []);
        $rangeMinMultiplier = max(0.01, (float) ($config['range']['min_multiplier'] ?? 0.25));
        $rangeMaxMultiplier = max($rangeMinMultiplier, (float) ($config['range']['max_multiplier'] ?? 50));

        return [
            'default' => 'time',
            'time' => ['enabled' => true],
            'ticks' => [
                'enabled' => (bool) ($config['ticks']['enabled'] ?? true),
                'default' => (int) ($config['ticks']['default'] ?? 100),
                'presets' => array_values(array_map('intval', (array) ($config['ticks']['presets'] ?? [5, 10, 25, 50, 100, 250, 500, 1000, 2000]))),
                'min' => (int) ($config['ticks']['min'] ?? 5),
                'max' => (int) ($config['ticks']['max'] ?? 5000),
            ],
            'range' => [
                'enabled' => (bool) ($config['range']['enabled'] ?? true),
                'presets' => array_values(array_map('floatval', (array) ($config['range']['presets'] ?? [0.5, 1, 2, 5, 10]))),
                'price_factor' => (float) ($config['range']['price_factor'] ?? 0.00025),
                'min_multiplier' => $rangeMinMultiplier,
                'max_multiplier' => $rangeMaxMultiplier,
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function timeframeTokens(): array
    {
        return array_values(array_unique(array_merge(
            array_keys((array) config('market.second_timeframes', [])),
            array_keys((array) config('market.timeframes', [])),
        )));
    }

    /**
     * @param  array<int, string>  $allowedTypes
     */
    protected function resolveDefaultSymbol(array $allowedTypes): ?Symbol
    {
        if ($allowedTypes === []) {
            return null;
        }

        $activeSymbols = fn () => Symbol::with('source')
            ->active()
            ->whereIn('market_type', $allowedTypes)
            ->whereHas('source', fn (Builder $query) => $query->where('is_active', true));

        $preferred = strtoupper((string) config('market.default_symbol', ''));

        if ($preferred !== '' && ($match = $activeSymbols()->where('code', $preferred)->first())) {
            return $match;
        }

        $withCandles = MarketCandle::query()
            ->select('symbol_id')
            ->distinct()
            ->limit(500)
            ->pluck('symbol_id');

        if ($withCandles->isNotEmpty() && ($match = $activeSymbols()->whereIn('id', $withCandles)->orderBy('sort_order')->orderBy('code')->first())) {
            return $match;
        }

        return $activeSymbols()->orderBy('sort_order')->orderBy('code')->first();
    }

    /**
     * Server-side instrument search for large provider catalogs (Fyers 100k+ symbols).
     * Matches all tokens against ticker / company name / provider, ranks best matches first and
     * returns provider facet counts for the current query.
     *
     * @return array<string, mixed>
     */
    public function searchInstruments(
        string $query = '',
        ?string $source = null,
        int $limit = 60,
        int $offset = 0,
        ?User $user = null,
        ?string $type = null,
    ): array {
        $limit = max(1, min($limit, 100));
        $offset = max(0, $offset);
        $rawQuery = trim($query);
        $tokens = array_values(array_filter(preg_split('/\s+/', strtolower($rawQuery)) ?: []));
        $source = strtolower(trim((string) $source));
        $source = ($source === '' || $source === 'all') ? null : $source;
        $type = strtolower(trim((string) $type));
        $type = ($type === '' || $type === 'all') ? null : $type;
        $allowedTypes = $this->allowedMarketTypes($user);

        $emptyResponse = [
            'items' => [],
            'total' => 0,
            'total_instruments' => 0,
            'limit' => $limit,
            'offset' => $offset,
            'next_offset' => $offset,
            'has_more' => false,
            'facets' => [],
            'types' => [],
        ];

        if ($allowedTypes === []) {
            return $emptyResponse;
        }

        if ($type !== null && ! in_array($type, $allowedTypes, true)) {
            return $emptyResponse;
        }

        $symbolsBase = fn () => DB::table('symbols')
            ->join('data_sources', 'data_sources.id', '=', 'symbols.data_source_id')
            ->where('symbols.is_active', true)
            ->where('data_sources.is_active', true)
            ->whereIn('symbols.market_type', $allowedTypes);

        $applyTokens = function ($builder) use ($tokens) {
            foreach ($tokens as $token) {
                $like = '%'.$token.'%';
                $builder->where(function ($sub) use ($like) {
                    $sub->where('symbols.code', 'like', $like)
                        ->orWhere('symbols.name', 'like', $like)
                        ->orWhere('data_sources.code', 'like', $like)
                        ->orWhere('data_sources.name', 'like', $like);
                });
            }

            return $builder;
        };

        // One grouped scan builds the provider x market-type count matrix used for both chip rows
        // plus totals — no extra count scans across the 140k+ catalog.
        $matrixRows = $applyTokens($symbolsBase())
            ->select(
                'data_sources.code as source_code',
                'symbols.market_type as market_type',
                DB::raw('count(*) as aggregate'),
            )
            ->groupBy('data_sources.code', 'symbols.market_type')
            ->get();

        $matrix = [];

        foreach ($matrixRows as $row) {
            $matrix[(string) $row->source_code][(string) $row->market_type] = (int) $row->aggregate;
        }

        $facets = DataSource::query()
            ->where('is_active', true)
            ->where('code', '!=', 'custom')
            ->get(['code', 'name'])
            ->map(function (DataSource $dataSource) use ($matrix, $type) {
                $counts = $matrix[$dataSource->code] ?? [];
                $count = $type === null ? array_sum($counts) : (int) ($counts[$type] ?? 0);

                return [
                    'key' => $dataSource->code,
                    'label' => $dataSource->name,
                    'count' => $count,
                ];
            })
            ->all();

        $allDatasets = $this->accessibleDatasets($user)->orderByDesc('id')->get();
        $queryMatchedDatasets = $allDatasets
            ->filter(fn (ChartDataset $dataset) => $this->datasetMatchesQuery($dataset, $tokens))
            ->values();
        $matchingDatasets = ($type === null || $type === MarketType::Synthetic->value)
            ? $queryMatchedDatasets
            : collect();

        if ($allDatasets->isNotEmpty()) {
            $facets[] = ['key' => 'custom', 'label' => 'Datasets', 'count' => $matchingDatasets->count()];
        }

        usort($facets, fn (array $a, array $b) => ($b['count'] <=> $a['count']) ?: strcmp($a['label'], $b['label']));
        $totalInstruments = array_sum(array_column($facets, 'count'));

        $typeLabels = MarketType::labels();
        $typeCounts = [];

        foreach ($matrix as $sourceCode => $counts) {
            if ($source !== null && $sourceCode !== $source) {
                continue;
            }

            foreach ($counts as $marketType => $count) {
                $typeCounts[$marketType] = ($typeCounts[$marketType] ?? 0) + $count;
            }
        }

        $datasetTypeCount = ($source === null || $source === 'custom') ? $queryMatchedDatasets->count() : 0;

        if ($datasetTypeCount > 0) {
            $typeCounts[MarketType::Synthetic->value] = ($typeCounts[MarketType::Synthetic->value] ?? 0) + $datasetTypeCount;
        }

        $typeFacets = [];

        foreach ($typeLabels as $key => $label) {
            if (! in_array($key, $allowedTypes, true)) {
                continue;
            }

            $count = (int) ($typeCounts[$key] ?? 0);

            if ($count > 0 || $key === $type) {
                $typeFacets[] = ['key' => $key, 'label' => $label, 'count' => $count];
            }
        }

        foreach ($typeCounts as $key => $count) {
            if (! isset($typeLabels[$key]) && in_array($key, $allowedTypes, true) && $count > 0) {
                $typeFacets[] = ['key' => $key, 'label' => ucfirst((string) $key), 'count' => (int) $count];
            }
        }

        $symbolsTotal = 0;

        foreach ($matrix as $sourceCode => $counts) {
            if ($source !== null && $sourceCode !== $source) {
                continue;
            }

            foreach ($counts as $marketType => $count) {
                if ($type !== null && $marketType !== $type) {
                    continue;
                }

                $symbolsTotal += $count;
            }
        }

        $mapSymbol = fn ($row) => [
            'key' => 'symbol:'.$row->id,
            'type' => 'symbol',
            'id' => (int) $row->id,
            'code' => $row->code,
            'name' => $row->name,
            'market_type' => $row->market_type,
            'source' => $row->source,
            'source_name' => $row->source_name,
            'exchange_timezone' => strtolower((string) $row->source) === 'fyers' ? 'Asia/Kolkata' : 'UTC',
            'digits' => (int) $row->digits,
        ];

        $matchedSymbolsBuilder = function () use ($applyTokens, $symbolsBase, $source, $type) {
            $builder = $applyTokens($symbolsBase());

            if ($source !== null) {
                $builder->where('data_sources.code', $source);
            }

            if ($type !== null) {
                $builder->where('symbols.market_type', $type);
            }

            return $builder;
        };

        $selectSymbols = function ($builder) {
            return $builder->select(
                'symbols.id',
                'symbols.code',
                'symbols.name',
                'symbols.market_type',
                'symbols.digits',
                'data_sources.code as source',
                'data_sources.name as source_name',
            );
        };

        // Specific queries return a manageable match set — rank it in PHP (no expensive SQL filesort).
        $rankLimit = max(100, (int) config('market.chart.search_rank_limit', 2000));
        $sqlRankLimit = max($rankLimit, (int) config('market.chart.search_sql_rank_limit', 20000));

        $fetchSymbolsOrdered = function (int $start, int $take) use ($matchedSymbolsBuilder, $selectSymbols, $mapSymbol, $rawQuery, $symbolsTotal, $sqlRankLimit): array {
            if ($take <= 0) {
                return [];
            }

            $builder = $matchedSymbolsBuilder();

            if ($rawQuery === '') {
                $builder->orderByRaw("CASE WHEN data_sources.code IN ('exness', 'binance') THEN 0 ELSE 1 END")
                    ->orderBy('data_sources.code')
                    ->orderBy('symbols.code');
            } elseif ($symbolsTotal <= $sqlRankLimit) {
                // Broad matches still fit a light SQL sort: indices first, then NSE, then shortest ticker.
                $builder->orderByRaw('CASE WHEN symbols.code LIKE ? THEN 0 ELSE 1 END', ['%-INDEX'])
                    ->orderByRaw('CASE WHEN symbols.code LIKE ? THEN 0 ELSE 1 END', ['NSE:%'])
                    ->orderByRaw('CHAR_LENGTH(symbols.code)')
                    ->orderBy('symbols.code');
            } else {
                // Huge result sets page through primary-key order instead of filesorting 100k+ rows.
                $builder->orderBy('symbols.id');
            }

            return $selectSymbols($builder)
                ->offset($start)
                ->limit($take)
                ->get()
                ->map($mapSymbol)
                ->all();
        };

        $rankedSymbols = null;

        if ($rawQuery !== '' && $source !== 'custom' && $symbolsTotal > 0 && $symbolsTotal <= $rankLimit) {
            $rows = $selectSymbols($matchedSymbolsBuilder())->get()->map($mapSymbol)->all();
            $rankedSymbols = $this->rankSymbolPayloads($rows, $rawQuery);
        }

        $items = [];
        $nextOffset = $offset;
        $total = 0;
        $hasMore = false;
        $datasetsTotal = ($source === null || $source === 'custom') ? $matchingDatasets->count() : 0;

        if ($source === 'custom') {
            $datasetSlice = $matchingDatasets->slice($offset, $limit)->values();
            $items = $datasetSlice->map(fn (ChartDataset $dataset) => $this->datasetPayload($dataset))->all();
            $total = $datasetsTotal;
            $nextOffset = $offset + count($items);
            $hasMore = $nextOffset < $total;
        } elseif ($source === null) {
            $total = $symbolsTotal + $datasetsTotal;

            if ($offset < $symbolsTotal) {
                $take = min($limit, $symbolsTotal - $offset);
                $symbolItems = $rankedSymbols !== null
                    ? array_slice($rankedSymbols, $offset, $take)
                    : $fetchSymbolsOrdered($offset, $take);
            } else {
                $symbolItems = [];
            }

            $remaining = $limit - count($symbolItems);
            $datasetStart = max(0, $offset - $symbolsTotal);
            $datasetSlice = ($datasetsTotal > 0 && $remaining > 0 && $offset + count($symbolItems) >= $symbolsTotal)
                ? $matchingDatasets->slice($datasetStart, $remaining)->values()
                : collect();
            $datasetItems = $datasetSlice->map(fn (ChartDataset $dataset) => $this->datasetPayload($dataset))->all();
            $items = array_merge($symbolItems, $datasetItems);
            $nextOffset = $offset + count($items);
            $hasMore = $nextOffset < $total;
        } else {
            $items = $rankedSymbols !== null
                ? array_slice($rankedSymbols, $offset, $limit)
                : $fetchSymbolsOrdered($offset, $limit);
            $total = $symbolsTotal;
            $nextOffset = $offset + count($items);
            $hasMore = $nextOffset < $total;
        }

        return [
            'items' => $items,
            'total' => $total,
            'total_instruments' => $totalInstruments,
            'limit' => $limit,
            'offset' => $offset,
            'next_offset' => $nextOffset,
            'has_more' => $hasMore,
            'facets' => $facets,
            'types' => $typeFacets,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function rankSymbolPayloads(array $items, string $query): array
    {
        $phrase = strtolower(trim($query));
        $tokens = array_values(array_filter(preg_split('/\s+/', $phrase) ?: []));

        $score = function (array $item) use ($phrase, $tokens): int {
            $code = strtolower((string) ($item['code'] ?? ''));
            $name = strtolower((string) ($item['name'] ?? ''));
            $local = str_contains($code, ':') ? substr($code, strpos($code, ':') + 1) : $code;
            $bare = preg_replace('/-(eq|index|be|bl)$/', '', $local) ?? $local;

            if ($code === $phrase || $bare === $phrase) {
                return 0;
            }

            if (str_starts_with($code, $phrase) || str_starts_with($bare, $phrase)) {
                return 1;
            }

            if (str_starts_with($local, $phrase) || str_contains($local, $phrase)) {
                return 2;
            }

            if (str_contains($code.' '.$name, $phrase)) {
                return 3;
            }

            $words = preg_split('/[^a-z0-9]+/', $code.' '.$name) ?: [];
            $allTokensMatch = true;

            foreach ($tokens as $token) {
                $tokenMatched = false;

                foreach ($words as $word) {
                    if (str_starts_with($word, $token)) {
                        $tokenMatched = true;
                        break;
                    }
                }

                if (! $tokenMatched) {
                    $allTokensMatch = false;
                    break;
                }
            }

            return $allTokensMatch ? 4 : 5;
        };

        usort($items, function (array $a, array $b) use ($score): int {
            $codeA = strtoupper((string) ($a['code'] ?? ''));
            $codeB = strtoupper((string) ($b['code'] ?? ''));

            return $score($a) <=> $score($b)
                ?: (str_ends_with($codeA, '-INDEX') ? 0 : 1) <=> (str_ends_with($codeB, '-INDEX') ? 0 : 1)
                ?: (str_starts_with($codeA, 'NSE:') ? 0 : 1) <=> (str_starts_with($codeB, 'NSE:') ? 0 : 1)
                ?: strlen($codeA) <=> strlen($codeB)
                ?: strcmp($codeA, $codeB);
        });

        return array_values($items);
    }

    /**
     * @param  array<int, string>  $tokens
     */
    protected function datasetMatchesQuery(ChartDataset $dataset, array $tokens): bool
    {
        if ($tokens === []) {
            return true;
        }

        $haystack = strtolower($dataset->name.' '.$dataset->symbol_label.' custom dataset');

        foreach ($tokens as $token) {
            if (! str_contains($haystack, $token)) {
                return false;
            }
        }

        return true;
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
                's' => min(300, max(1, (int) ($limits['max_seconds'] ?? 300))),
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
     * Calendar buckets needed to fill $limit trading bars (markets are closed overnight/weekends).
     */
    protected function symbolWindowBuckets(Timeframe $tf, int $limit): int
    {
        $buckets = $limit + 2;

        return match ($tf->unit) {
            // Indian cash/F&O sessions are ~6h/day on weekdays (~18% of calendar time) → pad 6x.
            'm', 'h' => $buckets * 6,
            'd' => $buckets + max(20, (int) ceil($buckets * 0.6)),
            'w' => $buckets + max(12, (int) ceil($buckets * 0.1)),
            default => $buckets,
        };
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

    protected function windowEnd(CarbonImmutable $from, Timeframe $tf, int $buckets): CarbonImmutable
    {
        return match ($tf->unit) {
            'M' => $from->addMonthsNoOverflow($tf->amount * $buckets),
            'Y' => $from->addYearsNoOverflow($tf->amount * $buckets),
            default => $from->addMinutes($tf->minutes * $buckets),
        };
    }

    /**
     * @return array<int, string>
     */
    public function allowedMarketTypes(?User $user = null): array
    {
        return $user ? $user->allowedMarketTypes() : MarketType::values();
    }

    /**
     * @return array<int, string>
     */
    public function allowedSpecialFeatures(?User $user = null): array
    {
        return $user ? $user->allowedFeatures() : SpecialFeature::values();
    }

    public function canAccessInstrument(string $instrumentKey, ?User $user = null): bool
    {
        try {
            [$type, $id] = $this->parseKey($instrumentKey);
        } catch (InvalidArgumentException) {
            return false;
        }

        $allowedTypes = $this->allowedMarketTypes($user);

        if ($type === 'symbol') {
            $symbol = Symbol::query()->find($id);

            if (! $symbol) {
                return false;
            }

            return ! $symbol->market_type || in_array($symbol->market_type->value, $allowedTypes, true);
        }

        return $this->accessibleDatasets($user)->whereKey($id)->exists();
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
        ?CarbonInterface $after = null,
        string $candleType = 'time',
        int|float|string|null $candleSize = null,
    ): array {
        [$type, $id] = $this->parseKey($instrumentKey);

        $tf = Timeframe::parse($timeframeToken);
        $limit = max(1, min($limit, (int) config('market.candles.max_limit', 1500)));

        // "before" is exclusive: the returned window ends just before that timestamp (lazy history loading).
        // "after" is exclusive too: used to refill newer candles trimmed out of the in-memory window.
        $beforeUtc = $before ? CarbonImmutable::instance($before)->utc() : null;
        $afterUtc = $after ? CarbonImmutable::instance($after)->utc() : null;

        if ($beforeUtc && $afterUtc) {
            throw new InvalidArgumentException('Use either "before" or "after", not both.');
        }

        $candleType = strtolower(trim($candleType ?: 'time'));

        if (! in_array($candleType, ['time', 'ticks', 'range'], true)) {
            throw new InvalidArgumentException("Invalid candle type [{$candleType}]. Use time, ticks or range.");
        }

        if ($candleType !== 'time') {
            return $this->microCandles($type, $id, $tf, $candleType, $candleSize, $limit, $beforeUtc, $afterUtc, $user, ! $ensureHistory);
        }

        if ($tf->isSeconds()) {
            return $this->secondCandles($type, $id, $tf, $limit, $beforeUtc, $afterUtc, $user);
        }

        if ($type === 'symbol') {
            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $native = $this->onDemand->usesNativeTimeframe($symbol, $tf->token);

            if ($ensureHistory && ! $afterUtc) {
                if (! $beforeUtc) {
                    $this->onDemand->ensureHistory($symbol, $tf->token, $limit);
                } else {
                    $this->onDemand->ensureOlderHistory($symbol, $tf->token, $beforeUtc);
                }
            }

            $buckets = $this->symbolWindowBuckets($tf, $limit);

            if ($afterUtc) {
                $from = $afterUtc->addSecond();
                $to = $this->windowEnd($from, $tf, $buckets);

                $all = $native
                    ? $this->aggregator->native($symbol, $tf, $from, $to)
                    : $this->aggregator->aggregate($symbol, $tf, $from, $to);

                $all = $all
                    ->filter(fn (CandleData $candle) => $candle->time->getTimestamp() > $afterUtc->getTimestamp())
                    ->values();
            } else {
                $to = $beforeUtc ? $beforeUtc->subSecond() : CarbonImmutable::now('UTC');
                $from = $this->windowStart($to, $tf, $buckets);

                $all = $native
                    ? $this->aggregator->native($symbol, $tf, $from, $to)
                    : $this->aggregator->aggregate($symbol, $tf, $from, $to);

                if ($all->isEmpty() && ! $beforeUtc) {
                    $sourceTimeframe = $native ? $tf->token : '1m';
                    $latest = MarketCandle::query()
                        ->where('symbol_id', $symbol->id)
                        ->where('timeframe', $sourceTimeframe)
                        ->where('time', '<=', $to)
                        ->max('time');

                    if ($latest) {
                        $to = CarbonImmutable::parse($latest, 'UTC');
                        $from = $this->windowStart($to, $tf, $buckets);
                        $all = $native
                            ? $this->aggregator->native($symbol, $tf, $from, $to)
                            : $this->aggregator->aggregate($symbol, $tf, $from, $to);
                    }
                }

                // Lazy "before" page can land inside an overnight/weekend gap — anchor it to the
                // latest available candle before that timestamp instead of returning an empty page.
                if ($all->isEmpty() && $beforeUtc) {
                    $sourceTimeframe = $native ? $tf->token : '1m';
                    $latest = MarketCandle::query()
                        ->where('symbol_id', $symbol->id)
                        ->where('timeframe', $sourceTimeframe)
                        ->where('time', '<=', $to)
                        ->max('time');

                    if ($latest) {
                        $to = CarbonImmutable::parse($latest, 'UTC');
                        $from = $this->windowStart($to, $tf, $buckets);
                        $all = $native
                            ? $this->aggregator->native($symbol, $tf, $from, $to)
                            : $this->aggregator->aggregate($symbol, $tf, $from, $to);
                    }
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

            if ($afterUtc) {
                $from = $afterUtc->addSecond();
                $to = $this->windowEnd($from, $tf, $limit + 2);
                $all = $this->aggregator->aggregateDataset($dataset, $tf, $from, $to)
                    ->filter(fn (CandleData $candle) => $candle->time->getTimestamp() > $afterUtc->getTimestamp())
                    ->values();
            } else {
                $to = $beforeUtc ? $beforeUtc->subSecond() : $datasetEnd;
                $from = $this->windowStart($to, $tf, $limit + 2);

                $all = $this->aggregator->aggregateDataset($dataset, $tf, $from, $to);
            }
            $instrument = $this->datasetPayload($dataset);
            $quotePayload = null;
        }

        if ($afterUtc) {
            $window = $all->take($limit)->values();
            $hasMoreNewer = $all->count() > $limit;

            if (! $hasMoreNewer && $window->isNotEmpty()) {
                if ($type === 'symbol') {
                    $sourceTimeframe = $native ? $tf->token : '1m';
                    $latestStored = MarketCandle::query()
                        ->where('symbol_id', $symbol->id)
                        ->where('timeframe', $sourceTimeframe)
                        ->max('time');
                } else {
                    $latestStored = ChartDatasetCandle::query()
                        ->where('chart_dataset_id', $dataset->id)
                        ->max('time');
                }

                if ($latestStored) {
                    $hasMoreNewer = $to->lt(CarbonImmutable::parse($latestStored, 'UTC'));
                }
            }

            $bucketMeta = $this->bucketMetaFor(
                $type === 'symbol' ? $symbol : null,
                $type === 'dataset' ? $dataset : null,
                $tf,
                $window->last(),
                $type === 'symbol' && ! empty($native),
            );

            return [
                'instrument' => $instrument,
                'timeframe' => $tf->token,
                'candle_type' => 'time',
                'candle_size' => null,
                'candles' => $window->map(fn (CandleData $candle) => $this->candlePayload($candle))->all(),
                'has_more' => false,
                'has_more_newer' => $hasMoreNewer,
                'quote' => $quotePayload,
                ...$bucketMeta,
            ];
        }

        $localHasMore = $all->count() > $limit;
        $window = $localHasMore ? $all->take(-$limit)->values() : $all->values();
        $hasMore = $localHasMore;

        if (! $hasMore && $window->isNotEmpty()) {
            $oldestWindowTime = $window->first()->time;

            if (isset($symbol)) {
                $sourceTimeframe = $native ? $tf->token : '1m';
                $hasMore = MarketCandle::query()
                    ->where('symbol_id', $symbol->id)
                    ->where('timeframe', $sourceTimeframe)
                    ->where('time', '<', $oldestWindowTime)
                    ->exists();

                if (! $hasMore && $this->onDemand->enabledFor($symbol)) {
                    $hasMore = $this->onDemand->canFetchOlder($symbol, $tf->token, $oldestWindowTime);
                }
            } elseif (isset($dataset)) {
                $hasMore = ChartDatasetCandle::query()
                    ->where('chart_dataset_id', $dataset->id)
                    ->where('time', '<', $oldestWindowTime)
                    ->exists();
            }
        }

        $bucketMeta = $this->bucketMetaFor(
            $type === 'symbol' ? $symbol : null,
            $type === 'dataset' ? $dataset : null,
            $tf,
            $window->last(),
            $type === 'symbol' && ! empty($native),
        );

        return [
            'instrument' => $instrument,
            'timeframe' => $tf->token,
            'candle_type' => 'time',
            'candle_size' => null,
            'candles' => $window->map(fn (CandleData $candle) => $this->candlePayload($candle))->all(),
            'has_more' => $hasMore,
            'has_more_newer' => false,
            'quote' => $quotePayload,
            ...$bucketMeta,
        ];
    }

    /**
     * Tick bars and range bars built from raw broker ticks (`market_ticks`).
     *
     * @return array<string, mixed>
     */
    protected function microCandles(
        string $type,
        int $id,
        Timeframe $tf,
        string $candleType,
        int|float|string|null $candleSize,
        int $limit,
        ?CarbonImmutable $beforeUtc,
        ?CarbonImmutable $afterUtc,
        ?User $user,
        bool $liveOnly = false,
    ): array {
        if ($type !== 'symbol') {
            throw new InvalidArgumentException('Ticks and Range candles are only available for live market symbols.');
        }

        $symbol = Symbol::with('source')->find($id);

        if (! $symbol) {
            throw new InvalidArgumentException("Unknown instrument [{$type}:{$id}].");
        }

        if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
            throw new InvalidArgumentException("Unknown or inaccessible instrument [{$type}:{$id}].");
        }

        $result = $liveOnly && ! $beforeUtc && ! $afterUtc
            ? $this->micro->liveCandles($symbol, $candleType, $candleSize, $limit)
            : $this->micro->candles(
                $symbol,
                $candleType,
                $candleSize,
                $limit,
                $beforeUtc?->getTimestamp(),
                $afterUtc?->getTimestamp(),
            );

        $quote = MarketQuote::where('symbol_id', $symbol->id)->first();

        return [
            'instrument' => $this->instrumentPayload($symbol),
            'timeframe' => $tf->token,
            'candle_type' => $candleType,
            'candle_size' => $result['candle_size'],
            'candles' => $result['candles'],
            'has_more' => $result['has_more'],
            'has_more_newer' => $result['has_more_newer'],
            'quote' => $quote ? [
                'bid' => (float) $quote->bid,
                'ask' => (float) $quote->ask,
                'spread' => (float) $quote->spread,
                'time' => $quote->quoted_at->getTimestamp(),
            ] : null,
        ];
    }

    /**
     * Seconds timeframes are served from the 1s base table (built from raw broker ticks).
     * Any supported second token is aggregated on the fly from those 1s candles.
     *
     * @return array<string, mixed>
     */
    protected function secondCandles(
        string $type,
        int $id,
        Timeframe $tf,
        int $limit,
        ?CarbonImmutable $beforeUtc,
        ?CarbonImmutable $afterUtc,
        ?User $user,
    ): array {
        if ($type !== 'symbol') {
            throw new InvalidArgumentException('Seconds timeframes are only available for live market symbols.');
        }

        $symbol = Symbol::with('source')->find($id);

        if (! $symbol) {
            throw new InvalidArgumentException("Unknown instrument [{$type}:{$id}].");
        }

        if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
            throw new InvalidArgumentException("Unknown or inaccessible instrument [{$type}:{$id}].");
        }

        $interval = max(1, $tf->seconds());
        $columns = ['time', 'open', 'high', 'low', 'close', 'tick_volume'];
        $query = DB::table('market_second_candles')
            ->where('symbol_id', $symbol->id)
            ->where('interval_seconds', 1);
        $rawLimit = min(500000, max(100, $limit * $interval + $interval * 2 + 10));

        try {
            if ($afterUtc) {
                $rows = $query
                    ->where('time', '>', gmdate('Y-m-d H:i:s', $afterUtc->getTimestamp()))
                    ->orderBy('time')
                    ->limit($rawLimit)
                    ->get($columns);
            } elseif ($beforeUtc) {
                $rows = $query
                    ->where('time', '<', gmdate('Y-m-d H:i:s', $beforeUtc->getTimestamp()))
                    ->orderByDesc('time')
                    ->limit($rawLimit)
                    ->get($columns)
                    ->reverse()
                    ->values();
            } else {
                $rows = $query
                    ->orderByDesc('time')
                    ->limit($rawLimit)
                    ->get($columns)
                    ->reverse()
                    ->values();
            }
        } catch (Throwable) {
            $rows = collect();
        }

        $buckets = [];

        foreach ($rows as $row) {
            $ts = strtotime($row->time.' UTC');

            if ($ts === false) {
                continue;
            }

            $bucketStart = intdiv($ts, $interval) * $interval;
            $open = (float) $row->open;
            $high = (float) $row->high;
            $low = (float) $row->low;
            $close = (float) $row->close;
            $volume = (float) ($row->tick_volume ?? 0);

            if (! isset($buckets[$bucketStart])) {
                $buckets[$bucketStart] = [
                    'open' => $open,
                    'high' => $high,
                    'low' => $low,
                    'close' => $close,
                    'volume' => $volume,
                ];

                continue;
            }

            $buckets[$bucketStart]['high'] = max($buckets[$bucketStart]['high'], $high);
            $buckets[$bucketStart]['low'] = min($buckets[$bucketStart]['low'], $low);
            $buckets[$bucketStart]['close'] = $close;
            $buckets[$bucketStart]['volume'] += $volume;
        }

        ksort($buckets);

        if ($afterUtc) {
            $buckets = array_slice($buckets, 0, $limit, true);
        } else {
            $buckets = array_slice($buckets, -$limit, null, true);
        }

        $nowTs = CarbonImmutable::now('UTC')->getTimestamp();
        $candles = [];

        foreach ($buckets as $bucketStart => $bucket) {
            $candles[] = [
                'time' => (int) $bucketStart,
                'open' => $bucket['open'],
                'high' => $bucket['high'],
                'low' => $bucket['low'],
                'close' => $bucket['close'],
                'volume' => $bucket['volume'],
                'is_final' => ((int) $bucketStart + $interval) <= $nowTs,
            ];
        }

        $hasMore = false;
        $hasMoreNewer = false;

        if ($candles !== []) {
            if ($afterUtc) {
                $hasMoreNewer = DB::table('market_second_candles')
                    ->where('symbol_id', $symbol->id)
                    ->where('interval_seconds', 1)
                    ->where('time', '>=', gmdate('Y-m-d H:i:s', (int) end($candles)['time'] + $interval))
                    ->exists();
            } else {
                $hasMore = DB::table('market_second_candles')
                    ->where('symbol_id', $symbol->id)
                    ->where('interval_seconds', 1)
                    ->where('time', '<', gmdate('Y-m-d H:i:s', (int) $candles[0]['time']))
                    ->exists();
            }
        }

        $quote = MarketQuote::where('symbol_id', $symbol->id)->first();
        $lastTimestamp = $candles !== [] ? (int) end($candles)['time'] : null;

        return [
            'instrument' => $this->instrumentPayload($symbol),
            'timeframe' => $tf->token,
            'candle_type' => 'time',
            'candle_size' => null,
            'candles' => $candles,
            'has_more' => $hasMore,
            'has_more_newer' => $hasMoreNewer,
            'bucket_start' => $lastTimestamp,
            'bucket_end' => $lastTimestamp !== null ? $lastTimestamp + $interval : null,
            'bucket_timezone' => 'UTC',
            'server_time_ms' => (int) floor(microtime(true) * 1000),
            'quote' => $quote ? [
                'bid' => (float) $quote->bid,
                'ask' => (float) $quote->ask,
                'spread' => (float) $quote->spread,
                'time' => $quote->quoted_at->getTimestamp(),
            ] : null,
        ];
    }

    /**
     * Replay snapshot for time-based second timeframes, aggregated from stored 1s candles
     * strictly before the cursor. The current bucket is a true partial candle.
     *
     * @return array<string, mixed>
     */
    protected function replaySecondCandles(
        Symbol $symbol,
        Timeframe $tf,
        CarbonImmutable $asOfUtc,
        int $limit,
        ?CarbonImmutable $beforeUtc,
    ): array {
        $interval = max(1, $tf->seconds());
        $cursorTs = $asOfUtc->getTimestamp();
        $upperTs = $beforeUtc && $beforeUtc->lessThan($asOfUtc) ? $beforeUtc->getTimestamp() : $cursorTs;
        $bucketStart = intdiv($cursorTs, $interval) * $interval;
        $bucketEnd = $bucketStart + $interval;
        $upperBucketStart = intdiv($upperTs, $interval) * $interval;
        $firstStart = $upperBucketStart - ($limit + 1) * $interval;
        $rawLimit = min(500000, max(100, ($limit + 2) * $interval + $interval));

        $rows = $this->chunkedSecondRows($symbol->id, $firstStart, $upperTs, $rawLimit);

        $buckets = [];

        foreach ($rows as $row) {
            $ts = strtotime(substr((string) $row->time, 0, 19).' UTC');

            if ($ts === false) {
                continue;
            }

            $start = intdiv($ts, $interval) * $interval;
            $open = (float) $row->open;
            $high = (float) $row->high;
            $low = (float) $row->low;
            $close = (float) $row->close;
            $volume = (float) ($row->tick_volume ?? 0);

            if (! isset($buckets[$start])) {
                $buckets[$start] = [
                    'open' => $open,
                    'high' => $high,
                    'low' => $low,
                    'close' => $close,
                    'volume' => $volume,
                ];

                continue;
            }

            $buckets[$start]['high'] = max($buckets[$start]['high'], $high);
            $buckets[$start]['low'] = min($buckets[$start]['low'], $low);
            $buckets[$start]['close'] = $close;
            $buckets[$start]['volume'] += $volume;
        }

        ksort($buckets);
        $buckets = array_slice($buckets, -$limit, null, true);
        $candles = [];

        foreach ($buckets as $start => $bucket) {
            $candles[] = [
                'time' => (int) $start,
                'open' => $bucket['open'],
                'high' => $bucket['high'],
                'low' => $bucket['low'],
                'close' => $bucket['close'],
                'volume' => $bucket['volume'],
                'is_final' => ((int) $start + $interval) <= $cursorTs,
            ];
        }

        $hasMore = false;

        if ($candles !== []) {
            $hasMore = DB::table('market_second_candles')
                ->where('symbol_id', $symbol->id)
                ->where('interval_seconds', 1)
                ->where('time', '<', gmdate('Y-m-d H:i:s', (int) $candles[0]['time']))
                ->exists();
        }

        $nextTime = null;

        if ($limit <= 2) {
            $next = DB::table('market_second_candles')
                ->where('symbol_id', $symbol->id)
                ->where('interval_seconds', 1)
                ->where('time', '>=', gmdate('Y-m-d H:i:s', $cursorTs))
                ->min('time');
            $nextTime = $next ? CarbonImmutable::parse((string) $next, 'UTC')->getTimestamp() : null;
        }

        $last = $candles !== [] ? $candles[count($candles) - 1] : null;
        $partial = $last !== null
            && (int) $last['time'] === $bucketStart
            && $cursorTs < $bucketEnd;

        return [
            'instrument' => $this->instrumentPayload($symbol),
            'timeframe' => $tf->token,
            'candle_type' => 'time',
            'candle_size' => null,
            'candles' => $candles,
            'has_more' => $hasMore,
            'has_more_newer' => false,
            'quote' => null,
            'replay' => [
                'as_of' => $cursorTs,
                'bucket_start' => $bucketStart,
                'bucket_end' => $bucketEnd,
                'remaining_seconds' => max(0, $bucketEnd - $cursorTs),
                'partial' => $partial,
                'base_step_seconds' => 1,
                'timeframe_minutes' => 0,
                'timeframe_seconds' => $interval,
                'next_time' => $nextTime,
            ],
        ];
    }

    /**
     * Keyset-chunked stream of stored 1s base candles so second replay never loads a whole
     * multi-minute range of raw rows into memory at once.
     *
     * @return \Generator<int, object>
     */
    protected function chunkedSecondRows(int $symbolId, int $fromTs, int $toTs, int $maxRows): \Generator
    {
        $columns = ['time', 'open', 'high', 'low', 'close', 'tick_volume'];
        $from = gmdate('Y-m-d H:i:s', $fromTs);
        $to = gmdate('Y-m-d H:i:s', $toTs);
        $cursor = null;
        $fetched = 0;

        while ($fetched < $maxRows) {
            $query = DB::table('market_second_candles')
                ->where('symbol_id', $symbolId)
                ->where('interval_seconds', 1)
                ->where('time', '>=', $from)
                ->where('time', '<', $to);

            if ($cursor !== null) {
                $query->where('time', '>', $cursor);
            }

            $size = min(5000, $maxRows - $fetched);
            $chunk = $query->orderBy('time')->limit($size)->get($columns);

            if ($chunk->isEmpty()) {
                return;
            }

            foreach ($chunk as $row) {
                yield $row;
            }

            $fetched += $chunk->count();
            $cursor = $chunk->last()->time;

            if ($chunk->count() < $size) {
                return;
            }
        }
    }

    /**
     * Available base-history bounds for replay/date jump.
     *
     * @return array<string, mixed>
     */
    public function replayBounds(string $instrumentKey, ?User $user = null, string $candleType = 'time', int|float|string|null $candleSize = null, ?string $timeframeToken = null): array
    {
        [$type, $id] = $this->parseKey($instrumentKey);
        $candleType = strtolower(trim($candleType ?: 'time'));

        if (! in_array($candleType, ['time', 'ticks', 'range'], true)) {
            throw new InvalidArgumentException("Invalid candle type [{$candleType}]. Use time, ticks or range.");
        }

        if ($candleType !== 'time') {
            if ($type !== 'symbol') {
                throw new InvalidArgumentException('Ticks/Range replay is only available for live market symbols.');
            }

            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $bounds = $this->micro->replayBounds($symbol);
            $minMs = $bounds['min_ms'];
            $maxMs = $bounds['max_ms'];
            $previousMs = $maxMs > $minMs ? $maxMs - 1000 : $minMs;
            $minUtc = CarbonImmutable::createFromTimestampUTC(intdiv($minMs, 1000));
            $maxUtc = CarbonImmutable::createFromTimestampUTC(intdiv($maxMs, 1000));
            $previousUtc = CarbonImmutable::createFromTimestampUTC(intdiv($previousMs, 1000));

            return [
                'instrument' => $this->instrumentPayload($symbol),
                'unit' => 'ms',
                'min' => $minUtc->getTimestamp(),
                'max' => $maxUtc->getTimestamp(),
                'previous' => $previousUtc->getTimestamp(),
                'min_ms' => $minMs,
                'max_ms' => $maxMs,
                'previous_ms' => $previousMs,
                'min_iso' => $minUtc->toIso8601String(),
                'max_iso' => $maxUtc->toIso8601String(),
                'previous_iso' => $previousUtc->toIso8601String(),
            ];
        }

        $secondsTf = $timeframeToken ? Timeframe::parse($timeframeToken) : null;

        if ($secondsTf && $secondsTf->isSeconds()) {
            if ($type !== 'symbol') {
                throw new InvalidArgumentException('Seconds replay is only available for live market symbols.');
            }

            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $base = fn () => DB::table('market_second_candles')
                ->where('symbol_id', $symbol->id)
                ->where('interval_seconds', 1);
            $min = $base()->min('time');
            $max = $base()->max('time');
            $previous = $max ? (clone $base())->where('time', '<', $max)->max('time') : null;
            $minUtc = $min ? CarbonImmutable::parse((string) $min, 'UTC') : null;
            $maxUtc = $max ? CarbonImmutable::parse((string) $max, 'UTC') : null;
            $previousUtc = $previous ? CarbonImmutable::parse((string) $previous, 'UTC') : null;

            return [
                'instrument' => $this->instrumentPayload($symbol),
                'timeframe' => $secondsTf->token,
                'unit' => 's',
                'min' => $minUtc?->getTimestamp(),
                'max' => $maxUtc?->getTimestamp(),
                'previous' => $previousUtc?->getTimestamp(),
                'min_iso' => $minUtc?->toIso8601String(),
                'max_iso' => $maxUtc?->toIso8601String(),
                'previous_iso' => $previousUtc?->toIso8601String(),
            ];
        }

        if ($type === 'symbol') {
            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $min = MarketCandle::query()
                ->where('symbol_id', $symbol->id)
                ->where('timeframe', '1m')
                ->min('time');
            $max = MarketCandle::query()
                ->where('symbol_id', $symbol->id)
                ->where('timeframe', '1m')
                ->max('time');
            $previous = $max
                ? MarketCandle::query()
                    ->where('symbol_id', $symbol->id)
                    ->where('timeframe', '1m')
                    ->where('time', '<', $max)
                    ->orderByDesc('time')
                    ->value('time')
                : null;

            $instrument = $this->instrumentPayload($symbol);
        } else {
            $dataset = $this->accessibleDatasets($user)->find($id);

            if (! $dataset) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $min = ChartDatasetCandle::query()->where('chart_dataset_id', $dataset->id)->min('time');
            $max = ChartDatasetCandle::query()->where('chart_dataset_id', $dataset->id)->max('time');
            $previous = $max
                ? ChartDatasetCandle::query()
                    ->where('chart_dataset_id', $dataset->id)
                    ->where('time', '<', $max)
                    ->orderByDesc('time')
                    ->value('time')
                : null;
            $instrument = $this->datasetPayload($dataset);
        }

        $minUtc = $min ? CarbonImmutable::parse((string) $min, 'UTC') : null;
        $maxUtc = $max ? CarbonImmutable::parse((string) $max, 'UTC') : null;
        $previousUtc = $previous ? CarbonImmutable::parse((string) $previous, 'UTC') : null;

        return [
            'instrument' => $instrument,
            'min' => $minUtc?->getTimestamp(),
            'max' => $maxUtc?->getTimestamp(),
            'previous' => $previousUtc?->getTimestamp(),
            'min_iso' => $minUtc?->toIso8601String(),
            'max_iso' => $maxUtc?->toIso8601String(),
            'previous_iso' => $previousUtc?->toIso8601String(),
        ];
    }

    /**
     * Check whether replay has an exact 1m base candle at the selected date/time and expose the
     * closest available neighbours so the UI can guide the user to a valid replay point.
     *
     * @return array<string, mixed>
     */
    public function replayAvailability(
        string $instrumentKey,
        CarbonInterface $asOf,
        ?User $user = null,
        string $candleType = 'time',
        int|float|string|null $candleSize = null,
        ?int $atMs = null,
        ?string $timeframeToken = null,
    ): array {
        [$type, $id] = $this->parseKey($instrumentKey);
        $asOfUtc = CarbonImmutable::instance($asOf)->utc();
        $candleType = strtolower(trim($candleType ?: 'time'));

        if (! in_array($candleType, ['time', 'ticks', 'range'], true)) {
            throw new InvalidArgumentException("Invalid candle type [{$candleType}]. Use time, ticks or range.");
        }

        if ($candleType !== 'time') {
            if ($type !== 'symbol') {
                throw new InvalidArgumentException('Ticks/Range replay is only available for live market symbols.');
            }

            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $ms = $atMs ?? $asOfUtc->getTimestamp() * 1000;
            $data = $this->micro->replayAvailability($symbol, $ms);
            $atUtc = CarbonImmutable::createFromTimestampUTC(intdiv($ms, 1000));
            $minUtc = CarbonImmutable::createFromTimestampUTC(intdiv($data['min_ms'], 1000));
            $maxUtc = CarbonImmutable::createFromTimestampUTC(intdiv($data['max_ms'], 1000));
            $beforeMs = $data['nearest_before_ms'];
            $afterMs = $data['nearest_after_ms'];
            $beforeUtc = $beforeMs !== null ? CarbonImmutable::createFromTimestampUTC(intdiv($beforeMs, 1000)) : null;
            $afterUtc = $afterMs !== null ? CarbonImmutable::createFromTimestampUTC(intdiv($afterMs, 1000)) : null;

            return [
                'instrument' => $this->instrumentPayload($symbol),
                'unit' => 'ms',
                'at' => $atUtc->getTimestamp(),
                'at_ms' => $ms,
                'at_iso' => $atUtc->toIso8601String(),
                'available' => $data['available'],
                'in_bounds' => $data['in_bounds'],
                'min' => $minUtc->getTimestamp(),
                'max' => $maxUtc->getTimestamp(),
                'min_ms' => $data['min_ms'],
                'max_ms' => $data['max_ms'],
                'min_iso' => $minUtc->toIso8601String(),
                'max_iso' => $maxUtc->toIso8601String(),
                'nearest_before' => $beforeUtc?->getTimestamp(),
                'nearest_before_ms' => $beforeMs,
                'nearest_before_iso' => $beforeUtc?->toIso8601String(),
                'nearest_after' => $afterUtc?->getTimestamp(),
                'nearest_after_ms' => $afterMs,
                'nearest_after_iso' => $afterUtc?->toIso8601String(),
                'tolerance_ms' => $data['tolerance_ms'],
            ];
        }

        $secondsTf = $timeframeToken ? Timeframe::parse($timeframeToken) : null;

        if ($secondsTf && $secondsTf->isSeconds()) {
            if ($type !== 'symbol') {
                throw new InvalidArgumentException('Seconds replay is only available for live market symbols.');
            }

            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $timeString = $asOfUtc->format('Y-m-d H:i:s');
            $base = fn () => DB::table('market_second_candles')
                ->where('symbol_id', $symbol->id)
                ->where('interval_seconds', 1);
            $minTime = $base()->min('time');
            $maxTime = $base()->max('time');
            $exact = $base()->where('time', $timeString)->exists();
            $beforeTime = $base()->where('time', '<', $timeString)->max('time');
            $afterTime = $base()->where('time', '>', $timeString)->min('time');
            $minUtc = $minTime ? CarbonImmutable::parse((string) $minTime, 'UTC') : null;
            $maxUtc = $maxTime ? CarbonImmutable::parse((string) $maxTime, 'UTC') : null;
            $beforeUtc = $beforeTime ? CarbonImmutable::parse((string) $beforeTime, 'UTC') : null;
            $afterUtc = $afterTime ? CarbonImmutable::parse((string) $afterTime, 'UTC') : null;
            $inBounds = $minUtc !== null && $maxUtc !== null
                && $asOfUtc->greaterThanOrEqualTo($minUtc)
                && $asOfUtc->lessThanOrEqualTo($maxUtc);

            return [
                'instrument' => $this->instrumentPayload($symbol),
                'timeframe' => $secondsTf->token,
                'unit' => 's',
                'at' => $asOfUtc->getTimestamp(),
                'at_iso' => $asOfUtc->toIso8601String(),
                'available' => $exact,
                'in_bounds' => $inBounds,
                'min' => $minUtc?->getTimestamp(),
                'max' => $maxUtc?->getTimestamp(),
                'min_iso' => $minUtc?->toIso8601String(),
                'max_iso' => $maxUtc?->toIso8601String(),
                'nearest_before' => $beforeUtc?->getTimestamp(),
                'nearest_before_iso' => $beforeUtc?->toIso8601String(),
                'nearest_after' => $afterUtc?->getTimestamp(),
                'nearest_after_iso' => $afterUtc?->toIso8601String(),
            ];
        }

        $timeString = $asOfUtc->format('Y-m-d H:i:s');

        if ($type === 'symbol') {
            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $base = fn () => MarketCandle::query()
                ->where('symbol_id', $symbol->id)
                ->where('timeframe', '1m');
            $instrument = $this->instrumentPayload($symbol);
        } else {
            $dataset = $this->accessibleDatasets($user)->find($id);

            if (! $dataset) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $base = fn () => ChartDatasetCandle::query()->where('chart_dataset_id', $dataset->id);
            $instrument = $this->datasetPayload($dataset);
        }

        $minTime = $base()->min('time');
        $maxTime = $base()->max('time');
        $exact = $base()->where('time', $timeString)->exists();
        $beforeTime = $base()->where('time', '<', $timeString)->orderByDesc('time')->value('time');
        $afterTime = $base()->where('time', '>', $timeString)->orderBy('time')->value('time');

        $minUtc = $minTime ? CarbonImmutable::parse((string) $minTime, 'UTC') : null;
        $maxUtc = $maxTime ? CarbonImmutable::parse((string) $maxTime, 'UTC') : null;
        $beforeUtc = $beforeTime ? CarbonImmutable::parse((string) $beforeTime, 'UTC') : null;
        $afterUtc = $afterTime ? CarbonImmutable::parse((string) $afterTime, 'UTC') : null;
        $inBounds = $minUtc !== null && $maxUtc !== null
            && $asOfUtc->greaterThanOrEqualTo($minUtc)
            && $asOfUtc->lessThanOrEqualTo($maxUtc);

        return [
            'instrument' => $instrument,
            'unit' => 's',
            'at' => $asOfUtc->getTimestamp(),
            'at_iso' => $asOfUtc->toIso8601String(),
            'available' => $exact,
            'in_bounds' => $inBounds,
            'min' => $minUtc?->getTimestamp(),
            'max' => $maxUtc?->getTimestamp(),
            'min_iso' => $minUtc?->toIso8601String(),
            'max_iso' => $maxUtc?->toIso8601String(),
            'nearest_before' => $beforeUtc?->getTimestamp(),
            'nearest_before_iso' => $beforeUtc?->toIso8601String(),
            'nearest_after' => $afterUtc?->getTimestamp(),
            'nearest_after_iso' => $afterUtc?->toIso8601String(),
        ];
    }

    /**
     * Replay snapshot strictly up to $asOf (exclusive): completed candles + the current
     * forming higher-timeframe candle aggregated only from revealed 1m candles.
     *
     * @return array<string, mixed>
     */
    public function replayCandles(
        string $instrumentKey,
        string $timeframeToken,
        CarbonInterface $asOf,
        int $limit = 300,
        ?CarbonInterface $before = null,
        ?User $user = null,
        string $candleType = 'time',
        int|float|string|null $candleSize = null,
        ?int $asOfMs = null,
        ?int $beforeMs = null,
    ): array {
        [$type, $id] = $this->parseKey($instrumentKey);

        $tf = Timeframe::parse($timeframeToken);
        $candleType = strtolower(trim($candleType ?: 'time'));

        if (! in_array($candleType, ['time', 'ticks', 'range'], true)) {
            throw new InvalidArgumentException("Invalid candle type [{$candleType}]. Use time, ticks or range.");
        }

        $limit = max(1, min($limit, (int) config('market.candles.max_limit', 1500)));

        if ($candleType !== 'time') {
            if ($type !== 'symbol') {
                throw new InvalidArgumentException('Ticks/Range replay is only available for live market symbols.');
            }

            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $cursorMs = $asOfMs ?? CarbonImmutable::instance($asOf)->utc()->getTimestamp() * 1000;
            $beforeCursorMs = $beforeMs ?? ($before ? CarbonImmutable::instance($before)->utc()->getTimestamp() * 1000 : null);
            $result = $this->micro->replayCandles($symbol, $candleType, $candleSize, $cursorMs, $limit, $beforeCursorMs);
            $last = $result['candles'] !== [] ? $result['candles'][count($result['candles']) - 1] : null;
            $asOfUtc = CarbonImmutable::createFromTimestampUTC(intdiv($cursorMs, 1000));

            return [
                'instrument' => $this->instrumentPayload($symbol),
                'timeframe' => $tf->token,
                'candle_type' => $candleType,
                'candle_size' => $result['candle_size'],
                'candles' => $result['candles'],
                'has_more' => $result['has_more'],
                'has_more_newer' => false,
                'quote' => null,
                'replay' => [
                    'mode' => $candleType,
                    'unit' => 'ms',
                    'as_of' => $asOfUtc->getTimestamp(),
                    'as_of_ms' => $cursorMs,
                    'bucket_start' => isset($last['open_msc']) ? intdiv((int) $last['open_msc'], 1000) : null,
                    'bucket_end' => isset($last['close_msc']) ? intdiv((int) $last['close_msc'], 1000) : null,
                    'bucket_start_ms' => $last['open_msc'] ?? null,
                    'bucket_end_ms' => $last['close_msc'] ?? null,
                    'remaining_seconds' => 0,
                    'partial' => false,
                    'base_step_seconds' => 0,
                    'timeframe_minutes' => 0,
                    'next_time' => $result['next_time_ms'] !== null ? intdiv((int) $result['next_time_ms'], 1000) : null,
                    'next_time_ms' => $result['next_time_ms'],
                ],
            ];
        }

        $asOfUtc = CarbonImmutable::instance($asOf)->utc();
        $beforeUtc = $before ? CarbonImmutable::instance($before)->utc() : null;

        if ($tf->isSeconds()) {
            if ($type !== 'symbol') {
                throw new InvalidArgumentException('Seconds replay is only available for live market symbols.');
            }

            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            return $this->replaySecondCandles($symbol, $tf, $asOfUtc, $limit, $beforeUtc);
        }
        $upper = $beforeUtc && $beforeUtc->lessThan($asOfUtc) ? $beforeUtc : $asOfUtc;
        $buckets = $this->symbolWindowBuckets($tf, $limit);
        $from = $this->windowStart($upper, $tf, $buckets);
        $nextTime = null;

        if ($type === 'symbol') {
            $symbol = Symbol::with('source')->find($id);

            if (! $symbol) {
                throw new InvalidArgumentException("Unknown instrument [{$instrumentKey}].");
            }

            if ($symbol->market_type && ! in_array($symbol->market_type->value, $this->allowedMarketTypes($user), true)) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $storedTimeframes = array_map('strval', (array) config('market.replay.stored_timeframes', []));
            $useStored = $tf->token !== '1m' && in_array($tf->token, $storedTimeframes, true);
            $effectiveBucket = $useStored ? $this->aggregator->bucketWindow($symbol, $tf, $upper) : null;

            if ($useStored) {
                // Guard against a stale stored series: if the stored timeframe stops before the
                // current bucket while fresher 1m base candles already exist in between, fall
                // back to strict aggregation instead of silently dropping those completed buckets.
                $lastStored = MarketCandle::query()
                    ->where('symbol_id', $symbol->id)
                    ->where('timeframe', $tf->token)
                    ->where('time', '<', $effectiveBucket['start'])
                    ->max('time');

                if ($lastStored) {
                    $expectedNext = CarbonImmutable::parse((string) $lastStored, 'UTC')->addMinutes($tf->minutes);

                    if ($expectedNext->lessThan($effectiveBucket['start'])
                        && MarketCandle::query()
                            ->where('symbol_id', $symbol->id)
                            ->where('timeframe', '1m')
                            ->where('time', '>=', $expectedNext)
                            ->where('time', '<', $effectiveBucket['start'])
                            ->exists()) {
                        $useStored = false;
                    }
                }
            }

            if ($useStored) {
                $completed = $this->aggregator->native(
                    $symbol,
                    $tf,
                    $from,
                    $effectiveBucket['start']->subSecond(),
                );
                $partialBucket = $this->aggregator->aggregateAsOf(
                    $symbol,
                    $tf,
                    $effectiveBucket['start'],
                    $upper,
                );
                $all = $completed->concat($partialBucket)
                    ->sortBy(fn (CandleData $candle) => $candle->time->getTimestamp())
                    ->values();

                // Fallback for symbols without stored native candles.
                if ($completed->isEmpty()) {
                    $all = $this->aggregator->aggregateAsOf($symbol, $tf, $from, $upper);
                }
            } else {
                $all = $this->aggregator->aggregateAsOf($symbol, $tf, $from, $upper);
            }

            $window = $all->count() > $limit ? $all->slice(-$limit)->values() : $all->values();
            $instrument = $this->instrumentPayload($symbol);

            $hasMore = false;

            if ($window->isNotEmpty()) {
                $hasMore = MarketCandle::query()
                    ->where('symbol_id', $symbol->id)
                    ->where('timeframe', '1m')
                    ->where('time', '<', $window->first()->time)
                    ->exists();
            }

            if ($limit <= 2) {
                $next = MarketCandle::query()
                    ->where('symbol_id', $symbol->id)
                    ->where('timeframe', '1m')
                    ->where('time', '>=', $asOfUtc)
                    ->min('time');
                $nextTime = $next ? CarbonImmutable::parse((string) $next, 'UTC')->getTimestamp() : null;
            }

            $bucket = $this->aggregator->bucketWindow($symbol, $tf, $asOfUtc);
        } else {
            $dataset = $this->accessibleDatasets($user)->find($id);

            if (! $dataset) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$instrumentKey}].");
            }

            $all = $this->aggregator->aggregateDatasetAsOf($dataset, $tf, $from, $upper);
            $window = $all->count() > $limit ? $all->slice(-$limit)->values() : $all->values();
            $instrument = $this->datasetPayload($dataset);

            $hasMore = false;

            if ($window->isNotEmpty()) {
                $hasMore = ChartDatasetCandle::query()
                    ->where('chart_dataset_id', $dataset->id)
                    ->where('time', '<', $window->first()->time)
                    ->exists();
            }

            if ($limit <= 2) {
                $next = ChartDatasetCandle::query()
                    ->where('chart_dataset_id', $dataset->id)
                    ->where('time', '>=', $asOfUtc)
                    ->min('time');
                $nextTime = $next ? CarbonImmutable::parse((string) $next, 'UTC')->getTimestamp() : null;
            }

            $bucket = $this->aggregator->datasetBucketWindow($dataset, $tf, $asOfUtc);
        }

        $last = $window->last();
        $partial = $last !== null
            && $last->time->equalTo($bucket['start'])
            && $asOfUtc->lessThan($bucket['end']);
        $remainingSeconds = max(0, $bucket['end']->getTimestamp() - $asOfUtc->getTimestamp());

        return [
            'instrument' => $instrument,
            'timeframe' => $tf->token,
            'candle_type' => 'time',
            'candle_size' => null,
            'candles' => $window->map(fn (CandleData $candle) => $this->candlePayload($candle))->all(),
            'has_more' => $hasMore,
            'has_more_newer' => false,
            'quote' => null,
            'replay' => [
                'as_of' => $asOfUtc->getTimestamp(),
                'bucket_start' => $bucket['start']->getTimestamp(),
                'bucket_end' => $bucket['end']->getTimestamp(),
                'remaining_seconds' => $remainingSeconds,
                'partial' => $partial,
                'base_step_seconds' => 60,
                'timeframe_minutes' => $tf->minutes,
                'next_time' => $nextTime,
            ],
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
        $query = ChartDataset::query()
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

        if (! in_array(MarketType::Synthetic->value, $this->allowedMarketTypes($user), true)) {
            $query->whereRaw('1 = 0');
        }

        return $query;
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
            'market_type' => $symbol->market_type?->value,
            'source' => $symbol->source?->code,
            'source_name' => $symbol->source?->name,
            'timezone' => $this->aggregator->timezoneFor($symbol),
            'exchange_timezone' => $this->exchangeTimezone($symbol),
            'digits' => (int) $symbol->digits,
        ];
    }

    /**
     * Display timezone of the instrument's native platform ("Exchange / Source" chart mode).
     * Kept separate from the bucket timezone (instrumentPayload['timezone']) so changing what the
     * axis shows never alters daily/weekly aggregation or countdown boundaries.
     */
    protected function exchangeTimezone(Symbol $symbol): string
    {
        $symbol->loadMissing('source');
        $config = $symbol->source?->config ?? [];
        $source = strtolower((string) $symbol->source?->code);

        $candidates = match ($source) {
            // Fyers NSE/BSE/MCX sessions are India Standard Time.
            'fyers' => ['Asia/Kolkata'],
            // Verified live: Exness MT5 trial server clock is UTC (bridge tick epoch == UTC now).
            'exness' => ['UTC', $symbol->trading_sessions['timezone'] ?? null, $config['server_timezone'] ?? null],
            'binance' => ['UTC', $config['timezone'] ?? null],
            default => [$config['exchange_timezone'] ?? null, $config['timezone'] ?? null],
        };

        $known = DateTimeZone::listIdentifiers();

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && in_array($candidate, $known, true)) {
                return $candidate;
            }
        }

        return 'UTC';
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
            'market_type' => 'synthetic',
            'source' => 'custom',
            'source_name' => 'Custom / Generated',
            'timezone' => 'UTC',
            'exchange_timezone' => 'UTC',
            'digits' => 2,
        ];
    }

    /**
     * Exact close boundary of the newest candle bucket (calendar/DST/timezone aware) so the
     * chart countdown is correct for every timeframe from seconds to months/years.
     *
     * @return array<string, mixed>
     */
    protected function bucketMetaFor(?Symbol $symbol, ?ChartDataset $dataset, Timeframe $tf, ?CandleData $lastCandle, bool $native = false): array
    {
        $serverNowMs = (int) floor(microtime(true) * 1000);
        $timezone = $symbol ? $this->aggregator->timezoneFor($symbol) : 'UTC';

        if (! $lastCandle) {
            return [
                'bucket_start' => null,
                'bucket_end' => null,
                'bucket_timezone' => $timezone,
                'server_time_ms' => $serverNowMs,
            ];
        }

        $start = $lastCandle->time->getTimestamp();

        if ($tf->isSeconds()) {
            return [
                'bucket_start' => $start,
                'bucket_end' => $start + max(1, $tf->seconds()),
                'bucket_timezone' => 'UTC',
                'server_time_ms' => $serverNowMs,
            ];
        }

        if ($symbol) {
            if ($native) {
                return [
                    'bucket_start' => $start,
                    'bucket_end' => $start + max(60, $tf->seconds()),
                    'bucket_timezone' => $timezone,
                    'server_time_ms' => $serverNowMs,
                ];
            }

            $window = $this->aggregator->bucketWindow($symbol, $tf, $lastCandle->time);
        } elseif ($dataset) {
            $window = $this->aggregator->datasetBucketWindow($dataset, $tf, $lastCandle->time);
        } else {
            $window = null;
        }

        if ($window) {
            return [
                'bucket_start' => $start,
                'bucket_end' => $window['end']->getTimestamp(),
                'bucket_timezone' => $window['timezone'],
                'server_time_ms' => $serverNowMs,
            ];
        }

        return [
            'bucket_start' => $start,
            'bucket_end' => $start + max(1, $tf->seconds()),
            'bucket_timezone' => $timezone,
            'server_time_ms' => $serverNowMs,
        ];
    }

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
