<?php

namespace App\Services\Trading;

use App\Models\MarketQuote;
use App\Models\PaperFill;
use App\Models\PaperLedgerEntry;
use App\Models\PaperOrder;
use App\Models\PaperPosition;
use App\Models\Symbol;
use App\Models\TradeEvent;
use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Server-authoritative paper order engine. Market orders fill immediately at
 * ask (buy) / bid (sell); every entry opens its own position so the Fast Entry
 * Deck can stack multiple tickets and close them individually or all at once.
 */
class PaperOrderService
{
    public function __construct(
        private InstrumentSpecService $specs,
        private PaperTradingMath $math,
        private PaperAccountSnapshot $snapshot,
        private RiskPolicyService $risk,
    ) {}

    /**
     * Retry deadlocked transactions so rapid concurrent order clicks all succeed.
     */
    private function runTransaction(\Closure $callback): mixed
    {
        return DB::transaction($callback, 5);
    }

    /**
     * Place a one-click market order (paper). Returns the opened position.
     *
     * @param  array<string, mixed>  $data  symbol|symbol_code|symbol_id, side, qty, sl_price?, tp_price?, client_order_id?
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function placeMarketOrder(User $user, TradingAccount $account, array $data): PaperPosition
    {
        $this->ensureOwned($user, $account);

        if ($account->isArchived()) {
            $this->reject($account, null, 'account', 'Ye account archived hai — trade karne se pehle restore karo.', $user);
        }

        $symbol = $this->resolveSymbol($data);

        if (! $symbol) {
            $this->reject($account, null, 'symbol', 'Instrument mila nahi ya active nahi hai.', $user);
        }

        if (! $account->canTradeSymbol($symbol)) {
            $this->reject($account, $symbol, 'symbol', 'Ye instrument is account ke liye allowed nahi hai.', $user);
        }

        $side = strtolower(trim((string) ($data['side'] ?? '')));

        if (! in_array($side, [PaperOrder::SIDE_BUY, PaperOrder::SIDE_SELL], true)) {
            $this->reject($account, $symbol, 'side', 'Order side buy ya sell honi chahiye.', $user);
        }

        $type = strtolower(trim((string) ($data['type'] ?? PaperOrder::TYPE_MARKET)));

        if ($type !== PaperOrder::TYPE_MARKET) {
            $this->reject($account, $symbol, 'type', 'Abhi sirf Market orders supported hain — Limit/Stop Limit jald aa rahe hain.', $user);
        }

        $spec = $this->specs->for($symbol);

        $qtyRaw = $data['qty'] ?? null;

        if (! is_numeric($qtyRaw) || (float) $qtyRaw <= 0) {
            $this->reject($account, $symbol, 'qty', 'Qty ek valid positive number honi chahiye.', $user);
        }

        $qtyInput = (float) $qtyRaw;

        if (! $this->specs->isStepAligned($qtyInput, $spec)) {
            $this->reject($account, $symbol, 'qty', 'Qty lot step ('.$this->trimNumber($spec['lot_step']).') ke multiple me honi chahiye.', $user, ['qty' => $qtyInput]);
        }

        $qty = $this->specs->quantizeQty($qtyInput, $spec);

        if ($qty < $spec['lot_min'] - 1e-9 || $qty > $spec['lot_max'] + 1e-9) {
            $this->reject($account, $symbol, 'qty', 'Qty '.$this->trimNumber($spec['lot_min']).' se '.$this->trimNumber($spec['lot_max']).' ke beech honi chahiye.', $user, ['qty' => $qty]);
        }

        $this->enforceLotPolicy($account, $symbol, $qty, $user);

        $clientOrderId = trim((string) ($data['client_order_id'] ?? ''));

        if ($clientOrderId !== '') {
            if (strlen($clientOrderId) > 64) {
                $this->reject($account, $symbol, 'client_order_id', 'Client order id 64 characters se chhota hona chahiye.', $user);
            }

            $existing = PaperOrder::query()
                ->where('trading_account_id', $account->id)
                ->where('client_order_id', $clientOrderId)
                ->first();

            if ($existing) {
                $existingPosition = $existing->position()->with(['symbol', 'account'])->first();

                if ($existingPosition) {
                    return $existingPosition;
                }

                $this->reject($account, $symbol, 'client_order_id', 'Ye order already process ho chuka hai.', $user);
            }
        }

        $quote = $this->quoteFor($symbol);

        if (! $quote) {
            $this->reject($account, $symbol, 'symbol', 'Is instrument ka price abhi available nahi hai — thodi der me try karo.', $user);
        }

        $bid = (float) $quote->bid;
        $ask = (float) $quote->ask;
        $entry = $this->specs->quantizePrice($side === PaperOrder::SIDE_BUY ? $ask : $bid, $spec);

        $slRaw = $data['sl_price'] ?? null;
        $tpRaw = $data['tp_price'] ?? null;

        if ($slRaw !== null && $slRaw !== '' && ! is_numeric($slRaw)) {
            $this->reject($account, $symbol, 'sl_price', 'SL price valid number hona chahiye.', $user);
        }

        if ($tpRaw !== null && $tpRaw !== '' && ! is_numeric($tpRaw)) {
            $this->reject($account, $symbol, 'tp_price', 'TP price valid number hona chahiye.', $user);
        }

        $sl = ($slRaw === null || $slRaw === '') ? null : $this->specs->quantizePrice((float) $slRaw, $spec);
        $tp = ($tpRaw === null || $tpRaw === '') ? null : $this->specs->quantizePrice((float) $tpRaw, $spec);

        if ($sl !== null) {
            if ($sl <= 0) {
                $this->reject($account, $symbol, 'sl_price', 'SL price valid positive value honi chahiye.', $user);
            }

            if ($side === PaperOrder::SIDE_BUY && $sl >= $entry) {
                $this->reject($account, $symbol, 'sl_price', 'Buy ka SL entry price se neeche hona chahiye.', $user, ['sl_price' => $sl, 'entry' => $entry]);
            }

            if ($side === PaperOrder::SIDE_SELL && $sl <= $entry) {
                $this->reject($account, $symbol, 'sl_price', 'Sell ka SL entry price se upar hona chahiye.', $user, ['sl_price' => $sl, 'entry' => $entry]);
            }
        }

        if ($tp !== null) {
            if ($tp <= 0) {
                $this->reject($account, $symbol, 'tp_price', 'TP price valid positive value honi chahiye.', $user);
            }

            if ($side === PaperOrder::SIDE_BUY && $tp <= $entry) {
                $this->reject($account, $symbol, 'tp_price', 'Buy ka TP entry price se upar hona chahiye.', $user, ['tp_price' => $tp, 'entry' => $entry]);
            }

            if ($side === PaperOrder::SIDE_SELL && $tp >= $entry) {
                $this->reject($account, $symbol, 'tp_price', 'Sell ka TP entry price se neeche hona chahiye.', $user, ['tp_price' => $tp, 'entry' => $entry]);
            }
        }

        $policy = $this->policyFor($account);
        $this->enforceEntryPolicy($account, $symbol, $qty, $entry, $sl, $spec, $policy, $user);

        $rate = $this->math->quoteToAccountRate($symbol, $account, $entry);
        $margin = $this->math->marginFor($qty, $spec['contract_size'], $entry, (int) $account->leverage, $rate);

        $snapshot = $this->snapshot->for($account);
        $free = (float) $snapshot['free_margin'];

        if ($margin > $free + 0.00001) {
            $this->reject($account, $symbol, 'margin', 'Free margin kam hai — is order ke liye '.number_format($margin, 2).' '.$account->currency.' chahiye, available '.number_format(max($free, 0), 2).' '.$account->currency.'.', $user, ['required' => $margin, 'free' => $free]);
        }

        $this->enforceMarginPolicy($account, $symbol, $margin, $snapshot, $policy, $user);

        $spread = round($ask - $bid, 8);

        $position = $this->runTransaction(function () use ($user, $account, $symbol, $side, $qty, $entry, $sl, $tp, $margin, $spread, $clientOrderId) {
            $now = now();

            $order = PaperOrder::create([
                'trading_account_id' => $account->id,
                'symbol_id' => $symbol->id,
                'side' => $side,
                'type' => PaperOrder::TYPE_MARKET,
                'status' => PaperOrder::STATUS_FILLED,
                'qty' => $qty,
                'sl_price' => $sl,
                'tp_price' => $tp,
                'filled_qty' => $qty,
                'filled_price' => $entry,
                'client_order_id' => $clientOrderId !== '' ? $clientOrderId : null,
                'filled_at' => $now,
            ]);

            $position = PaperPosition::create([
                'trading_account_id' => $account->id,
                'symbol_id' => $symbol->id,
                'order_id' => $order->id,
                'side' => $side,
                'qty' => $qty,
                'entry_price' => $entry,
                'sl_price' => $sl,
                'tp_price' => $tp,
                'margin_used' => $margin,
                'status' => PaperPosition::STATUS_OPEN,
                'opened_at' => $now,
            ]);

            PaperFill::create([
                'trading_account_id' => $account->id,
                'symbol_id' => $symbol->id,
                'order_id' => $order->id,
                'position_id' => $position->id,
                'kind' => PaperFill::KIND_OPEN,
                'side' => $side,
                'qty' => $qty,
                'price' => $entry,
                'spread' => $spread,
                'commission' => 0,
                'realized_pnl' => null,
                'reason' => null,
                'filled_at' => $now,
            ]);

            TradeEvent::log($account->id, 'order.filled', [
                'user_id' => $user->id,
                'symbol_id' => $symbol->id,
                'order_id' => $order->id,
                'position_id' => $position->id,
            ], [
                'symbol' => $symbol->code,
                'side' => $side,
                'type' => PaperOrder::TYPE_MARKET,
                'qty' => $qty,
                'price' => $entry,
                'spread' => $spread,
                'margin_used' => $margin,
                'leverage' => (int) $account->leverage,
                'sl_price' => $sl,
                'tp_price' => $tp,
            ]);

            TradeEvent::log($account->id, 'position.opened', [
                'user_id' => $user->id,
                'symbol_id' => $symbol->id,
                'order_id' => $order->id,
                'position_id' => $position->id,
            ], [
                'symbol' => $symbol->code,
                'side' => $side,
                'qty' => $qty,
                'entry_price' => $entry,
                'margin_used' => $margin,
            ]);

            return $position->fresh(['symbol', 'account']);
        });

        $this->snapshot->syncEquity($account->fresh());

        return $position;
    }

    /**
     * Place a working Limit or Stop Limit order (paper). Nothing is filled here:
     * the matching engine watches quotes and fills the order once the market reaches it.
     *
     * Limit:      buy fills when ask <= price, sell fills when bid >= price.
     * Stop Limit: stop_price arms the order (buy ask >= stop, sell bid <= stop) and
     *             turns it into a working limit order at `price`.
     *
     * @param  array<string, mixed>  $data  symbol|symbol_code|symbol_id, type, side, qty, price, stop_price?, sl_price?, tp_price?, client_order_id?
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function placePendingOrder(User $user, TradingAccount $account, array $data): PaperOrder
    {
        $this->ensureOwned($user, $account);

        if ($account->isArchived()) {
            $this->reject($account, null, 'account', 'Ye account archived hai — trade karne se pehle restore karo.', $user);
        }

        $symbol = $this->resolveSymbol($data);

        if (! $symbol) {
            $this->reject($account, null, 'symbol', 'Instrument mila nahi ya active nahi hai.', $user);
        }

        if (! $account->canTradeSymbol($symbol)) {
            $this->reject($account, $symbol, 'symbol', 'Ye instrument is account ke liye allowed nahi hai.', $user);
        }

        $side = strtolower(trim((string) ($data['side'] ?? '')));

        if (! in_array($side, [PaperOrder::SIDE_BUY, PaperOrder::SIDE_SELL], true)) {
            $this->reject($account, $symbol, 'side', 'Order side buy ya sell honi chahiye.', $user);
        }

        $type = strtolower(trim((string) ($data['type'] ?? '')));

        if (! in_array($type, [PaperOrder::TYPE_LIMIT, PaperOrder::TYPE_STOP_LIMIT], true)) {
            $this->reject($account, $symbol, 'type', 'Pending order type limit ya stop_limit honi chahiye.', $user);
        }

        $spec = $this->specs->for($symbol);

        $qtyRaw = $data['qty'] ?? null;

        if (! is_numeric($qtyRaw) || (float) $qtyRaw <= 0) {
            $this->reject($account, $symbol, 'qty', 'Qty ek valid positive number honi chahiye.', $user);
        }

        $qtyInput = (float) $qtyRaw;

        if (! $this->specs->isStepAligned($qtyInput, $spec)) {
            $this->reject($account, $symbol, 'qty', 'Qty lot step ('.$this->trimNumber($spec['lot_step']).') ke multiple me honi chahiye.', $user, ['qty' => $qtyInput]);
        }

        $qty = $this->specs->quantizeQty($qtyInput, $spec);

        if ($qty < $spec['lot_min'] - 1e-9 || $qty > $spec['lot_max'] + 1e-9) {
            $this->reject($account, $symbol, 'qty', 'Qty '.$this->trimNumber($spec['lot_min']).' se '.$this->trimNumber($spec['lot_max']).' ke beech honi chahiye.', $user, ['qty' => $qty]);
        }

        $this->enforceLotPolicy($account, $symbol, $qty, $user);

        $clientOrderId = trim((string) ($data['client_order_id'] ?? ''));

        if ($clientOrderId !== '') {
            if (strlen($clientOrderId) > 64) {
                $this->reject($account, $symbol, 'client_order_id', 'Client order id 64 characters se chhota hona chahiye.', $user);
            }

            $existing = PaperOrder::query()
                ->where('trading_account_id', $account->id)
                ->where('client_order_id', $clientOrderId)
                ->first();

            if ($existing) {
                return $existing->load(['symbol', 'account']);
            }
        }

        $quote = $this->quoteFor($symbol);

        if (! $quote) {
            $this->reject($account, $symbol, 'symbol', 'Is instrument ka price abhi available nahi hai — thodi der me try karo.', $user);
        }

        $bid = (float) $quote->bid;
        $ask = (float) $quote->ask;

        $priceRaw = $data['price'] ?? null;

        if (! is_numeric($priceRaw) || (float) $priceRaw <= 0) {
            $this->reject($account, $symbol, 'price', 'Limit price valid positive number honi chahiye.', $user);
        }

        $limitPrice = $this->specs->quantizePrice((float) $priceRaw, $spec);

        if ($limitPrice <= 0) {
            $this->reject($account, $symbol, 'price', 'Limit price valid positive number honi chahiye.', $user);
        }

        $stopPrice = null;

        if ($type === PaperOrder::TYPE_STOP_LIMIT) {
            $stopRaw = $data['stop_price'] ?? null;

            if (! is_numeric($stopRaw) || (float) $stopRaw <= 0) {
                $this->reject($account, $symbol, 'stop_price', 'Stop price valid positive number honi chahiye.', $user);
            }

            $stopPrice = $this->specs->quantizePrice((float) $stopRaw, $spec);

            if ($stopPrice <= 0) {
                $this->reject($account, $symbol, 'stop_price', 'Stop price valid positive number honi chahiye.', $user);
            }
        }

        $slRaw = $data['sl_price'] ?? null;
        $tpRaw = $data['tp_price'] ?? null;

        if ($slRaw !== null && $slRaw !== '' && ! is_numeric($slRaw)) {
            $this->reject($account, $symbol, 'sl_price', 'SL price valid number hona chahiye.', $user);
        }

        if ($tpRaw !== null && $tpRaw !== '' && ! is_numeric($tpRaw)) {
            $this->reject($account, $symbol, 'tp_price', 'TP price valid number hona chahiye.', $user);
        }

        $sl = ($slRaw === null || $slRaw === '') ? null : $this->specs->quantizePrice((float) $slRaw, $spec);
        $tp = ($tpRaw === null || $tpRaw === '') ? null : $this->specs->quantizePrice((float) $tpRaw, $spec);

        // Marketable Limit (buy at/above ask, sell at/below bid) executes immediately at market.
        $marketable = $type === PaperOrder::TYPE_LIMIT
            && ($side === PaperOrder::SIDE_BUY ? $limitPrice >= $ask : $limitPrice <= $bid);

        // Stop Limit whose stop is already crossed starts as Triggered (working limit order).
        $triggeredAtPlacement = $type === PaperOrder::TYPE_STOP_LIMIT
            && ($side === PaperOrder::SIDE_BUY ? $stopPrice <= $ask : $stopPrice >= $bid);

        $triggeredMarketable = $triggeredAtPlacement
            && ($side === PaperOrder::SIDE_BUY ? $ask <= $limitPrice : $bid >= $limitPrice);

        // Immediate executions fill at the market price; resting orders enter at their limit price.
        $marketFill = $marketable || $triggeredMarketable;

        $entry = $marketFill
            ? $this->specs->quantizePrice($side === PaperOrder::SIDE_BUY ? $ask : $bid, $spec)
            : $limitPrice;

        if ($sl !== null) {
            if ($sl <= 0) {
                $this->reject($account, $symbol, 'sl_price', 'SL price valid positive value honi chahiye.', $user);
            }

            if ($side === PaperOrder::SIDE_BUY && $sl >= $entry) {
                $this->reject($account, $symbol, 'sl_price', 'Buy ka SL entry (limit) price se neeche hona chahiye.', $user, ['sl_price' => $sl, 'entry' => $entry]);
            }

            if ($side === PaperOrder::SIDE_SELL && $sl <= $entry) {
                $this->reject($account, $symbol, 'sl_price', 'Sell ka SL entry (limit) price se upar hona chahiye.', $user, ['sl_price' => $sl, 'entry' => $entry]);
            }
        }

        if ($tp !== null) {
            if ($tp <= 0) {
                $this->reject($account, $symbol, 'tp_price', 'TP price valid positive value honi chahiye.', $user);
            }

            if ($side === PaperOrder::SIDE_BUY && $tp <= $entry) {
                $this->reject($account, $symbol, 'tp_price', 'Buy ka TP entry (limit) price se upar hona chahiye.', $user, ['tp_price' => $tp, 'entry' => $entry]);
            }

            if ($side === PaperOrder::SIDE_SELL && $tp >= $entry) {
                $this->reject($account, $symbol, 'tp_price', 'Sell ka TP entry (limit) price se neeche hona chahiye.', $user, ['tp_price' => $tp, 'entry' => $entry]);
            }
        }

        $policy = $this->policyFor($account);
        $this->enforceEntryPolicy($account, $symbol, $qty, $entry, $sl, $spec, $policy, $user);

        $openCount = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('symbol_id', $symbol->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->count();

        $pendingSymbolCount = PaperOrder::query()
            ->where('trading_account_id', $account->id)
            ->where('symbol_id', $symbol->id)
            ->whereIn('status', [PaperOrder::STATUS_PENDING, PaperOrder::STATUS_TRIGGERED])
            ->count();

        $maxPositions = $this->risk->maxPositionsForSymbol($spec, $policy);

        if ($openCount + $pendingSymbolCount >= $maxPositions) {
            $this->reject($account, $symbol, 'symbol', "Is symbol par open + pending limit ({$maxPositions}) full hai — pehle kuch close ya cancel karo.", $user, ['open_positions' => $openCount, 'pending_orders' => $pendingSymbolCount]);
        }

        $maxPendingSymbol = max(1, (int) ($policy['max_pending_orders_per_symbol'] ?? 50));

        if ($pendingSymbolCount >= $maxPendingSymbol) {
            $this->reject($account, $symbol, 'symbol', "Is symbol par maximum {$maxPendingSymbol} pending orders allowed hain.", $user, ['pending_orders' => $pendingSymbolCount]);
        }

        $pendingAccountCount = PaperOrder::query()
            ->where('trading_account_id', $account->id)
            ->whereIn('status', [PaperOrder::STATUS_PENDING, PaperOrder::STATUS_TRIGGERED])
            ->count();

        $maxPendingAccount = max(1, (int) ($policy['max_pending_orders_per_account'] ?? 200));

        if ($pendingAccountCount >= $maxPendingAccount) {
            $this->reject($account, null, 'account', "Account par maximum {$maxPendingAccount} pending orders allowed hain.", $user, ['pending_orders' => $pendingAccountCount]);
        }

        $openAccountCount = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->count();

        $maxPositionsAccount = max(1, (int) ($policy['max_positions_per_account'] ?? 2000));

        if ($openAccountCount >= $maxPositionsAccount) {
            $this->reject($account, null, 'account', "Account par maximum {$maxPositionsAccount} open positions allowed hain (risk policy).", $user, ['open_positions' => $openAccountCount]);
        }

        // Pending orders don't reserve margin yet; capacity is checked here and again at fill time.
        $rate = $this->math->quoteToAccountRate($symbol, $account, $entry);
        $margin = $this->math->marginFor($qty, $spec['contract_size'], $entry, (int) $account->leverage, $rate);
        $snapshot = $this->snapshot->for($account);
        $free = (float) $snapshot['free_margin'];

        if ($margin > $free + 0.00001) {
            $this->reject($account, $symbol, 'margin', 'Free margin kam hai — is order ke liye '.number_format($margin, 2).' '.$account->currency.' chahiye, available '.number_format(max($free, 0), 2).' '.$account->currency.'.', $user, ['required' => $margin, 'free' => $free]);
        }

        $this->enforceMarginPolicy($account, $symbol, $margin, $snapshot, $policy, $user);

        $spread = round($ask - $bid, 8);

        return $this->runTransaction(function () use ($user, $account, $symbol, $side, $type, $qty, $limitPrice, $stopPrice, $sl, $tp, $clientOrderId, $marketFill, $triggeredAtPlacement, $ask, $bid, $spread, $entry) {
            $now = now();

            $order = PaperOrder::create([
                'trading_account_id' => $account->id,
                'symbol_id' => $symbol->id,
                'side' => $side,
                'type' => $type,
                'status' => $triggeredAtPlacement ? PaperOrder::STATUS_TRIGGERED : PaperOrder::STATUS_PENDING,
                'qty' => $qty,
                'price' => $limitPrice,
                'stop_price' => $stopPrice,
                'sl_price' => $sl,
                'tp_price' => $tp,
                'filled_qty' => 0,
                'client_order_id' => $clientOrderId !== '' ? $clientOrderId : null,
                'triggered_at' => $triggeredAtPlacement ? $now : null,
            ]);

            TradeEvent::log($account->id, 'order.placed', [
                'user_id' => $user->id,
                'symbol_id' => $symbol->id,
                'order_id' => $order->id,
            ], [
                'symbol' => $symbol->code,
                'side' => $side,
                'type' => $type,
                'qty' => $qty,
                'price' => $limitPrice,
                'stop_price' => $stopPrice,
                'sl_price' => $sl,
                'tp_price' => $tp,
                'market_bid' => $bid,
                'market_ask' => $ask,
            ]);

            if ($triggeredAtPlacement) {
                TradeEvent::log($account->id, 'order.triggered', [
                    'user_id' => $user->id,
                    'symbol_id' => $symbol->id,
                    'order_id' => $order->id,
                ], [
                    'symbol' => $symbol->code,
                    'side' => $side,
                    'type' => $type,
                    'qty' => $qty,
                    'stop_price' => $stopPrice,
                    'limit_price' => $limitPrice,
                    'market_bid' => $bid,
                    'market_ask' => $ask,
                ]);
            }

            if ($marketFill) {
                $this->fillPendingOrder($order, $spread, $entry);
            }

            return $order->fresh(['symbol', 'account']);
        });
    }

    /**
     * Cancel one working (pending or triggered) order. Filled/cancelled orders cannot be cancelled.
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function cancelOrder(User $user, PaperOrder $order): PaperOrder
    {
        $account = TradingAccount::query()->findOrFail($order->trading_account_id);
        $this->ensureOwned($user, $account);

        $order->refresh();

        if (! $order->isWorking()) {
            throw ValidationException::withMessages(['order' => 'Ye order ab cancel nahi ho sakta — already '.$order->status.' hai.']);
        }

        $cancelled = $this->cancelWorkingOrder($order, $user->id, 'manual');

        if (! $cancelled) {
            throw ValidationException::withMessages(['order' => 'Ye order ab cancel nahi ho sakta — already '.$order->fresh()->status.' hai.']);
        }

        return $cancelled;
    }

    /**
     * Cancel every working order of the account (current symbol only when $symbolCode is given).
     *
     * @return array{cancelled: int, orders: \Illuminate\Support\Collection<int, PaperOrder>, snapshot: array<string, mixed>}
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function cancelPendingOrders(User $user, TradingAccount $account, ?string $symbolCode = null): array
    {
        $this->ensureOwned($user, $account);

        $query = PaperOrder::query()
            ->where('trading_account_id', $account->id)
            ->whereIn('status', [PaperOrder::STATUS_PENDING, PaperOrder::STATUS_TRIGGERED]);

        if ($symbolCode !== null && trim($symbolCode) !== '') {
            $symbol = Symbol::query()->where('code', trim($symbolCode))->first();

            if (! $symbol) {
                throw ValidationException::withMessages(['symbol' => 'Instrument mila nahi.']);
            }

            $query->where('symbol_id', $symbol->id);
        }

        $orders = $query->orderBy('id')->get();
        $cancelled = collect();

        foreach ($orders as $order) {
            $done = $this->cancelWorkingOrder($order, $user->id, 'cancel_all');

            if ($done) {
                $cancelled->push($done);
            }
        }

        return [
            'cancelled' => $cancelled->count(),
            'orders' => $cancelled,
            'snapshot' => $this->snapshot->for($account->fresh()),
        ];
    }

    /**
     * Turn a working order into an open position at its limit price (called by the matching engine
     * once the market condition is met). Re-checks account scope, position cap and free margin;
     * if any check fails mid-flight the order is cancelled instead of silently dropped.
     *
     * @param  float|null  $fillPrice  market price override for immediately marketable Limit orders
     * @return string|null 'filled', 'cancelled' or null when the order is no longer working
     */
    public function fillPendingOrder(PaperOrder $order, float $spread = 0.0, ?float $fillPrice = null): ?string
    {
        return $this->runTransaction(function () use ($order, $spread, $fillPrice) {
            $fresh = PaperOrder::query()->lockForUpdate()->find($order->id);

            if (! $fresh || ! $fresh->isWorking()) {
                return null;
            }

            $account = TradingAccount::query()->find($fresh->trading_account_id);
            $symbol = $fresh->symbol()->first();

            if (! $account || ! $symbol) {
                return null;
            }

            $spec = $this->specs->for($symbol);

            if ($account->isArchived() || ! $account->canTradeSymbol($symbol)) {
                $this->cancelWorkingOrder($fresh, null, 'account_or_symbol_blocked', ['symbol' => $symbol->code]);

                return 'cancelled';
            }

            $entry = $this->specs->quantizePrice($fillPrice ?? (float) $fresh->price, $spec);
            $qty = (float) $fresh->qty;
            $sl = $fresh->sl_price !== null ? (float) $fresh->sl_price : null;
            $tp = $fresh->tp_price !== null ? (float) $fresh->tp_price : null;

            if ($entry <= 0 || $qty <= 0) {
                $this->cancelWorkingOrder($fresh, null, 'invalid_order', ['symbol' => $symbol->code]);

                return 'cancelled';
            }

            // Re-check the effective risk policy at trigger time — admin caps may have changed
            // or the account state (open positions / margin usage) may have moved since placement.
            $policy = $this->policyFor($account);

            $reason = $this->policyBlockReason($account, $symbol, $qty, $entry, $sl, $spec, $policy);

            if ($reason !== null) {
                $this->cancelWorkingOrder($fresh, null, $reason, ['symbol' => $symbol->code]);

                return 'cancelled';
            }

            $rate = $this->math->quoteToAccountRate($symbol, $account, $entry);
            $margin = $this->math->marginFor($qty, $spec['contract_size'], $entry, (int) $account->leverage, $rate);
            $snapshot = $this->snapshot->for($account);
            $free = (float) $snapshot['free_margin'];

            if ($margin > $free + 0.00001) {
                $this->cancelWorkingOrder($fresh, null, 'insufficient_margin', [
                    'symbol' => $symbol->code,
                    'required' => $margin,
                    'free' => $free,
                ]);

                return 'cancelled';
            }

            $marginCap = $policy['max_margin_usage_pct'] ?? null;
            $equity = (float) ($snapshot['equity'] ?? 0);
            $usedMargin = (float) ($snapshot['margin_used'] ?? 0);

            if ($marginCap !== null && (float) $marginCap > 0 && $equity > 0 && (($usedMargin + $margin) / $equity * 100) > (float) $marginCap + 1e-9) {
                $this->cancelWorkingOrder($fresh, null, 'risk_margin_usage', ['symbol' => $symbol->code, 'margin_cap_pct' => (float) $marginCap]);

                return 'cancelled';
            }

            $now = now();

            $fresh->status = PaperOrder::STATUS_FILLED;
            $fresh->filled_qty = $qty;
            $fresh->filled_price = $entry;
            $fresh->filled_at = $now;
            $fresh->save();

            $position = PaperPosition::create([
                'trading_account_id' => $account->id,
                'symbol_id' => $symbol->id,
                'order_id' => $fresh->id,
                'side' => $fresh->side,
                'qty' => $qty,
                'entry_price' => $entry,
                'sl_price' => $sl,
                'tp_price' => $tp,
                'margin_used' => $margin,
                'status' => PaperPosition::STATUS_OPEN,
                'opened_at' => $now,
            ]);

            PaperFill::create([
                'trading_account_id' => $account->id,
                'symbol_id' => $symbol->id,
                'order_id' => $fresh->id,
                'position_id' => $position->id,
                'kind' => PaperFill::KIND_OPEN,
                'side' => $fresh->side,
                'qty' => $qty,
                'price' => $entry,
                'spread' => $spread,
                'commission' => 0,
                'realized_pnl' => null,
                'reason' => null,
                'filled_at' => $now,
            ]);

            TradeEvent::log($account->id, 'order.filled', [
                'symbol_id' => $symbol->id,
                'order_id' => $fresh->id,
                'position_id' => $position->id,
            ], [
                'symbol' => $symbol->code,
                'side' => $fresh->side,
                'type' => $fresh->type,
                'qty' => $qty,
                'price' => $entry,
                'limit_price' => (float) $fresh->price,
                'stop_price' => $fresh->stop_price !== null ? (float) $fresh->stop_price : null,
                'spread' => $spread,
                'margin_used' => $margin,
                'leverage' => (int) $account->leverage,
                'sl_price' => $sl,
                'tp_price' => $tp,
            ]);

            TradeEvent::log($account->id, 'position.opened', [
                'symbol_id' => $symbol->id,
                'order_id' => $fresh->id,
                'position_id' => $position->id,
            ], [
                'symbol' => $symbol->code,
                'side' => $fresh->side,
                'qty' => $qty,
                'entry_price' => $entry,
                'margin_used' => $margin,
            ]);

            $this->snapshot->syncEquity($account->fresh());

            return 'filled';
        });
    }

