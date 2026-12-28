<?php

namespace App\Services\MarketData;

use App\Models\Symbol;
use App\Services\MarketData\DTO\QuoteData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Writes the latest bid/ask snapshot for a symbol. A newer quote timestamp always wins, so a
 * slower periodic poll (market:collect every 5s) can never overwrite a fresher tick-level quote.
 */
class QuoteStore
{
    public function storeIfNewer(Symbol $symbol, QuoteData $quote, string $source): bool
    {
        $existing = DB::table('market_quotes')
            ->where('symbol_id', $symbol->id)
            ->first(['id', 'quoted_at']);

        if ($existing && $existing->quoted_at !== null) {
            $existingTs = CarbonImmutable::parse((string) $existing->quoted_at, 'UTC')->getTimestamp();

            if ($quote->time->getTimestamp() < $existingTs) {
                return false;
            }
        }

        $now = now()->utc()->format('Y-m-d H:i:s');
        $values = [
            'bid' => number_format($quote->bid, 8, '.', ''),
            'ask' => number_format($quote->ask, 8, '.', ''),
            'spread' => number_format($quote->spread(), 8, '.', ''),
            'bid_qty' => $quote->extra['bid_qty'] ?? null,
            'ask_qty' => $quote->extra['ask_qty'] ?? null,
            'source' => $source,
            'quoted_at' => $quote->time->utc()->format('Y-m-d H:i:s'),
            'updated_at' => $now,
        ];

        if ($existing) {
            DB::table('market_quotes')->where('id', $existing->id)->update($values);

            return true;
        }

        DB::table('market_quotes')->insert([
            'symbol_id' => $symbol->id,
            ...$values,
            'created_at' => $now,
        ]);

        return true;
    }
}
