<?php

namespace App\Models;

use App\Enums\MarketType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Symbol extends Model
{
    protected $fillable = [
        'data_source_id',
        'code',
        'provider_symbol',
        'name',
        'market_type',
        'digits',
        'point',
        'tick_size',
        'contract_size',
        'base_currency',
        'quote_currency',
        'trading_sessions',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'market_type' => MarketType::class,
            'digits' => 'integer',
            'point' => 'decimal:10',
            'tick_size' => 'decimal:10',
            'contract_size' => 'decimal:8',
            'trading_sessions' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(DataSource::class, 'data_source_id');
    }

    public function candles(): HasMany
    {
        return $this->hasMany(MarketCandle::class);
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(DataSyncRun::class);
    }

    public function quote(): HasOne
    {
        return $this->hasOne(MarketQuote::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Convert a spread given in broker points into a price value (e.g. 230 points * 0.001 = 0.23).
     */
    public function pointsToPrice(int $points): string
    {
        return number_format($points * (float) $this->point, $this->digits, '.', '');
    }
}
