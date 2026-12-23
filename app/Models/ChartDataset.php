<?php

namespace App\Models;

use App\Enums\DatasetStatus;
use App\Enums\DatasetVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChartDataset extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'symbol_label',
        'market_type',
        'base_timeframe',
        'start_at',
        'end_at',
        'candle_count',
        'generator_type',
        'generator_params',
        'seed',
        'visibility',
        'status',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'candle_count' => 'integer',
            'generator_params' => 'array',
            'seed' => 'integer',
            'visibility' => DatasetVisibility::class,
            'status' => DatasetStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function candles(): HasMany
    {
        return $this->hasMany(ChartDatasetCandle::class);
    }

    public function scopeReady(Builder $query): Builder
    {
        return $query->where('status', DatasetStatus::Ready);
    }

    public function isReady(): bool
    {
        return $this->status === DatasetStatus::Ready;
    }
}
