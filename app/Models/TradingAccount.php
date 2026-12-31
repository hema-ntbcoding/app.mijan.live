<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TradingAccount extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'account_no',
        'user_id',
        'name',
        'purpose',
        'currency',
        'starting_balance',
        'balance',
        'equity',
        'leverage',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'starting_balance' => 'decimal:2',
            'balance' => 'decimal:2',
            'equity' => 'decimal:2',
            'leverage' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TradingAccount $account) {
            if (empty($account->account_no)) {
                $account->account_no = static::generateAccountNo();
            }
        });
    }

    /**
     * Public Mijan account number (MJ-XXXXXX). Random 6 digits, unique, provider-neutral.
     */
    public static function generateAccountNo(): string
    {
        for ($attempt = 0; $attempt < 25; $attempt++) {
            $candidate = 'MJ-'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            if (! static::query()->where('account_no', $candidate)->exists()) {
                return $candidate;
            }
        }

        // Deterministic fallback derived from the next id so creation can never fail.
        $nextId = (int) (static::query()->max('id') ?? 0) + 1;

        return 'MJ-'.str_pad((string) (100000 + $nextId), 6, '0', STR_PAD_LEFT);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Internal provider mapping — never exposed in trader-facing payloads.
     */
    public function providerBinding(): HasOne
    {
        return $this->hasOne(AccountProviderBinding::class);
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }

    /**
     * A paper account is flat while it has no open positions or pending orders.
     * Position/order tables arrive with the paper order engine — until then every account is flat.
     */
    public function isFlat(): bool
    {
        return true;
    }

    /**
     * Trader-facing payload. Provider mapping (simulated / mt5_bridge / logins / workers)
     * is intentionally never included here.
     *
     * @return array<string, mixed>
     */
    public function toTraderPayload(): array
    {
        return [
            'id' => $this->id,
            'account_no' => $this->account_no,
            'name' => $this->name,
            'purpose' => $this->purpose,
            'currency' => $this->currency,
            'starting_balance' => (float) $this->starting_balance,
            'balance' => (float) $this->balance,
            'equity' => (float) $this->equity,
            'leverage' => (int) $this->leverage,
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
