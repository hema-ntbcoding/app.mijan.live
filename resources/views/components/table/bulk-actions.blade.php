@props([
    'instanceId',
    'totalRecords' => 0,
    'showSelectAll' => true,
])

{{-- Inherits the parent Alpine scope (x-data from table) - no local x-data/@entangle --}}
<div x-show="selectedRecords.length > 0 || isAllRecordsSelected"
     x-cloak
     x-transition:enter="transition ease-out duration-300 transform"
     x-transition:enter-start="opacity-0 -translate-y-2 scale-[0.98]"
     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
     x-transition:leave="transition ease-in duration-200 transform"
     x-transition:leave-start="opacity-100 translate-y-0 scale-100"
     x-transition:leave-end="opacity-0 -translate-y-2 scale-[0.98]"
     class="relative z-20 mx-4 mb-4 flex flex-col gap-2.5 overflow-hidden rounded-2xl border border-indigo-500/20 bg-white/95 p-3 shadow-[0_8px_30px_-4px_rgba(79,70,229,0.15)] backdrop-blur-xl sm:mx-6 sm:mb-5 sm:px-4 sm:py-3 lg:flex-row lg:items-center lg:justify-between lg:gap-4 dark:border-indigo-500/30 dark:bg-slate-900/95 dark:shadow-[0_8px_30px_-4px_rgba(0,0,0,0.5)]">

    {{-- Subtle background glow --}}
    <div class="pointer-events-none absolute inset-0 bg-linear-to-r from-indigo-50/50 to-transparent dark:from-indigo-900/20"></div>

    {{-- LEFT: selection info + clear --}}
    <div class="relative z-10 flex w-full min-w-0 items-center justify-between gap-2.5 lg:w-auto">
        <div class="flex min-w-0 items-center gap-2.5">
            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-indigo-200/50 bg-indigo-100 text-indigo-600 shadow-inner dark:border-indigo-500/30 dark:bg-indigo-500/20 dark:text-indigo-400">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </div>

            <p class="min-w-0 truncate text-[12px] leading-tight font-bold text-slate-800 sm:text-[13px] dark:text-slate-200">
                <span x-show="!isAllRecordsSelected" x-text="selectedRecords.length" class="text-sm text-indigo-600 dark:text-indigo-400"></span>
                <span x-show="isAllRecordsSelected" class="text-sm text-indigo-600 dark:text-indigo-400">{{ $totalRecords }}</span>
                <span class="font-medium tracking-wide text-slate-500 dark:text-slate-400"> of {{ $totalRecords }} selected</span>
            </p>
        </div>

        <button type="button" @click="clearSelectionUI()"
            class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-lg px-2 py-1.5 text-[11px] font-bold text-slate-500 transition-colors hover:bg-rose-50 hover:text-rose-600 focus:outline-none sm:text-xs dark:text-slate-400 dark:hover:bg-rose-500/10 dark:hover:text-rose-400">
            <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            Clear
        </button>
    </div>

    {{-- RIGHT: actions - single swipeable row on mobile, wraps neatly on larger screens --}}
    <div class="relative z-10 flex w-full min-w-0 items-center gap-2 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden sm:flex-wrap sm:overflow-visible sm:pb-0 lg:w-auto">

        @if($showSelectAll)
            <div class="flex shrink-0 items-center">
                <template x-if="!isAllRecordsSelected && selectedRecords.length < {{ $totalRecords }}">
                    <x-button variant="primary" size="sm" class="px-3.5! shadow-sm hover:shadow"
                        @click="isAllRecordsSelected = true; selectedRecords = [...new Set([...selectedRecords, ...pageIds])]; $wire.selectAllAcrossPages()">
                        <x-slot name="leftIcon">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                        </x-slot>
                        Select All {{ $totalRecords }}
                    </x-button>
                </template>

                <template x-if="isAllRecordsSelected || selectedRecords.length == {{ $totalRecords }}">
                    <x-button variant="soft" size="sm" class="px-3.5! text-slate-700 shadow-sm hover:shadow dark:text-slate-300"
                        @click="clearSelectionUI()">
                        <x-slot name="leftIcon">
                            <svg class="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </x-slot>
                        Unselect All
                    </x-button>
                </template>
            </div>
        @endif

        @if($slot->isNotEmpty())
            @if($showSelectAll)
                <div class="hidden h-5 w-px shrink-0 bg-slate-200 sm:block lg:mx-1 dark:bg-slate-700"></div>
            @endif

            <div class="flex shrink-0 items-center gap-2">
                {{ $slot }}
            </div>
        @endif

    </div>
</div>