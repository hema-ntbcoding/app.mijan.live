<?php

namespace App\Services\Trading;

use App\Models\MarketQuote;
use App\Models\PaperOrder;
use App\Models\PaperPosition;
use App\Models\TradingAccount;
use Illuminate\Support\Collection;

/**
 * Trader-facing account snapshot: balance, equity, floating P&L, margin usage
 * and the open positions list with live P&L. Never exposes provider details.
 */
class PaperAccountSnapshot
{
    public function __construct(
        private PaperTradingMath $math,
        private RiskPolicyService $risk,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(TradingAccount $account): array
    {
        $positions = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->with('symbol')
            ->orderBy('id')
            ->get();

        $quotes = $this->quotesFor($positions->pluck('symbol_id')->unique()->values()->all());

        $floating = 0.0;
        $marginUsed = 0.0;
        $rows = [];

        foreach ($positions as $position) {
            $position->setRelation('account', $account);

            $quote = $quotes->get($position->symbol_id);
            $bid = $quote ? (float) $quote->bid : null;
            $ask = $quote ? (float) $quote->ask : null;

            $pnl = ($bid !== null && $ask !== null && $bid > 0 && $ask > 0)
                ? $this->math->floatingPnl($position, $bid, $ask)
                : 0.0;

            $floating += $pnl;
            $marginUsed += (float) $position->margin_used;

            $rows[] = $this->positionRow($position, $pnl, $bid, $ask);
        }

        $balance = round((float) $account->balance, 2);
        $floating = round($floating, 2);
        $marginUsed = round($marginUsed, 2);
        $equity = round($balance + $floating, 2);
        $freeMargin = round($equity - $marginUsed, 2);

        $pendingOrders = PaperOrder::query()
            ->where('trading_account_id', $account->id)
            ->whereIn('status', [PaperOrder::STATUS_PENDING, PaperOrder::STATUS_TRIGGERED])
            ->with('symbol')
            ->orderBy('id')
            ->get();

        $orderStats = PaperOrder::query()
            ->where('trading_account_id', $account->id)
            ->selectRaw('COUNT(*) as total_orders, COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as filled_orders', [PaperOrder::STATUS_FILLED])
            ->first();

        return [
            'id' => $account->id,
            'account_no' => $account->account_no,
            'name' => $account->name,
            'currency' => $account->currency,
            'currency_symbol' => $account->currencySymbol(),
            'leverage' => (int) $account->leverage,
            'status' => $account->status,
            'balance' => $balance,
            'equity' => $equity,
            'floating_pnl' => $floating,
            'margin_used' => $marginUsed,
            'free_margin' => $freeMargin,
            'margin_level' => $marginUsed > 0 ? round($equity / $marginUsed * 100, 2) : null,
            'open_positions' => $positions->count(),
            'pending_orders' => $pendingOrders->count(),
            'orders_total' => (int) ($orderStats->total_orders ?? 0),
            'orders_filled' => (int) ($orderStats->filled_orders ?? 0),
            'positions' => $rows,
            'orders' => $pendingOrders->map(fn (PaperOrder $order) => $this->pendingOrderRow($order))->all(),
            'policy' => $this->risk->forDisplay($this->effectivePolicy($account)),
        ];
    }

    /**
     * @return array<string, int|float|bool|null>
     */
    protected function effectivePolicy(TradingAccount $account): array
    {
        $user = $account->relationLoaded('user') ? $account->user : $account->user()->first();

        return $user ? $this->risk->effectiveFor($user) : $this->risk->defaults();
    }

    /**
     * @return array<string, mixed>
     */
    protected function pendingOrderRow(PaperOrder $order): array
    {
        return [
            'id' => $order->id,
            'symbol_id' => $order->symbol_id,
            'symbol' => $order->symbol?->code,
            'side' => $order->side,
            'type' => $order->type,
            'status' => $order->status,
            'qty' => (float) $order->qty,
            'price' => $order->price !== null ? (float) $order->price : null,
            'stop_price' => $order->stop_price !== null ? (float) $order->stop_price : null,
            'sl_price' => $order->sl_price !== null ? (float) $order->sl_price : null,
            'tp_price' => $order->tp_price !== null ? (float) $order->tp_price : null,
            'filled_qty' => (float) $order->filled_qty,
            'filled_price' => $order->filled_price !== null ? (float) $order->filled_price : null,
            'triggered_at' => $order->triggered_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /**
     * Recompute the snapshot and refresh the cached equity column on the account.
     *
     * @return array<string, mixed>
     */
    public function syncEquity(TradingAccount $account): array
    {
        $snapshot = $this->for($account);

        if (abs((float) $account->equity - $snapshot['equity']) > 0.0001) {
            $account->equity = $snapshot['equity'];
            $account->save();
        }

        return $snapshot;
    }

    /**
     * @return array<string, mixed>
     */
    protected function positionRow(PaperPosition $position, float $pnl, ?float $bid, ?float $ask): array
    {
        return [
            'id' => $position->id,
            'symbol_id' => $position->symbol_id,
            'symbol' => $position->symbol?->code,
            'side' => $position->side,
            'qty' => (float) $position->qty,
            'entry_price' => (float) $position->entry_price,
            'sl_price' => $position->sl_price !== null ? (float) $position->sl_price : null,
            'tp_price' => $position->tp_price !== null ? (float) $position->tp_price : null,
            'sl_pnl' => $position->sl_price !== null ? $this->math->realizedPnl($position, (float) $position->sl_price) : null,
            'tp_pnl' => $position->tp_price !== null ? $this->math->realizedPnl($position, (float) $position->tp_price) : null,
            'margin_used' => (float) $position->margin_used,
            'floating_pnl' => $pnl,
            'bid' => $bid,
            'ask' => $ask,
            'opened_at' => $position->opened_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, int>  $symbolIds
     * @return Collection<int, MarketQuote>
     */
    protected function quotesFor(array $symbolIds): Collection
    {
        if ($symbolIds === []) {
            return collect();
        }

        return MarketQuote::query()->whereIn('symbol_id', $symbolIds)->get()->keyBy('symbol_id');
    }
}
