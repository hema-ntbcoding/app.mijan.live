<?php

namespace App\Livewire\Panels\Admin\Traders\Widgets;

use App\Models\User;
use App\Rules\ValidMobile;
use App\Services\Geo\CountryService;
use App\Services\UserManagement\UserService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class TraderFormDrawer extends Component
{
    public bool $isEditMode = false;

    public ?int $traderId = null;

    // Form state
    public string $first_name = '';

    public string $last_name = '';

    public string $username = '';

    public string $email = '';

    public string $country_code = '+91';

    public string $mobile = '';

    public string $role = 'trader';

    public string $status = 'active';

    public string $status_reason = '';

    public string $password = '';

    /**
     * Roles the current actor is allowed to assign (admin manages traders only).
     */
    protected function availableRoles(): array
    {
        return ['trader'];
    }

    protected function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'username' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('users', 'username')->ignore($this->traderId)],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($this->traderId)],
            'country_code' => ['required', 'string', Rule::in(CountryService::allowedDialCodes())],
            'mobile' => array_values(array_filter([
                'nullable',
                'string',
                'max:15',
                $this->mobile !== '' ? new ValidMobile($this->country_code) : null,
                Rule::unique('users', 'mobile')->where('country_code', $this->country_code)->ignore($this->traderId),
            ])),
            'role' => ['required', Rule::in($this->availableRoles())],
            'status' => ['required', 'in:active,blocked,suspended'],
            'status_reason' => ['nullable', 'string', 'max:255'],
            'password' => [$this->isEditMode ? 'nullable' : 'required', 'string', 'min:8', 'max:64'],
        ];
    }

    public function updatedStatus(string $val): void
    {
        if ($val === 'active') {
            $this->status_reason = '';
        }
    }

    public function updatedMobile($value): void
    {
        $this->mobile = (string) preg_replace('/\D+/', '', (string) $value);
    }

    #[On('create-trader')]
    public function openCreateModal(): void
    {
        $loadingOff = "\$store.popup.setLoading('trader-form-drawer', false)";

        try {
            Gate::authorize('create', User::class);
        } catch (AuthorizationException) {
            $this->js($loadingOff);
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to create traders.', type: 'danger');

            return;
        }

        $this->reset(['traderId', 'first_name', 'last_name', 'username', 'email', 'mobile', 'status_reason', 'password']);
        $this->resetValidation();

        $this->isEditMode = false;
        $this->country_code = '+91';
        $this->role = 'trader';
        $this->status = 'active';

        $this->js($loadingOff);
    }

    #[On('edit-trader')]
    public function openEditModal(int $id): void
    {
        $loadingOff = "\$store.popup.setLoading('trader-form-drawer', false)";

        try {
            $user = User::findOrFail($id);
            Gate::authorize('update', $user);
        } catch (AuthorizationException) {
            $this->js($loadingOff);
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to edit this trader.', type: 'danger');

            return;
        } catch (\Throwable) {
            $this->js($loadingOff);
            $this->dispatch('notify-toast', title: 'Not Found', message: 'Trader could not be loaded.', type: 'danger');

            return;
        }

        $this->resetValidation();

        $this->isEditMode = true;
        $this->traderId = $user->id;
        $this->first_name = $user->first_name;
        $this->last_name = $user->last_name ?? '';
        $this->username = $user->username ?? '';
        $this->email = $user->email;
        $this->country_code = $user->country_code;
        $this->mobile = $user->mobile ?? '';
        $this->role = $user->role;
        $this->status = $user->status;
        $this->status_reason = $user->status_reason ?? '';
        $this->password = '';

        // Data is ready on the client only after this response is applied.
        $this->js($loadingOff);
    }

    public function save(): void
    {
        $this->validate();

        $actor = auth()->user();
        $service = app(UserService::class);

        $data = [
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'username' => $this->username,
            'email' => $this->email,
            'country_code' => $this->country_code,
            'mobile' => $this->mobile,
            'role' => $this->role,
            'status' => $this->status,
            'status_reason' => $this->status_reason,
            'password' => $this->password,
        ];

        try {
            if ($this->isEditMode) {
                $trader = $service->update(User::findOrFail($this->traderId), $data, $actor);
                $message = 'Trader profile updated successfully.';
            } else {
                $trader = $service->create($data, $actor);
                $message = 'Trader created successfully.';
            }

            $this->js("\$store.popup.close('trader-form-drawer')");
            $this->dispatch('trader-saved', id: $trader->id);
            $this->dispatch('notify-toast', title: 'Success', message: $message, type: 'success');
        } catch (AuthorizationException) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'You are not allowed to perform this action.', type: 'danger');
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
        } catch (\Throwable $e) {
            $this->addError('general', $e->getMessage());
        }
    }

    public function render()
    {
        $availableRoles = $this->availableRoles();

        $roleOptions = [];
        foreach ($availableRoles as $role) {
            $roleOptions[$role] = ucfirst($role);
        }

        return view('livewire.panels.admin.traders._modals.trader-form-drawer', [
            'availableRoles' => $availableRoles,
            'roleOptions' => $roleOptions,
            'statusOptions' => [
                'active' => 'Active',
                'blocked' => 'Blocked',
                'suspended' => 'Suspended',
            ],
        ]);
    }
}
