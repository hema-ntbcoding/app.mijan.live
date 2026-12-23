@props([
    'title',
    'value',
    'tone' => 'blue',
    'badge' => null,
    'progress' => null,
])

@php
    $tones = [
        'blue' => [
            'hover' => 'hover:border-blue-400/60 hover:shadow-blue-500/5 dark:hover:border-blue-500/40',
            'badge' => 'border-blue-200/60 bg-blue-50 text-blue-600 dark:border-blue-500/30 dark:bg-blue-500/10 dark:text-blue-400',
            'icon' => 'border-blue-100 bg-blue-50 text-blue-600 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-400',
            'bar' => 'bg-blue-600',
        ],
        'emerald' => [
            'hover' => 'hover:border-emerald-400/60 hover:shadow-emerald-500/5 dark:hover:border-emerald-500/40',
            'badge' => 'border-emerald-200/60 bg-emerald-50 text-emerald-600 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-400',
            'icon' => 'border-emerald-100 bg-emerald-50 text-emerald-600 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-400',
            'bar' => 'bg-emerald-500',
        ],
        'rose' => [
            'hover' => 'hover:border-rose-400/60 hover:shadow-rose-500/5 dark:hover:border-rose-500/40',
            'badge' => 'border-rose-200/60 bg-rose-50 text-rose-600 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-400',
            'icon' => 'border-rose-100 bg-rose-50 text-rose-600 dark:border-rose-500/20 dark:bg-rose-500/10 dark:text-rose-400',
            'bar' => 'bg-rose-500',
        ],
        'amber' => [
            'hover' => 'hover:border-amber-400/60 hover:shadow-amber-500/5 dark:hover:border-amber-500/40',
            'badge' => 'border-amber-200/60 bg-amber-50 text-amber-600 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-400',
            'icon' => 'border-amber-100 bg-amber-50 text-amber-600 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-400',
            'bar' => 'bg-amber-500',
        ],
        'violet' => [
            'hover' => 'hover:border-violet-400/60 hover:shadow-violet-500/5 dark:hover:border-violet-500/40',
            'badge' => 'border-violet-200/60 bg-violet-50 text-violet-600 dark:border-violet-500/30 dark:bg-violet-500/10 dark:text-violet-400',
            'icon' => 'border-violet-100 bg-violet-50 text-violet-600 dark:border-violet-500/20 dark:bg-violet-500/10 dark:text-violet-400',
            'bar' => 'bg-violet-500',
        ],
    ];

    $t = $tones[$tone] ?? $tones['blue'];
@endphp

<div class="group relative flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-xl {{ $t['hover'] }} dark:border-slate-800 dark:bg-slate-900">
    <div>
        <div class="mb-2.5 flex items-center justify-between gap-2">
            <span class="truncate text-[10px] font-black uppercase tracking-wider text-slate-400">{{ $title }}</span>
            @if ($badge)
                <span class="shrink-0 rounded-full border px-2 py-0.5 font-mono text-[10px] font-extrabold {{ $t['badge'] }}">{{ $badge }}</span>
            @endif
        </div>

        <div class="flex items-baseline justify-between gap-1">
            <span class="font-mono text-[21px] font-black tracking-tight text-slate-900 dark:text-slate-100">
                {{ is_numeric($value) ? number_format((float) $value) : $value }}
            </span>
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border transition-transform duration-300 group-hover:scale-110 {{ $t['icon'] }}">
                {{ $icon }}
            </div>
        </div>

        @isset($metrics)
            <div class="mt-2.5 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t border-slate-100 pt-2 text-[10px] dark:border-slate-800/60">
                {{ $metrics }}
            </div>
        @endisset
    </div>

    @if ($progress !== null)
        <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
            <div class="h-1.5 rounded-full transition-all duration-500 {{ $t['bar'] }}" style="width: {{ max(0, min(100, (float) $progress)) }}%"></div>
        </div>
    @endif
</div>