    /**
     * Mark a working order cancelled and write the audit event. Returns null when it was no longer working.
     *
     * @param  array<string, mixed>  $context
     */
    protected function cancelWorkingOrder(PaperOrder $order, ?int $userId, string $reason, array $context = []): ?PaperOrder
    {
        return $this->runTransaction(function () use ($order, $userId, $reason, $context) {
            $fresh = PaperOrder::query()->lockForUpdate()->find($order->id);

            if (! $fresh || ! $fresh->isWorking()) {
                return null;
            }

            $fresh->loadMissing('symbol');
            $fresh->status = PaperOrder::STATUS_CANCELLED;
            $fresh->cancelled_at = now();
            $fresh->save();

            TradeEvent::log($fresh->trading_account_id, 'order.cancelled', [
                'user_id' => $userId,
                'symbol_id' => $fresh->symbol_id,
                'order_id' => $fresh->id,
            ], array_merge([
                'symbol' => $fresh->symbol?->code,
                'side' => $fresh->side,
                'type' => $fresh->type,
                'qty' => (float) $fresh->qty,
                'price' => $fresh->price !== null ? (float) $fresh->price : null,
                'stop_price' => $fresh->stop_price !== null ? (float) $fresh->stop_price : null,
                'reason' => $reason,
            ], $context));

            return $fresh->fresh(['symbol', 'account']);
        });
    }

