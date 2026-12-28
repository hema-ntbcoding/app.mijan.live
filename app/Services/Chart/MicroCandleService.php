<?php

namespace App\Services\Chart;

use App\Models\Symbol;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Builds non-time candle series (tick bars and range bars) directly from raw broker ticks.
 *
 * Bars are anchored per UTC day so boundaries stay deterministic across pagination, lazy history
 * and live polling. Only the newest `limit` bars per day are retained in memory; the day is
 * streamed in chunks straight from the clustered market_ticks primary key.
 */
class MicroCandleService
{
    private const DAY_MS = 86_400_000;

    private const CHUNK_SIZE = 20000;

    private const LIVE_KEEP = 120;

    /**
     * Per-request memo of full-day micro bars used by replay/availability lookups.
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $dayCache = [];

    /**
     * @return array{candles: array<int, array<string, mixed>>, has_more: bool, has_more_newer: bool, candle_size: int|float}
     */
    public function candles(
        Symbol $symbol,
        string $type,
        int|float|string|null $size,
        int $limit = 300,
        ?int $beforeSec = null,
        ?int $afterSec = null,
    ): array {
        $type = strtolower(trim($type));

        if (! in_array($type, ['ticks', 'range'], true)) {
            throw new InvalidArgumentException("Unsupported candle type [{$type}].");
        }

        if ($beforeSec !== null && $afterSec !== null) {
            throw new InvalidArgumentException('Use either "before" or "after", not both.');
        }

        $config = (array) config('market.candle_types', []);
        $latestMs = DB::table('market_ticks')->where('symbol_id', $symbol->id)->max('time_msc');

        if ($latestMs === null) {
            throw new InvalidArgumentException('Ticks/Range candles are only available for symbols with imported raw ticks.');
        }

        $minMs = DB::table('market_ticks')->where('symbol_id', $symbol->id)->min('time_msc');

        if ($minMs === null) {
            throw new InvalidArgumentException('Ticks/Range candles are only available for symbols with imported raw ticks.');
        }

        $size = $this->normalizeSize($symbol, $type, $size, $config);
        $limit = max(1, min($limit, (int) config('market.candles.max_limit', 1500)));
        $latestDay = $this->dayStart((int) $latestMs);
        $minDay = $this->dayStart((int) $minMs);

        $bars = [];
        $hasMore = false;
        $hasMoreNewer = false;

        if ($afterSec !== null) {
            $day = max($minDay, $this->dayStart($afterSec * 1000));

            while ($day <= $latestDay && count($bars) < $limit) {
                $dayBars = $this->buildDayBars(
                    $symbol->id,
                    $day,
                    $type,
                    $size,
                    $day === $latestDay,
                    $limit,
                    true,
                    null,
                    $afterSec,
                );

                if ($dayBars !== []) {
                    $bars = array_merge($bars, $dayBars);
                }

                $day += self::DAY_MS;
            }

            if (count($bars) > $limit) {
                $bars = array_slice($bars, 0, $limit);
            }

            if ($bars !== []) {
                $hasMoreNewer = $this->tickExistsAfter($symbol->id, (int) $bars[count($bars) - 1]['_end_msc']);
            }
        } elseif ($beforeSec !== null) {
            $day = min($latestDay, max($minDay, $this->dayStart($beforeSec * 1000)));

            while ($day >= $minDay && count($bars) < $limit) {
                $dayBars = $this->buildDayBars(
                    $symbol->id,
                    $day,
                    $type,
                    $size,
                    $day === $latestDay,
                    $limit,
                    false,
                    $beforeSec,
                    null,
                );

                if ($dayBars !== []) {
                    $bars = array_merge($dayBars, $bars);
                }

                if (count($bars) > $limit) {
                    $bars = array_slice($bars, -$limit);
                }

                $day -= self::DAY_MS;
            }

            if ($bars !== []) {
                $hasMore = $this->tickExistsBefore($symbol->id, (int) $bars[0]['_start_msc']);
            }
        } else {
            $day = $latestDay;

            while ($day >= $minDay && count($bars) < $limit) {
                $dayBars = $this->buildDayBars(
                    $symbol->id,
                    $day,
                    $type,
                    $size,
                    $day === $latestDay,
                    $limit,
                    false,
                );

                if ($dayBars !== []) {
                    $bars = array_merge($dayBars, $bars);
                }

                if (count($bars) > $limit) {
                    $bars = array_slice($bars, -$limit);
                }

                $day -= self::DAY_MS;
            }

            if ($bars !== []) {
                $hasMore = $this->tickExistsBefore($symbol->id, (int) $bars[0]['_start_msc']);
            }
        }

        $candles = [];

        foreach ($bars as $bar) {
            unset($bar['_start_msc'], $bar['_end_msc']);
            $candles[] = $bar;
        }

        return [
            'candles' => $candles,
            'has_more' => $hasMore,
            'has_more_newer' => $hasMoreNewer,
            'candle_size' => $size,
        ];
    }

