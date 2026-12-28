<?php

namespace Tests\Feature\MarketData;

use App\Models\MarketQuote;
use App\Models\Symbol;
use App\Services\MarketData\DTO\QuoteData;
use App\Services\MarketData\LiveTickService;
use App\Services\MarketData\QuoteStore;
use App\Services\MarketData\TickStore;
use Carbon\CarbonImmutable;
use Database\Seeders\MarketDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LiveTickServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MarketDataSeeder::class);
    }

    private function gold(): Symbol
    {
        return Symbol::with('source')->where('code', 'XAUUSD')->firstOrFail();
    }

    private function ms(string $utc): int
    {
        return CarbonImmutable::parse($utc, 'UTC')->getTimestampMs();
    }

    public function test_applies_ticks_to_live_quote_and_forming_1m_candle_and_finalizes_on_rollover(): void
    {
        $symbol = $this->gold();
        $store = app(TickStore::class);
        $service = app(LiveTickService::class);
        $start = $this->ms('2026-12-28 10:00:00');

        $ticks = [
            [$start + 100, 100.0, 100.2, 0.0, 1, 134, 0.0],
            [$start + 5200, 100.5, 100.7, 0.0, 2, 134, 0.0],
            [$start + 10300, 99.8, 100.0, 0.0, 3, 134, 0.0],
            [$start + 20400, 100.2, 100.4, 0.0, 4, 134, 0.0],
        ];

        $store->store($symbol->id, $ticks);

        $result = $service->applyTicks($symbol, $ticks, $start + 30000);

        $this->assertTrue($result['quote']);
        $this->assertSame(1, $result['candles']);

        $quote = MarketQuote::where('symbol_id', $symbol->id)->firstOrFail();
        $this->assertEqualsWithDelta(100.2, (float) $quote->bid, 0.0000001);
        $this->assertEqualsWithDelta(100.4, (float) $quote->ask, 0.0000001);
        $this->assertEqualsWithDelta(0.2, (float) $quote->spread, 0.0000001);
        $this->assertSame('exness', $quote->source);
        $this->assertSame('2026-12-28 10:00:20', $quote->quoted_at->format('Y-m-d H:i:s'));

        $minute = DB::table('market_candles')
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1m')
            ->where('time', '2026-12-28 10:00:00')
            ->first();

        $this->assertNotNull($minute);
        $this->assertEqualsWithDelta(100.0, (float) $minute->open, 0.0000001);
        $this->assertEqualsWithDelta(100.5, (float) $minute->high, 0.0000001);
        $this->assertEqualsWithDelta(99.8, (float) $minute->low, 0.0000001);
        $this->assertEqualsWithDelta(100.2, (float) $minute->close, 0.0000001);
        $this->assertSame(4, (int) $minute->tick_volume);
        $this->assertSame(200, (int) $minute->spread_points);
        $this->assertEqualsWithDelta(0.2, (float) $minute->spread_price, 0.0000001);
        $this->assertSame('live', $minute->origin);
        $this->assertSame('none', $minute->bid_ask_source);
        $this->assertSame(0, (int) $minute->is_final);
        $this->assertStringContainsString('"source":"ticks"', (string) $minute->extra);

        $nextMinuteTick = [[$start + 60500, 101.0, 101.2, 0.0, 5, 134, 0.0]];
        $store->store($symbol->id, $nextMinuteTick);
        $service->applyTicks($symbol, $nextMinuteTick, $start + 61000);

        $closed = DB::table('market_candles')
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1m')
            ->where('time', '2026-12-28 10:00:00')
            ->first();
        $this->assertSame(1, (int) $closed->is_final);

        $forming = DB::table('market_candles')
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1m')
            ->where('time', '2026-12-28 10:01:00')
            ->first();

        $this->assertNotNull($forming);
        $this->assertEqualsWithDelta(101.0, (float) $forming->open, 0.0000001);
        $this->assertSame(1, (int) $forming->tick_volume);
        $this->assertSame(0, (int) $forming->is_final);
    }

    public function test_newer_quote_always_wins_over_a_later_stale_poll(): void
    {
        $symbol = $this->gold();
        $store = app(QuoteStore::class);
        $tickTime = CarbonImmutable::parse('2026-12-28 10:00:20', 'UTC');

        $this->assertTrue($store->storeIfNewer($symbol, new QuoteData('XAUUSD', 100.2, 100.4, $tickTime), 'exness'));
        $this->assertFalse($store->storeIfNewer($symbol, new QuoteData('XAUUSD', 99.0, 99.2, $tickTime->subSeconds(5)), 'exness'));

        $quote = MarketQuote::where('symbol_id', $symbol->id)->firstOrFail();
        $this->assertEqualsWithDelta(100.2, (float) $quote->bid, 0.0000001);
        $this->assertEqualsWithDelta(100.4, (float) $quote->ask, 0.0000001);

        $this->assertTrue($store->storeIfNewer($symbol, new QuoteData('XAUUSD', 100.5, 100.7, $tickTime->addSecond()), 'exness'));
        $quote->refresh();
        $this->assertEqualsWithDelta(100.5, (float) $quote->bid, 0.0000001);
        $this->assertEqualsWithDelta(100.7, (float) $quote->ask, 0.0000001);
    }
}
