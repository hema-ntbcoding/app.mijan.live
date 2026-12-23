@props(['rows' => 5])

{{-- Panel card with avatar list rows skeleton --}}
<div {{ $attributes->merge(['class' => 'w-full overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900']) }} aria-hidden="true">
    <div class="flex animate-pulse flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3.5 dark:border-slate-800">
        <div class="flex min-w-0 items-center gap-3">
            <div class="h-9 w-9 shrink-0 rounded-xl bg-slate-200 dark:bg-slate-800"></div>
            <div class="space-y-2">
                <div class="h-3 w-32 rounded-full bg-slate-200 dark:bg-slate-800"></div>
                <div class="h-2 w-48 max-w-full rounded-full bg-slate-100 dark:bg-slate-800"></div>
            </div>
        </div>
        <div class="h-8 w-32 rounded-xl bg-slate-100 dark:bg-slate-800"></div>
    </div>

    <div class="divide-y divide-slate-100 dark:divide-slate-800/70">
        @for ($i = 0; $i < $rows; $i++)
            <div class="flex animate-pulse items-center gap-3 px-4 py-3">
                <div class="h-9 w-9 shrink-0 rounded-full bg-slate-200 dark:bg-slate-800"></div>
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="h-2.5 w-32 max-w-full rounded-full bg-slate-200 dark:bg-slate-800"></div>
                    <div class="h-2 w-52 max-w-full rounded-full bg-slate-100 dark:bg-slate-800"></div>
                </div>
                <div class="hidden h-4 w-16 shrink-0 rounded-lg bg-slate-100 sm:block dark:bg-slate-800"></div>
                <div class="h-4 w-14 shrink-0 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                <div class="hidden h-2 w-16 shrink-0 rounded bg-slate-100 sm:block dark:bg-slate-800"></div>
            </div>
        @endfor
    </div>
</div>
