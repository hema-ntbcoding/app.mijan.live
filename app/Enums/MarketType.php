<?php

namespace App\Enums;

enum MarketType: string
{
    case Forex = 'forex';
    case Metal = 'metal';
    case Crypto = 'crypto';
    case Index = 'index';
    case Synthetic = 'synthetic';
    case Equity = 'equity';
    case Futures = 'futures';
    case Options = 'options';
    case Commodity = 'commodity';
    case Currency = 'currency';

    public function label(): string
    {
        return match ($this) {
            self::Forex => 'Forex',
            self::Metal => 'Metal',
            self::Crypto => 'Crypto',
            self::Index => 'Index',
            self::Synthetic => 'Synthetic',
            self::Equity => 'Equity',
            self::Futures => 'Futures',
            self::Options => 'Options',
            self::Commodity => 'Commodity',
            self::Currency => 'Currency',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [];

        foreach (self::cases() as $type) {
            $labels[$type->value] = $type->label();
        }

        return $labels;
    }
}
