<?php

namespace App\Livewire\Panels\Admin\Dashboard\Widgets;

use App\Services\UserManagement\UserService;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class StatsWidget extends Component
{
    public function placeholder()
    {
        return view('components.skeletons.stats-cards', ['count' => 4]);
    }

    public function render()
    {
        return view('livewire.panels.admin.dashboard.widgets.stats-widget', [
            'stats' => app(UserService::class)->stats(),
        ]);
    }
}
