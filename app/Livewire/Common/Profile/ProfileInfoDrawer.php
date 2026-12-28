<?php

namespace App\Livewire\Common\Profile;

use App\Rules\ValidMobile;
use App\Services\Geo\CountryService;
use App\Services\Geo\TimezoneService;
use App\Services\UserManagement\UserService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class ProfileInfoDrawer extends Component
{
    public string $first_name = '';

    public string $last_name = '';

    public string $username = '';

    public string $email = '';

    public string $country_code = '+91';

    public string $mobile = '';

    public string $timezone = 'auto';

    public function mount(): void
    {
        $this->fillFromUser();
    }

    protected function fillFromUser(): void
    {
        $user = auth()->user();

        if (! $user) {
            return;
        }

        $this->first_name = (string) $user->first_name;
        $this->last_name = (string) ($user->last_name ?? '');
        $this->username = (string) ($user->username ?? '');
        $this->email = (string) $user->email;
        $this->country_code = $user->country_code ?: '+91';
        $this->mobile = (string) ($user->mobile ?? '');
        $this->timezone = TimezoneService::normalize($user->timezone ?? 'auto');
    }

    #[On('open-profile-info-drawer')]
    public function openDrawer(): void
    {
        $this->fillFromUser();
        $this->resetValidation();
    }

    public function updatedMobile($value): void
    {
        $this->mobile = (string) preg_replace('/\D+/', '', (string) $value);
    }

    protected function rules(): array
    {
        $userId = auth()->id();

        return [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'username' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('users', 'username')->ignore($userId)],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($userId)],
            'country_code' => ['required', 'string', Rule::in(CountryService::allowedDialCodes())],
            'mobile' => array_values(array_filter([
                'nullable',
                'string',
                'max:15',
                $this->mobile !== '' ? new ValidMobile($this->country_code) : null,
                Rule::unique('users', 'mobile')->where('country_code', $this->country_code)->ignore($userId),
            ])),
            'timezone' => ['required', 'string', Rule::in(TimezoneService::allowed())],
        ];
    }

    public function save(): void
    {
        $this->validate();

        try {
            $updated = app(UserService::class)->updateOwnProfile(auth()->user(), [
                'first_name' => $this->first_name,
                'last_name' => $this->last_name,
                'username' => $this->username,
                'email' => $this->email,
                'country_code' => $this->country_code,
                'mobile' => $this->mobile !== '' ? $this->mobile : null,
                'timezone' => $this->timezone,
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $this->resetValidation();

        $this->js("\$store.popup.close('profile-info-drawer')");
        $this->dispatch(
            'profile-updated',
            name: $updated->full_name,
            initials: $updated->initials,
            email: $updated->email,
            timezone: $this->timezone,
        );
        $this->dispatch('notify-toast', title: 'Profile Updated', message: 'Your profile details have been saved.', type: 'success');
    }

    public function render()
    {
        return view('livewire.common.profile._modals.profile-info-drawer', [
            'timezones' => TimezoneService::options(),
        ]);
    }
}
