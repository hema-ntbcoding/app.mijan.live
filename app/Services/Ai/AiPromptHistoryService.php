<?php

namespace App\Services\Ai;

use App\Models\AiMessage;
use App\Models\AiUsageRecord;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Admin-facing prompt history: one row per user prompt paired with the final
 * assistant reply, tool usage, token/cost accounting and trader details for that turn.
 */
class AiPromptHistoryService
{
    public function __construct(
        private readonly AiUsageService $usageService,
        private readonly AiPricingService $pricingService,
    ) {}

    public function paginate(string $search = '', int $perPage = 10, string $range = 'all'): LengthAwarePaginator
    {
        $perPage = max(1, min($perPage, 50));

        $paginator = $this->filteredQuery($search, $range)
            ->with(['conversation.user'])
            ->select(['id', 'ai_conversation_id', 'role', 'content', 'attachments', 'created_at'])
            ->orderByDesc('id')
            ->paginate($perPage);

        $paginator->setCollection($this->hydrate($paginator->getCollection()));

        return $paginator;
    }

    /**
     * Stats follow the active search/range so every top card reflects the matches.
     *
     * @return array{total_prompts: int, unique_users: int, today_prompts: int, last_prompt_at: mixed, api_calls:int, peak_calls:int, off_peak_calls:int, prompt_tokens:int, completion_tokens:int, total_tokens:int, cached_tokens:int, cache_miss_tokens:int, reasoning_tokens:int, total_cost:float, currency:string, cost_display:string}
     */
    public function stats(string $search = '', string $range = 'all'): array
    {
        $base = $this->filteredQuery($search, $range);

        $uniqueRow = (clone $base)
            ->join('ai_conversations', 'ai_conversations.id', '=', 'ai_messages.ai_conversation_id')
            ->selectRaw('count(distinct ai_conversations.user_id) as aggregate')
            ->first();

        $usageBase = AiUsageRecord::query()
            ->whereIn('ai_user_message_id', (clone $base)->select('ai_messages.id'));

        $usage = (clone $usageBase)
            ->selectRaw('count(*) as api_calls')
            ->selectRaw("coalesce(sum(case when pricing_tier = 'peak' then 1 else 0 end), 0) as peak_calls")
            ->selectRaw('coalesce(sum(prompt_tokens), 0) as prompt_tokens')
            ->selectRaw('coalesce(sum(completion_tokens), 0) as completion_tokens')
            ->selectRaw('coalesce(sum(total_tokens), 0) as total_tokens')
            ->selectRaw('coalesce(sum(cached_tokens), 0) as cached_tokens')
            ->selectRaw('coalesce(sum(cache_miss_tokens), 0) as cache_miss_tokens')
            ->selectRaw('coalesce(sum(reasoning_tokens), 0) as reasoning_tokens')
            ->selectRaw('coalesce(sum(total_cost), 0) as total_cost')
            ->first();

        $currency = $this->pricingService->currency();
        $cost = round((float) ($usage->total_cost ?? 0), 12);

        return [
            'total_prompts' => (clone $base)->count(),
            'unique_users' => (int) ($uniqueRow->aggregate ?? 0),
            'today_prompts' => (clone $base)->whereDate('ai_messages.created_at', now('UTC')->toDateString())->count(),
            'last_prompt_at' => (clone $base)->max('ai_messages.created_at'),
            'api_calls' => (int) ($usage->api_calls ?? 0),
            'peak_calls' => (int) ($usage->peak_calls ?? 0),
            'off_peak_calls' => max(0, (int) ($usage->api_calls ?? 0) - (int) ($usage->peak_calls ?? 0)),
            'prompt_tokens' => (int) ($usage->prompt_tokens ?? 0),
            'completion_tokens' => (int) ($usage->completion_tokens ?? 0),
            'total_tokens' => (int) ($usage->total_tokens ?? 0),
            'cached_tokens' => (int) ($usage->cached_tokens ?? 0),
            'cache_miss_tokens' => (int) ($usage->cache_miss_tokens ?? 0),
            'reasoning_tokens' => (int) ($usage->reasoning_tokens ?? 0),
            'total_cost' => $cost,
            'currency' => $currency,
            'cost_display' => $this->pricingService->formatCost($cost, $currency),
        ];
    }

