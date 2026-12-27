<?php

namespace App\Services\Ai;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Normalises DeepSeek usage payloads and converts token counts to estimated cost
 * using model-specific per-1M-token rates and DeepSeek's UTC peak schedule.
 */
class AiPricingService
{
    public function __construct(private readonly AiSettingsService $settings) {}

    public function currency(): string
    {
        return $this->settings->pricing()['currency'];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function pricingModels(): array
    {
        return $this->settings->pricing()['models'];
    }

    public function canonicalModel(?string $model): string
    {
        $models = (array) config('ai.pricing.models', []);
        $needle = trim((string) ($model ?? ''));

        foreach ($models as $key => $meta) {
            if (strcasecmp((string) $key, $needle) === 0) {
                return (string) $key;
            }

            foreach ((array) ($meta['aliases'] ?? []) as $alias) {
                if (strcasecmp((string) $alias, $needle) === 0) {
                    return (string) $key;
                }
            }
        }

        $fallback = (string) config('ai.providers.deepseek.model', 'deepseek-flash');

        if (isset($models[$fallback])) {
            return $fallback;
        }

        return (string) (array_key_first($models) ?: 'deepseek-flash');
    }

    /**
     * DeepSeek peak hours (UTC): 01:00-04:00 and 06:00-10:00, Mon-Fri,
     * excluding Chinese public holidays. Everything else is off-peak.
     */
    public function tierFor(CarbonInterface|string|null $calledAt = null): string
    {
        $date = $calledAt instanceof CarbonInterface
            ? Carbon::instance($calledAt)->utc()
            : Carbon::parse($calledAt ?? now(), 'UTC')->utc();

        if ($date->isWeekend()) {
            return 'off_peak';
        }

        if (in_array($date->toDateString(), (array) config('ai.pricing.peak_excluded_dates', []), true)) {
            return 'off_peak';
        }

        $hour = (int) $date->format('G');

        foreach ((array) config('ai.pricing.peak_hours_utc', [[1, 4], [6, 10]]) as $window) {
            $start = (int) ($window[0] ?? 0);
            $end = (int) ($window[1] ?? 0);

            if ($hour >= $start && $hour < $end) {
                return 'peak';
            }
        }

        return 'off_peak';
    }

    public function tierLabel(?string $tier): string
    {
        return $tier === 'peak' ? 'Peak' : 'Off-Peak';
    }

    /**
     * @return array{currency:string, pricing_model:string, model_label:string, tier:string, tier_label:string, input_cache_hit_rate:float, input_cache_miss_rate:float, output_rate:float}
     */
    public function ratesFor(?string $model = null, CarbonInterface|string|null $calledAt = null): array
    {
        $canonical = $this->canonicalModel($model);
        $tier = $this->tierFor($calledAt);
        $pricing = $this->settings->pricing();
        $models = $pricing['models'] ?? [];
        $meta = $models[$canonical] ?? (reset($models) ?: []);
        $tierRates = (array) ($meta[$tier] ?? []);
        $modelLabel = (string) ($meta['label'] ?? $canonical);

        return [
            'currency' => $pricing['currency'],
            'pricing_model' => $canonical,
            'model_label' => $modelLabel,
            'tier' => $tier,
            'tier_label' => $this->tierLabel($tier),
            'input_cache_hit_rate' => (float) ($tierRates['input_cache_hit_rate'] ?? 0),
            'input_cache_miss_rate' => (float) ($tierRates['input_cache_miss_rate'] ?? 0),
            'output_rate' => (float) ($tierRates['output_rate'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $usage
     * @return array{has_usage:bool, prompt_tokens:int, completion_tokens:int, total_tokens:int, cached_tokens:int, cache_miss_tokens:int, reasoning_tokens:int}
     */
    public function normalizeUsage(array $usage): array
    {
        $hasUsage = array_key_exists('prompt_tokens', $usage)
            || array_key_exists('completion_tokens', $usage)
            || array_key_exists('total_tokens', $usage);

        $prompt = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $completion = max(0, (int) ($usage['completion_tokens'] ?? 0));
        $total = max(0, (int) ($usage['total_tokens'] ?? ($prompt + $completion)));

        $cached = $usage['prompt_cache_hit_tokens']
            ?? data_get($usage, 'prompt_tokens_details.cached_tokens')
            ?? 0;
        $cached = max(0, min($prompt > 0 ? $prompt : $cached, (int) $cached));

        $miss = $usage['prompt_cache_miss_tokens'] ?? null;
        $miss = $miss !== null
            ? max(0, (int) $miss)
            : max(0, $prompt - $cached);

        $reasoning = max(0, (int) data_get($usage, 'completion_tokens_details.reasoning_tokens', 0));

        return [
            'has_usage' => $hasUsage,
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => $total,
            'cached_tokens' => $cached,
            'cache_miss_tokens' => $miss,
            'reasoning_tokens' => $reasoning,
        ];
    }

    /**
     * @param  array<string, mixed>  $usage
     * @param  array<string, mixed>|null  $rates  Result of ratesFor() (or a flat rates array)
     * @return array{has_usage:bool, prompt_tokens:int, completion_tokens:int, total_tokens:int, cached_tokens:int, cache_miss_tokens:int, reasoning_tokens:int, currency:string, pricing_model:string, model_label:string, tier:string, tier_label:string, cache_hit_rate:float, cache_miss_rate:float, output_rate:float, cache_hit_cost:float, cache_miss_cost:float, output_cost:float, total_cost:float}
     */
    public function calculate(array $usage, ?array $rates = null): array
    {
        $rates = array_merge($this->ratesFor(), $rates ?? []);
        $normalized = $this->normalizeUsage($usage);

        $hitRate = max(0.0, (float) ($rates['input_cache_hit_rate'] ?? 0));
        $missRate = max(0.0, (float) ($rates['input_cache_miss_rate'] ?? 0));
        $outputRate = max(0.0, (float) ($rates['output_rate'] ?? 0));
        $tier = (string) ($rates['tier'] ?? 'off_peak');

        $hitCost = round(($normalized['cached_tokens'] / 1_000_000) * $hitRate, 12);
        $missCost = round(($normalized['cache_miss_tokens'] / 1_000_000) * $missRate, 12);
        $outputCost = round(($normalized['completion_tokens'] / 1_000_000) * $outputRate, 12);

        return [
            ...$normalized,
            'currency' => strtoupper((string) ($rates['currency'] ?? 'USD')),
            'pricing_model' => (string) ($rates['pricing_model'] ?? $this->canonicalModel(null)),
            'model_label' => (string) ($rates['model_label'] ?? ''),
            'tier' => $tier,
            'tier_label' => (string) ($rates['tier_label'] ?? $this->tierLabel($tier)),
            'cache_hit_rate' => $hitRate,
            'cache_miss_rate' => $missRate,
            'output_rate' => $outputRate,
            'cache_hit_cost' => $hitCost,
            'cache_miss_cost' => $missCost,
            'output_cost' => $outputCost,
            'total_cost' => round($hitCost + $missCost + $outputCost, 12),
        ];
    }

    public function formatCost(float|int|string|null $cost, string $currency = 'USD'): string
    {
        $value = (float) $cost;

        if (abs($value) < 1e-12) {
            return strtoupper($currency).' 0.000000';
        }

        $decimals = abs($value) < 0.0001 ? 8 : 6;

        return strtoupper($currency).' '.number_format($value, $decimals, '.', '');
    }

    public function formatTokens(int $tokens): string
    {
        return number_format($tokens);
    }
}
