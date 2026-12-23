@php
    $total = max((int) $stats['total'], 1);
    $activeShare = round(($stats['active'] / $total) * 100, 1);
    $restricted = (int) $stats['blocked'] + (int) $stats['suspended'];
    $restrictedShare = round(($restricted / $total) * 100, 1);
    $newTodayShare = round(((int) $stats['new_today'] / $total) * 100, 1);
    $isFiltered = trim($searchQuery) !== '' || $filterStatus !== '' || $filterCreatedBy !== '';
@endphp

<div class="relative w-full font-sans">

    {{-- Skeleton while filters are loading --}}
    <div wire:loading class="w-full">
        @include('livewire.panels.admin.traders._widgets.partials.trader-stats-skeleton')
    </div>

    {{-- Actual stat cards --}}
    <x-stats-grid wire:loading.remove>

        <x-stat-card
            title="Total Traders"
            :value="$stats['total']"
            tone="blue"
            :badge="$isFiltered ? 'Filtered' : 'All Traders'"
            :progress="$activeShare"
        >
            <x-slot:icon>
                <x-heroicon-o-users class="h-4.5 w-4.5" />
            </x-slot:icon>
            <x-slot:metrics>
                <div class="flex items-center gap-1">
                    <span class="font-medium text-slate-400">Active:</span>
                    <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ $stats['active'] }}</span>
                </div>
                <div class="flex items-center gap-1">
                    <span class="font-medium text-slate-400">Restricted:</span>
                    <span class="font-mono font-bold text-rose-600 dark:text-rose-400">{{ $restricted }}</span>
                </div>
            </x-slot:metrics>
        </x-stat-card>

        <x-stat-card
            title="Active Traders"
            :value="$stats['active']"
            tone="emerald"
            :badge="$activeShare . '% Active'"
            :progress="$activeShare"
        >
            <x-slot:icon>
                <x-heroicon-o-check-circle class="h-4.5 w-4.5" />
            </x-slot:icon>
            <x-slot:metrics>
                <div class="flex items-center gap-1">
                    <span class="font-medium text-slate-400">Total:</span>
                    <span class="font-mono font-bold text-slate-600 dark:text-slate-300">{{ $stats['traders'] }}</span>
                </div>
                <div class="flex items-center gap-1">
                    <span class="font-medium text-slate-400">New today:</span>
                    <span class="font-mono font-bold text-blue-600 dark:text-blue-400">{{ $stats['new_today'] }}</span>
                </div>
            </x-slot:metrics>
        </x-stat-card>

        <x-stat-card
            title="Blocked / Suspended"
            :value="$restricted"
            tone="rose"
            badge="Restricted"
            :progress="$restrictedShare"
        >
            <x-slot:icon>
                <x-heroicon-o-no-symbol class="h-4.5 w-4.5" />
            </x-slot:icon>
            <x-slot:metrics>
                <div class="flex items-center gap-1">
                    <span class="font-medium text-slate-400">Blocked:</span>
                    <span class="font-mono font-bold text-rose-600 dark:text-rose-400">{{ $stats['blocked'] }}</span>
                </div>
                <div class="flex items-center gap-1">
                    <span class="font-medium text-slate-400">Suspended:</span>
                    <span class="font-mono font-bold text-amber-600 dark:text-amber-400">{{ $stats['suspended'] }}</span>
                </div>
            </x-slot:metrics>
        </x-stat-card>

        <x-stat-card
            title="New Traders Today"
            :value="$stats['new_today']"
            tone="violet"
            badge="Today"
            :progress="$newTodayShare"
        >
            <x-slot:icon>
                <x-heroicon-o-sparkles class="h-4.5 w-4.5" />
            </x-slot:icon>
            <x-slot:metrics>
                <div class="flex items-center gap-1">
                    <span class="font-medium text-slate-400">Total:</span>
                    <span class="font-mono font-bold text-slate-600 dark:text-slate-300">{{ $stats['total'] }}</span>
                </div>
                <div class="flex items-center gap-1">
                    <span class="font-medium text-slate-400">Share:</span>
                    <span class="font-mono font-bold text-violet-600 dark:text-violet-400">{{ $newTodayShare }}%</span>
                </div>
            </x-slot:metrics>
        </x-stat-card>

    </x-stats-grid>
</div>
