<?php

namespace App\Enums;

enum SpecialFeature: string
{
    case Levels = 'levels';
    case Fvg = 'fvg';
    case Blocks = 'blocks';
    case Replay = 'replay';

    public function label(): string
    {
        return match ($this) {
            self::Levels => 'Levels',
            self::Fvg => 'FVG',
            self::Blocks => 'Blocks',
            self::Replay => 'Replay',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Levels => 'SMC swing levels — STH/STL, ITH/ITL, LTH/LTL',
            self::Fvg => 'Fair value gaps and imbalance zones',
            self::Blocks => 'Order blocks, breakers and rejection blocks',
            self::Replay => 'Date jump and bar-by-bar chart replay controls',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $feature): string => $feature->value, self::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $labels = [];

        foreach (self::cases() as $feature) {
            $labels[$feature->value] = $feature->label();
        }

        return $labels;
    }
}
