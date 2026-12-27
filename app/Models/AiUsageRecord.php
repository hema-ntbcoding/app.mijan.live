<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsageRecord extends Model
{
    protected $fillable = [
        'ai_conversation_id',
        'ai_user_message_id',
        'ai_assistant_message_id',
        'user_id',
        'provider',
        'model',
        'pricing_tier',
        'call_index',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'cached_tokens',
        'cache_miss_tokens',
        'reasoning_tokens',
        'finish_reason',
        'currency',
        'cache_hit_rate',
        'cache_miss_rate',
        'output_rate',
        'cache_hit_cost',
        'cache_miss_cost',
        'output_cost',
        'total_cost',
        'usage_missing',
        'raw_usage',
        'duration_ms',
        'called_at',
    ];

    protected function casts(): array
    {
        return [
            'call_index' => 'integer',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'cached_tokens' => 'integer',
            'cache_miss_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'cache_hit_rate' => 'decimal:10',
            'cache_miss_rate' => 'decimal:10',
            'output_rate' => 'decimal:10',
            'cache_hit_cost' => 'decimal:12',
            'cache_miss_cost' => 'decimal:12',
            'output_cost' => 'decimal:12',
            'total_cost' => 'decimal:12',
            'usage_missing' => 'boolean',
            'raw_usage' => 'array',
            'duration_ms' => 'integer',
            'called_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    public function userMessage(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'ai_user_message_id');
    }

    public function assistantMessage(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'ai_assistant_message_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
