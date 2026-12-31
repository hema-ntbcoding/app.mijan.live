<?php

namespace Tests\Feature\Trader;

use App\Enums\MarketType;
use App\Enums\SourceType;
use App\Livewire\Panels\Trader\PaperAccounts\PaperAccountsPage;
use App\Models\AccountProviderBinding;
use App\Models\DataSource;
use App\Models\Symbol;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Trading\PaperAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PaperAccountTest extends TestCase
{
    use RefreshDatabase;

    private function trader(array $overrides = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Paper',
            'last_name' => 'Trader',
            'email' => 'paper-' . uniqid() . '@example.test',
            'username' => 'paper' . uniqid(),
            'password' => Hash::make('PaperTest!2345'),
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

        $symbols = [
            [$exness, 'XAUUSD', 'Gold vs USD', MarketType::Metal],
            [$exness, 'EURUSD', 'Euro vs USD', MarketType::Forex],
            [$binance, 'BTCUSDT', 'Bitcoin vs USDT', MarketType::Crypto],
            [$fyers, 'NSE:RELIANCE-EQ', 'Reliance Industries', MarketType::Equity],
            [$fyers, 'NSE:NIFTY50-INDEX', 'Nifty 50', MarketType::Index],
            [$fyers, 'NSE:NIFTY26JUN25000CE', 'Nifty Call Option', MarketType::Options],
        ];

        foreach ($symbols as [$source, $code, $name, $market]) {
            Symbol::create([
                'data_source_id' => $source->id,
                'code' => $code,
                'provider_symbol' => $code,
                'name' => $name,
                'market_type' => $market,
                'is_active' => true,
            ]);
        }
    }

    private function usdData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'USD Paper',
            'purpose' => 'Testing gold & bitcoin',
            'currency' => 'USD',
            'starting_balance' => 10000,
            'leverage' => 100,
            'allowed_symbols' => ['XAUUSD', 'BTCUSDT'],
        ], $overrides);
    }

    private function inrData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Fyers Paper',
            'purpose' => 'Testing Indian segments',
            'currency' => 'INR',
            'starting_balance' => 10000,
            'allowed_markets' => ['equity', 'options'],
        ], $overrides);
    }

    public function test_trader_can_open_paper_accounts_page_with_sidebar_link_and_empty_state(): void
    {
        $this->seedUniverse();
        $user = $this->trader();

        $this->actingAs($user)
            ->get(route('trader.paper-accounts'))
            ->assertOk()
            ->assertSee('Paper Accounts')
            ->assertSee('New paper account')
            ->assertSee('USD')
            ->assertSee('INR')
            ->assertSee('Fyers')
            ->assertSee('XAUUSD')
            ->assertSee('BTCUSDT');
    }

    public function test_guests_and_admins_cannot_open_paper_accounts_page(): void
    {
        $this->get(route('trader.paper-accounts'))->assertRedirect();

        $admin = $this->trader(['role' => 'admin']);
        $this->actingAs($admin)->get(route('trader.paper-accounts'))->assertRedirect();
    }

    public function test_trader_can_create_multiple_paper_accounts_with_currency_and_assets(): void
    {
        $this->seedUniverse();
        $user = $this->trader();

        Livewire::actingAs($user)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Gold Scalper')
            ->set('purpose', 'Scalping XAU only')
            ->set('currency', 'USD')
            ->set('starting_balance', '25000')
            ->set('leverage', '200')
            ->call('toggleSymbol', 'XAUUSD')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Fyers Swing')
            ->set('purpose', 'Indian equity & options')
            ->set('currency', 'INR')
            ->set('starting_balance', '50000')
            ->set('selectedMarkets', ['equity', 'options'])
            ->call('save')
            ->assertHasNoErrors();

        $accounts = $user->tradingAccounts()->with('providerBinding')->get();
        $this->assertCount(2, $accounts);

        $usd = $accounts->firstWhere('name', 'Gold Scalper');
        $this->assertSame('USD', $usd->currency);
        $this->assertSame(['XAUUSD'], $usd->allowed_symbols);
        $this->assertSame(200, $usd->leverage);
        $this->assertSame('25000.00', $usd->balance);
        $this->assertMatchesRegularExpression('/^MJ-\d{6}$/', $usd->account_no);

        $inr = $accounts->firstWhere('name', 'Fyers Swing');
        $this->assertSame('INR', $inr->currency);
        $this->assertSame(1, $inr->leverage);
        $this->assertSame(['equity', 'options'], $inr->allowed_markets);
        $this->assertSame('50000.00', $inr->balance);
        $this->assertMatchesRegularExpression('/^MJ-\d{6}$/', $inr->account_no);
        $this->assertNotSame($usd->account_no, $inr->account_no);

        foreach ($accounts as $account) {
            $this->assertSame('simulated', $account->providerBinding->provider);
        }

        Livewire::actingAs($user)
            ->test(PaperAccountsPage::class)
            ->assertSee('Gold Scalper')
            ->assertSee('Fyers Swing')
            ->assertSee('INR · Fyers')
            ->assertSee('XAUUSD')
            ->assertSee('Equity')
            ->assertSee('₹50,000.00', false)
            ->assertSee('$25,000.00', false);
    }

    public function test_validation_enforces_name_lengths_balance_minimum_leverage_and_instruments(): void
    {
        $this->seedUniverse();
        $user = $this->trader();
        $service = app(PaperAccountService::class);

        try {
            $service->create($user, ['name' => '', 'starting_balance' => 9, 'leverage' => 9999, 'currency' => 'USD']);
            $this->fail('Expected validation error.');
        } catch (ValidationException $e) {
            $errors = $e->validator->errors();
            $this->assertTrue($errors->has('name'));
            $this->assertTrue($errors->has('starting_balance'));
            $this->assertTrue($errors->has('leverage'));
            $this->assertTrue($errors->has('allowed_symbols'));
        }

        try {
            $service->create($user, $this->usdData([
                'name' => str_repeat('a', 61),
                'purpose' => str_repeat('b', 201),
                'allowed_symbols' => ['NOT-A-REAL-SYMBOL'],
            ]));
            $this->fail('Expected validation error.');
        } catch (ValidationException $e) {
            $errors = $e->validator->errors();
            $this->assertTrue($errors->has('name'));
            $this->assertTrue($errors->has('purpose'));
            $this->assertTrue($errors->has('allowed_symbols.0'));
        }

        try {
            $service->create($user, $this->inrData(['allowed_markets' => ['crypto']]));
            $this->fail('Expected validation error.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->validator->errors()->has('allowed_markets.0'));
        }

        try {
            $service->create($user, $this->usdData(['allowed_symbols' => ['NSE:RELIANCE-EQ']]));
            $this->fail('Expected validation error.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->validator->errors()->has('allowed_symbols.0'));
        }

        $this->assertSame(0, $user->tradingAccounts()->count());
    }

    public function test_minimum_balance_of_10_is_accepted(): void
    {
        $this->seedUniverse();
        $user = $this->trader();

        Livewire::actingAs($user)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Ten Dollar Start')
            ->set('starting_balance', '10')
            ->set('leverage', '10')
            ->call('toggleSymbol', 'XAUUSD')
            ->call('save')
            ->assertHasNoErrors();

        $account = $user->tradingAccounts()->firstOrFail();
        $this->assertSame('10.00', $account->balance);
        $this->assertSame('10.00', $account->equity);
        $this->assertSame('USD', $account->currency);
    }

    public function test_default_presets_cover_requested_amounts_and_leverage_up_to_2000(): void
    {
        $this->seedUniverse();
        $user = $this->trader();

        $this->assertSame([100, 200, 500, 1000, 5000, 10000, 50000, 100000], config('paper.balance_presets'));
        $this->assertSame([10, 20, 30, 50, 100, 200, 500, 2000], config('paper.leverage_presets'));
        $this->assertSame(10, config('paper.balance_min'));
        $this->assertSame(2000, config('paper.leverage_max'));
        $this->assertSame(1, config('paper.fyers_leverage'));

        Livewire::actingAs($user)
            ->test(PaperAccountsPage::class)
            ->assertSee('$100')
            ->assertSee('$100,000')
            ->assertSee('1:2,000')
            ->call('openCreate')
            ->set('name', 'Preset Max')
            ->set('starting_balance', '100000')
            ->set('leverage', '2000')
            ->call('toggleSymbol', 'XAUUSD')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Above Max')
            ->set('starting_balance', '1000')
            ->set('leverage', '2001')
            ->call('toggleSymbol', 'XAUUSD')
            ->call('save')
            ->assertHasErrors('leverage');

        $this->assertSame(1, $user->tradingAccounts()->count());
    }

    public function test_fyers_inr_account_forces_fixed_1x_leverage_and_normalises_all_markets(): void
    {
        $this->seedUniverse();
        $user = $this->trader();
        $service = app(PaperAccountService::class);

        $account = $service->create($user, $this->inrData(['leverage' => 999]));
        $this->assertSame('INR', $account->currency);
        $this->assertSame(1, $account->leverage);
        $this->assertSame('fyers', $account->venue());
        $this->assertSame('₹', $account->currencySymbol());

        $all = $service->create($user, $this->inrData([
            'name' => 'All Segments',
            'allowed_markets' => ['all', 'equity'],
        ]));
        $this->assertSame(['all'], $all->allowed_markets);

        Livewire::actingAs($user)
            ->test(PaperAccountsPage::class)
            ->call('openEdit', $all->id)
            ->call('toggleMarket', 'options')
            ->assertSet('selectedMarkets', ['options']);
    }

    public function test_account_can_only_trade_selected_assets(): void
    {
        $this->seedUniverse();
        $user = $this->trader();
        $service = app(PaperAccountService::class);

        $xau = Symbol::where('code', 'XAUUSD')->firstOrFail();
        $eur = Symbol::where('code', 'EURUSD')->firstOrFail();
        $btc = Symbol::where('code', 'BTCUSDT')->firstOrFail();
        $equity = Symbol::where('code', 'NSE:RELIANCE-EQ')->firstOrFail();
        $index = Symbol::where('code', 'NSE:NIFTY50-INDEX')->firstOrFail();
        $option = Symbol::where('code', 'NSE:NIFTY26JUN25000CE')->firstOrFail();

        $usd = $service->create($user, $this->usdData());
        $this->assertTrue($usd->canTradeSymbol($xau));
        $this->assertTrue($usd->canTradeSymbol($btc));
        $this->assertFalse($usd->canTradeSymbol($eur));
        $this->assertFalse($usd->canTradeSymbol($equity));

        $inr = $service->create($user, $this->inrData());
        $this->assertTrue($inr->canTradeSymbol($equity));
        $this->assertTrue($inr->canTradeSymbol($option));
        $this->assertFalse($inr->canTradeSymbol($index));
        $this->assertFalse($inr->canTradeSymbol($xau));

        $inrAll = $service->create($user, $this->inrData(['name' => 'All', 'allowed_markets' => ['all']]));
        $this->assertTrue($inrAll->canTradeSymbol($equity));
        $this->assertTrue($inrAll->canTradeSymbol($index));
        $this->assertFalse($inrAll->canTradeSymbol($xau));
    }

    public function test_active_account_cap_is_enforced_and_archiving_frees_a_slot(): void
    {
        $this->seedUniverse();
        $user = $this->trader();
        $service = app(PaperAccountService::class);
        $cap = (int) config('paper.max_accounts_per_trader');

        for ($i = 0; $i < $cap; $i++) {
            $service->create($user, $this->usdData(['name' => 'Account ' . $i]));
        }

        try {
            $service->create($user, $this->usdData(['name' => 'One Too Many']));
            $this->fail('Expected cap validation error.');
        } catch (ValidationException $e) {
            $this->assertTrue($e->validator->errors()->has('account'));
        }

        $first = $user->tradingAccounts()->firstOrFail();
        $service->archive($user, $first);

        $replacement = $service->create($user, $this->usdData(['name' => 'Replacement']));
        $this->assertSame('active', $replacement->status);
        $this->assertSame($cap, $user->tradingAccounts()->where('status', 'active')->count());
        $this->assertSame($cap + 1, $user->tradingAccounts()->count());
    }

    public function test_trader_can_edit_reset_archive_and_restore_account(): void
    {
        $this->seedUniverse();
        $user = $this->trader();
        $service = app(PaperAccountService::class);
        $account = $service->create($user, $this->usdData());

        Livewire::actingAs($user)
            ->test(PaperAccountsPage::class)
            ->call('openEdit', $account->id)
            ->assertSet('currency', 'USD')
            ->assertSet('selectedSymbols', ['XAUUSD', 'BTCUSDT'])
            ->set('name', 'Renamed Account')
            ->set('purpose', 'Updated purpose')
            ->set('starting_balance', '5000')
            ->set('leverage', '300')
            ->call('toggleSymbol', 'BTCUSDT')
            ->call('toggleSymbol', 'EURUSD')
            ->call('save')
            ->assertHasNoErrors();

        $account->refresh();
        $this->assertSame('Renamed Account', $account->name);
        $this->assertSame('Updated purpose', $account->purpose);
        $this->assertSame('10000.00', $account->balance);
        $this->assertSame('10000.00', $account->equity);
        $this->assertSame(300, $account->leverage);
        $this->assertSame(['XAUUSD', 'EURUSD'], $account->allowed_symbols);

        $account->update(['balance' => '4200.00', 'equity' => '4102.50']);
        $service->reset($user, $account);
        $account->refresh();
        $this->assertSame('10000.00', $account->balance);
        $this->assertSame('10000.00', $account->equity);

        $service->archive($user, $account);
        $this->assertSame('archived', $account->fresh()->status);

        $service->restore($user, $account);
        $this->assertSame('active', $account->fresh()->status);
    }

    public function test_currency_cannot_be_changed_after_creation(): void
    {
        $this->seedUniverse();
        $user = $this->trader();
        $service = app(PaperAccountService::class);
        $account = $service->create($user, $this->usdData());

        $updated = $service->update($user, $account, $this->usdData(['currency' => 'INR', 'name' => 'Still USD']));
        $this->assertSame('USD', $updated->currency);
        $this->assertSame(100, $updated->leverage);
        $this->assertSame(['XAUUSD', 'BTCUSDT'], $updated->allowed_symbols);
    }

    public function test_trader_cannot_edit_reset_archive_or_restore_another_traders_account(): void
    {
        $this->seedUniverse();
        $owner = $this->trader();
        $intruder = $this->trader();
        $service = app(PaperAccountService::class);
        $account = $service->create($owner, $this->usdData());

        Livewire::actingAs($intruder)
            ->test(PaperAccountsPage::class)
            ->call('openEdit', $account->id)
            ->assertSet('editing', false)
            ->assertDispatched('notify-toast');

        foreach (['resetAccount', 'archiveAccount', 'restoreAccount'] as $action) {
            Livewire::actingAs($intruder)
                ->test(PaperAccountsPage::class)
                ->call($action, $account->id)
                ->assertDispatched('notify-toast');

            try {
                match ($action) {
                    'resetAccount' => $service->reset($intruder, $account),
                    'archiveAccount' => $service->archive($intruder, $account),
                    'restoreAccount' => $service->restore($intruder, $account),
                };
                $this->fail('Expected authorization error for ' . $action);
            } catch (\Illuminate\Auth\Access\AuthorizationException) {
                $this->assertTrue(true);
            }
        }

        $account->refresh();
        $this->assertSame('active', $account->status);
        $this->assertSame('10000.00', $account->balance);
    }

    public function test_trader_payload_never_exposes_provider_mapping(): void
    {
        $this->seedUniverse();
        $user = $this->trader();
        $service = app(PaperAccountService::class);
        $account = $service->create($user, $this->usdData());

        $binding = AccountProviderBinding::where('trading_account_id', $account->id)->firstOrFail();
        $binding->update([
            'provider' => 'simulated',
            'provider_account_ref' => 'EXNESS-SECRET-REF-999',
            'provider_meta' => ['login' => '777123', 'server' => 'Exness-MT5Real35'],
        ]);

        $payload = $account->fresh()->toTraderPayload();

        $this->assertSame($account->account_no, $payload['account_no']);
        $this->assertSame('USD', $payload['currency']);
        $this->assertSame(['XAUUSD', 'BTCUSDT'], $payload['allowed_symbols']);
        $this->assertSame([], $payload['allowed_markets']);

        $encoded = json_encode($payload);
        foreach (['EXNESS-SECRET-REF-999', 'Exness-MT5Real35', 'provider', '777123', 'simulated'] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }
}
