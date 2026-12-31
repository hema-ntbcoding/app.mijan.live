<?php

namespace App\Services\Trading;

use App\Models\MarketQuote;
use App\Models\PaperOrder;
use App\Models\PaperPosition;
use App\Models\TradeEvent;
use App\Models\TradingAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Headless tick processor for paper trading: works pending Limit / Stop Limit
 * orders against the latest quote, marks open positions, triggers SL/TP,
 * enforces the stop-out level and refreshes cached equity. Runs from the
 * scheduler even when the browser is closed.
 */
class PaperMatchingEngine
{
    public function __construct(
        private PaperOrderService $orders,
        private PaperTradingMath $math,
        private PaperAccountSnapshot $snapshot,
        private InstrumentSpecService $specs,
    ) {}

    /**
     * @return array{checked: int, sl_triggered: int, tp_triggered: int, stop_out: int, closed: int, pending_checked: int, pending_triggered: int, pending_filled: int, pending_cancelled: int}
     */
    public function markAccount(TradingAccount $account): array
    {
        $stats = [
            'checked' => 0,
            'sl_triggered' => 0,
            'tp_triggered' => 0,
            'stop_out' => 0,
            'closed' => 0,
            'pending_checked' => 0,
            'pending_triggered' => 0,
            'pending_filled' => 0,
            'pending_cancelled' => 0,
        ];

        // Working orders first: a filled Limit / Stop Limit opens a position that is
        // then marked (SL/TP, stop-out) in the same tick.
        $this->processPendingOrders($account, $stats);

        $positions = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->orderBy('id')
            ->get();

        if ($positions->isEmpty()) {
            $this->snapshot->syncEquity($account->fresh());

            return $stats;
        }

        $quotes = MarketQuote::query()
            ->whereIn('symbol_id', $positions->pluck('symbol_id')->unique()->values()->all())
            ->get()
            ->keyBy('symbol_id');

        foreach ($positions as $position) {
            $stats['checked']++;

            $quote = $quotes->get($position->symbol_id);

            if (! $quote) {
                continue;
            }

            $bid = (float) $quote->bid;
            $ask = (float) $quote->ask;

            if ($bid <= 0 || $ask <= 0) {
                continue;
            }

            $sl = $position->sl_price !== null ? (float) $position->sl_price : null;
            $tp = $position->tp_price !== null ? (float) $position->tp_price : null;
            $reason = null;

            if ($position->side === PaperPosition::SIDE_BUY) {
                if ($sl !== null && $bid <= $sl) {
                    $reason = PaperPosition::REASON_SL;
                } elseif ($tp !== null && $bid >= $tp) {
                    $reason = PaperPosition::REASON_TP;
                }
            } else {
                if ($sl !== null && $ask >= $sl) {
                    $reason = PaperPosition::REASON_SL;
                } elseif ($tp !== null && $ask <= $tp) {
                    $reason = PaperPosition::REASON_TP;
                }
            }

            if ($reason === null) {
                continue;
            }

            try {
                $this->orders->closeAtMarket($position, $reason, null);

                if ($reason === PaperPosition::REASON_SL) {
                    $stats['sl_triggered']++;
                } else {
                    $stats['tp_triggered']++;
                }

                $stats['closed']++;
            } catch (ValidationException) {
                continue;
            }
        }

        $account->refresh();

        $open = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->orderBy('id')
            ->get();

        if ($open->isNotEmpty()) {
            $snapshot = $this->snapshot->for($account);
            $marginUsed = (float) $snapshot['margin_used'];
            $equity = (float) $snapshot['equity'];
            $stopOutLevel = (float) config('paper.stop_out_margin_level', 0.5);

            if ($marginUsed > 0 && ($equity / $marginUsed) <= $stopOutLevel) {
                TradeEvent::log($account->id, 'account.stop_out', [], [
                    'equity' => $equity,
                    'margin_used' => $marginUsed,
                    'margin_level' => $snapshot['margin_level'],
                    'open_positions' => $open->count(),
                ]);

                foreach ($open as $position) {
                    try {
                        $this->orders->closeAtMarket($position, PaperPosition::REASON_STOP_OUT, null);
                        $stats['stop_out']++;
                        $stats['closed']++;
                    } catch (ValidationException) {
                        continue;
                    }
                }
            }
        }

        $this->snapshot->syncEquity($account->fresh());

        return $stats;
    }

