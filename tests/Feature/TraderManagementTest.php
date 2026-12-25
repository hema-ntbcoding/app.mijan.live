<?php

namespace Tests\Feature;

use App\Enums\MarketType;
use App\Enums\SpecialFeature;
use App\Livewire\Common\Profile\PasswordDrawer;
use App\Livewire\Common\Profile\ProfileInfoDrawer;
use App\Livewire\Panels\Admin\Traders\Widgets\TraderFormDrawer;
use App\Livewire\Panels\Admin\Traders\Widgets\TradersTableWidget;
use App\Models\User;
use App\Services\UserManagement\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class TraderManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_trader_through_the_form_drawer(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(TraderFormDrawer::class)
            ->call('openCreateModal')
            ->set('first_name', 'New')
            ->set('last_name', 'Trader')
            ->set('username', 'newtrader')
            ->set('email', 'newtrader@mijan.live')
            ->set('country_code', '+91')
            ->set('mobile', '9000000009')
            ->set('status', 'active')
            ->set('password', 'password123')
            ->call('save')
            ->assertHasNoErrors();

        $trader = User::where('email', 'newtrader@mijan.live')->firstOrFail();

        $this->assertSame('trader', $trader->role);
        $this->assertSame($admin->id, $trader->created_by);
        $this->assertTrue($trader->hasPermission('can_login'));
        $this->assertTrue($trader->ai_access_enabled);
        $this->assertSame(50, $trader->ai_prompt_limit);
        $this->assertSame(0, $trader->ai_prompts_used);
    }

    public function test_admin_can_update_trader_and_block_login(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create(['email' => 't@mijan.live', 'username' => 't1', 'status' => 'active']);

        Livewire::actingAs($admin)
            ->test(TraderFormDrawer::class)
            ->call('openEditModal', $trader->id)
            ->set('first_name', 'Updated')
            ->set('status', 'blocked')
            ->set('status_reason', 'Policy violation')
            ->call('save')
            ->assertHasNoErrors();

        $trader->refresh();

        $this->assertSame('Updated', $trader->first_name);
        $this->assertSame('blocked', $trader->status);
        $this->assertSame('Policy violation', $trader->status_reason);
    }

    public function test_admin_can_toggle_login_access_and_delete_a_trader(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create();
        $service = app(UserService::class);

        $this->assertFalse($service->toggleLoginAccess($trader, $admin));
        $this->assertFalse($trader->fresh()->hasPermission('can_login'));

        $service->delete($trader, $admin);

        $this->assertSoftDeleted('users', ['id' => $trader->id]);
    }

    public function test_admin_can_toggle_bot_access_and_update_prompt_limit_from_traders_table(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create();

        $fresh = $trader->fresh();
        $this->assertTrue($fresh->ai_access_enabled);
        $this->assertSame(50, $fresh->ai_prompt_limit);
        $this->assertSame(0, $fresh->ai_prompts_used);

        $component = Livewire::actingAs($admin)
            ->test(TradersTableWidget::class)
            ->assertSee('Bot Access')
            ->assertSee('AI Prompts')
            ->assertSee('0/50')
            ->assertSeeHtml('data-trader-bot-toggle="'.$trader->id.'"')
            ->call('toggleBotAccess', $trader->id)
            ->assertDispatched('notify-toast');

        $this->assertFalse($trader->fresh()->ai_access_enabled);

        $component->call('toggleBotAccess', $trader->id)->assertDispatched('notify-toast');
        $this->assertTrue($trader->fresh()->ai_access_enabled);

        $component->call('updatePromptLimit', $trader->id, 25)->assertDispatched('notify-toast')->assertSee('0/25');
        $this->assertSame(25, $trader->fresh()->ai_prompt_limit);

        $component->call('updatePromptLimit', $trader->id, 0)->assertDispatched('notify-toast');
        $this->assertSame(25, $trader->fresh()->ai_prompt_limit);

        $component->call('updatePromptLimit', $trader->id, 100001)->assertDispatched('notify-toast');
        $this->assertSame(25, $trader->fresh()->ai_prompt_limit);

        $trader->update(['ai_prompts_used' => 24]);
        $component->call('refreshTableAndGlow', $trader->id)->assertSee('24/25')->assertSeeHtml('data-prompt-percent="96"');
    }

    public function test_admin_can_update_market_access_from_traders_table(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create();

        $this->assertNull($trader->fresh()->market_access);
        $this->assertSame(MarketType::values(), $trader->fresh()->allowedMarketTypes());

        $component = Livewire::actingAs($admin)
            ->test(TradersTableWidget::class)
            ->assertSee('Permissions')
            ->assertSee('All markets')
            ->assertSee('All features')
            ->assertSeeHtml('data-trader-permissions="'.$trader->id.'"')
            ->assertSeeHtml('data-trader-markets="'.$trader->id.'"')
            ->assertSeeHtml('data-market-type="forex"')
            ->assertSeeHtml('data-special-feature="levels"')
            ->call('openMarketAccess', $trader->id)
            ->assertSet('marketTraderId', $trader->id)
            ->assertSet('marketAccessSelection', MarketType::values())
            ->call('clearAllMarkets')
            ->assertSet('marketAccessSelection', [])
            ->set('marketAccessSelection', ['forex', 'metal'])
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');

        $fresh = $trader->fresh();
        $this->assertSame(['forex', 'metal'], $fresh->market_access);
        $this->assertSame(['forex', 'metal'], $fresh->allowedMarketTypes());
        $this->assertTrue($fresh->canAccessMarketType('forex'));
        $this->assertFalse($fresh->canAccessMarketType('crypto'));

        $component->assertSee('2 of 10')->assertSeeHtml('data-market-count="2"');

        $component->call('openMarketAccess', $trader->id)
            ->set('marketAccessSelection', ['forex', 'not-a-market'])
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');
        $this->assertSame(['forex', 'metal'], $trader->fresh()->market_access);

        $component->call('openMarketAccess', $trader->id)
            ->call('allowAllMarkets')
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');
        $this->assertSame(MarketType::values(), $trader->fresh()->allowedMarketTypes());

        $component->call('openMarketAccess', $trader->id)
            ->call('clearAllMarkets')
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');
        $this->assertSame([], $trader->fresh()->market_access);
        $this->assertSame([], $trader->fresh()->allowedMarketTypes());
        $component->assertSee('No markets');
    }

    public function test_admin_can_update_special_feature_access_from_permissions_popup(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create();

        $this->assertNull($trader->fresh()->feature_access);
        $this->assertSame(SpecialFeature::values(), $trader->fresh()->allowedFeatures());

        $component = Livewire::actingAs($admin)
            ->test(TradersTableWidget::class)
            ->assertSee('Permissions')
            ->assertSee('Special chart features')
            ->assertSeeHtml('data-trader-permissions="'.$trader->id.'"')
            ->assertSeeHtml('data-special-feature="levels"')
            ->assertSeeHtml('data-special-feature="fvg"')
            ->assertSeeHtml('data-special-feature="blocks"')
            ->assertSeeHtml('data-special-feature="replay"')
            ->call('openPermissions', $trader->id)
            ->assertSet('featureAccessSelection', SpecialFeature::values())
            ->call('clearAllFeatures')
            ->assertSet('featureAccessSelection', [])
            ->set('featureAccessSelection', ['levels', 'replay'])
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');

        $fresh = $trader->fresh();
        $this->assertSame(['levels', 'replay'], $fresh->feature_access);
        $this->assertSame(['levels', 'replay'], $fresh->allowedFeatures());
        $this->assertTrue($fresh->canAccessFeature('levels'));
        $this->assertTrue($fresh->canAccessFeature('replay'));
        $this->assertFalse($fresh->canAccessFeature('fvg'));
        $this->assertFalse($fresh->canAccessFeature('blocks'));

        $component->assertSeeHtml('data-feature-count="2"')
            ->assertSee('2/4 features');

        $component->call('openPermissions', $trader->id)
            ->set('featureAccessSelection', ['levels', 'not-a-feature'])
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');
        $this->assertSame(['levels', 'replay'], $trader->fresh()->feature_access);

        $component->call('openPermissions', $trader->id)
            ->call('allowAllFeatures')
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');
        $this->assertSame(SpecialFeature::values(), $trader->fresh()->allowedFeatures());

        $component->call('openPermissions', $trader->id)
            ->call('clearAllFeatures')
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');
        $this->assertSame([], $trader->fresh()->feature_access);
        $this->assertSame([], $trader->fresh()->allowedFeatures());
        $component->assertSee('No features');

        $admin->update(['feature_access' => []]);
        $this->assertSame(SpecialFeature::values(), $admin->fresh()->allowedFeatures());
    }

    public function test_non_admin_cannot_open_or_update_market_access(): void
    {
        $otherTrader = User::factory()->create();
        $target = User::factory()->create(['market_access' => ['forex'], 'feature_access' => ['levels']]);

        Livewire::actingAs($otherTrader)
            ->test(TradersTableWidget::class)
            ->call('openMarketAccess', $target->id)
            ->assertSet('marketTraderId', null)
            ->assertDispatched('notify-toast');

        Livewire::actingAs($otherTrader)
            ->test(TradersTableWidget::class)
            ->set('marketTraderId', $target->id)
            ->set('marketAccessSelection', ['crypto'])
            ->set('featureAccessSelection', ['fvg'])
            ->call('saveMarketAccess')
            ->assertDispatched('notify-toast');

        $this->assertSame(['forex'], $target->fresh()->market_access);
        $this->assertSame(['levels'], $target->fresh()->feature_access);
    }

    public function test_non_admin_cannot_toggle_bot_access_or_update_prompt_limit(): void
    {
        $otherTrader = User::factory()->create();
        $target = User::factory()->create(['ai_access_enabled' => true, 'ai_prompt_limit' => 50]);

        Livewire::actingAs($otherTrader)
            ->test(TradersTableWidget::class)
            ->call('toggleBotAccess', $target->id)
            ->assertDispatched('notify-toast')
            ->call('updatePromptLimit', $target->id, 999)
            ->assertDispatched('notify-toast');

        $this->assertTrue($target->fresh()->ai_access_enabled);
        $this->assertSame(50, $target->fresh()->ai_prompt_limit);
    }

    public function test_admin_cannot_manage_another_admin_account(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->assertFalse($admin->can('update', $otherAdmin));
        $this->assertFalse($admin->can('delete', $otherAdmin));
        $this->assertTrue($admin->can('create', User::class));
    }

    public function test_trader_cannot_manage_traders(): void
    {
        $trader = User::factory()->create();

        $this->assertFalse($trader->can('viewAny', User::class));
        $this->assertFalse($trader->can('create', User::class));
    }

    public function test_created_accounts_are_always_traders(): void
    {
        $admin = User::factory()->admin()->create();

        $trader = app(UserService::class)->create([
            'first_name' => 'Force',
            'last_name' => 'Trader',
            'username' => 'force',
            'email' => 'force@mijan.live',
            'country_code' => '+91',
            'mobile' => '',
            'role' => 'admin',
            'status' => 'active',
            'status_reason' => '',
            'password' => 'password123',
        ], $admin);

        $this->assertSame('trader', $trader->role);
    }

    public function test_admin_can_impersonate_a_trader_and_leave(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('impersonate.start', $trader))
            ->assertRedirect(route('trader.dashboard'));

        $this->assertAuthenticatedAs($trader);
        $this->assertSame($admin->id, session('impersonated_by'));

        $this->get(route('impersonate.leave'))->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_trader_cannot_impersonate_anyone(): void
    {
        $trader = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($trader)->get(route('impersonate.start', $other))->assertForbidden();
    }

    public function test_user_can_update_own_profile(): void
    {
        $trader = User::factory()->create(['first_name' => 'Old', 'username' => 'oldtrader', 'email' => 'old@mijan.live']);

        Livewire::actingAs($trader)
            ->test(ProfileInfoDrawer::class)
            ->set('first_name', 'New')
            ->set('username', 'newtrader')
            ->set('email', 'new@mijan.live')
            ->call('save')
            ->assertHasNoErrors();

        $trader->refresh();

        $this->assertSame('New', $trader->first_name);
        $this->assertSame('newtrader', $trader->username);
        $this->assertSame('new@mijan.live', $trader->email);
    }

    public function test_user_can_change_own_password_with_current_password_check(): void
    {
        $trader = User::factory()->create();

        Livewire::actingAs($trader)
            ->test(PasswordDrawer::class)
            ->set('current_password', 'wrong-password')
            ->set('password', 'newpassword123')
            ->set('password_confirmation', 'newpassword123')
            ->call('save')
            ->assertHasErrors('current_password');

        Livewire::actingAs($trader)
            ->test(PasswordDrawer::class)
            ->set('current_password', 'password')
            ->set('password', 'newpassword123')
            ->set('password_confirmation', 'newpassword123')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('newpassword123', $trader->fresh()->password));
    }
}
