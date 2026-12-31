<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstrumentSpec extends Model
{
    protected $fillable = [
        'symbol_id',
        'lot_min',
        'lot_max',
        'lot_step',
        'max_positions',
        'default_sl_distance',
        'default_tp_rr',
    ];

    protected function casts(): array
    {
        return [
            'lot_min' => 'decimal:8',
            'lot_max' => 'decimal:8',
            'lot_step' => 'decimal:8',
            'max_positions' => 'integer',
            'default_sl_distance' => 'decimal:8',
            'default_tp_rr' => 'decimal:2',
        ];
    }

    public function symbol(): BelongsTo
    {
        return $this->belongsTo(Symbol::class);
    }
}
