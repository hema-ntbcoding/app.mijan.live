<?php

namespace App\Services\MarketData\Providers;

use App\Enums\BidAskSource;
use App\Models\Symbol;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\DTO\QuoteData;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Binance public market data (spot klines + book ticker).
 * Public endpoints need no API key; an optional key only lifts rate limits.
 */
class BinanceProvider implements MarketDataProvider
{
    public const MAX_CANDLES_PER_REQUEST = 1000;

    /**
     * Chart timeframe token => Binance klines interval.
     */
    private const INTERVALS = [
        '1m' => '1m',
        '3m' => '3m',
        '5m' => '5m',
        '15m' => '15m',
        '30m' => '30m',
        '1h' => '1h',
        '2h' => '2h',
        '4h' => '4h',
        '6h' => '6h',
        '8h' => '8h',
        '12h' => '12h',
        '1D' => '1d',
        '3D' => '3d',
        '1W' => '1w',
    ];

    public function __construct(protected array $config = []) {}

    public function code(): string
    {
        return 'binance';
    }

    /**
     * @return Collection<int, CandleData>
     */
    public function fetchCandles(Symbol $symbol, string $timeframe, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $interval = $this->interval($timeframe);

        $rows = $this->request('/api/v3/klines', [
            'symbol' => $this->ticker($symbol),
            'interval' => $interval,
            'startTime' => $from->getTimestampMs(),
            'endTime' => $to->getTimestampMs(),
            'limit' => self::MAX_CANDLES_PER_REQUEST,
        ]);

        return collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => $this->toCandle($row))
            ->values();
    }

    public function fetchQuote(Symbol $symbol): ?QuoteData
    {
        $row = $this->request('/api/v3/ticker/bookTicker', [
            'symbol' => $this->ticker($symbol),
        ]);

        if (! isset($row['bidPrice'], $row['askPrice'])) {
            return null;
        }

        return new QuoteData(
            symbol: (string) ($row['symbol'] ?? $this->ticker($symbol)),
            bid: (float) $row['bidPrice'],
            ask: (float) $row['askPrice'],
            time: CarbonImmutable::now('UTC'),
            extra: [
                'bid_qty' => $row['bidQty'] ?? null,
                'ask_qty' => $row['askQty'] ?? null,
            ],
        );
    }

    protected function interval(string $timeframe): string
    {
        if (! isset(self::INTERVALS[$timeframe])) {
            throw new UnsupportedTimeframeException(
                "Binance provider does not support timeframe [{$timeframe}]. Custom timeframes are aggregated from the base timeframe."
            );
        }

        return self::INTERVALS[$timeframe];
    }

    protected function ticker(Symbol $symbol): string
    {
        return strtoupper($symbol->code);
    }

    protected function toCandle(array $row): CandleData
    {
        $openTimeMs = (int) $row[0];
        $closeTimeMs = (int) $row[6];

        return new CandleData(
            time: CarbonImmutable::createFromTimestampMs($openTimeMs, 'UTC'),
            open: (float) $row[1],
            high: (float) $row[2],
            low: (float) $row[3],
            close: (float) $row[4],
            realVolume: (float) $row[5],
            tradesCount: isset($row[8]) ? (int) $row[8] : null,
            bidAskSource: BidAskSource::None,
            isFinal: $closeTimeMs < CarbonImmutable::now('UTC')->getTimestampMs(),
            extra: [
                'close_time_ms' => $closeTimeMs,
                'quote_volume' => $row[7] ?? null,
                'taker_buy_base' => $row[9] ?? null,
                'taker_buy_quote' => $row[10] ?? null,
            ],
        );
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function request(string $path, array $query = []): array
    {
        try {
            $response = $this->client()->get($path, $query);
        } catch (ConnectionException|RequestException $e) {
            throw new MarketDataRequestException("Binance request failed: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            $message = $response->json('msg') ?? $response->body();

            throw new MarketDataRequestException("Binance API error ({$response->status()}): {$message}");
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new MarketDataRequestException('Binance API returned an unexpected response.');
        }

        return $json;
    }

    protected function client(): PendingRequest
    {
        $request = Http::baseUrl(rtrim((string) ($this->config['base_url'] ?? 'https://data-api.binance.vision'), '/'))
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 15))
            ->retry((int) ($this->config['retries'] ?? 2), 150, throw: false);

        if (! empty($this->config['api_key'])) {
            $request = $request->withHeaders(['X-MBX-APIKEY' => $this->config['api_key']]);
        }

        return $request;
    }
}
