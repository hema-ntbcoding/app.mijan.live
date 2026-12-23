@php
    $me = auth()->user();
    $inputCls = 'w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-blue-400';
    $labelCls = 'mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400';
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';
    $iconInputCls = 'pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 dark:text-slate-500';
@endphp

<div>
    <x-popup name="profile-info-drawer" :drawer="true" size="lg" :title="false" :closable="false">

        <x-slot:header>
            <x-form-drawer-header
                title-id="modal-title-profile-info-drawer"
                title="Update Profile"
                badge="Account"
                subtitle="Update your basic account details."
                close="profile-info-drawer"
            >
                <x-slot:icon>
                    <x-heroicon-o-user-circle class="h-5 w-5" />
                </x-slot:icon>
            </x-form-drawer-header>
        </x-slot:header>

        <form wire:submit="save" novalidate class="space-y-3 font-sans">

            <x-form-section title="Personal Information" hint="Basic identity and contact details.">
                <x-slot:icon>
                    <x-heroicon-o-identification class="h-4 w-4" />
                </x-slot:icon>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="profile-drawer-first-name" class="{{ $labelCls }}">First Name <span class="text-rose-500">*</span></label>
                        <input id="profile-drawer-first-name" type="text" wire:model="first_name" placeholder="John" autocomplete="given-name" class="{{ $inputCls }}" />
                        @error('first_name')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="profile-drawer-last-name" class="{{ $labelCls }}">Last Name</label>
                        <input id="profile-drawer-last-name" type="text" wire:model="last_name" placeholder="Doe" autocomplete="family-name" class="{{ $inputCls }}" />
                        @error('last_name')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="profile-drawer-username" class="{{ $labelCls }}">Username <span class="text-rose-500">*</span></label>
                        <div class="relative">
                            <span class="{{ $iconInputCls }}">
                                <x-heroicon-o-at-symbol class="h-4 w-4" />
                            </span>
                            <input id="profile-drawer-username" type="text" wire:model="username" placeholder="johndoe" autocomplete="username" class="{{ $inputCls }} pl-10" />
                        </div>
                        @error('username')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="profile-drawer-email" class="{{ $labelCls }}">Email <span class="text-rose-500">*</span></label>
                        <div class="relative">
                            <span class="{{ $iconInputCls }}">
                                <x-heroicon-o-envelope class="h-4 w-4" />
                            </span>
                            <input id="profile-drawer-email" type="email" wire:model="email" placeholder="john@example.com" autocomplete="email" class="{{ $inputCls }} pl-10" />
                        </div>
                        @error('email')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <x-fields.mobile
                            country-model="country_code"
                            mobile-model="mobile"
                            label="Mobile"
                        />
                    </div>

                    <div class="sm:col-span-2">
                        <label class="{{ $labelCls }}">Timezone</label>
                        <x-dropdown wire:model="timezone" :options="$timezones" searchable="true" placeholder="Select timezone" size="md" />
                        @error('timezone')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 flex items-center gap-1.5 text-[11px] font-medium text-slate-400 dark:text-slate-500">
                            <x-heroicon-o-globe-alt class="h-3.5 w-3.5 shrink-0" />
                            Current local time:
                            <x-timezone :value="now()" :live="true" class="font-bold text-slate-600 dark:text-slate-300" />
                        </p>
                    </div>
                </div>
            </x-form-section>

            <x-form-section title="Account" hint="Managed by the administrator.">
                <x-slot:icon>
                    <x-heroicon-o-shield-check class="h-4 w-4" />
                </x-slot:icon>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 dark:border-slate-700 dark:bg-slate-900/60">
                        <p class="{{ $labelCls }} mb-1">Role</p>
                        <span class="inline-block rounded-lg border border-blue-500/30 bg-blue-500/10 px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-blue-700 dark:text-blue-300">{{ $me?->role }}</span>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 dark:border-slate-700 dark:bg-slate-900/60">
                        <p class="{{ $labelCls }} mb-1">User Code</p>
                        <x-copyable-id :value="$me?->user_code" title="Copy User ID" />
                    </div>
                </div>
            </x-form-section>

        </form>

        <x-slot:footer>
            <div class="flex w-full flex-wrap items-center justify-between gap-3">
                <p class="hidden items-center gap-1.5 text-[11px] font-medium text-slate-400 sm:flex dark:text-slate-500">
                    <span class="text-rose-500">*</span> Required fields
                </p>
                <div class="flex w-full items-center justify-end gap-2 sm:w-auto">
                    <x-button variant="outline" size="sm" class="px-4" @click="$store.popup.close('profile-info-drawer')">Cancel</x-button>
                    <x-button variant="primary" size="sm" class="px-4 shadow-sm" wire:click="save" wire:target="save">
                        <x-slot:leftIcon>
                            <x-heroicon-o-check class="h-4 w-4" />
                        </x-slot:leftIcon>
                        Save Changes
                    </x-button>
                </div>
            </div>
        </x-slot:footer>

    </x-popup>
</div>
