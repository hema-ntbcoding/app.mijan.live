<?php

namespace App\Services\Chart;

use App\Enums\DrawingTool;
use App\Models\ChartDrawing;
use App\Models\User;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Support\MarketData\Timeframe;
use Illuminate\Support\Facades\DB;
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

    private const MAX_BATCH_SIZE = 100;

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
        $meta = $this->sanitizeMeta($data);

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
            ...$meta,
        ]);

        return $drawing->toPayload();
    }

    /**
     * Create several drawings atomically (used by AI markings and future bulk tools).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    public function createBatch(User $user, array $data): array
    {
        $instrumentKey = $this->assertInstrumentKey(is_string($data['instrument_key'] ?? null) ? $data['instrument_key'] : '');
        $drawings = $data['drawings'] ?? null;

        if (! is_array($drawings) || ! array_is_list($drawings) || count($drawings) === 0) {
            throw ValidationException::withMessages(['drawings' => 'Drawings must be a non-empty list.']);
        }

        if (count($drawings) > self::MAX_BATCH_SIZE) {
            throw ValidationException::withMessages(['drawings' => 'A batch can contain at most '.self::MAX_BATCH_SIZE.' drawings.']);
        }

        $rows = [];
        $defaultMeta = array_intersect_key($data, array_flip(['source', 'group_id', 'label']));

        foreach ($drawings as $index => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages(["drawings.{$index}" => 'Each drawing must be an object.']);
            }

            $tool = $this->parseTool($item['tool'] ?? null);
            $points = $this->sanitizePoints($tool, $item['points'] ?? null);
            $settings = $this->sanitizeSettings($tool, is_array($item['settings'] ?? null) ? $item['settings'] : []);
            $timeframe = $this->normalizeTimeframe($item['timeframe'] ?? null);

            $metaData = array_merge($defaultMeta, array_intersect_key($item, array_flip(['source', 'group_id', 'label'])));
            $meta = $this->sanitizeMeta($metaData);

            $rows[] = compact('tool', 'points', 'settings', 'timeframe') + $meta;
        }

        $max = max(1, (int) config('market.chart.drawings.max_per_instrument', 500));
        $existing = ChartDrawing::query()
            ->where('user_id', $user->id)
            ->where('instrument_key', $instrumentKey)
            ->count();

        if ($existing + count($rows) > $max) {
            throw ValidationException::withMessages([
                'instrument_key' => 'Drawing limit reached ('.$max.' drawings per instrument).',
            ]);
        }

        $created = DB::transaction(function () use ($user, $instrumentKey, $rows) {
            $result = [];

            foreach ($rows as $row) {
                $result[] = ChartDrawing::create([
                    'user_id' => $user->id,
                    'instrument_key' => $instrumentKey,
                    ...$row,
                ]);
            }

            return $result;
        });

        return array_map(fn (ChartDrawing $drawing) => $drawing->toPayload(), $created);
    }

    /**
     * Delete a batch of owned drawings and return how many were removed.
     *
     * @param  array<string, mixed>  $data
     */
    public function deleteBatch(User $user, array $data): int
    {
        $ids = $data['ids'] ?? null;

        if (! is_array($ids) || ! array_is_list($ids) || count($ids) === 0 || count($ids) > self::MAX_BATCH_SIZE) {
            throw ValidationException::withMessages(['ids' => 'IDs must be a list of 1-'.self::MAX_BATCH_SIZE.' drawing ids.']);
        }

        $clean = [];

        foreach ($ids as $id) {
            if (! is_numeric($id) || (int) $id <= 0) {
                throw ValidationException::withMessages(['ids' => 'Every drawing id must be a positive integer.']);
            }

            $clean[] = (int) $id;
        }

        return ChartDrawing::query()
            ->where('user_id', $user->id)
            ->whereIn('id', array_values(array_unique($clean)))
            ->delete();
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

        $updates = [
            'points' => $points,
            'settings' => $settings,
            'timeframe' => $timeframe,
        ];

        if (array_intersect_key($data, array_flip(['source', 'group_id', 'label'])) !== []) {
            $updates = array_merge($updates, $this->sanitizeMeta([
                'source' => $drawing->source ?: 'user',
                'group_id' => $drawing->group_id,
                'label' => $drawing->label,
                ...array_intersect_key($data, array_flip(['source', 'group_id', 'label'])),
            ]));
        }

        $drawing->fill($updates)->save();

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
            $allowedPositions = $tool === DrawingTool::PriceRange
                ? ['top', 'inside', 'bottom']
                : ['top', 'right', 'bottom', 'left'];

            if (! is_string($labelPosition) || ! in_array($labelPosition, $allowedPositions, true)) {
                throw ValidationException::withMessages(['settings.labelPosition' => 'Label position must be one of: '.implode(', ', $allowedPositions).'.']);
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

        if (array_key_exists('fillOpacity', $settings) && $settings['fillOpacity'] !== null) {
            if (! is_numeric($settings['fillOpacity']) || ! is_finite((float) $settings['fillOpacity'])) {
                throw ValidationException::withMessages(['settings.fillOpacity' => 'Fill opacity must be a number between 4 and 60.']);
            }

            $opacity = (float) $settings['fillOpacity'];

            if ($opacity < 4 || $opacity > 60) {
                throw ValidationException::withMessages(['settings.fillOpacity' => 'Fill opacity must be between 4 and 60.']);
            }

            $clean['fillOpacity'] = round($opacity, 2);
        }

        if (array_key_exists('amount', $settings)) {
            $amount = $settings['amount'];

            if (! is_numeric($amount) || ! is_finite((float) $amount) || (float) $amount <= 0 || (float) $amount > 1e12) {
                throw ValidationException::withMessages(['settings.amount' => 'Entry amount must be a positive number.']);
            }

            $clean['amount'] = round((float) $amount, 8);
        }

        if (array_key_exists('qty', $settings)) {
            $qty = $settings['qty'];

            if (! is_numeric($qty) || ! is_finite((float) $qty) || (float) $qty <= 0 || (float) $qty > 1e12) {
                throw ValidationException::withMessages(['settings.qty' => 'Quantity must be a positive number.']);
            }

            $clean['qty'] = round((float) $qty, 8);

            if ($clean['qty'] <= 0) {
                throw ValidationException::withMessages(['settings.qty' => 'Quantity must be a positive number.']);
            }
        }

        if (array_key_exists('leverage', $settings)) {
            $leverage = $settings['leverage'];

            if (! is_numeric($leverage) || ! is_finite((float) $leverage) || (float) $leverage < 1 || (float) $leverage > 1000) {
                throw ValidationException::withMessages(['settings.leverage' => 'Leverage must be between 1 and 1000.']);
            }

            $clean['leverage'] = round((float) $leverage, 4);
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

        foreach (['showLabels', 'showAxisLabels', 'showPrice', 'showDate', 'showTime', 'showHLine', 'showVLine', 'extendLeft', 'extendRight', 'showPriceLabels', 'autoColor', 'showDiagonal', 'showLabel', 'showPercent', 'showPoints', 'showPriceDiff', 'showBars', 'showDuration', 'midline', 'locked', 'hidden'] as $flagKey) {
            if (! array_key_exists($flagKey, $settings)) {
                continue;
            }

            $flag = filter_var($settings[$flagKey], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($flag === null) {
                throw ValidationException::withMessages(["settings.{$flagKey}" => "{$flagKey} must be true or false."]);
            }

            $clean[$flagKey] = $flag;
        }

        if (in_array($tool->value, ['horizontal_line', 'vertical_line', 'pin_point'], true)) {
            if (array_key_exists('text', $settings)) {
                if ($settings['text'] === null) {
                    $clean['text'] = '';
                } elseif (! is_string($settings['text']) || mb_strlen(trim($settings['text'])) > 120) {
                    throw ValidationException::withMessages(['settings.text' => 'Custom text must be a string up to 120 characters.']);
                } else {
                    $clean['text'] = trim($settings['text']);
                }
            }

            if (array_key_exists('textAlign', $settings)) {
                if (! is_string($settings['textAlign']) || ! in_array($settings['textAlign'], ['left', 'center', 'right'], true)) {
                    throw ValidationException::withMessages(['settings.textAlign' => 'Text position must be left, center or right.']);
                }

                $clean['textAlign'] = $settings['textAlign'];
            }
        }

        if ($tool === DrawingTool::PriceRange && array_key_exists('label', $settings)) {
            if ($settings['label'] === null) {
                $clean['label'] = '';
            } elseif (! is_string($settings['label']) || mb_strlen(trim($settings['label'])) > 80) {
                throw ValidationException::withMessages(['settings.label' => 'Range label must be a string up to 80 characters.']);
            } else {
                $clean['label'] = trim($settings['label']);
            }
        }

        if (in_array($tool->value, ['fvg_zone', 'candle_marker'], true)) {
            if (array_key_exists('direction', $settings)) {
                $allowedDirections = $tool === DrawingTool::FvgZone ? ['bullish', 'bearish'] : ['bullish', 'bearish', 'neutral'];

                if (! is_string($settings['direction']) || ! in_array($settings['direction'], $allowedDirections, true)) {
                    throw ValidationException::withMessages(['settings.direction' => 'Direction must be one of: '.implode(', ', $allowedDirections).'.']);
                }

                $clean['direction'] = $settings['direction'];
            }

            foreach (['label' => 80, 'pattern' => 60] as $textKey => $limit) {
                if (! array_key_exists($textKey, $settings) || $settings[$textKey] === null) {
                    continue;
                }

                if (! is_string($settings[$textKey]) || mb_strlen(trim($settings[$textKey])) > $limit) {
                    throw ValidationException::withMessages(["settings.{$textKey}" => ucfirst($textKey)." must be a string up to {$limit} characters."]);
                }

                $clean[$textKey] = trim($settings[$textKey]);
            }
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

    /**
     * @param  array<string, mixed>  $data
     * @return array{source: string, group_id: ?string, label: ?string}
     */
    protected function sanitizeMeta(array $data): array
    {
        $source = $data['source'] ?? 'user';

        if (! is_string($source) || ! in_array($source, ['user', 'ai'], true)) {
            throw ValidationException::withMessages(['source' => 'Source must be user or ai.']);
        }

        $groupId = $data['group_id'] ?? null;

        if ($groupId !== null) {
            if (! is_string($groupId) || trim($groupId) === '' || mb_strlen(trim($groupId)) > 64) {
                throw ValidationException::withMessages(['group_id' => 'Group id must be a string up to 64 characters.']);
            }

            $groupId = trim($groupId);
        }

        $label = $data['label'] ?? null;

        if ($label !== null) {
            if (! is_string($label) || mb_strlen(trim($label)) > 120) {
                throw ValidationException::withMessages(['label' => 'Label must be a string up to 120 characters.']);
            }

            $label = trim($label);
        }

        return [
            'source' => $source,
            'group_id' => $groupId,
            'label' => $label === '' ? null : $label,
        ];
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
