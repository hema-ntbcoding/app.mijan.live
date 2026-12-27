<?php

namespace App\Livewire\Panels\Admin\Integrations;

use App\Livewire\Panels\CorePanelComponent;
use App\Services\Ai\AiSettingsService;
use App\Services\Ai\DeepSeekProvider;
use App\Services\Ai\Exceptions\AiException;
use Livewire\Attributes\Layout;
use Throwable;

#[Layout('components.dashboard', ['title' => 'AI Settings'])]
class AiSettingsPage extends CorePanelComponent
{
    public string $apiKey = '';

    public string $model = 'deepseek-flash';

    public string $baseUrl = 'https://api.deepseek.com';

    public bool $thinkingEnabled = false;

    public bool $isEnabled = true;

    public string $currency = 'USD';

    /** @var array<string, array<string, array<string, string>>> */
    public array $pricingRates = [];

    public ?string $feedback = null;

    public ?string $error = null;

    public ?string $testFeedback = null;

    public ?string $testError = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function mount(AiSettingsService $settings): void
    {
        $config = $settings->config();
        $pricing = $settings->pricing();

        $this->model = $config->model;
        $this->baseUrl = $config->baseUrl;
        $this->thinkingEnabled = $config->thinking;
        $this->isEnabled = $config->enabled;
        $this->currency = $pricing['currency'];
        $this->pricingRates = [];

        foreach (($pricing['models'] ?? []) as $modelKey => $meta) {
            foreach (['off_peak', 'peak'] as $tier) {
                $rates = (array) ($meta[$tier] ?? []);

                foreach (['input_cache_hit_rate', 'input_cache_miss_rate', 'output_rate'] as $field) {
                    $this->pricingRates[$modelKey][$tier][$field] = (string) ($rates[$field] ?? 0);
                }
            }
        }
    }

    public function save(AiSettingsService $settings): void
    {
        $this->resetMessages();

        $data = $this->validateSettings();

        $settings->save([
            'api_key' => $data['apiKey'] ?? null,
            'model' => $data['model'],
            'base_url' => $data['baseUrl'],
            'thinking_enabled' => (bool) $data['thinkingEnabled'],
            'is_enabled' => (bool) $data['isEnabled'],
            'currency' => strtoupper(trim((string) $data['currency'])),
            'pricing_rates' => $data['pricingRates'],
        ]);

        $this->apiKey = '';
        $this->feedback = 'Mijan AI settings saved.';
    }

    public function testConnection(AiSettingsService $settings, DeepSeekProvider $provider): void
    {
        $this->resetMessages();

        $data = $this->validateSettings();

        $config = $settings->configFromInputs(
            apiKey: trim($this->apiKey),
            model: $data['model'],
            baseUrl: rtrim($data['baseUrl'], '/'),
            thinking: (bool) $data['thinkingEnabled'],
            enabled: true,
        );

        if (! $config->configured()) {
            $this->testError = 'Test karne ke liye pehle DeepSeek API key enter karo.';

            return;
        }

        try {
            $models = $provider->listModels($config);

            if ($models !== [] && ! in_array($config->model, $models, true)) {
                throw new AiException("API key valid hai lekin model '{$config->model}' available models me nahi mila. Available: ".implode(', ', array_slice($models, 0, 8)));
            }

            $settings->markTestResult(true, testedConfig: $config);
            $this->testFeedback = 'DeepSeek connected — API key valid hai aur '.$config->model.' ready hai.';
        } catch (Throwable $e) {
            $message = $e instanceof AiException ? $e->getMessage() : 'Connection test failed: '.$e->getMessage();
            $settings->markTestResult(false, $message, $config);
            $this->testError = $message;
        }
    }

    public function removeKey(AiSettingsService $settings): void
    {
        $this->resetMessages();
        $settings->removeKey();
        $this->apiKey = '';
        $this->feedback = 'Saved DeepSeek API key remove kar di gayi.';
    }

    /**
     * @return array{apiKey?: ?string, model: string, baseUrl: string, thinkingEnabled: bool, isEnabled: bool, currency: string, pricingRates: array<string, mixed>}
     */
    protected function validateSettings(): array
    {
        return $this->validate([
            'apiKey' => ['nullable', 'string', 'max:500', 'regex:/^[A-Za-z0-9_\-\.]*$/'],
            'model' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9._:\/-]+$/'],
            'baseUrl' => ['required', 'string', 'max:255', 'url:https'],
            'thinkingEnabled' => ['boolean'],
            'isEnabled' => ['boolean'],
            'currency' => ['required', 'string', 'max:8', 'regex:/^[A-Za-z]{3}$/'],
            'pricingRates' => ['required', 'array'],
            'pricingRates.*' => ['array'],
            'pricingRates.*.*' => ['array'],
            'pricingRates.*.*.input_cache_hit_rate' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'pricingRates.*.*.input_cache_miss_rate' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'pricingRates.*.*.output_rate' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ], [
            'apiKey.regex' => 'API key me sirf letters, numbers, dash, underscore aur dot allowed hain.',
            'model.regex' => 'Model ID me invalid characters hain.',
            'baseUrl.url' => 'Base URL valid HTTPS URL hona chahiye.',
            'currency.regex' => 'Currency 3-letter code hona chahiye (e.g. USD, CNY).',
            'pricingRates.*.*.input_cache_hit_rate.numeric' => 'Input cache hit rate numeric hona chahiye.',
            'pricingRates.*.*.input_cache_miss_rate.numeric' => 'Input cache miss rate numeric hona chahiye.',
            'pricingRates.*.*.output_rate.numeric' => 'Output rate numeric hona chahiye.',
        ], [
            'apiKey' => 'API key',
            'model' => 'Model ID',
            'baseUrl' => 'Base URL',
            'currency' => 'Currency',
            'pricingRates' => 'Model pricing rates',
        ]);
    }

    protected function resetMessages(): void
    {
        $this->feedback = null;
        $this->error = null;
        $this->testFeedback = null;
        $this->testError = null;
    }

    public function render(AiSettingsService $settings)
    {
        return view('livewire.panels.admin.integrations.ai-settings-page', [
            'status' => $settings->status(),
            'suggestedModels' => (array) config('ai.suggested_models', []),
        ]);
    }
}
