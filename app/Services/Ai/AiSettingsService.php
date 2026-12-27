<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use App\Services\Ai\Data\AiConfig;

class AiSettingsService
{
    public function provider(): string
    {
        return (string) config('ai.default_provider', 'deepseek');
    }

    public function setting(): ?AiSetting
    {
        return AiSetting::query()->where('provider', $this->provider())->first();
    }

    public function defaults(): array
    {
        return (array) config('ai.providers.'.$this->provider(), []);
    }

    /**
     * Build the active provider config from admin settings, falling back to .env / config defaults
     * for any field that was not saved in the database.
     */
    public function config(): AiConfig
    {
        return $this->configFromInputs(null, null, null, null, null);
    }

    /**
     * Build a config from unsaved admin form values (used by "Test connection").
     * Blank inputs fall back to the saved setting / env value.
     */
    public function configFromInputs(
        ?string $apiKey,
        ?string $model,
        ?string $baseUrl,
        ?bool $thinking,
        ?bool $enabled,
    ): AiConfig {
        $defaults = $this->defaults();
        $setting = $this->setting();

        $resolvedKey = trim((string) ($apiKey ?? ''));
        if ($resolvedKey === '') {
            $resolvedKey = trim((string) ($setting?->api_key ?: ($defaults['api_key'] ?? '')));
        }

        $resolvedModel = trim((string) ($model ?? ''));
        if ($resolvedModel === '') {
            $resolvedModel = trim((string) ($setting?->model ?: ($defaults['model'] ?? 'deepseek-flash')));
        }

        $resolvedBase = trim((string) ($baseUrl ?? ''));
        if ($resolvedBase === '') {
            $resolvedBase = trim((string) ($setting?->base_url ?: ($defaults['base_url'] ?? 'https://api.deepseek.com')));
        }

        $resolvedThinking = $thinking ?? ($setting ? (bool) $setting->thinking_enabled : (bool) ($defaults['thinking'] ?? false));
        $resolvedEnabled = $enabled ?? ($setting ? (bool) $setting->is_enabled : true);

        return new AiConfig(
            provider: $this->provider(),
            apiKey: $resolvedKey,
            baseUrl: rtrim($resolvedBase, '/'),
            model: $resolvedModel,
            thinking: $resolvedThinking,
            enabled: $resolvedEnabled,
            timeout: max(10, (int) ($defaults['timeout'] ?? 180)),
            connectTimeout: max(3, (int) ($defaults['connect_timeout'] ?? 15)),
            maxTokens: max(256, (int) ($defaults['max_tokens'] ?? 4096)),
            temperature: (float) ($defaults['temperature'] ?? 0.7),
        );
    }

    /**
     * Active per-1M-token rates used for cost calculation.
     *
     * @return array{currency:string, input_cache_hit_rate:float, input_cache_miss_rate:float, output_rate:float}
     */
    public function pricing(): array
    {
        $defaults = (array) config('ai.pricing', []);
        $setting = $this->setting();

        return [
            'currency' => strtoupper(trim((string) ($setting?->currency ?: ($defaults['currency'] ?? 'USD')))),
            'input_cache_hit_rate' => (float) ($setting?->input_cache_hit_rate ?? ($defaults['input_cache_hit_rate'] ?? 0)),
            'input_cache_miss_rate' => (float) ($setting?->input_cache_miss_rate ?? ($defaults['input_cache_miss_rate'] ?? 0)),
            'output_rate' => (float) ($setting?->output_rate ?? ($defaults['output_rate'] ?? 0)),
        ];
    }

