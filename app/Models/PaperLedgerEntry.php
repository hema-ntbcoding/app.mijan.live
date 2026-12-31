<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaperLedgerEntry extends Model
{
    public const TYPE_REALIZED_PNL = 'realized_pnl';

    public const TYPE_COMMISSION = 'commission';

    public const TYPE_SWAP = 'swap';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const UPDATED_AT = null;

    protected $fillable = [
        'trading_account_id',
        'position_id',
        'type',
        'amount',
        'balance_after',
        'description',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class, 'trading_account_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(PaperPosition::class, 'position_id');
    }
}
