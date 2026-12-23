<x-panel-card title="Account Overview" subtitle="Your profile details at a glance">
    <x-slot:icon>
        <x-heroicon-o-identification class="h-4 w-4" />
    </x-slot:icon>

    <x-slot:actions>
        <x-button variant="soft" size="sm" @click="$store.popup.open('profile-info-drawer'); Livewire.dispatch('open-profile-info-drawer')">
            Edit Profile
            <x-slot:rightIcon>
                <x-heroicon-o-chevron-right class="h-4 w-4" />
            </x-slot:rightIcon>
        </x-button>
    </x-slot:actions>

    {{-- Identity --}}
    <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-3.5 dark:border-slate-800">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-600 to-teal-500 text-sm font-black text-white shadow-lg shadow-emerald-500/25">
            {{ $user->initials }}
        </span>
        <div class="min-w-0 flex-1">
            <h3 class="truncate text-sm font-extrabold tracking-tight text-slate-900 dark:text-white">{{ $user->full_name }}</h3>
            <p class="truncate text-[11px] font-medium text-slate-500 dark:text-slate-400"><span>@</span>{{ $user->username }} · {{ $user->email }}</p>
        </div>
        <x-badge :status="$user->status" :reason="$user->status_reason" />
    </div>

    {{-- Detail grid --}}
    <div class="grid grid-cols-1 gap-px bg-slate-100 dark:bg-slate-800 sm:grid-cols-2 lg:grid-cols-3">
        <div class="flex items-start gap-2.5 bg-white px-4 py-3 dark:bg-slate-900">
            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-slate-500 ring-1 ring-slate-100 ring-inset dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                <x-heroicon-o-envelope class="h-3.5 w-3.5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">Email</p>
                <p class="mt-0.5 truncate text-xs font-bold text-slate-800 dark:text-slate-100">{{ $user->email }}</p>
            </div>
        </div>

        <div class="flex items-start gap-2.5 bg-white px-4 py-3 dark:bg-slate-900">
            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-slate-500 ring-1 ring-slate-100 ring-inset dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                <x-heroicon-o-at-symbol class="h-3.5 w-3.5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">Username</p>
                <p class="mt-0.5 truncate text-xs font-bold text-slate-800 dark:text-slate-100">{{ $user->username }}</p>
            </div>
        </div>

        <div class="flex items-start gap-2.5 bg-white px-4 py-3 dark:bg-slate-900">
            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-slate-500 ring-1 ring-slate-100 ring-inset dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                <x-heroicon-o-phone class="h-3.5 w-3.5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">Mobile</p>
                <p class="mt-0.5 truncate text-xs font-bold text-slate-800 dark:text-slate-100">{{ $user->mobile ? $user->full_phone : '—' }}</p>
            </div>
        </div>

        <div class="flex items-start gap-2.5 bg-white px-4 py-3 dark:bg-slate-900">
            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-slate-500 ring-1 ring-slate-100 ring-inset dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                <x-heroicon-o-identification class="h-3.5 w-3.5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">Trader ID</p>
                <div class="mt-1"><x-copyable-id :value="$user->user_code" title="Copy User ID" /></div>
            </div>
        </div>

        <div class="flex items-start gap-2.5 bg-white px-4 py-3 dark:bg-slate-900">
            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-slate-500 ring-1 ring-slate-100 ring-inset dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                <x-heroicon-o-shield-check class="h-3.5 w-3.5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">Role</p>
                <span class="mt-1 inline-block rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-emerald-700 dark:text-emerald-300">{{ $user->role }}</span>
            </div>
        </div>

        <div class="flex items-start gap-2.5 bg-white px-4 py-3 dark:bg-slate-900">
            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-slate-500 ring-1 ring-slate-100 ring-inset dark:bg-slate-800 dark:text-slate-400 dark:ring-slate-700">
                <x-heroicon-o-calendar-days class="h-3.5 w-3.5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">Member Since</p>
                <p class="mt-0.5 text-xs font-bold text-slate-800 dark:text-slate-100"><x-timezone :value="$user->created_at" format="DD MMM YYYY" /></p>
            </div>
        </div>
    </div>
</x-panel-card>
