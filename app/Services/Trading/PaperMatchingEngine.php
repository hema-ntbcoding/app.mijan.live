<?php

namespace App\Services\Trading;

use App\Models\MarketQuote;
use App\Models\PaperPosition;
use App\Models\TradeEvent;
use App\Models\TradingAccount;
use Illuminate\Validation\ValidationException;

/**
 * Headless tick processor for paper trading: marks open positions to the latest
 * quote, triggers SL/TP, enforces the stop-out level and refreshes cached equity.
 * Runs from the scheduler even when the browser is closed.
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
     * @return array{checked: int, sl_triggered: int, tp_triggered: int, stop_out: int, closed: int}
     */
    public function markAccount(TradingAccount $account): array
    {
        $stats = ['checked' => 0, 'sl_triggered' => 0, 'tp_triggered' => 0, 'stop_out' => 0, 'closed' => 0];

        $positions = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->orderBy('id')
            ->get();

        if ($positions->isEmpty()) {
            $this->snapshot->syncEquity($account);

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
     * @return array{accounts: int, checked: int, sl_triggered: int, tp_triggered: int, stop_out: int, closed: int}
     */
    public function markAll(): array
    {
        $stats = ['accounts' => 0, 'checked' => 0, 'sl_triggered' => 0, 'tp_triggered' => 0, 'stop_out' => 0, 'closed' => 0];

        $accountIds = PaperPosition::query()
            ->where('status', PaperPosition::STATUS_OPEN)
            ->distinct()
            ->pluck('trading_account_id');

        foreach (TradingAccount::query()->whereIn('id', $accountIds)->orderBy('id')->get() as $account) {
            $result = $this->markAccount($account);
            $stats['accounts']++;

            foreach (['checked', 'sl_triggered', 'tp_triggered', 'stop_out', 'closed'] as $key) {
                $stats[$key] += $result[$key];
            }
        }

        return $stats;
    }
}
