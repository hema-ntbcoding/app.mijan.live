<?php

namespace Tests\Feature\Chart;

use App\Enums\BidAskSource;
use App\Enums\MarketType;
use App\Enums\SpecialFeature;
use App\Models\ChartDataset;
use App\Models\MarketCandle;
use App\Models\MarketQuote;
use App\Models\Symbol;
use App\Models\User;
use App\Services\Chart\ChartDataService;
use App\Services\Datasets\DatasetService;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChartDataApiTest extends TestCase
{
    use RefreshDatabase;

    private User $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
        $this->trader = User::factory()->create(['role' => 'trader']);
    }

    private function btc(): Symbol
    {
        return Symbol::with('source')->where('code', 'BTCUSDT')->firstOrFail();
    }

    private function seedRecentMinutes(Symbol $symbol, int $count): CarbonImmutable
    {
        $start = CarbonImmutable::now('UTC')->startOfMinute()->subMinutes($count - 1);
        $this->seedMinutesEndingAt($symbol, $start->addMinutes($count - 1), $count);

        return $start;
    }

    private function seedMinutesEndingAt(Symbol $symbol, CarbonImmutable $end, int $count): CarbonImmutable
    {
        $start = $end->startOfMinute()->subMinutes($count - 1);

        for ($i = 0; $i < $count; $i++) {
            $open = 100 + $i;

            MarketCandle::create([
                'symbol_id' => $symbol->id,
                'timeframe' => '1m',
                'time' => $start->addMinutes($i)->format('Y-m-d H:i:s'),
                'open' => $open,
                'high' => $open + 1,
                'low' => $open - 1,
                'close' => $open + 0.5,
                'real_volume' => 10 + $i,
                'trades_count' => 5,
                'bid_ask_source' => BidAskSource::None,
                'origin' => 'backfill',
                'is_final' => true,
            ]);
        }

        return $start;
    }

    private function seedSwingFixture(Symbol $symbol): void
    {
        $highPeaks = [110, 120, 115, 130, 119, 125, 112];
        $lowTroughs = [95, 90, 93, 85, 92, 88, 96];
        $turning = [];

        for ($k = 0; $k < 7; $k++) {
            $turning[] = ['high' => (float) $highPeaks[$k], 'low' => (float) ($highPeaks[$k] - 2)];
            $turning[] = ['high' => (float) ($lowTroughs[$k] + 3), 'low' => (float) $lowTroughs[$k]];
        }

        $bars = [0 => ['high' => 108.0, 'low' => 104.0]];

        foreach ($turning as $t => $bar) {
            $bars[1 + 2 * $t] = $bar;

            if (isset($turning[$t + 1])) {
                $next = $turning[$t + 1];
                $bars[2 + 2 * $t] = [
                    'high' => ($bar['high'] + $next['high']) / 2,
                    'low' => ($bar['low'] + $next['low']) / 2,
                ];
            }
        }

        $bars[28] = ['high' => 104.0, 'low' => 100.0];
        $bars[29] = ['high' => 104.0, 'low' => 100.0];
        $start = CarbonImmutable::now('UTC')->startOfMinute()->subMinutes(29);

        foreach ($bars as $i => $bar) {
            MarketCandle::create([
                'symbol_id' => $symbol->id,
                'timeframe' => '1m',
                'time' => $start->addMinutes($i)->format('Y-m-d H:i:s'),
                'open' => $bar['low'],
                'high' => $bar['high'],
                'low' => $bar['low'],
                'close' => $bar['high'],
                'real_volume' => 10,
                'trades_count' => 5,
                'bid_ask_source' => BidAskSource::None,
                'origin' => 'backfill',
                'is_final' => true,
            ]);
        }
    }

    private function seedFvgFixture(Symbol $symbol): void
    {
        $bars = [
            [99, 100, 98, 99],
            [99, 100, 99, 99.5],
            [105, 110, 104, 109],
            [109, 116, 105, 115],
            [115, 118, 106, 117],
            [117, 120, 107, 119],
            [119, 121, 108, 120],
            [120, 122, 109, 121],
        ];
        $start = CarbonImmutable::now('UTC')->startOfMinute()->subMinutes(count($bars) - 1);

        foreach ($bars as $i => $bar) {
            MarketCandle::create([
                'symbol_id' => $symbol->id,
                'timeframe' => '1m',
                'time' => $start->addMinutes($i)->format('Y-m-d H:i:s'),
                'open' => $bar[0],
                'high' => $bar[1],
                'low' => $bar[2],
                'close' => $bar[3],
                'real_volume' => 10,
                'trades_count' => 5,
                'bid_ask_source' => BidAskSource::None,
                'origin' => 'backfill',
                'is_final' => true,
            ]);
        }
    }

    private function dataset(array $attributes = [], ?User $user = null): ChartDataset
    {
        return app(DatasetService::class)->createAndGenerate(array_merge([
            'name' => 'Api Dataset',
            'symbol_label' => 'TST',
            'start_at' => '1995-01-02 00:00:00',
            'candle_count' => 30,
            'generator_type' => 'random_walk',
            'seed' => 5,
            'generator_params' => ['start_price' => 400, 'spread_price' => 0.2],
        ], $attributes), $user);
    }

    public function test_guest_cannot_access_chart_data_endpoints(): void
    {
        $this->get(route('chart.data.instruments'))->assertRedirect(route('auth.login'));
        $this->getJson(route('chart.data.candles', ['instrument' => 'symbol:1', 'timeframe' => '5m']))->assertUnauthorized();
        $this->getJson(route('chart.data.levels', ['instrument' => 'symbol:1', 'timeframe' => '5m']))->assertUnauthorized();
        $this->getJson(route('chart.data.fvg', ['instrument' => 'symbol:1', 'timeframe' => '5m']))->assertUnauthorized();
        $this->getJson(route('chart.data.blocks', ['instrument' => 'symbol:1', 'timeframe' => '5m']))->assertUnauthorized();
    }

    public function test_blocks_endpoint_returns_smc_block_zones_for_loaded_candles(): void
    {
        $btc = $this->btc();
        $this->seedBlockFixture($btc);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.blocks', [
            'instrument' => 'symbol:'.$btc->id,
            'timeframe' => '1m',
            'limit' => 30,
        ]));

        $response->assertOk()
            ->assertJsonPath('timeframe', '1m')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('candles', 20)
            ->assertJsonPath('counts', [
                'OB_BULL' => 0,
                'OB_BEAR' => 0,
                'BREAKER_BULL' => 0,
                'BREAKER_BEAR' => 0,
                'REJECT_BULL' => 0,
                'REJECT_BEAR' => 1,
            ])
            ->assertJsonStructure([
                'instrument',
                'blocks' => [[
                    'type', 'origin_type', 'originType', 'time', 'time_start', 'timeStart', 'top', 'bottom',
                    'mid', 'mid_price', 'midPrice', 'mitigation_time', 'mitigationTime', 'mitigated',
                    'is_mitigated', 'isMitigated', 'bar_index', 'barIndex',
                ]],
                'counts',
                'total',
                'candles',
            ]);

        $block = $response->json('blocks.0');
        $this->assertSame('REJECT_BEAR', $block['type']);
        $this->assertSame(108, $block['top']);
        $this->assertSame(102, $block['bottom']);
        $this->assertSame(105, $block['mid']);
        $this->assertFalse($block['mitigated']);
        $this->assertSame(5, $block['bar_index']);
    }

    private function seedBlockFixture(Symbol $symbol): void
    {
        $start = CarbonImmutable::now('UTC')->startOfMinute()->subMinutes(19);

        for ($i = 0; $i < 20; $i++) {
            [$open, $high, $low, $close] = $i === 5 ? [100, 108, 100, 102] : [100, 101, 100, 101];

            MarketCandle::create([
                'symbol_id' => $symbol->id,
                'timeframe' => '1m',
                'time' => $start->addMinutes($i)->format('Y-m-d H:i:s'),
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'close' => $close,
                'real_volume' => 10,
                'trades_count' => 5,
                'bid_ask_source' => BidAskSource::None,
                'origin' => 'backfill',
                'is_final' => true,
            ]);
        }
    }

    public function test_fvg_endpoint_returns_imbalance_zones_for_loaded_candles(): void
    {
        $btc = $this->btc();
        $this->seedFvgFixture($btc);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.fvg', [
            'instrument' => 'symbol:'.$btc->id,
            'timeframe' => '1m',
            'limit' => 30,
        ]));

        $response->assertOk()
            ->assertJsonPath('timeframe', '1m')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('candles', 8)
            ->assertJsonPath('counts', ['FVG_BULL' => 1, 'FVG_BEAR' => 0, 'IFVG_BULL' => 0, 'IFVG_BEAR' => 0, 'VOL_IMB' => 0])
            ->assertJsonStructure([
                'instrument',
                'zones' => [[
                    'type', 'time', 'time_start', 'timeStart', 'top', 'bottom', 'mid', 'mid_price', 'midPrice',
                    'mitigation_time', 'mitigationTime', 'mitigated', 'is_mitigated', 'bar_index', 'barIndex',
                ]],
                'counts',
                'total',
                'candles',
            ]);

        $zone = $response->json('zones.0');
        $this->assertSame('FVG_BULL', $zone['type']);
        $this->assertSame(105, $zone['top']);
        $this->assertSame(100, $zone['bottom']);
        $this->assertSame(102.5, $zone['mid']);
        $this->assertFalse($zone['mitigated']);
    }

    public function test_levels_endpoint_returns_smc_swing_levels_for_loaded_candles(): void
    {
        $btc = $this->btc();
        $this->seedSwingFixture($btc);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.levels', [
            'instrument' => 'symbol:'.$btc->id,
            'timeframe' => '1m',
            'limit' => 30,
        ]));

        $response->assertOk()
            ->assertJsonPath('timeframe', '1m')
            ->assertJsonPath('total', 14)
            ->assertJsonPath('candles', 30)
            ->assertJsonPath('counts', ['STH' => 4, 'STL' => 4, 'ITH' => 2, 'ITL' => 2, 'LTH' => 1, 'LTL' => 1])
            ->assertJsonStructure([
                'instrument',
                'levels' => [['type', 'time', 'price', 'mitigation_time', 'mitigationTime', 'broken', 'bar_index', 'barIndex']],
                'counts',
                'total',
                'candles',
            ]);

        $levels = $response->json('levels');
        $this->assertSame('STH', $levels[0]['type']);
        $this->assertSame(110, $levels[0]['price']);
        $this->assertSame(130, collect($levels)->firstWhere('type', 'LTH')['price']);
        $this->assertFalse(collect($levels)->firstWhere('type', 'LTH')['broken']);
    }

    public function test_instruments_lists_symbols_timeframes_and_accessible_datasets_only(): void
    {
        $public = $this->dataset(['visibility' => 'public', 'name' => 'Public Set']);
        $mine = $this->dataset(['visibility' => 'private', 'name' => 'My Private Set'], $this->trader);
        $other = User::factory()->create();
        $this->dataset(['visibility' => 'private', 'name' => 'Other Private Set'], $other);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.instruments'));

        $response->assertOk()
            ->assertJsonStructure(['symbols', 'datasets', 'timeframes', 'default_instrument', 'default_timeframe', 'limits', 'custom_timeframes' => ['enabled', 'limits' => ['m', 'h', 'd', 'w', 'M', 'Y']]])
            ->assertJsonPath('timeframes', array_merge(array_keys(config('market.second_timeframes')), array_keys(config('market.timeframes'))))
            ->assertJsonPath('default_timeframe', '1m')
            ->assertJsonPath('custom_timeframes.enabled', true)
            ->assertJsonPath('custom_timeframes.limits.s', 300)
            ->assertJsonPath('custom_timeframes.limits.M', 120)
            ->assertJsonPath('custom_timeframes.limits.Y', 20)
            ->assertJsonPath('candle_types.default', 'time')
            ->assertJsonPath('candle_types.ticks.default', 100);

        $codes = collect($response->json('symbols'))->pluck('code')->all();
        $this->assertContains('BTCUSDT', $codes);
        $this->assertContains('XAUUSD', $codes);

        $datasetIds = collect($response->json('datasets'))->pluck('id')->all();
        $this->assertContains($public->id, $datasetIds);
        $this->assertContains($mine->id, $datasetIds);
        // another user's private dataset must stay hidden
        $this->assertCount(2, $datasetIds);
    }

    public function test_chart_config_exposes_live_tick_poll_cadence(): void
    {
        config()->set('market.chart.live_poll_ms', 900);
        config()->set('market.chart.live_seconds_poll_ms', 400);
        config()->set('market.chart.micro_poll_ms', 450);
        config()->set('market.chart.micro_live_limit', 50);

        $live = app(ChartDataService::class)->chartConfig($this->trader)['live'];

        $this->assertSame(900, $live['poll_ms']);
        $this->assertSame(400, $live['seconds_poll_ms']);
        $this->assertSame(450, $live['micro_poll_ms']);
        $this->assertSame(50, $live['micro_live_limit']);
    }

    public function test_live_poll_defaults_are_subsecond_for_all_timeframes(): void
    {
        $this->assertSame(500, (int) config('market.chart.live_poll_ms'));

        $live = app(ChartDataService::class)->chartConfig($this->trader)['live'];

        $this->assertSame(500, $live['poll_ms']);
        $this->assertSame(500, $live['seconds_poll_ms']);
    }

    public function test_default_instrument_prefers_a_symbol_with_stored_candles(): void
    {
        $btc = $this->btc();
        $this->seedRecentMinutes($btc, 5);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.instruments'));

        $response->assertOk()->assertJsonPath('default_instrument', 'symbol:'.$btc->id);
    }

    public function test_symbol_candles_are_aggregated_and_include_quote(): void
    {
        $btc = $this->btc();
        $this->seedRecentMinutes($btc, 60);

        MarketQuote::create([
            'symbol_id' => $btc->id,
            'bid' => 47159.30,
            'ask' => 47160.10,
            'spread' => 0.80,
            'bid_qty' => 1.25,
            'ask_qty' => 0.80,
            'source' => 'binance',
            'quoted_at' => now(),
        ]);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$btc->id,
            'timeframe' => '5m',
            'limit' => 5,
        ]));

        $response->assertOk()
            ->assertJsonPath('instrument.key', 'symbol:'.$btc->id)
            ->assertJsonPath('instrument.code', 'BTCUSDT')
            ->assertJsonPath('instrument.source', 'binance')
            ->assertJsonPath('instrument.digits', 2)
            ->assertJsonPath('timeframe', '5m')
            ->assertJsonPath('has_more', true)
            ->assertJsonPath('quote.spread', 0.8);

        $json = $response->json();
        $this->assertCount(5, $json['candles']);
        $this->assertEqualsWithDelta(47159.30, $json['quote']['bid'], 0.0001);
        $this->assertEqualsWithDelta(47160.10, $json['quote']['ask'], 0.0001);

        $times = array_column($json['candles'], 'time');
        $sorted = $times;
        sort($sorted);
        $this->assertSame($sorted, $times);

        foreach ($json['candles'] as $candle) {
            $this->assertIsInt($candle['time']);
            $this->assertSame(0, $candle['time'] % 300, '5m buckets must align to 5 minute UTC boundaries');
            $this->assertArrayHasKey('volume', $candle);
            $this->assertIsBool($candle['is_final']);
            $this->assertGreaterThanOrEqual($candle['open'], $candle['high']);
            $this->assertLessThanOrEqual($candle['open'], $candle['low']);
        }
    }

    public function test_candle_payload_exposes_exact_bucket_close_metadata_for_every_timeframe_family(): void
    {
        $gold = Symbol::with('source')->where('code', 'XAUUSD')->firstOrFail();
        $this->seedRecentMinutes($gold, 90);

        $aggregator = app(\App\Services\MarketData\TimeframeAggregator::class);

        foreach (['1m', '1h', '1D', '1W', '1M', '1Y'] as $token) {
            $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
                'instrument' => 'symbol:'.$gold->id,
                'timeframe' => $token,
                'limit' => 5,
            ]))->assertOk();

            $json = $response->json();
            $candles = $json['candles'];
            $this->assertNotEmpty($candles, "No candles returned for {$token}");

            $lastTime = end($candles)['time'];
            $window = $aggregator->bucketWindow($gold, \App\Support\MarketData\Timeframe::parse($token), CarbonImmutable::createFromTimestampUTC($lastTime));

            $this->assertSame($lastTime, $json['bucket_start'], "bucket_start mismatch for {$token}");
            $this->assertSame($window['end']->getTimestamp(), $json['bucket_end'], "bucket_end mismatch for {$token}");
            $this->assertSame('Europe/Athens', $json['bucket_timezone'], "timezone mismatch for {$token}");
            $this->assertIsInt($json['server_time_ms']);
            $this->assertLessThan(10000, abs((int) floor(microtime(true) * 1000) - $json['server_time_ms']));
        }
    }

    public function test_symbol_candles_fall_back_to_latest_available_data_when_market_is_closed(): void
    {
        $btc = $this->btc();
        $closedAt = CarbonImmutable::now('UTC')->startOfMinute()->subHours(8);
        $this->seedMinutesEndingAt($btc, $closedAt, 30);

        $url = route('chart.data.candles', ['instrument' => 'symbol:'.$btc->id, 'timeframe' => '1m', 'limit' => 10]);
        $response = $this->actingAs($this->trader)->getJson($url);

        $response->assertOk()->assertJsonPath('has_more', true);
        $candles = $response->json('candles');
        $this->assertCount(10, $candles);
        $this->assertSame($closedAt->getTimestamp(), end($candles)['time']);

        $older = $this->getJson($url.'&before='.$candles[0]['time'])->assertOk()->json('candles');
        $this->assertCount(10, $older);
        $this->assertLessThan($candles[0]['time'], end($older)['time']);
    }

    public function test_lazy_history_flag_detects_older_stored_candles_outside_initial_window(): void
    {
        $btc = $this->btc();
        $recentStart = $this->seedRecentMinutes($btc, 5);
        $olderEnd = CarbonImmutable::now('UTC')->startOfMinute()->subDays(4);
        $olderStart = $this->seedMinutesEndingAt($btc, $olderEnd, 5);

        $url = route('chart.data.candles', ['instrument' => 'symbol:'.$btc->id, 'timeframe' => '1m', 'limit' => 10]);
        $page1 = $this->actingAs($this->trader)->getJson($url)->assertOk();

        $this->assertCount(5, $page1->json('candles'));
        $this->assertSame($recentStart->getTimestamp(), $page1->json('candles.0.time'));
        $this->assertTrue($page1->json('has_more'));

        $page2 = $this->getJson($url.'&before='.$page1->json('candles.0.time'))->assertOk();
        $this->assertCount(5, $page2->json('candles'));
        $this->assertSame($olderStart->getTimestamp(), $page2->json('candles.0.time'));
        $this->assertSame($olderEnd->getTimestamp(), $page2->json('candles.4.time'));
        $this->assertFalse($page2->json('has_more'));
    }

    public function test_custom_timeframe_is_accepted_and_invalid_inputs_return_validation_errors(): void
    {
        $btc = $this->btc();
        $this->seedRecentMinutes($btc, 30);

        $custom = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$btc->id,
            'timeframe' => '7m',
            'limit' => 3,
        ]));

        $custom->assertOk()->assertJsonPath('timeframe', '7m');
        $this->assertLessThanOrEqual(3, count($custom->json('candles')));

        $this->getJson(route('chart.data.candles', ['instrument' => 'symbol:'.$btc->id, 'timeframe' => '5x']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('timeframe');

        $this->getJson(route('chart.data.candles', ['instrument' => 'nonsense', 'timeframe' => '5m']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('timeframe');

        $this->getJson(route('chart.data.candles', ['instrument' => 'symbol:999999', 'timeframe' => '5m']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('timeframe');
    }

    public function test_before_pagination_walks_backwards_without_overlap(): void
    {
        $btc = $this->btc();
        $this->seedRecentMinutes($btc, 30);

        $url = route('chart.data.candles', ['instrument' => 'symbol:'.$btc->id, 'timeframe' => '1m', 'limit' => 10]);

        $page1 = $this->actingAs($this->trader)->getJson($url)->assertOk();
        $candles1 = $page1->json('candles');
        $this->assertCount(10, $candles1);
        $this->assertTrue($page1->json('has_more'));

        $page2 = $this->getJson($url.'&before='.$candles1[0]['time'])->assertOk();
        $candles2 = $page2->json('candles');
        $this->assertCount(10, $candles2);
        $this->assertLessThan($candles1[0]['time'], end($candles2)['time']);

        $page3 = $this->getJson($url.'&before='.$candles2[0]['time'])->assertOk();
        $candles3 = $page3->json('candles');
        $this->assertCount(10, $candles3);
        $this->assertFalse($page3->json('has_more'));
        $this->assertLessThan($candles2[0]['time'], end($candles3)['time']);

        // no duplicate timestamps across pages
        $all = array_merge(array_column($candles1, 'time'), array_column($candles2, 'time'), array_column($candles3, 'time'));
        $this->assertCount(30, array_unique($all));
    }

    public function test_limit_is_clamped_to_the_configured_maximum(): void
    {
        $btc = $this->btc();
        $this->seedRecentMinutes($btc, 30);

        config()->set('market.candles.max_limit', 4);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$btc->id,
            'timeframe' => '1m',
            'limit' => 50,
        ]));

        $response->assertOk();
        $this->assertCount(4, $response->json('candles'));
    }

    public function test_dataset_candles_open_at_dataset_end_and_support_aggregation(): void
    {
        $dataset = $this->dataset(); // 30 x 1m from 1995-01-02 00:00 UTC

        $fiveMin = $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'dataset:'.$dataset->id,
            'timeframe' => '5m',
        ]));

        $fiveMin->assertOk()
            ->assertJsonPath('instrument.key', 'dataset:'.$dataset->id)
            ->assertJsonPath('instrument.source', 'custom')
            ->assertJsonPath('timeframe', '5m')
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('quote', null);

        $candles = $fiveMin->json('candles');
        $this->assertCount(6, $candles);
        $this->assertSame(CarbonImmutable::parse('1995-01-02 00:00:00', 'UTC')->getTimestamp(), $candles[0]['time']);
        $this->assertEqualsWithDelta(400.0, $candles[0]['open'], 0.0001);
        $this->assertSame(CarbonImmutable::parse('1995-01-02 00:25:00', 'UTC')->getTimestamp(), end($candles)['time']);

        $base = $this->getJson(route('chart.data.candles', [
            'instrument' => 'dataset:'.$dataset->id,
            'timeframe' => '1m',
            'limit' => 10,
        ]))->assertOk();

        $this->assertCount(10, $base->json('candles'));
        $this->assertTrue($base->json('has_more'));
        $this->assertEqualsWithDelta(1000.0 * 0 + 400.0, $base->json('candles')[0]['open'], 10.0);
    }

    public function test_market_access_filters_chart_config_instruments_and_candles(): void
    {
        $btc = $this->btc();
        $xau = Symbol::where('code', 'XAUUSD')->firstOrFail();
        $trader = User::factory()->create(['market_access' => ['crypto']]);
        $service = app(ChartDataService::class);

        $config = $service->chartConfig($trader);

        $this->assertSame(['crypto'], $config['market_types']);
        $this->assertNotEmpty($config['symbols']);
        $this->assertTrue(collect($config['symbols'])->every(fn (array $symbol) => $symbol['market_type'] === 'crypto'));
        $this->assertSame('symbol:'.$btc->id, $config['default_instrument']);
        $this->assertNotContains('symbol:'.$xau->id, collect($config['symbols'])->pluck('key')->all());

        $instruments = $service->instruments($trader);
        $this->assertTrue(collect($instruments['symbols'])->every(fn (array $symbol) => $symbol['market_type'] === 'crypto'));
        $this->assertSame('symbol:'.$btc->id, $instruments['default_instrument']);

        $this->assertTrue($service->canAccessInstrument('symbol:'.$btc->id, $trader));
        $this->assertFalse($service->canAccessInstrument('symbol:'.$xau->id, $trader));

        $this->actingAs($trader)->getJson(route('chart.data.candles', [
            'instrument' => 'symbol:'.$xau->id,
            'timeframe' => '1m',
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $this->actingAs($trader)->getJson(route('chart.data.live', [
            'instrument' => 'symbol:'.$xau->id,
            'timeframe' => '1m',
            'limit' => 2,
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $this->actingAs($trader)->getJson(route('chart.data.levels', [
            'instrument' => 'symbol:'.$xau->id,
            'timeframe' => '1m',
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $this->actingAs($trader)->getJson(route('chart.data.fvg', [
            'instrument' => 'symbol:'.$xau->id,
            'timeframe' => '1m',
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $this->actingAs($trader)->getJson(route('chart.data.blocks', [
            'instrument' => 'symbol:'.$xau->id,
            'timeframe' => '1m',
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');
    }

    public function test_feature_access_controls_chart_config_and_special_endpoints(): void
    {
        $btc = $this->btc();
        $start = $this->seedRecentMinutes($btc, 10);
        $service = app(ChartDataService::class);

        $base = [
            'instrument' => 'symbol:'.$btc->id,
            'timeframe' => '1m',
        ];
        $replay = [
            ...$base,
            'as_of' => $start->addMinutes(10)->getTimestamp(),
            'limit' => 2,
        ];
        $availability = [
            ...$base,
            'at' => $start->getTimestamp(),
        ];

        $trader = User::factory()->create(['feature_access' => ['levels', 'replay']]);

        $this->assertSame(['levels', 'replay'], $service->chartConfig($trader)['special_features']);
        $this->assertTrue($trader->canAccessFeature('levels'));
        $this->assertFalse($trader->canAccessFeature('blocks'));

        $this->actingAs($trader)->getJson(route('chart.data.levels', $base))->assertOk();
        $this->actingAs($trader)->getJson(route('chart.data.fvg', $base))->assertForbidden();
        $this->actingAs($trader)->getJson(route('chart.data.blocks', $base))->assertForbidden();
        $this->actingAs($trader)->getJson(route('chart.data.replay', $replay))->assertOk();
        $this->actingAs($trader)->getJson(route('chart.data.replay.bounds', $base))->assertOk();
        $this->actingAs($trader)->getJson(route('chart.data.replay.availability', $availability))->assertOk();

        $trader->update(['feature_access' => ['fvg', 'blocks']]);

        $this->assertSame(['fvg', 'blocks'], $service->chartConfig($trader)['special_features']);
        $this->actingAs($trader)->getJson(route('chart.data.levels', $base))->assertForbidden();
        $this->actingAs($trader)->getJson(route('chart.data.fvg', $base))->assertOk();
        $this->actingAs($trader)->getJson(route('chart.data.blocks', $base))->assertOk();
        $this->actingAs($trader)->getJson(route('chart.data.replay', $replay))->assertForbidden();
        $this->actingAs($trader)->getJson(route('chart.data.replay.bounds', $base))->assertForbidden();
        $this->actingAs($trader)->getJson(route('chart.data.replay.availability', $availability))->assertForbidden();

        $none = User::factory()->create(['feature_access' => []]);

        $this->assertSame([], $service->chartConfig($none)['special_features']);
        $this->actingAs($none)->getJson(route('chart.data.levels', $base))->assertForbidden();
        $this->actingAs($none)->getJson(route('chart.data.fvg', $base))->assertForbidden();
        $this->actingAs($none)->getJson(route('chart.data.blocks', $base))->assertForbidden();
        $this->actingAs($none)->getJson(route('chart.data.replay', $replay))->assertForbidden();

        $admin = User::factory()->admin()->create(['feature_access' => []]);

        $this->assertSame(SpecialFeature::values(), $admin->allowedFeatures());
        $this->assertSame(SpecialFeature::values(), $service->chartConfig($admin)['special_features']);
        $this->actingAs($admin)->getJson(route('chart.data.levels', $base))->assertOk();
        $this->actingAs($admin)->getJson(route('chart.data.fvg', $base))->assertOk();
        $this->actingAs($admin)->getJson(route('chart.data.blocks', $base))->assertOk();
        $this->actingAs($admin)->getJson(route('chart.data.replay.bounds', $base))->assertOk();
        $this->actingAs($admin)->getJson(route('chart.data.replay.availability', $availability))->assertOk();
    }

    public function test_market_access_with_no_allowed_types_returns_empty_chart_config(): void
    {
        $trader = User::factory()->create(['market_access' => []]);
        $config = app(ChartDataService::class)->chartConfig($trader);

        $this->assertSame([], $config['symbols']);
        $this->assertSame([], $config['datasets']);
        $this->assertSame([], $config['market_types']);
        $this->assertNull($config['default_instrument']);
    }

    public function test_synthetic_datasets_require_synthetic_market_access(): void
    {
        $dataset = $this->dataset();
        $trader = User::factory()->create(['market_access' => ['crypto']]);
        $service = app(ChartDataService::class);

        $this->assertSame([], $service->chartConfig($trader)['datasets']);
        $this->assertSame([], $service->instruments($trader)['datasets']);
        $this->assertFalse($service->canAccessInstrument('dataset:'.$dataset->id, $trader));

        $this->actingAs($trader)->getJson(route('chart.data.candles', [
            'instrument' => 'dataset:'.$dataset->id,
            'timeframe' => '1m',
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $syntheticTrader = User::factory()->create(['market_access' => ['synthetic']]);
        $config = $service->chartConfig($syntheticTrader);
        $this->assertSame(['synthetic'], $config['market_types']);
        $this->assertSame([], $config['symbols']);
        $this->assertSame('dataset:'.$dataset->id, $config['default_instrument']);
        $this->assertTrue($service->canAccessInstrument('dataset:'.$dataset->id, $syntheticTrader));

        $this->actingAs($syntheticTrader)->getJson(route('chart.data.candles', [
            'instrument' => 'dataset:'.$dataset->id,
            'timeframe' => '1m',
        ]))->assertOk();
    }

    public function test_admin_market_access_bypasses_restrictions(): void
    {
        $dataset = $this->dataset();
        $admin = User::factory()->admin()->create(['market_access' => []]);
        $service = app(ChartDataService::class);

        $this->assertSame(MarketType::values(), $admin->allowedMarketTypes());
        $this->assertTrue($service->canAccessInstrument('dataset:'.$dataset->id, $admin));
        $this->assertSame(['synthetic'], collect($service->chartConfig($admin)['datasets'])->pluck('market_type')->unique()->values()->all());
    }

    public function test_private_dataset_of_another_user_is_not_accessible_but_admin_can_access(): void
    {
        $other = User::factory()->create();
        $private = $this->dataset(['visibility' => 'private'], $other);

        $this->actingAs($this->trader)->getJson(route('chart.data.candles', [
            'instrument' => 'dataset:'.$private->id,
            'timeframe' => '1m',
        ]))->assertStatus(422)->assertJsonValidationErrors('timeframe');

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->getJson(route('chart.data.candles', [
            'instrument' => 'dataset:'.$private->id,
            'timeframe' => '1m',
        ]))->assertOk()->assertJsonPath('instrument.key', 'dataset:'.$private->id);
    }
}
