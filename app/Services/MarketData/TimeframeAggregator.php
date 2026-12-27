<?php

namespace App\Services\MarketData;

use App\Enums\BidAskSource;
use App\Models\ChartDataset;
use App\Models\ChartDatasetCandle;
use App\Models\MarketCandle;
use App\Models\Symbol;
use App\Services\MarketData\DTO\CandleData;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Support\MarketData\Timeframe;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Derives higher / custom timeframes deterministically from a stored base timeframe (1m).
 *
 *  - Minutes & hours  : UTC epoch aligned buckets (e.g. 4h starts 00:00, 04:00 ... UTC)
 *  - Days & weeks     : aligned to the symbol's trading-day timezone (e.g. Europe/Athens for XAUUSD)
 *  - Bid & ask OHLC, spread, tick/real volume and trades are aggregated per bucket
 *  - is_final is true only when the bucket is fully covered by final base candles
 *
 * Works for both real market candles (symbols) and synthetic dataset candles (UTC timezone).
 */
class TimeframeAggregator
{
    /**
     * @return Collection<int, CandleData>
     */
    public function aggregate(Symbol $symbol, string|Timeframe $timeframe, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $tf = $timeframe instanceof Timeframe ? $timeframe : Timeframe::parse($timeframe);
        $base = Timeframe::base();
        $this->assertNotSmaller($tf, $base);

        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();

        if ($tf->token === $base->token) {
            $rows = MarketCandle::query()
                ->where('symbol_id', $symbol->id)
                ->where('timeframe', $base->token)
                ->whereBetween('time', [$fromUtc, $toUtc])
                ->orderBy('time')
                ->get();

            return $rows->map(fn (MarketCandle $row) => $this->baseCandle($row, $base))->values();
        }

        $timezone = $this->timezone($symbol);

        if ($this->canUseHourlySource($tf, $fromUtc, $toUtc, $timezone)) {
            $hourly = $this->aggregateFromHourlySource($symbol, $tf, $fromUtc, $toUtc, $timezone, $base);

            if ($hourly !== null) {
                return $hourly;
            }
        }

        [$firstBucket, , $endExclusive] = $this->bounds($fromUtc, $toUtc, $tf, $timezone);

        $rows = $this->chunkedBaseRows(
            $symbol->id,
            $base->token,
            $firstBucket,
            $endExclusive,
        );

        return $this->accumulate($rows, $tf, $timezone, $base);
    }

