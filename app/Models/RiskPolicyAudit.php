<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskPolicyAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'risk_policy_id',
        'scope',
        'user_id',
        'actor_id',
        'action',
        'old_values',
        'new_values',
        'note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(RiskPolicy::class, 'risk_policy_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
