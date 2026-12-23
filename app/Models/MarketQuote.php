<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Latest bid/ask snapshot for a symbol (one row per symbol, overwritten by the live recorder).
 */
class MarketQuote extends Model
{
    protected $fillable = [
        'symbol_id',
        'bid',
        'ask',
        'spread',
        'bid_qty',
        'ask_qty',
        'source',
        'quoted_at',
    ];

    protected function casts(): array
    {
        return [
            'bid' => 'decimal:8',
            'ask' => 'decimal:8',
            'spread' => 'decimal:8',
            'bid_qty' => 'decimal:8',
            'ask_qty' => 'decimal:8',
            'quoted_at' => 'datetime',
        ];
    }

    public function symbol(): BelongsTo
    {
        return $this->belongsTo(Symbol::class);
    }
}
