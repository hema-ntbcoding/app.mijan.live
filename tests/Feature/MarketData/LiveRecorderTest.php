<?php

namespace Tests\Feature\MarketData;

use App\Enums\BidAskSource;
use App\Enums\SyncStatus;
use App\Enums\SyncType;
use App\Models\DataSyncRun;
use App\Models\MarketCandle;
use App\Models\MarketQuote;
use App\Models\Symbol;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\DTO\QuoteData;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use App\Services\MarketData\LiveRecorder;
use App\Services\MarketData\MarketDataManager;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MarketData\FakeMarketDataProvider;
use Tests\TestCase;

class LiveRecorderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);

        config()->set('market.providers.binance.driver', FakeMarketDataProvider::class);
        // Keep the suite hermetic: Exness is wired to a real local bridge in production, tests treat it as unconfigured.
        config()->set('market.providers.exness.driver', null);
        app(MarketDataManager::class)->forget();
        FakeMarketDataProvider::reset();
    }

    protected function tearDown(): void
    {
        FakeMarketDataProvider::reset();

        parent::tearDown();
    }

    private function btc(): Symbol
    {
        return Symbol::with('source')->where('code', 'BTCUSDT')->firstOrFail();
    }

    private function recorder(): LiveRecorder
    {
        return app(LiveRecorder::class);
    }

    private function minute(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfMinute();
    }

    /**
     * Build a candle timeline starting at $start (one candle per minute).
     *
     * @param  array<int, array{open?: float, close?: float, volume?: float, isFinal?: bool}>  $specs
     * @return array<int, CandleData>
     */
    private function timeline(CarbonImmutable $start, array $specs): array
    {
        return collect(array_values($specs))->map(function (array $spec, int $i) use ($start) {
            $open = $spec['open'] ?? (100.0 + $i);
            $close = $spec['close'] ?? $open + 0.25;

            return new CandleData(
                time: $start->addMinutes($i),
                open: $open,
                high: max($open, $close) + 0.5,
                low: min($open, $close) - 0.5,
                close: $close,
                realVolume: $spec['volume'] ?? 10.0 + $i,
                tradesCount: 100 + $i,
                bidAskSource: BidAskSource::None,
                isFinal: $spec['isFinal'] ?? true,
                extra: ['quote_volume' => '1.0'],
            );
        })->all();
    }

    public function test_poll_stores_live_candles_and_latest_bid_ask_quote(): void
    {
        $t = $this->minute();

        FakeMarketDataProvider::serve($this->timeline($t->subMinutes(2), [
            ['isFinal' => true],
            ['isFinal' => true],
            ['isFinal' => false],
        ]));
        FakeMarketDataProvider::$quote = new QuoteData('BTCUSDT', 47159.30, 47160.10, $t, [
            'bid_qty' => '1.25',
            'ask_qty' => '0.80',
        ]);

        $result = $this->recorder()->poll($this->btc(), '1m');

        $this->assertTrue($result['ok']);
        $this->assertSame(3, $result['candles']);
        $this->assertTrue($result['quote']);
        $this->assertNull($result['error']);

        $rows = MarketCandle::orderBy('time')->get();
        $this->assertCount(3, $rows);
        $this->assertTrue($rows[0]->is_final);
        $this->assertTrue($rows[1]->is_final);
        $this->assertFalse($rows[2]->is_final);
        $this->assertSame('live', $rows[0]->origin);
        $this->assertSame('live', $rows[2]->origin);

        $quote = MarketQuote::firstOrFail();
        $this->assertSame($this->btc()->id, $quote->symbol_id);
        $this->assertSame('47159.30000000', $quote->bid);
        $this->assertSame('47160.10000000', $quote->ask);
        $this->assertSame('0.80000000', $quote->spread);
        $this->assertSame('1.25000000', $quote->bid_qty);
        $this->assertSame('0.80000000', $quote->ask_qty);
        $this->assertSame('binance', $quote->source);
        $this->assertSame($t->format('Y-m-d H:i:s'), $quote->quoted_at->format('Y-m-d H:i:s'));
        $this->assertSame($quote->id, $this->btc()->quote()->firstOrFail()->id);
    }

    public function test_next_poll_finalises_the_running_candle_and_opens_the_next_one(): void
    {
        // Anchor "now" inside minute t+1 so both t (closed) and t+1 (running) are valid at poll time
        $t = $this->minute()->subMinute();
        $symbol = $this->btc();

        // Poll 1: t-1 closed, t still running
        FakeMarketDataProvider::serve($this->timeline($t->subMinute(), [
            ['isFinal' => true],
            ['open' => 101.0, 'close' => 101.25, 'isFinal' => false],
        ]));
        $this->recorder()->poll($symbol, '1m');

        $running = MarketCandle::forSymbol($symbol->id, '1m')->where('time', $t->format('Y-m-d H:i:s'))->firstOrFail();
        $this->assertFalse($running->is_final);
        $this->assertSame('101.25000000', $running->close);

        // Poll 2: t closed at 105.5, t+1 is the new running candle
        FakeMarketDataProvider::serve($this->timeline($t, [
            ['open' => 101.0, 'close' => 105.5, 'isFinal' => true],
            ['open' => 105.5, 'close' => 106.0, 'isFinal' => false],
        ]));
        $second = $this->recorder()->poll($symbol, '1m');

        $this->assertTrue($second['ok']);

        $closed = MarketCandle::forSymbol($symbol->id, '1m')->where('time', $t->format('Y-m-d H:i:s'))->firstOrFail();
        $this->assertTrue($closed->is_final);
        $this->assertSame('105.50000000', $closed->close);

        $next = MarketCandle::forSymbol($symbol->id, '1m')->where('time', $t->addMinute()->format('Y-m-d H:i:s'))->firstOrFail();
        $this->assertFalse($next->is_final);
        $this->assertSame('106.00000000', $next->close);
        $this->assertSame(3, MarketCandle::count());
    }

    public function test_poll_returns_error_result_without_throwing(): void
    {
        FakeMarketDataProvider::$exception = new MarketDataRequestException('Binance request failed: timeout');

        $result = $this->recorder()->poll($this->btc(), '1m');

        $this->assertFalse($result['ok']);
        $this->assertSame(0, $result['candles']);
        $this->assertFalse($result['quote']);
        $this->assertStringContainsString('timeout', (string) $result['error']);
        $this->assertSame(0, MarketCandle::count());
        $this->assertSame(0, MarketQuote::count());
    }

    public function test_catch_up_resumes_from_the_last_final_candle_as_an_incremental_run(): void
    {
        $t = $this->minute();
        $symbol = $this->btc();

        MarketCandle::create([
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'time' => $t->subMinutes(10),
            'open' => 1, 'high' => 1, 'low' => 1, 'close' => 1,
            'origin' => 'backfill',
            'is_final' => true,
        ]);

        FakeMarketDataProvider::serve($this->timeline($t->subMinutes(9), [
            ['isFinal' => true],
            ['isFinal' => true],
            ['isFinal' => true],
        ]));

        $run = $this->recorder()->catchUp($symbol, '1m');

        $this->assertNotNull($run);
        $this->assertSame(SyncType::Incremental, $run->type);
        $this->assertSame(SyncStatus::Completed, $run->status);
        $this->assertSame(3, $run->rows_imported);
        $this->assertSame(
            $t->subMinutes(10)->addSecond()->format('Y-m-d H:i:s'),
            FakeMarketDataProvider::$calls[0]['from']->format('Y-m-d H:i:s')
        );
        $this->assertSame(4, MarketCandle::count());
        $this->assertSame(['backfill', 'incremental', 'incremental', 'incremental'], MarketCandle::orderBy('time')->pluck('origin')->all());
    }

    public function test_catch_up_cold_start_uses_the_bounded_lookback_window(): void
    {
        FakeMarketDataProvider::serve([]);

        $run = $this->recorder()->catchUp($this->btc(), '1m');

        $this->assertNotNull($run);
        $this->assertSame(SyncType::Incremental, $run->type);
        $this->assertSame(SyncStatus::Completed, $run->status);
        $this->assertSame(0, $run->rows_imported);

        $expectedFrom = CarbonImmutable::now('UTC')->subMinutes(60);
        $this->assertLessThanOrEqual(5, abs($run->range_from->diffInSeconds($expectedFrom)));
    }

    public function test_poll_automatically_catches_up_a_gap_after_provider_recovery(): void
    {
        $t = $this->minute();
        $symbol = $this->btc();

        MarketCandle::create([
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'time' => $t->subMinutes(30),
            'open' => 1, 'high' => 1, 'low' => 1, 'close' => 1,
            'origin' => 'backfill',
            'is_final' => true,
        ]);

        $specs = [];

        for ($i = 0; $i < 30; $i++) {
            $specs[] = ['isFinal' => $i < 29];
        }

        FakeMarketDataProvider::serve($this->timeline($t->subMinutes(29), $specs));

        $result = $this->recorder()->poll($symbol, '1m');

        $this->assertTrue($result['ok']);
        $this->assertSame(30, $result['catch_up_rows']);
        $this->assertNull($result['catch_up_error']);

        $times = MarketCandle::forSymbol($symbol->id, '1m')->orderBy('time')->pluck('time')->all();
        $this->assertCount(31, $times);

        foreach ($times as $index => $time) {
            if ($index > 0) {
                $this->assertSame(60, strtotime($time.' UTC') - strtotime($times[$index - 1].' UTC'), 'Recovered minute series must stay contiguous');
            }
        }
    }

    public function test_collect_command_once_records_all_configured_symbols(): void
    {
        $t = $this->minute();

        FakeMarketDataProvider::serve($this->timeline($t->subMinutes(2), [
            ['isFinal' => true],
            ['isFinal' => true],
            ['isFinal' => false],
        ]));
        FakeMarketDataProvider::$quote = new QuoteData('ANY', 10.0, 10.5, $t, ['bid_qty' => '1', 'ask_qty' => '2']);

        $this->artisan('market:collect', ['--once' => true])
            ->expectsOutputToContain('Live recorder')
            ->expectsOutputToContain('BTCUSDT OK candles:3 quote:yes')
            ->expectsOutputToContain('ETHUSDT OK candles:3 quote:yes')
            ->assertSuccessful();

        $btc = $this->btc();
        $eth = Symbol::where('code', 'ETHUSDT')->firstOrFail();
        $gold = Symbol::where('code', 'XAUUSD')->firstOrFail();

        $this->assertSame(3, MarketCandle::forSymbol($btc->id, '1m')->count());
        $this->assertSame(3, MarketCandle::forSymbol($eth->id, '1m')->count());
        $this->assertSame(0, MarketCandle::forSymbol($gold->id, '1m')->count());
        $this->assertSame(2, MarketQuote::count());
        $this->assertSame(2, DataSyncRun::where('type', SyncType::Incremental)->count());
    }

    public function test_collect_command_reports_provider_failure_and_exits_failed(): void
    {
        FakeMarketDataProvider::$exception = new MarketDataRequestException('Binance request failed: network down');

        $this->artisan('market:collect', ['BTCUSDT', '--once' => true])
            ->expectsOutputToContain('BTCUSDT FAILED')
            ->expectsOutputToContain('network down')
            ->assertFailed();
    }

    public function test_collect_command_runs_multiple_polls(): void
    {
        $t = $this->minute();

        FakeMarketDataProvider::serve($this->timeline($t->subMinute(), [
            ['isFinal' => true],
            ['isFinal' => false],
        ]));

        $this->artisan('market:collect', ['BTCUSDT', '--interval' => '0', '--max-polls' => '2'])
            ->expectsOutputToContain('poll #1')
            ->expectsOutputToContain('poll #2')
            ->assertSuccessful();

        $this->assertSame(2, MarketCandle::count());
    }

    public function test_collect_command_errors_when_no_symbols_resolve(): void
    {
        $this->artisan('market:collect', ['NOPE', '--once' => true])
            ->expectsOutputToContain('No symbols to record')
            ->assertFailed();
    }
}
