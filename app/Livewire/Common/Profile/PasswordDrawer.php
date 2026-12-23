<?php

namespace App\Livewire\Common\Profile;

use App\Services\UserManagement\UserService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class PasswordDrawer extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    #[On('open-password-drawer')]
    public function openDrawer(): void
    {
        $this->reset(['current_password', 'password', 'password_confirmation']);
        $this->resetValidation();
    }

    protected function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:64', 'confirmed', 'different:current_password'],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    protected function messages(): array
    {
        return [
            'current_password.required' => 'Enter your current password.',
            'password.required' => 'Enter a new password.',
            'password.min' => 'New password must be at least 8 characters.',
            'password.confirmed' => 'New password and confirmation do not match.',
            'password.different' => 'New password must be different from your current password.',
        ];
    }

    public function save(): void
    {
        $this->validate();

        try {
            app(UserService::class)->updateOwnPassword(
                auth()->user(),
                $this->current_password,
                $this->password,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $this->reset(['current_password', 'password', 'password_confirmation']);
        $this->resetValidation();

        $this->js("\$store.popup.close('profile-password-drawer')");
        $this->dispatch('notify-toast', title: 'Password Changed', message: 'Your password has been updated successfully.', type: 'success');
    }

    public function render()
    {
        return view('livewire.common.profile._modals.password-drawer');
    }
}