    /**
     * Walk every pending / triggered order of the account against the latest quotes:
     *  - Limit:      fills at its limit price once ask <= price (buy) or bid >= price (sell).
     *  - Stop Limit: arms when ask >= stop (buy) or bid <= stop (sell), then works like a Limit.
     *
     * @param  array<string, int>  $stats
     */
    protected function processPendingOrders(TradingAccount $account, array &$stats): void
    {
        $orders = PaperOrder::query()
            ->where('trading_account_id', $account->id)
            ->whereIn('status', [PaperOrder::STATUS_PENDING, PaperOrder::STATUS_TRIGGERED])
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        $quotes = MarketQuote::query()
            ->whereIn('symbol_id', $orders->pluck('symbol_id')->unique()->values()->all())
            ->get()
            ->keyBy('symbol_id');

        foreach ($orders as $order) {
            $stats['pending_checked']++;

            $quote = $quotes->get($order->symbol_id);

            if (! $quote) {
                continue;
            }

            $bid = (float) $quote->bid;
            $ask = (float) $quote->ask;

            if ($bid <= 0 || $ask <= 0 || $ask < $bid) {
                continue;
            }

            if ($order->type === PaperOrder::TYPE_STOP_LIMIT && $order->status === PaperOrder::STATUS_PENDING) {
                $stop = (float) $order->stop_price;
                $hit = $order->side === PaperOrder::SIDE_BUY ? $ask >= $stop : $bid <= $stop;

                if (! $hit) {
                    continue;
                }

                if (! $this->armStopLimitOrder($order, $bid, $ask)) {
                    continue;
                }

                $stats['pending_triggered']++;
                $order->refresh();
            }

            if (! $order->isWorking()) {
                continue;
            }

            $limit = (float) $order->price;
            $marketable = $order->side === PaperOrder::SIDE_BUY ? $ask <= $limit : $bid >= $limit;

            if (! $marketable) {
                continue;
            }

            try {
                $outcome = $this->orders->fillPendingOrder($order, round($ask - $bid, 8));
            } catch (ValidationException) {
                continue;
            }

            if ($outcome === 'filled') {
                $stats['pending_filled']++;
            } elseif ($outcome === 'cancelled') {
                $stats['pending_cancelled']++;
            }
        }
    }

    /**
     * Move a Stop Limit order from pending to triggered (limit order now working).
     */
    protected function armStopLimitOrder(PaperOrder $order, float $bid, float $ask): bool
    {
        return DB::transaction(function () use ($order, $bid, $ask) {
            $fresh = PaperOrder::query()->lockForUpdate()->find($order->id);

            if (! $fresh || $fresh->status !== PaperOrder::STATUS_PENDING) {
                return false;
            }

            $fresh->loadMissing('symbol');
            $fresh->status = PaperOrder::STATUS_TRIGGERED;
            $fresh->triggered_at = now();
            $fresh->save();

            TradeEvent::log($fresh->trading_account_id, 'order.triggered', [
                'symbol_id' => $fresh->symbol_id,
                'order_id' => $fresh->id,
            ], [
                'symbol' => $fresh->symbol?->code,
                'side' => $fresh->side,
                'type' => $fresh->type,
                'qty' => (float) $fresh->qty,
                'stop_price' => (float) $fresh->stop_price,
                'limit_price' => (float) $fresh->price,
                'market_bid' => $bid,
                'market_ask' => $ask,
            ]);

            return true;
        });
    }

    /**
     * @return array{accounts: int, checked: int, sl_triggered: int, tp_triggered: int, stop_out: int, closed: int, pending_checked: int, pending_triggered: int, pending_filled: int, pending_cancelled: int}
     */
    public function markAll(): array
    {
        $stats = [
            'accounts' => 0,
            'checked' => 0,
            'sl_triggered' => 0,
            'tp_triggered' => 0,
            'stop_out' => 0,
            'closed' => 0,
            'pending_checked' => 0,
            'pending_triggered' => 0,
            'pending_filled' => 0,
            'pending_cancelled' => 0,
        ];

        $positionAccountIds = PaperPosition::query()
            ->where('status', PaperPosition::STATUS_OPEN)
            ->distinct()
            ->pluck('trading_account_id');

        $pendingAccountIds = PaperOrder::query()
            ->whereIn('status', [PaperOrder::STATUS_PENDING, PaperOrder::STATUS_TRIGGERED])
            ->distinct()
            ->pluck('trading_account_id');

        $accountIds = $positionAccountIds->merge($pendingAccountIds)->unique()->values();

        foreach (TradingAccount::query()->whereIn('id', $accountIds)->orderBy('id')->get() as $account) {
            $result = $this->markAccount($account);
            $stats['accounts']++;

            foreach (['checked', 'sl_triggered', 'tp_triggered', 'stop_out', 'closed', 'pending_checked', 'pending_triggered', 'pending_filled', 'pending_cancelled'] as $key) {
                $stats[$key] += $result[$key];
            }
        }

        return $stats;
    }
}
