<?php

namespace App\Services\Ai;

/**
 * Normalises DeepSeek usage payloads and converts token counts to estimated cost
 * using the active per-1M-token rates.
 */
class AiPricingService
{
    public function __construct(private readonly AiSettingsService $settings) {}

    /**
     * @return array{currency:string, input_cache_hit_rate:float, input_cache_miss_rate:float, output_rate:float}
     */
    public function currentRates(): array
    {
        return $this->settings->pricing();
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
     * @param  array<string, mixed>|null  $rates
     * @return array{has_usage:bool, prompt_tokens:int, completion_tokens:int, total_tokens:int, cached_tokens:int, cache_miss_tokens:int, reasoning_tokens:int, currency:string, cache_hit_rate:float, cache_miss_rate:float, output_rate:float, cache_hit_cost:float, cache_miss_cost:float, output_cost:float, total_cost:float}
     */
    public function calculate(array $usage, ?array $rates = null): array
    {
        $rates = array_merge($this->currentRates(), $rates ?? []);
        $normalized = $this->normalizeUsage($usage);

        $hitRate = max(0.0, (float) ($rates['input_cache_hit_rate'] ?? 0));
        $missRate = max(0.0, (float) ($rates['input_cache_miss_rate'] ?? 0));
        $outputRate = max(0.0, (float) ($rates['output_rate'] ?? 0));

        $hitCost = round(($normalized['cached_tokens'] / 1_000_000) * $hitRate, 12);
        $missCost = round(($normalized['cache_miss_tokens'] / 1_000_000) * $missRate, 12);
        $outputCost = round(($normalized['completion_tokens'] / 1_000_000) * $outputRate, 12);

        return [
            ...$normalized,
            'currency' => strtoupper((string) ($rates['currency'] ?? 'USD')),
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
