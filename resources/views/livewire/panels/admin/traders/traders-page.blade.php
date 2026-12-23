<x-page-container>
    {{-- Traders stats (connected to table filters) --}}
    <livewire:panels.admin.traders.widgets.trader-stats-widget />

    {{-- Traders data table --}}
    <livewire:panels.admin.traders.widgets.traders-table-widget />

    {{-- Create / Edit trader drawer --}}
    <livewire:panels.admin.traders.widgets.trader-form-drawer />

    {{-- Soft-delete confirmation modal --}}
    <livewire:panels.admin.traders.widgets.trader-delete-modal />
</x-page-container>
