@php $footerUser = auth()->user(); @endphp

<div class="border-t border-slate-200/80 p-3 dark:border-slate-800/80">
    <div class="flex items-center gap-3 rounded-2xl bg-slate-50 p-2.5 dark:bg-slate-800/50">
        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-slate-700 to-slate-900 text-xs font-black text-white dark:from-slate-200 dark:to-slate-400 dark:text-slate-900">{{ $footerUser?->initials ?? 'U' }}</div>
        <div class="min-w-0 flex-1">
            <p class="truncate text-xs font-bold text-slate-800 dark:text-slate-100">{{ $footerUser?->full_name }}</p>
            <p class="truncate text-[10px] font-semibold text-slate-500 dark:text-slate-400">{{ $footerUser?->user_code }} · {{ strtoupper($footerUser?->role ?? '') }}</p>
        </div>
        <x-theme-toggle size="xs" :compact="true" />
    </div>
</div>
