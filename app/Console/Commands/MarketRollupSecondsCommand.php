<?php

namespace App\Console\Commands;

use App\Models\Symbol;
use App\Services\MarketData\SecondCandleService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MarketRollupSecondsCommand extends Command
{
    protected $signature = 'market:rollup-seconds
        {symbol=XAUUSD : Symbol code}
        {--from= : UTC start (default: oldest stored tick)}
        {--to= : UTC end (default: newest stored tick + 1s)}
        {--interval=1 : Candle interval in seconds}
        {--chunk=60 : Rollup scan chunk in minutes}';

    protected $description = 'Build time-based second candles from raw market_ticks';

    public function handle(SecondCandleService $service): int
    {
        $code = strtoupper(trim((string) $this->argument('symbol')));
        $symbol = Symbol::where('code', $code)->first();

        if (! $symbol) {
            $this->error("Symbol [{$code}] not found.");

            return self::FAILURE;
        }

        $interval = max(1, (int) $this->option('interval'));
        $chunk = max(1, (int) $this->option('chunk'));
        $fromMs = $this->toMs($this->option('from'), 'UTC');
        $toMs = $this->toMs($this->option('to'), 'UTC');

        if ($fromMs === null || $toMs === null) {
            $min = DB::table('market_ticks')->where('symbol_id', $symbol->id)->min('time_msc');
            $max = DB::table('market_ticks')->where('symbol_id', $symbol->id)->max('time_msc');

            if ($min === null || $max === null) {
                $this->error("No ticks stored for {$code} yet. Run market:import-ticks first.");

                return self::FAILURE;
            }

            $fromMs ??= (int) $min;
            $toMs ??= (int) $max + 1000;
        }

        if ($fromMs >= $toMs) {
            $this->error('--from must be before --to.');

            return self::FAILURE;
        }

        $started = microtime(true);
        $this->line("Rolling up {$code} ticks → {$interval}s candles · ".CarbonImmutable::createFromTimestampUTC(intdiv($fromMs, 1000))->toIso8601String().' → '.CarbonImmutable::createFromTimestampUTC(intdiv($toMs, 1000))->toIso8601String());

        $written = $service->rollup((int) $symbol->id, $fromMs, $toMs, $interval, 'ticks', $chunk);

        $this->info(sprintf('Done. buckets_written=%d in %.1fs', $written, microtime(true) - $started));

        return self::SUCCESS;
    }

    protected function toMs(?string $value, string $tz): ?int
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $numeric = (int) $value;

            return $numeric > 100000000000 ? $numeric : $numeric * 1000;
        }

        return CarbonImmutable::parse($value, $tz)->utc()->getTimestamp() * 1000;
    }
}
