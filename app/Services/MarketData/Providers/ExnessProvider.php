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
 * Exness MT5 market data via the local MetaTrader 5 bridge (tools/mt5-bridge/bridge.py).
 * Candles come from MT5 copy_rates (broker-side OHLCV + tick volume), quotes from symbol_info_tick (bid/ask).
 */
class ExnessProvider implements MarketDataProvider
{
    public const MAX_CANDLES_PER_REQUEST = 5000;

    /**
     * Chart timeframe token => bridge timeframe token.
     * 3D and custom timeframes are aggregated from the base timeframe instead.
     */
    private const TIMEFRAMES = [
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
        '1D' => '1D',
        '1W' => '1W',
    ];

    public function __construct(protected array $config = []) {}

    public function code(): string
    {
        return 'exness';
    }

    /**
     * @return Collection<int, CandleData>
     */
    public function fetchCandles(Symbol $symbol, string $timeframe, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $token = $this->timeframe($timeframe);
        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();
        $brokerSymbol = $this->brokerSymbol($symbol);

        $payload = $this->request('/rates', [
            'symbol' => $brokerSymbol,
            'timeframe' => $token,
            'from' => $fromUtc->getTimestamp(),
            'to' => $toUtc->getTimestamp(),
            'count' => self::MAX_CANDLES_PER_REQUEST,
        ]);

        $rates = $payload['rates'] ?? null;

        if (! is_array($rates)) {
            throw new MarketDataRequestException('Exness bridge returned an unexpected rates payload.');
        }

        $fromTs = $fromUtc->getTimestamp();
        $toTs = $toUtc->getTimestamp();
        $minutes = (int) config("market.timeframes.{$timeframe}", 1);
        $now = CarbonImmutable::now('UTC');
        $point = (float) $symbol->point;

        return collect($rates)
            ->filter(fn ($row) => is_array($row) && isset($row['time'], $row['open'], $row['high'], $row['low'], $row['close']))
            ->map(function (array $row) use ($brokerSymbol, $minutes, $now, $point) {
                $time = CarbonImmutable::createFromTimestamp((int) $row['time'], 'UTC');
                $spreadPoints = isset($row['spread']) ? (int) $row['spread'] : null;
                $realVolume = isset($row['real_volume']) ? (float) $row['real_volume'] : 0.0;

                return new CandleData(
                    time: $time,
                    open: (float) $row['open'],
                    high: (float) $row['high'],
                    low: (float) $row['low'],
                    close: (float) $row['close'],
                    spreadPoints: $spreadPoints,
                    spreadPrice: $spreadPoints !== null ? $spreadPoints * $point : null,
                    tickVolume: isset($row['tick_volume']) ? (int) $row['tick_volume'] : null,
                    // CFD symbols report real_volume = 0; MT5 tick volume is the meaningful figure there.
                    realVolume: $realVolume > 0 ? $realVolume : null,
                    tradesCount: null,
                    bidAskSource: BidAskSource::None,
                    isFinal: $time->addMinutes($minutes)->lessThanOrEqualTo($now),
                    extra: [
                        'broker_symbol' => $brokerSymbol,
                        'spread_points' => $spreadPoints,
                    ],
                );
            })
            ->filter(fn (CandleData $candle) => $candle->time->getTimestamp() >= $fromTs && $candle->time->getTimestamp() <= $toTs)
            ->sortBy(fn (CandleData $candle) => $candle->time->getTimestamp())
            ->values();
    }

    /**
     * Raw broker ticks (bid/ask changes) for a millisecond UTC range.
     *
     * @return array<int, array<int, int|float>>
     */
    public function fetchTicks(Symbol $symbol, int $fromMs, int $toMs): array
    {
        $payload = $this->request('/ticks', [
            'symbol' => $this->brokerSymbol($symbol),
            'from_msc' => $fromMs,
            'to_msc' => $toMs,
        ]);

        $rows = $payload['ticks'] ?? [];

        return is_array($rows) ? $rows : [];
    }

    public function fetchQuote(Symbol $symbol): ?QuoteData
    {
        $brokerSymbol = $this->brokerSymbol($symbol);

        $payload = $this->request('/quote', ['symbol' => $brokerSymbol]);

        $bid = (float) ($payload['bid'] ?? 0);
        $ask = (float) ($payload['ask'] ?? 0);

        if ($bid <= 0 || $ask <= 0) {
            return null;
        }

        $time = (int) ($payload['time'] ?? 0);

        return new QuoteData(
            symbol: (string) ($payload['symbol'] ?? $brokerSymbol),
            bid: $bid,
            ask: $ask,
            time: $time > 0 ? CarbonImmutable::createFromTimestamp($time, 'UTC') : CarbonImmutable::now('UTC'),
            extra: [
                'spread_points' => $payload['spread_points'] ?? null,
                'time_msc' => $payload['time_msc'] ?? null,
                'last' => $payload['last'] ?? null,
            ],
        );
    }

    /**
     * Platform symbol code (XAUUSD) => broker symbol name (XAUUSDm on Exness Standard accounts).
     */
    public function brokerSymbol(Symbol $symbol): string
    {
        if (! empty($symbol->provider_symbol)) {
            return (string) $symbol->provider_symbol;
        }

        $code = (string) $symbol->code;
        $map = (array) ($this->config['symbol_map'] ?? []);

        return (string) ($map[strtoupper($code)] ?? $code);
    }

    protected function timeframe(string $timeframe): string
    {
        if (! isset(self::TIMEFRAMES[$timeframe])) {
            throw new UnsupportedTimeframeException(
                "Exness provider does not support timeframe [{$timeframe}]. Custom timeframes are aggregated from the base timeframe."
            );
        }

        return self::TIMEFRAMES[$timeframe];
    }

    /**
     * @return array<string, mixed>
     */
    protected function request(string $path, array $query = []): array
    {
        try {
            $response = $this->client()->get($path, $query);
        } catch (ConnectionException|RequestException $e) {
            throw new MarketDataRequestException(
                "Exness bridge request failed: {$e->getMessage()} — is the local MT5 bridge running? (tools/mt5-bridge/bridge.py)",
                previous: $e,
            );
        }

        $json = $response->json();

        if ($response->failed()) {
            $message = is_array($json) ? ($json['error'] ?? $response->body()) : $response->body();

            throw new MarketDataRequestException("Exness bridge error ({$response->status()}): {$message}");
        }

        if (! is_array($json)) {
            throw new MarketDataRequestException('Exness bridge returned an unexpected response.');
        }

        if (($json['ok'] ?? true) === false) {
            throw new MarketDataRequestException('Exness bridge error: '.($json['error'] ?? 'unknown error'));
        }

        return $json;
    }

    protected function client(): PendingRequest
    {
        $baseUrl = (string) ($this->config['base_url'] ?? 'http://127.0.0.1:8765');
        $request = Http::baseUrl(rtrim($baseUrl, '/'))
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 15))
            ->retry((int) ($this->config['retries'] ?? 2), 150, throw: false);

        if (! empty($this->config['token'])) {
            $request = $request->withHeaders(['X-Bridge-Token' => $this->config['token']]);
        }

        return $request;
    }
}
