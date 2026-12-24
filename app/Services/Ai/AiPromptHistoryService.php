<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Admin-facing prompt history: one row per user prompt paired with the final
 * assistant reply, tool usage and trader details for that conversation turn.
 */
class AiPromptHistoryService
{
    public function paginate(string $search = '', int $perPage = 10): LengthAwarePaginator
    {
        $perPage = max(1, min($perPage, 50));
        $tokens = $this->searchTokens($search);

        $query = AiMessage::query()
            ->where('role', 'user')
            ->whereHas('conversation')
            ->with(['conversation.user'])
            ->select(['id', 'ai_conversation_id', 'role', 'content', 'attachments', 'created_at']);

        foreach ($tokens as $token) {
            $like = '%'.$token.'%';

            $query->where(function ($sub) use ($like) {
                $sub->where('content', 'like', $like)
                    ->orWhereHas('conversation.user', function ($userQuery) use ($like) {
                        $userQuery->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('username', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('user_code', 'like', $like);
                    });
            });
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);
        $paginator->setCollection($this->hydrate($paginator->getCollection()));

        return $paginator;
    }

    /**
     * @return array{total_prompts: int, unique_users: int, today_prompts: int, last_prompt_at: mixed}
     */
    public function stats(): array
    {
        $base = AiMessage::query()->where('role', 'user')->whereHas('conversation');

        return [
            'total_prompts' => (clone $base)->count(),
            'unique_users' => AiConversation::query()
                ->whereHas('messages', fn ($query) => $query->where('role', 'user'))
                ->distinct()
                ->count('user_id'),
            'today_prompts' => (clone $base)->whereDate('created_at', today())->count(),
            'last_prompt_at' => (clone $base)->max('created_at'),
        ];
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
            $usage = is_array($responseMeta['usage'] ?? null) ? $responseMeta['usage'] : [];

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
                'total_tokens' => isset($usage['total_tokens']) ? (int) $usage['total_tokens'] : null,
                'tools' => $toolCounts,
            ];
        })->values();
    }
}
