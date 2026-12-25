<div class="relative overflow-hidden font-sans">
    <div class="relative z-10 mx-auto max-w-full">

        <x-table
            instanceId="{{ $tableInstanceId }}"
            :columns="$columns"
            :records="$records"
            :showSearch="true"
            :showSettings="true"
            :showCheckboxes="true"
            :searchPlaceholders="['Search USR code...', 'Search username...', 'Search email...', 'Search mobile...']"
            isLoading="*"
            loadingExcept="toggleLoginAccess,toggleBotAccess,updatePromptLimit,openMarketAccess,saveMarketAccess,allowAllMarkets,clearAllMarkets"
            emptyTitle="No Traders Found"
            emptySubtext="No trader accounts match your active filters."
        >
            {{-- Header title --}}
            <x-slot:title>
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-blue-100/50 bg-blue-50 text-blue-600 shadow-sm dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-400">
                        <x-heroicon-o-users class="h-5 w-5" />
                    </div>
                    <div>
                        <h2 class="text-lg font-black leading-tight text-slate-900 dark:text-white">Traders Directory</h2>
                        <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Manage trader accounts, status, login access, Trader Bot permissions and impersonation.</p>
                    </div>
                </div>
            </x-slot:title>

            {{-- Top action: create user --}}
            <x-slot:actions>
                @can('create', \App\Models\User::class)
                    <x-button variant="primary" size="sm" class="shadow-sm" @click="$store.popup.open('trader-form-drawer'); $store.popup.setLoading('trader-form-drawer', true); Livewire.dispatch('create-trader')">
                        <x-slot:leftIcon>
                            <x-heroicon-o-plus class="h-4 w-4" />
                        </x-slot:leftIcon>
                        Add Trader
                    </x-button>
                @endcan
            </x-slot:actions>

            {{-- Bulk actions toolbar --}}
            <x-slot:bulkActions>
                <x-table.bulk-actions :instanceId="$tableInstanceId" :totalRecords="$records->total()" :showSelectAll="true">
                    <x-button variant="success" size="sm" class="px-3! text-xs" wire:click="bulkUpdateStatus('active')" wire:loading.attr="disabled">
                        Activate
                    </x-button>
                    <x-button variant="danger" size="sm" class="px-3! text-xs" wire:click="bulkUpdateStatus('blocked')" wire:loading.attr="disabled">
                        Block
                    </x-button>
                    <x-button variant="primary" size="sm" class="px-3! text-xs" wire:click="bulkUpdateLoginPermission(true)" wire:loading.attr="disabled">
                        Allow Login
                    </x-button>
                    <x-button variant="soft" size="sm" class="px-3! text-xs" wire:click="bulkUpdateLoginPermission(false)" wire:loading.attr="disabled">
                        Restrict Login
                    </x-button>
                </x-table.bulk-actions>
            </x-slot:bulkActions>

            {{-- Table head with filters --}}
            <x-slot:thead>
                <x-table.tr>
                    <x-table.th checkbox="true" />

                    @foreach($columns as $column)
                        <x-table.th :align="$column['align'] ?? 'left'">
                            @if($column['label'] === 'Status')
                                <div class="w-fit min-w-32 -my-1.5" wire:key="filter-status-{{ md5(json_encode($statuses)) }}">
                                    <x-dropdown wire:model.live="filterStatus" :options="$statuses" placeholder="Status" size="sm" />
                                </div>
                            @else
                                {{ $column['label'] }}
                            @endif
                        </x-table.th>
                    @endforeach
                </x-table.tr>
            </x-slot:thead>

            {{-- Table body --}}
            <x-slot:tbody>
                @foreach($records as $record)
                    <x-table.tr wire:key="row-{{ $tableInstanceId }}-{{ $record->id }}" class="{{ $highlightedRowId == $record->id ? 'bg-blue-50 dark:bg-blue-500/20 transition-colors duration-1000' : '' }}">
                        <x-table.td checkbox="true" :value="$record->id" />

                        {{-- 1. Identity --}}
                        <x-table.td>
                            <div class="flex items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-tr from-blue-600 to-indigo-500 text-xs font-bold text-white shadow-xs">
                                    {{ $record->initials }}
                                </div>
                                <div class="flex flex-col">
                                    <span class="text-xs font-bold leading-tight text-slate-900 dark:text-white">{{ $record->full_name }}</span>
                                    <div class="mt-0.5 flex items-center gap-2">
                                        <span class="text-[11px] font-medium text-slate-400 dark:text-slate-500"><span>@</span>{{ $record->username }}</span>
                                        <div class="h-1 w-1 rounded-full bg-slate-300 dark:bg-slate-600"></div>
                                        <x-copyable-id :value="$record->user_code" :active="$record->status === 'active'" title="Copy User ID" />
                                    </div>
                                </div>
                            </div>
                        </x-table.td>
{{-- 3. Status --}}
                        <x-table.td>
                            <x-badge :status="$record->status" :reason="$record->status_reason" />
                        </x-table.td>

                        {{-- 5. Login access toggle --}}
                        <x-table.td align="center">
                            @php $canLogin = (bool) ($record->permissions['can_login'] ?? true); @endphp
                            <x-toggle
                                wire:key="toggle-login-{{ $tableInstanceId }}-{{ $record->id }}"
                                size="sm"
                                color-on="bg-emerald-500"
                                color-off="bg-rose-500"
                                :is-active="$canLogin"
                                wire:click="toggleLoginAccess({{ $record->id }})"
                            />
                        </x-table.td>

                        {{-- 6. Trader Bot access toggle --}}
                        <x-table.td align="center">
                            @php $botEnabled = (bool) $record->ai_access_enabled; @endphp
                            <div class="flex flex-col items-center gap-1.5">
                                <x-toggle
                                    wire:key="toggle-bot-{{ $tableInstanceId }}-{{ $record->id }}"
                                    size="sm"
                                    color-on="bg-emerald-500"
                                    color-off="bg-slate-300 dark:bg-slate-600"
                                    :is-active="$botEnabled"
                                    wire:click="toggleBotAccess({{ $record->id }})"
                                    data-trader-bot-toggle="{{ $record->id }}"
                                    aria-label="Toggle Trader Bot access for {{ $record->full_name }}"
                                    title="Trader Bot access {{ $botEnabled ? 'enabled' : 'disabled' }}"
                                />
                                <span class="text-[9px] font-bold uppercase tracking-wider {{ $botEnabled ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }}">
                                    {{ $botEnabled ? 'Allowed' : 'Off' }}
                                </span>
                            </div>
                        </x-table.td>

                        {{-- 7. AI prompt quota: used / lifetime limit ring + inline limit editor --}}
                        <x-table.td align="left">
                            @php
                                $promptLimit = max(0, (int) $record->ai_prompt_limit);
                                $promptsUsed = max(0, (int) $record->ai_prompts_used);
                                $promptPct = $promptLimit > 0 ? min(100, (int) round(($promptsUsed / $promptLimit) * 100)) : 100;
                                $ringRadius = 18;
                                $ringCircumference = 2 * M_PI * $ringRadius;
                                $ringOffset = $ringCircumference * (1 - ($promptPct / 100));
                                $promptFormat = static fn (int $value): string => $value >= 1000
                                    ? rtrim(rtrim(number_format($value / 1000, 1, '.', ''), '0'), '.').'k'
                                    : (string) $value;
                                if (! $botEnabled) {
                                    $ringColor = '#94a3b8';
                                    $ringText = 'text-slate-500 dark:text-slate-400';
                                } elseif ($promptsUsed >= $promptLimit) {
                                    $ringColor = '#f43f5e';
                                    $ringText = 'text-rose-600 dark:text-rose-400';
                                } elseif ($promptPct >= 75) {
                                    $ringColor = '#f59e0b';
                                    $ringText = 'text-amber-600 dark:text-amber-400';
                                } else {
                                    $ringColor = '#10b981';
                                    $ringText = 'text-emerald-600 dark:text-emerald-400';
                                }
                            @endphp
                            <div class="flex items-center gap-3" title="{{ $promptsUsed }} of {{ $promptLimit }} prompts used{{ $botEnabled ? '' : ' · Trader Bot disabled' }}">
                                <div class="relative flex h-12 w-12 shrink-0 items-center justify-center" data-trader-prompts="{{ $record->id }}" data-prompts-used="{{ $promptsUsed }}" data-prompt-limit="{{ $promptLimit }}" data-prompt-percent="{{ $promptPct }}">
                                    <svg class="h-12 w-12 -rotate-90" viewBox="0 0 48 48" role="img" aria-label="{{ $promptsUsed }} of {{ $promptLimit }} prompts used">
                                        <circle cx="24" cy="24" r="{{ $ringRadius }}" fill="none" stroke="currentColor" stroke-width="4" class="text-slate-200 dark:text-slate-700" />
                                        <circle cx="24" cy="24" r="{{ $ringRadius }}" fill="none" stroke="{{ $ringColor }}" stroke-width="4" stroke-linecap="round" stroke-dasharray="{{ number_format($ringCircumference, 2, '.', '') }}" stroke-dashoffset="{{ number_format($ringOffset, 2, '.', '') }}" class="transition-all duration-500" />
                                    </svg>
                                    <span class="absolute inset-0 flex items-center justify-center text-[10px] font-black leading-none tracking-tight {{ $ringText }}">
                                        {{ $promptFormat($promptsUsed) }}/{{ $promptFormat($promptLimit) }}
                                    </span>
                                </div>
                                <div class="flex flex-col gap-1">
                                    <label for="ai-limit-{{ $record->id }}" class="text-[9px] font-black uppercase tracking-widest text-slate-400 dark:text-slate-500">Limit</label>
                                    <input id="ai-limit-{{ $record->id }}"
                                           type="number"
                                           min="1"
                                           max="{{ (int) config('ai.chat.max_prompt_limit', 100000) }}"
                                           step="1"
                                           inputmode="numeric"
                                           value="{{ $promptLimit }}"
                                           wire:key="ai-limit-{{ $tableInstanceId }}-{{ $record->id }}-{{ $promptLimit }}"
                                           wire:change="updatePromptLimit({{ $record->id }}, $event.target.value)"
                                           data-trader-prompt-limit="{{ $record->id }}"
                                           aria-label="Trader Bot prompt limit for {{ $record->full_name }}"
                                           title="Total prompt limit — change and press Enter / click outside to save"
                                           class="h-7 w-16 rounded-lg border border-slate-200 bg-slate-50 px-1.5 text-center text-[11px] font-bold text-slate-700 outline-none transition focus:border-indigo-400 focus:bg-white focus:ring-2 focus:ring-indigo-500/15 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100" />
                                </div>
                            </div>
                        </x-table.td>

                        {{-- 8. Permissions: market types + special chart features --}}
                        <x-table.td align="left">
                            @php
                                $recordMarketTypes = $record->allowedMarketTypes();
                                $recordMarketCount = count($recordMarketTypes);
                                $recordAllMarkets = $recordMarketCount === $marketTypesTotal;
                                $recordNoMarkets = $recordMarketCount === 0;
                                $recordFeatures = $record->allowedFeatures();
                                $recordFeatureCount = count($recordFeatures);
                                $recordAllFeatures = $recordFeatureCount === $featuresTotal;
                                $recordNoFeatures = $recordFeatureCount === 0;
                                $recordFullAccess = $recordAllMarkets && $recordAllFeatures;
                                $recordNoAccess = $recordNoMarkets && $recordNoFeatures;
                            @endphp
                            <button type="button"
                                    wire:click="openPermissions({{ $record->id }})"
                                    wire:key="market-access-{{ $tableInstanceId }}-{{ $record->id }}"
                                    data-trader-permissions="{{ $record->id }}"
                                    data-trader-markets="{{ $record->id }}"
                                    data-market-count="{{ $recordMarketCount }}"
                                    data-market-total="{{ $marketTypesTotal }}"
                                    data-feature-count="{{ $recordFeatureCount }}"
                                    data-feature-total="{{ $featuresTotal }}"
                                    title="Manage market types and special features for {{ $record->full_name }}"
                                    class="group inline-flex min-w-[136px] max-w-[184px] items-center gap-2 rounded-xl border px-2.5 py-1.5 text-left transition {{ $recordFullAccess ? 'border-emerald-200 bg-emerald-50/70 hover:border-emerald-300 hover:bg-emerald-50 dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:hover:bg-emerald-500/15' : ($recordNoAccess ? 'border-rose-200 bg-rose-50/70 hover:border-rose-300 hover:bg-rose-50 dark:border-rose-500/25 dark:bg-rose-500/10 dark:hover:bg-rose-500/15' : 'border-indigo-200 bg-indigo-50/70 hover:border-indigo-300 hover:bg-indigo-50 dark:border-indigo-500/25 dark:bg-indigo-500/10 dark:hover:bg-indigo-500/15') }}">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg {{ $recordFullAccess ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' : ($recordNoAccess ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400' : 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400') }}">
                                    <x-heroicon-o-shield-check class="h-4 w-4" />
                                </span>
                                <span class="flex min-w-0 flex-1 flex-col">
                                    <span class="truncate text-[11px] font-black leading-tight {{ $recordFullAccess ? 'text-emerald-700 dark:text-emerald-300' : ($recordNoAccess ? 'text-rose-700 dark:text-rose-300' : 'text-indigo-700 dark:text-indigo-300') }}">
                                        {{ $recordAllMarkets ? 'All markets' : ($recordNoMarkets ? 'No markets' : $recordMarketCount.' of '.$marketTypesTotal) }}
                                    </span>
                                    <span class="mt-0.5 max-w-[112px] truncate text-[9px] font-semibold text-slate-500 dark:text-slate-400">
                                        {{ $recordAllFeatures ? 'All features' : ($recordNoFeatures ? 'No features' : $recordFeatureCount.'/'.$featuresTotal.' features') }}
                                    </span>
                                </span>
                                <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 transition group-hover:translate-x-0.5 dark:text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
                            </button>
                        </x-table.td>

                        {{-- 9. Impersonate --}}
                        <x-table.td align="center">
                            @can('impersonate', $record)
                                <a href="{{ route('impersonate.start', $record->id) }}"
                                   title="Impersonate {{ $record->first_name }}"
                                   class="inline-flex items-center justify-center p-1.5 text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-500/10 rounded-lg transition-colors">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                    </svg>
                                </a>
                            @else
                                <span title="Impersonation not allowed"
                                      class="inline-flex items-center justify-center p-1.5 text-slate-300 dark:text-slate-600 cursor-not-allowed">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                                    </svg>
                                </span>
                            @endcan
                        </x-table.td>

                        {{-- 7. Joined --}}
                        <x-table.td>
                            <div class="flex flex-col">
                                <span class="text-xs font-bold text-slate-700 dark:text-slate-300"><x-timezone :value="$record->created_at" format="DD MMM YYYY" /></span>
                                <span class="text-[10px] text-slate-400 dark:text-slate-500"><x-timezone :value="$record->created_at" :relative="true" /></span>
                            </div>
                        </x-table.td>

                        {{-- 8. Actions --}}
                        <x-table.td align="right">
                            <x-popover-menu wire:key="action-menu-{{ $tableInstanceId }}-{{ $record->id }}" align="right" width="w-48">

                                @can('update', $record)
                                    <x-button
                                        fullWidth="true"
                                        justify="start"
                                        variant="ghost"
                                        class="rounded-none! border-none! shadow-none! px-3! py-2 text-xs"
                                        @click="close(); $store.popup.open('trader-form-drawer'); $store.popup.setLoading('trader-form-drawer', true); Livewire.dispatch('edit-trader', { id: {{ $record->id }} })"
                                    >
                                        <x-slot:leftIcon>
                                            <x-heroicon-o-pencil-square class="h-4 w-4 text-slate-400" />
                                        </x-slot:leftIcon>
                                        Edit Trader
                                    </x-button>
                                @endcan

                                @can('delete', $record)
                                    <x-button
                                        fullWidth="true"
                                        justify="start"
                                        variant="ghost"
                                        class="rounded-none! border-none! shadow-none! px-3! py-2 text-xs text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30"
                                        @click="close(); $store.popup.open('trader-delete-modal'); $store.popup.setLoading('trader-delete-modal', true); Livewire.dispatch('confirm-delete-trader', { id: {{ $record->id }} })"
                                    >
                                        <x-slot:leftIcon>
                                            <x-heroicon-o-trash class="h-4 w-4 text-rose-500" />
                                        </x-slot:leftIcon>
                                        Delete Trader
                                    </x-button>
                                @endcan

                            </x-popover-menu>
                        </x-table.td>
                    </x-table.tr>
                @endforeach
            </x-slot:tbody>
        </x-table>
    </div>

    <x-popup name="trader-market-access" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
        <x-slot:header>
            <x-form-drawer-header
                title-id="modal-title-trader-market-access"
                title="Permissions"
                badge="Access"
                subtitle="Markets and special feature access."
                close="trader-market-access"
            >
                <x-slot:icon>
                    <x-heroicon-o-shield-check class="h-5 w-5" />
                </x-slot:icon>
            </x-form-drawer-header>
        </x-slot:header>

        <div class="space-y-4 font-sans" data-trader-market-access>
            <div class="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-800/40">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-tr from-blue-600 to-indigo-500 text-white shadow-sm">
                    <x-heroicon-o-users class="h-5 w-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-black text-slate-900 dark:text-white">{{ $marketTraderName ?: 'Select a trader' }}</p>
                    <p class="mt-0.5 text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Trader account</p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1">
                    <span data-selected-market-count="{{ $selectedMarketCount }}"
                          class="rounded-full bg-white px-2 py-0.5 text-[10px] font-black text-blue-700 ring-1 ring-blue-200 ring-inset dark:bg-slate-900 dark:text-blue-300 dark:ring-blue-500/30">
                        {{ $selectedMarketCount }}/{{ $marketTypesTotal }} markets
                    </span>
                    <span data-selected-feature-count="{{ $selectedFeatureCount }}"
                          class="rounded-full bg-white px-2 py-0.5 text-[10px] font-black text-emerald-700 ring-1 ring-emerald-200 ring-inset dark:bg-slate-900 dark:text-emerald-300 dark:ring-emerald-500/30">
                        {{ $selectedFeatureCount }}/{{ $featuresTotal }} features
                    </span>
                </div>
            </div>

            <div class="flex items-start gap-2 rounded-xl border border-indigo-100 bg-indigo-50/70 px-3 py-2.5 text-[11px] font-medium leading-relaxed text-indigo-800 dark:border-indigo-500/20 dark:bg-indigo-500/10 dark:text-indigo-200">
                <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 11v5" /><path d="M12 8h.01" /></svg>
                <p>Disabled markets stay hidden from the chart picker, search and candle data. Disabled special features stay hidden from the chart header and their APIs are blocked.</p>
            </div>

            <div class="flex items-center justify-between gap-2">
                <p class="text-[10px] font-black uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Market access</p>
                <div class="flex items-center gap-1.5">
                    <button type="button" wire:click="allowAllMarkets"
                            class="rounded-lg px-2 py-1 text-[10px] font-black text-blue-600 transition hover:bg-blue-50 dark:text-blue-400 dark:hover:bg-blue-500/10">
                        Select all
                    </button>
                    <button type="button" wire:click="clearAllMarkets"
                            class="rounded-lg px-2 py-1 text-[10px] font-black text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                        Clear
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-2">
                @foreach($marketTypeOptions as $option)
                    @php $isSelected = in_array($option['value'], $marketAccessSelection, true); @endphp
                    <label wire:key="market-option-{{ $option['value'] }}"
                           class="flex cursor-pointer items-center gap-3 rounded-2xl border px-3 py-2.5 transition {{ $isSelected ? 'border-blue-400 bg-blue-50/70 shadow-sm ring-2 ring-blue-500/10 dark:border-blue-500/50 dark:bg-blue-500/10' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900/40 dark:hover:border-slate-600' }}">
                        <span class="min-w-0 flex-1">
                            <span class="block text-xs font-black text-slate-800 dark:text-slate-100">{{ $option['label'] }}</span>
                            <span class="mt-0.5 block text-[10px] font-medium text-slate-400 dark:text-slate-500">{{ $option['hint'] }}</span>
                        </span>
                        <span class="relative inline-flex h-5 w-9 shrink-0 items-center">
                            <input type="checkbox"
                                   value="{{ $option['value'] }}"
                                   wire:model.live="marketAccessSelection"
                                   data-market-type="{{ $option['value'] }}"
                                   aria-label="{{ $option['label'] }} market access"
                                   class="peer sr-only" />
                            <span class="pointer-events-none absolute inset-0 rounded-full bg-slate-300 transition peer-checked:bg-blue-600 dark:bg-slate-700"></span>
                            <span class="pointer-events-none relative z-10 h-4 w-4 translate-x-0.5 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-4"></span>
                        </span>
                    </label>
                @endforeach
            </div>

            <div class="border-t border-slate-200/80 pt-4 dark:border-slate-800">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[10px] font-black uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Special chart features</p>
                    <div class="flex items-center gap-1.5">
                        <button type="button" wire:click="allowAllFeatures"
                                class="rounded-lg px-2 py-1 text-[10px] font-black text-emerald-600 transition hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-500/10">
                            Select all
                        </button>
                        <button type="button" wire:click="clearAllFeatures"
                                class="rounded-lg px-2 py-1 text-[10px] font-black text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                            Clear
                        </button>
                    </div>
                </div>

                <div class="mt-2 grid grid-cols-1 gap-2">
                    @foreach($featureOptions as $option)
                        @php $isSelected = in_array($option['value'], $featureAccessSelection, true); @endphp
                        <label wire:key="feature-option-{{ $option['value'] }}"
                               class="flex cursor-pointer items-center gap-3 rounded-2xl border px-3 py-2.5 transition {{ $isSelected ? 'border-emerald-400 bg-emerald-50/70 shadow-sm ring-2 ring-emerald-500/10 dark:border-emerald-500/50 dark:bg-emerald-500/10' : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900/40 dark:hover:border-slate-600' }}">
                            <span class="min-w-0 flex-1">
                                <span class="block text-xs font-black text-slate-800 dark:text-slate-100">{{ $option['label'] }}</span>
                                <span class="mt-0.5 block text-[10px] font-medium text-slate-400 dark:text-slate-500">{{ $option['hint'] }}</span>
                            </span>
                            <span class="relative inline-flex h-5 w-9 shrink-0 items-center">
                                <input type="checkbox"
                                       value="{{ $option['value'] }}"
                                       wire:model.live="featureAccessSelection"
                                       data-special-feature="{{ $option['value'] }}"
                                       aria-label="{{ $option['label'] }} special feature"
                                       class="peer sr-only" />
                                <span class="pointer-events-none absolute inset-0 rounded-full bg-slate-300 transition peer-checked:bg-emerald-500 dark:bg-slate-700"></span>
                                <span class="pointer-events-none relative z-10 h-4 w-4 translate-x-0.5 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-4"></span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>

        <x-slot:footer>
            <button type="button" @click="$store.popup.close('trader-market-access')"
                    class="inline-flex h-9 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-xs font-bold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                Cancel
            </button>
            <button type="button" wire:click="saveMarketAccess" wire:loading.attr="disabled" wire:target="saveMarketAccess"
                    data-save-market-access
                    class="inline-flex h-9 items-center justify-center rounded-xl bg-blue-600 px-4 text-xs font-black text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-60">
                <span wire:loading.remove wire:target="saveMarketAccess">Save Permissions</span>
                <span wire:loading wire:target="saveMarketAccess">Saving...</span>
            </button>
        </x-slot:footer>
    </x-popup>
</div>