    /**
     * Persist admin settings. A blank api_key keeps the existing stored key.
     *
     * @param  array{api_key?: ?string, model?: string, base_url?: string, thinking_enabled?: bool, is_enabled?: bool, currency?: string, input_cache_hit_rate?: mixed, input_cache_miss_rate?: mixed, output_rate?: mixed}  $data
     */
    public function save(array $data): AiSetting
    {
        $defaults = $this->defaults();
        $pricingDefaults = (array) config('ai.pricing', []);
        $setting = AiSetting::query()->firstOrNew(['provider' => $this->provider()]);

        $setting->model = trim((string) ($data['model'] ?? $setting->model ?? ($defaults['model'] ?? 'deepseek-flash')));
        $setting->base_url = rtrim(trim((string) ($data['base_url'] ?? $setting->base_url ?? ($defaults['base_url'] ?? 'https://api.deepseek.com'))), '/');
        $setting->thinking_enabled = (bool) ($data['thinking_enabled'] ?? false);
        $setting->is_enabled = (bool) ($data['is_enabled'] ?? true);
        $setting->currency = strtoupper(trim((string) ($data['currency'] ?? $setting->currency ?? ($pricingDefaults['currency'] ?? 'USD'))));
        $setting->input_cache_hit_rate = (float) ($data['input_cache_hit_rate'] ?? $setting->input_cache_hit_rate ?? ($pricingDefaults['input_cache_hit_rate'] ?? 0));
        $setting->input_cache_miss_rate = (float) ($data['input_cache_miss_rate'] ?? $setting->input_cache_miss_rate ?? ($pricingDefaults['input_cache_miss_rate'] ?? 0));
        $setting->output_rate = (float) ($data['output_rate'] ?? $setting->output_rate ?? ($pricingDefaults['output_rate'] ?? 0));

        if (array_key_exists('currency', $data)
            || array_key_exists('input_cache_hit_rate', $data)
            || array_key_exists('input_cache_miss_rate', $data)
            || array_key_exists('output_rate', $data)) {
            $setting->pricing_updated_at = now();
        }

        $newKey = trim((string) ($data['api_key'] ?? ''));
        if ($newKey !== '') {
            $setting->api_key = $newKey;
        }

        $setting->last_tested_at = null;
        $setting->last_test_status = null;
        $setting->last_error = null;
        $setting->save();

        return $setting;
    }

    public function removeKey(): void
    {
        $setting = $this->setting();

        if (! $setting) {
            return;
        }

        $setting->forceFill([
            'api_key' => null,
            'last_tested_at' => null,
            'last_test_status' => null,
            'last_error' => null,
        ])->save();
    }

    public function markTestResult(bool $passed, ?string $message = null, ?AiConfig $testedConfig = null): void
    {
        $setting = $this->setting();

        if (! $setting) {
            $testedConfig ??= $this->config();
            $setting = new AiSetting([
                'provider' => $this->provider(),
                'model' => $testedConfig->model,
                'base_url' => $testedConfig->baseUrl,
                'thinking_enabled' => $testedConfig->thinking,
                'is_enabled' => true,
            ]);
        }

        $setting->last_tested_at = now();
        $setting->last_test_status = $passed ? 'connected' : 'failed';
        $setting->last_error = $passed ? null : $message;
        $setting->save();
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $defaults = $this->defaults();
        $setting = $this->setting();
        $config = $this->config();

        $source = 'none';
        if (trim((string) ($setting?->api_key ?? '')) !== '') {
            $source = 'database';
        } elseif (trim((string) ($defaults['api_key'] ?? '')) !== '') {
            $source = 'env';
        }

        return [
            'configured' => $config->configured(),
            'has_key' => $config->apiKey !== '',
            'key_source' => $source,
            'masked_key' => $config->apiKey !== '' ? $this->maskKey($config->apiKey) : null,
            'enabled' => $config->enabled,
            'model' => $config->model,
            'base_url' => $config->baseUrl,
            'thinking' => $config->thinking,
            'pricing' => $this->pricing(),
            'last_tested_at' => $setting?->last_tested_at,
            'last_test_status' => $setting?->last_test_status,
            'last_error' => $setting?->last_error,
        ];
    }

    public function maskKey(string $key): string
    {
        $key = trim($key);

        if (strlen($key) <= 8) {
            return str_repeat('•', 10);
        }

        return substr($key, 0, 3).str_repeat('•', 10).substr($key, -4);
    }
}