    /**
     * @return Builder<AiMessage>
     */
    protected function filteredQuery(string $search = '', string $range = 'all'): Builder
    {
        $query = AiMessage::query()
            ->where('ai_messages.role', 'user')
            ->whereHas('conversation');

        if ($range === 'today') {
            $query->where('ai_messages.created_at', '>=', now('UTC')->startOfDay());
        } elseif ($range === '7d') {
            $query->where('ai_messages.created_at', '>=', now('UTC')->subDays(6)->startOfDay());
        } elseif ($range === '30d') {
            $query->where('ai_messages.created_at', '>=', now('UTC')->subDays(29)->startOfDay());
        }

        foreach ($this->searchTokens($search) as $token) {
            $like = '%'.$token.'%';

            $query->where(function ($sub) use ($like) {
                $sub->where('ai_messages.content', 'like', $like)
                    ->orWhereHas('conversation.user', function ($userQuery) use ($like) {
                        $userQuery->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('username', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('user_code', 'like', $like);
                    });
            });
        }

        return $query;
    }

    /**
     * @return array<int, string>
     */
    protected function searchTokens(string $search): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($search)) ?? '');

        if ($clean === '') {
            return [];
        }

        $tokens = array_values(array_filter(explode(' ', mb_strtolower($clean))));

        return array_slice($tokens, 0, 6);
    }

    /**
     * @param  Collection<int, AiMessage>  $prompts
     * @return Collection<int, array<string, mixed>>
     */
    protected function hydrate(Collection $prompts): Collection
    {
        if ($prompts->isEmpty()) {
            return collect();
        }

        $conversationIds = $prompts->pluck('ai_conversation_id')->unique()->values();
        $minId = (int) $prompts->min('id');

        $messagesByConversation = AiMessage::query()
            ->whereIn('ai_conversation_id', $conversationIds)
            ->where('id', '>=', $minId)
            ->orderBy('id')
            ->get(['id', 'ai_conversation_id', 'role', 'content', 'metadata', 'created_at'])
            ->groupBy('ai_conversation_id');

        return $prompts->map(function (AiMessage $message) use ($messagesByConversation): array {
            $conversation = $message->conversation;
            $trader = $conversation?->user;
            $conversationMessages = $messagesByConversation->get($message->ai_conversation_id, collect());

            $after = [];
            $seenSelf = false;

            foreach ($conversationMessages as $item) {
                if (! $seenSelf) {
                    if ((int) $item->id === (int) $message->id) {
                        $seenSelf = true;
                    }

                    continue;
                }

                if ($item->role === 'user') {
                    break;
                }

                $after[] = $item;
            }

            $response = null;
            $responseMessage = null;
            $toolCounts = [];
            $toolMessageCounts = [];

            foreach ($after as $item) {
                $meta = is_array($item->metadata) ? $item->metadata : [];

                if ($item->role === 'tool') {
                    $name = trim((string) ($meta['name'] ?? ''));

                    if ($name !== '') {
                        $toolMessageCounts[$name] = ($toolMessageCounts[$name] ?? 0) + 1;
                    }

                    continue;
                }

                if ($item->role !== 'assistant') {
                    continue;
                }

                foreach ((array) ($meta['tool_calls'] ?? []) as $call) {
                    $name = trim((string) data_get($call, 'function.name', ''));

                    if ($name !== '') {
                        $toolCounts[$name] = ($toolCounts[$name] ?? 0) + 1;
                    }
                }

                $text = trim((string) $item->content);

                if ($text !== '') {
                    $response = $text;
                    $responseMessage = $item;
                }
            }

            if ($toolCounts === []) {
                $toolCounts = $toolMessageCounts;
            }

            $attachments = is_array($message->attachments) ? $message->attachments : [];
            $responseMeta = $responseMessage && is_array($responseMessage->metadata) ? $responseMessage->metadata : [];
            $assistantMessages = collect($after)
                ->filter(fn ($item) => $item->role === 'assistant')
                ->values();
            $usageSummary = $this->usageService->summarizeMessages($assistantMessages);

            return [
                'id' => (int) $message->id,
                'conversation_id' => (int) $message->ai_conversation_id,
                'conversation_title' => (string) ($conversation?->title ?? ''),
                'prompt' => trim((string) $message->content),
                'attachments_count' => count($attachments),
                'created_at' => $message->created_at,
                'trader' => $trader ? [
                    'id' => $trader->id,
                    'name' => $trader->full_name,
                    'initials' => $trader->initials,
                    'username' => $trader->username,
                    'email' => $trader->email,
                    'user_code' => $trader->user_code,
                ] : null,
                'response' => $response,
                'has_response' => $response !== null,
                'response_at' => $responseMessage?->created_at,
                'model' => (string) ($responseMeta['model'] ?? $conversation?->model ?? ''),
                'total_tokens' => $usageSummary['total_tokens'],
                'prompt_tokens' => $usageSummary['prompt_tokens'],
                'completion_tokens' => $usageSummary['completion_tokens'],
                'cached_tokens' => $usageSummary['cached_tokens'],
                'cache_miss_tokens' => $usageSummary['cache_miss_tokens'],
                'reasoning_tokens' => $usageSummary['reasoning_tokens'],
                'api_calls' => $usageSummary['api_calls'],
                'total_cost' => $usageSummary['total_cost'],
                'currency' => $usageSummary['currency'],
                'cost_display' => $usageSummary['cost_display'],
                'usage_calls' => $usageSummary['calls'],
                'tools' => $toolCounts,
            ];
        })->values();
    }
}
