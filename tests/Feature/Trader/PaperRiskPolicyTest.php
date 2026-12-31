<?php

namespace Tests\Feature\Trader;

use App\Enums\MarketType;
use App\Enums\SourceType;
use App\Models\DataSource;
use App\Models\MarketQuote;
use App\Models\PaperOrder;
use App\Models\PaperPosition;
use App\Models\RiskPolicy;
use App\Models\RiskPolicyAudit;
use App\Models\Symbol;
use App\Models\TradeEvent;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Trading\PaperAccountService;
use App\Services\Trading\PaperMatchingEngine;
use App\Services\Trading\PaperOrderService;
use App\Services\Trading\RiskPolicyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaperRiskPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedUniverse();
    }

    private function user(string $role = 'trader', array $overrides = []): User
    {
        return User::create(array_merge([
            'first_name' => ucfirst($role),
            'last_name' => 'Tester',
            'email' => $role.'-'.uniqid().'@example.test',
            'username' => $role.uniqid(),
            'password' => Hash::make('RiskTest!2345'),
            'role' => $role,
            'status' => 'active',
            'ai_access_enabled' => true,
        ], $overrides));
    }

    private function seedUniverse(): void
    {
        $exness = DataSource::create(['code' => 'exness', 'name' => 'Exness', 'type' => SourceType::Broker, 'is_active' => true]);

        $rows = [
            [$exness, 'XAUUSD', 'Gold vs USD', MarketType::Metal, 3, '0.001', '100', 'XAU', 'USD'],
            [$exness, 'EURUSD', 'Euro vs USD', MarketType::Forex, 5, '0.00001', '100000', 'EUR', 'USD'],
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

    private function setQuote(string $code, float $bid, float $ask): void
    {
        $symbol = Symbol::query()->where('code', $code)->firstOrFail();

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

    private function account(User $user, array $overrides = []): TradingAccount
    {
        return app(PaperAccountService::class)->create($user, array_merge([
            'name' => 'Risk Policy USD',
            'purpose' => 'Risk testing',
            'currency' => 'USD',
            'starting_balance' => 10000,
            'leverage' => 100,
            'allowed_symbols' => ['XAUUSD', 'EURUSD'],
        ], $overrides));
    }

    private function risk(): RiskPolicyService
    {
        return app(RiskPolicyService::class);
    }

    private function orders(): PaperOrderService
    {
        return app(PaperOrderService::class);
    }

    private function expectValidation(callable $callback, string $field): ValidationException
    {
        try {
            $callback();
            $this->fail('Expected validation error for '.$field);
        } catch (ValidationException $e) {
            $this->assertTrue($e->validator->errors()->has($field), 'Expected error on '.$field.', got: '.json_encode($e->errors()));

            return $e;
        }
    }

    public function test_policy_hierarchy_defaults_platform_and_trader_tightening_with_audit(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();

        $defaults = $this->risk()->effectiveFor($trader);
        $this->assertSame(200, $defaults['max_positions_per_symbol']);
        $this->assertSame(2000, $defaults['max_positions_per_account']);
        $this->assertNull($defaults['max_lot_per_order']);
        $this->assertNull($defaults['max_risk_per_trade_pct']);
        $this->assertFalse($defaults['require_stop_loss']);

        // Platform hard caps (admin).
        $platform = $this->risk()->update($admin, null, [
            'max_lot_per_order' => 2.0,
            'max_risk_per_trade_pct' => 5.0,
            'max_margin_usage_pct' => 80,
            'max_positions_per_account' => 100,
            'max_positions_per_symbol' => 25,
            'max_pending_orders_per_symbol' => 10,
            'require_stop_loss' => true,
        ], 'Platform hard caps');

        $this->assertSame('platform', $platform->scope);
        $this->assertNull($platform->user_id);

        $effective = $this->risk()->effectiveFor($trader);
        $this->assertSame(2.0, $effective['max_lot_per_order']);
        $this->assertSame(5.0, $effective['max_risk_per_trade_pct']);
        $this->assertSame(80.0, $effective['max_margin_usage_pct']);
        $this->assertSame(100, $effective['max_positions_per_account']);
        $this->assertSame(25, $effective['max_positions_per_symbol']);
        $this->assertSame(10, $effective['max_pending_orders_per_symbol']);
        $this->assertTrue($effective['require_stop_loss']);

        // Trader tries to loosen caps → must stay at platform caps.
        $this->risk()->update($trader, $trader, [
            'max_lot_per_order' => 10,
            'max_risk_per_trade_pct' => 9,
            'max_margin_usage_pct' => 95,
            'max_positions_per_account' => 500,
            'require_stop_loss' => false,
        ], 'Trying to loosen');

        $effective = $this->risk()->effectiveFor($trader);
        $this->assertSame(2.0, $effective['max_lot_per_order']);
        $this->assertSame(5.0, $effective['max_risk_per_trade_pct']);
        $this->assertSame(80.0, $effective['max_margin_usage_pct']);
        $this->assertSame(100, $effective['max_positions_per_account']);
        $this->assertTrue($effective['require_stop_loss']);

        // Trader personal override can tighten further.
        $this->risk()->update($trader, $trader, [
            'max_lot_per_order' => 0.5,
            'max_risk_per_trade_pct' => 1.5,
            'max_positions_per_account' => 20,
            'max_pending_orders_per_account' => 15,
        ], 'Personal stricter limits');

        $effective = $this->risk()->effectiveFor($trader);
        $this->assertSame(0.5, $effective['max_lot_per_order']);
        $this->assertSame(1.5, $effective['max_risk_per_trade_pct']);
        $this->assertSame(20, $effective['max_positions_per_account']);
        $this->assertSame(15, $effective['max_pending_orders_per_account']);
        $this->assertSame(10, $effective['max_pending_orders_per_symbol']);
        $this->assertTrue($effective['require_stop_loss']);

        // Audit trail: platform created + 2 trader updates.
        $this->assertSame(3, RiskPolicyAudit::query()->count());
        $platformAudit = RiskPolicyAudit::query()->where('scope', 'platform')->firstOrFail();
        $this->assertSame('created', $platformAudit->action);
        $this->assertNull($platformAudit->old_values);
        $this->assertSame(2.0, (float) $platformAudit->new_values['max_lot_per_order']);
        $this->assertSame($admin->id, $platformAudit->actor_id);
        $this->assertSame('Platform hard caps', $platformAudit->note);

        $traderAudits = RiskPolicyAudit::query()->where('scope', 'trader')->orderBy('id')->get();
        $this->assertCount(2, $traderAudits);
        $this->assertSame($trader->id, $traderAudits[0]->user_id);
        $this->assertSame('updated', $traderAudits[1]->action);
        $this->assertSame(10.0, (float) $traderAudits[1]->old_values['max_lot_per_order']);
        $this->assertSame(0.5, (float) $traderAudits[1]->new_values['max_lot_per_order']);

        // One row per scope.
        $this->assertSame(1, RiskPolicy::query()->where('scope', 'platform')->count());
        $this->assertSame(1, RiskPolicy::query()->where('scope', 'trader')->where('user_id', $trader->id)->count());
    }

    public function test_reset_trader_override_restores_platform_policy_and_audits(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();

        $this->risk()->update($admin, null, ['max_lot_per_order' => 1.0]);
        $this->risk()->update($admin, $trader, ['max_lot_per_order' => 0.2]);
        $this->assertSame(0.2, $this->risk()->effectiveFor($trader)['max_lot_per_order']);

        $this->risk()->resetTrader($admin, $trader, 'Reset personal override');

        $this->assertNull($this->risk()->traderPolicy($trader));
        $this->assertSame(1.0, $this->risk()->effectiveFor($trader)['max_lot_per_order']);

        $reset = RiskPolicyAudit::query()->where('action', 'reset')->firstOrFail();
        $this->assertSame($trader->id, $reset->user_id);
        $this->assertSame($admin->id, $reset->actor_id);
        $this->assertSame(0.2, (float) $reset->old_values['max_lot_per_order']);
        $this->assertNull($reset->new_values);
        $this->assertSame('Reset personal override', $reset->note);
    }

    public function test_market_order_enforces_max_lot_and_position_caps(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();
        $account = $this->account($trader);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);
        $this->setQuote('EURUSD', 1.08420, 1.08430);

        $this->risk()->update($admin, null, ['max_lot_per_order' => 0.50]);
        $e = $this->expectValidation(fn () => $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 1.0]), 'qty');
        $this->assertStringContainsString('Risk policy', $e->getMessage());
        $this->assertStringContainsString('0.5', $e->getMessage());

        $pos = $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.25]);
        $this->assertSame('open', $pos->status);

        // Max open positions per account.
        $this->risk()->update($admin, null, ['max_lot_per_order' => 200, 'max_positions_per_account' => 2]);
        $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'EURUSD', 'side' => 'buy', 'qty' => 0.01]);
        $e = $this->expectValidation(fn () => $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01]), 'account');
        $this->assertStringContainsString('2 open positions', $e->getMessage());

        // Max positions per symbol.
        $this->risk()->update($admin, null, ['max_lot_per_order' => 200, 'max_positions_per_account' => 100, 'max_positions_per_symbol' => 1]);
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.01]), 'symbol');

        // Another trader is unaffected by the first trader's personal override.
        $other = $this->user();
        $otherAccount = $this->account($other);
        $this->risk()->update($admin, $other, ['max_lot_per_order' => 0.05]);
        $this->expectValidation(fn () => $this->orders()->placeMarketOrder($other, $otherAccount, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10]), 'qty');
        $this->assertSame('open', $this->orders()->placeMarketOrder($other, $otherAccount, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.05])->status);
    }

    public function test_require_stop_loss_blocks_orders_without_sl_and_sl_removal_on_modify(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();
        $account = $this->account($trader);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $this->risk()->update($admin, null, ['require_stop_loss' => true]);
        $e = $this->expectValidation(fn () => $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10]), 'sl_price');
        $this->assertStringContainsString('Stop Loss mandatory', $e->getMessage());

        $this->expectValidation(fn () => $this->orders()->placePendingOrder($trader, $account, ['symbol' => 'XAUUSD', 'type' => 'limit', 'side' => 'buy', 'qty' => 0.10, 'price' => 2640.00]), 'sl_price');

        $position = $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10, 'sl_price' => 2645.00, 'tp_price' => 2660.00]);
        $this->assertSame('open', $position->status);

        $e = $this->expectValidation(fn () => $this->orders()->modifyProtection($trader, $position, ['sl_price' => null]), 'sl_price');
        $this->assertStringContainsString('Risk policy', $e->getMessage());
        $this->assertSame(2645.0, (float) $position->fresh()->sl_price);

        // Editing TP only is still allowed while the existing SL stays attached.
        $updated = $this->orders()->modifyProtection($trader, $position, ['tp_price' => 2665.00]);
        $this->assertSame(2665.0, (float) $updated->tp_price);
        $this->assertSame(2645.0, (float) $updated->sl_price);
    }

    public function test_max_risk_per_trade_pct_checks_market_pending_and_protection_modification(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();
        $account = $this->account($trader);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $this->risk()->update($admin, null, ['max_risk_per_trade_pct' => 1.0]);

        // 0.5 lot × 100 oz × 5.00 SL distance = $250 = 2.5% of $10,000 → blocked.
        $e = $this->expectValidation(fn () => $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.50, 'sl_price' => 2645.00]), 'risk');
        $this->assertStringContainsString('1%', $e->getMessage());
        $this->assertStringContainsString('2.50%', $e->getMessage());

        // 0.1 lot → $50 = 0.5% → allowed.
        $position = $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10, 'sl_price' => 2645.00]);
        $this->assertSame('open', $position->status);

        // Pending order uses its limit entry price for the risk check.
        $this->expectValidation(fn () => $this->orders()->placePendingOrder($trader, $account, ['symbol' => 'XAUUSD', 'type' => 'limit', 'side' => 'buy', 'qty' => 0.50, 'price' => 2640.00, 'sl_price' => 2635.00]), 'risk');

        // Moving SL further away than the risk cap allows is rejected on modify.
        $this->expectValidation(fn () => $this->orders()->modifyProtection($trader, $position, ['sl_price' => 2638.00]), 'sl_price');

        // Tighter SL stays within cap.
        $updated = $this->orders()->modifyProtection($trader, $position, ['sl_price' => 2648.00]);
        $this->assertSame(2648.0, (float) $updated->sl_price);

        // Risk-free remo val of SL (no policy require_sl) is still allowed.
        $removed = $this->orders()->modifyProtection($trader, $position, ['sl_price' => null]);
        $this->assertNull($removed->sl_price);
    }

    public function test_max_margin_usage_pct_blocks_excessive_projected_margin(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();
        $account = $this->account($trader);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $this->risk()->update($admin, null, ['max_margin_usage_pct' => 20.0]);

        // 1.0 lot × 100 × 2650 / 100 = $2,650 = 26.5% of $10,000 equity → blocked.
        $e = $this->expectValidation(fn () => $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 1.0]), 'margin');
        $this->assertStringContainsString('26.50%', $e->getMessage());
        $this->assertStringContainsString('20%', $e->getMessage());

        // 0.5 lot = $1,325 = 13.25% → allowed.
        $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.50]);

        // Second 0.5 lot projects 26.5% total → blocked even though free margin is enough.
        $e = $this->expectValidation(fn () => $this->orders()->placeMarketOrder($trader, $account, ['symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.50]), 'margin');
        $this->assertStringContainsString('Risk policy', $e->getMessage());

        // Pending orders are checked against projected margin at placement too.
        $this->expectValidation(fn () => $this->orders()->placePendingOrder($trader, $account, ['symbol' => 'XAUUSD', 'type' => 'limit', 'side' => 'buy', 'qty' => 0.50, 'price' => 2630.00]), 'margin');
    }

    public function test_pending_caps_follow_policy_and_trigger_rechecks_policy(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();
        $account = $this->account($trader);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $this->risk()->update($admin, null, ['max_pending_orders_per_symbol' => 1]);

        $order = $this->orders()->placePendingOrder($trader, $account, [
            'symbol' => 'XAUUSD', 'type' => 'limit', 'side' => 'buy', 'qty' => 0.10, 'price' => 2640.00,
        ]);
        $this->assertSame('pending', $order->status);

        $this->expectValidation(fn () => $this->orders()->placePendingOrder($trader, $account, [
            'symbol' => 'XAUUSD', 'type' => 'limit', 'side' => 'buy', 'qty' => 0.10, 'price' => 2639.00,
        ]), 'symbol');

        // Admin tightens policy while the order is working: trigger re-check cancels instead of filling.
        $this->risk()->update($admin, null, ['max_pending_orders_per_symbol' => 10, 'require_stop_loss' => true]);
        $this->setQuote('XAUUSD', 2639.50, 2640.00);

        $stats = app(PaperMatchingEngine::class)->markAccount($account);
        $this->assertSame(1, $stats['pending_cancelled']);
        $this->assertSame(0, $stats['pending_filled']);

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame(0, PaperPosition::query()->where('trading_account_id', $account->id)->count());

        $event = TradeEvent::query()->where('event_type', 'order.cancelled')->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('risk_stop_loss_required', $event->payload['reason']);
    }

    public function test_trigger_cancels_working_order_when_risk_or_lot_policy_tightened_before_fill(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();
        $account = $this->account($trader);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        // Order rests with SL attached, within default policy.
        $order = $this->orders()->placePendingOrder($trader, $account, [
            'symbol' => 'XAUUSD', 'type' => 'limit', 'side' => 'buy', 'qty' => 0.50, 'price' => 2600.00, 'sl_price' => 2595.00,
        ]);
        $this->assertSame('pending', $order->status);

        // Admin introduces a 1% max risk per trade: 0.5 lot × 5.00 distance = $250 = 2.5% → cancel on trigger.
        $this->risk()->update($admin, null, ['max_risk_per_trade_pct' => 1.0]);
        $this->setQuote('XAUUSD', 2599.50, 2600.00);

        $stats = app(PaperMatchingEngine::class)->markAccount($account);
        $this->assertSame(1, $stats['pending_cancelled']);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, PaperPosition::query()->where('trading_account_id', $account->id)->count());

        $event = TradeEvent::query()->where('event_type', 'order.cancelled')->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('risk_max_risk', $event->payload['reason']);

        // Max lot cap tightened before fill also cancels (risk cap lifted first so placement is allowed).
        $this->risk()->update($admin, null, ['max_risk_per_trade_pct' => null, 'max_lot_per_order' => null]);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $order2 = $this->orders()->placePendingOrder($trader, $account, [
            'symbol' => 'XAUUSD', 'type' => 'limit', 'side' => 'buy', 'qty' => 0.50, 'price' => 2600.00,
        ]);
        $this->assertSame('pending', $order2->status);

        $this->risk()->update($admin, null, ['max_lot_per_order' => 0.10]);
        $this->setQuote('XAUUSD', 2599.50, 2600.00);

        app(PaperMatchingEngine::class)->markAccount($account);
        $this->assertSame('cancelled', $order2->fresh()->status);
        $event2 = TradeEvent::query()->where('event_type', 'order.cancelled')->where('order_id', $order2->id)->firstOrFail();
        $this->assertSame('risk_max_lot', $event2->payload['reason']);
    }

    public function test_snapshot_api_exposes_effective_policy_and_rejections_carry_reason(): void
    {
        $admin = $this->user('admin');
        $trader = $this->user();
        $account = $this->account($trader);
        $this->setQuote('XAUUSD', 2649.50, 2650.00);

        $this->risk()->update($admin, null, [
            'max_lot_per_order' => 2.0,
            'max_risk_per_trade_pct' => 2.0,
            'require_stop_loss' => true,
            'max_positions_per_account' => 50,
        ], 'Secret admin note 123');

        $response = $this->actingAs($trader)->getJson("/trader/paper/accounts/{$account->account_no}?symbol=XAUUSD");
        $response->assertOk()
            ->assertJsonPath('policy.max_lot_per_order', 2)
            ->assertJsonPath('policy.max_risk_per_trade_pct', 2)
            ->assertJsonPath('policy.max_margin_usage_pct', null)
            ->assertJsonPath('policy.require_stop_loss', true)
            ->assertJsonPath('policy.max_positions_per_account', 50)
            ->assertJsonPath('policy.max_positions_per_symbol', 200)
            ->assertJsonPath('policy.max_pending_orders_per_account', 200);

        foreach (['Secret admin note 123', 'updated_by', 'risk_policy_audits', 'audits'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $response->getContent());
        }

        // API rejection carries the policy reason on the expected field.
        $this->actingAs($trader)->postJson("/trader/paper/accounts/{$account->account_no}/orders", [
            'symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 0.10,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('sl_price')
            ->assertJsonPath('errors.sl_price.0', fn ($message) => str_contains($message, 'Stop Loss mandatory'));

        $this->actingAs($trader)->postJson("/trader/paper/accounts/{$account->account_no}/orders", [
            'symbol' => 'XAUUSD', 'side' => 'buy', 'qty' => 3.0, 'sl_price' => 2645.00,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('qty')
            ->assertJsonPath('errors.qty.0', fn ($message) => str_contains($message, 'Risk policy'));
    }

    public function test_admin_command_updates_platform_policy_and_audit(): void
    {
        $admin = $this->user('admin');

        $this->artisan('paper:risk-policy', [
            '--platform' => true,
            '--max-lot' => '1.5',
            '--max-risk-pct' => '2.5',
            '--require-sl' => '1',
            '--note' => 'Set from CLI',
        ])->assertSuccessful();

        $policy = $this->risk()->platformPolicy();
        $this->assertNotNull($policy);
        $this->assertSame(1.5, (float) $policy->max_lot_per_order);
        $this->assertSame(2.5, (float) $policy->max_risk_per_trade_pct);
        $this->assertTrue($policy->require_stop_loss);
        $this->assertSame($admin->id, $policy->updated_by);

        $audit = RiskPolicyAudit::query()->where('scope', 'platform')->firstOrFail();
        $this->assertSame('Set from CLI', $audit->note);
        $this->assertSame($admin->id, $audit->actor_id);
    }
}
