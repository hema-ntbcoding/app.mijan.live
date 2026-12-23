@php
    $roleName = strtoupper($userRole ?? (auth()->user()?->role ?? 'USER'));
    $dashboardRoute = \Illuminate\Support\Facades\Route::has(strtolower($userRole) . '.dashboard')
        ? route(strtolower($userRole) . '.dashboard')
        : url('/');
@endphp

<div class="flex h-16 w-full items-center border-b border-slate-200/80 bg-white/60 px-4 backdrop-blur-md dark:border-slate-800/80 dark:bg-slate-900/60">
    <a href="{{ $dashboardRoute }}" class="group flex w-full items-center gap-3">
        <div class="shrink-0 transition-transform duration-300 group-hover:scale-105">
            <x-brand-logo size="h-10 w-10" />
        </div>
        <div class="flex min-w-0 flex-col justify-center">
            <span class="truncate text-sm font-black tracking-tight text-slate-900 dark:text-white">{{ config('app.name', 'Mijan') }}</span>
            <div class="flex items-center gap-1.5">
                <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500"></span>
                <span class="truncate text-[9px] font-black uppercase tracking-widest text-slate-500 dark:text-slate-400">{{ $roleName }} Console</span>
            </div>
        </div>
    </a>
</div>
