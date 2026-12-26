<?php

namespace App\Console\Commands;

use App\Models\Symbol;
use App\Services\MarketData\MarketDataManager;
use App\Services\MarketData\Providers\ExnessProvider;
use App\Services\MarketData\TickStore;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class MarketImportTicksCommand extends Command
{
    protected $signature = 'market:import-ticks
        {symbol=XAUUSD : Symbol code (Exness broker symbols only)}
        {--from= : UTC start (default: 121 days ago)}
        {--to= : UTC end (default: now)}
        {--window=30 : Fetch window size in minutes}
        {--force : Re-fetch windows even if ticks already exist}';

    protected $description = 'Import raw Exness MT5 ticks into market_ticks (chunked, resumable, idempotent)';

    public function handle(MarketDataManager $manager, TickStore $store): int
    {
        $code = strtoupper(trim((string) $this->argument('symbol')));
        $symbol = Symbol::with('source')->where('code', $code)->first();

        if (! $symbol) {
            $this->error("Symbol [{$code}] not found.");

            return self::FAILURE;
        }

        if (strtolower((string) $symbol->source?->code) !== 'exness') {
            $this->error("Tick import is only wired for Exness symbols; [{$code}] source is [{$symbol->source?->code}].");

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

        $to = $this->parseUtc($this->option('to')) ?? CarbonImmutable::now('UTC');
        $from = $this->parseUtc($this->option('from')) ?? $to->subDays(121);

        if ($from->greaterThanOrEqualTo($to)) {
            $this->error('--from must be before --to.');

            return self::FAILURE;
        }

        $windowMinutes = max(1, min(360, (int) $this->option('window')));
        $windowMs = $windowMinutes * 60 * 1000;
        $startMs = $from->getTimestamp() * 1000;
        $endMs = $to->getTimestamp() * 1000;
        $force = (bool) $this->option('force');
        $symbolId = (int) $symbol->id;

        $this->line("Importing ticks {$code} · {$from->toIso8601String()} → {$to->toIso8601String()} · window {$windowMinutes}m");

        $totalFetched = 0;
        $totalStored = 0;
        $errors = 0;
        $skipped = 0;
        $currentDay = null;
        $dayFetched = 0;
        $dayStored = 0;
        $dayWindows = 0;

        for ($cursor = $startMs; $cursor < $endMs; $cursor += $windowMs) {
            $windowEnd = min($endMs, $cursor + $windowMs);

            if ($cursor >= $windowEnd) {
                break;
            }

            $day = gmdate('Y-m-d', intdiv($cursor, 1000));

            if ($currentDay !== null && $day !== $currentDay) {
                $this->line("  {$currentDay}: windows={$dayWindows} ticks={$dayFetched} stored={$dayStored}");
                $currentDay = $day;
                $dayFetched = 0;
                $dayStored = 0;
                $dayWindows = 0;
            }

            if ($currentDay === null) {
                $currentDay = $day;
            }

            $dayWindows++;

            try {
                $existing = DB::table('market_ticks')
                    ->where('symbol_id', $symbolId)
                    ->where('time_msc', '>=', $cursor)
                    ->where('time_msc', '<', $windowEnd)
                    ->selectRaw('COUNT(*) as c, MAX(time_msc) as max_msc')
                    ->first();
                $exists = $existing && (int) $existing->c > 0;
                $maxExisting = $exists ? (int) $existing->max_msc : 0;
                // A window whose last stored tick is far from its end is treated as a partial import and re-fetched.
                $complete = $exists && $maxExisting >= ($windowEnd - 10 * 60 * 1000);

                if ($complete && ! $force) {
                    $skipped++;

                    continue;
                }

                if ($exists) {
                    DB::table('market_ticks')
                        ->where('symbol_id', $symbolId)
                        ->where('time_msc', '>=', $cursor)
                        ->where('time_msc', '<', $windowEnd)
                        ->delete();
                }

                $ticks = $provider->fetchTicks($symbol, $cursor, $windowEnd - 1);

                if ($ticks === []) {
                    continue;
                }

                $fetched = count($ticks);
                $stored = $store->store($symbolId, $ticks);
                $totalFetched += $fetched;
                $totalStored += $stored;
                $dayFetched += $fetched;
                $dayStored += $stored;
            } catch (Throwable $e) {
                $errors++;
                $this->warn('  window '.gmdate('Y-m-d H:i', intdiv($cursor, 1000)).' failed: '.$e->getMessage());
            }
        }

        if ($currentDay !== null) {
            $this->line("  {$currentDay}: windows={$dayWindows} ticks={$dayFetched} stored={$dayStored}");
        }

        $this->info("Done. fetched={$totalFetched} stored={$totalStored} skipped_windows={$skipped} errors={$errors}");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function parseUtc(?string $value): ?CarbonImmutable
    {
        $value = trim((string) $value);

        return $value === '' ? null : CarbonImmutable::parse($value, 'UTC')->utc();
    }
}
