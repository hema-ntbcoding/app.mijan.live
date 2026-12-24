<?php

namespace App\Enums;

/**
 * Chart drawing tools (custom engine over lightweight-charts).
 */
enum DrawingTool: string
{
    case TrendLine = 'trend_line';
    case HorizontalLine = 'horizontal_line';
    case VerticalLine = 'vertical_line';
    case PriceRange = 'price_range';
    case LongPosition = 'long_position';
    case ShortPosition = 'short_position';
    case FibRetracement = 'fib_retracement';
    case Rectangle = 'rectangle';
    case Circle = 'circle';
    case Brush = 'brush';
    case PinPoint = 'pin_point';
    case FvgZone = 'fvg_zone';
    case CandleMarker = 'candle_marker';
    case Text = 'text';

    /**
     * Minimum / maximum number of anchor points accepted for the tool.
     *
     * @return array{0: int, 1: int}
     */
    public function pointRange(): array
    {
        return match ($this) {
            self::HorizontalLine, self::VerticalLine, self::PinPoint, self::CandleMarker, self::Text => [1, 1],
            self::TrendLine, self::PriceRange, self::FibRetracement, self::Rectangle, self::Circle, self::FvgZone => [2, 2],
            self::LongPosition, self::ShortPosition => [3, 3],
            self::Brush => [2, max(2, (int) config('market.chart.drawings.max_brush_points', 400))],
        };
    }
}
