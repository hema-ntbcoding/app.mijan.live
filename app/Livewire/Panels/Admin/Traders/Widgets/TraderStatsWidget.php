<?php

namespace App\Livewire\Panels\Admin\Traders\Widgets;

use App\Services\UserManagement\UserService;
use Livewire\Attributes\On;
use Livewire\Component;

class TraderStatsWidget extends Component
{
    public string $searchQuery = '';

    public string $filterCreatedBy = '';

    public string $filterStatus = '';

    #[On('trader-search-changed')]
    public function updateSearch($search = ''): void
    {
        $this->searchQuery = (string) ($search ?? '');
    }

    #[On('trader-status-changed')]
    public function updateStatus($status = ''): void
    {
        $this->filterStatus = (string) ($status ?? '');
    }

    #[On('trader-creator-changed')]
    public function updateCreator($creator = ''): void
    {
        $this->filterCreatedBy = (string) ($creator ?? '');
    }

    #[On('trader-filters-reset')]
    public function resetAll(): void
    {
        $this->reset(['searchQuery', 'filterCreatedBy', 'filterStatus']);
    }

    #[On('trader-saved')]
    public function refreshStats($id = null): void
    {
        // Re-render hook only
    }

    public function render()
    {
        $stats = app(UserService::class)->statsFor([
            'search' => $this->searchQuery,
            'created_by' => $this->filterCreatedBy,
            'status' => $this->filterStatus,
        ]);

        return view('livewire.panels.admin.traders._widgets.trader-stats-widget', [
            'stats' => $stats,
        ]);
    }
}
