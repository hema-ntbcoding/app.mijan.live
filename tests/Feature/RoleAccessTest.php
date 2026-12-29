<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_admin_or_trader_panels(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('auth.login'));
        $this->get(route('admin.traders'))->assertRedirect(route('auth.login'));
        $this->get(route('admin.ai-prompts'))->assertRedirect(route('auth.login'));
        $this->get(route('trader.dashboard'))->assertRedirect(route('auth.login'));
    }

    public function test_admin_can_access_admin_panel_only(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('AI Prompts')
            ->assertSee(route('admin.ai-prompts'), false);
        $this->actingAs($admin)->get(route('admin.traders'))->assertOk();
        $this->actingAs($admin)->get(route('admin.ai-prompts'))->assertOk()->assertSee('AI Prompt History');
        $this->actingAs($admin)->get(route('trader.dashboard'))->assertRedirect(route('admin.dashboard'));
    }

    public function test_trader_can_access_trader_panel_only(): void
    {
        $trader = User::factory()->create();

        $this->actingAs($trader)->get(route('trader.dashboard'))->assertOk();
        $this->actingAs($trader)->get(route('admin.dashboard'))->assertRedirect(route('trader.dashboard'));
        $this->actingAs($trader)->get(route('admin.traders'))->assertRedirect(route('trader.dashboard'));
        $this->actingAs($trader)->get(route('admin.ai-prompts'))->assertRedirect(route('trader.dashboard'));
    }

    public function test_trader_dashboard_hero_has_chart_access_button(): void
    {
        $trader = User::factory()->create();

        $this->actingAs($trader)->get(route('trader.dashboard'))
            ->assertOk()
            ->assertSee('data-trader-chart-action', false)
            ->assertSee('wire:navigate.hover', false)
            ->assertSee('data-route-pending-label="Opening Chart…"', false)
            ->assertSee('data-route-pending-spinner', false)
            ->assertSee('Open Chart')
            ->assertSee('Manage Profile')
            ->assertSee('href="'.route('trader.chart').'"', false)
            ->assertDontSee('data-trader-chart-widget', false);
    }

    public function test_dashboard_mobile_backdrop_is_hidden_at_desktop_breakpoint(): void
    {
        $trader = User::factory()->create();

        $this->actingAs($trader)->get(route('trader.dashboard'))
            ->assertOk()
            ->assertSee('backdrop-blur-sm lg:hidden! cursor-pointer', false);
    }

    public function test_profile_menu_closes_on_outside_pointerdown_and_click_away(): void
    {
        $trader = User::factory()->create();

        $this->actingAs($trader)->get(route('trader.chart'))
            ->assertOk()
            ->assertSee('@pointerdown.capture.window="if (open && ! $el.contains($event.target)) open = false"', false)
            ->assertSee('@click.away="open = false"', false)
            ->assertSee('@keydown.escape.window="open = false"', false);
    }

    public function test_inactive_user_session_is_logged_out(): void
    {
        $trader = User::factory()->create(['status' => 'blocked']);

        $this->actingAs($trader)->get(route('trader.dashboard'))->assertRedirect(route('auth.login'));

        $this->assertGuest();
    }
}
