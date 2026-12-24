<?php

namespace App\Services\Chart;

use App\Enums\DrawingTool;
use App\Models\ChartDrawing;
use App\Models\User;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Support\MarketData\Timeframe;
use Illuminate\Validation\ValidationException;

/**
 * Personal chart drawings: data coordinates (epoch seconds + price), scoped either to
 * every timeframe (timeframe = null) or to a single timeframe token.
 */
class DrawingService
{
    private const MAX_TIME = 4102444800; // 2100-01-01 UTC

    private const MAX_PRICE = 1000000000;

    private const MAX_FIB_LEVELS = 24;

    private const FIB_LEVEL_LIMIT = 100.0;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(User $user, string $instrumentKey): array
    {
        $instrumentKey = $this->assertInstrumentKey($instrumentKey);

        return ChartDrawing::query()
            ->where('user_id', $user->id)
            ->where('instrument_key', $instrumentKey)
            ->orderBy('id')
            ->get()
            ->map(fn (ChartDrawing $drawing) => $drawing->toPayload())
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(User $user, array $data): array
    {
        $instrumentKey = $this->assertInstrumentKey(is_string($data['instrument_key'] ?? null) ? $data['instrument_key'] : '');
        $tool = $this->parseTool($data['tool'] ?? null);
        $points = $this->sanitizePoints($tool, $data['points'] ?? null);
        $settings = $this->sanitizeSettings($tool, $data['settings'] ?? []);
        $timeframe = $this->normalizeTimeframe($data['timeframe'] ?? null);

        $max = max(1, (int) config('market.chart.drawings.max_per_instrument', 500));
        $existing = ChartDrawing::query()
            ->where('user_id', $user->id)
            ->where('instrument_key', $instrumentKey)
            ->count();

        if ($existing >= $max) {
            throw ValidationException::withMessages([
                'instrument_key' => "Drawing limit reached ({$max} drawings per instrument).",
            ]);
        }

        $drawing = ChartDrawing::create([
            'user_id' => $user->id,
            'instrument_key' => $instrumentKey,
            'tool' => $tool,
            'points' => $points,
            'settings' => $settings,
            'timeframe' => $timeframe,
        ]);

        return $drawing->toPayload();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(User $user, int $drawingId, array $data): array
    {
        $drawing = $this->findOwned($user, $drawingId);

        $points = array_key_exists('points', $data)
            ? $this->sanitizePoints($drawing->tool, $data['points'])
            : $drawing->points;

        $settings = array_key_exists('settings', $data)
            ? $this->sanitizeSettings($drawing->tool, array_merge($drawing->settings ?? [], is_array($data['settings']) ? $data['settings'] : []))
            : $drawing->settings;

        $timeframe = array_key_exists('timeframe', $data)
            ? $this->normalizeTimeframe($data['timeframe'])
            : $drawing->timeframe;

        $drawing->fill([
            'points' => $points,
            'settings' => $settings,
            'timeframe' => $timeframe,
        ])->save();

        return $drawing->refresh()->toPayload();
    }

    public function delete(User $user, int $drawingId): void
    {
        $this->findOwned($user, $drawingId)->delete();
    }

    protected function findOwned(User $user, int $drawingId): ChartDrawing
    {
        return ChartDrawing::query()
            ->where('user_id', $user->id)
            ->findOrFail($drawingId);
    }

    protected function assertInstrumentKey(string $instrumentKey): string
    {
        $instrumentKey = trim($instrumentKey);

        if (! preg_match('/^(symbol|dataset):\d+$/', $instrumentKey)) {
            throw ValidationException::withMessages([
                'instrument_key' => 'Instrument key must look like symbol:{id} or dataset:{id}.',
            ]);
        }

        return $instrumentKey;
    }

    protected function parseTool(mixed $value): DrawingTool
    {
        $tool = is_string($value) ? DrawingTool::tryFrom($value) : null;

        if (! $tool) {
            throw ValidationException::withMessages([
                'tool' => 'Unknown drawing tool.',
            ]);
        }

        return $tool;
    }

    /**
     * @return array<int, array{time: int, price: float}>
     */
    protected function sanitizePoints(DrawingTool $tool, mixed $points): array
    {
        if (! is_array($points) || ! array_is_list($points)) {
            throw ValidationException::withMessages(['points' => 'Points must be a list of {time, price} anchors.']);
        }

        [$min, $max] = $tool->pointRange();
        $count = count($points);

        if ($count < $min || $count > $max) {
            throw ValidationException::withMessages([
                'points' => $min === $max
                    ? "The {$tool->value} drawing needs exactly {$min} anchor point(s)."
                    : "The {$tool->value} drawing needs between {$min} and {$max} anchor points.",
            ]);
        }

        $clean = [];

        foreach ($points as $index => $point) {
            $time = is_array($point) ? ($point['time'] ?? null) : null;
            $price = is_array($point) ? ($point['price'] ?? null) : null;

            if (! is_numeric($time) || ! is_numeric($price)) {
                throw ValidationException::withMessages([
                    'points' => 'Anchor #'.($index + 1).' must contain numeric time and price.',
                ]);
            }

            $time = (int) round((float) $time);
            $price = (float) $price;

            if ($time < 0 || $time > self::MAX_TIME || ! is_finite($price) || $price <= 0 || $price > self::MAX_PRICE) {
                throw ValidationException::withMessages([
                    'points' => 'Anchor #'.($index + 1).' is out of range.',
                ]);
            }

            $clean[] = ['time' => $time, 'price' => $price];
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    protected function sanitizeSettings(DrawingTool $tool, array $settings): array
    {
        $clean = [];

        if (array_key_exists('color', $settings)) {
            $color = $settings['color'];

            if (! is_string($color) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                throw ValidationException::withMessages(['settings.color' => 'Color must be a hex value like #3b82f6.']);
            }

            $clean['color'] = strtolower($color);
        }

        if (array_key_exists('labelBg', $settings)) {
            $labelBg = $settings['labelBg'];

            if (! is_string($labelBg) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $labelBg)) {
                throw ValidationException::withMessages(['settings.labelBg' => 'Info box color must be a hex value like #0f172a.']);
            }

            $clean['labelBg'] = strtolower($labelBg);
        }

        if (array_key_exists('labelPosition', $settings)) {
            $labelPosition = $settings['labelPosition'];

            if (! is_string($labelPosition) || ! in_array($labelPosition, ['top', 'right', 'bottom', 'left'], true)) {
                throw ValidationException::withMessages(['settings.labelPosition' => 'Info box position must be top, right, bottom or left.']);
            }

            $clean['labelPosition'] = $labelPosition;
        }

        foreach (['hLineColor', 'vLineColor'] as $lineColorKey) {
            if (! array_key_exists($lineColorKey, $settings)) {
                continue;
            }

            $lineColor = $settings[$lineColorKey];

            if (! is_string($lineColor) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $lineColor)) {
                throw ValidationException::withMessages(["settings.{$lineColorKey}" => 'Line color must be a hex value like #64748b.']);
            }

            $clean[$lineColorKey] = strtolower($lineColor);
        }

        if (array_key_exists('width', $settings) && $settings['width'] !== null) {
            $width = filter_var($settings['width'], FILTER_VALIDATE_INT);

            if ($width === false || $width < 1 || $width > 4) {
                throw ValidationException::withMessages(['settings.width' => 'Line width must be between 1 and 4.']);
            }

            $clean['width'] = $width;
        }

        if (array_key_exists('fill', $settings)) {
            $fill = filter_var($settings['fill'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($fill === null) {
                throw ValidationException::withMessages(['settings.fill' => 'Fill must be true or false.']);
            }

            $clean['fill'] = $fill;
        }

        if (array_key_exists('amount', $settings)) {
            $amount = $settings['amount'];

            if (! is_numeric($amount) || ! is_finite((float) $amount) || (float) $amount <= 0 || (float) $amount > 1e12) {
                throw ValidationException::withMessages(['settings.amount' => 'Entry amount must be a positive number.']);
            }

            $clean['amount'] = round((float) $amount, 8);
        }

        foreach (['slMode', 'tpMode'] as $modeKey) {
            if (! array_key_exists($modeKey, $settings)) {
                continue;
            }

            $mode = $settings[$modeKey];

            if (! is_string($mode) || ! in_array($mode, ['points', 'percent', 'amount'], true)) {
                throw ValidationException::withMessages(["settings.{$modeKey}" => "{$modeKey} must be points, percent or amount."]);
            }

            $clean[$modeKey] = $mode;
        }

        foreach (['showLabels', 'showAxisLabels', 'showPrice', 'showDate', 'showTime', 'showHLine', 'showVLine'] as $flagKey) {
            if (! array_key_exists($flagKey, $settings)) {
                continue;
            }

            $flag = filter_var($settings[$flagKey], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($flag === null) {
                throw ValidationException::withMessages(["settings.{$flagKey}" => "{$flagKey} must be true or false."]);
            }

            $clean[$flagKey] = $flag;
        }

        if (array_key_exists('fontSize', $settings) && $settings['fontSize'] !== null) {
            $size = filter_var($settings['fontSize'], FILTER_VALIDATE_INT);

            if ($size === false || $size < 10 || $size > 32) {
                throw ValidationException::withMessages(['settings.fontSize' => 'Font size must be between 10 and 32.']);
            }

            $clean['fontSize'] = $size;
        }

        if ($tool === DrawingTool::Text) {
            $text = is_string($settings['text'] ?? null) ? trim($settings['text']) : '';
            $limit = max(1, (int) config('market.chart.drawings.max_text_length', 200));

            if ($text === '' || mb_strlen($text) > $limit) {
                throw ValidationException::withMessages(['settings.text' => "Text note must be 1-{$limit} characters."]);
            }

            $clean['text'] = $text;
        }

        if ($tool === DrawingTool::FibRetracement && array_key_exists('fibLevels', $settings)) {
            $levels = $settings['fibLevels'];

            if (! is_array($levels) || ! array_is_list($levels)) {
                throw ValidationException::withMessages(['settings.fibLevels' => 'Fibonacci levels must be a list of numbers.']);
            }

            if (count($levels) < 1 || count($levels) > self::MAX_FIB_LEVELS) {
                throw ValidationException::withMessages(['settings.fibLevels' => 'Fibonacci levels must contain between 1 and '.self::MAX_FIB_LEVELS.' values.']);
            }

            $cleanLevels = [];

            foreach ($levels as $index => $level) {
                if (! is_numeric($level) || ! is_finite((float) $level)) {
                    throw ValidationException::withMessages(['settings.fibLevels' => 'Fibonacci level #'.($index + 1).' must be a number.']);
                }

                $value = round((float) $level, 6);

                if ($value < -self::FIB_LEVEL_LIMIT || $value > self::FIB_LEVEL_LIMIT) {
                    throw ValidationException::withMessages(['settings.fibLevels' => 'Fibonacci levels must be between -'.self::FIB_LEVEL_LIMIT.' and '.self::FIB_LEVEL_LIMIT.'.']);
                }

                $exists = false;

                foreach ($cleanLevels as $existing) {
                    if (abs($existing - $value) < 1e-6) {
                        $exists = true;
                        break;
                    }
                }

                if (! $exists) {
                    $cleanLevels[] = $value;
                }
            }

            sort($cleanLevels, SORT_NUMERIC);
            $clean['fibLevels'] = $cleanLevels;
        }

        return $clean;
    }

    protected function normalizeTimeframe(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages(['timeframe' => 'Timeframe must be a token like 15m or null for all timeframes.']);
        }

        try {
            return Timeframe::parse($value)->token;
        } catch (UnsupportedTimeframeException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        }
    }
}
