@php
    use App\Models\TradingAccount;

    $currencySymbol = '$';
    $inputCls = 'w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-semibold text-slate-800 shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-emerald-400';
    $labelCls = 'mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400';
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';
    $money = fn ($value) => $currencySymbol.number_format((float) $value, 2);
    $presetMoney = fn ($value) => $currencySymbol.number_format((float) $value, 0);
@endphp

<x-page-container>
    <x-panel-hero
        tone="emerald"
        badge="Paper Trading"
        title="Paper Accounts"
        subtitle="Unlimited practice accounts — har account alag strategy test, apna balance aur leverage."
    >
        <x-slot:icon>
            <x-heroicon-o-banknotes class="h-5 w-5" />
        </x-slot:icon>

        <x-slot:actions>
            <a href="{{ route('trader.chart') }}" wire:navigate.hover class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-chart-bar class="h-4 w-4" />
                Open Chart
            </a>
            <button type="button"
                    @click="$store.popup.open('paper-account-form'); Livewire.dispatch('paper-account-create')"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-white px-3.5 py-2 text-xs font-black text-emerald-700 shadow-sm transition hover:bg-emerald-50">
                <x-heroicon-o-plus class="h-4 w-4" />
                New paper account
            </button>
        </x-slot:actions>
    </x-panel-hero>

    {{-- Summary strip --}}
    @php $summary = $this->summary; @endphp
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Active accounts</p>
            <p class="mt-1 text-xl font-black tracking-tight text-slate-900 dark:text-white">
                {{ $summary['active'] }} <span class="text-sm font-bold text-slate-400">/ {{ $summary['max'] }}</span>
            </p>
            <p class="mt-0.5 text-[10px] font-semibold text-slate-400">{{ $summary['archived'] }} archived</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total balance</p>
            <p class="mt-1 text-xl font-black tracking-tight text-slate-900 dark:text-white">{{ $money($summary['balance']) }}</p>
            <p class="mt-0.5 text-[10px] font-semibold text-slate-400">Active accounts ka sum</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Total equity</p>
            <p class="mt-1 text-xl font-black tracking-tight text-slate-900 dark:text-white">{{ $money($summary['equity']) }}</p>
            <p class="mt-0.5 text-[10px] font-semibold text-slate-400">Floating P&L included</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">All accounts</p>
            <p class="mt-1 text-xl font-black tracking-tight text-slate-900 dark:text-white">{{ $summary['total'] }}</p>
            <p class="mt-0.5 text-[10px] font-semibold text-slate-400">Active + archived</p>
        </div>
    </div>

    {{-- Accounts grid / empty state --}}
    @if ($this->accounts->isEmpty())
        <div class="flex flex-col items-center justify-center rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-400 dark:ring-emerald-500/20">
                <x-heroicon-o-banknotes class="h-7 w-7" />
            </span>
            <h3 class="mt-3 text-sm font-black tracking-tight text-slate-900 dark:text-white">Abhi koi paper account nahi hai</h3>
            <p class="mt-1 max-w-sm text-xs font-medium text-slate-500 dark:text-slate-400">
                Apna pehla practice account banao — har account apni strategy, balance aur leverage ke saath alag rehta hai.
            </p>
            <button type="button"
                    @click="$store.popup.open('paper-account-form'); Livewire.dispatch('paper-account-create')"
                    class="mt-4 inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-black text-white shadow-sm transition hover:bg-emerald-700">
                <x-heroicon-o-plus class="h-4 w-4" />
                Create paper account
            </button>
        </div>
    @else
        <div class="grid grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($this->accounts as $account)
                @php $archived = $account->isArchived(); @endphp
                <article wire:key="paper-account-{{ $account->id }}"
                         class="group relative flex flex-col rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm transition-all duration-300 hover:-translate-y-0.5 hover:border-emerald-400/60 hover:shadow-xl hover:shadow-emerald-500/5 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-emerald-500/40 {{ $archived ? 'opacity-80' : '' }}">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border {{ $archived ? 'border-slate-200 bg-slate-100 text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400' : 'border-emerald-100 bg-emerald-50 text-emerald-600 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-400' }}">
                            <x-heroicon-o-banknotes class="h-5 w-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <h3 class="truncate text-sm font-black tracking-tight text-slate-900 dark:text-white">{{ $account->name }}</h3>
                                @if ($archived)
                                    <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">Archived</span>
                                @else
                                    <span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">Active</span>
                                @endif
                            </div>
                            <p class="mt-0.5 flex items-center gap-1 text-[10px] font-bold text-slate-400">
                                <span class="font-mono tracking-wide text-slate-500 dark:text-slate-400">{{ $account->account_no }}</span>
                                <span>· {{ $account->created_at?->format('d M Y') }}</span>
                            </p>
                        </div>
                    </div>

                    <p class="mt-2.5 line-clamp-2 min-h-[2.1rem] text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                        {{ $account->purpose ?: 'No purpose added — edit karke strategy note add karo.' }}
                    </p>

                    <div class="mt-3 grid grid-cols-3 gap-2">
                        <div class="rounded-xl bg-slate-50 px-2.5 py-2 dark:bg-slate-800/60">
                            <p class="text-[9px] font-black uppercase tracking-wider text-slate-400">Balance</p>
                            <p class="mt-0.5 truncate text-xs font-black text-slate-900 dark:text-white">{{ $money($account->balance) }}</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-2.5 py-2 dark:bg-slate-800/60">
                            <p class="text-[9px] font-black uppercase tracking-wider text-slate-400">Equity</p>
                            <p class="mt-0.5 truncate text-xs font-black text-slate-900 dark:text-white">{{ $money($account->equity) }}</p>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-2.5 py-2 dark:bg-slate-800/60">
                            <p class="text-[9px] font-black uppercase tracking-wider text-slate-400">Leverage</p>
                            <p class="mt-0.5 truncate text-xs font-black text-slate-900 dark:text-white">1:{{ number_format((int) $account->leverage) }}</p>
                        </div>
                    </div>

                    <div class="mt-3 flex items-center gap-1.5 border-t border-slate-100 pt-3 dark:border-slate-800">
                        @if ($archived)
                            <button type="button" wire:click="restoreAccount({{ $account->id }})"
                                    class="inline-flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-2.5 py-2 text-[11px] font-black text-white transition hover:bg-emerald-700">
                                <x-heroicon-o-arrow-path class="h-3.5 w-3.5" />
                                Restore
                            </button>
                        @else
                            <a href="{{ route('trader.chart', ['account' => $account->account_no]) }}" wire:navigate.hover
                               class="inline-flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-2.5 py-2 text-[11px] font-black text-white transition hover:bg-emerald-700">
                                <x-heroicon-o-chart-bar class="h-3.5 w-3.5" />
                                Trade
                            </a>
                        @endif

                        <button type="button" title="Edit account" aria-label="Edit {{ $account->name }}"
                                @click="$store.popup.open('paper-account-form'); Livewire.dispatch('paper-account-edit', { id: {{ $account->id }} })"
                                class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800">
                            <x-heroicon-o-pencil-square class="h-3.5 w-3.5" />
                        </button>

                        @if (! $archived)
                            <button type="button" title="Reset balance" aria-label="Reset {{ $account->name }} balance"
                                    wire:click="resetAccount({{ $account->id }})"
                                    wire:confirm="{{ $account->name }} ka balance starting balance ({{ $money($account->starting_balance) }}) par reset ho jayega. Continue?"
                                    class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-amber-50 hover:text-amber-600 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-amber-500/10">
                                <x-heroicon-o-arrow-path class="h-3.5 w-3.5" />
                            </button>
                            <button type="button" title="Archive account" aria-label="Archive {{ $account->name }}"
                                    wire:click="archiveAccount({{ $account->id }})"
                                    wire:confirm="{{ $account->name }} archive ho jayega. Baad me restore kar sakte ho. Continue?"
                                    class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800">
                                <x-heroicon-o-archive-box class="h-3.5 w-3.5" />
                            </button>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    {{-- Create / edit drawer --}}
    <x-popup name="paper-account-form" :drawer="true" :mobile-sheet="true" size="md" :title="false" :closable="false">
        <x-slot:header>
            <div class="relative overflow-hidden bg-gradient-to-br from-emerald-600 via-emerald-600 to-teal-600 px-4 py-3 text-white">
                <div class="pointer-events-none absolute inset-0 opacity-25" style="background-image: radial-gradient(circle at 1px 1px, rgba(255,255,255,.4) 1px, transparent 0); background-size: 16px 16px;"></div>
                <div class="pointer-events-none absolute -top-14 -right-10 h-36 w-36 rounded-full bg-white/15 blur-2xl"></div>
                <div class="relative flex items-center gap-2.5">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/15 ring-1 ring-white/25 backdrop-blur-sm ring-inset">
                        <x-heroicon-o-banknotes class="h-5 w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <h3 id="modal-title-paper-account-form" class="truncate text-sm font-black tracking-tight">{{ $editing ? 'Edit paper account' : 'New paper account' }}</h3>
                            <span class="shrink-0 rounded-full bg-white/15 px-1.5 py-0.5 text-[9px] font-black uppercase tracking-[0.1em] ring-1 ring-white/25 ring-inset">{{ $editing ? 'Editing' : 'New' }}</span>
                        </div>
                        <p class="mt-0.5 truncate text-[11px] font-medium text-emerald-100/85">
                            {{ $editing ? 'Name, purpose aur (flat account par) leverage update karo.' : 'Account ka naam, purpose, balance aur leverage choose karo.' }}
                        </p>
                    </div>
                    <button type="button" @click="$store.popup.close('paper-account-form')" aria-label="Close"
                            class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full bg-white/10 text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/20">
                        <x-heroicon-o-x-mark class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </x-slot:header>

        <form wire:submit.prevent="save" class="space-y-4 p-4">
            {{-- Account name --}}
            <div>
                <label for="paper-account-name" class="{{ $labelCls }}">Account name <span class="text-rose-500">*</span></label>
                <input id="paper-account-name" type="text" wire:model="name" maxlength="{{ (int) config('paper.name_max', 60) }}"
                       placeholder="e.g. Breakout Test" autocomplete="off" class="{{ $inputCls }}" />
                @error('name') <p class="{{ $errorCls }}">{{ $message }}</p> @enderror
            </div>

            {{-- Purpose --}}
            <div>
                <label for="paper-account-purpose" class="{{ $labelCls }}">Purpose / strategy note</label>
                <textarea id="paper-account-purpose" wire:model="purpose" rows="2" maxlength="{{ (int) config('paper.purpose_max', 200) }}"
                          placeholder="e.g. Daily breakout retest on XAUUSD 15m — 1% risk per trade"
                          class="{{ $inputCls }} resize-none"></textarea>
                @error('purpose') <p class="{{ $errorCls }}">{{ $message }}</p> @enderror
            </div>

            {{-- Starting balance --}}
            <div>
                <label for="paper-account-balance" class="{{ $labelCls }}">Starting balance ({{ $currency }}) <span class="text-rose-500">*</span></label>

                @if ($editing)
                    <input id="paper-account-balance" type="text" value="{{ $money($starting_balance) }}" disabled
                           class="{{ $inputCls }} cursor-not-allowed opacity-70" />
                    <p class="mt-1.5 text-[10px] font-medium text-slate-400">Starting balance create hone ke baad change nahi hota — reset karke wapas isi par laa sakte ho.</p>
                @else
                    <div class="mb-2 flex flex-wrap gap-1.5">
                        @foreach ($balancePresets as $preset)
                            <button type="button" wire:click="$set('starting_balance', '{{ (int) $preset }}')"
                                    class="inline-flex cursor-pointer items-center rounded-lg border px-2.5 py-1 text-[11px] font-black transition {{ (string) $starting_balance === (string) (int) $preset ? 'border-emerald-500 bg-emerald-50 text-emerald-700 dark:border-emerald-400/60 dark:bg-emerald-500/15 dark:text-emerald-300' : 'border-slate-200 bg-white text-slate-600 hover:border-emerald-300 hover:bg-emerald-50/60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                                {{ $presetMoney($preset) }}
                            </button>
                        @endforeach
                    </div>
                    <input id="paper-account-balance" type="number" wire:model="starting_balance" inputmode="decimal" step="0.01"
                           min="{{ $balanceMin }}" max="{{ $balanceMax }}" placeholder="Custom amount" class="{{ $inputCls }}" />
                    <p class="mt-1.5 text-[10px] font-medium text-slate-400">
                        {{ $money($balanceMin) }} – {{ $money($balanceMax) }} ke beech koi bhi amount.
                    </p>
                    @error('starting_balance') <p class="{{ $errorCls }}">{{ $message }}</p> @enderror
                @endif
            </div>

            {{-- Leverage --}}
            <div>
                <label for="paper-account-leverage" class="{{ $labelCls }}">Leverage <span class="text-rose-500">*</span></label>
                <div class="mb-2 flex flex-wrap gap-1.5">
                    @foreach ($leveragePresets as $preset)
                        <button type="button" wire:click="$set('leverage', '{{ (int) $preset }}')"
                                class="inline-flex cursor-pointer items-center rounded-lg border px-2.5 py-1 text-[11px] font-black transition {{ (string) $leverage === (string) (int) $preset ? 'border-emerald-500 bg-emerald-50 text-emerald-700 dark:border-emerald-400/60 dark:bg-emerald-500/15 dark:text-emerald-300' : 'border-slate-200 bg-white text-slate-600 hover:border-emerald-300 hover:bg-emerald-50/60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                            1:{{ number_format((int) $preset) }}
                        </button>
                    @endforeach
                </div>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-sm font-black text-slate-400">1:</span>
                    <input id="paper-account-leverage" type="number" wire:model="leverage" inputmode="numeric" step="1"
                           min="{{ $leverageMin }}" max="{{ $leverageMax }}" class="{{ $inputCls }} pl-8" />
                </div>
                <p class="mt-1.5 text-[10px] font-medium text-slate-400">
                    1:{{ number_format($leverageMin) }} se 1:{{ number_format($leverageMax) }} tak. Flat account par hi change ho sakta hai.
                </p>
                @error('leverage') <p class="{{ $errorCls }}">{{ $message }}</p> @enderror
            </div>

            @error('account') <p class="{{ $errorCls }}">{{ $message }}</p> @enderror

            <div class="flex items-start gap-2 rounded-xl border border-emerald-500/15 bg-emerald-50/70 px-3 py-2.5 dark:border-emerald-500/20 dark:bg-emerald-500/10">
                <x-heroicon-o-information-circle class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                <p class="text-[10px] font-semibold leading-relaxed text-slate-600 dark:text-slate-300">
                    Account turant ban jayega aur ek unique Mijan account number ke saath aapke accounts me aa jayega. Har account ka balance, leverage aur history alag rehti hai.
                </p>
            </div>
        </form>

        <x-slot:footer>
            <div class="flex w-full items-center justify-between gap-2">
                <button type="button" @click="$store.popup.close('paper-account-form')"
                        class="inline-flex h-9 cursor-pointer items-center rounded-lg border border-slate-200 bg-white px-3.5 text-[11px] font-bold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                    Cancel
                </button>
                <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save"
                        class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-lg bg-emerald-600 px-4 text-[11px] font-black text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-wait disabled:opacity-70">
                    <x-heroicon-o-check class="h-4 w-4" wire:loading.remove wire:target="save" />
                    <span wire:loading wire:target="save">Saving…</span>
                    <span wire:loading.remove wire:target="save">{{ $editing ? 'Save changes' : 'Create account' }}</span>
                </button>
            </div>
        </x-slot:footer>
    </x-popup>
</x-page-container>
