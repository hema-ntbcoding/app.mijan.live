<?php

namespace App\Services\Trading;

use App\Models\RiskPolicy;
use App\Models\RiskPolicyAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the effective risk policy for a trader.
 *
 * Hierarchy: config defaults -> platform hard caps (admin) -> trader personal override.
 * A trader override can only tighten the effective limits, never loosen them:
 * numeric caps take the lower value, require_stop_loss can only be switched on.
 * Every change is written to risk_policy_audits.
 */
class RiskPolicyService
{
    public const FIELDS = [
        'max_positions_per_symbol',
        'max_positions_per_account',
        'max_pending_orders_per_symbol',
        'max_pending_orders_per_account',
        'max_lot_per_order',
        'max_risk_per_trade_pct',
        'max_margin_usage_pct',
        'require_stop_loss',
    ];

    public const NUMERIC_FIELDS = [
        'max_positions_per_symbol',
        'max_positions_per_account',
        'max_pending_orders_per_symbol',
        'max_pending_orders_per_account',
        'max_lot_per_order',
        'max_risk_per_trade_pct',
        'max_margin_usage_pct',
    ];

    public const INTEGER_FIELDS = [
        'max_positions_per_symbol',
        'max_positions_per_account',
        'max_pending_orders_per_symbol',
        'max_pending_orders_per_account',
    ];

    /**
     * @return array<string, int|float|bool|null>
     */
    public function defaults(): array
    {
        return [
            'max_positions_per_symbol' => (int) config('paper.max_positions_per_symbol', 200),
            'max_positions_per_account' => (int) config('paper.risk.max_positions_per_account', 2000),
            'max_pending_orders_per_symbol' => (int) config('paper.max_pending_orders_per_symbol', 50),
            'max_pending_orders_per_account' => (int) config('paper.max_pending_orders_per_account', 200),
            'max_lot_per_order' => $this->nullableFloat(config('paper.risk.max_lot_per_order')),
            'max_risk_per_trade_pct' => $this->nullableFloat(config('paper.risk.max_risk_per_trade_pct')),
            'max_margin_usage_pct' => $this->nullableFloat(config('paper.risk.max_margin_usage_pct')),
            'require_stop_loss' => (bool) config('paper.risk.require_stop_loss', false),
        ];
    }

    public function platformPolicy(): ?RiskPolicy
    {
        return RiskPolicy::query()
            ->where('scope', RiskPolicy::SCOPE_PLATFORM)
            ->whereNull('user_id')
            ->first();
    }

