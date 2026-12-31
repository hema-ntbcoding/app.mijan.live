<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaperPosition extends Model
{
    public const SIDE_BUY = 'buy';

    public const SIDE_SELL = 'sell';

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const REASON_MANUAL = 'manual';

    public const REASON_CLOSE_ALL = 'close_all';

    public const REASON_SL = 'sl_hit';

    public const REASON_TP = 'tp_hit';

    public const REASON_STOP_OUT = 'stop_out';

    protected $fillable = [
        'trading_account_id',
        'symbol_id',
        'order_id',
        'side',
        'qty',
        'entry_price',
        'sl_price',
        'tp_price',
        'margin_used',
        'status',
        'close_price',
        'realized_pnl',
        'close_reason',
        'opened_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:8',
            'entry_price' => 'decimal:8',
            'sl_price' => 'decimal:8',
            'tp_price' => 'decimal:8',
            'margin_used' => 'decimal:2',
            'close_price' => 'decimal:8',
            'realized_pnl' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaperOrder::class, 'order_id');
    }

    public function fills(): HasMany
    {
        return $this->hasMany(PaperFill::class, 'position_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isLong(): bool
    {
        return $this->side === self::SIDE_BUY;
    }
}
