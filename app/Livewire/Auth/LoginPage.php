<?php

namespace App\Livewire\Auth;

use App\Services\Auth\AuthService;
use App\Services\Auth\LoginRedirectService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.auth')]
class LoginPage extends Component
{
    public string $identity = '';

    public string $password = '';

    public bool $remember = true;

    protected function rules(): array
    {
        return [
            'identity' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:6', 'max:64'],
            'remember' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'identity.required' => 'Email or username is required.',
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least 6 characters.',
        ];
    }

    public function login(AuthService $authService)
    {
        $this->identity = trim($this->identity);
        $this->validate();

        $user = $authService->authenticate([
            'identity' => $this->identity,
            'password' => $this->password,
            'remember' => $this->remember,
        ]);

        return redirect()->route(LoginRedirectService::getRoute($user));
    }

    public function render()
    {
        return view('livewire.auth.login-page');
    }
}
