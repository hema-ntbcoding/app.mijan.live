<?php

namespace App\Models;

use App\Enums\BidAskSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChartDatasetCandle extends Model
{
    protected $fillable = [
        'chart_dataset_id',
        'time',
        'open',
        'high',
        'low',
        'close',
        'ask_open',
        'ask_high',
        'ask_low',
        'ask_close',
        'spread_points',
        'spread_price',
        'tick_volume',
        'real_volume',
        'trades_count',
        'bid_ask_source',
        'is_final',
        'extra',
    ];

    protected function casts(): array
    {
        return [
            'time' => 'datetime',
            'open' => 'decimal:8',
            'high' => 'decimal:8',
            'low' => 'decimal:8',
            'close' => 'decimal:8',
            'ask_open' => 'decimal:8',
            'ask_high' => 'decimal:8',
            'ask_low' => 'decimal:8',
            'ask_close' => 'decimal:8',
            'spread_points' => 'integer',
            'spread_price' => 'decimal:8',
            'tick_volume' => 'integer',
            'real_volume' => 'decimal:8',
            'trades_count' => 'integer',
            'bid_ask_source' => BidAskSource::class,
            'is_final' => 'boolean',
            'extra' => 'array',
        ];
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(ChartDataset::class, 'chart_dataset_id');
    }
}
