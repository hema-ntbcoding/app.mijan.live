<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Admin-authoritative risk policy. A platform row holds hard caps; an optional
 * per-trader row can only tighten those caps (enforced by RiskPolicyService).
 */
class RiskPolicy extends Model
{
    public const SCOPE_PLATFORM = 'platform';

    public const SCOPE_TRADER = 'trader';

    protected $fillable = [
        'scope',
        'user_id',
        'max_positions_per_symbol',
        'max_positions_per_account',
        'max_pending_orders_per_symbol',
        'max_pending_orders_per_account',
        'max_lot_per_order',
        'max_risk_per_trade_pct',
        'max_margin_usage_pct',
        'require_stop_loss',
        'updated_by',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'max_positions_per_symbol' => 'integer',
            'max_positions_per_account' => 'integer',
            'max_pending_orders_per_symbol' => 'integer',
            'max_pending_orders_per_account' => 'integer',
            'max_lot_per_order' => 'decimal:8',
            'max_risk_per_trade_pct' => 'decimal:3',
            'max_margin_usage_pct' => 'decimal:3',
            'require_stop_loss' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(RiskPolicyAudit::class);
    }
}
