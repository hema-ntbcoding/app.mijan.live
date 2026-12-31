<?php

namespace App\Services\Trading;

use App\Models\PaperPosition;
use App\Models\Symbol;
use App\Models\TradingAccount;

/**
 * Pure position math for the paper engine: margin, P&L and quote -> account
 * currency conversion (e.g. USDJPY P&L lands in JPY, converted back to USD).
 */
class PaperTradingMath
{
    public function contractSize(Symbol $symbol): float
    {
        $size = (float) $symbol->contract_size;

        return $size > 0 ? $size : 1.0;
    }

    /**
     * Conversion factor from the symbol's quote currency into the account currency.
     */
    public function quoteToAccountRate(Symbol $symbol, TradingAccount $account, float $price): float
    {
        $quote = strtoupper((string) ($symbol->quote_currency ?? ''));
        $currency = strtoupper((string) ($account->currency ?? 'USD'));

        if ($quote === '' || $currency === $quote) {
            return 1.0;
        }

        if ($currency === 'USD') {
            if ($quote === 'USDT' || $quote === 'USD') {
                return 1.0;
            }

            // USD-quoted pair (e.g. USDJPY): 1 quote unit = 1 / price USD.
            $base = strtoupper((string) ($symbol->base_currency ?? ''));

            if ($base === 'USD' && $price > 0) {
                return 1.0 / $price;
            }
        }

        return 1.0;
    }

    public function marginFor(float $qty, float $contractSize, float $price, int $leverage, float $quoteToAccountRate): float
    {
        $leverage = max(1, $leverage);

        return round($qty * $contractSize * $price / $leverage * $quoteToAccountRate, 2);
    }

    /**
     * Signed P&L in account currency.
     */
    public function pnlFor(string $side, float $entryPrice, float $exitPrice, float $qty, float $contractSize, float $quoteToAccountRate): float
    {
        $diff = $side === PaperPosition::SIDE_BUY ? $exitPrice - $entryPrice : $entryPrice - $exitPrice;

        return round($diff * $qty * $contractSize * $quoteToAccountRate, 2);
    }

    /**
     * Floating P&L using the closing side of the quote (long exits at bid, short exits at ask).
     */
    public function floatingPnl(PaperPosition $position, float $bid, float $ask): float
    {
        $symbol = $position->symbol;
        $account = $position->account;

        if (! $symbol || ! $account) {
            return 0.0;
        }

        $exit = $position->side === PaperPosition::SIDE_BUY ? $bid : $ask;
        $rate = $this->quoteToAccountRate($symbol, $account, $exit);

        return $this->pnlFor($position->side, (float) $position->entry_price, $exit, (float) $position->qty, $this->contractSize($symbol), $rate);
    }

    public function realizedPnl(PaperPosition $position, float $exitPrice): float
    {
        $symbol = $position->symbol;
        $account = $position->account;

        if (! $symbol || ! $account) {
            return 0.0;
        }

        $rate = $this->quoteToAccountRate($symbol, $account, $exitPrice);

        return $this->pnlFor($position->side, (float) $position->entry_price, $exitPrice, (float) $position->qty, $this->contractSize($symbol), $rate);
    }
}
