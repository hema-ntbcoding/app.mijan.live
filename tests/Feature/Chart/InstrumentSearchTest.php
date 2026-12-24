<?php

namespace Tests\Feature\Chart;

use App\Enums\MarketType;
use App\Models\DataSource;
use App\Models\Symbol;
use App\Models\User;
use App\Services\Chart\ChartDataService;
use App\Services\Datasets\DatasetService;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstrumentSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
        $this->trader = User::factory()->create(['role' => 'trader']);
    }

    private function fyersSymbol(string $ticker, string $name, DataSource $source, MarketType $marketType = MarketType::Equity): Symbol
    {
        return Symbol::create([
            'data_source_id' => $source->id,
            'code' => $ticker,
            'provider_symbol' => $ticker,
            'name' => $name,
            'market_type' => $marketType,
            'digits' => 2,
            'point' => 0.01,
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_search_instruments(): void
    {
        $this->getJson(route('chart.data.search', ['q' => 'btc']))->assertUnauthorized();
    }

    public function test_search_ranks_best_match_and_returns_provider_facets(): void
    {
        $source = DataSource::create(['code' => 'fyers', 'name' => 'Fyers', 'type' => 'broker', 'is_active' => true]);
        $this->fyersSymbol('BSE:SBIN-A', 'State Bank of India', $source);
        $this->fyersSymbol('NSE:SBINEXT50-EQ', 'SBI Nifty Next 50 ETF', $source);
        $this->fyersSymbol('NSE:SBIN-EQ', 'STATE BANK OF INDIA', $source);

        $response = $this->actingAs($this->trader)->getJson(route('chart.data.search', ['q' => 'sbin']));

        $response->assertOk()
            ->assertJsonPath('items.0.code', 'NSE:SBIN-EQ')
            ->assertJsonPath('items.0.source', 'fyers')
            ->assertJsonPath('items.1.code', 'NSE:SBINEXT50-EQ')
            ->assertJsonPath('total', 3)
            ->assertJsonPath('has_more', false);

        $facets = collect($response->json('facets'))->keyBy('key');
        $this->assertSame(3, $facets['fyers']['count']);
        $this->assertSame(0, $facets['binance']['count']);
    }

    public function test_provider_filter_returns_only_that_provider_and_paginates(): void
    {
        $url = route('chart.data.search', ['source' => 'binance', 'limit' => 1]);

        $page1 = $this->actingAs($this->trader)->getJson($url)->assertOk();
        $this->assertCount(1, $page1->json('items'));
        $this->assertSame('binance', $page1->json('items.0.source'));
        $this->assertSame(2, $page1->json('total'));
        $this->assertTrue($page1->json('has_more'));
        $this->assertSame(1, $page1->json('next_offset'));

        $page2 = $this->getJson($url.'&offset=1')->assertOk();
        $this->assertCount(1, $page2->json('items'));
        $this->assertSame('binance', $page2->json('items.0.source'));
        $this->assertFalse($page2->json('has_more'));
        $this->assertNotSame($page1->json('items.0.key'), $page2->json('items.0.key'));
    }

    public function test_empty_query_lists_providers_and_reports_counts(): void
    {
        $response = $this->actingAs($this->trader)->getJson(route('chart.data.search', ['limit' => 3]));

        $response->assertOk()
            ->assertJsonCount(3, 'items')
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('next_offset', 3)
            ->assertJsonPath('total', 3);

        $facets = collect($response->json('facets'))->keyBy('key');
        $this->assertSame(1, $facets['exness']['count']);
        $this->assertSame(2, $facets['binance']['count']);
    }

    public function test_type_filter_separates_options_futures_and_other_segments(): void
    {
        $source = DataSource::create(['code' => 'fyers', 'name' => 'Fyers', 'type' => 'broker', 'is_active' => true]);
        $this->fyersSymbol('NSE:NIFTY26DEC25200CE', 'NIFTY 25200 CE', $source, MarketType::Options);
        $this->fyersSymbol('NSE:NIFTY26DECFUT', 'NIFTY FUT', $source, MarketType::Futures);
        $this->fyersSymbol('NSE:NIFTY50-INDEX', 'NIFTY 50', $source, MarketType::Index);

        $options = $this->actingAs($this->trader)->getJson(route('chart.data.search', [
            'source' => 'fyers',
            'type' => 'options',
        ]));

        $options->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.code', 'NSE:NIFTY26DEC25200CE')
            ->assertJsonPath('items.0.market_type', 'options');

        $types = collect($options->json('types'))->keyBy('key');
        $this->assertSame(1, $types['options']['count']);
        $this->assertSame(1, $types['futures']['count']);
        $this->assertSame(1, $types['index']['count']);

        $providerCounts = collect($options->json('facets'))->keyBy('key');
        $this->assertSame(1, $providerCounts['fyers']['count']);
        $this->assertSame(0, $providerCounts['binance']['count']);

        $this->actingAs($this->trader)->getJson(route('chart.data.search', [
            'source' => 'binance',
            'type' => 'options',
        ]))->assertOk()->assertJsonPath('total', 0)->assertJsonPath('items', []);
    }

    public function test_market_access_limits_search_results_types_and_facets(): void
    {
        $source = DataSource::create(['code' => 'fyers', 'name' => 'Fyers', 'type' => 'broker', 'is_active' => true]);
        $this->fyersSymbol('NSE:NIFTY26DEC25200CE', 'NIFTY 25200 CE', $source, MarketType::Options);
        $this->fyersSymbol('NSE:NIFTY26DECFUT', 'NIFTY FUT', $source, MarketType::Futures);
        $this->fyersSymbol('NSE:NIFTY50-INDEX', 'NIFTY 50', $source, MarketType::Index);

        $dataset = app(DatasetService::class)->createAndGenerate([
            'name' => 'Access Dataset',
            'symbol_label' => 'ACCS',
            'start_at' => '1995-01-02 00:00:00',
            'candle_count' => 20,
            'generator_type' => 'random_walk',
            'seed' => 11,
            'generator_params' => ['start_price' => 300, 'spread_price' => 0.2],
        ], null);

        $trader = User::factory()->create(['market_access' => ['options', 'futures', 'synthetic']]);

        $response = $this->actingAs($trader)->getJson(route('chart.data.search', ['limit' => 20]));

        $response->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonCount(3, 'items');

        $codes = collect($response->json('items'))->pluck('code')->sort()->values()->all();
        $this->assertSame(['ACCS', 'NSE:NIFTY26DEC25200CE', 'NSE:NIFTY26DECFUT'], $codes);

        $types = collect($response->json('types'))->keyBy('key');
        $this->assertSame(['futures', 'options', 'synthetic'], $types->keys()->sort()->values()->all());
        $this->assertSame(1, $types['options']['count']);
        $this->assertSame(1, $types['futures']['count']);
        $this->assertSame(1, $types['synthetic']['count']);

        $facets = collect($response->json('facets'))->keyBy('key');
        $this->assertSame(2, $facets['fyers']['count']);
        $this->assertSame(1, $facets['custom']['count']);
        $this->assertSame(0, $facets['binance']['count']);
        $this->assertSame(0, $facets['exness']['count']);

        $this->actingAs($trader)->getJson(route('chart.data.search', ['type' => 'index']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', [])
            ->assertJsonPath('types', [])
            ->assertJsonPath('facets', []);

        $this->actingAs($trader)->getJson(route('chart.data.search', ['q' => 'btc']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', []);

        $this->actingAs($trader)->getJson(route('chart.data.search', ['type' => 'synthetic']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.key', 'dataset:'.$dataset->id);
    }

    public function test_market_access_hides_datasets_without_synthetic_permission(): void
    {
        app(DatasetService::class)->createAndGenerate([
            'name' => 'Hidden Dataset',
            'symbol_label' => 'HID',
            'start_at' => '1995-01-02 00:00:00',
            'candle_count' => 20,
            'generator_type' => 'random_walk',
            'seed' => 12,
            'generator_params' => ['start_price' => 300, 'spread_price' => 0.2],
        ], null);

        $trader = User::factory()->create(['market_access' => ['crypto']]);

        $response = $this->actingAs($trader)->getJson(route('chart.data.search', ['q' => 'hidden']));

        $response->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', [])
            ->assertJsonPath('types', []);

        $facets = collect($response->json('facets'))->keyBy('key');
        $this->assertFalse($facets->has('custom'));
        $this->assertSame(0, $facets['fyers'] ?? 0);

        $this->actingAs($trader)->getJson(route('chart.data.search', ['source' => 'custom']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', []);

        $this->actingAs($trader)->getJson(route('chart.data.search', ['type' => 'synthetic']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', [])
            ->assertJsonPath('types', [])
            ->assertJsonPath('facets', []);
    }

    public function test_market_access_with_no_allowed_types_returns_empty_search_payload(): void
    {
        $trader = User::factory()->create(['market_access' => []]);

        $response = $this->actingAs($trader)->getJson(route('chart.data.search', ['q' => 'btc']));

        $response->assertOk()
            ->assertJsonPath('items', [])
            ->assertJsonPath('total', 0)
            ->assertJsonPath('total_instruments', 0)
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('facets', [])
            ->assertJsonPath('types', []);
    }

    public function test_chart_config_does_not_embed_the_full_catalog(): void
    {
        $source = DataSource::create(['code' => 'fyers', 'name' => 'Fyers', 'type' => 'broker', 'is_active' => true]);

        for ($i = 0; $i < 25; $i++) {
            $this->fyersSymbol('NSE:TEST'.$i.'-EQ', 'Test Company '.$i, $source);
        }

        $config = app(ChartDataService::class)->chartConfig($this->trader);

        $this->assertLessThanOrEqual(13, count($config['symbols']));
        $this->assertSame('symbol:1', $config['default_instrument']);
        $this->assertLessThan(12000, strlen((string) json_encode($config)));
    }
}
