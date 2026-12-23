@php
    $usersRoute = \Illuminate\Support\Facades\Route::has(auth()->user()->role.'.traders')
        ? route(auth()->user()->role.'.traders')
        : route('admin.traders');
@endphp

<x-panel-card title="Recent Users" subtitle="Latest accounts created on the platform">
    <x-slot:icon>
        <x-heroicon-o-user-plus class="h-4 w-4" />
    </x-slot:icon>

    <x-slot:actions>
        <x-button variant="soft" size="sm" href="{{ $usersRoute }}" wire:navigate>
            Manage Traders
            <x-slot:rightIcon>
                <x-heroicon-o-chevron-right class="h-4 w-4" />
            </x-slot:rightIcon>
        </x-button>
    </x-slot:actions>

    <div class="divide-y divide-slate-100 dark:divide-slate-800/70">
        @forelse($users as $user)
            @php
                $roleStyles = [
                    
                    'admin' => 'bg-blue-500/10 border-blue-500/30 text-blue-700 dark:text-blue-300',
                    'trader' => 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300',
                ];
            @endphp
            <div class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-tr from-blue-600 to-indigo-500 text-xs font-bold text-white shadow-sm">
                    {{ $user->initials }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-bold text-slate-800 dark:text-slate-100">{{ $user->full_name }}</p>
                    <p class="truncate text-[11px] text-slate-500 dark:text-slate-400"><span>@</span>{{ $user->username }} · {{ $user->email }}</p>
                </div>
                <span class="hidden rounded-lg border px-2 py-0.5 text-[10px] font-black uppercase tracking-wider sm:inline-block {{ $roleStyles[$user->role] ?? $roleStyles['trader'] }}">
                    {{ $user->role }}
                </span>
                <x-badge :status="$user->status" />
                <span class="hidden w-20 shrink-0 text-right text-[11px] font-medium text-slate-400 sm:block dark:text-slate-500"><x-timezone :value="$user->created_at" :relative="true" /></span>
            </div>
        @empty
            <div class="flex flex-col items-center justify-center px-4 py-10 text-center">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800">
                    <x-heroicon-o-users class="h-5 w-5" />
                </span>
                <p class="mt-3 text-sm font-bold text-slate-700 dark:text-slate-200">No users yet</p>
                <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">New accounts will appear here once created.</p>
            </div>
        @endforelse
    </div>
</x-panel-card>
