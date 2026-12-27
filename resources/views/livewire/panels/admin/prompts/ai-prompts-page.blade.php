<x-page-container>
    <x-panel-hero
        tone="violet"
        badge="AI Activity"
        title="AI Prompt History"
        subtitle="See every prompt sent to Trader Bot and the exact response delivered — live search by trader name, username, email, user code or prompt."
    >
        <x-slot:icon>
            <x-heroicon-o-chat-bubble-left-ellipsis class="h-5 w-5" />
        </x-slot:icon>
        <x-slot:actions>
            <a href="{{ route('admin.integrations.ai') }}" wire:navigate.hover
               class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-sparkles class="h-4 w-4" />
                AI Settings
            </a>
        </x-slot:actions>
    </x-panel-hero>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3" data-ai-prompt-stats>
        <div class="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-500/10 text-violet-600 ring-1 ring-violet-500/20 ring-inset dark:text-violet-400">
                <x-heroicon-o-chat-bubble-left-ellipsis class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-black uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Total Prompts</p>
                <p class="mt-0.5 text-xl font-black leading-none text-slate-900 dark:text-white" data-ai-prompt-stat="total">{{ number_format($stats['total_prompts']) }}</p>
                <p class="mt-1 truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">{{ $search !== '' ? 'Matching current search' : 'All-time Trader Bot prompts' }}</p>
            </div>
        </div>

        <div class="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-500/10 text-blue-600 ring-1 ring-blue-500/20 ring-inset dark:text-blue-400">
                <x-heroicon-o-users class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-black uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Users Prompted</p>
                <p class="mt-0.5 text-xl font-black leading-none text-slate-900 dark:text-white" data-ai-prompt-stat="users">{{ number_format($stats['unique_users']) }}</p>
                <p class="mt-1 truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">{{ $search !== '' ? 'Unique accounts in matches' : 'Unique accounts who asked AI' }}</p>
            </div>
        </div>

        <div class="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                <x-heroicon-o-clock class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-black uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Today</p>
                <p class="mt-0.5 text-xl font-black leading-none text-slate-900 dark:text-white" data-ai-prompt-stat="today">{{ number_format($stats['today_prompts']) }}</p>
                <p class="mt-1 truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">
                    @if ($stats['last_prompt_at'])
                        Last: <x-timezone :value="$stats['last_prompt_at']" :relative="true" />
                    @else
                        {{ $search !== '' ? 'No matching prompts' : 'No prompts yet' }}
                    @endif
                </p>
            </div>
        </div>

        <div class="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-500/10 text-amber-600 ring-1 ring-amber-500/20 ring-inset dark:text-amber-400">
                <x-heroicon-o-cpu-chip class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-black uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">API Calls</p>
                <p class="mt-0.5 text-xl font-black leading-none text-slate-900 dark:text-white" data-ai-prompt-stat="api-calls">{{ number_format($stats['api_calls']) }}</p>
                <p class="mt-1 truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">Peak {{ number_format($stats['peak_calls'] ?? 0) }} · Off-peak {{ number_format($stats['off_peak_calls'] ?? 0) }}</p>
            </div>
        </div>

        <div class="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600 ring-1 ring-sky-500/20 ring-inset dark:text-sky-400">
                <x-heroicon-o-chart-bar class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-black uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Total Tokens</p>
                <p class="mt-0.5 text-xl font-black leading-none text-slate-900 dark:text-white" data-ai-prompt-stat="total-tokens">{{ number_format($stats['total_tokens']) }}</p>
                <p class="mt-1 truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">
                    In {{ number_format($stats['prompt_tokens']) }} · cached {{ number_format($stats['cached_tokens']) }} · out {{ number_format($stats['completion_tokens']) }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/20 ring-inset dark:text-emerald-400">
                <x-heroicon-o-banknotes class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-black uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Total Estimated Cost</p>
                <p class="mt-0.5 text-xl font-black leading-none text-slate-900 dark:text-white" data-ai-prompt-stat="total-cost">{{ $stats['cost_display'] }}</p>
                <p class="mt-1 truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">
                    <a href="{{ route('admin.integrations.ai') }}" wire:navigate.hover class="underline decoration-dotted underline-offset-2 hover:text-violet-600 dark:hover:text-violet-300">Rates set in AI Settings</a>
                </p>
            </div>
        </div>
    </div>

    <div data-ai-prompts-page>
        <x-panel-card title="Prompt History" subtitle="Latest prompts first — search updates live as you type.">
            <x-slot:icon>
                <x-heroicon-o-command-line class="h-4 w-4" />
            </x-slot:icon>

            <x-slot:actions>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
                      data-ai-prompt-total="{{ $prompts->total() }}">
                    {{ number_format($prompts->total()) }} {{ $prompts->total() === 1 ? 'prompt' : 'prompts' }}
                </span>
                <span wire:loading.class.remove="hidden" wire:loading.class="inline-flex" wire:target="search,gotoPage,nextPage,previousPage,clearSearch"
                      class="hidden items-center gap-1.5 text-[10px] font-bold text-violet-600 dark:text-violet-400">
                    <span class="h-3 w-3 animate-spin rounded-full border-2 border-violet-200 border-t-violet-600 dark:border-violet-500/30 dark:border-t-violet-400"></span>
                    Searching…
                </span>
            </x-slot:actions>

            <div class="border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <div class="relative w-full sm:max-w-xl">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400 dark:text-slate-500">
                        <x-heroicon-o-magnifying-glass class="h-4 w-4" />
                    </span>
                    <input
                        type="search"
                        wire:model.live.debounce.250ms="search"
                        data-ai-prompt-search
                        placeholder="Search trader name, username, email, user code or prompt…"
                        autocomplete="off"
                        spellcheck="false"
                        aria-label="Search prompt history"
                        class="h-10 w-full rounded-xl border border-slate-200 bg-white pr-10 pl-9 text-xs font-semibold text-slate-800 shadow-2xs outline-none transition placeholder:font-medium placeholder:text-slate-400 focus:border-violet-500 focus:ring-4 focus:ring-violet-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-violet-400"
                    />
                    @if ($search !== '')
                        <button type="button" wire:click="clearSearch" data-ai-prompt-search-clear aria-label="Clear search" title="Clear search"
                                class="absolute inset-y-0 right-0 flex w-10 items-center justify-center text-slate-400 transition hover:text-slate-700 dark:hover:text-slate-200">
                            <x-heroicon-o-x-mark class="h-4 w-4" />
                        </button>
                    @endif
                </div>
                <select wire:model.live="range" data-ai-prompt-range aria-label="Date range filter"
                        class="h-10 w-full shrink-0 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 outline-none transition focus:border-violet-500 focus:ring-4 focus:ring-violet-500/10 sm:w-44 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-200">
                    <option value="all">All time (UTC)</option>
                    <option value="today">Today (UTC)</option>
                    <option value="7d">Last 7 days</option>
                    <option value="30d">Last 30 days</option>
                </select>
                </div>
                @if ($search !== '')
                    <p class="mt-2 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                        Showing matches for <span class="font-black text-violet-600 dark:text-violet-400">“{{ $search }}”</span> across trader names, usernames, emails, user codes and prompts.
                    </p>
                @endif
            </div>

            <div class="relative">
                <div wire:loading.class.remove="hidden" wire:loading.class="flex" wire:target="search,gotoPage,nextPage,previousPage,clearSearch"
                     class="hidden pointer-events-none absolute inset-0 z-10 items-center justify-center gap-2 bg-white/65 backdrop-blur-[1px] dark:bg-slate-900/65">
                    <span class="h-5 w-5 animate-spin rounded-full border-2 border-violet-200 border-t-violet-600 dark:border-slate-700 dark:border-t-violet-400"></span>
                    <span class="text-[11px] font-black uppercase tracking-wider text-violet-700 dark:text-violet-300">Searching prompts…</span>
                </div>

                <div class="divide-y divide-slate-100 dark:divide-slate-800/70">
                    @forelse ($prompts as $prompt)
                        @php
                            $promptText = $prompt['prompt'];
                            $promptDisplay = $promptText !== '' ? $promptText : 'Image reference sent without text.';
                            $responseText = $prompt['response'] ?? '';
                            $trader = $prompt['trader'];
                            $isLong = mb_strlen($promptDisplay) > 210 || mb_strlen((string) $responseText) > 260;
                        @endphp

                        <article wire:key="ai-prompt-{{ $prompt['id'] }}"
                                 data-ai-prompt-row="{{ $prompt['id'] }}"
                                 x-data="{ expanded: false }"
                                 class="p-4 transition-colors hover:bg-slate-50/70 dark:hover:bg-slate-800/25">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    @if ($trader)
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-tr from-violet-600 to-indigo-500 text-[11px] font-black text-white shadow-sm">
                                            {{ $trader['initials'] }}
                                        </span>
                                    @else
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-200 text-xs font-black text-slate-500 dark:bg-slate-800 dark:text-slate-400">?</span>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <p class="truncate text-xs font-black text-slate-900 dark:text-white">
                                                {{ $trader['name'] ?? 'Deleted trader' }}
                                            </p>
                                            @if ($trader)
                                                <span class="rounded-md bg-violet-50 px-1.5 py-0.5 text-[9px] font-bold text-violet-600 dark:bg-violet-500/10 dark:text-violet-300">@<span>{{ $trader['username'] }}</span></span>
                                            @endif
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[9px] font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">#{{ $prompt['id'] }}</span>
                                        </div>
                                        <p class="mt-0.5 truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">
                                            @if ($trader)
                                                <span>{{ $trader['email'] }}</span>
                                                <span class="mx-1 opacity-50">·</span>
                                                <span class="font-mono">{{ $trader['user_code'] }}</span>
                                            @else
                                                Trader account no longer available
                                            @endif
                                            @if ($prompt['conversation_title'] !== '')
                                                <span class="mx-1 opacity-50">·</span>
                                                <span>{{ \Illuminate\Support\Str::limit($prompt['conversation_title'], 48) }}</span>
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-wrap items-center justify-end gap-1.5">
                                    @if ($prompt['attachments_count'] > 0)
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-sky-200/70 bg-sky-50 px-1.5 py-0.5 text-[9px] font-black text-sky-700 dark:border-sky-500/20 dark:bg-sky-500/10 dark:text-sky-300">
                                            <x-heroicon-o-photo class="h-3 w-3" />
                                            {{ $prompt['attachments_count'] }} {{ $prompt['attachments_count'] === 1 ? 'image' : 'images' }}
                                        </span>
                                    @endif
                                    @if ($prompt['model'] !== '')
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-violet-200/70 bg-violet-50 px-1.5 py-0.5 font-mono text-[9px] font-bold text-violet-700 dark:border-violet-500/20 dark:bg-violet-500/10 dark:text-violet-300">
                                            <x-heroicon-o-sparkles class="h-3 w-3" />
                                            {{ $prompt['model'] }}
                                        </span>
                                    @endif
                                    @if ($prompt['total_tokens'] !== null)
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[9px] font-bold text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400" data-ai-prompt-tokens="{{ $prompt['total_tokens'] }}">
                                            {{ number_format($prompt['total_tokens']) }} tokens
                                        </span>
                                    @endif
                                    @if (($prompt['api_calls'] ?? 0) > 0)
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-amber-200/70 bg-amber-50 px-1.5 py-0.5 text-[9px] font-black text-amber-700 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300" data-ai-prompt-calls="{{ $prompt['api_calls'] }}">
                                            {{ $prompt['api_calls'] }} {{ $prompt['api_calls'] === 1 ? 'API call' : 'API calls' }}
                                        </span>
                                    @endif
                                    @if (($prompt['total_tokens'] ?? null) !== null)
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-emerald-200/70 bg-emerald-50 px-1.5 py-0.5 text-[9px] font-black text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300" data-ai-prompt-cost="{{ $prompt['total_cost'] }}">
                                            {{ $prompt['cost_display'] }}
                                        </span>
                                    @endif
                                    <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-400 dark:text-slate-500" title="Prompt time">
                                        <x-heroicon-o-clock class="h-3 w-3" />
                                        <x-timezone :value="$prompt['created_at']" :relative="true" />
                                    </span>
                                </div>
                            </div>

                            <div class="mt-3 grid gap-2.5 lg:grid-cols-2">
                                <div class="rounded-2xl border border-blue-100/80 bg-blue-50/40 p-3 dark:border-blue-500/15 dark:bg-blue-500/[0.06]">
                                    <div class="mb-1.5 flex items-center justify-between gap-2">
                                        <span class="flex items-center gap-1 text-[9px] font-black uppercase tracking-[0.14em] text-blue-600 dark:text-blue-400">
                                            <x-heroicon-o-user class="h-3 w-3" />
                                            Prompt
                                        </span>
                                        <span class="text-[9px] font-bold text-slate-400 dark:text-slate-500">
                                            <x-timezone :value="$prompt['created_at']" format="DD MMM YYYY, hh:mm A" />
                                        </span>
                                    </div>
                                    <p class="whitespace-pre-wrap break-words text-[12px] font-medium leading-relaxed text-slate-700 dark:text-slate-200"
                                       :class="expanded ? '' : 'line-clamp-4'">{{ $promptDisplay }}</p>
                                </div>

                                <div class="rounded-2xl border border-emerald-100/80 bg-emerald-50/40 p-3 dark:border-emerald-500/15 dark:bg-emerald-500/[0.06]">
                                    <div class="mb-1.5 flex items-center justify-between gap-2">
                                        <span class="flex items-center gap-1 text-[9px] font-black uppercase tracking-[0.14em] text-emerald-600 dark:text-emerald-400">
                                            <x-heroicon-o-sparkles class="h-3 w-3" />
                                            Response
                                        </span>
                                        @if ($prompt['response_at'])
                                            <span class="text-[9px] font-bold text-slate-400 dark:text-slate-500">
                                                <x-timezone :value="$prompt['response_at']" format="DD MMM YYYY, hh:mm A" />
                                            </span>
                                        @endif
                                    </div>
                                    @if ($prompt['has_response'])
                                        <p class="whitespace-pre-wrap break-words text-[12px] font-medium leading-relaxed text-slate-700 dark:text-slate-200"
                                           :class="expanded ? '' : 'line-clamp-5'">{{ $responseText }}</p>
                                    @else
                                        <p class="flex items-start gap-1.5 text-[11px] font-bold leading-relaxed text-amber-700 dark:text-amber-300">
                                            <x-heroicon-o-exclamation-triangle class="mt-0.5 h-4 w-4 shrink-0" />
                                            No response saved — request interrupted before a reply was delivered.
                                        </p>
                                    @endif
                                </div>
                            </div>

                            <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @foreach ($prompt['tools'] as $toolName => $toolCount)
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-violet-200/70 bg-violet-50 px-2 py-0.5 font-mono text-[9px] font-bold text-violet-700 dark:border-violet-500/20 dark:bg-violet-500/10 dark:text-violet-300"
                                              title="Chart tool used by Trader Bot">
                                            <x-heroicon-o-wrench-screwdriver class="h-3 w-3" />
                                            {{ $toolName }}@if ($toolCount > 1) ×{{ $toolCount }}@endif
                                        </span>
                                    @endforeach
                                    @if ($prompt['attachments_count'] > 0)
                                        <span class="text-[9px] font-semibold text-slate-400 dark:text-slate-500">Reference image attached to prompt</span>
                                    @endif
                                </div>
                                @if ($isLong)
                                    <button type="button" data-ai-prompt-toggle
                                            @click="expanded = !expanded"
                                            class="inline-flex items-center gap-1 text-[10px] font-black text-violet-600 transition hover:text-violet-800 dark:text-violet-400 dark:hover:text-violet-300">
                                        <span x-text="expanded ? 'Show less' : 'View full prompt & response'">View full prompt & response</span>
                                    </button>
                                @endif
                            </div>

                            @if (!empty($prompt['usage_calls']))
                                <div class="mt-2.5" data-ai-prompt-usage>
                                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                        <p class="text-[9px] font-black uppercase tracking-[0.14em] text-slate-400 dark:text-slate-500">Cost breakdown · {{ $prompt['api_calls'] }} DeepSeek {{ $prompt['api_calls'] === 1 ? 'call' : 'calls' }}</p>
                                        <p class="font-mono text-[10px] font-bold text-slate-500 dark:text-slate-400">
                                            Cache hit {{ number_format($prompt['cached_tokens']) }} · miss {{ number_format($prompt['cache_miss_tokens']) }} · out {{ number_format($prompt['completion_tokens']) }} · total {{ number_format($prompt['total_tokens']) }} tokens · <span class="font-black text-violet-700 dark:text-violet-300">{{ $prompt['cost_display'] }}</span>
                                        </p>
                                    </div>
                                    @include('livewire.panels.admin.prompts._usage-breakdown', ['calls' => $prompt['usage_calls']])
                                </div>
                            @endif
                        </article>
                    @empty
                        <div class="flex flex-col items-center justify-center px-4 py-12 text-center" data-ai-prompt-empty>
                            <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-violet-50 text-violet-500 ring-1 ring-violet-100 ring-inset dark:bg-violet-500/10 dark:text-violet-400 dark:ring-violet-500/20">
                                @if ($search !== '')
                                    <x-heroicon-o-magnifying-glass class="h-5 w-5" />
                                @else
                                    <x-heroicon-o-chat-bubble-left-ellipsis class="h-5 w-5" />
                                @endif
                            </span>
                            <p class="mt-3 text-sm font-black text-slate-800 dark:text-white">
                                {{ $search !== '' ? 'No prompts found' : 'No prompts yet' }}
                            </p>
                            <p class="mt-1 max-w-md text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                                @if ($search !== '')
                                    “{{ $search }}” ke liye koi trader ya prompt match nahi hua. Different name, username, email, user code ya prompt try karo.
                                @else
                                    Trader Bot prompts will appear here as soon as users start asking questions, along with the response they received.
                                @endif
                            </p>
                            @if ($search !== '')
                                <button type="button" wire:click="clearSearch"
                                        class="mt-3 inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-[11px] font-black text-slate-600 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                                    <x-heroicon-o-x-mark class="h-3.5 w-3.5" />
                                    Clear search
                                </button>
                            @endif
                        </div>
                    @endforelse
                </div>
            </div>

            @if ($prompts->total() > 0)
                <div class="flex flex-col gap-2 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                    <p class="text-[10px] font-bold text-slate-400 dark:text-slate-500">
                        Showing {{ $prompts->firstItem() ?? 0 }}–{{ $prompts->lastItem() ?? 0 }} of {{ number_format($prompts->total()) }}
                    </p>
                    @if ($prompts->hasPages())
                        <div data-ai-prompt-pagination>
                            {{ $prompts->links(data: ['scrollTo' => false]) }}
                        </div>
                    @endif
                </div>
            @endif
        </x-panel-card>
    </div>
</x-page-container>
