@props([
    'compact' => false,
])

@if(session()->has('impersonated_by') || session()->has('impersonator_id'))
@php
    $impersonatedUser = auth()->user();
    $userName = $impersonatedUser?->full_name ?? ($impersonatedUser?->username ?? 'User');
    $userCode = $impersonatedUser?->user_code ?? '';
    $userRole = strtoupper($impersonatedUser?->role ?? 'USER');
    $leaveRoute = \Illuminate\Support\Facades\Route::has('impersonate.leave')
        ? route('impersonate.leave')
        : url('/impersonate-leave');
@endphp

<div class="shrink-0 relative z-30 w-full h-8 sm:h-9 bg-slate-950 text-white border-b border-amber-500/50 px-2.5 sm:px-4 flex items-center justify-between font-sans shadow-xs">

    <div class="flex items-center gap-2 min-w-0 flex-1 pr-2">
        <span class="relative flex h-2 w-2 shrink-0">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2 w-2 bg-amber-500"></span>
        </span>

        <div class="flex items-center gap-1.5 min-w-0 text-xs">
            <span class="text-slate-400 font-medium text-[10px] hidden sm:inline shrink-0">Viewing as:</span>

            <span class="font-extrabold text-white text-[11px] sm:text-xs truncate max-w-[140px] sm:max-w-[240px]">
                {{ $userName }}
            </span>

            @if($userCode)
                <span class="font-mono text-[9px] font-bold text-amber-300 bg-amber-500/20 px-1.5 py-0.5 rounded border border-amber-500/30 shrink-0">
                    {{ $userCode }}
                </span>
            @endif

            <span class="text-[9px] font-bold text-slate-400 uppercase hidden md:inline shrink-0">
                • {{ $userRole }}
            </span>
        </div>
    </div>

    <a href="{{ $leaveRoute }}"
       title="Exit Impersonation Session"
       class="shrink-0 inline-flex items-center gap-1 h-6 px-2.5 rounded-md bg-rose-500/20 hover:bg-rose-500 active:bg-rose-600 text-rose-300 hover:text-white border border-rose-500/30 text-[10px] font-black uppercase tracking-wider transition-all duration-150 outline-none cursor-pointer">
        <svg class="h-3 w-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
        </svg>
        <span>Exit</span>
    </a>

</div>
@endif