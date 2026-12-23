<?php

namespace App\Models;

use App\Enums\SyncStatus;
use App\Enums\SyncType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataSyncRun extends Model
{
    protected $fillable = [
        'symbol_id',
        'timeframe',
        'type',
        'range_from',
        'range_to',
        'next_cursor',
        'status',
        'rows_imported',
        'chunks_done',
        'last_error',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => SyncType::class,
            'range_from' => 'datetime',
            'range_to' => 'datetime',
            'next_cursor' => 'datetime',
            'status' => SyncStatus::class,
            'rows_imported' => 'integer',
            'chunks_done' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function symbol(): BelongsTo
    {
        return $this->belongsTo(Symbol::class);
    }
}
