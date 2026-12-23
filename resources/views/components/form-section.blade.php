@props([
    'title',
    'hint' => null,
])

<section {{ $attributes->merge(['class' => 'rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-800/40']) }}>
    <div class="mb-3 flex items-center gap-2">
        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 ring-1 ring-inset ring-blue-100 dark:bg-blue-500/10 dark:text-blue-400 dark:ring-blue-500/20">
            {{ $icon }}
        </span>
        <div class="min-w-0">
            <p class="text-[10px] font-black uppercase tracking-[0.08em] text-slate-700 dark:text-slate-200">{{ $title }}</p>
            @if ($hint)
                <p class="truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">{{ $hint }}</p>
            @endif
        </div>
    </div>

    {{ $slot }}
</section>
