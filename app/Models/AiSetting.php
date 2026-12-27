<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiSetting extends Model
{
    protected $fillable = [
        'provider',
        'api_key',
        'model',
        'base_url',
        'thinking_enabled',
        'is_enabled',
        'currency',
        'input_cache_hit_rate',
        'input_cache_miss_rate',
        'output_rate',
        'pricing_updated_at',
        'last_tested_at',
        'last_test_status',
        'last_error',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'thinking_enabled' => 'boolean',
            'is_enabled' => 'boolean',
            'input_cache_hit_rate' => 'decimal:10',
            'input_cache_miss_rate' => 'decimal:10',
            'output_rate' => 'decimal:10',
            'pricing_updated_at' => 'datetime',
            'last_tested_at' => 'datetime',
        ];
    }
}
