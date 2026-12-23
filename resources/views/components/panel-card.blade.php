@props([
    'title',
    'subtitle' => null,
])

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900']) }}>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3.5 dark:border-slate-800">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600 ring-1 ring-blue-100 ring-inset dark:bg-blue-500/10 dark:text-blue-400 dark:ring-blue-500/20">
                {{ $icon }}
            </span>
            <div class="min-w-0">
                <h3 class="truncate text-sm font-extrabold tracking-tight text-slate-900 dark:text-white">{{ $title }}</h3>
                @if ($subtitle)
                    <p class="mt-0.5 truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">{{ $subtitle }}</p>
                @endif
            </div>
        </div>

        @isset($actions)
            <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>

    {{ $slot }}
</div>
