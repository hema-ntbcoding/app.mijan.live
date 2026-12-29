<?php

namespace Tests\Feature\Chart;

use App\Enums\MarketType;
use App\Models\DataSource;
use App\Models\MarketCandle;
use App\Models\MarketConnection;
use App\Models\Symbol;
use App\Models\User;
use App\Services\MarketData\BackfillService;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use App\Services\MarketData\FyersConnectionService;
use App\Services\MarketData\FyersSymbolSyncService;
use App\Services\MarketData\Providers\FyersProvider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FyersIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);

        config()->set('market.providers.fyers', [
            'driver' => FyersProvider::class,
            'base_url' => 'https://api-t1.fyers.in',
            'client_id' => 'TESTAPP-100',
            'secret_key' => 'test-secret-key',
            'redirect_uri' => 'https://trade.fyers.in/api-login/redirect-uri/index.html',
            'timeout' => 5,
            'retries' => 1,
            'segments' => [
                'NSE_CM' => 'https://public.fyers.in/sym_details/NSE_CM_sym_master.json',
                'NSE_FO' => 'https://public.fyers.in/sym_details/NSE_FO_sym_master.json',
            ],
        ]);
    }

    public function test_admin_fyers_page_is_admin_only(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->get(route('admin.integrations.fyers'))->assertRedirect();
        $this->actingAs($trader)->get(route('admin.integrations.fyers'))->assertRedirect();

        $this->actingAs($this->admin)
            ->get(route('admin.integrations.fyers'))
            ->assertOk()
            ->assertSee('Fyers Integration')
            ->assertSee('Generate Fyers login link')
            ->assertSee('Connect Fyers');
    }

    public function test_connection_service_generates_login_url_and_exchanges_auth_code(): void
    {
        Http::fake([
            'https://api-t1.fyers.in/api/v3/validate-authcode' => Http::response([
                's' => 'ok',
                'code' => 200,
                'access_token' => 'fyers-access-token',
                'refresh_token' => 'fyers-refresh-token',
            ]),
        ]);

        $service = app(FyersConnectionService::class);
        $auth = $service->authUrl();

        $this->assertStringContainsString('https://api-t1.fyers.in/api/v3/generate-authcode?', $auth['url']);
        $this->assertStringContainsString('client_id=TESTAPP-100', $auth['url']);
        $this->assertStringContainsString('response_type=code', $auth['url']);
        $this->assertNotEmpty($auth['state']);

        $result = $service->connectWithAuthCode('https://trade.fyers.in/api-login/redirect-uri/index.html?auth_code=auth-code-123&state='.$auth['state']);

        $this->assertTrue($result['connected']);

        $connection = MarketConnection::where('provider', 'fyers')->firstOrFail();
        $this->assertSame('fyers-access-token', $connection->access_token);
        $this->assertSame('fyers-refresh-token', $connection->refresh_token);
        $this->assertTrue($connection->token_expires_at->isFuture());
        $this->assertSame('fyers-access-token', $service->accessToken());

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api-t1.fyers.in/api/v3/validate-authcode'
                && $request['grant_type'] === 'authorization_code'
                && $request['appIdHash'] === hash('sha256', 'TESTAPP-100:test-secret-key')
                && $request['code'] === 'auth-code-123';
        });
    }

    public function test_connection_rejects_invalid_auth_code_and_state(): void
    {
        Http::fake([
            'https://api-t1.fyers.in/api/v3/validate-authcode' => Http::response(['s' => 'error', 'code' => -16, 'message' => 'Invalid auth code'], 200),
        ]);

        $service = app(FyersConnectionService::class);

        $this->expectException(MarketDataRequestException::class);
        $this->expectExceptionMessage('Invalid auth code');

        $service->connectWithAuthCode('raw-code');
    }

    public function test_fyers_provider_fetches_candles_and_quote_with_auth_header(): void
    {
        $source = DataSource::create(['code' => 'fyers', 'name' => 'Fyers', 'type' => 'broker', 'is_active' => true]);
        $symbol = Symbol::create([
            'data_source_id' => $source->id,
            'code' => 'NSE:SBIN-EQ',
            'provider_symbol' => 'NSE:SBIN-EQ',
            'name' => 'State Bank of India',
            'market_type' => MarketType::Equity,
            'digits' => 2,
            'point' => 0.01,
            'is_active' => true,
        ]);

        MarketConnection::create([
            'provider' => 'fyers',
            'access_token' => 'token-abc',
            'token_expires_at' => now()->addDay(),
            'connected_at' => now(),
        ]);

        Http::fake([
            'https://api-t1.fyers.in/data/history*' => Http::response([
                's' => 'ok',
                'code' => 200,
                'candles' => [
                    [1766610000, 100.0, 102.0, 99.5, 101.5, 10000],
                    [1766610060, 101.5, 103.0, 101.0, 102.5, 12000],
                ],
            ]),
            'https://api-t1.fyers.in/data/quotes*' => Http::response([
                's' => 'ok',
                'code' => 200,
                'd' => [[
                    'n' => 'NSE:SBIN-EQ',
                    's' => 'ok',
                    'v' => ['bid' => 101.9, 'ask' => 102.1, 'lp' => 102.0, 'tt' => 1766610060],
                ]],
            ]),
        ]);

        $provider = new FyersProvider(config('market.providers.fyers'), app(FyersConnectionService::class));
        $from = CarbonImmutable::createFromTimestamp(1766610000, 'UTC');
        $to = CarbonImmutable::createFromTimestamp(1766610100, 'UTC');

        $candles = $provider->fetchCandles($symbol, '1m', $from, $to);

        $this->assertCount(2, $candles);
        $this->assertSame(101.5, $candles->first()->close);
        $this->assertSame(12000.0, $candles->last()->realVolume);

        $quote = $provider->fetchQuote($symbol);

        $this->assertNotNull($quote);
        $this->assertSame(101.9, $quote->bid);
        $this->assertSame(102.1, $quote->ask);

        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://api-t1.fyers.in/data/history')
                && $request->hasHeader('Authorization', 'TESTAPP-100:token-abc')
                && $request['symbol'] === 'NSE:SBIN-EQ'
                && $request['resolution'] === '1';
        });
    }

    public function test_backfill_writes_fyers_candles_to_market_candles(): void
    {
        $source = DataSource::create(['code' => 'fyers', 'name' => 'Fyers', 'type' => 'broker', 'is_active' => true]);
        $symbol = Symbol::create([
            'data_source_id' => $source->id,
            'code' => 'NSE:SBIN-EQ',
            'provider_symbol' => 'NSE:SBIN-EQ',
            'name' => 'State Bank of India',
            'market_type' => MarketType::Equity,
            'digits' => 2,
            'point' => 0.01,
            'is_active' => true,
        ]);

        MarketConnection::create([
            'provider' => 'fyers',
            'access_token' => 'token-abc',
            'token_expires_at' => now()->addDay(),
        ]);

        Http::fake([
            'https://api-t1.fyers.in/data/history*' => Http::response([
                's' => 'ok',
                'code' => 200,
                'candles' => [
                    [1766610000, 100.0, 102.0, 99.5, 101.5, 10000],
                    [1766610060, 101.5, 103.0, 101.0, 102.5, 12000],
                ],
            ]),
        ]);

        $from = CarbonImmutable::createFromTimestamp(1766610000, 'UTC');
        $to = CarbonImmutable::createFromTimestamp(1766610100, 'UTC');

        $run = app(BackfillService::class)->start($symbol, '1m', $from, $to);

        $this->assertSame('completed', $run->status->value);
        $this->assertSame(2, MarketCandle::where('symbol_id', $symbol->id)->where('timeframe', '1m')->count());
    }

    public function test_symbol_master_sync_imports_active_fyers_symbols(): void
    {
        Http::fake([
            'https://public.fyers.in/sym_details/NSE_CM_sym_master.json' => Http::response([
                'NSE:SBIN-EQ' => [
                    'fyToken' => '10100000003045',
                    'exSymbol' => 'SBIN',
                    'exSymName' => 'STATE BANK OF INDIA',
                    'symTicker' => 'NSE:SBIN-EQ',
                    'symDetails' => 'State Bank of India',
                    'tradeStatus' => 1,
                    'tickSize' => 0.05,
                    'minLotSize' => 1,
                    'currencyCode' => 'INR',
                ],
                'NSE:NIFTY50-INDEX' => [
                    'fyToken' => '101000000012345',
                    'exSymbol' => 'NIFTY50',
                    'exSymName' => 'NIFTY 50',
                    'symTicker' => 'NSE:NIFTY50-INDEX',
                    'symDetails' => 'Nifty 50 Index',
                    'tradeStatus' => 1,
                    'tickSize' => 0.05,
                    'minLotSize' => 1,
                    'currencyCode' => 'INR',
                ],
                'NSE:INACTIVE-EQ' => [
                    'symTicker' => 'NSE:INACTIVE-EQ',
                    'tradeStatus' => 0,
                    'tickSize' => 0.01,
                ],
            ]),
        ]);

        $results = app(FyersSymbolSyncService::class)->sync(['NSE_CM']);

        $this->assertSame(2, $results['NSE_CM']['count']);
        $this->assertSame(1, $results['NSE_CM']['skipped']);

        $this->assertDatabaseHas('symbols', [
            'code' => 'NSE:SBIN-EQ',
            'provider_symbol' => 'NSE:SBIN-EQ',
            'market_type' => 'equity',
            'digits' => 2,
            'quote_currency' => 'INR',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('symbols', [
            'code' => 'NSE:NIFTY50-INDEX',
            'market_type' => 'index',
        ]);
        $this->assertDatabaseMissing('symbols', ['code' => 'NSE:INACTIVE-EQ']);
        $this->assertDatabaseHas('data_sources', ['code' => 'fyers', 'is_active' => true]);
    }

    public function test_symbol_master_sync_classifies_options_and_futures(): void
    {
        Http::fake([
            'https://public.fyers.in/sym_details/NSE_FO_sym_master.json' => Http::response([
                'NSE:NIFTY26DEC25200CE' => [
                    'symTicker' => 'NSE:NIFTY26DEC25200CE',
                    'symDetails' => 'NIFTY 25200 CE',
                    'tradeStatus' => 1,
                    'tickSize' => 0.05,
                    'minLotSize' => 75,
                    'currencyCode' => 'INR',
                ],
                'NSE:NIFTY26DECFUT' => [
                    'symTicker' => 'NSE:NIFTY26DECFUT',
                    'symDetails' => 'NIFTY FUT',
                    'tradeStatus' => 1,
                    'tickSize' => 0.05,
                    'minLotSize' => 75,
                    'currencyCode' => 'INR',
                ],
            ]),
        ]);

        $results = app(FyersSymbolSyncService::class)->sync(['NSE_FO']);

        $this->assertSame(2, $results['NSE_FO']['count']);
        $this->assertDatabaseHas('symbols', ['code' => 'NSE:NIFTY26DEC25200CE', 'market_type' => 'options']);
        $this->assertDatabaseHas('symbols', ['code' => 'NSE:NIFTY26DECFUT', 'market_type' => 'futures']);
    }

    private function fyersEquitySymbol(): Symbol
    {
        $source = DataSource::create(['code' => 'fyers', 'name' => 'Fyers', 'type' => 'broker', 'is_active' => true]);

        return Symbol::create([
            'data_source_id' => $source->id,
            'code' => 'NSE:SBIN-EQ',
            'provider_symbol' => 'NSE:SBIN-EQ',
            'name' => 'State Bank of India',
            'market_type' => MarketType::Equity,
            'digits' => 2,
            'point' => 0.01,
            'is_active' => true,
        ]);
    }

    private function connectValidFyers(): void
    {
        MarketConnection::create([
            'provider' => 'fyers',
            'access_token' => 'token-abc',
            'token_expires_at' => now()->addDay(),
            'connected_at' => now(),
        ]);
    }

    public function test_per_minute_rate_limit_starts_cooldown_records_timestamp_and_success_clears_it(): void
    {
        Cache::flush();
        $symbol = $this->fyersEquitySymbol();
        $this->connectValidFyers();

        $limitMessage = "You've reached the Standard plan limit of 50 requests/minute. Upgrade to FYERS Prime for higher API limits.";

        Http::fake([
            'https://api-t1.fyers.in/data/history*' => Http::sequence()
                ->push(['s' => 'error', 'code' => 429, 'message' => $limitMessage], 200)
                ->push(['s' => 'ok', 'code' => 200, 'candles' => []], 200),
        ]);

        $provider = new FyersProvider(config('market.providers.fyers'), app(FyersConnectionService::class));
        $from = CarbonImmutable::now('UTC')->subMinutes(5);
        $to = CarbonImmutable::now('UTC');

        try {
            $provider->fetchCandles($symbol, '1m', $from, $to);
            $this->fail('Expected a Fyers rate-limit exception.');
        } catch (MarketDataRequestException $e) {
            $this->assertStringContainsString('rate limit', strtolower($e->getMessage()));
        }

        // Per-minute / plan limits must NOT be retried in a tight loop.
        Http::assertSentCount(1);

        $connection = MarketConnection::where('provider', 'fyers')->firstOrFail();
        $this->assertSame($limitMessage, $connection->last_error);
        $this->assertNotNull($connection->last_error_at);

        // Further calls inside the cooldown are skipped locally without touching Fyers.
        try {
            $provider->fetchCandles($symbol, '1m', $from, $to);
            $this->fail('Expected the cooldown to skip the Fyers request.');
        } catch (MarketDataRequestException $e) {
            $this->assertStringContainsString('cooldown', strtolower($e->getMessage()));
        }

        Http::assertSentCount(1);

        // After the cooldown a successful response clears the stale error + timestamp.
        $this->travel(61)->seconds();

        $provider->fetchCandles($symbol, '1m', $from, $to);

        $connection->refresh();
        $this->assertNull($connection->last_error);
        $this->assertNull($connection->last_error_at);
        Http::assertSentCount(2);
    }

    public function test_fyers_request_budget_blocks_calls_beyond_the_local_minute_cap(): void
    {
        Cache::flush();
        $symbol = $this->fyersEquitySymbol();
        $this->connectValidFyers();
        config()->set('market.providers.fyers.max_requests_per_minute', 2);

        Http::fake([
            'https://api-t1.fyers.in/data/history*' => Http::response(['s' => 'ok', 'code' => 200, 'candles' => []], 200),
        ]);

        $provider = new FyersProvider(config('market.providers.fyers'), app(FyersConnectionService::class));
        $from = CarbonImmutable::now('UTC')->subMinutes(5);
        $to = CarbonImmutable::now('UTC');

        $provider->fetchCandles($symbol, '1m', $from, $to);
        $provider->fetchCandles($symbol, '1m', $from, $to);

        try {
            $provider->fetchCandles($symbol, '1m', $from, $to);
            $this->fail('Expected the local request budget to block the third call.');
        } catch (MarketDataRequestException $e) {
            $this->assertStringContainsString('budget reached', strtolower($e->getMessage()));
        }

        Http::assertSentCount(2);
        // A local budget skip is not a Fyers API error and must not pollute the connection card.
        $this->assertNull(MarketConnection::where('provider', 'fyers')->firstOrFail()->last_error);
    }

    public function test_fyers_connection_status_exposes_last_error_timestamp_and_reconnect_clears_it(): void
    {
        MarketConnection::create([
            'provider' => 'fyers',
            'access_token' => 'old-token',
            'token_expires_at' => now()->subHour(),
            'connected_at' => now()->subDay(),
            'last_error' => '50 requests/minute limit',
            'last_error_at' => now()->subHours(10),
        ]);

        $status = app(FyersConnectionService::class)->status();
        $this->assertTrue($status['expired']);
        $this->assertSame('50 requests/minute limit', $status['last_error']);
        $this->assertNotNull($status['last_error_at']);

        $this->actingAs($this->admin)
            ->get(route('admin.integrations.fyers'))
            ->assertOk()
            ->assertSee('Last Fyers API error')
            ->assertSee('IST');

        Http::fake([
            'https://api-t1.fyers.in/api/v3/validate-authcode' => Http::response([
                's' => 'ok',
                'code' => 200,
                'access_token' => 'fresh-token',
            ]),
        ]);

        app(FyersConnectionService::class)->connectWithAuthCode('fresh-auth-code');

        $connection = MarketConnection::where('provider', 'fyers')->firstOrFail();
        $this->assertSame('fresh-token', $connection->access_token);
        $this->assertNull($connection->last_error);
        $this->assertNull($connection->last_error_at);
        $this->assertFalse(app(FyersConnectionService::class)->status()['expired']);
    }

    public function test_callback_route_exchanges_code_with_valid_state(): void
    {
        Http::fake([
            'https://api-t1.fyers.in/api/v3/validate-authcode' => Http::response([
                's' => 'ok',
                'code' => 200,
                'access_token' => 'callback-token',
            ]),
        ]);

        $auth = app(FyersConnectionService::class)->authUrl();

        $this->actingAs($this->admin)
            ->get('/integrations/fyers/callback?auth_code=callback-code&state='.$auth['state'])
            ->assertRedirect(route('admin.integrations.fyers'));

        $this->assertSame('callback-token', app(FyersConnectionService::class)->accessToken());

        $this->actingAs($this->admin)
            ->get('/integrations/fyers/callback?auth_code=bad&state=invalid-state')
            ->assertRedirect(route('admin.integrations.fyers'))
            ->assertSessionHas('fyers_error');
    }
}
