@php $me = auth()->user(); @endphp

<x-page-container>
    <x-panel-hero
        tone="blue"
        badge="Admin Panel"
        :title="'Welcome back, ' . $me->first_name . '!'"
        subtitle="Manage traders, monitor accounts and keep the platform organised."
    >
        <x-slot:icon>
            <x-heroicon-o-squares-2x2 class="h-5 w-5" />
        </x-slot:icon>

        <x-slot:actions>
            <a href="{{ route('admin.integrations.fyers') }}" wire:navigate.hover class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-chart-bar-square class="h-4 w-4" />
                Fyers Integration
            </a>
            <a href="{{ route('admin.traders') }}" wire:navigate.hover class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-users class="h-4 w-4" />
                Manage Traders
            </a>
        </x-slot:actions>
    </x-panel-hero>

    <livewire:panels.admin.dashboard.widgets.stats-widget />
    <livewire:panels.admin.dashboard.widgets.recent-users-widget />
</x-page-container>
