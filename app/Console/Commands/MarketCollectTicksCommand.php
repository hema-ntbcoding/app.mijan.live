<?php

namespace App\Console\Commands;

use App\Models\Symbol;
use App\Services\MarketData\LiveTickService;
use App\Services\MarketData\MarketDataManager;
use App\Services\MarketData\Providers\ExnessProvider;
use App\Services\MarketData\SecondCandleService;
use App\Services\MarketData\TickStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class MarketCollectTicksCommand extends Command
{
    protected $signature = 'market:collect-ticks
        {symbol=XAUUSD : Symbol code}
        {--interval= : Seconds between tick polls (legacy; overrides --interval-ms)}
        {--interval-ms= : Milliseconds between tick polls (default: market.tick_feed.poll_interval_ms = 250)}
        {--once : Run a single polling cycle and exit}
        {--no-rollup : Skip incremental 1s candle rollup}';

    protected $description = 'Live Exness tick collector → market_ticks + 1s candles + live quote/1m candle';

    public function handle(MarketDataManager $manager, TickStore $store, SecondCandleService $seconds, LiveTickService $liveTicks): int
    {
        $code = strtoupper(trim((string) $this->argument('symbol')));
        $symbol = Symbol::with('source')->where('code', $code)->first();

        if (! $symbol) {
            $this->error("Symbol [{$code}] not found.");

            return self::FAILURE;
        }

        if (strtolower((string) $symbol->source?->code) !== 'exness') {
            $this->error("Live tick collector is only wired for Exness symbols; [{$code}] source is [{$symbol->source?->code}].");

            return self::FAILURE;
        }

        try {
            $provider = $manager->forSource($symbol->source);
        } catch (Throwable $e) {
            $this->error('Exness provider unavailable: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $provider instanceof ExnessProvider) {
            $this->error('Exness provider driver does not support ticks.');

            return self::FAILURE;
        }

        $intervalMs = $this->resolveIntervalMs();
        $once = (bool) $this->option('once');
        $rollup = ! $this->option('no-rollup');
        $symbolId = (int) $symbol->id;

        $this->line("Live tick collector {$code} · poll {$intervalMs}ms".($once ? ' · once' : ''));

        $lastLogAt = 0.0;
        $lastCatchUpAttemptAt = 0.0;
        $insertedSinceLog = 0;

        do {
            $nowMs = (int) floor(microtime(true) * 1000);

            try {
                $last = DB::table('market_ticks')
                    ->where('symbol_id', $symbolId)
                    ->orderByDesc('time_msc')
                    ->orderByDesc('seq')
                    ->first(['time_msc', 'seq']);

                $lastMs = $last ? (int) $last->time_msc : null;

                // Recovery after a bridge/terminal outage: fill the outage gap in bounded windows
                // before resuming the normal rolling poll (which by design only covers 10 minutes).
                if ($lastMs !== null && ($nowMs - $lastMs) > 600_000 && (microtime(true) - $lastCatchUpAttemptAt) >= 300) {
                    $this->catchUpTicks($provider, $store, $seconds, $symbol, $symbolId, $lastMs, $nowMs);
                    $lastCatchUpAttemptAt = microtime(true);
                    $last = DB::table('market_ticks')
                        ->where('symbol_id', $symbolId)
                        ->orderByDesc('time_msc')
                        ->orderByDesc('seq')
                        ->first(['time_msc', 'seq']);
                    $lastMs = $last ? (int) $last->time_msc : null;
                    $nowMs = (int) floor(microtime(true) * 1000);

                    $newest = DB::table('market_ticks')
                        ->where('symbol_id', $symbolId)
                        ->orderByDesc('time_msc')
                        ->orderByDesc('seq')
                        ->first(['time_msc', 'bid', 'ask']);

                    if ($newest) {
                        $liveTicks->applyTicks($symbol, [[
                            (int) $newest->time_msc,
                            (float) $newest->bid,
                            (float) $newest->ask,
                        ]], $nowMs);
                    }
                }

                $fromMs = $lastMs !== null ? max($lastMs, $nowMs - 600_000) : $nowMs - 60_000;
                $toMs = max($fromMs + 1, $nowMs);

                $ticks = $provider->fetchTicks($symbol, $fromMs, $toMs);
                $inserted = 0;

                if ($ticks !== []) {
                    $seqOffsets = [];

                    if ($lastMs !== null && $fromMs === $lastMs) {
                        $existingAtBoundary = (int) DB::table('market_ticks')
                            ->where('symbol_id', $symbolId)
                            ->where('time_msc', $lastMs)
                            ->count();

                        if ($existingAtBoundary > 0) {
                            $skipped = 0;
                            $filtered = [];

                            foreach ($ticks as $tick) {
                                if ((int) $tick[0] === $lastMs && $skipped < $existingAtBoundary) {
                                    $skipped++;

                                    continue;
                                }

                                $filtered[] = $tick;
                            }

                            $ticks = $filtered;
                            $seqOffsets[$lastMs] = $existingAtBoundary;
                        }
                    }

                    $inserted = $store->store($symbolId, $ticks, $seqOffsets);
                }

                if ($inserted > 0) {
                    $liveTicks->applyTicks($symbol, $ticks, $nowMs);
                }

                if ($rollup && ($inserted > 0 || $lastMs === null)) {
                    $rollupFrom = intdiv($fromMs, 1000) * 1000 - 1000;
                    $seconds->rollup($symbolId, max(0, $rollupFrom), $nowMs + 500, 1, 'live', 1);
                }

                if ($once) {
                    $this->line('['.now('UTC')->format('H:i:s').' UTC] fetched='.count($ticks).' stored='.$inserted);
                } elseif ($inserted > 0) {
                    $insertedSinceLog += $inserted;
                    $nowLog = microtime(true);

                    if ($nowLog - $lastLogAt >= 60) {
                        $this->line('['.now('UTC')->format('H:i:s').' UTC] stored_last_min='.$insertedSinceLog);
                        $lastLogAt = $nowLog;
                        $insertedSinceLog = 0;
                    }
                }
            } catch (Throwable $e) {
                $this->error('['.now('UTC')->format('H:i:s').' UTC] poll failed: '.$e->getMessage());

                if ($once) {
                    return self::FAILURE;
                }
            }

            if ($once) {
                break;
            }

            usleep($intervalMs * 1000);
        } while (true);

        return self::SUCCESS;
    }

    protected function resolveIntervalMs(): int
    {
        $legacy = $this->option('interval');
        $milliseconds = $this->option('interval-ms');

        if ($legacy !== null && $legacy !== '') {
            return max(50, (int) round(((float) $legacy) * 1000));
        }

        if ($milliseconds !== null && $milliseconds !== '') {
            return max(50, (int) $milliseconds);
        }

        return max(50, (int) config('market.tick_feed.poll_interval_ms', 250));
    }

    /**
     * Backfill missed ticks after an outage in 30-minute windows (up to 24h automatically;
     * older history stays available via market:import-ticks). Boundary ticks already stored at
     * $lastMs are skipped and sequence numbering continues exactly after the existing rows.
     */
    protected function catchUpTicks(
        ExnessProvider $provider,
        TickStore $store,
        SecondCandleService $seconds,
        Symbol $symbol,
        int $symbolId,
        int $lastMs,
        int $nowMs,
    ): void {
        $maxLookbackMs = 24 * 3600 * 1000;
        $gapFrom = $lastMs;
        $capped = false;

        if ($nowMs - $gapFrom > $maxLookbackMs) {
            $gapFrom = $nowMs - $maxLookbackMs;
            $capped = true;
        }

        if ($gapFrom >= $nowMs) {
            return;
        }

        $windowMs = 30 * 60 * 1000;
        $cursor = $gapFrom;
        $firstWindow = true;
        $existingAtBoundary = (int) DB::table('market_ticks')
            ->where('symbol_id', $symbolId)
            ->where('time_msc', $lastMs)
            ->count();
        $fetched = 0;
        $stored = 0;

        while ($cursor < $nowMs) {
            $windowEnd = min($nowMs, $cursor + $windowMs);
            $ticks = $provider->fetchTicks($symbol, $cursor, $windowEnd - 1);

            if ($ticks !== []) {
                $seqOffsets = [];

                if ($firstWindow && $existingAtBoundary > 0) {
                    $skipped = 0;
                    $filtered = [];

                    foreach ($ticks as $tick) {
                        if ((int) $tick[0] === $lastMs && $skipped < $existingAtBoundary) {
                            $skipped++;

                            continue;
                        }

                        $filtered[] = $tick;
                    }

                    $ticks = $filtered;
                    $seqOffsets[$lastMs] = $existingAtBoundary;
                }

                $fetched += count($ticks);
                $stored += $store->store($symbolId, $ticks, $seqOffsets);
            }

            $firstWindow = false;
            $cursor = $windowEnd;
        }

        $rollupFrom = max(0, intdiv($lastMs, 1000) * 1000 - 1000);
        $seconds->rollup($symbolId, $rollupFrom, $nowMs + 500, 1, 'ticks', 60);

        $this->line('['.now('UTC')->format('H:i:s').' UTC] catch-up '.$symbol->code
            .' · '.gmdate('Y-m-d H:i:s', intdiv($lastMs, 1000)).' → '.gmdate('Y-m-d H:i:s', intdiv($nowMs, 1000)).' UTC'
            .' · fetched='.$fetched.' stored='.$stored.($capped ? ' · capped at 24h (older data needs market:import-ticks)' : ''));
    }
}