    /**
     * Low-latency live tail for tick/range bars.
     *
     * A full UTC-day rebuild is only done when the per-config state is cold. Every following call
     * reads the cached processor state under a lock and applies just the new ticks since the last
     * cursor (PK range scan), so polling stays cheap and bars stay tick-exact.
     *
     * @return array{candles: array<int, array<string, mixed>>, has_more: bool, has_more_newer: bool, candle_size: int|float}
     */
    public function liveCandles(
        Symbol $symbol,
        string $type,
        int|float|string|null $size,
        int $limit = 50,
    ): array {
        $type = strtolower(trim($type));

        if (! in_array($type, ['ticks', 'range'], true)) {
            throw new InvalidArgumentException("Unsupported candle type [{$type}].");
        }

        $config = (array) config('market.candle_types', []);
        $latestMs = DB::table('market_ticks')->where('symbol_id', $symbol->id)->max('time_msc');

        if ($latestMs === null) {
            throw new InvalidArgumentException('Ticks/Range candles are only available for symbols with imported raw ticks.');
        }

        $size = $this->normalizeSize($symbol, $type, $size, $config);
        $limit = max(1, min($limit, self::LIVE_KEEP));
        $dayStartMs = $this->dayStart((int) $latestMs);
        $cacheKey = 'micro_live_v1:'.$symbol->id.'|'.$type.'|'.number_format((float) $size, 8, '.', '').'|'.$dayStartMs;

        try {
            return Cache::lock($cacheKey.':lock', 10)->block(5, function () use ($symbol, $type, $size, $limit, $dayStartMs, $cacheKey): array {
                $state = Cache::get($cacheKey);

                if (! is_array($state)
                    || ($state['v'] ?? null) !== 1
                    || ($state['day_start_msc'] ?? null) !== $dayStartMs
                    || ($state['type'] ?? null) !== $type) {
                    $state = $this->newLiveState($dayStartMs, $type);
                }

                $beforeCursor = [$state['cursor_msc'], $state['cursor_seq']];
                $state = $this->advanceLiveState($symbol->id, $state, $type, $size, $dayStartMs);

                if ([$state['cursor_msc'], $state['cursor_seq']] !== $beforeCursor) {
                    Cache::put($cacheKey, $state, now()->addHours(24));
                }

                $bars = $this->liveSnapshot($state, $limit);
                $hasMore = $bars !== [] && $this->tickExistsBefore($symbol->id, (int) $bars[0]['open_msc']);

                return [
                    'candles' => $bars,
                    'has_more' => $hasMore,
                    'has_more_newer' => false,
                    'candle_size' => $size,
                ];
            });
        } catch (LockTimeoutException) {
            $bars = $this->buildDayBars($symbol->id, $dayStartMs, $type, $size, true, $limit, false);

            foreach ($bars as &$bar) {
                unset($bar['_start_msc'], $bar['_end_msc']);
            }
            unset($bar);

            return [
                'candles' => $bars,
                'has_more' => $bars !== [] && $this->tickExistsBefore($symbol->id, (int) $bars[0]['open_msc']),
                'has_more_newer' => false,
                'candle_size' => $size,
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function newLiveState(int $dayStartMs, string $type): array
    {
        $empty = [
            'open' => 0.0,
            'high' => 0.0,
            'low' => 0.0,
            'close' => 0.0,
            'volume' => 0,
            'start_msc' => 0,
            'end_msc' => 0,
        ];

        if ($type === 'range') {
            $empty = ['active' => false] + $empty;
        }

        return [
            'v' => 1,
            'day_start_msc' => $dayStartMs,
            'type' => $type,
            'cursor_msc' => null,
            'cursor_seq' => null,
            'last_time' => null,
            'bars' => [],
            'state' => $empty,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function advanceLiveState(int $symbolId, array $state, string $type, int|float $size, int $dayStartMs): array
    {
        while (true) {
            $query = DB::table('market_ticks')
                ->where('symbol_id', $symbolId)
                ->where('time_msc', '>=', $dayStartMs)
                ->where('time_msc', '<', $dayStartMs + self::DAY_MS);

            if ($state['cursor_msc'] !== null) {
                $cursorMs = (int) $state['cursor_msc'];
                $cursorSeq = (int) $state['cursor_seq'];

                $query->where(function ($where) use ($cursorMs, $cursorSeq): void {
                    $where->where('time_msc', '>', $cursorMs)
                        ->orWhere(function ($same) use ($cursorMs, $cursorSeq): void {
                            $same->where('time_msc', $cursorMs)->where('seq', '>', $cursorSeq);
                        });
                });
            }

            $rows = $query->orderBy('time_msc')
                ->orderBy('seq')
                ->limit(self::CHUNK_SIZE)
                ->get(['time_msc', 'seq', 'bid']);

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                $price = (float) $row->bid;
                $ts = (int) $row->time_msc;

                if ($type === 'range') {
                    $this->applyLiveRangeTick($state, $price, $ts, (float) $size);
                } else {
                    $this->applyLiveTickBarTick($state, $price, $ts, (int) $size);
                }
            }

            $last = $rows->last();
            $state['cursor_msc'] = (int) $last->time_msc;
            $state['cursor_seq'] = (int) $last->seq;

            if ($rows->count() < self::CHUNK_SIZE) {
                break;
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function applyLiveTickBarTick(array &$state, float $price, int $ts, int $size): void
    {
        $bar = &$state['state'];

        if ($bar['volume'] === 0) {
            $bar['open'] = $price;
            $bar['high'] = $price;
            $bar['low'] = $price;
            $bar['close'] = $price;
            $bar['start_msc'] = $ts;
            $bar['end_msc'] = $ts;
            $bar['volume'] = 1;
        } else {
            $bar['high'] = max($bar['high'], $price);
            $bar['low'] = min($bar['low'], $price);
            $bar['close'] = $price;
            $bar['end_msc'] = $ts;
            $bar['volume']++;
        }

        if ($bar['volume'] < $size) {
            return;
        }

        $sec = intdiv((int) $bar['start_msc'], 1000);

        if ($state['last_time'] !== null && $sec <= $state['last_time']) {
            $sec = $state['last_time'] + 1;
        }

        $state['last_time'] = $sec;
        $state['bars'][] = [
            'time' => $sec,
            'open' => $bar['open'],
            'high' => $bar['high'],
            'low' => $bar['low'],
            'close' => $bar['close'],
            'volume' => $bar['volume'],
            'is_final' => true,
            'open_msc' => $bar['start_msc'],
            'close_msc' => $bar['end_msc'],
        ];

        if (count($state['bars']) > self::LIVE_KEEP) {
            array_shift($state['bars']);
        }

        $bar['volume'] = 0;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function applyLiveRangeTick(array &$state, float $price, int $ts, float $rangeSize): void
    {
        $rangeSize = max(1e-9, $rangeSize);
        $epsilon = 1e-9;
        $bar = &$state['state'];

        if (! $bar['active']) {
            $bar = [
                'active' => true,
                'open' => $price,
                'high' => $price,
                'low' => $price,
                'close' => $price,
                'volume' => 1,
                'start_msc' => $ts,
                'end_msc' => $ts,
            ];

            return;
        }

        $carry = false;
        $guard = 0;

        while ($guard++ < 1000) {
            $previous = $bar['close'];

            if (abs($price - $previous) < 1e-12) {
                $bar['high'] = max($bar['high'], $price);
                $bar['low'] = min($bar['low'], $price);
                $bar['close'] = $price;
                $bar['end_msc'] = $ts;

                if (! $carry) {
                    $bar['volume']++;
                }

                break;
            }

            if ($price > $previous) {
                $newHigh = max($bar['high'], $price);

                if ($newHigh - $bar['low'] < $rangeSize - $epsilon) {
                    $bar['high'] = $newHigh;
                    $bar['close'] = $price;
                    $bar['end_msc'] = $ts;

                    if (! $carry) {
                        $bar['volume']++;
                    }

                    break;
                }

                $boundary = round($bar['low'] + $rangeSize, 8);
                $bar['high'] = $boundary;
                $bar['close'] = $boundary;
                $bar['end_msc'] = $ts;
                $this->acceptLiveRangeBar($state, $bar);

                $bar = [
                    'active' => true,
                    'open' => $boundary,
                    'high' => $boundary,
                    'low' => $boundary,
                    'close' => $boundary,
                    'volume' => 1,
                    'start_msc' => $ts,
                    'end_msc' => $ts,
                ];
                $carry = true;

                if (abs($price - $boundary) < 1e-12) {
                    break;
                }

                continue;
            }

            $newLow = min($bar['low'], $price);

            if ($rangeSize - $epsilon > $bar['high'] - $newLow) {
                $bar['low'] = $newLow;
                $bar['close'] = $price;
                $bar['end_msc'] = $ts;

                if (! $carry) {
                    $bar['volume']++;
                }

                break;
            }

            $boundary = round($bar['high'] - $rangeSize, 8);
            $bar['low'] = $boundary;
            $bar['close'] = $boundary;
            $bar['end_msc'] = $ts;
            $this->acceptLiveRangeBar($state, $bar);

            $bar = [
                'active' => true,
                'open' => $boundary,
                'high' => $boundary,
                'low' => $boundary,
                'close' => $boundary,
                'volume' => 1,
                'start_msc' => $ts,
                'end_msc' => $ts,
            ];
            $carry = true;

            if (abs($price - $boundary) < 1e-12) {
                break;
            }

            continue;
        }
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $bar
     */
    protected function acceptLiveRangeBar(array &$state, array $bar): void
    {
        $sec = intdiv((int) $bar['start_msc'], 1000);

        if ($state['last_time'] !== null && $sec <= $state['last_time']) {
            $sec = $state['last_time'] + 1;
        }

        $state['last_time'] = $sec;
        $state['bars'][] = [
            'open' => $bar['open'],
            'high' => $bar['high'],
            'low' => $bar['low'],
            'close' => $bar['close'],
            'volume' => $bar['volume'],
            'is_final' => true,
            'open_msc' => $bar['start_msc'],
            'close_msc' => $bar['end_msc'],
            'time' => $sec,
        ];

        if (count($state['bars']) > self::LIVE_KEEP) {
            array_shift($state['bars']);
        }
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<int, array<string, mixed>>
     */
    protected function liveSnapshot(array $state, int $limit): array
    {
        $bars = $state['bars'];
        $bar = $state['state'];
        $hasPartial = $state['type'] === 'range'
            ? ($bar['active'] && $bar['volume'] > 0)
            : $bar['volume'] > 0;

        if ($hasPartial) {
            $sec = intdiv((int) $bar['start_msc'], 1000);

            if ($state['last_time'] !== null && $sec <= $state['last_time']) {
                $sec = $state['last_time'] + 1;
            }

            $partial = $state['type'] === 'range'
                ? [
                    'open' => $bar['open'],
                    'high' => $bar['high'],
                    'low' => $bar['low'],
                    'close' => $bar['close'],
                    'volume' => $bar['volume'],
                    'is_final' => false,
                    'open_msc' => $bar['start_msc'],
                    'close_msc' => $bar['end_msc'],
                    'time' => $sec,
                ]
                : [
                    'time' => $sec,
                    'open' => $bar['open'],
                    'high' => $bar['high'],
                    'low' => $bar['low'],
                    'close' => $bar['close'],
                    'volume' => $bar['volume'],
                    'is_final' => false,
                    'open_msc' => $bar['start_msc'],
                    'close_msc' => $bar['end_msc'],
                ];

            $bars[] = $partial;
        }

        if (count($bars) > $limit) {
            $bars = array_slice($bars, -$limit);
        }

        return array_values($bars);
    }

    /**
     * @return array{min_ms: int, max_ms: int}
     */
    public function replayBounds(Symbol $symbol): array
    {
        $row = DB::table('market_ticks')
            ->where('symbol_id', $symbol->id)
            ->selectRaw('MIN(time_msc) as min_ms, MAX(time_msc) as max_ms')
            ->first();

        if (! $row || $row->min_ms === null || $row->max_ms === null) {
            throw new InvalidArgumentException('Ticks/Range replay is only available for symbols with imported raw ticks.');
        }

        return ['min_ms' => (int) $row->min_ms, 'max_ms' => (int) $row->max_ms];
    }

    /**
     * @return array<string, mixed>
     */
    public function replayAvailability(Symbol $symbol, int $atMs): array
    {
        $bounds = $this->replayBounds($symbol);
        $minMs = $bounds['min_ms'];
        $maxMs = $bounds['max_ms'];
        $inBounds = $atMs >= $minMs && $atMs <= $maxMs;
        $exact = DB::table('market_ticks')
            ->where('symbol_id', $symbol->id)
            ->where('time_msc', $atMs)
            ->exists();

        $before = DB::table('market_ticks')
            ->where('symbol_id', $symbol->id)
            ->where('time_msc', '<', $atMs)
            ->orderByDesc('time_msc')
            ->orderByDesc('seq')
            ->value('time_msc');
        $after = DB::table('market_ticks')
            ->where('symbol_id', $symbol->id)
            ->where('time_msc', '>', $atMs)
            ->orderBy('time_msc')
            ->orderBy('seq')
            ->value('time_msc');

        $beforeMs = $before !== null ? (int) $before : null;
        $afterMs = $after !== null ? (int) $after : null;
        $tolerance = max(100, (int) config('market.candle_types.replay_tick_tolerance_ms', 2000));
        $available = $exact
            || ($beforeMs !== null && ($atMs - $beforeMs) <= $tolerance)
            || ($afterMs !== null && ($afterMs - $atMs) <= $tolerance);

        return [
            'min_ms' => $minMs,
            'max_ms' => $maxMs,
            'in_bounds' => $inBounds,
            'available' => $available && $inBounds,
            'nearest_before_ms' => $beforeMs,
            'nearest_after_ms' => $afterMs,
            'tolerance_ms' => $tolerance,
        ];
    }

    /**
     * Bar-close replay for tick/range candles up to the selected millisecond cursor.
     * Only completed micro bars (close_msc <= as_of_ms) are revealed.
     *
     * @return array<string, mixed>
     */
    public function replayCandles(
        Symbol $symbol,
        string $type,
        int|float|string|null $size,
        int $asOfMs,
        int $limit = 300,
        ?int $beforeMs = null,
    ): array {
        $type = strtolower(trim($type));

        if (! in_array($type, ['ticks', 'range'], true)) {
            throw new InvalidArgumentException("Unsupported replay candle type [{$type}].");
        }

        $config = (array) config('market.candle_types', []);
        $size = $this->normalizeSize($symbol, $type, $size, $config);
        $limit = max(1, min($limit, (int) config('market.candles.max_limit', 1500)));
        $bounds = $this->replayBounds($symbol);
        $minMs = $bounds['min_ms'];
        $maxMs = $bounds['max_ms'];

        if ($asOfMs < $minMs || $asOfMs > $maxMs) {
            throw new InvalidArgumentException('Replay time is outside the available tick history range.');
        }

        $latestDay = $this->dayStart($maxMs);
        $minDay = $this->dayStart($minMs);
        $cutoffMs = $beforeMs !== null ? min($beforeMs, $asOfMs) : $asOfMs;
        $bars = [];
        $day = $this->dayStart($cutoffMs);

        while ($day >= $minDay && count($bars) < $limit) {
            $dayBars = $this->fullDayBars($symbol->id, $day, $type, $size);

            if ($dayBars !== []) {
                $eligible = [];

                foreach ($dayBars as $bar) {
                    if ((int) $bar['close_msc'] <= $cutoffMs) {
                        $eligible[] = $bar;
                    }
                }

                if ($eligible !== []) {
                    if (count($eligible) > $limit) {
                        $eligible = array_slice($eligible, -$limit);
                    }

                    $bars = array_merge($eligible, $bars);

                    if (count($bars) > $limit) {
                        $bars = array_slice($bars, -$limit);
                    }
                }
            }

            $day -= self::DAY_MS;
        }

        $hasMore = $bars !== [] && $this->tickExistsBefore($symbol->id, (int) $bars[0]['open_msc']);
        $nextTimeMs = null;

        if ($beforeMs === null) {
            for ($cursorDay = $this->dayStart($asOfMs); $cursorDay <= $latestDay && $nextTimeMs === null; $cursorDay += self::DAY_MS) {
                $dayBars = $this->fullDayBars($symbol->id, $cursorDay, $type, $size);

                foreach ($dayBars as $bar) {
                    if ((int) $bar['close_msc'] > $asOfMs) {
                        $nextTimeMs = (int) $bar['close_msc'];

                        break;
                    }
                }
            }
        }

        $candles = [];

        foreach ($bars as $bar) {
            unset($bar['_start_msc'], $bar['_end_msc']);
            $candles[] = $bar;
        }

        return [
            'candles' => $candles,
            'has_more' => $hasMore,
            'next_time_ms' => $nextTimeMs,
            'candle_size' => $size,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function fullDayBars(int $symbolId, int $dayStartMs, string $type, int|float $size): array
    {
        $key = $symbolId.'|'.$type.'|'.number_format((float) $size, 8, '.', '').'|'.$dayStartMs;

        if (isset($this->dayCache[$key])) {
            return $this->dayCache[$key];
        }

        $cacheKey = 'micro_day_v3:'.$key;
        $bars = Cache::get($cacheKey);

        if (! is_array($bars)) {
            $bars = $this->buildDayBars($symbolId, $dayStartMs, $type, $size, true, PHP_INT_MAX, true);

            if (count($bars) <= 15000) {
                Cache::put($cacheKey, $bars, 300);
            }
        }

        return $this->dayCache[$key] = $bars;
    }

    public function defaultRangeSize(Symbol $symbol): float
    {
        $digits = max(0, (int) $symbol->digits);
        $point = (float) $symbol->point > 0 ? (float) $symbol->point : pow(10, -$digits);
        $price = $this->referencePrice($symbol);

        if (! ($price > 0)) {
            $price = $point * pow(10, max(1, $digits));
        }

        $factor = (float) config('market.candle_types.range.price_factor', 0.00025);
        $raw = max($point * 10, abs($price) * max(0.000001, $factor));
        $exponent = (int) floor(log10($raw));
        $scale = pow(10, $exponent);
        $fraction = $raw / $scale;
        $best = 1.0;

        foreach ([1.0, 2.0, 2.5, 5.0, 10.0] as $step) {
            if (abs($step - $fraction) < abs($best - $fraction)) {
                $best = $step;
            }
        }

        return $this->roundRange(max($point * 10, $best * $scale), $digits);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function normalizeSize(Symbol $symbol, string $type, mixed $size, array $config): int|float
    {
        if ($type === 'ticks') {
            $cfg = (array) ($config['ticks'] ?? []);
            $raw = ($size === null || $size === '') ? (int) ($cfg['default'] ?? 100) : $size;

            if (! is_numeric($raw) || (float) $raw !== floor((float) $raw)) {
                throw new InvalidArgumentException('Ticks per candle must be a whole number.');
            }

            $value = (int) $raw;
            $min = max(1, (int) ($cfg['min'] ?? 5));
            $max = max($min, (int) ($cfg['max'] ?? 5000));

            if ($value < $min || $value > $max) {
                throw new InvalidArgumentException("Ticks per candle must be between {$min} and {$max}.");
            }

            return $value;
        }

        $cfg = (array) ($config['range'] ?? []);
        $digits = max(0, (int) $symbol->digits);
        $base = $this->defaultRangeSize($symbol);
        $minMultiplier = max(0.01, (float) ($cfg['min_multiplier'] ?? 0.25));
        $maxMultiplier = max($minMultiplier, (float) ($cfg['max_multiplier'] ?? 50));
        $min = $this->roundRange($base * $minMultiplier, $digits);
        $max = $this->roundRange($base * $maxMultiplier, $digits);

        if ($size !== null && $size !== '' && (! is_numeric($size) || (float) $size <= 0)) {
            throw new InvalidArgumentException('Range size must be a positive price distance.');
        }

        $value = ($size === null || $size === '') ? $base : (float) $size;

        if ($value < $min - 1e-12 || $value > $max + 1e-12) {
            throw new InvalidArgumentException("Range size must be between {$min} and {$max} for {$symbol->code}.");
        }

        return max($min, round($value, 8));
    }

    protected function referencePrice(Symbol $symbol): ?float
    {
        $quote = DB::table('market_quotes')
            ->where('symbol_id', $symbol->id)
            ->first(['bid', 'ask']);

        if ($quote) {
            $bid = (float) $quote->bid;
            $ask = (float) $quote->ask;

            if ($bid > 0 && $ask > 0) {
                return ($bid + $ask) / 2;
            }

            if ($bid > 0) {
                return $bid;
            }
        }

        $tickBid = DB::table('market_ticks')
            ->where('symbol_id', $symbol->id)
            ->orderByDesc('time_msc')
            ->orderByDesc('seq')
            ->value('bid');

        if ($tickBid !== null && (float) $tickBid > 0) {
            return (float) $tickBid;
        }

        $close = DB::table('market_candles')
            ->where('symbol_id', $symbol->id)
            ->where('timeframe', '1m')
            ->orderByDesc('time')
            ->value('close');

        return $close !== null && (float) $close > 0 ? (float) $close : null;
    }

    protected function roundRange(float $value, int $digits): float
    {
        return round($value, min(8, max(0, $digits)));
    }

    protected function dayStart(int $timestampMs): int
    {
        return intdiv($timestampMs, self::DAY_MS) * self::DAY_MS;
    }

    protected function tickExistsBefore(int $symbolId, int $timeMs): bool
    {
        return DB::table('market_ticks')
            ->where('symbol_id', $symbolId)
            ->where('time_msc', '<', $timeMs)
            ->exists();
    }

    protected function tickExistsAfter(int $symbolId, int $timeMs): bool
    {
        return DB::table('market_ticks')
            ->where('symbol_id', $symbolId)
            ->where('time_msc', '>', $timeMs)
            ->exists();
    }

    /**
     * Range bars always keep a fixed high-low distance equal to the configured range size.
     * A tick that crosses the boundary closes the bar exactly at that boundary and the
     * remaining move opens the next bar from the same close price (continuous path).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildDayRangeBars(
        int $symbolId,
        int $dayStartMs,
        float $rangeSize,
        bool $includePartial,
        int $keep,
        bool $preferFirst,
        ?int $beforeSec = null,
        ?int $afterSec = null,
    ): array {
        $bars = [];
        $rangeSize = max(1e-9, $rangeSize);
        $epsilon = 1e-9;
        $lastTime = null;
        $state = [
            'active' => false,
            'open' => 0.0,
            'high' => 0.0,
            'low' => 0.0,
            'close' => 0.0,
            'volume' => 0,
            'start_msc' => 0,
            'end_msc' => 0,
        ];

        $accept = function (array $bar) use (&$bars, &$lastTime, $keep, $preferFirst, $beforeSec, $afterSec): void {
            $sec = intdiv((int) $bar['_start_msc'], 1000);

            if ($lastTime !== null && $sec <= $lastTime) {
                $sec = $lastTime + 1;
            }

            $lastTime = $sec;

            if ($beforeSec !== null && $sec >= $beforeSec) {
                return;
            }

            if ($afterSec !== null && $sec <= $afterSec) {
                return;
            }

            $bar['time'] = $sec;

            if ($preferFirst) {
                if (count($bars) < $keep) {
                    $bars[] = $bar;
                }

                return;
            }

            $bars[] = $bar;

            if (count($bars) > $keep) {
                array_shift($bars);
            }
        };

        $finalize = function (bool $isFinal) use (&$state, $accept): void {
            if (! $state['active'] || $state['volume'] <= 0) {
                $state['active'] = false;

                return;
            }

            $accept([
                'open' => $state['open'],
                'high' => $state['high'],
                'low' => $state['low'],
                'close' => $state['close'],
                'volume' => $state['volume'],
                'is_final' => $isFinal,
                'open_msc' => $state['start_msc'],
                'close_msc' => $state['end_msc'],
                '_start_msc' => $state['start_msc'],
                '_end_msc' => $state['end_msc'],
            ]);

            $state['active'] = false;
        };

        DB::table('market_ticks')
            ->where('symbol_id', $symbolId)
            ->where('time_msc', '>=', $dayStartMs)
            ->where('time_msc', '<', $dayStartMs + self::DAY_MS)
            ->orderBy('time_msc')
            ->orderBy('seq')
            ->select(['time_msc', 'bid'])
            ->chunk(self::CHUNK_SIZE, function ($rows) use (&$state, $rangeSize, $epsilon, $finalize): void {
                foreach ($rows as $row) {
                    $price = (float) $row->bid;
                    $ts = (int) $row->time_msc;

                    if (! $state['active']) {
                        $state = [
                            'active' => true,
                            'open' => $price,
                            'high' => $price,
                            'low' => $price,
                            'close' => $price,
                            'volume' => 1,
                            'start_msc' => $ts,
                            'end_msc' => $ts,
                        ];

                        continue;
                    }

                    $carry = false;
                    $guard = 0;

                    while ($guard++ < 1000) {
                        $previous = $state['close'];

                        if (abs($price - $previous) < 1e-12) {
                            $state['high'] = max($state['high'], $price);
                            $state['low'] = min($state['low'], $price);
                            $state['close'] = $price;
                            $state['end_msc'] = $ts;

                            if (! $carry) {
                                $state['volume']++;
                            }

                            break;
                        }

                        if ($price > $previous) {
                            $newHigh = max($state['high'], $price);

                            if ($newHigh - $state['low'] < $rangeSize - $epsilon) {
                                $state['high'] = $newHigh;
                                $state['close'] = $price;
                                $state['end_msc'] = $ts;

                                if (! $carry) {
                                    $state['volume']++;
                                }

                                break;
                            }

                            $boundary = round($state['low'] + $rangeSize, 8);
                            $state['high'] = $boundary;
                            $state['close'] = $boundary;
                            $state['end_msc'] = $ts;
                            $finalize(true);

                            $state = [
                                'active' => true,
                                'open' => $boundary,
                                'high' => $boundary,
                                'low' => $boundary,
                                'close' => $boundary,
                                'volume' => 1,
                                'start_msc' => $ts,
                                'end_msc' => $ts,
                            ];
                            $carry = true;

                            if (abs($price - $boundary) < 1e-12) {
                                break;
                            }

                            continue;
                        }

                        $newLow = min($state['low'], $price);

                        if ($rangeSize - $epsilon > $state['high'] - $newLow) {
                            $state['low'] = $newLow;
                            $state['close'] = $price;
                            $state['end_msc'] = $ts;

                            if (! $carry) {
                                $state['volume']++;
                            }

                            break;
                        }

                        $boundary = round($state['high'] - $rangeSize, 8);
                        $state['low'] = $boundary;
                        $state['close'] = $boundary;
                        $state['end_msc'] = $ts;
                        $finalize(true);

                        $state = [
                            'active' => true,
                            'open' => $boundary,
                            'high' => $boundary,
                            'low' => $boundary,
                            'close' => $boundary,
                            'volume' => 1,
                            'start_msc' => $ts,
                            'end_msc' => $ts,
                        ];
                        $carry = true;

                        if (abs($price - $boundary) < 1e-12) {
                            break;
                        }

                        continue;
                    }
                }
            });

        if ($includePartial) {
            $finalize(false);
        }

        return $bars;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildDayBars(
        int $symbolId,
        int $dayStartMs,
        string $type,
        int|float $size,
        bool $includePartial,
        int $keep,
        bool $preferFirst,
        ?int $beforeSec = null,
        ?int $afterSec = null,
    ): array {
        if ($type === 'range') {
            return $this->buildDayRangeBars(
                $symbolId,
                $dayStartMs,
                (float) $size,
                $includePartial,
                $keep,
                $preferFirst,
                $beforeSec,
                $afterSec,
            );
        }

        $bars = [];
        $state = [
            'open' => 0.0,
            'high' => 0.0,
            'low' => 0.0,
            'close' => 0.0,
            'volume' => 0,
            'start_msc' => 0,
            'end_msc' => 0,
            'last_time' => null,
        ];

        $accept = function (array $bar) use (&$bars, $keep, $preferFirst, $beforeSec, $afterSec): void {
            if ($beforeSec !== null && $bar['time'] >= $beforeSec) {
                return;
            }

            if ($afterSec !== null && $bar['time'] <= $afterSec) {
                return;
            }

            if ($preferFirst) {
                if (count($bars) < $keep) {
                    $bars[] = $bar;
                }

                return;
            }

            $bars[] = $bar;

            if (count($bars) > $keep) {
                array_shift($bars);
            }
        };

        $finalize = function (bool $isFinal) use (&$state, $accept): void {
            if ($state['volume'] <= 0) {
                return;
            }

            $sec = intdiv($state['start_msc'], 1000);

            if ($state['last_time'] !== null && $sec <= $state['last_time']) {
                $sec = $state['last_time'] + 1;
            }

            $state['last_time'] = $sec;

            $accept([
                'time' => $sec,
                'open' => $state['open'],
                'high' => $state['high'],
                'low' => $state['low'],
                'close' => $state['close'],
                'volume' => $state['volume'],
                'is_final' => $isFinal,
                'open_msc' => $state['start_msc'],
                'close_msc' => $state['end_msc'],
                '_start_msc' => $state['start_msc'],
                '_end_msc' => $state['end_msc'],
            ]);

            $state['volume'] = 0;
        };

        DB::table('market_ticks')
            ->where('symbol_id', $symbolId)
            ->where('time_msc', '>=', $dayStartMs)
            ->where('time_msc', '<', $dayStartMs + self::DAY_MS)
            ->orderBy('time_msc')
            ->orderBy('seq')
            ->select(['time_msc', 'bid'])
            ->chunk(self::CHUNK_SIZE, function ($rows) use (&$state, $size, $finalize): void {
                foreach ($rows as $row) {
                    $price = (float) $row->bid;
                    $ts = (int) $row->time_msc;

                    if ($state['volume'] === 0) {
                        $state['open'] = $price;
                        $state['high'] = $price;
                        $state['low'] = $price;
                        $state['close'] = $price;
                        $state['start_msc'] = $ts;
                        $state['end_msc'] = $ts;
                        $state['volume'] = 1;
                    } else {
                        $state['high'] = max($state['high'], $price);
                        $state['low'] = min($state['low'], $price);
                        $state['close'] = $price;
                        $state['end_msc'] = $ts;
                        $state['volume']++;
                    }

                    $closed = $state['volume'] >= $size;

                    if ($closed) {
                        $finalize(true);
                    }
                }
            });

        if ($includePartial) {
            $finalize(false);
        }

        return $bars;
    }
}
