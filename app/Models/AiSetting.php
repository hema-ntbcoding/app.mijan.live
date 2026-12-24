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
            'last_tested_at' => 'datetime',
        ];
    }
}
