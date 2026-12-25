<?php

namespace App\Livewire\Panels\Admin\Traders\Widgets;

use App\Enums\MarketType;
use App\Enums\SpecialFeature;
use App\Models\User;
use App\Services\UserManagement\UserService;
use App\Traits\WithDataTable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class TradersTableWidget extends Component
{
    use WithDataTable;

    public $highlightedRowId = null;

    public string $filterStatus = '';

    public ?int $marketTraderId = null;

    public string $marketTraderName = '';

    /** @var array<int, string> */
    public array $marketAccessSelection = [];

    /** @var array<int, string> */
    public array $featureAccessSelection = [];

    public array $tableColumns = [
        ['label' => 'Trader', 'align' => 'left'],
        ['label' => 'Status', 'align' => 'left'],
        ['label' => 'Login Access', 'align' => 'center'],
        ['label' => 'Bot Access', 'align' => 'center'],
        ['label' => 'AI Prompts', 'align' => 'left'],
        ['label' => 'Permissions', 'align' => 'left'],
        ['label' => 'Login', 'align' => 'center'],
        ['label' => 'Joined', 'align' => 'left'],
        ['label' => 'Actions', 'align' => 'right'],
    ];

    public function mount($instanceId = null): void
    {
        $this->mountWithDataTable($instanceId);
    }

    #[On('trader-saved')]
    public function refreshTableAndGlow($id = null): void
    {
        $this->highlightedRowId = $id;
        $this->clearSelectedRecords();
    }

    public function updatedSearchQuery($value): void
    {
        $cleanString = strip_tags((string) $value);
        $cleanString = preg_replace('/[^a-zA-Z0-9\s@\.\-_]/', '', $cleanString);
        $this->searchQuery = trim(substr($cleanString, 0, 50));

        $this->resetPage('page_'.$this->tableInstanceId);
        $this->dispatch('trader-search-changed', search: $this->searchQuery);
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage('page_'.$this->tableInstanceId);
        $this->dispatch('trader-status-changed', status: $this->filterStatus);
    }

    public function resetFilters(): void
    {
        $this->reset(['searchQuery', 'filterStatus']);
        $this->clearSelectedRecords();
        $this->resetPage('page_'.$this->tableInstanceId);
        $this->dispatch('trader-filters-reset');
        $this->dispatch('notify-toast', title: 'Reset', message: 'Trader filters reset successfully.', type: 'info');
    }

    protected function filters(): array
    {
        return [
            'search' => $this->searchQuery,
            'status' => $this->filterStatus,
        ];
    }

    public function toggleLoginAccess(int $userId): void
    {
        $target = User::findOrFail($userId);

        try {
            $enabled = app(UserService::class)->toggleLoginAccess($target, auth()->user());

            $this->dispatch('notify-toast', title: 'Permission Updated', message: 'Login access '.($enabled ? 'enabled' : 'disabled').' for '.$target->full_name.'.', type: 'success');
        } catch (AuthorizationException) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to modify this account.', type: 'danger');
        } catch (ValidationException $e) {
            $this->dispatch('notify-toast', title: 'Not Allowed', message: $e->validator->errors()->first(), type: 'danger');
        }
    }

    public function toggleBotAccess(int $userId): void
    {
        $target = User::findOrFail($userId);

        try {
            $enabled = app(UserService::class)->toggleBotAccess($target, auth()->user());

            $this->dispatch('notify-toast', title: 'Bot Access Updated', message: 'Trader Bot access '.($enabled ? 'enabled' : 'disabled').' for '.$target->full_name.'.', type: 'success');
        } catch (AuthorizationException) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to modify this account.', type: 'danger');
        } catch (ValidationException $e) {
            $this->dispatch('notify-toast', title: 'Not Allowed', message: $e->validator->errors()->first(), type: 'danger');
        }
    }

    public function updatePromptLimit(int $userId, $limit = null): void
    {
        $target = User::findOrFail($userId);

        try {
            $newLimit = app(UserService::class)->updatePromptLimit($target, $limit, auth()->user());

            $this->dispatch('notify-toast', title: 'Prompt Limit Updated', message: "Trader Bot limit set to {$newLimit} for {$target->full_name}.", type: 'success');
        } catch (AuthorizationException) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to modify this account.', type: 'danger');
        } catch (ValidationException $e) {
            $this->dispatch('notify-toast', title: 'Invalid Limit', message: $e->validator->errors()->first(), type: 'danger');
        }
    }

    public function openMarketAccess(int $userId): void
    {
        $target = User::findOrFail($userId);
        $actor = auth()->user();

        if (! $actor || ! $actor->can('update', $target)) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to modify market access for this account.', type: 'danger');

            return;
        }

        $this->resetValidation();
        $this->marketTraderId = $target->id;
        $this->marketTraderName = $target->full_name;
        $this->marketAccessSelection = $target->allowedMarketTypes();
        $this->featureAccessSelection = $target->allowedFeatures();

        $this->js("\$store.popup.open('trader-market-access')");
    }

    public function openPermissions(int $userId): void
    {
        $this->openMarketAccess($userId);
    }

    public function allowAllMarkets(): void
    {
        $this->marketAccessSelection = MarketType::values();
    }

    public function clearAllMarkets(): void
    {
        $this->marketAccessSelection = [];
    }

    public function allowAllFeatures(): void
    {
        $this->featureAccessSelection = SpecialFeature::values();
    }

    public function clearAllFeatures(): void
    {
        $this->featureAccessSelection = [];
    }

    public function saveMarketAccess(): void
    {
        if (! $this->marketTraderId) {
            return;
        }

        $target = User::find($this->marketTraderId);

        if (! $target) {
            $this->dispatch('notify-toast', title: 'Not Found', message: 'Trader account could not be found.', type: 'danger');

            return;
        }

        try {
            $result = app(UserService::class)->updatePermissions(
                $target,
                array_values($this->marketAccessSelection),
                array_values($this->featureAccessSelection),
                auth()->user(),
            );
            $selected = $result['markets'];
            $selectedFeatures = $result['features'];
            $total = count(MarketType::cases());
            $count = count($selected);
            $featureTotal = count(SpecialFeature::cases());
            $featureCount = count($selectedFeatures);

            $marketMessage = match (true) {
                $count === $total => "all {$total} market types",
                $count === 0 => 'no market types',
                default => "{$count} of {$total} market types",
            };
            $featureMessage = match (true) {
                $featureCount === $featureTotal => "all {$featureTotal} special features",
                $featureCount === 0 => 'no special features',
                default => "{$featureCount} of {$featureTotal} special features",
            };

            $this->dispatch('notify-toast', title: 'Permissions Updated', message: "Enabled {$marketMessage} and {$featureMessage} for {$target->full_name}.", type: 'success');
            $this->marketTraderId = null;
            $this->marketTraderName = '';
            $this->marketAccessSelection = [];
            $this->featureAccessSelection = [];
            $this->js("\$store.popup.close('trader-market-access')");
        } catch (AuthorizationException) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to modify this account.', type: 'danger');
        } catch (ValidationException $e) {
            $this->dispatch('notify-toast', title: 'Invalid Selection', message: $e->validator->errors()->first(), type: 'danger');
        }
    }

    /**
     * @return array<int, array{value: string, label: string, hint: string}>
     */
    protected function marketTypeOptions(): array
    {
        $hints = [
            MarketType::Forex->value => 'Currency pairs like EURUSD, GBPUSD',
            MarketType::Metal->value => 'Gold, silver and other metals',
            MarketType::Crypto->value => 'Bitcoin, Ethereum and crypto pairs',
            MarketType::Index->value => 'NIFTY, SENSEX and global indices',
            MarketType::Synthetic->value => 'Custom / generated chart datasets',
            MarketType::Equity->value => 'Stocks and ETFs',
            MarketType::Futures->value => 'Index and commodity futures',
            MarketType::Options->value => 'CE / PE option contracts',
            MarketType::Commodity->value => 'MCX commodities',
            MarketType::Currency->value => 'Currency derivatives',
        ];

        return array_map(
            fn (MarketType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'hint' => $hints[$type->value] ?? '',
            ],
            MarketType::cases(),
        );
    }

    /**
     * @return array<int, array{value: string, label: string, hint: string}>
     */
    protected function featureOptions(): array
    {
        return array_map(
            fn (SpecialFeature $feature): array => [
                'value' => $feature->value,
                'label' => $feature->label(),
                'hint' => $feature->hint(),
            ],
            SpecialFeature::cases(),
        );
    }

    public function selectAllAcrossPages(): void
    {
        $ids = app(UserService::class)->matchingIds($this->filters());
        $this->selectAllRecordsAcrossPages($ids);
    }

    public function bulkUpdateStatus(string $status): void
    {
        if (empty($this->selectedRecords)) {
            $this->dispatch('notify-toast', title: 'No Selection', message: 'Please select at least one trader.', type: 'warning');

            return;
        }

        try {
            $count = app(UserService::class)->bulkUpdateStatus($this->selectedRecords, $status, auth()->user());
            $this->clearSelectedRecords();
            $this->dispatch('trader-saved');
            $this->dispatch('notify-toast', title: 'Bulk Action', message: "{$count} trader(s) marked as ".strtoupper($status).'.', type: 'success');
        } catch (ValidationException $e) {
            $this->dispatch('notify-toast', title: 'Bulk Action Failed', message: $e->validator->errors()->first(), type: 'danger');
        }
    }

    public function bulkUpdateLoginPermission(bool $enable): void
    {
        if (empty($this->selectedRecords)) {
            $this->dispatch('notify-toast', title: 'No Selection', message: 'Please select at least one trader.', type: 'warning');

            return;
        }

        $count = app(UserService::class)->bulkUpdateLoginPermission($this->selectedRecords, $enable, auth()->user());
        $this->clearSelectedRecords();
        $this->dispatch('notify-toast', title: 'Bulk Permission', message: 'Login access '.($enable ? 'enabled' : 'disabled')." for {$count} trader(s).", type: 'success');
    }

    public function placeholder()
    {
        return view('livewire.panels.admin.traders._widgets.partials.trader-table-skeleton');
    }

    public function render()
    {
        $service = app(UserService::class);

        return view('livewire.panels.admin.traders._widgets.traders-table-widget', [
            'records' => $service->paginate($this->filters(), $this->recordsPerPage, 'page_'.$this->tableInstanceId),
            'columns' => $this->tableColumns,
            'marketTypeOptions' => $this->marketTypeOptions(),
            'marketTypesTotal' => count(MarketType::cases()),
            'selectedMarketCount' => count(array_intersect(MarketType::values(), array_map('strval', array_filter($this->marketAccessSelection, 'is_scalar')))),
            'featureOptions' => $this->featureOptions(),
            'featuresTotal' => count(SpecialFeature::cases()),
            'selectedFeatureCount' => count(array_intersect(SpecialFeature::values(), array_map('strval', array_filter($this->featureAccessSelection, 'is_scalar')))),
            'statuses' => [
                ['value' => '', 'label' => 'All Statuses'],
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'blocked', 'label' => 'Blocked'],
                ['value' => 'suspended', 'label' => 'Suspended'],
            ],
        ]);
    }
}
