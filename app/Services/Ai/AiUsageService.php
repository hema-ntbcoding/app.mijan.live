<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUsageRecord;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Persists one ledger row per DeepSeek API call and builds prompt / conversation
 * token and cost summaries for the admin panel.
 */
class AiUsageService
{
    public function __construct(private readonly AiPricingService $pricing) {}

    public function recordForAssistantMessage(AiMessage $assistant, ?array $usageOverride = null, ?int $durationMs = null, bool $recordWhenMissing = true): ?AiUsageRecord
    {
        $assistant->loadMissing('conversation');
        $conversation = $assistant->conversation;

        if (! $conversation) {
            return null;
        }

        $metadata = is_array($assistant->metadata) ? $assistant->metadata : [];
        $usage = $usageOverride ?? (is_array($metadata['usage'] ?? null) ? $metadata['usage'] : []);
        $calledAt = $assistant->created_at instanceof CarbonInterface ? $assistant->created_at : now();
        $model = (string) ($metadata['model'] ?? $conversation->model ?? $this->pricing->canonicalModel(null));
        $calculated = $this->pricing->calculate($usage, $this->pricing->ratesFor($model, $calledAt));

        if (! $calculated['has_usage'] && ! $recordWhenMissing) {
            return null;
        }

        $assistantId = (int) $assistant->id;
        $promptId = $this->resolvePromptId((int) $conversation->id, $assistantId);
        $existing = AiUsageRecord::query()->where('ai_assistant_message_id', $assistantId)->first();

        if ($existing) {
            $callIndex = (int) $existing->call_index;
        } else {
            $callIndex = AiUsageRecord::query()
                ->where('ai_conversation_id', $conversation->id)
                ->when(
                    $promptId !== null,
                    fn ($query) => $query->where('ai_user_message_id', $promptId),
                    fn ($query) => $query->whereNull('ai_user_message_id'),
                )
                ->count() + 1;
        }

        $durationMs ??= $existing?->duration_ms;

        return AiUsageRecord::query()->updateOrCreate(
            ['ai_assistant_message_id' => $assistantId],
            [
                'ai_conversation_id' => $conversation->id,
                'ai_user_message_id' => $promptId,
                'user_id' => $conversation->user_id,
                'provider' => (string) ($metadata['provider'] ?? $conversation->provider ?? config('ai.default_provider', 'deepseek')),
                'model' => $model,
                'pricing_tier' => $calculated['tier'],
                'call_index' => $callIndex,
                'prompt_tokens' => $calculated['prompt_tokens'],
                'completion_tokens' => $calculated['completion_tokens'],
                'total_tokens' => $calculated['total_tokens'],
                'cached_tokens' => $calculated['cached_tokens'],
                'cache_miss_tokens' => $calculated['cache_miss_tokens'],
                'reasoning_tokens' => $calculated['reasoning_tokens'],
                'finish_reason' => $metadata['finish_reason'] ?? null,
                'currency' => $calculated['currency'],
                'cache_hit_rate' => $calculated['cache_hit_rate'],
                'cache_miss_rate' => $calculated['cache_miss_rate'],
                'output_rate' => $calculated['output_rate'],
                'cache_hit_cost' => $calculated['cache_hit_cost'],
                'cache_miss_cost' => $calculated['cache_miss_cost'],
                'output_cost' => $calculated['output_cost'],
                'total_cost' => $calculated['total_cost'],
                'usage_missing' => ! $calculated['has_usage'],
                'raw_usage' => $usage !== [] ? $usage : null,
                'duration_ms' => $durationMs,
                'called_at' => $calledAt,
            ],
        );
    }

