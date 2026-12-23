<?php

namespace App\Livewire\Panels;

use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Base class for every panel page component (admin, trader).
 * Layout is resolved per-role inside components/dashboard.blade.php.
 */
#[Layout('components.dashboard')]
abstract class CorePanelComponent extends Component
{
    //
}
