<?php

namespace Tests\Feature\Trader;

use App\Enums\MarketType;
use App\Enums\SourceType;
use App\Models\DataSource;
use App\Models\InstrumentSpec;
use App\Models\MarketQuote;
use App\Models\PaperFill;
use App\Models\PaperLedgerEntry;
use App\Models\PaperOrder;
use App\Models\PaperPosition;
use App\Models\Symbol;
use App\Models\TradeEvent;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Trading\InstrumentSpecService;
use App\Services\Trading\PaperAccountService;
use App\Services\Trading\PaperAccountSnapshot;
use App\Services\Trading\PaperMatchingEngine;
use App\Services\Trading\PaperOrderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaperOrderEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedUniverse();
    }

    private function trader(array $overrides = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Order',
            'last_name' => 'Tester',
            'email' => 'order-' . uniqid() . '@example.test',
            'username' => 'order' . uniqid(),
            'password' => Hash::make('OrderTest!2345'),
            'role' => 'trader',
            'status' => 'active',
            'ai_access_enabled' => true,
        ], $overrides));
    }

    private function seedUniverse(): void
    {
        $exness = DataSource::create(['code' => 'exness', 'name' => 'Exness', 'type' => SourceType::Broker, 'is_active' => true]);
        $binance = DataSource::create(['code' => 'binance', 'name' => 'Binance', 'type' => SourceType::Exchange, 'is_active' => true]);
        $fyers = DataSource::create(['code' => 'fyers', 'name' => 'Fyers', 'type' => SourceType::Broker, 'is_active' => true]);

        $rows = [
            [$exness, 'XAUUSD', 'Gold vs USD', MarketType::Metal, 3, '0.001', '100', 'XAU', 'USD'],
            [$exness, 'EURUSD', 'Euro vs USD', MarketType::Forex, 5, '0.00001', '100000', 'EUR', 'USD'],
            [$exness, 'USDJPY', 'USD vs Yen', MarketType::Forex, 3, '0.001', '100000', 'USD', 'JPY'],
            [$binance, 'BTCUSDT', 'Bitcoin vs USDT', MarketType::Crypto, 2, '0.01', '1', 'BTC', 'USDT'],
            [$fyers, 'NSE:RELIANCE-EQ', 'Reliance Industries', MarketType::Equity, 1, '0.1', '1', null, 'INR'],
            [$fyers, 'NSE:NIFTY26JUN25000CE', 'Nifty Call Option', MarketType::Options, 2, '0.05', '1', null, 'INR'],
        ];

        foreach ($rows as [$source, $code, $name, $market, $digits, $tick, $contract, $base, $quote]) {
            Symbol::create([
                'data_source_id' => $source->id,
                'code' => $code,
                'provider_symbol' => $code,
                'name' => $name,
                'market_type' => $market,
                'digits' => $digits,
                'point' => $tick,
                'tick_size' => $tick,
                'contract_size' => $contract,
                'base_currency' => $base,
                'quote_currency' => $quote,
                'is_active' => true,
            ]);
        }
    }

    private function symbol(string $code): Symbol
    {
        return Symbol::query()->where('code', $code)->firstOrFail();
    }

    private function setQuote(string $code, float $bid, float $ask): void
    {
        $symbol = $this->symbol($code);

        MarketQuote::query()->updateOrCreate(
            ['symbol_id' => $symbol->id],
            [
                'bid' => number_format($bid, 8, '.', ''),
                'ask' => number_format($ask, 8, '.', ''),
                'spread' => number_format(round($ask - $bid, 8), 8, '.', ''),
                'source' => 'test',
                'quoted_at' => now()->utc(),
            ]
        );
    }

    private function usdAccount(User $user, array $overrides = []): TradingAccount
    {
        return app(PaperAccountService::class)->create($user, array_merge([
            'name' => 'Order Engine USD',
            'purpose' => 'Testing',
            'currency' => 'USD',
            'starting_balance' => 10000,
            'leverage' => 100,
            'allowed_symbols' => ['XAUUSD', 'EURUSD', 'USDJPY', 'BTCUSDT'],
        ], $overrides));
    }

    private function inrAccount(User $user, array $overrides = []): TradingAccount
    {
        return app(PaperAccountService::class)->create($user, array_merge([
            'name' => 'Order Engine INR',
            'purpose' => 'Testing Fyers',
            'currency' => 'INR',
            'starting_balance' => 100000,
            'allowed_markets' => ['equity'],
        ], $overrides));
    }

    private function orders(): PaperOrderService
    {
        return app(PaperOrderService::class);
    }

    private function snapshot(TradingAccount $account): array
    {
        return app(PaperAccountSnapshot::class)->for($account->fresh());
    }

    private function expectValidation(callable $callback, string $field): ValidationException
    {
        try {
            $callback();
            $this->fail('Expected validation error for ' . $field);
        } catch (ValidationException $e) {
            $this->assertTrue($e->validator->errors()->has($field), 'Expected error on ' . $field . ', got: ' . json_encode($e->errors()));

            return $e;
        }
    }

    public function test_market_buy_fills_at_ask_and_opens_position_with_margin_and_floating_pnl(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $position = $this->orders()->placeMarketOrder($user, $account, [
            'symbol' => 'XAUUSD',
            'side' => 'buy',
            'qty' => 0.10,
            'sl_price' => 2645.00,
            'tp_price' => 2660.00,
            'client_order_id' => 'deck-1',
        ]);

        $this->assertSame('open', $position->status);
        $this->assertSame('buy', $position->side);
        $this->assertSame(0.1, (float) $position->qty);
        $this->assertSame(2650.0, (float) $position->entry_price);
        $this->assertSame(2645.0, (float) $position->sl_price);
        $this->assertSame(2660.0, (float) $position->tp_price);
        $this->assertSame('265.00', $position->margin_used);

        $order = PaperOrder::query()->findOrFail($position->order_id);
        $this->assertSame('market', $order->type);
        $this->assertSame('filled', $order->status);
        $this->assertSame(2650.0, (float) $order->filled_price);
        $this->assertSame('deck-1', $order->client_order_id);
        $this->assertNotNull($order->filled_at);

        $fill = PaperFill::query()->where('position_id', $position->id)->firstOrFail();
        $this->assertSame('open', $fill->kind);
        $this->assertSame('buy', $fill->side);
        $this->assertSame(2650.0, (float) $fill->price);
        $this->assertSame(0.5, (float) $fill->spread);

        $snapshot = $this->snapshot($account);
        $this->assertSame(10000.0, $snapshot['balance']);
        $this->assertSame(-5.0, $snapshot['floating_pnl']); // (bid 2649.50 - entry 2650.00) * 0.10 * 100
        $this->assertSame(9995.0, $snapshot['equity']);
        $this->assertSame(265.0, $snapshot['margin_used']);
        $this->assertSame(9730.0, $snapshot['free_margin']);
        $this->assertSame(1, $snapshot['open_positions']);
        $this->assertSame(3771.7, $snapshot['margin_level']);
        $this->assertSame(9995.0, (float) $account->fresh()->equity);
        $this->assertSame('10000.00', $account->fresh()->balance);

        $events = TradeEvent::query()->where('trading_account_id', $account->id)->pluck('event_type')->all();
        $this->assertContains('order.filled', $events);
        $this->assertContains('position.opened', $events);
    }

    public function test_market_sell_fills_at_bid_and_floating_pnl_uses_ask(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $position = $this->orders()->placeMarketOrder($user, $account, [
            'symbol' => 'XAUUSD',
            'side' => 'sell',
            'qty' => 0.10,
        ]);

        $this->assertSame('sell', $position->side);
        $this->assertSame(2649.5, (float) $position->entry_price);
        $this->assertSame('264.95', $position->margin_used); // 0.1 * 100 * 2649.5 / 100
        $this->assertNull($position->sl_price);
        $this->assertNull($position->tp_price);

        $snapshot = $this->snapshot($account);
        $this->assertSame(-5.0, $snapshot['floating_pnl']); // (2649.50 - ask 2650.00) * 0.10 * 100
        $this->assertSame(9995.0, $snapshot['equity']);
        $this->assertSame(264.95, $snapshot['margin_used']);
    }

    public function test_qty_validation_enforces_lot_step_and_min_max(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.015]), 'qty');
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0]), 'qty');
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 300]), 'qty');
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01, 'type' => 'limit']), 'type');
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'NOPE', 'side' => 'buy', 'qty' => 0.01]), 'symbol');

        // Per-symbol spec override tightens min/max.
        InstrumentSpec::create(['symbol_id' => $this->symbol('XAUUSD')->id, 'lot_min' => 1, 'lot_max' => 10, 'lot_step' => 1]);
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.5]), 'qty');

        $this->assertSame(0, PaperOrder::query()->count());
        $this->assertSame(0, PaperPosition::query()->count());
        $this->assertGreaterThanOrEqual(5, TradeEvent::query()->where('event_type', 'order.rejected')->count());
    }

    public function test_order_rejects_symbols_outside_account_scope_and_archived_account(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user, ['allowed_symbols' => ['XAUUSD']]);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);
        $this->setQuote('EURUSD', 1.08420, 1.08430);

        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'EURUSD', 'side' => 'buy', 'qty' => 0.01]), 'symbol');
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'NSE:RELIANCE-EQ', 'side' => 'buy', 'qty' => 1]), 'symbol');

        $inr = $this->inrAccount($user, ['allowed_markets' => ['equity']]);
        $this->setQuote('NSE:RELIANCE-EQ', 2500.0, 2500.1);
        $this->setQuote('NSE:NIFTY26JUN25000CE', 120.0, 120.5);

        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $inr, ['symbol' => 'NSE:NIFTY26JUN25000CE', 'side' => 'buy', 'qty' => 1]), 'symbol');
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $inr, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01]), 'symbol');

        // Archived account cannot trade.
        $archived = $this->usdAccount($user, ['name' => 'Archived One']);
        app(PaperAccountService::class)->archive($user, $archived);
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $archived, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01]), 'account');

        // Another trader cannot trade this account.
        $other = $this->trader();
        try {
            $this->orders()->placeMarketOrder($other, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01]);
            $this->fail('Expected authorization error');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->assertSame(0, PaperPosition::query()->count());
    }

    public function test_order_rejects_when_quote_missing_or_margin_insufficient(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user, ['starting_balance' => 100]);

        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01]), 'symbol');

        $this->setQuote('XAUUSD', 2649.50, 2650.00);
        // Margin for 0.5 lot = 0.5 * 100 * 2650 / 100 = 1325 > free margin 100.
        $error = $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.5]), 'margin');
        $this->assertStringContainsString('Free margin kam hai', $error->getMessage());
        $this->assertSame(0, PaperPosition::query()->count());

        // SL/TP direction checks for buy.
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01, 'sl_price' => 2660]), 'sl_price');
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01, 'tp_price' => 2640]), 'tp_price');
        // SL/TP direction checks for sell.
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'sell', 'qty' => 0.01, 'sl_price' => 2640]), 'sl_price');
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'sell', 'qty' => 0.01, 'tp_price' => 2660]), 'tp_price');
    }

    public function test_positions_stack_up_to_200_per_symbol_and_201st_is_rejected(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user, ['starting_balance' => 1000000, 'leverage' => 100]);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        for ($i = 0; $i < 200; $i++) {
            $this->orders()->placeMarketOrder($user, $account, [
                'symbol' => 'XAUUSD',
                'side' => 'buy',
                'qty' => 0.01,
                'client_order_id' => 'stack-' . $i,
            ]);
        }

        $this->assertSame(200, PaperPosition::query()->where('trading_account_id', $account->id)->where('status', 'open')->count());

        $error = $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01]), 'symbol');
        $this->assertStringContainsString('maximum 200 open positions', $error->getMessage());
        $this->assertSame(200, PaperPosition::query()->where('trading_account_id', $account->id)->count());

        $snapshot = $this->snapshot($account);
        $this->assertSame(200, $snapshot['open_positions']);
        $this->assertSame(5300.0, $snapshot['margin_used']); // 200 × (0.01 × 100 × 2650 / 100 = 26.50)

        // A different symbol still has its own 200 cap.
        $this->setQuote('EURUSD', 1.08420, 1.08430);
        $eurPosition = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'EURUSD', 'side' => 'buy', 'qty' => 0.01]);
        $this->assertSame('EURUSD', $eurPosition->symbol->code);
    }

    public function test_close_position_realizes_pnl_and_updates_balance_ledger_and_fills(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $position = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10, 'sl_price' => 2645.0, 'tp_price' => 2660.0]);

        $this->setQuote('XAUUSD', 2655.00, 2655.50);
        $closed = $this->orders()->closePosition($user, $position);

        $this->assertSame('closed', $closed->status);
        $this->assertSame('manual', $closed->close_reason);
        $this->assertSame(2655.0, (float) $closed->close_price);
        $this->assertSame('50.00', $closed->realized_pnl);
        $this->assertNotNull($closed->closed_at);

        $fill = PaperFill::query()->where('position_id', $closed->id)->where('kind', 'close')->firstOrFail();
        $this->assertSame('sell', $fill->side);
        $this->assertSame(2655.0, (float) $fill->price);
        $this->assertSame('50.00', $fill->realized_pnl);
        $this->assertSame('manual', $fill->reason);

        $ledger = PaperLedgerEntry::query()->where('trading_account_id', $account->id)->firstOrFail();
        $this->assertSame('realized_pnl', $ledger->type);
        $this->assertSame('50.00', $ledger->amount);
        $this->assertSame('10050.00', $ledger->balance_after);

        $account->refresh();
        $this->assertSame('10050.00', $account->balance);
        $this->assertSame('10050.00', $account->equity);

        $snapshot = $this->snapshot($account);
        $this->assertSame(0, $snapshot['open_positions']);
        $this->assertSame(0.0, $snapshot['margin_used']);
        $this->assertSame(0.0, $snapshot['floating_pnl']);
        $this->assertNull($snapshot['margin_level']);
        $this->assertSame(10050.0, $snapshot['free_margin']);

        $closedEvent = TradeEvent::query()->where('event_type', 'position.closed')->firstOrFail();
        $this->assertSame('manual', $closedEvent->payload['reason']);
        $this->assertEquals(50.0, $closedEvent->payload['realized_pnl']);

        // Already closed → validation error.
        $this->expectValidation(fn () => $this->orders()->closePosition($user, $closed), 'position');
    }

    public function test_short_position_close_profit_is_correct(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2650.00, 2650.50);

        $position = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'sell', 'qty' => 0.10]);
        $this->assertSame(2650.0, (float) $position->entry_price);

        $this->setQuote('XAUUSD', 2644.50, 2645.00);
        $closed = $this->orders()->closePosition($user, $position);

        $this->assertSame(2645.0, (float) $closed->close_price); // short closes at ask
        $this->assertSame('50.00', $closed->realized_pnl); // (2650 - 2645) * 0.1 * 100
        $this->assertSame('10050.00', $account->fresh()->balance);
    }

    public function test_close_all_closes_symbol_positions_and_totals_pnl(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2650.00, 2650.50);
        $this->setQuote('EURUSD', 1.08420, 1.08430);

        $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.02]); // entry 2650.50
        $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.03]); // entry 2650.50
        $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'sell', 'qty' => 0.01]); // entry 2650.00
        $eur = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'EURUSD', 'side' => 'buy', 'qty' => 0.01]); // entry 1.08430

        // Gold rises to bid 2651.00 / ask 2651.50.
        $this->setQuote('XAUUSD', 2651.00, 2651.50);

        $result = $this->orders()->closeAllPositions($user, $account, 'XAUUSD');

        // buy 0.02: +0.50 * 0.02 * 100 = +1.00; buy 0.03: +1.50; sell 0.01: (2650 - 2651.50) * 0.01 * 100 = -1.50 → total +1.00
        $this->assertSame(3, $result['closed']);
        $this->assertSame(1.0, $result['total_pnl']);
        $this->assertSame(3, PaperPosition::query()->where('trading_account_id', $account->id)->where('status', 'closed')->where('close_reason', 'close_all')->count());

        // EURUSD position untouched.
        $this->assertSame('open', $eur->fresh()->status);
        $this->assertSame(1, $result['snapshot']['open_positions']);

        $account->refresh();
        $this->assertSame('10001.00', $account->balance);
        $this->assertSame(3, PaperLedgerEntry::query()->where('trading_account_id', $account->id)->count());

        // Close remaining (account-wide, no symbol filter).
        $remaining = $this->orders()->closeAllPositions($user, $account);
        $this->assertSame(1, $remaining['closed']);
        $this->assertSame(0, $remaining['snapshot']['open_positions']);

        // Nothing open → zero result.
        $empty = $this->orders()->closeAllPositions($user, $account);
        $this->assertSame(0, $empty['closed']);
        $this->assertSame(0.0, $empty['total_pnl']);
    }

    public function test_modify_protection_validates_direction_and_updates_position(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $position = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10]);

        $updated = $this->orders()->modifyProtection($user, $position, ['sl_price' => 2645.00, 'tp_price' => 2660.00]);
        $this->assertSame(2645.0, (float) $updated->sl_price);
        $this->assertSame(2660.0, (float) $updated->tp_price);

        $event = TradeEvent::query()->where('event_type', 'position.protection_updated')->firstOrFail();
        $this->assertNull($event->payload['old_sl']);
        $this->assertEquals(2645.0, $event->payload['new_sl']);

        // Long: SL must be below current bid 2649.50, TP above it.
        $this->expectValidation(fn () => $this->orders()->modifyProtection($user, $position, ['sl_price' => 2655.0]), 'sl_price');
        $this->expectValidation(fn () => $this->orders()->modifyProtection($user, $position, ['tp_price' => 2640.0]), 'tp_price');

        // Remove SL, keep TP.
        $removed = $this->orders()->modifyProtection($user, $position, ['sl_price' => null]);
        $this->assertNull($removed->sl_price);
        $this->assertSame(2660.0, (float) $removed->tp_price);

        // Short: SL above current ask 2650.00, TP below it.
        $short = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'sell', 'qty' => 0.10]);
        $shortUpdated = $this->orders()->modifyProtection($user, $short, ['sl_price' => 2655.0, 'tp_price' => 2635.0]);
        $this->assertSame(2655.0, (float) $shortUpdated->sl_price);
        $this->assertSame(2635.0, (float) $shortUpdated->tp_price);
        $this->expectValidation(fn () => $this->orders()->modifyProtection($user, $short, ['sl_price' => 2640.0]), 'sl_price');
        $this->expectValidation(fn () => $this->orders()->modifyProtection($user, $short, ['tp_price' => 2660.0]), 'tp_price');

        // Closed positions cannot be modified.
        $this->setQuote('XAUUSD', 2630.00, 2630.50);
        $closed = $this->orders()->closePosition($user, $short);
        $this->expectValidation(fn () => $this->orders()->modifyProtection($user, $closed, ['tp_price' => 2600.0]), 'position');
    }

    public function test_engine_triggers_sl_tp_and_updates_equity_cache(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $a = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10, 'sl_price' => 2645.0, 'tp_price' => 2660.0]);
        $b = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10, 'sl_price' => 2640.0, 'tp_price' => 2670.0]);

        $engine = app(PaperMatchingEngine::class);

        // Gold slips to 2644.00/2644.50 → position A hits SL (bid <= 2645), fills at bid 2644.00.
        $this->setQuote('XAUUSD', 2644.00, 2644.50);
        $stats = $engine->markAccount($account);
        $this->assertSame(1, $stats['sl_triggered']);
        $this->assertSame(0, $stats['tp_triggered']);

        $a->refresh();
        $this->assertSame('closed', $a->status);
        $this->assertSame('sl_hit', $a->close_reason);
        $this->assertSame(2644.0, (float) $a->close_price);
        $this->assertSame('-60.00', $a->realized_pnl); // (2644 - 2650) * 10

        $b->refresh();
        $this->assertSame('open', $b->status);

        // Balance 10000 - 60 = 9940; floating B = (2644 - 2650) * 10 = -60 → equity 9880.
        $account->refresh();
        $this->assertSame('9940.00', $account->balance);
        $this->assertSame('9880.00', $account->equity);

        // Gold rallies to 2671.00/2671.50 → position B hits TP (bid >= 2670), fills at bid 2671.00.
        $this->setQuote('XAUUSD', 2671.00, 2671.50);
        $stats = $engine->markAccount($account);
        $this->assertSame(1, $stats['tp_triggered']);

        $b->refresh();
        $this->assertSame('closed', $b->status);
        $this->assertSame('tp_hit', $b->close_reason);
        $this->assertSame('210.00', $b->realized_pnl); // (2671 - 2650) * 10

        $account->refresh();
        $this->assertSame('10150.00', $account->balance);
        $this->assertSame('10150.00', $account->equity);

        // Short TP: price falls to ask 2639.00 (<= 2640) → exit at ask.
        $this->setQuote('XAUUSD', 2650.00, 2650.50);
        $short = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'sell', 'qty' => 0.10, 'sl_price' => 2655.0, 'tp_price' => 2640.0]);
        $this->setQuote('XAUUSD', 2638.50, 2639.00);
        $stats = $engine->markAccount($account);
        $this->assertSame(1, $stats['tp_triggered']);

        $short->refresh();
        $this->assertSame('tp_hit', $short->close_reason);
        $this->assertSame(2639.0, (float) $short->close_price);
        $this->assertSame('110.00', $short->realized_pnl); // (2650 - 2639) * 0.1 * 100

        // Scheduler entry point works too.
        $this->artisan('paper:mark-to-market')
            ->expectsOutputToContain('Paper mark-to-market:')
            ->assertSuccessful();
    }

    public function test_stop_out_closes_all_positions_below_50_percent_margin_level(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user, ['starting_balance' => 1000, 'leverage' => 200]);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        // 0.5 lot * 100 oz * 2650 / 200 = 662.50 margin; free margin 337.50 → allowed.
        $position = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.50]);
        $this->assertSame('662.50', $position->margin_used);

        $engine = app(PaperMatchingEngine::class);

        // Small dip: equity 975 vs margin 662.50 → 147% margin level → no stop-out.
        $this->setQuote('XAUUSD', 2649.00, 2649.50);
        $stats = $engine->markAccount($account);
        $this->assertSame(0, $stats['stop_out']);
        $this->assertSame('open', $position->fresh()->status);

        // Crash to 2636.00: floating = (2636 - 2650) * 0.5 * 100 = -700 → equity 300, margin level 45.28% ≤ 50% → stop-out.
        $this->setQuote('XAUUSD', 2636.00, 2636.50);
        $stats = $engine->markAccount($account);
        $this->assertSame(1, $stats['stop_out']);
        $this->assertSame(1, $stats['closed']);

        $position->refresh();
        $this->assertSame('closed', $position->status);
        $this->assertSame('stop_out', $position->close_reason);
        $this->assertSame(2636.0, (float) $position->close_price);
        $this->assertSame('-700.00', $position->realized_pnl);

        $account->refresh();
        $this->assertSame('300.00', $account->balance);
        $this->assertSame('300.00', $account->equity);
        $this->assertTrue(TradeEvent::query()->where('event_type', 'account.stop_out')->where('trading_account_id', $account->id)->exists());
    }

    public function test_currency_conversion_for_usdjpy_and_inr_fyers_account(): void
    {
        $user = $this->trader();
        $usd = $this->usdAccount($user, ['starting_balance' => 100000]);
        $this->setQuote('USDJPY', 150.000, 150.010);

        $jpy = $this->orders()->placeMarketOrder($user, $usd, ['symbol' => 'USDJPY', 'side' => 'buy', 'qty' => 0.01]);
        $this->assertSame(150.01, (float) $jpy->entry_price);
        $this->assertSame('10.00', $jpy->margin_used); // 0.01 * 100000 * 150.01 / 100 / 150.01

        $snapshot = $this->snapshot($usd);
        $this->assertSame(-0.07, $snapshot['floating_pnl']); // (150.000 - 150.010) * 0.01 * 100000 = -10 JPY / 150 = -$0.0667

        $closed = $this->orders()->closePosition($user, $jpy);
        $this->assertSame('-0.07', $closed->realized_pnl);
        $this->assertSame('99999.93', $usd->fresh()->balance);

        // INR (Fyers) account: 1x fixed leverage, lot step 1, P&L in INR.
        $inr = $this->inrAccount($user);
        $this->setQuote('NSE:RELIANCE-EQ', 2500.0, 2500.1);

        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($user, $inr, ['symbol' => 'NSE:RELIANCE-EQ', 'side' => 'buy', 'qty' => 10.5]), 'qty');

        $position = $this->orders()->placeMarketOrder($user, $inr, ['symbol' => 'NSE:RELIANCE-EQ', 'side' => 'buy', 'qty' => 10]);
        $this->assertSame(2500.1, (float) $position->entry_price);
        $this->assertSame('25001.00', $position->margin_used); // 10 shares * 2500.10 / 1x

        $inrSnapshot = $this->snapshot($inr);
        $this->assertSame('INR', $inrSnapshot['currency']);
        $this->assertSame(-1.0, $inrSnapshot['floating_pnl']); // (2500.0 - 2500.1) * 10

        $this->setQuote('NSE:RELIANCE-EQ', 2502.0, 2502.1);
        $inrClosed = $this->orders()->closePosition($user, $position);
        $this->assertSame('19.00', $inrClosed->realized_pnl); // (2502.0 - 2500.1) * 10
        $this->assertSame('100019.00', $inr->fresh()->balance);
    }

    public function test_client_order_id_is_idempotent_against_duplicate_taps(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $first = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01, 'client_order_id' => 'tap-abc-1']);
        $second = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01, 'client_order_id' => 'tap-abc-1']);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, PaperOrder::query()->where('trading_account_id', $account->id)->count());
        $this->assertSame(1, PaperPosition::query()->where('trading_account_id', $account->id)->count());
    }

    public function test_account_is_not_flat_while_positions_open_so_archive_and_reset_are_blocked(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $position = $this->orders()->placeMarketOrder($user, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01]);

        $this->assertFalse($account->fresh()->isFlat());

        $service = app(PaperAccountService::class);
        $this->expectValidation(fn () => $service->archive($user, $account->fresh()), 'account');
        $this->expectValidation(fn () => $service->reset($user, $account->fresh()), 'account');

        $this->orders()->closePosition($user, $position);
        $this->assertTrue($account->fresh()->isFlat());
        $service->archive($user, $account->fresh());
        $this->assertSame('archived', $account->fresh()->status);
    }

    public function test_instrument_spec_defaults_and_fast_entry_sl_tp_suggestions(): void
    {
        $specs = app(InstrumentSpecService::class);

        $gold = $specs->for($this->symbol('XAUUSD'));
        $this->assertSame(0.01, $gold['lot_min']);
        $this->assertSame(200.0, $gold['lot_max']);
        $this->assertSame(0.01, $gold['lot_step']);
        $this->assertSame(200, $gold['max_positions']);
        $this->assertSame(5.0, $gold['default_sl_distance']);
        $this->assertSame(2.0, $gold['default_tp_rr']);
        $this->assertSame(100.0, $gold['contract_size']);

        $suggested = $specs->defaultProtection($this->symbol('XAUUSD'), 'buy', 2650.0);
        $this->assertSame(2645.0, $suggested['sl']);
        $this->assertSame(2660.0, $suggested['tp']);
        $sold = $specs->defaultProtection($this->symbol('XAUUSD'), 'sell', 2650.0);
        $this->assertSame(2655.0, $sold['sl']);
        $this->assertSame(2640.0, $sold['tp']);

        $reliance = $specs->for($this->symbol('NSE:RELIANCE-EQ'));
        $this->assertSame(1.0, $reliance['lot_min']);
        $this->assertSame(1.0, $reliance['lot_step']);
        $this->assertSame(100000.0, $reliance['lot_max']);

        // DB override wins over config defaults.
        InstrumentSpec::create(['symbol_id' => $this->symbol('XAUUSD')->id, 'lot_min' => 0.05, 'lot_max' => 50, 'lot_step' => 0.05, 'max_positions' => 2, 'default_sl_distance' => 10, 'default_tp_rr' => 3]);
        $override = $specs->for($this->symbol('XAUUSD'));
        $this->assertSame(0.05, $override['lot_min']);
        $this->assertSame(50.0, $override['lot_max']);
        $this->assertSame(0.05, $override['lot_step']);
        $this->assertSame(2, $override['max_positions']);
        $this->assertSame(10.0, $override['default_sl_distance']);
        $this->assertSame(3.0, $override['default_tp_rr']);
    }

    public function test_snapshot_includes_instrument_spec_quote_and_sl_tp_suggestions_for_deck(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user, ['allowed_symbols' => ['XAUUSD']]);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);
        $this->setQuote('EURUSD', 1.08420, 1.08430);

        $response = $this->actingAs($user)->getJson("/trader/paper/accounts/{$account->account_no}?symbol=XAUUSD");
        $response->assertOk()
            ->assertJsonPath('instrument.code', 'XAUUSD')
            ->assertJsonPath('instrument.available', true)
            ->assertJsonPath('instrument.allowed', true)
            ->assertJsonPath('instrument.digits', 3)
            ->assertJsonPath('instrument.lot_min', 0.01)
            ->assertJsonPath('instrument.lot_max', 200)
            ->assertJsonPath('instrument.lot_step', 0.01)
            ->assertJsonPath('instrument.max_positions', 200)
            ->assertJsonPath('instrument.bid', 2649.5)
            ->assertJsonPath('instrument.ask', 2650)
            ->assertJsonPath('instrument.price_step', 0.01)
            ->assertJsonPath('instrument.suggestions.sl', 2644.75) // mid 2649.75 - 5.00
            ->assertJsonPath('instrument.suggestions.tp', 2659.75) // mid 2649.75 + 10.00
            ->assertJsonPath('instrument.suggestions_by_side.buy.sl', 2644.75)
            ->assertJsonPath('instrument.suggestions_by_side.buy.tp', 2659.75)
            ->assertJsonPath('instrument.suggestions_by_side.sell.sl', 2654.75) // mid + 5.00
            ->assertJsonPath('instrument.suggestions_by_side.sell.tp', 2639.75); // mid - 10.00

        // Symbol outside account scope → spec still returned, allowed=false.
        $this->actingAs($user)->getJson("/trader/paper/accounts/{$account->account_no}?symbol=EURUSD")
            ->assertOk()
            ->assertJsonPath('instrument.code', 'EURUSD')
            ->assertJsonPath('instrument.allowed', false);

        // Unknown symbol → available=false and trading blocked.
        $this->actingAs($user)->getJson("/trader/paper/accounts/{$account->account_no}?symbol=UNKNOWN")
            ->assertOk()
            ->assertJsonPath('instrument.available', false)
            ->assertJsonPath('instrument.allowed', false);
    }

    public function test_chart_page_bootstrap_exposes_paper_accounts_without_provider_details(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user, ['name' => 'Chart Deck Account']);

        $response = $this->actingAs($user)->get(route('trader.chart'));
        $response->assertOk()
            ->assertSee('data-chart-fast-entry-deck', false)
            ->assertSee('Fast Entry', false)
            ->assertSee($account->account_no, false);

        $html = $response->getContent();
        preg_match('/data-chart-config="([^"]*)"/', $html, $matches);
        $config = json_decode(html_entity_decode($matches[1] ?? '{}', ENT_QUOTES), true);

        $this->assertArrayHasKey('paper', $config);
        $this->assertSame(url('/trader/paper/accounts'), $config['paper']['apiBase']);
        $this->assertSame($account->account_no, $config['paper']['accounts'][0]['account_no']);
        $this->assertSame('Chart Deck Account', $config['paper']['accounts'][0]['name']);
        $this->assertArrayNotHasKey('provider_account_ref', $config['paper']['accounts'][0]);
        $this->assertArrayNotHasKey('provider_meta', $config['paper']['accounts'][0]);
    }

    public function test_api_places_lists_protects_and_closes_positions_without_provider_leaks(): void
    {
        $user = $this->trader();
        $account = $this->usdAccount($user);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $create = $this->actingAs($user)->postJson("/trader/paper/accounts/{$account->account_no}/orders", [
            'symbol' => 'XAUUSD',
            'side' => 'buy',
            'qty' => 0.10,
            'sl_price' => 2645.00,
            'tp_price' => 2660.00,
            'client_order_id' => 'api-1',
        ]);

        $create->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('position.symbol', 'XAUUSD')
            ->assertJsonPath('position.side', 'buy')
            ->assertJsonPath('snapshot.balance', 10000)
            ->assertJsonPath('snapshot.equity', 9995)
            ->assertJsonPath('snapshot.open_positions', 1);

        $positionId = $create->json('position.id');

        $list = $this->actingAs($user)->getJson("/trader/paper/accounts/{$account->account_no}");
        $list->assertOk()
            ->assertJsonPath('account_no', $account->account_no)
            ->assertJsonPath('open_positions', 1)
            ->assertJsonStructure(['balance', 'equity', 'floating_pnl', 'margin_used', 'free_margin', 'margin_level', 'positions']);

        foreach (['simulated', 'provider', 'account_provider_bindings', 'Exness'] as $secret) {
            $this->assertStringNotContainsString($secret, $create->getContent());
            $this->assertStringNotContainsString($secret, $list->getContent());
        }

        // Invalid lot step → 422 with field error.
        $this->actingAs($user)->postJson("/trader/paper/accounts/{$account->account_no}/orders", ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.015])
            ->assertStatus(422)
            ->assertJsonValidationErrors('qty');

        // Modify protection.
        $this->actingAs($user)->patchJson("/trader/paper/accounts/{$account->account_no}/positions/{$positionId}/protection", ['sl_price' => 2646.00])
            ->assertOk()
            ->assertJsonPath('position.sl_price', 2646)
            ->assertJsonPath('position.tp_price', 2660);

        // Close position.
        $this->setQuote('XAUUSD', 2655.00, 2655.50);
        $this->actingAs($user)->postJson("/trader/paper/accounts/{$account->account_no}/positions/{$positionId}/close")
            ->assertOk()
            ->assertJsonPath('position.status', 'closed')
            ->assertJsonPath('position.realized_pnl', 50)
            ->assertJsonPath('snapshot.balance', 10050)
            ->assertJsonPath('snapshot.open_positions', 0);

        // Close-all endpoint.
        $this->actingAs($user)->postJson("/trader/paper/accounts/{$account->account_no}/positions/close-all", ['symbol' => 'XAUUSD'])
            ->assertOk()
            ->assertJsonPath('closed', 0)
            ->assertJsonPath('total_pnl', 0);

        // Another trader gets 404 (existence hidden) and guests cannot access.
        $other = $this->trader();
        $this->actingAs($other)->getJson("/trader/paper/accounts/{$account->account_no}")->assertNotFound();
        $this->actingAs($other)->postJson("/trader/paper/accounts/{$account->account_no}/orders", ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01])->assertNotFound();
        auth()->logout();
        $this->getJson("/trader/paper/accounts/{$account->account_no}")->assertUnauthorized();
    }
}
