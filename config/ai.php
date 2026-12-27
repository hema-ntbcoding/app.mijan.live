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
    | Token pricing (admin editable)
    |--------------------------------------------------------------------------
    | Rates are per 1,000,000 tokens in the configured currency. Admins can
    | override them in Admin -> AI Settings; each usage record keeps a snapshot.
    */
    'pricing' => [
        'currency' => env('AI_PRICING_CURRENCY', 'USD'),
        'input_cache_hit_rate' => (float) env('AI_PRICE_INPUT_CACHE_HIT_PER_MILLION', 0),
        'input_cache_miss_rate' => (float) env('AI_PRICE_INPUT_CACHE_MISS_PER_MILLION', 0),
        'output_rate' => (float) env('AI_PRICE_OUTPUT_PER_MILLION', 0),
    ],

];