    /**
     * Close one open position at market (manual or forced by the matching engine).
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function closePosition(User $user, PaperPosition $position, string $reason = PaperPosition::REASON_MANUAL): PaperPosition
    {
        $account = TradingAccount::query()->findOrFail($position->trading_account_id);
        $this->ensureOwned($user, $account);

        return $this->closeAtMarket($position, $reason, $user->id);
    }

    /**
     * Close all open positions of the account (current symbol only when $symbolCode is given).
     * Used by the deck's "Close All" fast exit.
     *
     * @return array{closed: int, total_pnl: float, positions: \Illuminate\Support\Collection<int, PaperPosition>, snapshot: array<string, mixed>}
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function closeAllPositions(User $user, TradingAccount $account, ?string $symbolCode = null, string $reason = PaperPosition::REASON_CLOSE_ALL): array
    {
        $this->ensureOwned($user, $account);

        $query = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PaperPosition::STATUS_OPEN);

        if ($symbolCode !== null && trim($symbolCode) !== '') {
            $symbol = Symbol::query()->where('code', trim($symbolCode))->first();

            if (! $symbol) {
                throw ValidationException::withMessages(['symbol' => 'Instrument mila nahi.']);
            }

            $query->where('symbol_id', $symbol->id);
        }

        $positions = $query->orderBy('id')->get();

        if ($positions->isEmpty()) {
            return [
                'closed' => 0,
                'total_pnl' => 0.0,
                'positions' => collect(),
                'snapshot' => $this->snapshot->for($account->fresh()),
            ];
        }

        foreach ($positions->pluck('symbol_id')->unique() as $symbolId) {
            $symbol = Symbol::query()->find($symbolId);

            if (! $symbol || ! $this->quoteFor($symbol)) {
                throw ValidationException::withMessages(['symbol' => 'Kuch symbols ka price abhi available nahi hai — close all abhi nahi ho sakta.']);
            }
        }

        $closed = collect();
        $totalPnl = 0.0;

        $this->runTransaction(function () use ($positions, $user, $reason, &$closed, &$totalPnl) {
            foreach ($positions as $position) {
                $done = $this->closeAtMarket($position, $reason, $user->id);
                $totalPnl += (float) $done->realized_pnl;
                $closed->push($done);
            }
        });

        return [
            'closed' => $closed->count(),
            'total_pnl' => round($totalPnl, 2),
            'positions' => $closed,
            'snapshot' => $this->snapshot->for($account->fresh()),
        ];
    }

    /**
     * Update SL/TP of an open position. Pass null/'' to remove a level.
     *
     * @param  array<string, mixed>  $data  sl_price?, tp_price?
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function modifyProtection(User $user, PaperPosition $position, array $data): PaperPosition
    {
        $account = TradingAccount::query()->findOrFail($position->trading_account_id);
        $this->ensureOwned($user, $account);

        $position->refresh();

        if (! $position->isOpen()) {
            throw ValidationException::withMessages(['position' => 'Closed position ki SL/TP change nahi ho sakti.']);
        }

        $symbol = $position->symbol()->first();

        if (! $symbol) {
            throw ValidationException::withMessages(['symbol' => 'Instrument mila nahi.']);
        }

        $spec = $this->specs->for($symbol);
        $quote = $this->quoteFor($symbol);

        if (! $quote) {
            throw ValidationException::withMessages(['symbol' => 'Price abhi available nahi hai — SL/TP update nahi ho sakta.']);
        }

        $current = $this->specs->quantizePrice(
            $position->side === PaperPosition::SIDE_BUY ? (float) $quote->bid : (float) $quote->ask,
            $spec
        );

        $newSl = $position->sl_price !== null ? (float) $position->sl_price : null;
        $newTp = $position->tp_price !== null ? (float) $position->tp_price : null;

        if (array_key_exists('sl_price', $data)) {
            $raw = $data['sl_price'];

            if ($raw === null || $raw === '') {
                $newSl = null;
            } elseif (! is_numeric($raw) || (float) $raw <= 0) {
                $this->reject($account, $symbol, 'sl_price', 'SL price valid positive value honi chahiye.', $user);
            } else {
                $newSl = $this->specs->quantizePrice((float) $raw, $spec);
            }
        }

        if (array_key_exists('tp_price', $data)) {
            $raw = $data['tp_price'];

            if ($raw === null || $raw === '') {
                $newTp = null;
            } elseif (! is_numeric($raw) || (float) $raw <= 0) {
                $this->reject($account, $symbol, 'tp_price', 'TP price valid positive value honi chahiye.', $user);
            } else {
                $newTp = $this->specs->quantizePrice((float) $raw, $spec);
            }
        }

        if ($newSl !== null) {
            if ($position->side === PaperPosition::SIDE_BUY && $newSl >= $current) {
                $this->reject($account, $symbol, 'sl_price', 'Buy ka SL current price se neeche hona chahiye.', $user, ['sl_price' => $newSl, 'current' => $current]);
            }

            if ($position->side === PaperPosition::SIDE_SELL && $newSl <= $current) {
                $this->reject($account, $symbol, 'sl_price', 'Sell ka SL current price se upar hona chahiye.', $user, ['sl_price' => $newSl, 'current' => $current]);
            }
        }

        if ($newTp !== null) {
            if ($position->side === PaperPosition::SIDE_BUY && $newTp <= $current) {
                $this->reject($account, $symbol, 'tp_price', 'Buy ka TP current price se upar hona chahiye.', $user, ['tp_price' => $newTp, 'current' => $current]);
            }

            if ($position->side === PaperPosition::SIDE_SELL && $newTp >= $current) {
                $this->reject($account, $symbol, 'tp_price', 'Sell ka TP current price se neeche hona chahiye.', $user, ['tp_price' => $newTp, 'current' => $current]);
            }
        }

        $policy = $this->policyFor($account);
        $slTouched = array_key_exists('sl_price', $data);

        if (($policy['require_stop_loss'] ?? false) && $slTouched && $newSl === null) {
            $this->reject($account, $symbol, 'sl_price', 'Risk policy: is account par Stop Loss mandatory hai — SL remove nahi kar sakte.', $user);
        }

        if ($slTouched && $newSl !== null) {
            $this->enforceRiskPolicy($account, $symbol, (float) $position->qty, $current, $newSl, $spec, $policy, $user, 'sl_price');
        }

        $oldSl = $position->sl_price !== null ? (float) $position->sl_price : null;
        $oldTp = $position->tp_price !== null ? (float) $position->tp_price : null;

        if ($oldSl === $newSl && $oldTp === $newTp) {
            return $position->load(['symbol', 'account']);
        }

        $position->sl_price = $newSl;
        $position->tp_price = $newTp;
        $position->save();

        TradeEvent::log($account->id, 'position.protection_updated', [
            'user_id' => $user->id,
            'symbol_id' => $symbol->id,
            'position_id' => $position->id,
            'order_id' => $position->order_id,
        ], [
            'symbol' => $symbol->code,
            'side' => $position->side,
            'old_sl' => $oldSl,
            'new_sl' => $newSl,
            'old_tp' => $oldTp,
            'new_tp' => $newTp,
        ]);

        return $position->fresh(['symbol', 'account']);
    }

    /**
     * Close a position at the current market side (long -> bid, short -> ask).
     *
     * @throws ValidationException
     */
    public function closeAtMarket(PaperPosition $position, string $reason = PaperPosition::REASON_MANUAL, ?int $userId = null): PaperPosition
    {
        $position->refresh();

        if (! $position->isOpen()) {
            throw ValidationException::withMessages(['position' => 'Ye position already closed hai.']);
        }

        $account = TradingAccount::query()->findOrFail($position->trading_account_id);
        $symbol = $position->symbol()->first();

        if (! $symbol) {
            throw ValidationException::withMessages(['symbol' => 'Instrument mila nahi.']);
        }

        $quote = $this->quoteFor($symbol);

        if (! $quote) {
            throw ValidationException::withMessages(['symbol' => 'Price abhi available nahi hai — position abhi close nahi ho sakti.']);
        }

        $spec = $this->specs->for($symbol);
        $exit = $this->specs->quantizePrice(
            $position->side === PaperPosition::SIDE_BUY ? (float) $quote->bid : (float) $quote->ask,
            $spec
        );

        return $this->finalizeClose($position, $account, $exit, $reason, $userId, round((float) $quote->ask - (float) $quote->bid, 8));
    }

