<?php

namespace App\Services\MarketData;

use App\Models\Symbol;
use App\Services\MarketData\DTO\QuoteData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Applies freshly collected raw broker ticks to the live chart layer:
 *  - latest bid/ask quote in market_quotes
 *  - forming / just-closed 1m candle in market_candles, aggregated deterministically from the
 *    stored ticks of that minute (so restarting the collector never corrupts OHLCV)
 *
 * 1s candles are rolled up separately by SecondCandleService.
 */
class LiveTickService
{
    public function __construct(protected QuoteStore $quotes) {}

    /**
     * @param  array<int, array<int, int|float>>  $rawTicks  [time_msc, bid, ask, last, volume, flags, volume_real]
     * @return array{quote: bool, candles: int}
     */
    public function applyTicks(Symbol $symbol, array $rawTicks, int $nowMs): array
    {
        $valid = [];

        foreach ($rawTicks as $tick) {
            if (! is_array($tick) || count($tick) < 3) {
                continue;
            }

            $timeMs = (int) ($tick[0] ?? 0);
            $bid = (float) ($tick[1] ?? 0);
            $ask = (float) ($tick[2] ?? 0);

            if ($timeMs <= 0 || $bid <= 0 || $ask <= 0) {
                continue;
            }

            $valid[] = [$timeMs, $bid, $ask];
        }

        if ($valid === []) {
            return ['quote' => false, 'candles' => 0];
        }

        $quoteUpdated = false;

        if ((bool) config('market.tick_feed.sync_quote', true)) {
            $last = $valid[0];

            foreach ($valid as $item) {
                if ($item[0] >= $last[0]) {
                    $last = $item;
                }
            }

            $this->quotes->storeIfNewer(
                $symbol,
                new QuoteData(
                    symbol: (string) $symbol->code,
                    bid: $last[1],
                    ask: $last[2],
                    time: CarbonImmutable::createFromTimestampUTC(intdiv($last[0], 1000)),
                    extra: ['time_msc' => $last[0]],
                ),
                'exness',
            );
            $quoteUpdated = true;
        }

        $candles = 0;

        if ((bool) config('market.tick_feed.sync_candles', true)) {
            $minutes = [];

            foreach ($valid as $item) {
                $minutes[intdiv($item[0], 60000)] = true;
            }

            $minutes = array_keys($minutes);
            sort($minutes);

            // A single tick in a new minute must also finalize the minute that just closed.
            $previous = $minutes[0] - 1;

            if ($previous >= 0) {
                $previousTime = gmdate('Y-m-d H:i:s', $previous * 60);

                if (DB::table('market_candles')
                    ->where('symbol_id', $symbol->id)
                    ->where('timeframe', '1m')
                    ->where('time', $previousTime)
                    ->where('is_final', false)
                    ->exists()) {
                    array_unshift($minutes, $previous);
                }
            }

            foreach ($minutes as $minute) {
                $candles += $this->syncMinute($symbol, $minute * 60000, $nowMs) ? 1 : 0;
            }
        }

        return ['quote' => $quoteUpdated, 'candles' => $candles];
    }

    protected function syncMinute(Symbol $symbol, int $minuteStartMs, int $nowMs): bool
    {
        $minuteEndMs = $minuteStartMs + 60000;
        $rows = DB::table('market_ticks')
            ->where('symbol_id', $symbol->id)
            ->where('time_msc', '>=', $minuteStartMs)
            ->where('time_msc', '<', $minuteEndMs)
            ->orderBy('time_msc')
            ->orderBy('seq')
            ->get(['time_msc', 'bid', 'ask']);

        $time = gmdate('Y-m-d H:i:s', intdiv($minuteStartMs, 1000));

        if ($rows->isEmpty()) {
            if ($minuteEndMs > $nowMs) {
                return false;
            }

            // No ticks stored for a closed minute — only finalize the existing (broker) candle.
            $updated = DB::table('market_candles')
                ->where('symbol_id', $symbol->id)
                ->where('timeframe', '1m')
                ->where('time', $time)
                ->where('is_final', false)
                ->update(['is_final' => true, 'updated_at' => now()->utc()->format('Y-m-d H:i:s')]);

            return $updated > 0;
        }

        $first = $rows->first();
        $last = $rows->last();
        $open = (float) $first->bid;
        $close = (float) $last->bid;
        $high = $open;
        $low = $open;

        foreach ($rows as $row) {
            $bid = (float) $row->bid;
            $high = max($high, $bid);
            $low = min($low, $bid);
        }

        $spread = max(0.0, (float) $last->ask - $last->bid);
        $point = (float) $symbol->point;
        $spreadPoints = $point > 0 ? (int) round($spread / $point) : null;
        $brokerSymbol = $this->brokerSymbol($symbol);
        $now = now()->utc()->format('Y-m-d H:i:s');

        $row = [
            'symbol_id' => $symbol->id,
            'timeframe' => '1m',
            'time' => $time,
            'open' => number_format($open, 8, '.', ''),
            'high' => number_format($high, 8, '.', ''),
            'low' => number_format($low, 8, '.', ''),
            'close' => number_format($close, 8, '.', ''),
            'ask_open' => null,
            'ask_high' => null,
            'ask_low' => null,
            'ask_close' => null,
            'spread_points' => $spreadPoints,
            'spread_price' => number_format($spread, 8, '.', ''),
            'tick_volume' => $rows->count(),
            'real_volume' => null,
            'trades_count' => null,
            'bid_ask_source' => 'none',
            'origin' => 'live',
            'is_final' => $minuteEndMs <= $nowMs ? 1 : 0,
            'extra' => json_encode([
                'broker_symbol' => $brokerSymbol,
                'spread_points' => $spreadPoints,
                'source' => 'ticks',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        DB::table('market_candles')->upsert(
            [$row],
            ['symbol_id', 'timeframe', 'time'],
            [
                'open', 'high', 'low', 'close',
                'ask_open', 'ask_high', 'ask_low', 'ask_close',
                'spread_points', 'spread_price',
                'tick_volume', 'real_volume', 'trades_count',
                'bid_ask_source', 'origin', 'is_final', 'extra', 'updated_at',
            ],
        );

        return true;
    }

    protected function brokerSymbol(Symbol $symbol): string
    {
        if (! empty($symbol->provider_symbol)) {
            return (string) $symbol->provider_symbol;
        }

        $map = (array) config('market.providers.exness.symbol_map', []);
        $code = strtoupper((string) $symbol->code);

        return (string) ($map[$code] ?? $code);
    }
}
