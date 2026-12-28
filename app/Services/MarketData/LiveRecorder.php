<?php

namespace App\Services\MarketData;

use App\Enums\SyncType;
use App\Models\DataSyncRun;
use App\Models\MarketCandle;
use App\Models\MarketQuote;
use App\Models\Symbol;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\DTO\QuoteData;
use App\Support\MarketData\Timeframe;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Live recorder: keeps the local archive up to date while the market is open.
 *  - catchUp(): fills candles missed while offline (incremental run from the last final candle)
 *  - poll(): one cycle — refresh recent candles (running candle stays is_final=false until closed)
 *            and overwrite the symbol's latest bid/ask quote
 */
class LiveRecorder
{
    public function __construct(
        protected MarketDataManager $manager,
        protected CandleStore $store,
        protected BackfillService $backfill,
    ) {}

    /**
     * @return array<int, string>
     */
    public function availableSources(): array
    {
        return $this->manager->available();
    }

    public function catchUp(Symbol $symbol, string $timeframe = '1m'): ?DataSyncRun
    {
        $now = CarbonImmutable::now('UTC');

        $lastFinal = MarketCandle::forSymbol($symbol->id, $timeframe)
            ->where('is_final', true)
            ->max('time');

        $from = $lastFinal
            ? CarbonImmutable::parse($lastFinal, 'UTC')->addSecond()
            : $now->subMinutes((int) config('market.live.catchup_lookback_minutes', 60));

        if ($from->greaterThanOrEqualTo($now)) {
            return null;
        }

        return $this->backfill->start(
            $symbol,
            $timeframe,
            $from,
            $now,
            (int) config('market.live.catchup_max_chunks', 50),
            SyncType::Incremental,
        );
    }

    /**
     * @return array{ok: bool, candles: int, quote: bool, error: ?string}
     */
    public function poll(Symbol $symbol, string $timeframe = '1m'): array
    {
        try {
            $provider = $this->provider($symbol);
            $now = CarbonImmutable::now('UTC');
            $tf = Timeframe::parse($timeframe);
            // Cover at least two buckets so native daily/weekly running candles are included too.
            $lookbackMinutes = max((int) config('market.live.poll_lookback_minutes', 5), $tf->minutes * 2);
            $from = $now->subMinutes($lookbackMinutes)->startOfMinute();
            $storedLast = MarketCandle::forSymbol($symbol->id, $timeframe)->max('time');

            $candles = $provider->fetchCandles($symbol, $timeframe, $from, $now);

            $catchUp = null;
            $catchUpError = null;
            $staleBefore = $now->subMinutes($lookbackMinutes);

            // If this poll succeeded after a bridge/provider outage, the archive has a hole older
            // than the rolling poll window — fill it incrementally BEFORE writing the latest poll
            // candles, otherwise catchUp() would anchor on those fresh candles and skip the gap.
            if ($storedLast && CarbonImmutable::parse($storedLast, 'UTC')->lessThan($staleBefore)) {
                try {
                    $catchUp = $this->catchUp($symbol, $timeframe);

                    if ($catchUp && $catchUp->last_error) {
                        $catchUpError = $catchUp->last_error;
                    }
                } catch (Throwable $e) {
                    $catchUpError = $e->getMessage();
                }
            }

            $written = $candles->isEmpty() ? 0 : $this->store->upsert($symbol, $timeframe, $candles, 'live');

            $quote = $provider->fetchQuote($symbol);

            if ($quote !== null) {
                $this->storeQuote($symbol, $quote, $provider->code());
            }

            return [
                'ok' => true,
                'candles' => $written,
                'quote' => $quote !== null,
                'error' => null,
                'catch_up_rows' => $catchUp?->rows_imported ?? 0,
                'catch_up_error' => $catchUpError,
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'candles' => 0, 'quote' => false, 'error' => $e->getMessage()];
        }
    }

    public function provider(Symbol $symbol): MarketDataProvider
    {
        return $this->manager->forSource($symbol->source);
    }

    protected function storeQuote(Symbol $symbol, QuoteData $quote, string $source): MarketQuote
    {
        return MarketQuote::updateOrCreate(
            ['symbol_id' => $symbol->id],
            [
                'bid' => number_format($quote->bid, 8, '.', ''),
                'ask' => number_format($quote->ask, 8, '.', ''),
                'spread' => number_format($quote->spread(), 8, '.', ''),
                'bid_qty' => $quote->extra['bid_qty'] ?? null,
                'ask_qty' => $quote->extra['ask_qty'] ?? null,
                'source' => $source,
                'quoted_at' => $quote->time->utc(),
            ]
        );
    }
}
