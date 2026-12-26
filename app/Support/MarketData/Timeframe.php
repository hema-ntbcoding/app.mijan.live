<?php

namespace App\Support\MarketData;

use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;

/**
 * Chart timeframe token — standard (1m, 1h, 1D, 1W ...) or custom (7m, 90m, 2D, 2W, 2M, 1Y ...).
 * Minutes/hours are intraday (UTC epoch aligned); days/weeks follow the symbol's trading timezone;
 * months (M) and years (Y) are calendar buckets anchored at 1970-01 (same timezone rules).
 */
final readonly class Timeframe
{
    public function __construct(
        public string $token,
        public int $minutes,
        public string $unit,
        public int $amount,
        public int $durationSeconds = 0,
    ) {}

    public static function parse(string $value): self
    {
        $raw = trim($value);

        // Case matters for m (minute) vs M (month); other units are case-insensitive (1d == 1D).
        if (! preg_match('/^(\d{1,4})\s*([smMhHdDwWyY])$/', $raw, $parts)) {
            throw new UnsupportedTimeframeException(
                "Invalid timeframe [$value]. Use tokens like 1s, 5s, 1m, 15m, 1h, 4h, 1D, 1W or custom ones like 7s, 7m, 90m, 3D, 2M, 1Y."
            );
        }

        $amount = (int) $parts[1];
        $unit = match ($parts[2]) {
            's', 'S' => 's',
            'm' => 'm',
            'M' => 'M',
            'h', 'H' => 'h',
            'd', 'D' => 'd',
            'w', 'W' => 'w',
            'y', 'Y' => 'Y',
        };

        if ($amount < 1) {
            throw new UnsupportedTimeframeException("Invalid timeframe [$value]: amount must be at least 1.");
        }

        if ($unit === 's') {
            $token = $amount.'s';
            $standardSeconds = (array) config('market.second_timeframes', []);

            if (array_key_exists($token, $standardSeconds)) {
                return new self($token, 0, 's', $amount, $amount);
            }

            $limits = (array) config('market.custom_timeframes', []);
            $min = max(1, (int) ($limits['min_seconds'] ?? 1));
            $max = max($min, (int) ($limits['max_seconds'] ?? 300));

            if (empty($limits['enabled'])) {
                throw new UnsupportedTimeframeException("Timeframe [$value] is not standard and custom timeframes are disabled.");
            }

            if ($amount < $min || $amount > $max) {
                throw new UnsupportedTimeframeException("Custom timeframe [$value] is outside the allowed range ({$min}-{$max} seconds).");
            }

            return new self($token, 0, 's', $amount, $amount);
        }

        $multiplier = match ($unit) {
            'm' => 1,
            'M' => 43200,     // nominal 30-day month (real buckets are calendar months)
            'h' => 60,
            'd' => 1440,
            'w' => 10080,
            'Y' => 525600,    // nominal 365-day year (real buckets are calendar years)
        };

        $minutes = $amount * $multiplier;
        $suffix = match ($unit) {
            'm' => 'm',
            'M' => 'M',
            'h' => 'h',
            'd' => 'D',
            'w' => 'W',
            'Y' => 'Y',
        };
        $token = $amount.$suffix;

        $standard = (array) config('market.timeframes', []);

        if (array_key_exists($token, $standard)) {
            return new self($token, (int) $standard[$token], $unit, $amount, (int) $standard[$token] * 60);
        }

        // Alias to an existing standard timeframe (e.g. 60m -> 1h, 24h -> 1D, 240m -> 4h)
        $standardByMinutes = array_flip($standard);
        if (in_array($unit, ['m', 'h', 'd', 'w'], true) && isset($standardByMinutes[$minutes])) {
            return self::fromStandardToken((string) $standardByMinutes[$minutes]);
        }

        $limits = (array) config('market.custom_timeframes', []);

        if (empty($limits['enabled'])) {
            throw new UnsupportedTimeframeException("Timeframe [$value] is not standard and custom timeframes are disabled.");
        }

        if ($unit === 'M' || $unit === 'Y') {
            $max = $unit === 'M' ? (int) ($limits['max_months'] ?? 120) : (int) ($limits['max_years'] ?? 20);

            if ($amount < 1 || $amount > $max) {
                $label = $unit === 'M' ? 'months' : 'years';

                throw new UnsupportedTimeframeException("Custom timeframe [$value] is outside the allowed range (1-{$max} {$label}).");
            }

            return new self($token, $minutes, $unit, $amount, $minutes * 60);
        }

        $min = (int) ($limits['min_minutes'] ?? 1);
        $max = (int) ($limits['max_minutes'] ?? 525600);

        if ($minutes < $min || $minutes > $max) {
            throw new UnsupportedTimeframeException("Custom timeframe [$value] is outside the allowed range ({$min}-{$max} minutes).");
        }

        return new self($token, $minutes, $unit, $amount, $minutes * 60);
    }

    public static function fromStandardToken(string $token): self
    {
        $standard = (array) config('market.timeframes', []);
        $seconds = (array) config('market.second_timeframes', []);

        if (! array_key_exists($token, $standard)) {
            if (array_key_exists($token, $seconds)) {
                $amount = (int) $seconds[$token];

                return new self($token, 0, 's', $amount, $amount);
            }

            throw new UnsupportedTimeframeException("Unknown standard timeframe [$token].");
        }

        $minutes = (int) $standard[$token];
        $unit = match (strtolower(substr($token, -1))) {
            'h' => 'h',
            'd' => 'd',
            'w' => 'w',
            default => 'm',
        };
        $multiplier = match ($unit) {
            'm' => 1,
            'h' => 60,
            'd' => 1440,
            'w' => 10080,
        };

        return new self($token, $minutes, $unit, intdiv($minutes, $multiplier), $minutes * 60);
    }

    public static function base(): self
    {
        return self::fromStandardToken((string) config('market.base_timeframe', '1m'));
    }

    public function isIntraday(): bool
    {
        return in_array($this->unit, ['m', 'h'], true);
    }

    public function isSeconds(): bool
    {
        return $this->unit === 's';
    }

    public function seconds(): int
    {
        return $this->durationSeconds > 0 ? $this->durationSeconds : $this->minutes * 60;
    }
}
