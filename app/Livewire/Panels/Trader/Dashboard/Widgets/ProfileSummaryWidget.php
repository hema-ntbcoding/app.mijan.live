<?php

namespace App\Livewire\Panels\Trader\Dashboard\Widgets;

use App\Models\User;
use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class ProfileSummaryWidget extends Component
{
    public function placeholder()
    {
        return view('components.skeletons.profile-card');
    }

    public function render()
    {
        return view('livewire.panels.trader.dashboard.widgets.profile-summary-widget', [
            'user' => User::find(auth()->id()),
        ]);
    }
}
