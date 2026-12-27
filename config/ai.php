<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default AI Provider
    |--------------------------------------------------------------------------
    | Mijan AI always talks to the platform's own gateway. Provider credentials
    | and model selection are managed by admins (Admin -> AI Settings) and never
    | exposed to traders or the browser.
    */
    'default_provider' => 'deepseek',

    'providers' => [

        'deepseek' => [
            'name' => 'DeepSeek',
            'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
            'api_key' => env('DEEPSEEK_API_KEY'),
            // DeepSeek-V4.1-Flash is served by the `deepseek-flash` model ID.
            'model' => env('DEEPSEEK_MODEL', 'deepseek-flash'),
            'thinking' => (bool) env('DEEPSEEK_THINKING', false),
            'timeout' => (int) env('DEEPSEEK_TIMEOUT', 180),
            'connect_timeout' => (int) env('DEEPSEEK_CONNECT_TIMEOUT', 15),
            'max_tokens' => (int) env('DEEPSEEK_MAX_TOKENS', 4096),
            'temperature' => (float) env('DEEPSEEK_TEMPERATURE', 0.7),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Mijan AI Chat Limits
    |--------------------------------------------------------------------------
    | Everything sent to the provider is bounded so a single prompt cannot blow
    | up cost, memory or request body limits.
    */
    'chat' => [
        'max_prompt_chars' => 2000,
        'max_images' => 4,
        'max_image_bytes' => 5 * 1024 * 1024,
        'max_input_candles' => 200,
        'context_candles' => 80,
        'history_messages' => 8,
        'max_history_chars' => 4000,
        'max_tool_result_chars' => 1200,
        'max_drawings_in_context' => 10,
        'max_swing_levels_in_context' => 6,
        'max_fvg_zones_in_context' => 6,
        'max_blocks_in_context' => 6,
        'max_tokens_chat' => 800,
        'max_tokens_action' => 2048,
        'rate_limit_per_minute' => 20,
        'default_prompt_limit' => (int) env('AI_DEFAULT_PROMPT_LIMIT', 50),
        'max_prompt_limit' => 100000,
    ],

    'suggested_models' => [
        'deepseek-flash' => 'DeepSeek V4.1 Flash — fast, vision + tool calling',
        'deepseek-v4-pro' => 'DeepSeek V4 Pro — deeper reasoning, text only',
    ],

    /*
    |--------------------------------------------------------------------------
    | Token pricing (admin editable, per model + peak/off-peak)
    |--------------------------------------------------------------------------
    | Rates are per 1,000,000 tokens in the configured currency. DeepSeek bills
    | peak hours at 2x the off-peak rate. Peak hours are 01:00-04:00 and
    | 06:00-10:00 UTC, Monday-Friday, excluding Chinese public holidays; all
    | other hours (including weekends and holidays in full) are off-peak.
    | Admins can override these rates in Admin -> AI Settings; every usage
    | record stores its own rate snapshot and pricing tier.
    */
    'pricing' => [
        'currency' => env('AI_PRICING_CURRENCY', 'USD'),
        'timezone' => 'UTC',
        'peak_hours_utc' => [
            [1, 4],
            [6, 10],
        ],
        // Chinese statutory public holidays (UTC dates). Extend yearly when the
        // State Council publishes the next holiday calendar.
        'peak_excluded_dates' => [
            '2026-01-01', '2026-02-17', '2026-05-01', '2026-06-19', '2026-09-25', '2026-10-01',
            '2027-01-01', '2027-02-06', '2027-05-01', '2027-06-09', '2027-09-15', '2027-10-01',
        ],
        'models' => [
            'deepseek-flash' => [
                'label' => 'DeepSeek V4.1 Flash',
                'aliases' => ['deepseek-flash', 'deepseek-v4-flash', 'deepseek-v4-flash-vision-exp'],
                'off_peak' => [
                    'input_cache_hit_rate' => 0.003,
                    'input_cache_miss_rate' => 0.15,
                    'output_rate' => 0.6,
                ],
                'peak' => [
                    'input_cache_hit_rate' => 0.006,
                    'input_cache_miss_rate' => 0.3,
                    'output_rate' => 1.2,
                ],
            ],
            'deepseek-v4-pro' => [
                'label' => 'DeepSeek V4 Pro',
                'aliases' => ['deepseek-v4-pro'],
                'off_peak' => [
                    'input_cache_hit_rate' => 0.022,
                    'input_cache_miss_rate' => 0.66,
                    'output_rate' => 1.98,
                ],
                'peak' => [
                    'input_cache_hit_rate' => 0.044,
                    'input_cache_miss_rate' => 1.32,
                    'output_rate' => 3.96,
                ],
            ],
        ],
    ],

];
