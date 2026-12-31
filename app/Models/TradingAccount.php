<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TradingAccount extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    public const CURRENCY_USD = 'USD';

    public const CURRENCY_INR = 'INR';

    public const VENUE_GLOBAL = 'global';

    public const VENUE_FYERS = 'fyers';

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
        'allowed_symbols',
        'allowed_markets',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'starting_balance' => 'decimal:2',
            'balance' => 'decimal:2',
            'equity' => 'decimal:2',
            'leverage' => 'integer',
            'allowed_symbols' => 'array',
            'allowed_markets' => 'array',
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

    public function isInr(): bool
    {
        return $this->currency === self::CURRENCY_INR;
    }

    /**
     * INR accounts route to Fyers (NSE/BSE/MCX); USD accounts use the global Exness/Binance feed.
     */
    public function venue(): string
    {
        return $this->isInr() ? self::VENUE_FYERS : self::VENUE_GLOBAL;
    }

    public function currencySymbol(): string
    {
        return (string) (config('paper.currency_symbols.'.$this->currency) ?? ($this->isInr() ? '₹' : '$'));
    }

    /**
     * Whether this account is allowed to trade the given symbol.
     * USD accounts only trade their selected symbols; INR (Fyers) accounts only trade their selected segments.
     */
    public function canTradeSymbol(?Symbol $symbol): bool
    {
        if (! $symbol || $symbol->is_active !== true) {
            return false;
        }

        $market = $symbol->market_type instanceof \App\Enums\MarketType
            ? $symbol->market_type->value
            : (string) $symbol->market_type;

        if ($this->isInr()) {
            $fyersSourceId = (int) DataSource::query()->where('code', 'fyers')->value('id');

            if ($fyersSourceId === 0 || (int) $symbol->data_source_id !== $fyersSourceId) {
                return false;
            }

            $allowed = $this->allowed_markets ?: [];

            return in_array('all', $allowed, true) || in_array($market, $allowed, true);
        }

        $sourceIds = DataSource::query()
            ->whereIn('code', (array) config('paper.usd_symbol_sources', ['exness', 'binance']))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! in_array((int) $symbol->data_source_id, $sourceIds, true)) {
            return false;
        }

        return in_array($symbol->code, $this->allowed_symbols ?: [], true);
    }

    /**
     * A paper account is flat while it has no open positions or pending orders.
     */
    public function isFlat(): bool
    {
        return ! $this->positions()->where('status', PaperPosition::STATUS_OPEN)->exists()
            && ! $this->orders()->whereIn('status', [PaperOrder::STATUS_PENDING, PaperOrder::STATUS_TRIGGERED])->exists();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PaperOrder::class);
    }

    public function positions(): HasMany
    {
        return $this->hasMany(PaperPosition::class);
    }

    public function fills(): HasMany
    {
        return $this->hasMany(PaperFill::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(PaperLedgerEntry::class);
    }

    public function tradeEvents(): HasMany
    {
        return $this->hasMany(TradeEvent::class);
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
            'allowed_symbols' => $this->allowed_symbols ?: [],
            'allowed_markets' => $this->allowed_markets ?: [],
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
