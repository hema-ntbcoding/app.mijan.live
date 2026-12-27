<?php

namespace App\Livewire\Panels\Admin\Prompts;

use App\Livewire\Panels\CorePanelComponent;
use App\Models\AiConversation;
use App\Services\Ai\AiPricingService;
use App\Services\Ai\AiUsageService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class AiConversationsPage extends CorePanelComponent
{
    use WithPagination;

    #[Url(as: 'q', history: true, keep: false)]
    public string $search = '';

    #[Url(as: 'c', history: true, keep: false)]
    public ?int $conversation = null;

    public int $perPage = 15;

    public function updatedSearch($value): void
    {
        $clean = strip_tags((string) $value);
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $this->search = trim(mb_substr($clean, 0, 120));
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function openConversation(int $conversationId): void
    {
        if (! AiConversation::query()->whereKey($conversationId)->exists()) {
            abort(404);
        }

        $this->conversation = $conversationId;
    }

    public function backToList(): void
    {
        $this->conversation = null;
    }

    public function render(AiUsageService $usageService, AiPricingService $pricing)
    {
        $currency = $pricing->currentRates()['currency'];

        if ($this->conversation !== null) {
            $selected = AiConversation::query()->with('user')->findOrFail($this->conversation);
            $turns = $usageService->conversationTurns($selected);
            $totals = $usageService->summarizeTurns($turns);

            return view('livewire.panels.admin.prompts.ai-conversations-page', [
                'selectedConversation' => $selected,
                'turns' => $turns,
                'totals' => $totals,
                'conversations' => null,
                'currency' => $totals['currency'] ?: $currency,
            ]);
        }

        $conversations = $this->filteredQuery()
            ->with('user')
            ->withCount(['messages as prompts_count' => fn ($query) => $query->where('role', 'user')])
            ->withCount('usageRecords as api_calls')
            ->withSum('usageRecords as prompt_tokens_sum', 'prompt_tokens')
            ->withSum('usageRecords as completion_tokens_sum', 'completion_tokens')
            ->withSum('usageRecords as total_tokens_sum', 'total_tokens')
            ->withSum('usageRecords as cached_tokens_sum', 'cached_tokens')
            ->withSum('usageRecords as cache_miss_tokens_sum', 'cache_miss_tokens')
            ->withSum('usageRecords as total_cost_sum', 'total_cost')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate($this->perPage);

        $conversations->setCollection($conversations->getCollection()->map(function (AiConversation $conversation) use ($pricing, $currency): array {
            $cost = (float) ($conversation->total_cost_sum ?? 0);

            return [
                'id' => (int) $conversation->id,
                'title' => (string) ($conversation->title ?? ''),
                'model' => (string) ($conversation->model ?? ''),
                'provider' => (string) ($conversation->provider ?? ''),
                'last_message_at' => $conversation->last_message_at,
                'trader' => $conversation->user ? [
                    'id' => $conversation->user->id,
                    'name' => $conversation->user->full_name,
                    'initials' => $conversation->user->initials,
                    'username' => $conversation->user->username,
                    'email' => $conversation->user->email,
                    'user_code' => $conversation->user->user_code,
                ] : null,
                'prompts_count' => (int) ($conversation->prompts_count ?? 0),
                'api_calls' => (int) ($conversation->api_calls ?? 0),
                'prompt_tokens' => (int) ($conversation->prompt_tokens_sum ?? 0),
                'completion_tokens' => (int) ($conversation->completion_tokens_sum ?? 0),
                'total_tokens' => (int) ($conversation->total_tokens_sum ?? 0),
                'cached_tokens' => (int) ($conversation->cached_tokens_sum ?? 0),
                'cache_miss_tokens' => (int) ($conversation->cache_miss_tokens_sum ?? 0),
                'total_cost' => $cost,
                'currency' => $currency,
                'cost_display' => $pricing->formatCost($cost, $currency),
            ];
        }));

        return view('livewire.panels.admin.prompts.ai-conversations-page', [
            'selectedConversation' => null,
            'turns' => [],
            'totals' => null,
            'conversations' => $conversations,
            'currency' => $currency,
        ]);
    }

    /**
     * @return Builder<AiConversation>
     */
    protected function filteredQuery(): Builder
    {
        $query = AiConversation::query();

        $clean = trim((string) $this->search);

        if ($clean !== '') {
            $like = '%'.$clean.'%';

            $query->where(function ($sub) use ($like) {
                $sub->where('title', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like) {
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
}
