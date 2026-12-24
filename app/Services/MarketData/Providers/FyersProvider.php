<?php

namespace App\Services\MarketData\Providers;

use App\Enums\BidAskSource;
use App\Models\Symbol;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\DTO\QuoteData;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Services\MarketData\FyersConnectionService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Fyers API v3 market data (historical candles + quotes) using the shared admin OAuth connection.
 * Symbols use Fyers tickers, e.g. NSE:SBIN-EQ, NSE:NIFTY50-INDEX, MCX:CRUDEOIL25JANFUT.
 */
class FyersProvider implements MarketDataProvider
{
    /**
     * Chart timeframe token => Fyers historical resolution.
     * Higher/custom timeframes are aggregated from the 1m base archive.
     */
    private const RESOLUTIONS = [
        '1m' => '1',
        '3m' => '3',
        '5m' => '5',
        '15m' => '15',
        '30m' => '30',
        '1h' => '60',
        '2h' => '120',
        '4h' => '240',
        '1D' => '1D',
        '1W' => '1W',
    ];

    protected FyersConnectionService $connections;

    public function __construct(protected array $config = [], ?FyersConnectionService $connections = null)
    {
        $this->connections = $connections ?? app(FyersConnectionService::class);
    }

    public function code(): string
    {
        return 'fyers';
    }

    /**
     * @return Collection<int, CandleData>
     */
    public function fetchCandles(Symbol $symbol, string $timeframe, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $resolution = $this->resolution($timeframe);
        $providerSymbol = $this->ticker($symbol);
        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();
        $candles = collect();

        // Intraday history allows up to 100 days per request; daily/weekly up to 366 days.
        $chunkDays = in_array($resolution, ['1D', '1W'], true) ? 360 : 90;
        $cursor = $fromUtc;

        while ($cursor->lessThanOrEqualTo($toUtc)) {
            $chunkEnd = $cursor->addDays($chunkDays)->min($toUtc);

            $payload = $this->request('/data/history', [
                'symbol' => $providerSymbol,
                'resolution' => $resolution,
                'date_format' => '0',
                'range_from' => (string) $cursor->getTimestamp(),
                'range_to' => (string) $chunkEnd->getTimestamp(),
                'cont_flag' => '1',
            ]);

            foreach ((array) ($payload['candles'] ?? []) as $row) {
                if (! is_array($row) || count($row) < 6) {
                    continue;
                }

                $candles->push($this->toCandle($row, $timeframe));
            }

            $cursor = $chunkEnd->addSecond();

            // Standard plan allows 5 requests/second — keep multi-chunk deep backfills under it.
            if ($cursor->lessThanOrEqualTo($toUtc)) {
                usleep(260000);
            }
        }

        return $candles
            ->filter(fn (CandleData $candle) => $candle->time->getTimestamp() >= $fromUtc->getTimestamp() && $candle->time->getTimestamp() <= $toUtc->getTimestamp())
            ->sortBy(fn (CandleData $candle) => $candle->time->getTimestamp())
            ->unique(fn (CandleData $candle) => $candle->time->getTimestamp())
            ->values();
    }

    public function fetchQuote(Symbol $symbol): ?QuoteData
    {
        $ticker = $this->ticker($symbol);
        $payload = $this->request('/data/quotes', ['symbols' => $ticker]);
        $row = $payload['d'][0] ?? null;

        if (! is_array($row) || ($row['s'] ?? null) !== 'ok' || ! is_array($row['v'] ?? null)) {
            return null;
        }

        $values = $row['v'];
        $last = (float) ($values['lp'] ?? 0);
        $bid = (float) ($values['bid'] ?? 0);
        $ask = (float) ($values['ask'] ?? 0);
        $bid = $bid > 0 ? $bid : $last;
        $ask = $ask > 0 ? $ask : $last;

        if ($bid <= 0 || $ask <= 0) {
            return null;
        }

        $time = (int) ($values['tt'] ?? 0);

        return new QuoteData(
            symbol: (string) ($row['n'] ?? $ticker),
            bid: $bid,
            ask: $ask,
            time: $time > 0 ? CarbonImmutable::createFromTimestamp($time, 'UTC') : CarbonImmutable::now('UTC'),
            extra: [
                'last' => $last,
                'volume' => $values['volume'] ?? null,
                'open' => $values['open_price'] ?? null,
                'high' => $values['high_price'] ?? null,
                'low' => $values['low_price'] ?? null,
                'prev_close' => $values['prev_close_price'] ?? null,
                'fyToken' => $values['fyToken'] ?? null,
            ],
        );
    }