    /**
     * Whether the stored 1h series can safely stand in for 1m base rows for this target.
     * Minute/hour targets need an exact hour divisor; daily+ targets need local midnight
     * boundaries aligned to UTC hours (whole-hour timezone offsets).
     */
    protected function canUseHourlySource(Timeframe $tf, CarbonImmutable $fromUtc, CarbonImmutable $toUtc, string $timezone): bool
    {
        if ($tf->minutes < 60 || $tf->minutes % 60 !== 0) {
            return false;
        }

        if ($tf->isIntraday()) {
            return true;
        }

        foreach ([$fromUtc, $toUtc] as $moment) {
            if ($moment->setTimezone($timezone)->getOffset() % 3600 !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Fast path for symbols that already have a stored 1h series: use completed stored hourly
     * candles for history and rebuild only the trailing partial hour(s) from 1m rows so the
     * latest values/finality stay exact without loading millions of base rows into PHP memory.
     */
    protected function aggregateFromHourlySource(
        Symbol $symbol,
        Timeframe $tf,
        CarbonImmutable $fromUtc,
        CarbonImmutable $toUtc,
        string $timezone,
        Timeframe $base,
    ): ?Collection {
        [$firstBucket, , $endExclusive] = $this->bounds($fromUtc, $toUtc, $tf, $timezone);

        $latest1m = DB::table('market_candles')
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1m')
            ->where('time', '>=', $firstBucket)
            ->where('time', '<', $endExclusive)
            ->orderByDesc('time')
            ->first(['time', 'is_final']);

        if (! $latest1m) {
            return null;
        }

        $latestTime = CarbonImmutable::parse((string) $latest1m->time, 'UTC');
        $tailStart = $latestTime->startOfHour();

        $storedBase = fn () => DB::table('market_candles')
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1h')
            ->where('time', '>=', $firstBucket)
            ->where('time', '<', $endExclusive);

        $storedMax = (clone $storedBase())->where('time', '<', $tailStart)->max('time');

        if ($storedMax === null) {
            return null;
        }

        $storedMin = (clone $storedBase())->where('time', '<', $tailStart)->min('time');

        if ($storedMin === null) {
            return null;
        }

        $storedMinUtc = CarbonImmutable::parse((string) $storedMin, 'UTC');

        if ($storedMinUtc->greaterThan($firstBucket)) {
            $hasBaseBefore = DB::table('market_candles')
                ->where('symbol_id', $symbol->id)
                ->where('timeframe', '1m')
                ->where('time', '>=', $firstBucket)
                ->where('time', '<', $storedMinUtc)
                ->exists();

            if ($hasBaseBefore) {
                return null;
            }
        }

        $storedMaxUtc = CarbonImmutable::parse((string) $storedMax, 'UTC');
        $afterStored = $storedMaxUtc->addHour();

        if ($afterStored->lessThan($tailStart)) {
            $tailStart = $afterStored;
        }

        if ($endExclusive->getTimestamp() - $tailStart->getTimestamp() > 31 * 86400) {
            return null;
        }

        $storedStart = $storedMinUtc->greaterThan($firstBucket) ? $storedMinUtc : $firstBucket;

        $tailRows = [];

        if ($tailStart->lessThan($endExclusive)) {
            $tailRows = $this->aggregateTailHours($symbol->id, $tailStart, $endExclusive);
        }

        $rows = (function () use ($symbol, $storedStart, $tailStart, $tailRows) {
            if ($storedStart->lessThan($tailStart)) {
                foreach ($this->chunkedBaseRows($symbol->id, '1h', $storedStart, $tailStart) as $row) {
                    yield $row;
                }
            }

            foreach ($tailRows as $row) {
                yield $row;
            }
        })();

        $hourBase = Timeframe::parse('1h');

        return $this->accumulate($rows, $tf, $timezone, $hourBase);
    }

    /**
     * Streaming equivalent of aggregate() for replay cursors: completed stored hours are reused
     * and only the trailing partial hour(s) are rebuilt from base rows strictly before $asOfUtc.
     */
    protected function aggregateAsOfFromHourlySource(
        Symbol $symbol,
        Timeframe $tf,
        CarbonImmutable $fromUtc,
        CarbonImmutable $asOfUtc,
        string $timezone,
    ): ?Collection {
        $firstBucket = $this->bucketStart($fromUtc, $tf, $timezone);
        $asOfHour = $asOfUtc->startOfHour();

        $storedBase = fn () => DB::table('market_candles')
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1h')
            ->where('time', '>=', $firstBucket)
            ->where('time', '<', $asOfHour);

        $storedMax = (clone $storedBase())->max('time');

        if ($storedMax === null) {
            return null;
        }

        $storedMin = (clone $storedBase())->min('time');

        if ($storedMin === null) {
            return null;
        }

        $storedMinUtc = CarbonImmutable::parse((string) $storedMin, 'UTC');

        if ($storedMinUtc->greaterThan($firstBucket)) {
            $hasBaseBefore = DB::table('market_candles')
                ->where('symbol_id', $symbol->id)
                ->where('timeframe', '1m')
                ->where('time', '>=', $firstBucket)
                ->where('time', '<', $storedMinUtc)
                ->exists();

            if ($hasBaseBefore) {
                return null;
            }
        }

        $afterStored = CarbonImmutable::parse((string) $storedMax, 'UTC')->addHour();
        $tailStart = $afterStored->lessThan($asOfHour) ? $afterStored : $asOfHour;

        if ($asOfUtc->getTimestamp() - $tailStart->getTimestamp() > 31 * 86400) {
            return null;
        }

        $tailRows = $tailStart->lessThan($asOfUtc)
            ? $this->aggregateTailHours($symbol->id, $tailStart, $asOfUtc)
            : [];

        $storedStart = $storedMinUtc->greaterThan($firstBucket) ? $storedMinUtc : $firstBucket;

        $rows = (function () use ($symbol, $storedStart, $tailStart, $tailRows) {
            if ($storedStart->lessThan($tailStart)) {
                foreach ($this->chunkedBaseRows($symbol->id, '1h', $storedStart, $tailStart) as $row) {
                    yield $row;
                }
            }

            foreach ($tailRows as $row) {
                yield $row;
            }
        })();

        return $this->accumulate($rows, $tf, $timezone, Timeframe::parse('1h'));
    }

    /**
     * @return array<int, object>
     */
    protected function aggregateTailHours(int $symbolId, CarbonImmutable $fromUtc, CarbonImmutable $toUtc): array
    {
        $buckets = [];

        foreach ($this->chunkedBaseRows($symbolId, '1m', $fromUtc, $toUtc) as $row) {
            $ts = strtotime(substr((string) $row->time, 0, 19).' UTC');

            if ($ts === false) {
                continue;
            }

            $hourTs = intdiv($ts, 3600) * 3600;

            if (! isset($buckets[$hourTs])) {
                $buckets[$hourTs] = [
                    'time' => gmdate('Y-m-d H:i:s', $hourTs),
                    'open' => (float) $row->open,
                    'high' => (float) $row->high,
                    'low' => (float) $row->low,
                    'close' => (float) $row->close,
                    'ask_open' => $row->ask_open !== null ? (float) $row->ask_open : null,
                    'ask_high' => $row->ask_high !== null ? (float) $row->ask_high : null,
                    'ask_low' => $row->ask_low !== null ? (float) $row->ask_low : null,
                    'ask_close' => $row->ask_close !== null ? (float) $row->ask_close : null,
                    'spread_points' => $row->spread_points !== null ? (int) $row->spread_points : null,
                    'spread_price' => $row->spread_price !== null ? (float) $row->spread_price : null,
                    'tick_volume' => null,
                    'real_volume' => null,
                    'trades_count' => null,
                    'exact' => 0,
                    'derived' => 0,
                    'none' => 0,
                    'last_time' => $ts,
                    'is_final' => (bool) $row->is_final,
                    'has_ask' => false,
                ];
            }

            $bucket = &$buckets[$hourTs];
            $bucket['high'] = max($bucket['high'], (float) $row->high);
            $bucket['low'] = min($bucket['low'], (float) $row->low);
            $bucket['close'] = (float) $row->close;

            if ($row->ask_open !== null && $bucket['ask_open'] === null) {
                $bucket['ask_open'] = (float) $row->ask_open;
            }

            if ($row->ask_high !== null) {
                $bucket['ask_high'] = $bucket['ask_high'] === null
                    ? (float) $row->ask_high
                    : max($bucket['ask_high'], (float) $row->ask_high);
            }

            if ($row->ask_low !== null) {
                $bucket['ask_low'] = $bucket['ask_low'] === null
                    ? (float) $row->ask_low
                    : min($bucket['ask_low'], (float) $row->ask_low);
            }

            if ($row->ask_close !== null) {
                $bucket['ask_close'] = (float) $row->ask_close;
            }

            if ($row->ask_open !== null || $row->ask_high !== null || $row->ask_low !== null || $row->ask_close !== null) {
                $bucket['has_ask'] = true;
            }

            if ($row->spread_points !== null) {
                $bucket['spread_points'] = (int) $row->spread_points;
            }

            if ($row->spread_price !== null) {
                $bucket['spread_price'] = (float) $row->spread_price;
            }

            if ($row->tick_volume !== null) {
                $bucket['tick_volume'] = ($bucket['tick_volume'] ?? 0) + (int) $row->tick_volume;
            }

            if ($row->real_volume !== null) {
                $bucket['real_volume'] = ($bucket['real_volume'] ?? 0.0) + (float) $row->real_volume;
            }

            if ($row->trades_count !== null) {
                $bucket['trades_count'] = ($bucket['trades_count'] ?? 0) + (int) $row->trades_count;
            }

            $source = strtolower((string) $row->bid_ask_source);

            if (in_array($source, ['exact', 'derived', 'none'], true)) {
                $bucket[$source]++;
            } else {
                $bucket['none']++;
            }

            $bucket['last_time'] = $ts;
            $bucket['is_final'] = (bool) $row->is_final;
            unset($bucket);
        }

        ksort($buckets);
        $rows = [];

        foreach ($buckets as $hourTs => $bucket) {
            if (! $bucket['has_ask']) {
                $source = 'none';
            } elseif ($bucket['exact'] > 0 && $bucket['derived'] === 0 && $bucket['none'] === 0) {
                $source = 'exact';
            } else {
                $source = 'derived';
            }

            $rows[] = (object) [
                'time' => $bucket['time'],
                'open' => $bucket['open'],
                'high' => $bucket['high'],
                'low' => $bucket['low'],
                'close' => $bucket['close'],
                'ask_open' => $bucket['ask_open'],
                'ask_high' => $bucket['ask_high'],
                'ask_low' => $bucket['ask_low'],
                'ask_close' => $bucket['ask_close'],
                'spread_points' => $bucket['spread_points'],
                'spread_price' => $bucket['spread_price'],
                'tick_volume' => $bucket['tick_volume'],
                'real_volume' => $bucket['real_volume'],
                'trades_count' => $bucket['trades_count'],
                'bid_ask_source' => $source,
                'is_final' => $bucket['is_final'] && ($bucket['last_time'] + 60 >= $hourTs + 3600),
            ];
        }

        return $rows;
    }

    /**
     * Keyset-chunked base row stream: keeps memory bounded even when a fallback aggregation
     * spans millions of 1m rows.
     *
     * @return \Generator<int, object>
     */
    protected function chunkedBaseRows(int $symbolId, string $timeframe, CarbonImmutable $fromUtc, CarbonImmutable $toUtc): \Generator
    {
        $columns = [
            'time', 'open', 'high', 'low', 'close',
            'ask_open', 'ask_high', 'ask_low', 'ask_close',
            'spread_points', 'spread_price',
            'tick_volume', 'real_volume', 'trades_count',
            'bid_ask_source', 'is_final',
        ];
        $lastTime = null;

        while (true) {
            $query = DB::table('market_candles')
                ->where('symbol_id', $symbolId)
                ->where('timeframe', $timeframe)
                ->where('time', '>=', $fromUtc)
                ->where('time', '<', $toUtc);

            if ($lastTime !== null) {
                $query->where('time', '>', $lastTime);
            }

            $chunk = $query->orderBy('time')->limit(2500)->get($columns);

            if ($chunk->isEmpty()) {
                return;
            }

            foreach ($chunk as $row) {
                yield $row;
            }

            $lastTime = $chunk->last()->time;
        }
    }

    /**
     * @return Collection<int, CandleData>
     */
    public function aggregateDataset(ChartDataset $dataset, string|Timeframe $timeframe, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $tf = $timeframe instanceof Timeframe ? $timeframe : Timeframe::parse($timeframe);
        $base = Timeframe::parse($dataset->base_timeframe);
        $this->assertNotSmaller($tf, $base);

        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();

        if ($tf->token === $base->token) {
            $rows = ChartDatasetCandle::query()
                ->where('chart_dataset_id', $dataset->id)
                ->whereBetween('time', [$fromUtc, $toUtc])
                ->orderBy('time')
                ->get();

            return $rows->map(fn (ChartDatasetCandle $row) => $this->baseCandle($row, $base))->values();
        }

        $timezone = 'UTC';
        [$firstBucket, , $endExclusive] = $this->bounds($fromUtc, $toUtc, $tf, $timezone);

        $rows = ChartDatasetCandle::query()
            ->where('chart_dataset_id', $dataset->id)
            ->where('time', '>=', $firstBucket)
            ->where('time', '<', $endExclusive)
            ->orderBy('time')
            ->cursor();

        return $this->accumulate($rows, $tf, $timezone, $base);
    }

    /**
     * Aggregate strictly up to an exclusive replay cursor. Unlike aggregate(), future
     * base candles inside the current bucket are never read, so the last bucket is
     * a true partial/forming candle for replay and backtesting.
     *
     * @return Collection<int, CandleData>
     */
    public function aggregateAsOf(Symbol $symbol, string|Timeframe $timeframe, CarbonInterface $from, CarbonInterface $asOf): Collection
    {
        $tf = $timeframe instanceof Timeframe ? $timeframe : Timeframe::parse($timeframe);
        $base = Timeframe::base();
        $this->assertNotSmaller($tf, $base);

        $fromUtc = CarbonImmutable::instance($from)->utc();
        $asOfUtc = CarbonImmutable::instance($asOf)->utc();

        if ($asOfUtc->lessThanOrEqualTo($fromUtc)) {
            return collect();
        }

        if ($tf->token === $base->token) {
            $rows = MarketCandle::query()
                ->where('symbol_id', $symbol->id)
                ->where('timeframe', $base->token)
                ->where('time', '>=', $fromUtc)
                ->where('time', '<', $asOfUtc)
                ->orderBy('time')
                ->get();

            return $rows->map(fn (MarketCandle $row) => $this->baseCandle($row, $base))->values();
        }

        $timezone = $this->timezone($symbol);

        if ($this->canUseHourlySource($tf, $fromUtc, $asOfUtc, $timezone)) {
            $hourly = $this->aggregateAsOfFromHourlySource($symbol, $tf, $fromUtc, $asOfUtc, $timezone);

            if ($hourly !== null) {
                return $hourly;
            }
        }

        $firstBucket = $this->bucketStart($fromUtc, $tf, $timezone);

        return $this->accumulate(
            $this->chunkedBaseRows($symbol->id, $base->token, $firstBucket, $asOfUtc),
            $tf,
            $timezone,
            $base,
        );
    }

    /**
     * @return Collection<int, CandleData>
     */
    public function aggregateDatasetAsOf(ChartDataset $dataset, string|Timeframe $timeframe, CarbonInterface $from, CarbonInterface $asOf): Collection
    {
        $tf = $timeframe instanceof Timeframe ? $timeframe : Timeframe::parse($timeframe);
        $base = Timeframe::parse($dataset->base_timeframe);
        $this->assertNotSmaller($tf, $base);

        $fromUtc = CarbonImmutable::instance($from)->utc();
        $asOfUtc = CarbonImmutable::instance($asOf)->utc();

        if ($asOfUtc->lessThanOrEqualTo($fromUtc)) {
            return collect();
        }

        if ($tf->token === $base->token) {
            $rows = ChartDatasetCandle::query()
                ->where('chart_dataset_id', $dataset->id)
                ->where('time', '>=', $fromUtc)
                ->where('time', '<', $asOfUtc)
                ->orderBy('time')
                ->get();

            return $rows->map(fn (ChartDatasetCandle $row) => $this->baseCandle($row, $base))->values();
        }

        $timezone = 'UTC';
        $firstBucket = $this->bucketStart($fromUtc, $tf, $timezone);

        $rows = ChartDatasetCandle::query()
            ->where('chart_dataset_id', $dataset->id)
            ->where('time', '>=', $firstBucket)
            ->where('time', '<', $asOfUtc)
            ->orderBy('time')
            ->toBase()
            ->cursor();

        return $this->accumulate($rows, $tf, $timezone, $base);
    }

    /**
     * Start/end of the timeframe bucket containing $at (symbol timezone aware).
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}
     */
    public function bucketWindow(Symbol $symbol, string|Timeframe $timeframe, CarbonInterface $at): array
    {
        $tf = $timeframe instanceof Timeframe ? $timeframe : Timeframe::parse($timeframe);
        $timezone = $this->timezone($symbol);
        $start = $this->bucketStart(CarbonImmutable::instance($at)->utc(), $tf, $timezone);

        return [
            'start' => $start,
            'end' => $this->nextBucketStart($start, $tf, $timezone),
            'timezone' => $timezone,
        ];
    }

    /**
     * @return array{start: CarbonImmutable, end: CarbonImmutable, timezone: string}
     */
    public function datasetBucketWindow(ChartDataset $dataset, string|Timeframe $timeframe, CarbonInterface $at): array
    {
        $tf = $timeframe instanceof Timeframe ? $timeframe : Timeframe::parse($timeframe);
        $start = $this->bucketStart(CarbonImmutable::instance($at)->utc(), $tf, 'UTC');

        return [
            'start' => $start,
            'end' => $this->nextBucketStart($start, $tf, 'UTC'),
            'timezone' => 'UTC',
        ];
    }

    /**
     * Provider-native candles stored under their own timeframe token (e.g. Fyers 1D/1W history).
     *
     * @return Collection<int, CandleData>
     */
    public function native(Symbol $symbol, string|Timeframe $timeframe, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $tf = $timeframe instanceof Timeframe ? $timeframe : Timeframe::parse($timeframe);
        $fromUtc = CarbonImmutable::instance($from)->utc();
        $toUtc = CarbonImmutable::instance($to)->utc();

        return MarketCandle::query()
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', $tf->token)
            ->whereBetween('time', [$fromUtc, $toUtc])
            ->orderBy('time')
            ->get()
            ->map(fn (MarketCandle $row) => $this->baseCandle($row, $tf))
            ->values();
    }

    public function bucketStart(CarbonInterface $time, Timeframe $tf, string $timezone): CarbonImmutable
    {
        $utc = CarbonImmutable::instance($time)->utc();

        if ($tf->unit === 'M' || $tf->unit === 'Y') {
            return $this->calendarBucketStart($utc, $tf, $timezone);
        }

        if ($tf->isIntraday()) {
            $epochMinutes = intdiv($utc->getTimestamp(), 60);
            $bucketMinutes = intdiv($epochMinutes, $tf->minutes) * $tf->minutes;

            return CarbonImmutable::createFromTimestampUTC($bucketMinutes * 60);
        }

        if ($timezone === 'UTC') {
            // Cheap epoch arithmetic for UTC instruments (Exness) — avoids per-row Carbon parsing.
            $size = $tf->unit === 'w' ? max(1, intdiv($tf->minutes, 10080)) : max(1, intdiv($tf->minutes, 1440));

            if ($tf->unit === 'w') {
                $week = intdiv(intdiv($utc->getTimestamp() - 345600, 86400), 7); // 1970-01-05 was a Monday

                return CarbonImmutable::createFromTimestampUTC(345600 + intdiv($week, $size) * $size * 604800);
            }

            return CarbonImmutable::createFromTimestampUTC(intdiv(intdiv($utc->getTimestamp(), 86400), $size) * $size * 86400);
        }

        if ($tf->unit === 'w') {
            $localDate = CarbonImmutable::parse($utc->setTimezone($timezone)->format('Y-m-d'), 'UTC');
            $monday = $localDate->startOfWeek(Carbon::MONDAY);
            $anchor = CarbonImmutable::parse('1970-01-05', 'UTC'); // a Monday
            $weeks = intdiv($monday->getTimestamp() - $anchor->getTimestamp(), 604800);
            $size = max(1, intdiv($tf->minutes, 10080));
            $bucketMonday = $anchor->addWeeks(intdiv($weeks, $size) * $size);

            return CarbonImmutable::parse($bucketMonday->format('Y-m-d').' 00:00:00', $timezone)->utc();
        }

        $dayNumber = intdiv(
            CarbonImmutable::parse($utc->setTimezone($timezone)->format('Y-m-d'), 'UTC')->getTimestamp(),
            86400
        );
        $size = max(1, intdiv($tf->minutes, 1440));
        $bucketDay = intdiv($dayNumber, $size) * $size;
        $bucketDate = CarbonImmutable::createFromTimestampUTC($bucketDay * 86400)->format('Y-m-d');

        return CarbonImmutable::parse($bucketDate.' 00:00:00', $timezone)->utc();
    }

    public function nextBucketStart(CarbonImmutable $bucketStart, Timeframe $tf, string $timezone): CarbonImmutable
    {
        if ($tf->isIntraday()) {
            return $bucketStart->addMinutes($tf->minutes);
        }

        $local = $bucketStart->setTimezone($timezone);

        if ($tf->unit === 'M') {
            return $local->startOfMonth()->addMonths($tf->amount)->utc();
        }

        if ($tf->unit === 'Y') {
            return $local->startOfYear()->addYears($tf->amount)->utc();
        }

        if ($tf->unit === 'w') {
            return $local->addWeeks(max(1, intdiv($tf->minutes, 10080)))->setTime(0, 0)->utc();
        }

        return $local->addDays(max(1, intdiv($tf->minutes, 1440)))->setTime(0, 0)->utc();
    }

    protected function calendarBucketStart(CarbonImmutable $utc, Timeframe $tf, string $timezone): CarbonImmutable
    {
        $local = $utc->setTimezone($timezone);

        if ($tf->unit === 'M') {
            $months = ($local->year - 1970) * 12 + ($local->month - 1);
            $bucket = intdiv($months, $tf->amount) * $tf->amount;
            $year = 1970 + intdiv($bucket, 12);
            $month = ((($bucket % 12) + 12) % 12) + 1;

            return CarbonImmutable::create($year, $month, 1, 0, 0, 0, $timezone)->utc();
        }

        $years = $local->year - 1970;
        $bucketYear = 1970 + intdiv($years, $tf->amount) * $tf->amount;

        return CarbonImmutable::create($bucketYear, 1, 1, 0, 0, 0, $timezone)->utc();
    }

    protected function assertNotSmaller(Timeframe $tf, Timeframe $base): void
    {
        if ($tf->minutes < $base->minutes) {
            throw new UnsupportedTimeframeException("Timeframe [{$tf->token}] is smaller than the base timeframe [{$base->token}].");
        }
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    protected function bounds(CarbonImmutable $fromUtc, CarbonImmutable $toUtc, Timeframe $tf, string $timezone): array
    {
        $firstBucket = $this->bucketStart($fromUtc, $tf, $timezone);
        $lastBucket = $this->bucketStart($toUtc, $tf, $timezone);
        $endExclusive = $this->nextBucketStart($lastBucket, $tf, $timezone);

        return [$firstBucket, $lastBucket, $endExclusive];
    }

    /**
     * @param  iterable<int, MarketCandle|ChartDatasetCandle|object>  $rows  ordered by time ascending
     * @return Collection<int, CandleData>
     */
    protected function accumulate(iterable $rows, Timeframe $tf, string $timezone, Timeframe $base): Collection
    {
        $buckets = [];

        foreach ($rows as $row) {
            $time = $row->time instanceof DateTimeInterface
                ? CarbonImmutable::instance($row->time)->utc()
                : CarbonImmutable::parse((string) $row->time, 'UTC');
            $start = $this->bucketStart($time, $tf, $timezone);
            $key = $start->format('Y-m-d H:i:s');

            if (! isset($buckets[$key])) {
                $buckets[$key] = $this->newBucket($start, $row);
            }

            $this->addToBucket($buckets[$key], $row, $time);
        }

        ksort($buckets);

        return collect($buckets)
            ->map(function (array $bucket) use ($tf, $timezone, $base) {
                $end = $this->nextBucketStart($bucket['start'], $tf, $timezone);
                $covered = $bucket['last_time']->addMinutes($base->minutes)->greaterThanOrEqualTo($end);

                return new CandleData(
                    time: $bucket['start'],
                    open: $bucket['open'],
                    high: $bucket['high'],
                    low: $bucket['low'],
                    close: $bucket['close'],
                    askOpen: $bucket['ask_open'],
                    askHigh: $bucket['ask_high'],
                    askLow: $bucket['ask_low'],
                    askClose: $bucket['ask_close'],
                    spreadPoints: $bucket['spread_points'],
                    spreadPrice: $bucket['spread_price'],
                    tickVolume: $bucket['tick_volume'],
                    realVolume: $bucket['real_volume'],
                    tradesCount: $bucket['trades_count'],
                    bidAskSource: $this->resolveAskSource($bucket),
                    isFinal: $bucket['last_final'] && $covered,
                    extra: ['base_timeframe' => $base->token, 'base_candles' => $bucket['count']],
                );
            })
            ->values();
    }

    public function timezoneFor(Symbol $symbol): string
    {
        return $this->timezone($symbol);
    }

    protected function timezone(Symbol $symbol): string
    {
        $symbol->loadMissing('source');
        $config = $symbol->source?->config ?? [];

        $candidates = [
            $symbol->trading_sessions['timezone'] ?? null,
            $config['server_timezone'] ?? null,
            $config['timezone'] ?? null,
        ];

        $known = DateTimeZone::listIdentifiers();

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && in_array($candidate, $known, true)) {
                return $candidate;
            }
        }

        return 'UTC';
    }

    protected function baseCandle(MarketCandle|ChartDatasetCandle $row, Timeframe $base): CandleData
    {
        return new CandleData(
            time: CarbonImmutable::instance($row->time)->utc(),
            open: (float) $row->open,
            high: (float) $row->high,
            low: (float) $row->low,
            close: (float) $row->close,
            askOpen: $row->ask_open !== null ? (float) $row->ask_open : null,
            askHigh: $row->ask_high !== null ? (float) $row->ask_high : null,
            askLow: $row->ask_low !== null ? (float) $row->ask_low : null,
            askClose: $row->ask_close !== null ? (float) $row->ask_close : null,
            spreadPoints: $row->spread_points !== null ? (int) $row->spread_points : null,
            spreadPrice: $row->spread_price !== null ? (float) $row->spread_price : null,
            tickVolume: $row->tick_volume !== null ? (int) $row->tick_volume : null,
            realVolume: $row->real_volume !== null ? (float) $row->real_volume : null,
            tradesCount: $row->trades_count !== null ? (int) $row->trades_count : null,
            bidAskSource: $row->bid_ask_source,
            isFinal: (bool) $row->is_final,
            extra: ['base_timeframe' => $base->token, 'base_candles' => 1],
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function newBucket(CarbonImmutable $start, object $row): array
    {
        return [
            'start' => $start,
            'count' => 0,
            'open' => (float) $row->open,
            'high' => (float) $row->high,
            'low' => (float) $row->low,
            'close' => (float) $row->close,
            'ask_open' => null,
            'ask_high' => null,
            'ask_low' => null,
            'ask_close' => null,
            'spread_points' => null,
            'spread_price' => null,
            'tick_volume' => null,
            'real_volume' => null,
            'trades_count' => null,
            'exact_count' => 0,
            'derived_count' => 0,
            'none_count' => 0,
            'last_time' => $start,
            'last_final' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $bucket
     */
    protected function addToBucket(array &$bucket, object $row, CarbonImmutable $time): void
    {
        $bucket['high'] = max($bucket['high'], (float) $row->high);
        $bucket['low'] = min($bucket['low'], (float) $row->low);
        $bucket['close'] = (float) $row->close;

        if ($row->ask_open !== null && $bucket['ask_open'] === null) {
            $bucket['ask_open'] = (float) $row->ask_open;
        }

        if ($row->ask_high !== null) {
            $bucket['ask_high'] = $bucket['ask_high'] === null
                ? (float) $row->ask_high
                : max($bucket['ask_high'], (float) $row->ask_high);
        }

        if ($row->ask_low !== null) {
            $bucket['ask_low'] = $bucket['ask_low'] === null
                ? (float) $row->ask_low
                : min($bucket['ask_low'], (float) $row->ask_low);
        }

        if ($row->ask_close !== null) {
            $bucket['ask_close'] = (float) $row->ask_close;
        }

        if ($row->spread_points !== null) {
            $bucket['spread_points'] = (int) $row->spread_points;
        }

        if ($row->spread_price !== null) {
            $bucket['spread_price'] = (float) $row->spread_price;
        }

        if ($row->tick_volume !== null) {
            $bucket['tick_volume'] = ($bucket['tick_volume'] ?? 0) + (int) $row->tick_volume;
        }

        if ($row->real_volume !== null) {
            $bucket['real_volume'] = ($bucket['real_volume'] ?? 0.0) + (float) $row->real_volume;
        }

        if ($row->trades_count !== null) {
            $bucket['trades_count'] = ($bucket['trades_count'] ?? 0) + (int) $row->trades_count;
        }

        $source = $row->bid_ask_source instanceof BidAskSource ? $row->bid_ask_source : BidAskSource::from((string) $row->bid_ask_source);

        match ($source) {
            BidAskSource::Exact => $bucket['exact_count']++,
            BidAskSource::Derived => $bucket['derived_count']++,
            BidAskSource::None => $bucket['none_count']++,
        };

        $bucket['count']++;
        $bucket['last_time'] = $time;
        $bucket['last_final'] = (bool) $row->is_final;
    }

    /**
     * @param  array<string, mixed>  $bucket
     */
    protected function resolveAskSource(array $bucket): BidAskSource
    {
        $hasAsk = $bucket['ask_open'] !== null
            || $bucket['ask_high'] !== null
            || $bucket['ask_low'] !== null
            || $bucket['ask_close'] !== null;

        if (! $hasAsk) {
            return BidAskSource::None;
        }

        if ($bucket['exact_count'] > 0 && $bucket['derived_count'] === 0 && $bucket['none_count'] === 0) {
            return BidAskSource::Exact;
        }

        return BidAskSource::Derived;
    }
}
