<?php

namespace App\Support\MarketData;

use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;

/**
 * Chart timeframe token — standard (1m, 1h, 1D, 1W ...) or custom (7m, 90m, 2D, 2W ...).
 * Minutes/hours are intraday (UTC epoch aligned); days/weeks follow the symbol's trading timezone.
 */
final readonly class Timeframe
{
    public function __construct(
        public string $token,
        public int $minutes,
        public string $unit,
        public int $amount,
    ) {}

    public static function parse(string $value): self
    {
        $raw = trim($value);

        if (! preg_match('/^(\d{1,4})\s*([mhdw])$/i', $raw, $parts)) {
            throw new UnsupportedTimeframeException(
                "Invalid timeframe [$value]. Use tokens like 1m, 15m, 1h, 4h, 1D, 1W or custom ones like 7m, 90m, 3D."
            );
        }

        $amount = (int) $parts[1];
        $unit = strtolower($parts[2]);

        if ($amount < 1) {
            throw new UnsupportedTimeframeException("Invalid timeframe [$value]: amount must be at least 1.");
        }

        $multiplier = match ($unit) {
            'm' => 1,
            'h' => 60,
            'd' => 1440,
            'w' => 10080,
        };

        $minutes = $amount * $multiplier;
        $suffix = match ($unit) {
            'm' => 'm',
            'h' => 'h',
            'd' => 'D',
            'w' => 'W',
        };
        $token = $amount.$suffix;

        $standard = (array) config('market.timeframes', []);

        if (array_key_exists($token, $standard)) {
            return new self($token, (int) $standard[$token], $unit, $amount);
        }

        // Alias to an existing standard timeframe (e.g. 60m -> 1h, 24h -> 1D, 240m -> 4h)
        $standardByMinutes = array_flip($standard);
        if (isset($standardByMinutes[$minutes])) {
            return self::fromStandardToken((string) $standardByMinutes[$minutes]);
        }

        $limits = (array) config('market.custom_timeframes', []);

        if (empty($limits['enabled'])) {
            throw new UnsupportedTimeframeException("Timeframe [$value] is not standard and custom timeframes are disabled.");
        }

        $min = (int) ($limits['min_minutes'] ?? 1);
        $max = (int) ($limits['max_minutes'] ?? 43200);

        if ($minutes < $min || $minutes > $max) {
            throw new UnsupportedTimeframeException("Custom timeframe [$value] is outside the allowed range ({$min}-{$max} minutes).");
        }

        return new self($token, $minutes, $unit, $amount);
    }

    public static function fromStandardToken(string $token): self
    {
        $standard = (array) config('market.timeframes', []);

        if (! array_key_exists($token, $standard)) {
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

        return new self($token, $minutes, $unit, intdiv($minutes, $multiplier));
    }

    public static function base(): self
    {
        return self::fromStandardToken((string) config('market.base_timeframe', '1m'));
    }

    public function isIntraday(): bool
    {
        return in_array($this->unit, ['m', 'h'], true);
    }
}
