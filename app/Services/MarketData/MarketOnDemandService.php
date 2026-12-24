<?php

namespace App\Services\MarketData;

use App\Models\MarketCandle;
use App\Models\Symbol;
use Carbon\CarbonImmutable;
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
     * Called on the first chart load of a symbol (not on lazy "before" pagination).
     */
    public function ensureHistory(Symbol $symbol): void
    {
        if (! $this->enabledFor($symbol)) {
            return;
        }

        $cooldown = max(1, (int) config('market.on_demand.cooldown_seconds', 60));

        if (! Cache::add("market:on-demand:{$symbol->id}", now()->getTimestamp(), now()->addSeconds($cooldown))) {
            return;
        }

        $base = (string) config('market.base_timeframe', '1m');

        try {
            $now = CarbonImmutable::now('UTC');
            $hasCandles = MarketCandle::forSymbol($symbol->id, $base)->exists();

            if (! $hasCandles) {
                $lookbackDays = max(1, (int) config('market.on_demand.lookback_days', 7));
                $this->backfill->start(
                    $symbol,
                    $base,
                    $now->subDays($lookbackDays),
                    $now,
                    max(1, (int) config('market.on_demand.max_chunks', 20)),
                );
            } else {
                $lastFinal = MarketCandle::forSymbol($symbol->id, $base)
                    ->where('is_final', true)
                    ->max('time');
                $staleMinutes = max(1, (int) config('market.on_demand.stale_after_minutes', 60));

                if (! $lastFinal || CarbonImmutable::parse($lastFinal, 'UTC')->addMinutes($staleMinutes)->lessThan($now)) {
                    $this->live->catchUp($symbol, $base);
                }
            }

            $this->live->poll($symbol, $base);
        } catch (Throwable $e) {
            Log::warning('market:on-demand failed', [
                'symbol_id' => $symbol->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Called by the chart's live poll endpoint — throttled so multiple tabs/users share one provider poll.
     */
    public function refreshLive(Symbol $symbol): void
    {
        if (! $this->enabledFor($symbol)) {
            return;
        }

        $ttl = max(1, (int) config('market.on_demand.live_refresh_seconds', 4));

        if (! Cache::add("market:on-demand-live:{$symbol->id}", now()->getTimestamp(), now()->addSeconds($ttl))) {
            return;
        }

        try {
            $this->live->poll($symbol, (string) config('market.base_timeframe', '1m'));
        } catch (Throwable $e) {
            Log::warning('market:on-demand live refresh failed', [
                'symbol_id' => $symbol->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function refreshLiveForInstrument(string $instrumentKey): void
    {
        if (! preg_match('/^symbol:(\d+)$/', $instrumentKey, $matches)) {
            return;
        }

        $symbol = Symbol::with('source')->find((int) $matches[1]);

        if ($symbol) {
            $this->refreshLive($symbol);
        }
    }
}
