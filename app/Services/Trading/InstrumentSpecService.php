<?php

namespace App\Services\Trading;

use App\Enums\MarketType;
use App\Models\InstrumentSpec;
use App\Models\Symbol;

/**
 * Resolves the effective trading spec for a symbol: per-symbol DB override ->
 * market-type lot profile in config/paper.php -> safe defaults.
 */
class InstrumentSpecService
{
    /**
     * @return array{market: string, digits: int, tick_size: float, contract_size: float, lot_min: float, lot_max: float, lot_step: float, max_positions: int, default_sl_distance: ?float, default_tp_rr: float}
     */
    public function for(Symbol $symbol): array
    {
        $market = $symbol->market_type instanceof MarketType
            ? $symbol->market_type->value
            : (string) $symbol->market_type;

        $profiles = (array) config('paper.lot_profiles', []);
        $profile = $profiles[$market] ?? $profiles['default'] ?? ['lot_min' => 0.01, 'lot_max' => 200, 'lot_step' => 0.01];

        $row = InstrumentSpec::query()->where('symbol_id', $symbol->id)->first();

        $digits = max(0, (int) $symbol->digits);
        $tick = (float) $symbol->tick_size;

        if ($tick <= 0) {
            $tick = $digits > 0 ? 10 ** -$digits : 0.01;
        }

        $contract = (float) $symbol->contract_size;

        if ($contract <= 0) {
            $contract = 1.0;
        }

        $configSl = config('paper.default_sl_by_symbol.'.$symbol->code);

        return [
            'market' => $market,
            'digits' => $digits,
            'tick_size' => $tick,
            'contract_size' => $contract,
            'lot_min' => (float) ($row?->lot_min ?? $profile['lot_min'] ?? 0.01),
            'lot_max' => (float) ($row?->lot_max ?? $profile['lot_max'] ?? 200),
            'lot_step' => (float) ($row?->lot_step ?? $profile['lot_step'] ?? 0.01),
            'max_positions' => (int) ($row?->max_positions ?? config('paper.max_positions_per_symbol', 200)),
            'default_sl_distance' => $row?->default_sl_distance !== null ? (float) $row->default_sl_distance : ($configSl !== null ? (float) $configSl : null),
            'default_tp_rr' => (float) ($row?->default_tp_rr ?? config('paper.default_tp_rr', 2.0)),
        ];
    }

    /**
     * Round a quantity to the nearest allowed lot step (e.g. 0.037 -> 0.04 for step 0.01).
     *
     * @param  array<string, mixed>  $spec
     */
    public function quantizeQty(float $qty, array $spec): float
    {
        $step = max((float) $spec['lot_step'], 1e-8);

        return round(round($qty / $step) * $step, 8);
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    public function isStepAligned(float $qty, array $spec): bool
    {
        $step = max((float) $spec['lot_step'], 1e-8);
        $ratio = $qty / $step;

        return abs($ratio - round($ratio)) < 1e-6;
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    public function quantizePrice(float $price, array $spec): float
    {
        return round($price, max(0, (int) $spec['digits']));
    }

    /**
     * Suggested SL/TP for the Fast Entry Deck when the SL toggle turns on:
     * per-symbol default distance, TP at default R:R multiple.
     *
     * @return array{sl: ?float, tp: ?float}
     */
    public function defaultProtection(Symbol $symbol, string $side, float $entryPrice): array
    {
        $spec = $this->for($symbol);
        $distance = $spec['default_sl_distance'];

        if ($distance === null || $distance <= 0 || $entryPrice <= 0) {
            return ['sl' => null, 'tp' => null];
        }

        $rr = $spec['default_tp_rr'] > 0 ? $spec['default_tp_rr'] : 2.0;
        $sl = $side === 'buy' ? $entryPrice - $distance : $entryPrice + $distance;
        $tp = $side === 'buy' ? $entryPrice + ($distance * $rr) : $entryPrice - ($distance * $rr);

        return [
            'sl' => $this->quantizePrice($sl, $spec),
            'tp' => $this->quantizePrice($tp, $spec),
        ];
    }
}
