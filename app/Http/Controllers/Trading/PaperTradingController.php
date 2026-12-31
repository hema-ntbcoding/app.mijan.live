<?php

namespace App\Http\Controllers\Trading;

use App\Http\Controllers\Controller;
use App\Models\PaperPosition;
use App\Models\TradingAccount;
use App\Services\Trading\PaperAccountSnapshot;
use App\Services\Trading\PaperMatchingEngine;
use App\Services\Trading\PaperOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Trader-facing paper trading API consumed by the Fast Entry Deck.
 * Every response is provider-neutral (public MJ account number only).
 */
class PaperTradingController extends Controller
{
    public function snapshot(Request $request, string $accountNo, PaperMatchingEngine $engine, PaperAccountSnapshot $snapshot): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);
        $engine->markAccount($account);

        return response()->json($snapshot->for($account->fresh()));
    }

    public function placeOrder(Request $request, string $accountNo, PaperOrderService $orders, PaperAccountSnapshot $snapshot): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);

        $data = $request->validate([
            'symbol' => ['required', 'string', 'max:80'],
            'side' => ['required', 'string', 'in:buy,sell'],
            'type' => ['sometimes', 'nullable', 'string', 'in:market,limit,stop_limit'],
            'qty' => ['required', 'numeric', 'gt:0'],
            'sl_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'tp_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'client_order_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $position = $orders->placeMarketOrder($request->user(), $account, $data);

        return response()->json([
            'ok' => true,
            'position' => $this->positionPayload($position),
            'snapshot' => $snapshot->for($account->fresh()),
        ], 201);
    }

    public function closePosition(Request $request, string $accountNo, int $positionId, PaperOrderService $orders, PaperAccountSnapshot $snapshot): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);
        $position = $this->resolvePosition($account, $positionId);

        $closed = $orders->closePosition($request->user(), $position, PaperPosition::REASON_MANUAL);

        return response()->json([
            'ok' => true,
            'position' => $this->positionPayload($closed),
            'snapshot' => $snapshot->for($account->fresh()),
        ]);
    }

    public function closeAll(Request $request, string $accountNo, PaperOrderService $orders): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);

        $data = $request->validate([
            'symbol' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);

        $result = $orders->closeAllPositions($request->user(), $account, $data['symbol'] ?? null);

        return response()->json([
            'ok' => true,
            'closed' => $result['closed'],
            'total_pnl' => $result['total_pnl'],
            'snapshot' => $result['snapshot'],
        ]);
    }

    public function updateProtection(Request $request, string $accountNo, int $positionId, PaperOrderService $orders, PaperAccountSnapshot $snapshot): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);
        $position = $this->resolvePosition($account, $positionId);

        $data = $request->validate([
            'sl_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'tp_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
        ]);

        $updated = $orders->modifyProtection($request->user(), $position, $data);

        return response()->json([
            'ok' => true,
            'position' => $this->positionPayload($updated),
            'snapshot' => $snapshot->for($account->fresh()),
        ]);
    }

    protected function resolveAccount(Request $request, string $accountNo): TradingAccount
    {
        return TradingAccount::query()
            ->where('account_no', $accountNo)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }

    protected function resolvePosition(TradingAccount $account, int $positionId): PaperPosition
    {
        return PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->findOrFail($positionId);
    }

    /**
     * @return array<string, mixed>
     */
    protected function positionPayload(PaperPosition $position): array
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
            'margin_used' => (float) $position->margin_used,
            'status' => $position->status,
            'close_price' => $position->close_price !== null ? (float) $position->close_price : null,
            'realized_pnl' => (float) $position->realized_pnl,
            'close_reason' => $position->close_reason,
            'opened_at' => $position->opened_at?->toIso8601String(),
            'closed_at' => $position->closed_at?->toIso8601String(),
        ];
    }
}
