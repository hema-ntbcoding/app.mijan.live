<?php

namespace Tests\Feature\Chart;

use App\Enums\BidAskSource;
use App\Enums\MarketType;
use App\Models\DataSource;
use App\Models\MarketCandle;
use App\Models\MarketConnection;
use App\Models\MarketQuote;
use App\Models\Symbol;
use App\Models\User;
use App\Services\MarketData\MarketOnDemandService;
use App\Services\MarketData\Providers\FyersProvider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OnDemandMarketDataTest extends TestCase
{
    use RefreshDatabase;

    private User $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->trader = User::factory()->create(['role' => 'trader']);

        config()->set('market.providers.fyers', [
            'driver' => FyersProvider::class,
            'base_url' => 'https://api-t1.fyers.in',
            'client_id' => 'TESTAPP-100',
            'secret_key' => 'test-secret-key',
            'redirect_uri' => 'https://trade.fyers.in/api-login/redirect-uri/index.html',
            'timeout' => 5,
            'retries' => 1,
        ]);
        config()->set('market.on_demand.enabled', true);
        config()->set('market.on_demand.sources', ['fyers']);
    }

    private function fyersSymbol(string $ticker = 'NSE:INFY-EQ'): Symbol
    {
        $source = DataSource::create([
            'code' => 'fyers',
            'name' => 'Fyers',
            'type' => 'broker',
            'is_active' => true,
        ]);

        return Symbol::create([
            'data_source_id' => $source->id,
            'code' => $ticker,
            'provider_symbol' => $ticker,
            'name' => 'Infosys Limited',
            'market_type' => MarketType::Equity,
            'digits' => 2,
            'point' => 0.01,
            'is_active' => true,
        ]);
    }

    private function connectFyers(): void
    {
        MarketConnection::create([
            'provider' => 'fyers',
            'access_token' => 'token-abc',
            'token_expires_at' => now()->addDay(),
            'connected_at' => now(),
        ]);
    }

    private function fakeFyers(array $candles, array $quoteValues): void
    {
        Http::fake([
            'https://api-t1.fyers.in/data/history*' => Http::response([
                's' => 'ok',
                'code' => 200,
                'candles' => $candles,
            ]),
            'https://api-t1.fyers.in/data/quotes*' => Http::response([
                's' => 'ok',
                'code' => 200,
                'd' => [[
                    'n' => 'NSE:INFY-EQ',
                    's' => 'ok',
                    'v' => $quoteValues,
                ]],
            ]),
        ]);
    }

    public function test_first_chart_load_backfills_fyers_symbol_and_returns_candles(): void
    {
        $symbol = $this->fyersSymbol();
        $this->connectFyers();

        $now = CarbonImmutable::now('UTC')->startOfMinute();
        $this->travelTo($now->addSeconds(20));
        $first = $now->subMinutes(10);
        $last = $now->subMinutes(9);

        $this->fakeFyers([
            [$first->getTimestamp(), 1500.0, 1505.0, 1495.0, 1502.0, 1000],
            [$last->getTimestamp(), 1502.0, 1508.0, 1500.0, 1506.0, 1200],
        ], [
            'bid' => 1505.5,
            'ask' => 1506.0,
            'lp' => 1506.0,
            'tt' => $now->getTimestamp(),
        ]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 20,
        ]));

        $response->assertOk()
            ->assertJsonPath('instrument.source', 'fyers')
            ->assertJsonPath('has_more', true);

        $this->assertCount(2, $response->json('candles'));
        $this->assertEqualsWithDelta(1506.0, $response->json('candles.1.close'), 0.0001);
        $this->assertEqualsWithDelta(1505.5, $response->json('quote.bid'), 0.0001);

        $this->assertSame(2, MarketCandle::where('symbol_id', $symbol->id)->where('timeframe', '1m')->count());
        $this->assertSame('fyers', MarketQuote::where('symbol_id', $symbol->id)->firstOrFail()->source);
        $this->assertDatabaseHas('data_sync_runs', [
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'type' => 'backfill',
            'status' => 'completed',
        ]);

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api-t1.fyers.in/data/history')
            && $request['symbol'] === 'NSE:INFY-EQ'
            && $request['resolution'] === '1');
    }

    public function test_live_endpoint_polls_fyers_and_returns_running_candle_and_quote(): void
    {
        $symbol = $this->fyersSymbol();
        $this->connectFyers();

        $now = CarbonImmutable::now('UTC')->startOfMinute();
        $this->travelTo($now->addSeconds(25));

        $this->fakeFyers([
            [$now->getTimestamp(), 1610.0, 1625.0, 1608.0, 1620.0, 5000],
        ], [
            'bid' => 1619.8,
            'ask' => 1620.4,
            'lp' => 1620.2,
            'tt' => $now->getTimestamp(),
        ]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.live', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 2,
        ]));

        $response->assertOk()
            ->assertJsonPath('instrument.source', 'fyers')
            ->assertJsonPath('has_more', true);

        $this->assertCount(1, $response->json('candles'));
        $this->assertEqualsWithDelta(1620.0, $response->json('candles.0.close'), 0.0001);
        $this->assertEqualsWithDelta(1619.8, $response->json('quote.bid'), 0.0001);
        $this->assertEqualsWithDelta(1620.4, $response->json('quote.ask'), 0.0001);

        $this->assertDatabaseHas('market_candles', [
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'origin' => 'live',
        ]);
        $this->assertSame('fyers', MarketQuote::where('symbol_id', $symbol->id)->firstOrFail()->source);

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api-t1.fyers.in/data/quotes')
            && $request['symbols'] === 'NSE:INFY-EQ');
    }

    public function test_daily_chart_backfills_deep_native_history(): void
    {
        $symbol = $this->fyersSymbol();
        $this->connectFyers();

        $now = CarbonImmutable::now('UTC')->startOfDay();
        $this->travelTo($now->addHours(6));

        $rows = [];

        for ($i = 4; $i >= 0; $i--) {
            $rows[] = [$now->subDays($i)->getTimestamp(), 100 + $i, 105 + $i, 95 + $i, 102 + $i, 1000 + $i];
        }

        Http::fake([
            'https://api-t1.fyers.in/data/history*' => Http::response(['s' => 'ok', 'code' => 200, 'candles' => $rows]),
            'https://api-t1.fyers.in/data/quotes*' => Http::response([
                's' => 'ok',
                'code' => 200,
                'd' => [['n' => 'NSE:INFY-EQ', 's' => 'ok', 'v' => ['bid' => 102, 'ask' => 102.5, 'lp' => 102.2, 'tt' => $now->getTimestamp()]]],
            ]),
        ]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1D',
            'limit' => 2,
        ]));

        $response->assertOk()
            ->assertJsonPath('timeframe', '1D')
            ->assertJsonPath('has_more', true);

        $this->assertCount(2, $response->json('candles'));
        $this->assertSame(5, MarketCandle::where('symbol_id', $symbol->id)->where('timeframe', '1D')->count());
        $this->assertSame(0, MarketCandle::where('symbol_id', $symbol->id)->where('timeframe', '1m')->count());

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api-t1.fyers.in/data/history')
            && $request['resolution'] === '1D');
    }

    public function test_lazy_older_history_backfills_previous_chunk_from_provider(): void
    {
        $symbol = $this->fyersSymbol();
        $this->connectFyers();

        $now = CarbonImmutable::now('UTC')->startOfMinute();
        $this->travelTo($now->addSeconds(20));
        $olderTime = $now->subMinutes(10);

        MarketCandle::create([
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'time' => $now->format('Y-m-d H:i:s'),
            'open' => 1500,
            'high' => 1501,
            'low' => 1499,
            'close' => 1500.5,
            'real_volume' => 100,
            'bid_ask_source' => BidAskSource::None,
            'origin' => 'backfill',
            'is_final' => true,
        ]);

        Http::fake([
            'https://api-t1.fyers.in/data/history*' => Http::response([
                's' => 'ok',
                'code' => 200,
                'candles' => [
                    [$olderTime->getTimestamp(), 1490.0, 1495.0, 1488.0, 1494.0, 500],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 10,
            'before' => $now->getTimestamp(),
        ]));

        $response->assertOk()->assertJsonPath('has_more', true);
        $this->assertCount(1, $response->json('candles'));
        $this->assertSame($olderTime->getTimestamp(), $response->json('candles.0.time'));
        $this->assertDatabaseHas('market_candles', [
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'time' => $olderTime->format('Y-m-d H:i:s'),
        ]);

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api-t1.fyers.in/data/history')
            && $request['resolution'] === '1');
    }

    public function test_lazy_daily_history_fetches_older_provider_years(): void
    {
        $symbol = $this->fyersSymbol();
        $this->connectFyers();

        $now = CarbonImmutable::now('UTC')->startOfDay();
        $this->travelTo($now->addHours(6));
        $olderDay = $now->subDay();

        MarketCandle::create([
            'symbol_id' => $symbol->id,
            'timeframe' => '1D',
            'time' => $now->format('Y-m-d H:i:s'),
            'open' => 100,
            'high' => 105,
            'low' => 95,
            'close' => 102,
            'real_volume' => 1000,
            'bid_ask_source' => BidAskSource::None,
            'origin' => 'backfill',
            'is_final' => true,
        ]);

        Http::fake([
            'https://api-t1.fyers.in/data/history*' => Http::response([
                's' => 'ok',
                'code' => 200,
                'candles' => [
                    [$olderDay->getTimestamp(), 90.0, 95.0, 88.0, 94.0, 900],
                ],
            ]),
        ]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1D',
            'limit' => 2,
            'before' => $now->getTimestamp(),
        ]));

        $response->assertOk()->assertJsonPath('has_more', true);
        $this->assertCount(1, $response->json('candles'));
        $this->assertSame($olderDay->getTimestamp(), $response->json('candles.0.time'));
        $this->assertDatabaseHas('market_candles', [
            'symbol_id' => $symbol->id,
            'timeframe' => '1D',
            'time' => $olderDay->format('Y-m-d H:i:s'),
        ]);

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api-t1.fyers.in/data/history')
            && $request['resolution'] === '1D');
    }

    public function test_chart_stays_healthy_when_fyers_is_not_connected(): void
    {
        $symbol = $this->fyersSymbol();
        Http::fake();

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 20,
        ]));

        $response->assertOk()
            ->assertJsonPath('instrument.source', 'fyers')
            ->assertJsonPath('candles', []);

        Http::assertNothingSent();
    }

    public function test_live_poll_after_market_close_skips_redundant_catch_up_requests(): void
    {
        $symbol = $this->fyersSymbol();
        $this->connectFyers();

        $now = CarbonImmutable::now('UTC')->startOfMinute();
        $this->travelTo($now->addSeconds(20));

        MarketCandle::create([
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'time' => $now->subHours(2)->format('Y-m-d H:i:s'),
            'open' => 1500,
            'high' => 1501,
            'low' => 1499,
            'close' => 1500.5,
            'real_volume' => 100,
            'bid_ask_source' => BidAskSource::None,
            'origin' => 'backfill',
            'is_final' => true,
        ]);

        // Market closed: Fyers returns no candles in the rolling poll window, only a last quote.
        $this->fakeFyers([], [
            'bid' => 1505.5,
            'ask' => 1506.0,
            'lp' => 1506.0,
            'tt' => $now->getTimestamp(),
        ]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.live', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 2,
        ]));

        $response->assertOk();

        // Only the rolling poll history request + quote request — no wasted catch-up history call.
        Http::assertSentCount(2);
        $this->assertDatabaseCount('data_sync_runs', 0);
    }

    public function test_fyers_live_refresh_uses_provider_specific_cadence(): void
    {
        $symbol = $this->fyersSymbol();
        $this->connectFyers();

        config()->set('market.on_demand.live_refresh_seconds', 4);
        config()->set('market.providers.fyers.live_refresh_seconds', 8);

        $now = CarbonImmutable::now('UTC')->startOfMinute();
        $this->travelTo($now->addSeconds(25));

        $this->fakeFyers([
            [$now->getTimestamp(), 1610.0, 1625.0, 1608.0, 1620.0, 5000],
        ], [
            'bid' => 1619.8,
            'ask' => 1620.4,
            'lp' => 1620.2,
            'tt' => $now->getTimestamp(),
        ]);

        $service = app(MarketOnDemandService::class);

        $service->refreshLive($symbol, '1m');
        Http::assertSentCount(2);

        // 5s later: still inside Fyers' 8s window (would pass with the global 4s default).
        $this->travel(5)->seconds();
        $service->refreshLive($symbol, '1m');
        Http::assertSentCount(2);

        // 9s after the first refresh: cadence elapsed → next poll runs.
        $this->travel(4)->seconds();
        $service->refreshLive($symbol, '1m');
        Http::assertSentCount(4);
    }

    public function test_after_pagination_refills_newer_candles_from_local_history(): void
    {
        $symbol = $this->fyersSymbol();
        Http::fake();

        $base = CarbonImmutable::now('UTC')->startOfMinute()->subMinutes(30);

        for ($i = 0; $i < 8; $i++) {
            $time = $base->addMinutes($i);

            MarketCandle::create([
                'symbol_id' => $symbol->id,
                'timeframe' => '1m',
                'time' => $time->format('Y-m-d H:i:s'),
                'open' => 100 + $i,
                'high' => 102 + $i,
                'low' => 99 + $i,
                'close' => 101 + $i,
                'real_volume' => 1000 + $i,
                'bid_ask_source' => BidAskSource::None,
                'origin' => 'backfill',
                'is_final' => true,
            ]);
        }

        $first = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 3,
            'after' => $base->addMinutes(2)->getTimestamp(),
        ]));

        $first->assertOk()
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('has_more_newer', true)
            ->assertJsonCount(3, 'candles');

        $this->assertSame([
            $base->addMinutes(3)->getTimestamp(),
            $base->addMinutes(4)->getTimestamp(),
            $base->addMinutes(5)->getTimestamp(),
        ], array_column($first->json('candles'), 'time'));

        $second = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$symbol->id,
            'timeframe' => '1m',
            'limit' => 3,
            'after' => $base->addMinutes(5)->getTimestamp(),
        ]));

        $second->assertOk()
            ->assertJsonPath('has_more_newer', false)
            ->assertJsonCount(2, 'candles');

        $this->assertSame([
            $base->addMinutes(6)->getTimestamp(),
            $base->addMinutes(7)->getTimestamp(),
        ], array_column($second->json('candles'), 'time'));

        Http::assertNothingSent();
    }
}
