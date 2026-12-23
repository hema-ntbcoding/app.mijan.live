<?php

namespace App\Livewire\Panels\Admin\Dashboard\Widgets;

use App\Services\UserManagement\UserService;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class RecentUsersWidget extends Component
{
    public function placeholder()
    {
        return view('components.skeletons.list-card', ['rows' => 6]);
    }

    public function render()
    {
        return view('livewire.panels.admin.dashboard.widgets.recent-users-widget', [
            'users' => app(UserService::class)->recentUsers(6),
        ]);
    }
}
