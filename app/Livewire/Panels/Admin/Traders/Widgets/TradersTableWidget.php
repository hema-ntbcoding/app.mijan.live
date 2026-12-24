<?php

namespace App\Livewire\Panels\Admin\Traders\Widgets;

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

    public array $tableColumns = [
        ['label' => 'Trader', 'align' => 'left'],
        ['label' => 'Status', 'align' => 'left'],
        ['label' => 'Login Access', 'align' => 'center'],
        ['label' => 'Bot Access', 'align' => 'center'],
        ['label' => 'AI Prompts', 'align' => 'left'],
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
            'statuses' => [
                ['value' => '', 'label' => 'All Statuses'],
                ['value' => 'active', 'label' => 'Active'],
                ['value' => 'blocked', 'label' => 'Blocked'],
                ['value' => 'suspended', 'label' => 'Suspended'],
            ],
        ]);
    }
}
