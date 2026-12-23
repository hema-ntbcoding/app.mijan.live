<?php

namespace Tests\Support\MarketData;

use App\Models\Symbol;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\DTO\QuoteData;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Programmable in-memory provider used to exercise backfill without hitting the network.
 */
class FakeMarketDataProvider implements MarketDataProvider
{
    /** @var array<int, CandleData> */
    public static array $candles = [];

    public static int $batchSize = 1000;

    public static ?\Throwable $exception = null;

    public static ?QuoteData $quote = null;

    /** @var array<int, array{symbol: string, timeframe: string, from: CarbonImmutable, to: CarbonImmutable}> */
    public static array $calls = [];

    public function __construct(protected array $config = []) {}

    public static function reset(): void
    {
        self::$candles = [];
        self::$batchSize = 1000;
        self::$exception = null;
        self::$quote = null;
        self::$calls = [];
    }

    /**
     * @param  array<int, CandleData>  $candles
     */
    public static function serve(array $candles, int $batchSize = 1000): void
    {
        self::$candles = array_values($candles);
        self::$batchSize = $batchSize;
        self::$exception = null;
        self::$calls = [];
    }

    public function code(): string
    {
        return 'binance';
    }

    public function fetchCandles(Symbol $symbol, string $timeframe, CarbonInterface $from, CarbonInterface $to): Collection
    {
        self::$calls[] = [
            'symbol' => $symbol->code,
            'timeframe' => $timeframe,
            'from' => CarbonImmutable::instance($from)->utc(),
            'to' => CarbonImmutable::instance($to)->utc(),
        ];

        if (self::$exception !== null) {
            throw self::$exception;
        }

        $fromMs = $from->getTimestampMs();
        $toMs = $to->getTimestampMs();

        return collect(self::$candles)
            ->filter(fn (CandleData $c) => $c->time->getTimestampMs() >= $fromMs && $c->time->getTimestampMs() <= $toMs)
            ->take(self::$batchSize)
            ->values();
    }

    public function fetchQuote(Symbol $symbol): ?QuoteData
    {
        if (self::$exception !== null) {
            throw self::$exception;
        }

        return self::$quote;
    }
}
