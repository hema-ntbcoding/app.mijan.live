<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaperOrder extends Model
{
    public const SIDE_BUY = 'buy';

    public const SIDE_SELL = 'sell';

    public const TYPE_MARKET = 'market';

    public const TYPE_LIMIT = 'limit';

    public const TYPE_STOP_LIMIT = 'stop_limit';

    public const STATUS_PENDING = 'pending';

    public const STATUS_TRIGGERED = 'triggered';

    public const STATUS_FILLED = 'filled';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'trading_account_id',
        'symbol_id',
        'side',
        'type',
        'status',
        'qty',
        'price',
        'stop_price',
        'sl_price',
        'tp_price',
        'filled_qty',
        'filled_price',
        'client_order_id',
        'filled_at',
        'triggered_at',
        'cancelled_at',
        'expired_at',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:8',
            'price' => 'decimal:8',
            'stop_price' => 'decimal:8',
            'sl_price' => 'decimal:8',
            'tp_price' => 'decimal:8',
            'filled_qty' => 'decimal:8',
            'filled_price' => 'decimal:8',
            'filled_at' => 'datetime',
            'triggered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    /**
     * Pending (untriggered limit / stop-limit) or triggered-but-unfilled (working limit).
     */
    public function isWorking(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_TRIGGERED], true);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class, 'trading_account_id');
    }

    public function symbol(): BelongsTo
    {
        return $this->belongsTo(Symbol::class);
    }

    public function position(): HasOne
    {
        return $this->hasOne(PaperPosition::class, 'order_id');
    }

    public function fills(): HasMany
    {
        return $this->hasMany(PaperFill::class, 'order_id');
    }
}
