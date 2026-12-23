<div>
    <x-popup name="trader-delete-modal" title="Delete Trader" size="sm">

        {{-- Loading skeleton while user details are fetched --}}
        <div x-show="$store.popup.isLoading('trader-delete-modal')" x-cloak class="space-y-4 py-1" aria-hidden="true">
            <div class="flex animate-pulse items-start gap-3">
                <div class="h-10 w-10 shrink-0 rounded-2xl bg-slate-200 dark:bg-slate-700"></div>
                <div class="min-w-0 flex-1 space-y-2 pt-0.5">
                    <div class="h-3 w-52 max-w-full rounded-full bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-2 w-full rounded-full bg-slate-100 dark:bg-slate-800"></div>
                    <div class="h-2 w-3/4 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                </div>
            </div>
            <div class="animate-pulse rounded-2xl border border-slate-200 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-800/40">
                <div class="h-3 w-32 max-w-full rounded-full bg-slate-200 dark:bg-slate-700"></div>
                <div class="mt-2 h-2 w-44 max-w-full rounded-full bg-slate-100 dark:bg-slate-800"></div>
                <div class="mt-2.5 flex items-center gap-2">
                    <div class="h-4 w-20 rounded bg-white ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700"></div>
                    <div class="h-4 w-14 rounded bg-rose-50 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:ring-rose-500/20"></div>
                </div>
            </div>
        </div>

        {{-- Actual content --}}
        <div x-show="! $store.popup.isLoading('trader-delete-modal')" class="space-y-4 py-1">
            <div class="flex items-start gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-rose-50 text-rose-600 dark:bg-rose-500/10 dark:text-rose-400">
                    <x-heroicon-o-trash class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-slate-900 dark:text-white">Are you sure you want to delete this trader?</p>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                        This will soft-delete the account. The trader will no longer be able to log in.
                    </p>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-800/40">
                <p class="text-xs font-bold text-slate-800 dark:text-slate-100">{{ $userName }}</p>
                <p class="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">{{ $userEmail }}</p>
                <div class="mt-1.5 flex items-center gap-2">
                    <span class="rounded bg-white px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700">{{ $userCode }}</span>
                    <span class="rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-black uppercase tracking-wider text-rose-600 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-400 dark:ring-rose-500/20">{{ $userRole }}</span>
                </div>
            </div>
        </div>

        <x-slot:footer>
            <div x-show="$store.popup.isLoading('trader-delete-modal')" x-cloak class="flex animate-pulse items-center gap-2.5" aria-hidden="true">
                <div class="h-8 w-20 rounded-xl bg-slate-200 dark:bg-slate-700"></div>
                <div class="h-8 w-28 rounded-xl bg-slate-200 dark:bg-slate-700"></div>
            </div>
            <div x-show="! $store.popup.isLoading('trader-delete-modal')" class="flex items-center gap-2.5">
                <x-button variant="outline" size="sm" @click="$store.popup.close('trader-delete-modal')">Cancel</x-button>
                <x-button variant="danger" size="sm" wire:click="delete" wire:target="delete">Delete Trader</x-button>
            </div>
        </x-slot:footer>

    </x-popup>
</div>
