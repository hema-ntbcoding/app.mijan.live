<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiPricingRate extends Model
{
    protected $fillable = [
        'provider',
        'model',
        'tier',
        'input_cache_hit_rate',
        'input_cache_miss_rate',
        'output_rate',
    ];

    protected function casts(): array
    {
        return [
            'input_cache_hit_rate' => 'decimal:10',
            'input_cache_miss_rate' => 'decimal:10',
            'output_rate' => 'decimal:10',
        ];
    }
}
