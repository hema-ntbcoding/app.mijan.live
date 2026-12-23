{{-- Panel card with identity header + detail tiles skeleton --}}
<div {{ $attributes->merge(['class' => 'w-full overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900']) }} aria-hidden="true">
    <div class="flex animate-pulse flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3.5 dark:border-slate-800">
        <div class="flex min-w-0 items-center gap-3">
            <div class="h-9 w-9 shrink-0 rounded-xl bg-slate-200 dark:bg-slate-800"></div>
            <div class="space-y-2">
                <div class="h-3 w-32 rounded-full bg-slate-200 dark:bg-slate-800"></div>
                <div class="h-2 w-48 max-w-full rounded-full bg-slate-100 dark:bg-slate-800"></div>
            </div>
        </div>
        <div class="h-8 w-28 rounded-xl bg-slate-100 dark:bg-slate-800"></div>
    </div>

    {{-- Identity row --}}
    <div class="flex animate-pulse items-center gap-3 border-b border-slate-100 px-4 py-3.5 dark:border-slate-800">
        <div class="h-11 w-11 shrink-0 rounded-2xl bg-slate-200 dark:bg-slate-800"></div>
        <div class="min-w-0 flex-1 space-y-2">
            <div class="h-3 w-36 max-w-full rounded-full bg-slate-200 dark:bg-slate-800"></div>
            <div class="h-2 w-56 max-w-full rounded-full bg-slate-100 dark:bg-slate-800"></div>
        </div>
        <div class="h-4 w-14 shrink-0 rounded-full bg-slate-100 dark:bg-slate-800"></div>
    </div>

    {{-- Detail tiles --}}
    <div class="grid grid-cols-1 gap-px bg-slate-100 dark:bg-slate-800 sm:grid-cols-2 lg:grid-cols-3">
        @for ($i = 0; $i < 6; $i++)
            <div class="flex animate-pulse items-start gap-2.5 bg-white px-4 py-3 dark:bg-slate-900">
                <div class="mt-0.5 h-7 w-7 shrink-0 rounded-lg bg-slate-100 ring-1 ring-slate-100 ring-inset dark:bg-slate-800 dark:ring-slate-700"></div>
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="h-2 w-16 rounded bg-slate-100 dark:bg-slate-800"></div>
                    <div class="h-2.5 w-28 max-w-full rounded bg-slate-200 dark:bg-slate-800"></div>
                </div>
            </div>
        @endfor
    </div>
</div>
