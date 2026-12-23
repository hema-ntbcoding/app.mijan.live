<?php

namespace App\Livewire\Panels\Admin\Traders;

use App\Livewire\Panels\CorePanelComponent;
use Livewire\Attributes\Lazy;

#[Lazy]
class TradersPage extends CorePanelComponent
{
    public function placeholder()
    {
        return view('livewire.panels.admin.traders._widgets.partials.trader-page-skeleton');
    }

    public function render()
    {
        return view('livewire.panels.admin.traders.traders-page');
    }
}
