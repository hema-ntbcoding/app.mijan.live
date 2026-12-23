@php
    $inputCls = 'w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-blue-400';
    $labelCls = 'mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400';
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';
    $iconInputCls = 'pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 dark:text-slate-500';
@endphp

<div>
    <x-popup name="profile-password-drawer" :drawer="true" size="md" :title="false" :closable="false">

        <x-slot:header>
            <x-form-drawer-header
                title-id="modal-title-profile-password-drawer"
                title="Change Password"
                badge="Security"
                subtitle="Confirm your current password, then set a new one."
                close="profile-password-drawer"
            >
                <x-slot:icon>
                    <x-heroicon-o-lock-closed class="h-5 w-5" />
                </x-slot:icon>
            </x-form-drawer-header>
        </x-slot:header>

        <form wire:submit="save" novalidate class="space-y-3 font-sans">

            <x-form-section title="Password Security" hint="Minimum 8 characters. Use a strong, unique password.">
                <x-slot:icon>
                    <x-heroicon-o-key class="h-4 w-4" />
                </x-slot:icon>

                <div class="space-y-3">
                    <div x-data="{ show: false }">
                        <label for="profile-current-password-drawer" class="{{ $labelCls }}">Current Password <span class="text-rose-500">*</span></label>
                        <div class="relative">
                            <span class="{{ $iconInputCls }}">
                                <x-heroicon-o-lock-closed class="h-4 w-4" />
                            </span>
                            <input id="profile-current-password-drawer" :type="show ? 'text' : 'password'" wire:model="current_password" autocomplete="current-password" placeholder="Enter your current password" class="{{ $inputCls }} pr-16 pl-10" />
                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-3 flex cursor-pointer items-center text-[10px] font-bold uppercase tracking-wide text-slate-400 hover:text-blue-600 dark:hover:text-blue-400" x-text="show ? 'Hide' : 'Show'"></button>
                        </div>
                        @error('current_password')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div x-data="{ show: false }">
                        <label for="profile-new-password-drawer" class="{{ $labelCls }}">New Password <span class="text-rose-500">*</span></label>
                        <div class="relative">
                            <span class="{{ $iconInputCls }}">
                                <x-heroicon-o-key class="h-4 w-4" />
                            </span>
                            <input id="profile-new-password-drawer" :type="show ? 'text' : 'password'" wire:model="password" autocomplete="new-password" placeholder="Minimum 8 characters" class="{{ $inputCls }} pr-16 pl-10" />
                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-3 flex cursor-pointer items-center text-[10px] font-bold uppercase tracking-wide text-slate-400 hover:text-blue-600 dark:hover:text-blue-400" x-text="show ? 'Hide' : 'Show'"></button>
                        </div>
                        @error('password')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div x-data="{ show: false }">
                        <label for="profile-confirm-password-drawer" class="{{ $labelCls }}">Confirm New Password <span class="text-rose-500">*</span></label>
                        <div class="relative">
                            <span class="{{ $iconInputCls }}">
                                <x-heroicon-o-key class="h-4 w-4" />
                            </span>
                            <input id="profile-confirm-password-drawer" :type="show ? 'text' : 'password'" wire:model="password_confirmation" autocomplete="new-password" placeholder="Repeat new password" class="{{ $inputCls }} pr-16 pl-10" />
                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-3 flex cursor-pointer items-center text-[10px] font-bold uppercase tracking-wide text-slate-400 hover:text-blue-600 dark:hover:text-blue-400" x-text="show ? 'Hide' : 'Show'"></button>
                        </div>
                    </div>
                </div>

                <p class="mt-3 flex items-start gap-1.5 rounded-xl border border-blue-100 bg-blue-50/70 px-3 py-2 text-[11px] font-medium text-blue-700 dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-300">
                    <x-heroicon-o-information-circle class="mt-px h-3.5 w-3.5 shrink-0" />
                    For security, your current password is required to set a new one.
                </p>
            </x-form-section>

        </form>

        <x-slot:footer>
            <div class="flex w-full flex-wrap items-center justify-between gap-3">
                <p class="hidden items-center gap-1.5 text-[11px] font-medium text-slate-400 sm:flex dark:text-slate-500">
                    <span class="text-rose-500">*</span> Required fields
                </p>
                <div class="flex w-full items-center justify-end gap-2 sm:w-auto">
                    <x-button variant="outline" size="sm" class="px-4" @click="$store.popup.close('profile-password-drawer')">Cancel</x-button>
                    <x-button variant="primary" size="sm" class="px-4 shadow-sm" wire:click="save" wire:target="save">
                        <x-slot:leftIcon>
                            <x-heroicon-o-lock-closed class="h-4 w-4" />
                        </x-slot:leftIcon>
                        Update Password
                    </x-button>
                </div>
            </div>
        </x-slot:footer>

    </x-popup>
</div>
