<?php

namespace App\Services\MarketData;

use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Support\MarketData\Timeframe;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Chart-driven market data: fills history the first time a symbol is opened and keeps the
 * running candle + quote fresh while the chart is polling. Only providers opted in via
 * config("market.on_demand.sources") are called; failures never break the chart response.
 */
class MarketOnDemandService
{
    public function __construct(
        protected MarketDataManager $manager,
        protected BackfillService $backfill,
        protected LiveRecorder $live,
    ) {}

    public function enabledFor(Symbol $symbol): bool
    {
        if (! config('market.on_demand.enabled', true)) {
            return false;
        }

        $symbol->loadMissing('source');
        $source = strtolower((string) $symbol->source?->code);
        $sources = array_map('strtolower', (array) config('market.on_demand.sources', ['fyers']));

        return $source !== ''
            && in_array($source, $sources, true)
            && in_array($source, $this->manager->available(), true);
    }

    /**
     * Daily/weekly history is stored as provider-native candles (much deeper than aggregating 1m).
     */
    public function usesNativeTimeframe(Symbol $symbol, string $timeframe): bool
    {
        return $this->enabledFor($symbol)
            && in_array(strtoupper($timeframe), array_map('strtoupper', (array) config('market.on_demand.native_timeframes', ['1D', '1W'])), true);
    }

    /**
     * Called on the first chart load of a symbol (not on lazy "before" pagination).
     */
    public function ensureHistory(Symbol $symbol, string $timeframe = '1m', int $limit = 300): void
    {
        if (! $this->enabledFor($symbol)) {
            return;
        }

        if ($this->usesNativeTimeframe($symbol, $timeframe)) {
            $this->ensureNativeHistory($symbol, strtoupper($timeframe));

            return;
        }

        try {
            $tf = Timeframe::parse($timeframe);
        } catch (Throwable) {
            $tf = Timeframe::parse($this->baseTimeframe());
        }

        $this->ensureBaseHistory($symbol, $this->initialLookbackDays($tf, $limit));
    }