    public function resolvePromptId(int $conversationId, int $assistantMessageId): ?int
    {
        $id = AiMessage::query()
            ->where('ai_conversation_id', $conversationId)
            ->where('role', 'user')
            ->where('id', '<', $assistantMessageId)
            ->orderByDesc('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @param  Collection<int, AiMessage>  $assistantMessages
     * @return array{has_usage:bool, api_calls:int, prompt_tokens:int, completion_tokens:int, total_tokens:?int, cached_tokens:int, cache_miss_tokens:int, reasoning_tokens:int, total_cost:float, peak_calls:int, off_peak_calls:int, peak_cost:float, off_peak_cost:float, currency:string, cost_display:string, calls:array<int, array<string, mixed>>}
     */
    public function summarizeMessages(Collection $assistantMessages): array
    {
        $currency = $this->pricing->currency();
        $assistantMessages = $assistantMessages->filter(fn ($message) => $message instanceof AiMessage && $message->role === 'assistant')->values();
        $ids = $assistantMessages->pluck('id')->map(fn ($id) => (int) $id)->filter()->values();

        $records = $ids->isEmpty()
            ? collect()
            : AiUsageRecord::query()
                ->whereIn('ai_assistant_message_id', $ids)
                ->orderBy('call_index')
                ->orderBy('id')
                ->get()
                ->keyBy('ai_assistant_message_id');

        $calls = [];
        $fallbackIndex = 0;

        foreach ($assistantMessages as $message) {
            $record = $records->get((int) $message->id);

            if ($record) {
                $currency = $record->currency ?: $currency;
                $calls[] = $this->callFromRecord($record);

                continue;
            }

            $metadata = is_array($message->metadata) ? $message->metadata : [];
            $usage = is_array($metadata['usage'] ?? null) ? $metadata['usage'] : [];
            $model = (string) ($metadata['model'] ?? $message->conversation?->model ?? $this->pricing->canonicalModel(null));
            $calculated = $this->pricing->calculate($usage, $this->pricing->ratesFor($model, $message->created_at));

            if (! $calculated['has_usage']) {
                continue;
            }

            $fallbackIndex++;
            $calls[] = $this->callFromCalculated(
                $message,
                $metadata,
                $calculated,
                $fallbackIndex,
            );
        }

        $hasUsage = collect($calls)->contains(fn (array $call) => ! $call['usage_missing']);
        $totals = [
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'total_tokens' => 0,
            'cached_tokens' => 0,
            'cache_miss_tokens' => 0,
            'reasoning_tokens' => 0,
            'total_cost' => 0.0,
            'peak_calls' => 0,
            'off_peak_calls' => 0,
            'peak_cost' => 0.0,
            'off_peak_cost' => 0.0,
        ];

        foreach ($calls as $call) {
            $totals['prompt_tokens'] += $call['prompt_tokens'];
            $totals['completion_tokens'] += $call['completion_tokens'];
            $totals['total_tokens'] += $call['total_tokens'];
            $totals['cached_tokens'] += $call['cached_tokens'];
            $totals['cache_miss_tokens'] += $call['cache_miss_tokens'];
            $totals['reasoning_tokens'] += $call['reasoning_tokens'];
            $totals['total_cost'] += $call['total_cost'];

            if (($call['pricing_tier'] ?? 'off_peak') === 'peak') {
                $totals['peak_calls']++;
                $totals['peak_cost'] += $call['total_cost'];
            } else {
                $totals['off_peak_calls']++;
                $totals['off_peak_cost'] += $call['total_cost'];
            }
        }

        $totals['total_cost'] = round($totals['total_cost'], 12);
        $totals['peak_cost'] = round($totals['peak_cost'], 12);
        $totals['off_peak_cost'] = round($totals['off_peak_cost'], 12);

        return [
            'has_usage' => $hasUsage,
            'api_calls' => count($calls),
            'prompt_tokens' => $totals['prompt_tokens'],
            'completion_tokens' => $totals['completion_tokens'],
            'total_tokens' => $hasUsage ? $totals['total_tokens'] : null,
            'cached_tokens' => $totals['cached_tokens'],
            'cache_miss_tokens' => $totals['cache_miss_tokens'],
            'reasoning_tokens' => $totals['reasoning_tokens'],
            'total_cost' => $totals['total_cost'],
            'peak_calls' => $totals['peak_calls'],
            'off_peak_calls' => $totals['off_peak_calls'],
            'peak_cost' => $totals['peak_cost'],
            'off_peak_cost' => $totals['off_peak_cost'],
            'currency' => $currency,
            'cost_display' => $this->pricing->formatCost($totals['total_cost'], $currency),
            'calls' => $calls,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function callFromRecord(AiUsageRecord $record): array
    {
        $currency = $record->currency ?: $this->pricing->currency();
        $totalCost = (float) $record->total_cost;
        $tier = $record->pricing_tier ?: $this->pricing->tierFor($record->called_at);

        return [
            'call_index' => (int) $record->call_index,
            'kind' => $this->callKind($record->finish_reason),
            'kind_label' => $this->callKindLabel($record->finish_reason),
            'model' => (string) ($record->model ?? ''),
            'provider' => (string) ($record->provider ?? ''),
            'pricing_tier' => $tier,
            'tier_label' => $this->pricing->tierLabel($tier),
            'prompt_tokens' => (int) $record->prompt_tokens,
            'completion_tokens' => (int) $record->completion_tokens,
            'total_tokens' => (int) $record->total_tokens,
            'cached_tokens' => (int) $record->cached_tokens,
            'cache_miss_tokens' => (int) $record->cache_miss_tokens,
            'reasoning_tokens' => (int) $record->reasoning_tokens,
            'cache_hit_rate' => (float) $record->cache_hit_rate,
            'cache_miss_rate' => (float) $record->cache_miss_rate,
            'output_rate' => (float) $record->output_rate,
            'cache_hit_cost' => (float) $record->cache_hit_cost,
            'cache_miss_cost' => (float) $record->cache_miss_cost,
            'output_cost' => (float) $record->output_cost,
            'total_cost' => $totalCost,
            'currency' => $currency,
            'cost_display' => $this->pricing->formatCost($totalCost, $currency),
            'finish_reason' => $record->finish_reason,
            'usage_missing' => (bool) $record->usage_missing,
            'called_at' => $record->called_at,
            'duration_ms' => $record->duration_ms,
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $calculated
     * @return array<string, mixed>
     */
    private function callFromCalculated(AiMessage $message, array $metadata, array $calculated, int $callIndex): array
    {
        $finishReason = isset($metadata['finish_reason']) ? (string) $metadata['finish_reason'] : null;
        $currency = $calculated['currency'];
        $tier = (string) ($calculated['tier'] ?? 'off_peak');

        return [
            'call_index' => $callIndex,
            'kind' => $this->callKind($finishReason),
            'kind_label' => $this->callKindLabel($finishReason),
            'model' => (string) ($metadata['model'] ?? $message->conversation?->model ?? ''),
            'provider' => (string) ($metadata['provider'] ?? $message->conversation?->provider ?? ''),
            'pricing_tier' => $tier,
            'tier_label' => (string) ($calculated['tier_label'] ?? $this->pricing->tierLabel($tier)),
            'prompt_tokens' => $calculated['prompt_tokens'],
            'completion_tokens' => $calculated['completion_tokens'],
            'total_tokens' => $calculated['total_tokens'],
            'cached_tokens' => $calculated['cached_tokens'],
            'cache_miss_tokens' => $calculated['cache_miss_tokens'],
            'reasoning_tokens' => $calculated['reasoning_tokens'],
            'cache_hit_rate' => $calculated['cache_hit_rate'],
            'cache_miss_rate' => $calculated['cache_miss_rate'],
            'output_rate' => $calculated['output_rate'],
            'cache_hit_cost' => $calculated['cache_hit_cost'],
            'cache_miss_cost' => $calculated['cache_miss_cost'],
            'output_cost' => $calculated['output_cost'],
            'total_cost' => $calculated['total_cost'],
            'currency' => $currency,
            'cost_display' => $this->pricing->formatCost($calculated['total_cost'], $currency),
            'finish_reason' => $finishReason,
            'usage_missing' => ! $calculated['has_usage'],
            'called_at' => $message->created_at,
            'duration_ms' => null,
        ];
    }

    private function callKind(?string $finishReason): string
    {
        return $finishReason === 'tool_calls' ? 'tool_decision' : 'final_reply';
    }

    private function callKindLabel(?string $finishReason): string
    {
        return $finishReason === 'tool_calls' ? 'Tool decision' : 'Final reply';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function conversationTurns(AiConversation $conversation): array
    {
        $messages = $conversation->messages()->get();
        $turns = [];
        $current = null;

        foreach ($messages as $message) {
            if ($message->role === 'user') {
                if ($current !== null) {
                    $turns[] = $this->finalizeTurn($current);
                }

                $current = [
                    'prompt' => $message,
                    'assistants' => collect(),
                ];

                continue;
            }

            if ($current !== null && $message->role === 'assistant') {
                $current['assistants']->push($message);
            }
        }

        if ($current !== null) {
            $turns[] = $this->finalizeTurn($current);
        }

        return $turns;
    }

    /**
     * @param  array{prompt:AiMessage, assistants:Collection<int, AiMessage>}  $turn
     * @return array<string, mixed>
     */
    private function finalizeTurn(array $turn): array
    {
        $prompt = $turn['prompt'];
        $assistants = $turn['assistants'];
        $summary = $this->summarizeMessages($assistants);
        $response = null;
        $responseAt = null;

        foreach ($assistants as $assistant) {
            $text = trim((string) $assistant->content);

            if ($text !== '') {
                $response = $text;
                $responseAt = $assistant->created_at;
            }
        }

        return [
            'prompt_id' => (int) $prompt->id,
            'prompt' => trim((string) $prompt->content),
            'attachments_count' => count(is_array($prompt->attachments) ? $prompt->attachments : []),
            'created_at' => $prompt->created_at,
            'response' => $response,
            'response_at' => $responseAt,
            'usage' => $summary,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $turns
     * @return array<string, mixed>
     */
    public function summarizeTurns(array $turns): array
    {
        $totals = [
            'prompts' => count($turns),
            'api_calls' => 0,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'total_tokens' => 0,
            'cached_tokens' => 0,
            'cache_miss_tokens' => 0,
            'reasoning_tokens' => 0,
            'total_cost' => 0.0,
            'peak_calls' => 0,
            'off_peak_calls' => 0,
            'peak_cost' => 0.0,
            'off_peak_cost' => 0.0,
            'currency' => $this->pricing->currency(),
        ];

        foreach ($turns as $turn) {
            $usage = $turn['usage'] ?? [];

            if (! empty($usage['currency'])) {
                $totals['currency'] = $usage['currency'];
            }

            $totals['api_calls'] += (int) ($usage['api_calls'] ?? 0);
            $totals['prompt_tokens'] += (int) ($usage['prompt_tokens'] ?? 0);
            $totals['completion_tokens'] += (int) ($usage['completion_tokens'] ?? 0);
            $totals['total_tokens'] += (int) ($usage['total_tokens'] ?? 0);
            $totals['cached_tokens'] += (int) ($usage['cached_tokens'] ?? 0);
            $totals['cache_miss_tokens'] += (int) ($usage['cache_miss_tokens'] ?? 0);
            $totals['reasoning_tokens'] += (int) ($usage['reasoning_tokens'] ?? 0);
            $totals['total_cost'] += (float) ($usage['total_cost'] ?? 0);
            $totals['peak_calls'] += (int) ($usage['peak_calls'] ?? 0);
            $totals['off_peak_calls'] += (int) ($usage['off_peak_calls'] ?? 0);
            $totals['peak_cost'] += (float) ($usage['peak_cost'] ?? 0);
            $totals['off_peak_cost'] += (float) ($usage['off_peak_cost'] ?? 0);
        }

        $totals['total_cost'] = round($totals['total_cost'], 12);
        $totals['peak_cost'] = round($totals['peak_cost'], 12);
        $totals['off_peak_cost'] = round($totals['off_peak_cost'], 12);
        $totals['cost_display'] = $this->pricing->formatCost($totals['total_cost'], $totals['currency']);

        return $totals;
    }
}
