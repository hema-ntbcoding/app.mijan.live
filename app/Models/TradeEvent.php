<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only audit trail for the paper trading engine. Every accepted/rejected
 * command and every position lifecycle transition lands here.
 */
class TradeEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'trading_account_id',
        'user_id',
        'symbol_id',
        'order_id',
        'position_id',
        'event_type',
        'payload',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @param  array{user_id?: ?int, symbol_id?: ?int, order_id?: ?int, position_id?: ?int}  $context
     * @param  array<string, mixed>  $payload
     */
    public static function log(int $tradingAccountId, string $eventType, array $context = [], array $payload = []): self
    {
        return static::query()->create([
            'trading_account_id' => $tradingAccountId,
            'user_id' => $context['user_id'] ?? auth()->id(),
            'symbol_id' => $context['symbol_id'] ?? null,
            'order_id' => $context['order_id'] ?? null,
            'position_id' => $context['position_id'] ?? null,
            'event_type' => $eventType,
            'payload' => $payload ?: null,
            'created_at' => now(),
        ]);
    }
}
