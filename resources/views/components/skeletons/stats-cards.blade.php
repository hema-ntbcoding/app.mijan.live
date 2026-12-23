@props(['count' => 4])

{{-- Stats cards skeleton (inner grid only) --}}
<x-stats-grid :count="$count" aria-hidden="true">
    @for ($i = 0; $i < $count; $i++)
        <div class="flex h-[132px] animate-pulse flex-col justify-between rounded-2xl border border-slate-200/70 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div>
                <div class="mb-3 flex items-center justify-between">
                    <div class="h-2.5 w-24 rounded bg-slate-200 dark:bg-slate-800"></div>
                    <div class="h-4 w-12 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                </div>
                <div class="flex items-baseline justify-between">
                    <div class="h-6 w-20 rounded bg-slate-200 dark:bg-slate-800"></div>
                    <div class="h-10 w-10 rounded-xl bg-slate-100 dark:bg-slate-800"></div>
                </div>
            </div>
            <div class="flex items-center justify-between border-t border-slate-100 pt-2.5 dark:border-slate-800/60">
                <div class="h-2 w-20 rounded bg-slate-100 dark:bg-slate-800"></div>
                <div class="h-2 w-14 rounded bg-slate-100 dark:bg-slate-800"></div>
            </div>
        </div>
    @endfor
</x-stats-grid>
