<?php

namespace Tests\Feature\Chart;

use App\Enums\MarketType;
use App\Models\DataSource;
use App\Models\Symbol;
use App\Models\User;
use App\Services\Chart\ChartDataService;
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

    private function fyersSymbol(string $ticker, string $name, DataSource $source): Symbol
    {
        return Symbol::create([
            'data_source_id' => $source->id,
            'code' => $ticker,
            'provider_symbol' => $ticker,
            'name' => $name,
            'market_type' => MarketType::Equity,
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
