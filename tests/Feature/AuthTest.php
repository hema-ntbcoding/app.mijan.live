<?php

namespace Tests\Feature;

use App\Livewire\Auth\LoginPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_root_to_login(): void
    {
        $this->get('/')->assertRedirect(route('auth.login'));
    }

    public function test_login_page_renders(): void
    {
        $this->get(route('auth.login'))->assertOk()->assertSeeLivewire(LoginPage::class);
    }

    public function test_admin_can_login_and_is_redirected_to_admin_dashboard(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@mijan.live', 'username' => 'admin']);

        Livewire::test(LoginPage::class)
            ->set('identity', 'admin@mijan.live')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_trader_can_login_with_username_and_is_redirected_to_trader_dashboard(): void
    {
        $trader = User::factory()->create(['username' => 'trader1']);

        Livewire::test(LoginPage::class)
            ->set('identity', 'trader1')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('trader.dashboard'));

        $this->assertAuthenticatedAs($trader);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        User::factory()->create(['email' => 'trader@mijan.live']);

        Livewire::test(LoginPage::class)
            ->set('identity', 'trader@mijan.live')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('identity');

        $this->assertGuest();
    }

    public function test_blocked_users_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'blocked@mijan.live',
            'status' => 'blocked',
            'status_reason' => 'Account blocked by admin.',
        ]);

        Livewire::test(LoginPage::class)
            ->set('identity', 'blocked@mijan.live')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors('identity');

        $this->assertGuest();
    }

    public function test_users_without_login_permission_cannot_login(): void
    {
        $user = User::factory()->create(['email' => 'revoked@mijan.live']);
        $user->update(['permissions' => ['can_login' => false]]);

        Livewire::test(LoginPage::class)
            ->set('identity', 'revoked@mijan.live')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors('identity');

        $this->assertGuest();
    }

    public function test_authenticated_users_are_redirected_away_from_login_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('auth.login'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_authenticated_root_redirects_by_role(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create();

        $this->actingAs($admin)->get('/')->assertRedirect(route('admin.dashboard'));
        $this->actingAs($trader)->get('/')->assertRedirect(route('trader.dashboard'));
    }

    public function test_logout_ends_the_session(): void
    {
        $trader = User::factory()->create();

        $this->actingAs($trader)->post(route('logout'))->assertRedirect(route('auth.login'));

        $this->assertGuest();
    }
}
