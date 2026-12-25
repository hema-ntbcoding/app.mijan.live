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
            <a href="{{ route('trader.chart') }}" wire:navigate.hover data-trader-chart-action data-route-pending data-route-pending-label="Opening Chart…" class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-chart-bar-square class="h-4 w-4" data-route-pending-icon />
                <span data-route-pending-spinner aria-hidden="true"></span>
                <span data-route-pending-text>Open Chart</span>
            </a>
        </x-slot:actions>
    </x-panel-hero>

    <livewire:panels.trader.dashboard.widgets.profile-summary-widget />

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