    /**
     * Settle a close: fill, realized P&L, balance + ledger entry, audit events, equity cache.
     *
     * @throws ValidationException
     */
    public function finalizeClose(PaperPosition $position, TradingAccount $account, float $exitPrice, string $reason, ?int $userId = null, ?float $spread = null): PaperPosition
    {
        $position->loadMissing('symbol');
        $position->setRelation('account', $account);

        return $this->runTransaction(function () use ($position, $account, $exitPrice, $reason, $userId, $spread) {
            $symbol = $position->symbol;
            $spec = null;

            if ($symbol) {
                $spec = $this->specs->for($symbol);
                $exitPrice = $this->specs->quantizePrice($exitPrice, $spec);
            }

            $qty = (float) $position->qty;
            $entry = (float) $position->entry_price;
            $pnl = $this->math->realizedPnl($position, $exitPrice);
            $now = now();

            $position->status = PaperPosition::STATUS_CLOSED;
            $position->close_price = $exitPrice;
            $position->realized_pnl = $pnl;
            $position->close_reason = $reason;
            $position->closed_at = $now;
            $position->save();

            PaperFill::create([
                'trading_account_id' => $account->id,
                'symbol_id' => $position->symbol_id,
                'order_id' => null,
                'position_id' => $position->id,
                'kind' => PaperFill::KIND_CLOSE,
                'side' => $position->side === PaperPosition::SIDE_BUY ? PaperOrder::SIDE_SELL : PaperOrder::SIDE_BUY,
                'qty' => $qty,
                'price' => $exitPrice,
                'spread' => $spread,
                'commission' => 0,
                'realized_pnl' => $pnl,
                'reason' => $reason,
                'filled_at' => $now,
            ]);

            $freshAccount = TradingAccount::query()->findOrFail($account->id);
            $balance = round((float) $freshAccount->balance + $pnl, 2);
            $freshAccount->balance = $balance;
            $freshAccount->save();

            PaperLedgerEntry::create([
                'trading_account_id' => $freshAccount->id,
                'position_id' => $position->id,
                'type' => PaperLedgerEntry::TYPE_REALIZED_PNL,
                'amount' => $pnl,
                'balance_after' => $balance,
                'description' => sprintf('%s %s %s closed @ %s (%s)', $symbol?->code ?? 'SYMBOL', strtoupper($position->side), $this->trimNumber($qty), $this->trimNumber($exitPrice), $reason),
                'created_at' => $now,
            ]);

            TradeEvent::log($freshAccount->id, 'position.closed', [
                'user_id' => $userId,
                'symbol_id' => $position->symbol_id,
                'position_id' => $position->id,
                'order_id' => $position->order_id,
            ], [
                'symbol' => $symbol?->code,
                'side' => $position->side,
                'qty' => $qty,
                'entry_price' => $entry,
                'exit_price' => $exitPrice,
                'realized_pnl' => $pnl,
                'reason' => $reason,
                'balance_after' => $balance,
            ]);

            $this->snapshot->syncEquity($freshAccount);

            return $position->fresh(['symbol', 'account']);
        });
    }

