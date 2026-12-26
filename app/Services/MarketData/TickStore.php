<?php

namespace App\Services\MarketData;

use Illuminate\Support\Facades\DB;

/**
 * Writes raw broker ticks into `market_ticks` (idempotent by symbol + time_msc + seq).
 */
class TickStore
{
    /**
     * @param  array<int, array<int, int|float>>  $rawTicks  [time_msc, bid, ask, last, volume, flags, volume_real]
     * @param  array<int, int>  $seqOffsets  Existing tick count per time_msc for incremental boundary appends.
     */
    public function store(int $symbolId, array $rawTicks, array $seqOffsets = []): int
    {
        if ($rawTicks === []) {
            return 0;
        }

        $seq = $seqOffsets;
        $rows = [];

        foreach ($rawTicks as $tick) {
            if (! is_array($tick) || count($tick) < 6) {
                continue;
            }

            $timeMs = (int) $tick[0];
            $bid = (float) $tick[1];
            $ask = (float) $tick[2];
            $last = (float) ($tick[3] ?? 0);
            $volume = (int) ($tick[4] ?? 0);
            $flags = (int) ($tick[5] ?? 0);
            $volumeReal = isset($tick[6]) ? (float) $tick[6] : 0.0;

            if ($timeMs <= 0 || $bid <= 0 || $ask <= 0) {
                continue;
            }

            $rowSeq = $seq[$timeMs] ?? 0;
            $seq[$timeMs] = $rowSeq + 1;

            $rows[] = [
                'symbol_id' => $symbolId,
                'time_msc' => $timeMs,
                'seq' => $rowSeq,
                'bid' => number_format($bid, 8, '.', ''),
                'ask' => number_format($ask, 8, '.', ''),
                'last' => number_format($last, 8, '.', ''),
                'volume' => $volume,
                'volume_real' => number_format($volumeReal, 8, '.', ''),
                'flags' => $flags,
            ];
        }

        if ($rows === []) {
            return 0;
        }

        $inserted = 0;

        foreach (array_chunk($rows, 2000) as $chunk) {
            $inserted += DB::table('market_ticks')->insertOrIgnore($chunk);
        }

        return $inserted;
    }
}
