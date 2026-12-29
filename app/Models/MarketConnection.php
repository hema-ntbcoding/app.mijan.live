<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketConnection extends Model
{
    protected $fillable = [
        'provider',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'connected_at',
        'last_error',
        'last_error_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'last_error_at' => 'datetime',
            'meta' => 'array',
        ];
    }
}