    protected function toCandle(array $row, string $timeframe): CandleData
    {
        $time = CarbonImmutable::createFromTimestamp((int) $row[0], 'UTC');
        $minutes = (int) (config("market.timeframes.{$timeframe}") ?? match ($timeframe) {
            '1D' => 1440,
            '1W' => 10080,
            default => 1,
        });
        $bucketEnd = $time->addMinutes($minutes);
        $now = CarbonImmutable::now('UTC');

        return new CandleData(
            time: $time,
            open: (float) $row[1],
            high: (float) $row[2],
            low: (float) $row[3],
            close: (float) $row[4],
            realVolume: isset($row[5]) ? (float) $row[5] : null,
            bidAskSource: BidAskSource::None,
            isFinal: $bucketEnd->lessThanOrEqualTo($now),
            extra: [
                'provider' => 'fyers',
            ],
        );
    }

    protected function resolution(string $timeframe): string
    {
        if (! isset(self::RESOLUTIONS[$timeframe])) {
            throw new UnsupportedTimeframeException(
                "Fyers provider does not support timeframe [{$timeframe}] directly. Custom/higher timeframes are aggregated from the base timeframe."
            );
        }

        return self::RESOLUTIONS[$timeframe];
    }

    protected function ticker(Symbol $symbol): string
    {
        return (string) ($symbol->provider_symbol ?: $symbol->code);
    }

    /**
     * @return array<string, mixed>
     */
    protected function request(string $path, array $query = []): array
    {
        $config = array_merge((array) config('market.providers.fyers', []), $this->config);
        $clientId = trim((string) ($config['client_id'] ?? ''));
        $token = $this->connections->accessToken();
        $attempt = 0;

        while (true) {
            try {
                $response = $this->client($clientId, $token)->get($path, $query);
            } catch (ConnectionException|RequestException $e) {
                $this->connections->recordError($e->getMessage());

                throw new MarketDataRequestException('Fyers request failed: '.$e->getMessage(), previous: $e);
            }

            $payload = $response->json();
            $message = is_array($payload) ? (string) ($payload['message'] ?? '') : '';
            $rateLimited = stripos($message, 'rate limit') !== false
                || str_contains($message, 'requests/second')
                || str_contains($message, 'requests per second');

            if ($rateLimited && $attempt < 2) {
                $attempt++;
                usleep(450000);

                continue;
            }

            if (is_array($payload) && (($payload['s'] ?? null) === 'error' || (int) ($payload['code'] ?? 200) !== 200)) {
                $message = $message !== '' ? $message : 'Fyers API error';
                $this->connections->recordError($message);

                throw new MarketDataRequestException('Fyers API error: '.$message);
            }

            if ($response->failed() || ! is_array($payload)) {
                $message = is_array($payload) ? ($payload['message'] ?? $response->body()) : $response->body();
                $this->connections->recordError($message);

                throw new MarketDataRequestException('Fyers API error ('.$response->status().'): '.$message);
            }

            return $payload;
        }
    }

    protected function client(string $clientId, string $accessToken): PendingRequest
    {
        $config = $this->config;

        return Http::baseUrl(rtrim((string) ($config['base_url'] ?? 'https://api-t1.fyers.in'), '/'))
            ->acceptJson()
            ->timeout((int) ($config['timeout'] ?? 15))
            ->retry((int) ($config['retries'] ?? 2), 200, throw: false)
            ->withHeaders(['Authorization' => $clientId.':'.$accessToken]);
    }
}
