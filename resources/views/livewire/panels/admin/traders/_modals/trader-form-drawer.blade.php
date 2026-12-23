@php
    $inputCls = 'w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-blue-400';
    $labelCls = 'mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400';
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';
    $dropdownCls = 'rounded-xl! border-slate-200! bg-white! font-medium! dark:border-slate-700! dark:bg-slate-900/60!';
    $iconInputCls = 'pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 dark:text-slate-500';
@endphp

<div>
    <x-popup name="trader-form-drawer" :drawer="true" size="lg" :title="false" :closable="false">

        {{-- Fixed header: hero stays pinned while the body scrolls --}}
        <x-slot:header>
            {{-- Skeleton header while edit data is loading --}}
            <div x-show="$store.popup.isLoading('trader-form-drawer')" x-cloak class="relative overflow-hidden bg-gradient-to-br from-blue-600 via-blue-600 to-indigo-600 px-4 py-3 text-white">
                <div class="pointer-events-none absolute inset-0 opacity-25" style="background-image: radial-gradient(circle at 1px 1px, rgba(255,255,255,.4) 1px, transparent 0); background-size: 16px 16px;"></div>
                <div class="pointer-events-none absolute -top-14 -right-10 h-36 w-36 rounded-full bg-white/15 blur-2xl"></div>
                <div class="relative flex animate-pulse items-center gap-2.5">
                    <div class="h-9 w-9 shrink-0 rounded-xl bg-white/25"></div>
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="h-2.5 w-28 rounded-full bg-white/35"></div>
                        <div class="h-2 w-48 max-w-full rounded-full bg-white/20"></div>
                    </div>
                    <div class="h-8 w-8 shrink-0 rounded-full bg-white/20"></div>
                </div>
            </div>

            <div x-show="! $store.popup.isLoading('trader-form-drawer')">
                <x-form-drawer-header
                    title-id="modal-title-trader-form-drawer"
                    :title="$isEditMode ? 'Edit Trader' : 'Create Trader'"
                    :badge="$isEditMode ? 'Editing' : 'New Trader'"
                    :subtitle="$isEditMode ? 'Update trader details, status and access.' : 'Add a new trader to the platform.'"
                    close="trader-form-drawer"
                >
                    <x-slot:icon>
                        <x-heroicon-o-users class="h-5 w-5" />
                    </x-slot:icon>
                </x-form-drawer-header>
            </div>
        </x-slot:header>

        {{-- Scrollable body: loading skeleton --}}
        <div x-show="$store.popup.isLoading('trader-form-drawer')" x-cloak class="space-y-3 font-sans" aria-hidden="true">
            <div class="animate-pulse rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-800/40">
                <div class="mb-3 flex items-center gap-2">
                    <div class="h-7 w-7 shrink-0 rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                    <div class="space-y-1.5">
                        <div class="h-2 w-32 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                        <div class="h-1.5 w-44 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @for ($i = 0; $i < 6; $i++)
                        <div class="space-y-1.5">
                            <div class="h-2 w-16 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                            <div class="h-10 w-full rounded-xl bg-slate-200/70 dark:bg-slate-800"></div>
                        </div>
                    @endfor
                </div>
            </div>

            <div class="animate-pulse rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-800/40">
                <div class="mb-3 flex items-center gap-2">
                    <div class="h-7 w-7 shrink-0 rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                    <div class="space-y-1.5">
                        <div class="h-2 w-24 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                        <div class="h-1.5 w-40 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @for ($i = 0; $i < 2; $i++)
                        <div class="space-y-1.5">
                            <div class="h-2 w-16 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                            <div class="h-10 w-full rounded-xl bg-slate-200/70 dark:bg-slate-800"></div>
                        </div>
                    @endfor
                </div>
            </div>

            <div class="animate-pulse rounded-2xl border border-slate-200/80 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-800/40">
                <div class="mb-3 flex items-center gap-2">
                    <div class="h-7 w-7 shrink-0 rounded-lg bg-slate-200 dark:bg-slate-700"></div>
                    <div class="space-y-1.5">
                        <div class="h-2 w-20 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                        <div class="h-1.5 w-36 rounded-full bg-slate-100 dark:bg-slate-800"></div>
                    </div>
                </div>
                <div class="space-y-1.5">
                    <div class="h-2 w-24 rounded-full bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-10 w-full rounded-xl bg-slate-200/70 dark:bg-slate-800"></div>
                </div>
            </div>

            <p class="flex items-center justify-center gap-1.5 pt-1 text-[11px] font-semibold text-slate-400 dark:text-slate-500">
                <svg class="h-3.5 w-3.5 animate-spin text-blue-500" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                Loading trader details...
            </p>
        </div>

        {{-- Scrollable body: form --}}
        <div x-show="! $store.popup.isLoading('trader-form-drawer')" class="space-y-3 font-sans">

            @if ($errors->has('general'))
                <div class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300">
                    <x-heroicon-o-exclamation-triangle class="mt-px h-4 w-4 shrink-0" />
                    <span>{{ $errors->first('general') }}</span>
                </div>
            @endif

            {{-- Section: Personal information --}}
            <x-form-section title="Personal Information" hint="Basic identity and contact details.">
                <x-slot:icon>
                    <x-heroicon-o-identification class="h-4 w-4" />
                </x-slot:icon>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="trader-first-name" class="{{ $labelCls }}">First Name <span class="text-rose-500">*</span></label>
                        <input id="trader-first-name" type="text" wire:model="first_name" placeholder="John" autocomplete="off" class="{{ $inputCls }}" />
                        @error('first_name')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="trader-last-name" class="{{ $labelCls }}">Last Name</label>
                        <input id="trader-last-name" type="text" wire:model="last_name" placeholder="Doe" autocomplete="off" class="{{ $inputCls }}" />
                        @error('last_name')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="trader-username" class="{{ $labelCls }}">Username <span class="text-rose-500">*</span></label>
                        <div class="relative">
                            <span class="{{ $iconInputCls }}">
                                <x-heroicon-o-at-symbol class="h-4 w-4" />
                            </span>
                            <input id="trader-username" type="text" wire:model="username" placeholder="johndoe" autocomplete="off" class="{{ $inputCls }} pl-10" />
                        </div>
                        @error('username')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="trader-email" class="{{ $labelCls }}">Email <span class="text-rose-500">*</span></label>
                        <div class="relative">
                            <span class="{{ $iconInputCls }}">
                                <x-heroicon-o-envelope class="h-4 w-4" />
                            </span>
                            <input id="trader-email" type="email" wire:model="email" placeholder="john@example.com" autocomplete="off" class="{{ $inputCls }} pl-10" />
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
                </div>
            </x-form-section>

            {{-- Section: Access & role --}}
            <x-form-section title="Access & Role" hint="Control role, account status and login eligibility.">
                <x-slot:icon>
                    <x-heroicon-o-shield-check class="h-4 w-4" />
                </x-slot:icon>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="{{ $labelCls }}">Role <span class="text-rose-500">*</span></label>
                        <x-dropdown wire:model="role" :options="$roleOptions" placeholder="Select role" size="md" :class="$dropdownCls" />
                        @error('role')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                        @if (count($availableRoles) === 1)
                            <p class="mt-1.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Only trader accounts can be created or managed from this panel.</p>
                        @endif
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">Account Status <span class="text-rose-500">*</span></label>
                        <x-dropdown wire:model.live="status" :options="$statusOptions" placeholder="Select status" size="md" :class="$dropdownCls" />
                        @error('status')
                            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($status !== 'active')
                        <div class="sm:col-span-2">
                            <label for="trader-status-reason" class="{{ $labelCls }}">Status Reason</label>
                            <input id="trader-status-reason" type="text" wire:model="status_reason" placeholder="Reason for block / suspension" autocomplete="off" class="{{ $inputCls }}" />
                            @error('status_reason')
                                <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                </div>
            </x-form-section>

            {{-- Section: Security --}}
            <x-form-section title="Security" :hint="$isEditMode ? 'Leave blank to keep the current password.' : 'Minimum 8 characters.'">
                <x-slot:icon>
                    <x-heroicon-o-lock-closed class="h-4 w-4" />
                </x-slot:icon>

                <div x-data="{ showPass: false }">
                    <label for="trader-password" class="{{ $labelCls }}">
                        {{ $isEditMode ? 'New Password' : 'Password' }}
                        @if (! $isEditMode)
                            <span class="text-rose-500">*</span>
                        @endif
                    </label>
                    <div class="relative">
                        <span class="{{ $iconInputCls }}">
                            <x-heroicon-o-lock-closed class="h-4 w-4" />
                        </span>
                        <input
                            id="trader-password"
                            :type="showPass ? 'text' : 'password'"
                            wire:model="password"
                            placeholder="{{ $isEditMode ? 'Leave blank to keep current password' : 'Minimum 8 characters' }}"
                            autocomplete="new-password"
                            class="{{ $inputCls }} pr-16 pl-10"
                        />
                        <button
                            type="button"
                            @click="showPass = !showPass"
                            class="absolute inset-y-0 right-3 flex cursor-pointer items-center text-[10px] font-bold uppercase tracking-wide text-slate-400 hover:text-blue-600 dark:hover:text-blue-400"
                            x-text="showPass ? 'Hide' : 'Show'"
                        ></button>
                    </div>
                    @error('password')
                        <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                    @enderror
                </div>
            </x-form-section>

        </div>

        <x-slot:footer>
            {{-- Skeleton footer while edit data is loading --}}
            <div x-show="$store.popup.isLoading('trader-form-drawer')" x-cloak class="flex w-full items-center justify-between gap-3">
                <div class="hidden h-2.5 w-24 animate-pulse rounded-full bg-slate-200 dark:bg-slate-700 sm:block"></div>
                <div class="flex w-full items-center justify-end gap-2 sm:w-auto">
                    <div class="h-8 w-20 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-700"></div>
                    <div class="h-8 w-28 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-700"></div>
                </div>
            </div>

            <div x-show="! $store.popup.isLoading('trader-form-drawer')" class="flex w-full flex-wrap items-center justify-between gap-3">
                <p class="hidden items-center gap-1.5 text-[11px] font-medium text-slate-400 sm:flex dark:text-slate-500">
                    <span class="text-rose-500">*</span> Required fields
                </p>
                <div class="flex w-full items-center justify-end gap-2 sm:w-auto">
                    <x-button variant="outline" size="sm" class="px-4" @click="$store.popup.close('trader-form-drawer')">Cancel</x-button>
                    <x-button variant="primary" size="sm" class="px-4 shadow-sm" wire:click="save" wire:target="save">
                        <x-slot:leftIcon>
                            <x-heroicon-o-check class="h-4 w-4" />
                        </x-slot:leftIcon>
                        {{ $isEditMode ? 'Save Changes' : 'Create Trader' }}
                    </x-button>
                </div>
            </div>
        </x-slot:footer>

    </x-popup>
</div>
