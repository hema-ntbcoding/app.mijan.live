@php
    $roleName = strtoupper($userRole ?? (auth()->user()?->role ?? 'USER'));
    $dashboardRoute = \Illuminate\Support\Facades\Route::has(strtolower($userRole) . '.dashboard')
        ? route(strtolower($userRole) . '.dashboard')
        : url('/');
@endphp

<div class="flex h-16 w-full items-center border-b border-slate-200/80 bg-white/60 px-4 backdrop-blur-md dark:border-slate-800/80 dark:bg-slate-900/60">
    <a href="{{ $dashboardRoute }}" class="group flex w-full items-center gap-3">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white shadow-lg shadow-blue-500/30 transition-transform duration-300 group-hover:scale-105">
            <x-heroicon-o-cube class="h-5 w-5" />
        </div>
        <div class="flex min-w-0 flex-col justify-center">
            <span class="truncate text-sm font-black tracking-tight text-slate-900 dark:text-white">{{ config('app.name', 'Core Structure') }}</span>
            <div class="flex items-center gap-1.5">
                <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500"></span>
                <span class="truncate text-[9px] font-black uppercase tracking-widest text-slate-500 dark:text-slate-400">{{ $roleName }} Console</span>
            </div>
        </div>
    </a>
</div>
