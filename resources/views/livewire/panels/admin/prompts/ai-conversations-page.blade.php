<x-page-container>
    <x-panel-hero
        tone="violet"
        badge="AI Usage"
        title="AI Conversations"
        subtitle="Conversation-wise DeepSeek token usage and estimated cost. Har conversation ke andar message-wise cost aur per-API-call breakdown dekho."
    >
        <x-slot:icon>
            <x-heroicon-o-chat-bubble-left-right class="h-5 w-5" />
        </x-slot:icon>
        <x-slot:actions>
            <a href="{{ route('admin.ai-prompts') }}" wire:navigate.hover
               class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-command-line class="h-4 w-4" />
                AI Prompts
            </a>
            <a href="{{ route('admin.integrations.ai') }}" wire:navigate.hover
               class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-sparkles class="h-4 w-4" />
                AI Settings
            </a>
        </x-slot:actions>
    </x-panel-hero>

    @if ($selectedConversation)
        @php
            $trader = $selectedConversation->user;
        @endphp

        <div data-ai-conversation-detail="{{ $selectedConversation->id }}">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex min-w-0 items-center gap-3">
                    <a href="{{ route('admin.ai-conversations') }}" wire:navigate.hover
                       class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                       aria-label="Back to conversations" title="Back to conversations">
                        <x-heroicon-o-arrow-left class="h-4 w-4" />
                    </a>
                    @if ($trader)
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-tr from-violet-600 to-indigo-500 text-[11px] font-black text-white shadow-sm">
                            {{ $trader->initials }}
                        </span>
                    @else
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-200 text-xs font-black text-slate-500 dark:bg-slate-800 dark:text-slate-400">?</span>
                    @endif
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <h2 class="truncate text-sm font-black text-slate-900 dark:text-white">{{ $selectedConversation->title ?: 'Untitled conversation' }}</h2>
                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[9px] font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">#{{ $selectedConversation->id }}</span>
                        </div>
                        <p class="mt-0.5 truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">
                            {{ $trader?->full_name ?? 'Deleted trader' }}
                            @if ($trader)
                                · {{ $trader->email }} · <span class="font-mono">{{ $trader->user_code }}</span>
                            @endif
                            @if ($selectedConversation->model)
                                · <span class="font-mono">{{ $selectedConversation->model }}</span>
                            @endif
                        </p>
                    </div>
                </div>
                <p class="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                    <x-heroicon-o-clock class="h-3 w-3" />
                    Last activity: <x-timezone :value="$selectedConversation->last_message_at" :relative="true" />
                </p>
            </div>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" data-ai-conversation-totals>
                <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Prompts</p>
                    <p class="mt-1 font-mono text-lg font-black text-slate-900 dark:text-white" data-ai-conversation-stat="prompts">{{ number_format($totals['prompts']) }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">API Calls</p>
                    <p class="mt-1 font-mono text-lg font-black text-slate-900 dark:text-white" data-ai-conversation-stat="api-calls">{{ number_format($totals['api_calls']) }}</p>
                    <p class="mt-0.5 text-[10px] font-medium text-slate-400">Peak {{ number_format($totals['peak_calls'] ?? 0) }} · Off-peak {{ number_format($totals['off_peak_calls'] ?? 0) }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total Tokens</p>
                    <p class="mt-1 font-mono text-lg font-black text-slate-900 dark:text-white" data-ai-conversation-stat="total-tokens">{{ number_format($totals['total_tokens']) }}</p>
                    <p class="mt-0.5 text-[10px] font-medium text-slate-400">In {{ number_format($totals['prompt_tokens']) }} · cached {{ number_format($totals['cached_tokens']) }} · out {{ number_format($totals['completion_tokens']) }}</p>
                </div>
                <div class="rounded-2xl border border-emerald-200/70 bg-emerald-50/60 p-3.5 shadow-sm dark:border-emerald-500/20 dark:bg-emerald-500/[0.08]">
                    <p class="text-[10px] font-black uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Estimated Cost</p>
                    <p class="mt-1 font-mono text-lg font-black text-emerald-700 dark:text-emerald-300" data-ai-conversation-stat="total-cost">{{ $totals['cost_display'] }}</p>
                    <p class="mt-0.5 text-[10px] font-medium text-emerald-700/70 dark:text-emerald-300/70">Cache hit {{ number_format($totals['cached_tokens']) }} · miss {{ number_format($totals['cache_miss_tokens']) }}</p>
                </div>
            </div>

            <div class="space-y-3" data-ai-conversation-turns>
                @forelse ($turns as $turn)
                    @php
                        $usage = $turn['usage'];
                    @endphp
                    <article class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900" data-ai-conversation-turn="{{ $turn['prompt_id'] }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[9px] font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">Prompt #{{ $turn['prompt_id'] }}</span>
                                <span class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[9px] font-bold text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400">
                                    {{ number_format((int) ($usage['total_tokens'] ?? 0)) }} tokens
                                </span>
                                <span class="inline-flex items-center gap-1 rounded-lg border border-amber-200/70 bg-amber-50 px-1.5 py-0.5 text-[9px] font-black text-amber-700 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                                    {{ $usage['api_calls'] ?? 0 }} {{ ($usage['api_calls'] ?? 0) === 1 ? 'API call' : 'API calls' }}
                                </span>
                                <span class="inline-flex items-center gap-1 rounded-lg border border-emerald-200/70 bg-emerald-50 px-1.5 py-0.5 text-[9px] font-black text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300" data-ai-turn-cost="{{ $usage['total_cost'] ?? 0 }}">
                                    {{ $usage['cost_display'] ?? '—' }}
                                </span>
                            </div>
                            <span class="text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                <x-timezone :value="$turn['created_at']" format="DD MMM YYYY, hh:mm A" />
                            </span>
                        </div>

                        <div class="mt-3 grid gap-2.5 lg:grid-cols-2">
                            <div class="rounded-2xl border border-blue-100/80 bg-blue-50/40 p-3 dark:border-blue-500/15 dark:bg-blue-500/[0.06]">
                                <span class="flex items-center gap-1 text-[9px] font-black uppercase tracking-[0.14em] text-blue-600 dark:text-blue-400">
                                    <x-heroicon-o-user class="h-3 w-3" /> Prompt
                                </span>
                                <p class="mt-1.5 whitespace-pre-wrap break-words text-[12px] font-medium leading-relaxed text-slate-700 dark:text-slate-200">{{ $turn['prompt'] !== '' ? $turn['prompt'] : 'Image reference sent without text.' }}</p>
                            </div>
                            <div class="rounded-2xl border border-emerald-100/80 bg-emerald-50/40 p-3 dark:border-emerald-500/15 dark:bg-emerald-500/[0.06]">
                                <span class="flex items-center gap-1 text-[9px] font-black uppercase tracking-[0.14em] text-emerald-600 dark:text-emerald-400">
                                    <x-heroicon-o-sparkles class="h-3 w-3" /> Response
                                </span>
                                @if ($turn['response'] !== null)
                                    <p class="mt-1.5 whitespace-pre-wrap break-words text-[12px] font-medium leading-relaxed text-slate-700 dark:text-slate-200">{{ $turn['response'] }}</p>
                                @else
                                    <p class="mt-1.5 text-[11px] font-bold text-amber-700 dark:text-amber-300">No response saved — request interrupted before a reply was delivered.</p>
                                @endif
                            </div>
                        </div>

                        @if (!empty($usage['calls']))
                            <div class="mt-3">
                                <p class="mb-1.5 text-[9px] font-black uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">DeepSeek API call breakdown</p>
                                @include('livewire.panels.admin.prompts._usage-breakdown', ['calls' => $usage['calls']])
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="rounded-2xl border border-slate-200/80 bg-white px-4 py-10 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <p class="text-sm font-black text-slate-800 dark:text-white">No prompts in this conversation</p>
                    </div>
                @endforelse
            </div>
        </div>
    @else
        <div data-ai-conversations-page>
            <x-panel-card title="Conversations" subtitle="Latest active conversations first. Click a conversation to see message-wise cost.">
                <x-slot:icon>
                    <x-heroicon-o-chat-bubble-left-right class="h-4 w-4" />
                </x-slot:icon>

                <x-slot:actions>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300" data-ai-conversation-total="{{ $conversations->total() }}">
                        {{ number_format($conversations->total()) }} {{ $conversations->total() === 1 ? 'conversation' : 'conversations' }}
                    </span>
                </x-slot:actions>

                <div class="border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                    <div class="relative w-full sm:max-w-xl">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400 dark:text-slate-500">
                            <x-heroicon-o-magnifying-glass class="h-4 w-4" />
                        </span>
                        <input type="search" wire:model.live.debounce.250ms="search" data-ai-conversation-search
                               placeholder="Search conversation title or trader name, email, username, user code…"
                               autocomplete="off" spellcheck="false" aria-label="Search conversations"
                               class="h-10 w-full rounded-xl border border-slate-200 bg-white pr-10 pl-9 text-xs font-semibold text-slate-800 shadow-2xs outline-none transition placeholder:font-medium placeholder:text-slate-400 focus:border-violet-500 focus:ring-4 focus:ring-violet-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-violet-400" />
                        @if ($search !== '')
                            <button type="button" wire:click="clearSearch" aria-label="Clear search" title="Clear search"
                                    class="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-slate-400 transition hover:text-slate-700 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        @endif
                    </div>
                </div>

                @if ($conversations->isEmpty())
                    <div class="flex flex-col items-center justify-center px-4 py-12 text-center" data-ai-conversation-empty>
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-violet-50 text-violet-500 ring-1 ring-violet-100 ring-inset dark:bg-violet-500/10 dark:text-violet-400 dark:ring-violet-500/20">
                            <x-heroicon-o-chat-bubble-left-right class="h-5 w-5" />
                        </span>
                        <p class="mt-3 text-sm font-black text-slate-800 dark:text-white">{{ $search !== '' ? 'No conversations found' : 'No conversations yet' }}</p>
                        <p class="mt-1 max-w-md text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                            {{ $search !== '' ? 'Different title, trader name, username, email or user code try karo.' : 'Trader Bot conversations will appear here with their token usage and estimated cost.' }}
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-[780px] w-full table-fixed text-left text-xs">
                            <colgroup>
                                <col style="width: 33%">
                                <col style="width: 22%">
                                <col style="width: 13%">
                                <col style="width: 15%">
                                <col style="width: 13%">
                                <col style="width: 4%">
                            </colgroup>
                            <thead class="bg-slate-50 text-[10px] font-black uppercase tracking-wider text-slate-400 dark:bg-slate-800/60 dark:text-slate-500">
                                <tr>
                                    <th class="whitespace-nowrap px-3 py-2.5">Conversation</th>
                                    <th class="whitespace-nowrap px-3 py-2.5">Trader</th>
                                    <th class="whitespace-nowrap px-3 py-2.5 text-right">Usage</th>
                                    <th class="whitespace-nowrap px-3 py-2.5 text-right">Total Tokens</th>
                                    <th class="whitespace-nowrap px-3 py-2.5 text-right">Estimated Cost</th>
                                    <th class="whitespace-nowrap px-3 py-2.5 text-right"><span class="sr-only">Open</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach ($conversations as $conversation)
                                    <tr data-ai-conversation-row="{{ $conversation['id'] }}" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                                        <td class="px-3 py-3">
                                            <button type="button" wire:click="openConversation({{ $conversation['id'] }})" data-ai-conversation-open="{{ $conversation['id'] }}"
                                                    class="block w-full cursor-pointer truncate text-left text-xs font-black text-slate-900 underline decoration-transparent underline-offset-2 transition hover:text-violet-700 hover:decoration-violet-400 dark:text-white dark:hover:text-violet-300"
                                                    title="{{ $conversation['title'] !== '' ? $conversation['title'] : 'Untitled conversation' }}">
                                                {{ $conversation['title'] !== '' ? $conversation['title'] : 'Untitled conversation' }}
                                            </button>
                                            <p class="mt-0.5 flex min-w-0 items-center gap-1.5 truncate text-[9px] font-medium text-slate-400 dark:text-slate-500">
                                                <span class="shrink-0 rounded-md bg-slate-100 px-1.5 py-0.5 font-mono font-bold dark:bg-slate-800">#{{ $conversation['id'] }}</span>
                                                @if ($conversation['model'] !== '')
                                                    <span class="truncate font-mono">{{ $conversation['model'] }}</span>
                                                @endif
                                                @if ($conversation['last_message_at'])
                                                    <span class="shrink-0">·</span>
                                                    <span class="truncate"><x-timezone :value="$conversation['last_message_at']" :relative="true" /></span>
                                                @endif
                                            </p>
                                        </td>
                                        <td class="px-3 py-3">
                                            @if ($conversation['trader'])
                                                <div class="flex min-w-0 items-center gap-2">
                                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gradient-to-tr from-violet-600 to-indigo-500 text-[9px] font-black text-white">{{ $conversation['trader']['initials'] }}</span>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="truncate text-[11px] font-black text-slate-800 dark:text-slate-100" title="{{ $conversation['trader']['name'] }}">{{ $conversation['trader']['name'] }}</p>
                                                        <p class="truncate text-[9px] font-medium text-slate-400 dark:text-slate-500" title="{{ $conversation['trader']['email'] }}">{{ $conversation['trader']['email'] }}</p>
                                                    </div>
                                                </div>
                                            @else
                                                <span class="text-[10px] font-bold text-slate-400">Deleted trader</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right">
                                            <p class="font-mono text-[11px] font-black text-slate-700 dark:text-slate-200">{{ number_format($conversation['api_calls']) }} calls</p>
                                            <p class="text-[9px] font-medium text-slate-400 dark:text-slate-500">{{ number_format($conversation['prompts_count']) }} {{ $conversation['prompts_count'] === 1 ? 'prompt' : 'prompts' }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right">
                                            <span class="font-mono text-[11px] font-black text-slate-800 dark:text-slate-100">{{ number_format($conversation['total_tokens']) }}</span>
                                            <p class="text-[9px] font-medium text-slate-400 dark:text-slate-500">in {{ number_format($conversation['prompt_tokens']) }} · out {{ number_format($conversation['completion_tokens']) }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right font-mono text-[11px] font-black text-emerald-700 dark:text-emerald-300" data-ai-conversation-cost="{{ $conversation['total_cost'] }}">{{ $conversation['cost_display'] }}</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right">
                                            <button type="button" wire:click="openConversation({{ $conversation['id'] }})"
                                                    aria-label="Open conversation #{{ $conversation['id'] }} cost" title="Open conversation cost"
                                                    class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:border-violet-300 hover:text-violet-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 dark:hover:border-violet-500/40 dark:hover:text-violet-300">
                                                <x-heroicon-o-arrow-right class="h-3.5 w-3.5" />
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-col gap-2 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                        <p class="text-[10px] font-bold text-slate-400 dark:text-slate-500">
                            Showing {{ $conversations->firstItem() ?? 0 }}–{{ $conversations->lastItem() ?? 0 }} of {{ number_format($conversations->total()) }}
                        </p>
                        @if ($conversations->hasPages())
                            <div data-ai-conversation-pagination>
                                {{ $conversations->links(data: ['scrollTo' => false]) }}
                            </div>
                        @endif
                    </div>
                @endif
            </x-panel-card>
        </div>
    @endif
</x-page-container>
