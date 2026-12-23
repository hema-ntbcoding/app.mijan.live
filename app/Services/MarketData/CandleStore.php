<?php

namespace App\Services\MarketData;

use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Services\MarketData\DTO\CandleData;

/**
 * Writes normalised candles into the market_candles archive.
 * Idempotent: re-running over the same range updates rows in place (unique symbol + timeframe + time).
 */
class CandleStore
{
    private const UPDATE_COLUMNS = [
        'open', 'high', 'low', 'close',
        'ask_open', 'ask_high', 'ask_low', 'ask_close',
        'spread_points', 'spread_price',
        'tick_volume', 'real_volume', 'trades_count',
        'bid_ask_source', 'origin', 'is_final', 'extra', 'updated_at',
    ];

    /**
     * @param  iterable<int, CandleData>  $candles
     * @return int number of candles written
     */
    public function upsert(Symbol $symbol, string $timeframe, iterable $candles, string $origin = 'backfill'): int
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        $rows = [];

        foreach ($candles as $candle) {
            $rows[] = $this->toRow($symbol->id, $timeframe, $candle, $origin, $now);
        }

        if ($rows === []) {
            return 0;
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            MarketCandle::upsert($chunk, ['symbol_id', 'timeframe', 'time'], self::UPDATE_COLUMNS);
        }

        return count($rows);
    }

    /**
     * @return array<string, mixed>
     */
    protected function toRow(int $symbolId, string $timeframe, CandleData $candle, string $origin, string $now): array
    {
        return [
            'symbol_id' => $symbolId,
            'timeframe' => $timeframe,
            'time' => $candle->time->utc()->format('Y-m-d H:i:s'),
            'open' => $this->price($candle->open),
            'high' => $this->price($candle->high),
            'low' => $this->price($candle->low),
            'close' => $this->price($candle->close),
            'ask_open' => $this->nullablePrice($candle->askOpen),
            'ask_high' => $this->nullablePrice($candle->askHigh),
            'ask_low' => $this->nullablePrice($candle->askLow),
            'ask_close' => $this->nullablePrice($candle->askClose),
            'spread_points' => $candle->spreadPoints,
            'spread_price' => $this->nullablePrice($candle->spreadPrice),
            'tick_volume' => $candle->tickVolume,
            'real_volume' => $this->nullablePrice($candle->realVolume),
            'trades_count' => $candle->tradesCount,
            'bid_ask_source' => $candle->bidAskSource->value,
            'origin' => $origin,
            'is_final' => $candle->isFinal,
            'extra' => $candle->extra === [] ? null : json_encode($candle->extra, JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    protected function price(float $value): string
    {
        return number_format($value, 8, '.', '');
    }

    protected function nullablePrice(?float $value): ?string
    {
        return $value === null ? null : $this->price($value);
    }
}
