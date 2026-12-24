<?php

namespace App\Models;

use App\Enums\DrawingTool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChartDrawing extends Model
{
    protected $fillable = [
        'user_id',
        'instrument_key',
        'tool',
        'points',
        'settings',
        'timeframe',
        'source',
        'group_id',
        'label',
    ];

    protected function casts(): array
    {
        return [
            'tool' => DrawingTool::class,
            'points' => 'array',
            'settings' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * API payload consumed by the chart drawing engine.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'tool' => $this->tool->value,
            'points' => array_map(fn (array $point) => [
                'time' => (int) $point['time'],
                'price' => (float) $point['price'],
            ], $this->points ?? []),
            'settings' => (object) ($this->settings ?? []),
            'timeframe' => $this->timeframe,
            'source' => $this->source ?: 'user',
            'group_id' => $this->group_id,
            'label' => $this->label,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
