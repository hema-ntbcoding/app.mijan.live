<?php

namespace Tests\Feature\MarketData;

use App\Enums\BidAskSource;
use App\Models\DataSource;
use App\Models\Symbol;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\DTO\QuoteData;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use App\Services\MarketData\Exceptions\ProviderNotConfiguredException;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Services\MarketData\MarketDataManager;
use App\Services\MarketData\Providers\BinanceProvider;
use App\Services\MarketData\Providers\ExnessProvider;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketDataProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
    }

    private function btc(): Symbol
    {
        return Symbol::where('code', 'BTCUSDT')->firstOrFail();
    }

    private function provider(array $overrides = []): BinanceProvider
    {
        return new BinanceProvider(array_merge([
            'base_url' => 'https://binance.test',
            'timeout' => 5,
            'retries' => 1,
        ], $overrides));
    }

    /**
     * Binance klines rows: [openTime, open, high, low, close, baseVolume, closeTime, quoteVolume, trades, takerBuyBase, takerBuyQuote, ignore]
     *
     * @return array<int, array<int, mixed>>
     */
    private function klineRows(): array
    {
        $open = CarbonImmutable::parse('2026-12-03 03:30:00', 'UTC')->getTimestampMs();
        $close = $open + 59999;

        return [
            [$open, '3645.18000000', '3645.42000000', '3643.63000000', '3644.42000000', '14.66963000', $close, '692797.31012550', 2271, '3.62739000', '171272.88209570', '0'],
            [$open + 60000, '3644.42000000', '3646.00000000', '3644.00000000', '3645.50000000', '12.52796000', $close + 60000, '591122.86498400', 1372, '2.17857000', '102778.05318300', '0'],
        ];
    }

    public function test_manager_resolves_and_caches_binance_driver_from_config(): void
    {
        $manager = app(MarketDataManager::class);

        $provider = $manager->driver('binance');

        $this->assertInstanceOf(BinanceProvider::class, $provider);
        $this->assertInstanceOf(MarketDataProvider::class, $provider);
        $this->assertSame('binance', $provider->code());
        $this->assertSame($provider, $manager->driver('binance'));
        $this->assertSame($provider, $manager->forSource(DataSource::where('code', 'binance')->firstOrFail()));
        $this->assertContains('binance', $manager->available());
        $this->assertContains('exness', $manager->available());

        $manager->forget('binance');
        $this->assertNotSame($provider, $manager->driver('binance'));
    }

    public function test_manager_resolves_exness_driver_from_config(): void
    {
        $manager = app(MarketDataManager::class);

        $provider = $manager->driver('exness');

        $this->assertInstanceOf(ExnessProvider::class, $provider);
        $this->assertInstanceOf(MarketDataProvider::class, $provider);
        $this->assertSame('exness', $provider->code());
        $this->assertSame($provider, $manager->forSource(DataSource::where('code', 'exness')->firstOrFail()));
    }

    public function test_manager_throws_clear_exception_when_provider_is_not_configured(): void
    {
        $this->expectException(ProviderNotConfiguredException::class);
        $this->expectExceptionMessage('[custom]');

        app(MarketDataManager::class)->driver('custom');
    }

    public function test_manager_throws_for_unknown_source(): void
    {
        $this->expectException(ProviderNotConfiguredException::class);
        $this->expectExceptionMessage('[unknown-source]');

        app(MarketDataManager::class)->driver('unknown-source');
    }

    public function test_binance_fetch_candles_maps_klines_to_normalised_dto(): void
    {
        Http::fake(['https://binance.test/api/v3/klines*' => Http::response($this->klineRows(), 200)]);

        $from = CarbonImmutable::parse('2026-12-03 03:25:00', 'UTC');
        $to = CarbonImmutable::parse('2026-12-03 03:40:00', 'UTC');

        $candles = $this->provider()->fetchCandles($this->btc(), '1m', $from, $to);

        $this->assertCount(2, $candles);

        $first = $candles->first();
        $this->assertInstanceOf(CandleData::class, $first);
        $this->assertSame('UTC', $first->time->timezoneName);
        $this->assertSame('2026-12-03 03:30:00', $first->time->format('Y-m-d H:i:s'));
        $this->assertSame(3645.18, $first->open);
        $this->assertSame(3645.42, $first->high);
        $this->assertSame(3643.63, $first->low);
        $this->assertSame(3644.42, $first->close);
        $this->assertSame(14.66963, $first->realVolume);
        $this->assertSame(2271, $first->tradesCount);
        $this->assertNull($first->tickVolume);
        $this->assertNull($first->askOpen);
        $this->assertSame(BidAskSource::None, $first->bidAskSource);
        $this->assertFalse($first->hasAskSide());
        $this->assertTrue($first->isFinal);
        $this->assertSame('692797.31012550', $first->extra['quote_volume']);
        $this->assertSame('2026-12-03 03:31:00', $candles->last()->time->format('Y-m-d H:i:s'));

        Http::assertSent(function (Request $request) use ($from, $to) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_starts_with($request->url(), 'https://binance.test/api/v3/klines')
                && ($query['symbol'] ?? null) === 'BTCUSDT'
                && ($query['interval'] ?? null) === '1m'
                && (int) ($query['startTime'] ?? 0) === $from->getTimestampMs()
                && (int) ($query['endTime'] ?? 0) === $to->getTimestampMs()
                && (int) ($query['limit'] ?? 0) === BinanceProvider::MAX_CANDLES_PER_REQUEST;
        });
    }

    public function test_binance_maps_chart_timeframes_to_binance_intervals(): void
    {
        Http::fake(['https://binance.test/api/v3/klines*' => Http::response([], 200)]);

        $this->provider()->fetchCandles($this->btc(), '1D', now()->subDays(2), now());
        $this->provider()->fetchCandles($this->btc(), '4h', now()->subHours(8), now());
        $this->provider()->fetchCandles($this->btc(), '1W', now()->subWeeks(2), now());

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'interval=1d'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'interval=4h'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'interval=1w'));
    }

    public function test_binance_rejects_custom_or_unknown_timeframes_without_calling_the_api(): void
    {
        Http::fake();

        try {
            $this->provider()->fetchCandles($this->btc(), '7m', now()->subHour(), now());
            $this->fail('Unsupported timeframe was accepted.');
        } catch (UnsupportedTimeframeException $e) {
            $this->assertStringContainsString('7m', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_binance_throws_clear_exception_when_api_returns_an_error(): void
    {
        Http::fake([
            'https://binance.test/api/v3/klines*' => Http::response(['code' => -1121, 'msg' => 'Invalid symbol.'], 400),
        ]);

        $this->expectException(MarketDataRequestException::class);
        $this->expectExceptionMessage('Invalid symbol.');

        $this->provider()->fetchCandles($this->btc(), '1m', now()->subMinutes(5), now());
    }

    public function test_binance_wraps_connection_failures(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $this->expectException(MarketDataRequestException::class);
        $this->expectExceptionMessage('Connection timed out');

        $this->provider()->fetchCandles($this->btc(), '1m', now()->subMinutes(5), now());
    }

    public function test_binance_fetch_quote_returns_bid_ask_snapshot(): void
    {
        Http::fake([
            'https://binance.test/api/v3/ticker/bookTicker*' => Http::response([
                'symbol' => 'BTCUSDT',
                'bidPrice' => '47159.30000000',
                'bidQty' => '1.25',
                'askPrice' => '47160.10000000',
                'askQty' => '0.80',
            ], 200),
        ]);

        $quote = $this->provider()->fetchQuote($this->btc());

        $this->assertInstanceOf(QuoteData::class, $quote);
        $this->assertSame('BTCUSDT', $quote->symbol);
        $this->assertSame(47159.30, $quote->bid);
        $this->assertSame(47160.10, $quote->ask);
        $this->assertEqualsWithDelta(0.80, $quote->spread(), 0.0000001);
        $this->assertEqualsWithDelta(47159.70, $quote->mid(), 0.0000001);
        $this->assertSame('UTC', $quote->time->timezoneName);
        $this->assertSame('1.25', $quote->extra['bid_qty']);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/api/v3/ticker/bookTicker')
            && str_contains($r->url(), 'symbol=BTCUSDT'));
    }

    public function test_binance_marks_the_running_candle_as_not_final(): void
    {
        $open = CarbonImmutable::now('UTC')->startOfMinute()->getTimestampMs();
        $close = $open + 59999;

        Http::fake([
            'https://binance.test/api/v3/klines*' => Http::response([
                [$open, '1', '2', '0.5', '1.5', '10', $close, '15', 5, '5', '7.5', '0'],
            ], 200),
        ]);

        $candle = $this->provider()->fetchCandles($this->btc(), '1m', now()->subMinute(), now()->addMinute())->first();

        $this->assertFalse($candle->isFinal);
        $this->assertSame(5, $candle->tradesCount);
    }

    public function test_binance_sends_api_key_header_only_when_configured(): void
    {
        Http::fake([
            'https://binance.test/api/v3/ticker/bookTicker*' => Http::response([
                'symbol' => 'BTCUSDT',
                'bidPrice' => '1.0',
                'askPrice' => '2.0',
            ], 200),
        ]);

        $this->provider()->fetchQuote($this->btc());
        $this->provider(['api_key' => 'secret-key'])->fetchQuote($this->btc());

        Http::assertSent(fn (Request $r) => ! $r->hasHeader('X-MBX-APIKEY'));
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-MBX-APIKEY', 'secret-key'));
    }
}
