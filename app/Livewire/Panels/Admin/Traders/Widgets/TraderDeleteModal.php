<?php

namespace App\Livewire\Panels\Admin\Traders\Widgets;

use App\Models\User;
use App\Services\UserManagement\UserService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class TraderDeleteModal extends Component
{
    public ?int $userId = null;

    public string $userName = '';

    public string $userEmail = '';

    public string $userCode = '';

    public string $userRole = '';

    #[On('confirm-delete-trader')]
    public function loadUser(int $id): void
    {
        $loadingOff = "\$store.popup.setLoading('trader-delete-modal', false)";

        try {
            $user = User::findOrFail($id);
            Gate::authorize('delete', $user);
        } catch (AuthorizationException) {
            $this->js("\$store.popup.close('trader-delete-modal')");
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to delete this account.', type: 'danger');

            return;
        } catch (\Throwable) {
            $this->js("\$store.popup.close('trader-delete-modal')");
            $this->dispatch('notify-toast', title: 'Not Found', message: 'Trader could not be loaded.', type: 'danger');

            return;
        }

        $this->userId = $user->id;
        $this->userName = $user->full_name;
        $this->userEmail = $user->email;
        $this->userCode = $user->user_code ?? 'N/A';
        $this->userRole = strtoupper($user->role);

        $this->js($loadingOff);
    }

    public function delete(): void
    {
        if (! $this->userId) {
            return;
        }

        try {
            $user = User::findOrFail($this->userId);
            app(UserService::class)->delete($user, auth()->user());

            $this->js("\$store.popup.close('trader-delete-modal')");
            $this->dispatch('trader-saved');
            $this->dispatch('notify-toast', title: 'Trader Deleted', message: "{$this->userName} ({$this->userCode}) soft-deleted.", type: 'success');
        } catch (AuthorizationException) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to delete this account.', type: 'danger');
        } catch (ValidationException $e) {
            $this->dispatch('notify-toast', title: 'Delete Failed', message: $e->validator->errors()->first(), type: 'danger');
        }
    }

    public function render()
    {
        return view('livewire.panels.admin.traders._modals.trader-delete-modal');
    }
}
