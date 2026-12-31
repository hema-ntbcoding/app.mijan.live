<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Internal, admin-only mapping between a public Mijan trading account and the
 * provider that actually executes it (simulated engine, MT5 bridge, ...).
 */
class AccountProviderBinding extends Model
{
    protected $fillable = [
        'trading_account_id',
        'provider',
        'provider_account_ref',
        'provider_meta',
    ];

    protected $hidden = [
        'provider_account_ref',
        'provider_meta',
    ];

    protected function casts(): array
    {
        return [
            'provider_meta' => 'array',
        ];
    }

    public function tradingAccount(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class);
    }
}
