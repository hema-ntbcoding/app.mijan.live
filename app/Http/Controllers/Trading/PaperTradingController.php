<?php

namespace App\Http\Controllers\Trading;

use App\Http\Controllers\Controller;
use App\Models\MarketQuote;
use App\Models\PaperOrder;
use App\Models\PaperPosition;
use App\Models\Symbol;
use App\Models\TradingAccount;
use App\Services\Trading\InstrumentSpecService;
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
    public function snapshot(Request $request, string $accountNo, PaperMatchingEngine $engine, PaperAccountSnapshot $snapshot, InstrumentSpecService $specs): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);
        $engine->markAccount($account);

        $payload = $snapshot->for($account->fresh());
        $symbolCode = trim((string) $request->query('symbol', ''));

        if ($symbolCode !== '') {
            $payload['instrument'] = $this->instrumentPayload($account, $symbolCode, $specs);
        }

        return response()->json($payload);
    }

    /**
     * Instrument spec + live bid/ask + deck SL/TP suggestions for the chart symbol.
     *
     * @return array<string, mixed>
     */
    protected function instrumentPayload(TradingAccount $account, string $code, InstrumentSpecService $specs): array
    {
        $symbol = Symbol::query()->where('code', $code)->where('is_active', true)->first();

        if (! $symbol) {
            return ['code' => $code, 'available' => false, 'allowed' => false];
        }

        $spec = $specs->for($symbol);
        $quote = MarketQuote::query()->where('symbol_id', $symbol->id)->first();
        $bid = $quote && (float) $quote->bid > 0 ? (float) $quote->bid : null;
        $ask = $quote && (float) $quote->ask > 0 ? (float) $quote->ask : null;
        $mid = ($bid !== null && $ask !== null) ? ($bid + $ask) / 2 : null;
        $stepMultiplier = max(1, (int) config('paper.deck.price_step_multiplier', 10));

        $suggestions = ['sl' => null, 'tp' => null];
        $suggestionsBySide = [
            'buy' => ['sl' => null, 'tp' => null],
            'sell' => ['sl' => null, 'tp' => null],
        ];

        if ($mid !== null) {
            $distance = $spec['default_sl_distance'];

            if ($distance !== null && $distance > 0) {
                $rr = $spec['default_tp_rr'] > 0 ? $spec['default_tp_rr'] : 2.0;
                $reward = $distance * $rr;

                $suggestions = [
                    'sl' => $specs->quantizePrice($mid - $distance, $spec),
                    'tp' => $specs->quantizePrice($mid + $reward, $spec),
                ];
                // Direction-aware defaults: long brackets sit below/above, short brackets mirror them.
                $suggestionsBySide = [
                    'buy' => [
                        'sl' => $specs->quantizePrice($mid - $distance, $spec),
                        'tp' => $specs->quantizePrice($mid + $reward, $spec),
                    ],
                    'sell' => [
                        'sl' => $specs->quantizePrice($mid + $distance, $spec),
                        'tp' => $specs->quantizePrice($mid - $reward, $spec),
                    ],
                ];
            }
        }

        return [
            'code' => $symbol->code,
            'name' => (string) $symbol->name,
            'available' => true,
            'allowed' => $account->canTradeSymbol($symbol),
            'digits' => $spec['digits'],
            'tick_size' => $spec['tick_size'],
            'price_step' => $spec['tick_size'] * $stepMultiplier,
            'contract_size' => $spec['contract_size'],
            'lot_min' => $spec['lot_min'],
            'lot_max' => $spec['lot_max'],
            'lot_step' => $spec['lot_step'],
            'max_positions' => $spec['max_positions'],
            'default_sl_distance' => $spec['default_sl_distance'],
            'default_tp_rr' => $spec['default_tp_rr'],
            'bid' => $bid,
            'ask' => $ask,
            'suggestions' => $suggestions,
            'suggestions_by_side' => $suggestionsBySide,
        ];
    }

    public function placeOrder(Request $request, string $accountNo, PaperOrderService $orders, PaperAccountSnapshot $snapshot): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);

        $data = $request->validate([
            'symbol' => ['required', 'string', 'max:80'],
            'side' => ['required', 'string', 'in:buy,sell'],
            'type' => ['sometimes', 'nullable', 'string', 'in:market,limit,stop_limit'],
            'qty' => ['required', 'numeric', 'gt:0'],
            'price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'stop_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'sl_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'tp_price' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'client_order_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $type = strtolower(trim((string) ($data['type'] ?? PaperOrder::TYPE_MARKET)));

        if ($type === PaperOrder::TYPE_MARKET) {
            $position = $orders->placeMarketOrder($request->user(), $account, $data);

            return response()->json([
                'ok' => true,
                'position' => $this->positionPayload($position),
                'snapshot' => $snapshot->for($account->fresh()),
            ], 201);
        }

        $order = $orders->placePendingOrder($request->user(), $account, $data);

        return response()->json([
            'ok' => true,
            'order' => $this->orderPayload($order),
            'snapshot' => $snapshot->for($account->fresh()),
        ], 201);
    }

    public function cancelOrder(Request $request, string $accountNo, int $orderId, PaperOrderService $orders, PaperAccountSnapshot $snapshot): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);
        $order = $this->resolveOrder($account, $orderId);

        $cancelled = $orders->cancelOrder($request->user(), $order);

        return response()->json([
            'ok' => true,
            'order' => $this->orderPayload($cancelled),
            'snapshot' => $snapshot->for($account->fresh()),
        ]);
    }

    public function cancelAllOrders(Request $request, string $accountNo, PaperOrderService $orders): JsonResponse
    {
        $account = $this->resolveAccount($request, $accountNo);

        $data = $request->validate([
            'symbol' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);

        $result = $orders->cancelPendingOrders($request->user(), $account, $data['symbol'] ?? null);

        return response()->json([
            'ok' => true,
            'cancelled' => $result['cancelled'],
            'snapshot' => $result['snapshot'],
        ]);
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

    protected function resolveOrder(TradingAccount $account, int $orderId): PaperOrder
    {
        return PaperOrder::query()
            ->where('trading_account_id', $account->id)
            ->findOrFail($orderId);
    }

    /**
     * @return array<string, mixed>
     */
    protected function orderPayload(PaperOrder $order): array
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
