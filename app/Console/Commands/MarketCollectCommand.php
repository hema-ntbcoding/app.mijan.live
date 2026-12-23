<?php

namespace App\Console\Commands;

use App\Models\Symbol;
use App\Services\MarketData\LiveRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class MarketCollectCommand extends Command
{
    protected $signature = 'market:collect
        {symbols?* : Symbol codes to record (default: all active symbols with a configured provider)}
        {--timeframe=1m : Timeframe to record}
        {--interval= : Seconds between polls (default: market.live.poll_interval_seconds)}
        {--once : Run a single polling cycle and exit}
        {--max-polls= : Stop after this many cycles}';

    protected $description = 'Live recorder: polls provider klines + bid/ask quotes into market_candles and market_quotes';

    public function handle(LiveRecorder $recorder): int
    {
        $timeframe = (string) $this->option('timeframe');
        $interval = $this->option('interval') !== null
            ? max(0, (int) $this->option('interval'))
            : (int) config('market.live.poll_interval_seconds', 5);

        $maxPolls = $this->option('once')
            ? 1
            : ($this->option('max-polls') !== null ? max(1, (int) $this->option('max-polls')) : null);

        $symbols = $this->resolveSymbols($recorder);

        if ($symbols->isEmpty()) {
            $this->error('No symbols to record. Pass symbol codes (e.g. market:collect BTCUSDT) or configure a provider and seed symbols.');

            return self::FAILURE;
        }

        $this->line('Live recorder · '.$symbols->pluck('code')->implode(', ').' · '.$timeframe
            .' · interval '.$interval.'s'.($maxPolls !== null ? ' · cycles '.$maxPolls : ''));

        // Startup catch-up: fill whatever was missed while the recorder was offline
        foreach ($symbols as $symbol) {
            $run = $recorder->catchUp($symbol, $timeframe);

            if ($run !== null) {
                $this->line("Catch-up {$symbol->code} ({$run->type->value}): ".$run->status->value
                    .' · candles written: '.$run->rows_imported
                    .($run->last_error ? ' · '.$run->last_error : ''));
            }
        }

        $polls = 0;
        $hadFailure = false;

        while ($maxPolls === null || $polls < $maxPolls) {
            $polls++;
            $parts = [];

            foreach ($symbols as $symbol) {
                $result = $recorder->poll($symbol, $timeframe);

                if ($result['ok']) {
                    $parts[] = "{$symbol->code} OK candles:{$result['candles']} quote:".($result['quote'] ? 'yes' : 'no');
                } else {
                    $hadFailure = true;
                    $parts[] = "{$symbol->code} FAILED {$result['error']}";
                }
            }

            $this->line('['.now('UTC')->format('H:i:s').' UTC] poll #'.$polls.' · '.implode(' | ', $parts));

            if ($maxPolls !== null && $polls >= $maxPolls) {
                break;
            }

            if ($interval > 0) {
                sleep($interval);
            }
        }

        return $hadFailure ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return Collection<int, Symbol>
     */
    protected function resolveSymbols(LiveRecorder $recorder): Collection
    {
        $codes = array_values(array_filter(array_map(
            fn ($code) => strtoupper(trim((string) $code)),
            (array) $this->argument('symbols')
        )));

        if ($codes !== []) {
            return Symbol::with('source')->whereIn('code', $codes)->orderBy('sort_order')->get();
        }

        $available = $recorder->availableSources();

        return Symbol::with('source')
            ->active()
            ->whereHas('source', fn ($query) => $query->where('is_active', true))
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (Symbol $symbol) => in_array($symbol->source->code, $available, true))
            ->values();
    }
}
