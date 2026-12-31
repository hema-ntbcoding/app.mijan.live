<?php

namespace Tests\Feature\Trader;

use App\Livewire\Panels\Trader\PaperAccounts\PaperAccountsPage;
use App\Models\AccountProviderBinding;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Trading\PaperAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PaperAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_trader_can_open_paper_accounts_page_with_sidebar_link_and_empty_state(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get(route('trader.paper-accounts'))
            ->assertOk()
            ->assertSee('Paper Accounts')
            ->assertSee('New paper account')
            ->assertSee('Create paper account')
            ->assertSee('Abhi koi paper account nahi hai')
            ->assertSee('paper-account-form', false)
            ->assertSee('paper-account-create', false)
            ->assertSee('href="'.route('trader.paper-accounts').'"', false);
    }

    public function test_guests_and_admins_cannot_open_paper_accounts_page(): void
    {
        $this->get(route('trader.paper-accounts'))->assertRedirect(route('auth.login'));

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('trader.paper-accounts'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_trader_can_create_multiple_paper_accounts_with_unique_public_mijan_numbers(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);

        $first = Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Breakout Test')
            ->set('purpose', 'Daily breakout retest on XAUUSD 15m')
            ->set('starting_balance', '25000')
            ->set('leverage', '200')
            ->call('save')
            ->assertHasNoErrors();

        $second = Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Scalping Test')
            ->set('purpose', 'EURUSD 1m scalping')
            ->set('starting_balance', '1000')
            ->set('leverage', '50')
            ->call('save')
            ->assertHasNoErrors();

        $accounts = TradingAccount::where('user_id', $trader->id)->orderBy('id')->get();
        $this->assertCount(2, $accounts);

        $firstAccount = $accounts[0];
        $this->assertSame('Breakout Test', $firstAccount->name);
        $this->assertSame('Daily breakout retest on XAUUSD 15m', $firstAccount->purpose);
        $this->assertSame('25000.00', $firstAccount->starting_balance);
        $this->assertSame('25000.00', $firstAccount->balance);
        $this->assertSame('25000.00', $firstAccount->equity);
        $this->assertSame(200, $firstAccount->leverage);
        $this->assertSame('USD', $firstAccount->currency);
        $this->assertSame(TradingAccount::STATUS_ACTIVE, $firstAccount->status);
        $this->assertMatchesRegularExpression('/^MJ-\d{6}$/', $firstAccount->account_no);
        $this->assertMatchesRegularExpression('/^MJ-\d{6}$/', $accounts[1]->account_no);
        $this->assertNotSame($firstAccount->account_no, $accounts[1]->account_no);

        // Internal provider binding is created for every paper account.
        $binding = AccountProviderBinding::where('trading_account_id', $firstAccount->id)->first();
        $this->assertNotNull($binding);
        $this->assertSame(PaperAccountService::PROVIDER_SIMULATED, $binding->provider);
        $this->assertSame(2, AccountProviderBinding::count());

        // Accounts are listed in the panel with their public details.
        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->assertSee('Breakout Test')
            ->assertSee('Scalping Test')
            ->assertSee($firstAccount->account_no)
            ->assertSee($accounts[1]->account_no)
            ->assertSee('1:200')
            ->assertSee('Daily breakout retest on XAUUSD 15m');
    }

    public function test_paper_account_creation_enforces_name_balance_and_leverage_limits(): void
    {
        config()->set('paper.balance_min', 100);
        config()->set('paper.leverage_max', 500);

        $trader = User::factory()->create(['role' => 'trader']);

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', '')
            ->set('starting_balance', '50')
            ->set('leverage', '9999')
            ->call('save')
            ->assertHasErrors(['name', 'starting_balance', 'leverage']);

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', str_repeat('a', 61))
            ->set('purpose', str_repeat('p', 201))
            ->set('starting_balance', '100')
            ->set('leverage', '500')
            ->call('save')
            ->assertHasErrors(['name', 'purpose']);

        $this->assertSame(0, TradingAccount::count());
        $this->assertSame(0, AccountProviderBinding::count());
    }

    public function test_default_presets_cover_requested_amounts_and_leverage_up_to_2000(): void
    {
        $this->assertSame([100, 200, 500, 1000, 5000, 10000, 50000, 100000], config('paper.balance_presets'));
        $this->assertSame([10, 20, 30, 50, 100, 200, 500, 2000], config('paper.leverage_presets'));
        $this->assertSame(2000, (int) config('paper.leverage_max'));

        $trader = User::factory()->create(['role' => 'trader']);

        $this->actingAs($trader)
            ->get(route('trader.paper-accounts'))
            ->assertOk()
            ->assertSee('$100')
            ->assertSee('$200')
            ->assertSee('$500')
            ->assertSee('$1,000')
            ->assertSee('$5,000')
            ->assertSee('$10,000')
            ->assertSee('$50,000')
            ->assertSee('$100,000')
            ->assertSee('1:10')
            ->assertSee('1:20')
            ->assertSee('1:30')
            ->assertSee('1:50')
            ->assertSee('1:100')
            ->assertSee('1:200')
            ->assertSee('1:500')
            ->assertSee('1:2,000')
            ->assertSee('1:2,000 tak');

        // Custom balance + custom leverage up to 1:2000 accepted.
        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Max leverage test')
            ->set('starting_balance', '200')
            ->set('leverage', '2000')
            ->call('save')
            ->assertHasNoErrors();

        $account = TradingAccount::where('user_id', $trader->id)->first();
        $this->assertNotNull($account);
        $this->assertSame('200.00', $account->balance);
        $this->assertSame(2000, $account->leverage);

        // Above 1:2000 must be rejected.
        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Too high leverage')
            ->set('starting_balance', '100')
            ->set('leverage', '2001')
            ->call('save')
            ->assertHasErrors('leverage');

        $this->assertSame(1, TradingAccount::where('user_id', $trader->id)->count());
    }

    public function test_active_account_cap_is_enforced_and_archiving_frees_a_slot(): void
    {
        config()->set('paper.max_accounts_per_trader', 2);

        $trader = User::factory()->create(['role' => 'trader']);

        foreach (['Strategy A', 'Strategy B'] as $name) {
            Livewire::actingAs($trader)
                ->test(PaperAccountsPage::class)
                ->call('openCreate')
                ->set('name', $name)
                ->set('starting_balance', '1000')
                ->set('leverage', '100')
                ->call('save')
                ->assertHasNoErrors();
        }

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Strategy C')
            ->set('starting_balance', '1000')
            ->set('leverage', '100')
            ->call('save')
            ->assertHasErrors('account');

        $this->assertSame(2, TradingAccount::where('user_id', $trader->id)->count());

        $first = TradingAccount::where('user_id', $trader->id)->orderBy('id')->first();

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('archiveAccount', $first->id);
        $this->assertTrue($first->refresh()->isArchived());

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openCreate')
            ->set('name', 'Strategy C')
            ->set('starting_balance', '1000')
            ->set('leverage', '100')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2, TradingAccount::where('user_id', $trader->id)->where('status', TradingAccount::STATUS_ACTIVE)->count());

        // Active cap full hai — archived account restore block hona chahiye.
        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('restoreAccount', $first->id);
        $this->assertTrue($first->refresh()->isArchived());
    }

    public function test_trader_can_edit_reset_archive_and_restore_account(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);
        $account = app(PaperAccountService::class)->create($trader, [
            'name' => 'Old name',
            'purpose' => 'Old purpose',
            'starting_balance' => 5000,
            'leverage' => 100,
        ]);

        $account->forceFill(['balance' => 3800.50, 'equity' => 3810.25])->save();

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('openEdit', $account->id)
            ->assertSet('editing', true)
            ->assertSet('name', 'Old name')
            ->assertSet('purpose', 'Old purpose')
            ->set('name', 'New name')
            ->set('purpose', 'New purpose')
            ->set('leverage', '300')
            ->call('save')
            ->assertHasNoErrors();

        $account->refresh();
        $this->assertSame('New name', $account->name);
        $this->assertSame('New purpose', $account->purpose);
        $this->assertSame(300, $account->leverage);
        $this->assertSame('5000.00', $account->starting_balance);

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('resetAccount', $account->id);

        $account->refresh();
        $this->assertSame('5000.00', $account->balance);
        $this->assertSame('5000.00', $account->equity);
        $this->assertSame('5000.00', $account->starting_balance);

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('archiveAccount', $account->id);
        $this->assertTrue($account->refresh()->isArchived());

        Livewire::actingAs($trader)
            ->test(PaperAccountsPage::class)
            ->call('restoreAccount', $account->id);
        $this->assertFalse($account->refresh()->isArchived());
    }

    public function test_trader_cannot_edit_reset_archive_or_restore_another_traders_account(): void
    {
        $owner = User::factory()->create(['role' => 'trader']);
        $intruder = User::factory()->create(['role' => 'trader']);

        $account = app(PaperAccountService::class)->create($owner, [
            'name' => 'Owner account',
            'purpose' => 'Owner strategy',
            'starting_balance' => 10000,
            'leverage' => 100,
        ]);

        Livewire::actingAs($intruder)
            ->test(PaperAccountsPage::class)
            ->assertDontSee('Owner account')
            ->call('openEdit', $account->id)
            ->assertSet('editing', false)
            ->assertSet('name', '')
            ->call('archiveAccount', $account->id)
            ->call('resetAccount', $account->id)
            ->call('restoreAccount', $account->id);

        $account->refresh();
        $this->assertSame('Owner account', $account->name);
        $this->assertSame(TradingAccount::STATUS_ACTIVE, $account->status);
        $this->assertSame('10000.00', $account->balance);
    }

    public function test_trader_payload_never_exposes_provider_mapping(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);
        $account = app(PaperAccountService::class)->create($trader, [
            'name' => 'Hidden provider check',
            'purpose' => null,
            'starting_balance' => 1000,
            'leverage' => 100,
        ]);

        $payload = $account->toTraderPayload();

        $this->assertArrayNotHasKey('provider', $payload);
        $this->assertArrayNotHasKey('provider_binding', $payload);
        $this->assertArrayNotHasKey('provider_account_ref', $payload);
        $this->assertStringNotContainsString('simulated', strtolower((string) json_encode($payload)));
        $this->assertSame($account->account_no, $payload['account_no']);

        $this->actingAs($trader)
            ->get(route('trader.paper-accounts'))
            ->assertOk()
            ->assertDontSee('simulated')
            ->assertDontSee('account_provider_bindings')
            ->assertDontSee('provider_meta');
    }
}
