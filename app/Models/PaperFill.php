<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaperFill extends Model
{
    public const KIND_OPEN = 'open';

    public const KIND_CLOSE = 'close';

    protected $fillable = [
        'trading_account_id',
        'symbol_id',
        'order_id',
        'position_id',
        'kind',
        'side',
        'qty',
        'price',
        'spread',
        'commission',
        'realized_pnl',
        'reason',
        'filled_at',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:8',
            'price' => 'decimal:8',
            'spread' => 'decimal:8',
            'commission' => 'decimal:2',
            'realized_pnl' => 'decimal:2',
            'filled_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class, 'trading_account_id');
    }

    public function symbol(): BelongsTo
    {
        return $this->belongsTo(Symbol::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(PaperPosition::class, 'position_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaperOrder::class, 'order_id');
    }
}
