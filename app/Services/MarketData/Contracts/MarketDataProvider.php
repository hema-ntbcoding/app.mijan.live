<?php

namespace App\Services\MarketData\Contracts;

use App\Models\Symbol;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\DTO\QuoteData;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Contract every market data source must satisfy (Exness, Binance, dataset, ...).
 * Providers only fetch and normalise data — storage is handled by the ingestion layer.
 */
interface MarketDataProvider
{
    /**
     * Provider code, matches data_sources.code (e.g. "exness", "binance").
     */
    public function code(): string;

    /**
     * Historical candles between $from and $to (UTC, inclusive), ordered oldest → newest.
     * A single call may return a bounded batch; callers advance their cursor using the last candle time.
     *
     * @return Collection<int, CandleData>
     */
    public function fetchCandles(Symbol $symbol, string $timeframe, CarbonInterface $from, CarbonInterface $to): Collection;

    /**
     * Latest bid/ask snapshot for the symbol (null when the source cannot provide a quote).
     */
    public function fetchQuote(Symbol $symbol): ?QuoteData;
}
