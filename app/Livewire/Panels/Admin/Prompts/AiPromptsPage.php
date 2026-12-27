<?php

namespace App\Livewire\Panels\Admin\Prompts;

use App\Livewire\Panels\CorePanelComponent;
use App\Services\Ai\AiPromptHistoryService;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class AiPromptsPage extends CorePanelComponent
{
    use WithPagination;

    #[Url(as: 'q', history: true, keep: false)]
    public string $search = '';

    #[Url(as: 'range', history: true, keep: false)]
    public string $range = 'all';

    public int $perPage = 10;

    public function updatedSearch($value): void
    {
        $clean = strip_tags((string) $value);
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $this->search = trim(mb_substr($clean, 0, 120));
        $this->resetPage();
    }

    public function updatedRange($value): void
    {
        $this->range = in_array($value, ['all', 'today', '7d', '30d'], true) ? $value : 'all';
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function render(AiPromptHistoryService $service)
    {
        $range = in_array($this->range, ['all', 'today', '7d', '30d'], true) ? $this->range : 'all';

        return view('livewire.panels.admin.prompts.ai-prompts-page', [
            'prompts' => $service->paginate($this->search, $this->perPage, $range),
            'stats' => $service->stats($this->search, $range),
        ]);
    }
}