    /**
     * @return array<string, int|float|bool|null>
     */
    protected function policyFor(TradingAccount $account): array
    {
        $user = $account->relationLoaded('user') ? $account->user : User::query()->find($account->user_id);

        return $user ? $this->risk->effectiveFor($user) : $this->risk->defaults();
    }

    /**
     * @throws ValidationException
     */
    protected function enforceLotPolicy(TradingAccount $account, Symbol $symbol, float $qty, User $user): void
    {
        $cap = $this->policyFor($account)['max_lot_per_order'] ?? null;

        if ($cap !== null && (float) $cap > 0 && $qty > (float) $cap + 1e-9) {
            $this->reject($account, $symbol, 'qty', 'Risk policy: ek order me maximum '.$this->trimNumber((float) $cap).' lots allowed hain.', $user, ['qty' => $qty, 'max_lot_per_order' => (float) $cap]);
        }
    }

    /**
     * Policy checks shared by market and pending entries: mandatory SL, max risk %,
     * per-symbol and per-account open position caps.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $policy
     *
     * @throws ValidationException
     */
    protected function enforceEntryPolicy(TradingAccount $account, Symbol $symbol, float $qty, float $entry, ?float $sl, array $spec, array $policy, User $user): void
    {
        if (($policy['require_stop_loss'] ?? false) && $sl === null) {
            $this->reject($account, $symbol, 'sl_price', 'Risk policy: is account par Stop Loss mandatory hai — SL attach karke order bhejo.', $user);
        }

        $this->enforceRiskPolicy($account, $symbol, $qty, $entry, $sl, $spec, $policy, $user, 'risk');

        $openCount = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('symbol_id', $symbol->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->count();

        $maxPositions = $this->risk->maxPositionsForSymbol($spec, $policy);

        if ($openCount >= $maxPositions) {
            $this->reject($account, $symbol, 'symbol', "Is symbol par maximum {$maxPositions} open positions allowed hain — pehle kuch close karo.", $user, ['open_positions' => $openCount]);
        }

        $openAccountCount = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->count();

        $maxAccount = max(1, (int) ($policy['max_positions_per_account'] ?? 2000));

        if ($openAccountCount >= $maxAccount) {
            $this->reject($account, null, 'account', "Account par maximum {$maxAccount} open positions allowed hain (risk policy) — pehle kuch close karo.", $user, ['open_positions' => $openAccountCount]);
        }
    }

    /**
     * Max risk per trade = |entry - SL| × qty × contract size × quote→account rate, as % of balance.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $policy
     *
     * @throws ValidationException
     */
    protected function enforceRiskPolicy(TradingAccount $account, Symbol $symbol, float $qty, float $entry, ?float $sl, array $spec, array $policy, User $user, string $field): void
    {
        $cap = $policy['max_risk_per_trade_pct'] ?? null;

        if ($cap === null || (float) $cap <= 0 || $sl === null) {
            return;
        }

        $distance = abs($entry - $sl);

        if ($distance <= 0) {
            return;
        }

        $rate = $this->math->quoteToAccountRate($symbol, $account, $entry);
        $risk = $distance * $qty * (float) $spec['contract_size'] * $rate;
        $balance = (float) $account->balance;

        if ($balance <= 0) {
            return;
        }

        $pct = $risk / $balance * 100;

        if ($pct > (float) $cap + 1e-9) {
            $this->reject(
                $account,
                $symbol,
                $field,
                'Risk policy: is order ka risk '.number_format($risk, 2).' '.$account->currency.' ('.number_format($pct, 2).'% of balance) hai — max allowed '.$this->trimNumber((float) $cap).'% — qty kam karo ya SL paas rakho.',
                $user,
                ['risk_amount' => round($risk, 2), 'risk_pct' => round($pct, 3), 'cap_pct' => (float) $cap]
            );
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $policy
     *
     * @throws ValidationException
     */
    protected function enforceMarginPolicy(TradingAccount $account, Symbol $symbol, float $margin, array $snapshot, array $policy, User $user): void
    {
        $cap = $policy['max_margin_usage_pct'] ?? null;

        if ($cap === null || (float) $cap <= 0) {
            return;
        }

        $equity = (float) ($snapshot['equity'] ?? 0);
        $used = (float) ($snapshot['margin_used'] ?? 0);

        if ($equity <= 0) {
            return;
        }

        $projected = ($used + $margin) / $equity * 100;

        if ($projected > (float) $cap + 1e-9) {
            $this->reject(
                $account,
                $symbol,
                'margin',
                'Risk policy: margin usage '.number_format($projected, 2).'% ho jayegi — max allowed '.$this->trimNumber((float) $cap).'% — qty kam karo.',
                $user,
                ['projected_margin_pct' => round($projected, 2), 'cap_pct' => (float) $cap]
            );
        }
    }

    /**
     * Non-validation policy check used at pending trigger time (returns cancel reason or null).
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $policy
     */
    protected function policyBlockReason(TradingAccount $account, Symbol $symbol, float $qty, float $entry, ?float $sl, array $spec, array $policy): ?string
    {
        if (($policy['require_stop_loss'] ?? false) && $sl === null) {
            return 'risk_stop_loss_required';
        }

        $lotCap = $policy['max_lot_per_order'] ?? null;

        if ($lotCap !== null && (float) $lotCap > 0 && $qty > (float) $lotCap + 1e-9) {
            return 'risk_max_lot';
        }

        $riskCap = $policy['max_risk_per_trade_pct'] ?? null;

        if ($riskCap !== null && (float) $riskCap > 0 && $sl !== null) {
            $distance = abs($entry - $sl);
            $rate = $this->math->quoteToAccountRate($symbol, $account, $entry);
            $risk = $distance * $qty * (float) $spec['contract_size'] * $rate;
            $balance = (float) $account->balance;

            if ($balance > 0 && ($risk / $balance * 100) > (float) $riskCap + 1e-9) {
                return 'risk_max_risk';
            }
        }

        $openCount = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('symbol_id', $symbol->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->count();

        if ($openCount >= $this->risk->maxPositionsForSymbol($spec, $policy)) {
            return 'max_positions';
        }

        $openAccountCount = PaperPosition::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PaperPosition::STATUS_OPEN)
            ->count();

        if ($openAccountCount >= max(1, (int) ($policy['max_positions_per_account'] ?? 2000))) {
            return 'max_positions_account';
        }

        return null;
    }

    /**
     * @throws ValidationException
     */
    protected function reject(TradingAccount $account, ?Symbol $symbol, string $field, string $message, ?User $user = null, array $context = []): never
    {
        TradeEvent::log($account->id, 'order.rejected', [
            'user_id' => $user?->id,
            'symbol_id' => $symbol?->id,
        ], array_merge([
            'reason' => $message,
            'field' => $field,
            'symbol' => $symbol?->code,
        ], $context));

        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * @throws AuthorizationException
     */
    protected function ensureOwned(User $user, TradingAccount $account): void
    {
        if ((int) $account->user_id !== (int) $user->id) {
            throw new AuthorizationException('Ye paper account aapka nahi hai.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function resolveSymbol(array $data): ?Symbol
    {
        if (isset($data['symbol_id']) && $data['symbol_id'] !== '') {
            return Symbol::query()->where('is_active', true)->find((int) $data['symbol_id']);
        }

        $code = trim((string) ($data['symbol'] ?? $data['symbol_code'] ?? ''));

        if ($code === '') {
            return null;
        }

        return Symbol::query()->where('code', $code)->where('is_active', true)->first();
    }

    protected function quoteFor(Symbol $symbol): ?MarketQuote
    {
        $quote = MarketQuote::query()->where('symbol_id', $symbol->id)->first();

        if (! $quote || (float) $quote->bid <= 0 || (float) $quote->ask <= 0 || (float) $quote->ask < (float) $quote->bid) {
            return null;
        }

        return $quote;
    }

    protected function trimNumber(float|int|string $value): string
    {
        $formatted = rtrim(rtrim(number_format((float) $value, 8, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }
}