    public function traderPolicy(User $user): ?RiskPolicy
    {
        return RiskPolicy::query()
            ->where('scope', RiskPolicy::SCOPE_TRADER)
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * @return array<string, int|float|bool|null>
     */
    public function effectiveFor(User $user): array
    {
        $defaults = $this->defaults();
        $platform = $this->platformPolicy();
        $trader = $this->traderPolicy($user);

        $platformValues = $platform ? $this->policyArray($platform) : [];
        $traderValues = $trader ? $this->policyArray($trader) : [];

        $effective = $defaults;

        foreach (self::FIELDS as $field) {
            $platformValue = $platformValues[$field] ?? null;

            if ($platformValue !== null) {
                $effective[$field] = $platformValue;
            }
        }

        foreach (self::NUMERIC_FIELDS as $field) {
            $traderValue = $traderValues[$field] ?? null;

            if ($traderValue === null) {
                continue;
            }

            $base = $effective[$field];
            $effective[$field] = $base === null ? $traderValue : min((float) $base, (float) $traderValue);

            if (in_array($field, self::INTEGER_FIELDS, true)) {
                $effective[$field] = (int) $effective[$field];
            }
        }

        if (! empty($traderValues['require_stop_loss'])) {
            $effective['require_stop_loss'] = true;
        }

        return $effective;
    }

    /**
     * Create/update a policy row and write the audit trail. Null $target = platform-wide policy.
     *
     * @param  array<string, mixed>  $attributes  only provided fields are changed
     */
    public function update(User $actor, ?User $target, array $attributes, ?string $note = null): RiskPolicy
    {
        $scope = $target ? RiskPolicy::SCOPE_TRADER : RiskPolicy::SCOPE_PLATFORM;

        return DB::transaction(function () use ($actor, $target, $attributes, $note, $scope) {
            $policy = RiskPolicy::query()
                ->where('scope', $scope)
                ->when(
                    $target,
                    fn ($query) => $query->where('user_id', $target->id),
                    fn ($query) => $query->whereNull('user_id')
                )
                ->lockForUpdate()
                ->first();

            $oldValues = $policy ? $this->policyArray($policy) : [];
            $isNew = $policy === null;

            if (! $policy) {
                $policy = new RiskPolicy([
                    'scope' => $scope,
                    'user_id' => $target?->id,
                ]);
            }

            foreach (self::FIELDS as $field) {
                if (! array_key_exists($field, $attributes)) {
                    continue;
                }

                $value = $attributes[$field];

                if ($field === 'require_stop_loss') {
                    $value = $value === null || $value === '' ? null : (bool) $value;
                } elseif (in_array($field, self::INTEGER_FIELDS, true)) {
                    $value = $value === null || $value === '' ? null : max(1, (int) $value);
                } elseif ($field === 'max_lot_per_order') {
                    $value = $value === null || $value === '' ? null : (float) $value;
                    $value = ($value !== null && $value <= 0) ? null : $value;
                } else {
                    $value = $value === null || $value === '' ? null : (float) $value;
                    $value = ($value !== null && $value <= 0) ? null : $value;
                }

                $policy->{$field} = $value;
            }

            $policy->updated_by = $actor->id;
            $policy->note = $note !== null ? mb_substr($note, 0, 255) : null;
            $policy->save();

            RiskPolicyAudit::create([
                'risk_policy_id' => $policy->id,
                'scope' => $scope,
                'user_id' => $target?->id,
                'actor_id' => $actor->id,
                'action' => $isNew ? 'created' : 'updated',
                'old_values' => $oldValues ?: null,
                'new_values' => $this->policyArray($policy),
                'note' => $policy->note,
                'created_at' => now(),
            ]);

            return $policy->fresh();
        });
    }

    /**
     * Remove a trader's personal override so platform defaults apply again.
     */
    public function resetTrader(User $actor, User $target, ?string $note = null): void
    {
        DB::transaction(function () use ($actor, $target, $note) {
            $policy = $this->traderPolicy($target);

            if (! $policy) {
                return;
            }

            RiskPolicyAudit::create([
                'risk_policy_id' => $policy->id,
                'scope' => RiskPolicy::SCOPE_TRADER,
                'user_id' => $target->id,
                'actor_id' => $actor->id,
                'action' => 'reset',
                'old_values' => $this->policyArray($policy),
                'new_values' => null,
                'note' => $note !== null ? mb_substr($note, 0, 255) : null,
                'created_at' => now(),
            ]);

            $policy->delete();
        });
    }

    /**
     * @return array<string, int|float|bool|null>
     */
    public function policyArray(RiskPolicy $policy): array
    {
        return [
            'max_positions_per_symbol' => $policy->max_positions_per_symbol !== null ? (int) $policy->max_positions_per_symbol : null,
            'max_positions_per_account' => $policy->max_positions_per_account !== null ? (int) $policy->max_positions_per_account : null,
            'max_pending_orders_per_symbol' => $policy->max_pending_orders_per_symbol !== null ? (int) $policy->max_pending_orders_per_symbol : null,
            'max_pending_orders_per_account' => $policy->max_pending_orders_per_account !== null ? (int) $policy->max_pending_orders_per_account : null,
            'max_lot_per_order' => $this->nullableFloat($policy->max_lot_per_order),
            'max_risk_per_trade_pct' => $this->nullableFloat($policy->max_risk_per_trade_pct),
            'max_margin_usage_pct' => $this->nullableFloat($policy->max_margin_usage_pct),
            'require_stop_loss' => $policy->require_stop_loss === null ? null : (bool) $policy->require_stop_loss,
        ];
    }

    /**
     * Per-symbol position cap = stricter of instrument spec and policy.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $policy
     */
    public function maxPositionsForSymbol(array $spec, array $policy): int
    {
        $specCap = max(1, (int) ($spec['max_positions'] ?? 200));
        $policyCap = $policy['max_positions_per_symbol'] ?? null;

        return $policyCap === null ? $specCap : max(1, min($specCap, (int) $policyCap));
    }

    /**
     * Policy subset exposed to the Fast Entry Deck (never exposes other traders or audit data).
     *
     * @return array<string, int|float|bool|null>
     */
    public function forDisplay(array $policy): array
    {
        return [
            'max_positions_per_symbol' => $policy['max_positions_per_symbol'] ?? null,
            'max_positions_per_account' => $policy['max_positions_per_account'] ?? null,
            'max_pending_orders_per_symbol' => $policy['max_pending_orders_per_symbol'] ?? null,
            'max_pending_orders_per_account' => $policy['max_pending_orders_per_account'] ?? null,
            'max_lot_per_order' => $policy['max_lot_per_order'] ?? null,
            'max_risk_per_trade_pct' => $policy['max_risk_per_trade_pct'] ?? null,
            'max_margin_usage_pct' => $policy['max_margin_usage_pct'] ?? null,
            'require_stop_loss' => (bool) ($policy['require_stop_loss'] ?? false),
        ];
    }

    protected function nullableFloat(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }
}
