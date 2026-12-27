<?php

namespace App\Services\Ai;

use App\Models\AiPricingRate;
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
     * Active per-1M-token rates used for cost calculation, grouped by model and
     * peak/off-peak tier. DB overrides win over config defaults per field.
     *
     * @return array{currency:string, models:array<string, array<string, mixed>>}
     */
    public function pricing(): array
    {
        $defaults = (array) config('ai.pricing', []);
        $setting = $this->setting();

        $rows = AiPricingRate::query()
            ->where('provider', $this->provider())
            ->get()
            ->keyBy(fn (AiPricingRate $rate) => $rate->model.'|'.$rate->tier);

        $models = [];

        foreach ((array) ($defaults['models'] ?? []) as $model => $meta) {
            $modelKey = (string) $model;

            $entry = [
                'label' => (string) ($meta['label'] ?? $modelKey),
                'aliases' => array_values(array_map('strval', (array) ($meta['aliases'] ?? [$modelKey]))),
            ];

            foreach (['off_peak', 'peak'] as $tier) {
                $defaultRates = (array) ($meta[$tier] ?? []);
                $row = $rows->get($modelKey.'|'.$tier);

                $entry[$tier] = [
                    'input_cache_hit_rate' => (float) ($row?->input_cache_hit_rate ?? ($defaultRates['input_cache_hit_rate'] ?? 0)),
                    'input_cache_miss_rate' => (float) ($row?->input_cache_miss_rate ?? ($defaultRates['input_cache_miss_rate'] ?? 0)),
                    'output_rate' => (float) ($row?->output_rate ?? ($defaultRates['output_rate'] ?? 0)),
                ];
            }

            $models[$modelKey] = $entry;
        }

        return [
            'currency' => strtoupper(trim((string) ($setting?->currency ?: ($defaults['currency'] ?? 'USD')))),
            'models' => $models,
        ];
    }

    /**
     * Persist admin settings. A blank api_key keeps the existing stored key.
     *
     * @param  array{api_key?: ?string, model?: string, base_url?: string, thinking_enabled?: bool, is_enabled?: bool, currency?: string, pricing_rates?: array<string, mixed>}  $data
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

        $pricingUpdated = false;

        if (array_key_exists('currency', $data)) {
            $pricingUpdated = true;
        }

        if (array_key_exists('pricing_rates', $data) && is_array($data['pricing_rates'])) {
            $this->savePricingRates($data['pricing_rates']);
            $pricingUpdated = true;
        }

        if ($pricingUpdated) {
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

    /**
     * @param  array<string, mixed>  $pricingRates
     */
    protected function savePricingRates(array $pricingRates): void
    {
        $provider = $this->provider();
        $defaults = (array) config('ai.pricing.models', []);

        foreach ($defaults as $model => $meta) {
            foreach (['off_peak', 'peak'] as $tier) {
                $input = $pricingRates[$model][$tier] ?? null;

                if (! is_array($input)) {
                    continue;
                }

                $fallback = (array) ($meta[$tier] ?? []);

                AiPricingRate::query()->updateOrCreate(
                    [
                        'provider' => $provider,
                        'model' => (string) $model,
                        'tier' => $tier,
                    ],
                    [
                        'input_cache_hit_rate' => $this->rateValue($input['input_cache_hit_rate'] ?? null, $fallback['input_cache_hit_rate'] ?? 0),
                        'input_cache_miss_rate' => $this->rateValue($input['input_cache_miss_rate'] ?? null, $fallback['input_cache_miss_rate'] ?? 0),
                        'output_rate' => $this->rateValue($input['output_rate'] ?? null, $fallback['output_rate'] ?? 0),
                    ],
                );
            }
        }
    }

    protected function rateValue(mixed $value, mixed $fallback): float
    {
        return is_numeric($value) ? max(0.0, (float) $value) : max(0.0, (float) $fallback);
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
