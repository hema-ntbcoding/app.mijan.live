<?php

namespace Tests\Feature\Ai;

use App\Livewire\Panels\Admin\Integrations\AiSettingsPage;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class AiSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('ai.providers.deepseek.api_key', null);
        config()->set('ai.providers.deepseek.base_url', 'https://api.deepseek.com');
        config()->set('ai.providers.deepseek.model', 'deepseek-flash');
    }

    public function test_admin_ai_settings_page_is_admin_only(): void
    {
        $admin = User::factory()->admin()->create();
        $trader = User::factory()->create(['role' => 'trader']);

        $this->get(route('admin.integrations.ai'))->assertRedirect(route('auth.login'));
        $this->actingAs($trader)->get(route('admin.integrations.ai'))->assertRedirect(route('trader.dashboard'));

        $this->actingAs($admin)
            ->get(route('admin.integrations.ai'))
            ->assertOk()
            ->assertSee('AI Settings')
            ->assertSee('DeepSeek API connection')
            ->assertSee('deepseek-flash')
            ->assertSee('Test connection')
            ->assertSee('<title>AI Settings | Mijan</title>', false);
    }

    public function test_non_admin_cannot_boot_ai_settings_component(): void
    {
        $trader = User::factory()->create(['role' => 'trader']);
        $this->actingAs($trader);

        try {
            (new AiSettingsPage)->boot();
            $this->fail('Non-admin should not be able to boot the AI settings component.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseCount('ai_settings', 0);
    }

    public function test_admin_can_save_encrypted_key_and_blank_key_keeps_existing_one(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $secret = 'sk-test-secret-1234567890abcdef';

        Livewire::test(AiSettingsPage::class)
            ->set('apiKey', $secret)
            ->set('model', 'deepseek-flash')
            ->set('baseUrl', 'https://api.deepseek.com')
            ->set('thinkingEnabled', false)
            ->set('isEnabled', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('apiKey', '')
            ->assertSee('Mijan AI settings saved.');

        $setting = AiSetting::query()->where('provider', 'deepseek')->firstOrFail();

        $this->assertSame($secret, $setting->api_key);
        $this->assertNotSame($secret, DB::table('ai_settings')->where('id', $setting->id)->value('api_key'));

        $status = app(AiSettingsService::class)->status();

        $this->assertTrue($status['configured']);
        $this->assertSame('database', $status['key_source']);
        $this->assertStringNotContainsString('1234567890', $status['masked_key']);
        $this->assertStringEndsWith('cdef', $status['masked_key']);

        Livewire::test(AiSettingsPage::class)
            ->assertSet('apiKey', '')
            ->assertSee($status['masked_key'])
            ->set('apiKey', '')
            ->set('model', 'deepseek-v4-pro')
            ->call('save')
            ->assertHasNoErrors();

        $setting->refresh();

        $this->assertSame($secret, $setting->api_key);
        $this->assertSame('deepseek-v4-pro', $setting->model);

        Livewire::test(AiSettingsPage::class)
            ->call('removeKey')
            ->assertSee('Saved DeepSeek API key remove kar di gayi.');

        $this->assertNull($setting->fresh()->api_key);
        $this->assertFalse(app(AiSettingsService::class)->status()['has_key']);
    }

    public function test_ai_settings_validation_rejects_invalid_model_and_non_https_base_url(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(AiSettingsPage::class)
            ->set('apiKey', 'sk-valid-key-1234')
            ->set('model', 'bad model with spaces!')
            ->set('baseUrl', 'http://api.deepseek.com')
            ->call('save')
            ->assertHasErrors(['model', 'baseUrl']);

        $this->assertDatabaseCount('ai_settings', 0);
    }

    public function test_test_connection_checks_models_and_records_success_and_failure(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Http::fake([
            'https://api.deepseek.com/models' => Http::response([
                'object' => 'list',
                'data' => [
                    ['id' => 'deepseek-flash'],
                    ['id' => 'deepseek-v4-pro'],
                ],
            ]),
        ]);

        $component = Livewire::test(AiSettingsPage::class)
            ->set('apiKey', 'sk-live-test-key-123456')
            ->set('model', 'deepseek-flash')
            ->call('testConnection')
            ->assertSet('testError', null);

        $this->assertStringContainsString('DeepSeek connected', (string) $component->get('testFeedback'));

        $setting = AiSetting::query()->where('provider', 'deepseek')->firstOrFail();

        $this->assertSame('connected', $setting->last_test_status);
        $this->assertNull($setting->last_error);
        $this->assertNotNull($setting->last_tested_at);
        $this->assertNull($setting->api_key, 'Testing must not silently persist the key.');

        Http::assertSent(fn ($request) => $request->url() === 'https://api.deepseek.com/models'
            && $request->hasHeader('Authorization', 'Bearer sk-live-test-key-123456'));
    }

    public function test_test_connection_records_failure_for_invalid_key(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Http::fake([
            'https://api.deepseek.com/models' => Http::response(['error' => ['message' => 'Authentication Fails']], 401),
        ]);

        $failed = Livewire::test(AiSettingsPage::class)
            ->set('apiKey', 'sk-wrong-key-123456')
            ->call('testConnection');

        $this->assertStringContainsString('API key invalid', (string) $failed->get('testError'));

        $setting = AiSetting::query()->where('provider', 'deepseek')->firstOrFail();

        $this->assertSame('failed', $setting->last_test_status);
        $this->assertStringContainsString('API key invalid', (string) $setting->last_error);
    }

    public function test_env_fallback_is_used_when_database_has_no_key(): void
    {
        config()->set('ai.providers.deepseek.api_key', 'sk-env-fallback-key');

        $service = app(AiSettingsService::class);
        $config = $service->config();
        $status = $service->status();

        $this->assertTrue($config->configured());
        $this->assertSame('sk-env-fallback-key', $config->apiKey);
        $this->assertSame('env', $status['key_source']);
        $this->assertTrue($status['configured']);
    }

    public function test_admin_can_save_ai_pricing_rates_with_validation_and_existing_rates_survive_other_edits(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(AiSettingsPage::class)
            ->set('currency', 'usd')
            ->set('inputCacheHitRate', '0.1')
            ->set('inputCacheMissRate', '0.5')
            ->set('outputRate', '2')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Mijan AI settings saved.');

        $setting = AiSetting::query()->where('provider', 'deepseek')->firstOrFail();

        $this->assertSame('USD', $setting->currency);
        $this->assertEqualsWithDelta(0.1, (float) $setting->input_cache_hit_rate, 0.0000000001);
        $this->assertEqualsWithDelta(0.5, (float) $setting->input_cache_miss_rate, 0.0000000001);
        $this->assertEqualsWithDelta(2.0, (float) $setting->output_rate, 0.0000000001);
        $this->assertNotNull($setting->pricing_updated_at);

        $status = app(AiSettingsService::class)->status();

        $this->assertSame('USD', $status['pricing']['currency']);
        $this->assertEqualsWithDelta(0.1, $status['pricing']['input_cache_hit_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(0.5, $status['pricing']['input_cache_miss_rate'], 0.0000000001);
        $this->assertEqualsWithDelta(2.0, $status['pricing']['output_rate'], 0.0000000001);

        Livewire::test(AiSettingsPage::class)
            ->assertSet('currency', 'USD')
            ->assertSet('inputCacheHitRate', '0.1')
            ->assertSet('inputCacheMissRate', '0.5')
            ->assertSet('outputRate', '2')
            ->set('model', 'deepseek-v4-pro')
            ->call('save')
            ->assertHasNoErrors();

        $setting->refresh();

        $this->assertSame('deepseek-v4-pro', $setting->model);
        $this->assertSame('USD', $setting->currency);
        $this->assertEqualsWithDelta(0.1, (float) $setting->input_cache_hit_rate, 0.0000000001);
        $this->assertEqualsWithDelta(0.5, (float) $setting->input_cache_miss_rate, 0.0000000001);
        $this->assertEqualsWithDelta(2.0, (float) $setting->output_rate, 0.0000000001);

        Livewire::test(AiSettingsPage::class)
            ->set('currency', 'US')
            ->set('inputCacheHitRate', '-1')
            ->set('outputRate', 'not-a-number')
            ->call('save')
            ->assertHasErrors(['currency', 'inputCacheHitRate', 'outputRate']);
    }
}
