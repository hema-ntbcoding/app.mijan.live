<?php

namespace Tests\Feature\MarketData;

use App\Enums\BidAskSource;
use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\DTO\QuoteData;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Services\MarketData\MarketDataManager;
use App\Services\MarketData\Providers\ExnessProvider;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExnessProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
    }

    private function xau(): Symbol
    {
        return Symbol::with('source')->where('code', 'XAUUSD')->firstOrFail();
    }

    private function provider(array $overrides = []): ExnessProvider
    {
        return new ExnessProvider(array_merge([
            'base_url' => 'http://exness-bridge.test',
            'timeout' => 5,
            'retries' => 1,
            'symbol_map' => config('market.providers.exness.symbol_map'),
        ], $overrides));
    }

    /**
     * @return array<string, mixed>
     */
    private function bridgeRates(array $rates): array
    {
        return ['ok' => true, 'symbol' => 'XAUUSDm', 'timeframe' => '1m', 'count' => count($rates), 'rates' => $rates];
    }

    public function test_exness_maps_platform_code_to_broker_symbol(): void
    {
        $provider = $this->provider();

        $this->assertSame('XAUUSDm', $provider->brokerSymbol($this->xau()));
        $this->assertSame('XAUUSDm', $provider->brokerSymbol(new Symbol(['code' => 'xauusd'])));

        // Unmapped codes pass through untouched (already a broker symbol name)
        $this->assertSame('USDTRYm', $provider->brokerSymbol(new Symbol(['code' => 'USDTRYm'])));
    }

    public function test_fetch_candles_maps_bridge_rates_to_normalised_dto(): void
    {
        $t1 = CarbonImmutable::parse('2026-12-03 03:30:00', 'UTC');
        $t2 = CarbonImmutable::parse('2026-12-03 03:31:00', 'UTC');

        Http::fake([
            'http://exness-bridge.test/rates*' => Http::response($this->bridgeRates([
                ['time' => $t1->getTimestamp(), 'open' => 3645.18, 'high' => 3645.42, 'low' => 3643.63, 'close' => 3644.42, 'tick_volume' => 126, 'spread' => 200, 'real_volume' => 0],
                ['time' => $t2->getTimestamp(), 'open' => 3644.42, 'high' => 3646.0, 'low' => 3644.0, 'close' => 3645.5, 'tick_volume' => 109, 'spread' => 190, 'real_volume' => 0],
            ])),
        ]);

        $from = CarbonImmutable::parse('2026-12-03 03:25:00', 'UTC');
        $to = CarbonImmutable::parse('2026-12-03 03:40:00', 'UTC');
        $candles = $this->provider()->fetchCandles($this->xau(), '1m', $from, $to);

        $this->assertCount(2, $candles);

        $first = $candles->first();
        $this->assertInstanceOf(CandleData::class, $first);
        $this->assertSame('UTC', $first->time->timezoneName);
        $this->assertSame('2026-12-03 03:30:00', $first->time->format('Y-m-d H:i:s'));
        $this->assertSame(3645.18, $first->open);
        $this->assertSame(3645.42, $first->high);
        $this->assertSame(3643.63, $first->low);
        $this->assertSame(3644.42, $first->close);
        $this->assertSame(126, $first->tickVolume);
        $this->assertSame(200, $first->spreadPoints);
        $this->assertEqualsWithDelta(0.2, $first->spreadPrice, 0.0000001);
        $this->assertNull($first->realVolume);
        $this->assertSame(BidAskSource::None, $first->bidAskSource);
        $this->assertFalse($first->hasAskSide());
        $this->assertTrue($first->isFinal);
        $this->assertSame('XAUUSDm', $first->extra['broker_symbol']);

        Http::assertSent(function (Request $request) use ($from, $to) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_starts_with($request->url(), 'http://exness-bridge.test/rates')
                && ($query['symbol'] ?? null) === 'XAUUSDm'
                && ($query['timeframe'] ?? null) === '1m'
                && (int) ($query['from'] ?? 0) === $from->getTimestamp()
                && (int) ($query['to'] ?? 0) === $to->getTimestamp()
                && (int) ($query['count'] ?? 0) === ExnessProvider::MAX_CANDLES_PER_REQUEST;
        });
    }

    public function test_running_candle_is_marked_not_final(): void
    {
        $open = CarbonImmutable::now('UTC')->startOfMinute();

        Http::fake([
            'http://exness-bridge.test/rates*' => Http::response($this->bridgeRates([
                ['time' => $open->getTimestamp(), 'open' => 3658.0, 'high' => 3659.0, 'low' => 3657.5, 'close' => 3658.5, 'tick_volume' => 15, 'spread' => 200, 'real_volume' => 0],
            ])),
        ]);

        $candle = $this->provider()->fetchCandles($this->xau(), '1m', $open->subMinutes(2), now('UTC'))->first();

        $this->assertFalse($candle->isFinal);
    }

    public function test_fetch_candles_filters_out_of_range_rows_sorts_and_keeps_real_volume(): void
    {
        $from = CarbonImmutable::parse('2026-12-03 03:30:00', 'UTC');
        $to = CarbonImmutable::parse('2026-12-03 03:32:00', 'UTC');
        $row = fn (CarbonImmutable $time, float $close, float $real = 0.0) => [
            'time' => $time->getTimestamp(), 'open' => 100.0, 'high' => 101.0, 'low' => 99.0, 'close' => $close,
            'tick_volume' => 10, 'spread' => 5, 'real_volume' => $real,
        ];

        Http::fake([
            'http://exness-bridge.test/rates*' => Http::response($this->bridgeRates([
                $row($to->addMinute(), 300.0),          // after range
                $row($to, 200.0, 3.5),                  // last in range
                $row($from->subMinute(), 50.0),         // before range
                $row($from, 100.0),                     // first in range
            ])),
        ]);

        $candles = $this->provider()->fetchCandles($this->xau(), '1m', $from, $to);

        $this->assertSame([100.0, 200.0], $candles->map(fn (CandleData $c) => $c->close)->all());
        $this->assertSame(3.5, $candles->last()->realVolume);
        $this->assertNull($candles->first()->realVolume);
    }

    public function test_maps_supported_chart_timeframes_to_bridge_tokens(): void
    {
        Http::fake(['http://exness-bridge.test/rates*' => Http::response($this->bridgeRates([]))]);

        $this->provider()->fetchCandles($this->xau(), '4h', now()->subHours(8), now());
        $this->provider()->fetchCandles($this->xau(), '1D', now()->subDays(2), now());
        $this->provider()->fetchCandles($this->xau(), '1W', now()->subWeeks(2), now());

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'timeframe=4h'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'timeframe=1D'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'timeframe=1W'));
    }

    public function test_rejects_custom_or_aggregated_only_timeframes_without_calling_the_bridge(): void
    {
        Http::fake();

        foreach (['7m', '3D'] as $token) {
            try {
                $this->provider()->fetchCandles($this->xau(), $token, now()->subHour(), now());
                $this->fail("Unsupported timeframe [{$token}] was accepted.");
            } catch (UnsupportedTimeframeException $e) {
                $this->assertStringContainsString($token, $e->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_fetch_quote_returns_bid_ask_snapshot(): void
    {
        Http::fake([
            'http://exness-bridge.test/quote*' => Http::response([
                'ok' => true, 'symbol' => 'EURUSDm', 'bid' => 1.06746, 'ask' => 1.06752, 'last' => 0.0,
                'time' => 1798104375, 'time_msc' => 1798104375527, 'spread_points' => 6, 'digits' => 5, 'point' => 0.00001,
            ]),
        ]);

        $quote = $this->provider()->fetchQuote(new Symbol(['code' => 'EURUSD']));

        $this->assertInstanceOf(QuoteData::class, $quote);
        $this->assertSame('EURUSDm', $quote->symbol);
        $this->assertSame(1.06746, $quote->bid);
        $this->assertSame(1.06752, $quote->ask);
        $this->assertEqualsWithDelta(0.00006, $quote->spread(), 0.0000001);
        $this->assertSame('UTC', $quote->time->timezoneName);
        $this->assertSame(1798104375, $quote->time->getTimestamp());
        $this->assertSame(6, $quote->extra['spread_points']);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/quote') && str_contains($r->url(), 'symbol=EURUSDm'));
    }

    public function test_fetch_quote_returns_null_when_bridge_has_no_tick_prices(): void
    {
        Http::fake([
            'http://exness-bridge.test/quote*' => Http::response(['ok' => true, 'symbol' => 'XAUUSDm', 'bid' => 0, 'ask' => 0, 'time' => 0]),
        ]);

        $this->assertNull($this->provider()->fetchQuote($this->xau()));
    }

    public function test_bridge_error_payload_is_surfaced_as_request_exception(): void
    {
        Http::fake([
            'http://exness-bridge.test/rates*' => Http::response(['ok' => false, 'error' => 'Unknown broker symbol [XAUUSDm]'], 404),
        ]);

        $this->expectException(MarketDataRequestException::class);
        $this->expectExceptionMessage('Unknown broker symbol [XAUUSDm]');

        $this->provider()->fetchCandles($this->xau(), '1m', now()->subMinutes(5), now());
    }

    public function test_connection_failures_are_wrapped_with_a_bridge_hint(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection refused');
        });

        $this->expectException(MarketDataRequestException::class);
        $this->expectExceptionMessage('MT5 bridge');

        $this->provider()->fetchCandles($this->xau(), '1m', now()->subMinutes(5), now());
    }

    public function test_bridge_token_is_sent_only_when_configured(): void
    {
        Http::fake([
            'http://exness-bridge.test/quote*' => Http::response(['ok' => true, 'symbol' => 'XAUUSDm', 'bid' => 1.0, 'ask' => 1.2, 'time' => 1798104375]),
        ]);

        $this->provider()->fetchQuote($this->xau());
        $this->provider(['token' => 'bridge-secret'])->fetchQuote($this->xau());

        Http::assertSent(fn (Request $r) => ! $r->hasHeader('X-Bridge-Token'));
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Bridge-Token', 'bridge-secret'));
    }

    public function test_backfill_stores_exness_candles_through_the_bridge(): void
    {
        $t = CarbonImmutable::parse('2026-12-03 03:30:00', 'UTC');
        $rates = [];

        for ($i = 0; $i < 3; $i++) {
            $rates[] = ['time' => $t->addMinutes($i)->getTimestamp(), 'open' => 3645.0 + $i, 'high' => 3646.0 + $i, 'low' => 3644.0 + $i, 'close' => 3645.5 + $i, 'tick_volume' => 100 + $i, 'spread' => 200, 'real_volume' => 0];
        }

        Http::fake(['http://exness-bridge.test/rates*' => Http::sequence()->push($this->bridgeRates($rates))->push($this->bridgeRates([]))]);

        config()->set('market.providers.exness.base_url', 'http://exness-bridge.test');
        config()->set('market.providers.exness.retries', 1);
        app(MarketDataManager::class)->forget();

        $this->artisan('market:backfill', [
            'symbol' => 'XAUUSD',
            '--from' => '2026-12-03 03:30:00',
            '--to' => '2026-12-03 03:40:00',
        ])
            ->expectsOutputToContain('Backfill completed')
            ->expectsOutputToContain('candles written: 3')
            ->assertSuccessful();

        $this->assertSame(3, MarketCandle::forSymbol($this->xau()->id, '1m')->count());
    }
}
