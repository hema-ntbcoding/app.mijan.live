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

    public int $perPage = 10;

    public function updatedSearch($value): void
    {
        $clean = strip_tags((string) $value);
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $this->search = trim(mb_substr($clean, 0, 120));
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function render(AiPromptHistoryService $service)
    {
        return view('livewire.panels.admin.prompts.ai-prompts-page', [
            'prompts' => $service->paginate($this->search, $this->perPage),
            'stats' => $service->stats($this->search),
        ]);
    }
}
