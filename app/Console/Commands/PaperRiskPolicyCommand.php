<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Trading\RiskPolicyService;
use Illuminate\Console\Command;

/**
 * Admin CLI for the paper-trading risk policy hierarchy:
 * platform hard caps + optional stricter per-trader overrides (audited).
 */
class PaperRiskPolicyCommand extends Command
{
    protected $signature = 'paper:risk-policy
        {--platform : Update the platform-wide policy (admin hard caps)}
        {--trader= : Trader id / email / username for a personal override (stricter only)}
        {--max-positions-symbol= : Max open positions per symbol}
        {--max-positions-account= : Max open positions per account}
        {--max-pending-symbol= : Max working pending orders per symbol}
        {--max-pending-account= : Max working pending orders per account}
        {--max-lot= : Max lots per single order}
        {--max-risk-pct= : Max risk per trade as % of balance (requires SL)}
        {--max-margin-pct= : Max projected margin usage as % of equity}
        {--require-sl= : 1/0 - force Stop Loss on every entry}
        {--reset : Remove the trader override (use with --trader)}
        {--note= : Audit note}
        {--actor= : Admin user id/email/username for the audit trail}';

    protected $description = 'View or update paper-trading risk policies (platform default + per-trader stricter override)';

    public function handle(RiskPolicyService $risk): int
    {
        $target = null;

        if ($this->option('trader')) {
            $target = $this->findUser((string) $this->option('trader'));

            if (! $target) {
                $this->error('Trader not found: '.$this->option('trader'));

                return self::FAILURE;
            }
        }

        if ($this->option('reset')) {
            if (! $target) {
                $this->error('--reset ke saath --trader=EMAIL|ID dena zaroori hai.');

                return self::FAILURE;
            }

            $actor = $this->actor($target);
            $risk->resetTrader($actor, $target, $this->option('note'));
            $this->info('Trader override removed for '.$target->email.' — platform policy applies again.');

            return $this->showEffective($risk, $target);
        }

        $attributes = $this->attributes();

        if ($attributes !== []) {
            $actor = $this->actor($target);

            if (! $actor) {
                $this->error('Audit actor nahi mila — --actor=EMAIL|ID do.');

                return self::FAILURE;
            }

            $policy = $risk->update($actor, $target, $attributes, $this->option('note'));
            $this->info(($target ? 'Trader override saved for '.$target->email : 'Platform policy saved').' (#'.$policy->id.').');
        }

        return $this->showEffective($risk, $target);
    }

    /**
     * @return array<string, mixed>
     */
    protected function attributes(): array
    {
        $map = [
            'max-positions-symbol' => 'max_positions_per_symbol',
            'max-positions-account' => 'max_positions_per_account',
            'max-pending-symbol' => 'max_pending_orders_per_symbol',
            'max-pending-account' => 'max_pending_orders_per_account',
            'max-lot' => 'max_lot_per_order',
            'max-risk-pct' => 'max_risk_per_trade_pct',
            'max-margin-pct' => 'max_margin_usage_pct',
        ];

        $attributes = [];

        foreach ($map as $option => $field) {
            $value = $this->option($option);

            if ($value !== null && $value !== '') {
                $attributes[$field] = $value;
            }
        }

        $requireSl = $this->option('require-sl');

        if ($requireSl !== null && $requireSl !== '') {
            $attributes['require_stop_loss'] = filter_var($requireSl, FILTER_VALIDATE_BOOLEAN);
        }

        return $attributes;
    }

    protected function showEffective(RiskPolicyService $risk, ?User $target): int
    {
        if ($target) {
            $effective = $risk->effectiveFor($target);
            $this->line('Effective policy for '.$target->email.':');
        } else {
            $effective = $risk->defaults();
            $platform = $risk->platformPolicy();

            if ($platform) {
                foreach ($risk->policyArray($platform) as $field => $value) {
                    if ($value !== null) {
                        $effective[$field] = $value;
                    }
                }
            }

            $this->line('Platform effective policy (defaults + platform row):');
        }

        foreach ($effective as $field => $value) {
            $this->line(sprintf('  %-32s %s', $field, $value === null ? 'disabled' : (is_bool($value) ? ($value ? 'yes' : 'no') : $value)));
        }

        $traderRow = $target ? $risk->traderPolicy($target) : null;

        if ($traderRow) {
            $this->line('  (personal override row #'.$traderRow->id.' can only tighten the platform caps)');
        }

        return self::SUCCESS;
    }

    protected function actor(?User $target): ?User
    {
        if ($this->option('actor')) {
            return $this->findUser((string) $this->option('actor'));
        }

        return User::query()->where('role', 'admin')->orderBy('id')->first()
            ?? $target
            ?? User::query()->orderBy('id')->first();
    }

    protected function findUser(string $needle): ?User
    {
        return User::query()
            ->where('id', ctype_digit($needle) ? (int) $needle : 0)
            ->orWhere('email', $needle)
            ->orWhere('username', $needle)
            ->first();
    }
}
