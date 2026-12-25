@php $me = auth()->user(); @endphp

<x-page-container>
    <x-panel-hero
        tone="emerald"
        badge="Trader Panel"
        :title="'Welcome back, ' . $me->first_name . '!'"
        subtitle="Your personal trading workspace — manage your profile and preferences."
    >
        <x-slot:icon>
            <x-heroicon-o-user-circle class="h-5 w-5" />
        </x-slot:icon>

        <x-slot:actions>
            <button type="button" @click="$store.popup.open('profile-info-drawer'); Livewire.dispatch('open-profile-info-drawer')" class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-user-circle class="h-4 w-4" />
                Manage Profile
            </button>
        </x-slot:actions>
    </x-panel-hero>

    <livewire:panels.trader.dashboard.widgets.profile-summary-widget />

    {{-- Quick access: trading chart --}}
    <a
        href="{{ route('trader.chart') }}"
        wire:navigate
        data-trader-chart-widget
        class="group relative block overflow-hidden rounded-2xl border border-slate-800/80 bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950 p-5 text-white shadow-xl shadow-slate-900/10 transition-all duration-300 hover:-translate-y-1 hover:border-emerald-400/50 hover:shadow-2xl hover:shadow-emerald-900/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-500 sm:p-6"
    >
        <div class="pointer-events-none absolute -right-10 -top-16 h-48 w-48 rounded-full bg-emerald-500/20 blur-3xl transition-colors duration-500 group-hover:bg-emerald-400/30"></div>
        <div class="pointer-events-none absolute -bottom-20 left-1/3 h-40 w-40 rounded-full bg-teal-400/10 blur-3xl"></div>

        <div class="relative flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3.5">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-400 to-teal-500 text-slate-950 shadow-lg shadow-emerald-500/25 transition-transform duration-300 group-hover:scale-105">
                    <x-heroicon-o-chart-bar-square class="h-6 w-6" />
                </span>
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/25 bg-emerald-400/10 px-2.5 py-1 text-[9px] font-black uppercase tracking-[0.16em] text-emerald-300">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                        Trading Workspace
                    </span>
                    <h3 class="mt-2 text-lg font-extrabold tracking-tight text-white sm:text-xl">Open Trading Chart</h3>
                    <p class="mt-1 max-w-xl text-xs font-medium leading-relaxed text-slate-400 sm:text-[13px]">Jump straight into live candlesticks, indicators, drawings and bar-by-bar replay.</p>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <span class="rounded-lg border border-white/10 bg-white/[0.06] px-2 py-1 text-[10px] font-bold text-slate-300">Live Candles</span>
                        <span class="rounded-lg border border-white/10 bg-white/[0.06] px-2 py-1 text-[10px] font-bold text-slate-300">Indicators</span>
                        <span class="rounded-lg border border-white/10 bg-white/[0.06] px-2 py-1 text-[10px] font-bold text-slate-300">Replay</span>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-4">
                <svg viewBox="0 0 140 64" fill="none" class="hidden h-16 w-28 shrink-0 text-emerald-400 lg:block" aria-hidden="true">
                    <defs>
                        <linearGradient id="traderChartFade" x1="70" y1="6" x2="70" y2="64" gradientUnits="userSpaceOnUse">
                            <stop stop-color="currentColor" stop-opacity="0.25" />
                            <stop offset="1" stop-color="currentColor" stop-opacity="0" />
                        </linearGradient>
                    </defs>
                    <path d="M2 52L24 40L44 46L66 26L88 32L112 12L136 6V62H2V52Z" fill="url(#traderChartFade)" />
                    <path d="M2 52L24 40L44 46L66 26L88 32L112 12L136 6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                    <circle cx="136" cy="6" r="3.5" fill="currentColor" />
                </svg>

                <span class="inline-flex w-full shrink-0 items-center justify-center gap-2 rounded-xl bg-emerald-400 px-4 py-2.5 text-xs font-black text-slate-950 shadow-lg shadow-emerald-500/20 transition-all duration-300 group-hover:bg-emerald-300 group-hover:shadow-emerald-400/30 sm:w-auto">
                    Launch Chart
                    <x-heroicon-o-arrow-right class="h-4 w-4 transition-transform duration-300 group-hover:translate-x-0.5" />
                </span>
            </div>
        </div>
    </a>

    {{-- Quick access --}}
    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
        <button type="button" @click="$store.popup.open('profile-info-drawer'); Livewire.dispatch('open-profile-info-drawer')" class="group relative flex cursor-pointer items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 text-left shadow-sm transition-all duration-300 hover:-translate-y-1 hover:border-emerald-400/60 hover:shadow-xl hover:shadow-emerald-500/5 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-emerald-500/40">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-emerald-100 bg-emerald-50 text-emerald-600 transition-transform duration-300 group-hover:scale-110 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-400">
                <x-heroicon-o-user-circle class="h-5 w-5" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-extrabold tracking-tight text-slate-900 dark:text-white">Update Profile</p>
                <p class="mt-0.5 truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">Change your name, username, email and mobile.</p>
            </div>
            <x-heroicon-o-arrow-right class="h-4 w-4 shrink-0 text-slate-300 transition-all duration-300 group-hover:translate-x-0.5 group-hover:text-emerald-600 dark:text-slate-600 dark:group-hover:text-emerald-400" />
        </button>

        <button type="button" @click="$store.popup.open('profile-password-drawer'); Livewire.dispatch('open-password-drawer')" class="group relative flex cursor-pointer items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 text-left shadow-sm transition-all duration-300 hover:-translate-y-1 hover:border-amber-400/60 hover:shadow-xl hover:shadow-amber-500/5 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-amber-500/40">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-amber-100 bg-amber-50 text-amber-600 transition-transform duration-300 group-hover:scale-110 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-400">
                <x-heroicon-o-lock-closed class="h-5 w-5" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-extrabold tracking-tight text-slate-900 dark:text-white">Change Password</p>
                <p class="mt-0.5 truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">Update your account password securely.</p>
            </div>
            <x-heroicon-o-arrow-right class="h-4 w-4 shrink-0 text-slate-300 transition-all duration-300 group-hover:translate-x-0.5 group-hover:text-amber-600 dark:text-slate-600 dark:group-hover:text-amber-400" />
        </button>
    </div>
</x-page-container>