    /**
     * Called by lazy "before" pagination — extends history further back on demand.
     */
    public function ensureOlderHistory(Symbol $symbol, string $timeframe, CarbonInterface $before): void
    {
        if (! $this->enabledFor($symbol)) {
            return;
        }

        if ($this->usesNativeTimeframe($symbol, $timeframe)) {
            $this->ensureNativeHistoryBefore($symbol, strtoupper($timeframe), $before);

            return;
        }

        try {
            $base = $this->baseTimeframe();
            $beforeUtc = CarbonImmutable::instance($before)->utc();

            // Local archive already has older candles (e.g. a previous chunk) — aggregation can serve them.
            if (MarketCandle::forSymbol($symbol->id, $base)->where('time', '<', $beforeUtc)->exists()) {
                return;
            }

            $tf = Timeframe::parse($timeframe);
            $chunkDays = $tf->minutes >= 60
                ? max(7, (int) config('market.on_demand.older_chunk_days_intraday', 90))
                : max(1, (int) config('market.on_demand.older_chunk_days', 30));
            $floor = CarbonImmutable::now('UTC')->subDays($this->maxBaseLookbackDays());
            $from = $beforeUtc->subDays($chunkDays);

            if ($from->lessThan($floor)) {
                $from = $floor;
            }

            if ($from->greaterThanOrEqualTo($beforeUtc)) {
                return;
            }

            $cacheKey = "market:on-demand:older:{$symbol->id}:".$beforeUtc->getTimestamp();
            $cooldown = max(30, (int) config('market.on_demand.cooldown_seconds', 60));

            if (! Cache::add($cacheKey, now()->getTimestamp(), now()->addSeconds($cooldown))) {
                return;
            }

            $this->backfill->start(
                $symbol,
                $base,
                $from,
                $beforeUtc,
                max(1, (int) config('market.on_demand.max_chunks', 20)),
            );
        } catch (Throwable $e) {
            Log::warning('market:on-demand older history failed', [
                'symbol_id' => $symbol->id,
                'timeframe' => $timeframe,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Whether the provider may still hold candles older than $oldest (drives has_more during lazy scroll).
     */
    public function canFetchOlder(Symbol $symbol, string $timeframe, CarbonInterface $oldest): bool
    {
        if (! $this->enabledFor($symbol)) {
            return false;
        }

        $now = CarbonImmutable::now('UTC');
        $floor = $this->usesNativeTimeframe($symbol, $timeframe)
            ? $now->subYears($this->nativeMaxYears(strtoupper($timeframe)))
            : $now->subDays($this->maxBaseLookbackDays());

        return CarbonImmutable::instance($oldest)->utc()->greaterThan($floor->addDay());
    }

    protected function ensureBaseHistory(Symbol $symbol, int $lookbackDays): void
    {
        $base = $this->baseTimeframe();
        $cooldown = max(1, (int) config('market.on_demand.cooldown_seconds', 60));

        try {
            $now = CarbonImmutable::now('UTC');
            $target = $now->subDays($lookbackDays);
            $oldestRaw = MarketCandle::forSymbol($symbol->id, $base)->min('time');
            $oldest = $oldestRaw ? CarbonImmutable::parse($oldestRaw, 'UTC') : null;
            $needsBackfill = $oldest === null || $oldest->greaterThan($target->addDays(2));

            if ($needsBackfill) {
                if (! Cache::add("market:on-demand:base:{$symbol->id}:{$lookbackDays}", now()->getTimestamp(), now()->addSeconds($cooldown))) {
                    return;
                }

                $to = $oldest && $oldest->lessThan($now) ? $oldest : $now;

                $this->backfill->start(
                    $symbol,
                    $base,
                    $target,
                    $to,
                    max(1, (int) config('market.on_demand.max_chunks', 20)),
                );
            } else {
                $lastFinal = MarketCandle::forSymbol($symbol->id, $base)
                    ->where('is_final', true)
                    ->max('time');
                $staleMinutes = max(1, (int) config('market.on_demand.stale_after_minutes', 60));

                if (! $lastFinal || CarbonImmutable::parse($lastFinal, 'UTC')->addMinutes($staleMinutes)->lessThan($now)) {
                    if (Cache::add("market:on-demand:catchup:{$symbol->id}", now()->getTimestamp(), now()->addSeconds($cooldown))) {
                        $this->live->catchUp($symbol, $base);
                    }
                }
            }

            if (Cache::add("market:on-demand:poll:{$symbol->id}:{$base}", now()->getTimestamp(), now()->addSeconds($cooldown))) {
                $this->live->poll($symbol, $base);
            }
        } catch (Throwable $e) {
            Log::warning('market:on-demand failed', [
                'symbol_id' => $symbol->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function ensureNativeHistory(Symbol $symbol, string $timeframe): void
    {
        $cooldown = max(30, (int) config('market.on_demand.cooldown_seconds', 60));

        try {
            $now = CarbonImmutable::now('UTC');
            $initialYears = $timeframe === '1W'
                ? $this->nativeMaxYears($timeframe)
                : max(1, (int) config('market.on_demand.native_initial_years', 2));
            $target = $now->subYears($initialYears);
            $oldestRaw = MarketCandle::forSymbol($symbol->id, $timeframe)->min('time');
            $oldest = $oldestRaw ? CarbonImmutable::parse($oldestRaw, 'UTC') : null;

            if ($oldest === null || $oldest->greaterThan($target->addDays(10))) {
                if (Cache::add("market:on-demand:native:{$symbol->id}:{$timeframe}", now()->getTimestamp(), now()->addSeconds($cooldown))) {
                    $to = $oldest && $oldest->lessThan($now) ? $oldest : $now;

                    $this->backfill->start(
                        $symbol,
                        $timeframe,
                        $target,
                        $to,
                        max(1, (int) config('market.on_demand.max_chunks', 20)),
                    );
                }
            }

            if (Cache::add("market:on-demand:poll:{$symbol->id}:{$timeframe}", now()->getTimestamp(), now()->addSeconds($cooldown))) {
                $this->live->poll($symbol, $timeframe);
            }
        } catch (Throwable $e) {
            Log::warning('market:on-demand native history failed', [
                'symbol_id' => $symbol->id,
                'timeframe' => $timeframe,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function ensureNativeHistoryBefore(Symbol $symbol, string $timeframe, CarbonInterface $before): void
    {
        $cooldown = max(30, (int) config('market.on_demand.cooldown_seconds', 60));

        try {
            $beforeUtc = CarbonImmutable::instance($before)->utc();

            if (MarketCandle::forSymbol($symbol->id, $timeframe)->where('time', '<', $beforeUtc)->exists()) {
                return;
            }

            $now = CarbonImmutable::now('UTC');
            $floor = $now->subYears($this->nativeMaxYears($timeframe));
            $chunkYears = $timeframe === '1W' ? 5 : max(1, (int) config('market.on_demand.native_initial_years', 2));
            $from = $beforeUtc->subYears($chunkYears);

            if ($from->lessThan($floor)) {
                $from = $floor;
            }

            if ($from->greaterThanOrEqualTo($beforeUtc)) {
                return;
            }

            $cacheKey = "market:on-demand:native-older:{$symbol->id}:{$timeframe}:".$beforeUtc->getTimestamp();

            if (! Cache::add($cacheKey, now()->getTimestamp(), now()->addSeconds($cooldown))) {
                return;
            }

            $this->backfill->start(
                $symbol,
                $timeframe,
                $from,
                $beforeUtc,
                max(1, (int) config('market.on_demand.max_chunks', 20)),
            );
        } catch (Throwable $e) {
            Log::warning('market:on-demand native older history failed', [
                'symbol_id' => $symbol->id,
                'timeframe' => $timeframe,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function initialLookbackDays(Timeframe $tf, int $limit): int
    {
        // NSE cash session is ~375 minutes; add calendar buffer for weekends/holidays.
        $marketDays = ($tf->minutes * max(1, $limit + 40)) / 375.0;
        $days = (int) ceil($marketDays * 1.65);
        $minimum = max(1, (int) config('market.on_demand.lookback_days', 7));

        return min($this->maxBaseLookbackDays(), max($minimum, $days));
    }

    protected function baseTimeframe(): string
    {
        return (string) config('market.base_timeframe', '1m');
    }

    protected function maxBaseLookbackDays(): int
    {
        return max(1, (int) config('market.on_demand.max_base_lookback_days', 365));
    }

    protected function nativeMaxYears(string $timeframe): int
    {
        return max(1, (int) config('market.on_demand.native_max_years', 5));
    }

    /**
     * Called by the chart's live poll endpoint — throttled so multiple tabs/users share one provider poll.
     */
    public function refreshLive(Symbol $symbol, ?string $timeframe = null): void
    {
        if (! $this->enabledFor($symbol)) {
            return;
        }

        $pollTimeframe = $timeframe && $this->usesNativeTimeframe($symbol, $timeframe)
            ? strtoupper($timeframe)
            : $this->baseTimeframe();

        // Providers with tight request quotas (e.g. Fyers Standard = 50 req/min) can set their
        // own slower live-refresh cadence instead of the global 4s default.
        $symbol->loadMissing('source');
        $source = strtolower((string) $symbol->source?->code);
        $sourceRefresh = (int) config("market.providers.{$source}.live_refresh_seconds", 0);
        $ttl = max(1, $sourceRefresh > 0 ? $sourceRefresh : (int) config('market.on_demand.live_refresh_seconds', 4));

        if (! Cache::add("market:on-demand-live:{$symbol->id}:{$pollTimeframe}", now()->getTimestamp(), now()->addSeconds($ttl))) {
            return;
        }

        try {
            $this->live->poll($symbol, $pollTimeframe);
        } catch (Throwable $e) {
            Log::warning('market:on-demand live refresh failed', [
                'symbol_id' => $symbol->id,
                'timeframe' => $pollTimeframe,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function refreshLiveForInstrument(string $instrumentKey, ?string $timeframe = null): void
    {
        if ($timeframe && preg_match('/^\d+s$/i', trim($timeframe))) {
            return;
        }

        if (! preg_match('/^symbol:(\d+)$/', $instrumentKey, $matches)) {
            return;
        }

        $symbol = Symbol::with('source')->find((int) $matches[1]);

        if ($symbol) {
            $this->refreshLive($symbol, $timeframe);
        }
    }
}
