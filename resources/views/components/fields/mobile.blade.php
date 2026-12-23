@props([
    'countryModel' => 'countryCode',
    'mobileModel' => 'mobile',
    'label' => 'Mobile Number',
    'errorKey' => null,
    'locked' => false,
    'lockCountry' => false,
    'lockMobile' => false,
    'required' => false,
    'height' => 'h-10',
])

@php
    $actualErrorKey = $errorKey ?? $mobileModel;
    $isCountryLocked = $locked || $lockCountry;
    $isMobileLocked = $locked || $lockMobile;
    $countries = App\Services\Geo\CountryService::all();
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';
@endphp

<div
    class="relative"
    x-data="{
        open: false,
        search: '',
        countryCode: $wire.entangle('{{ $countryModel }}'),
        mobile: $wire.entangle('{{ $mobileModel }}'),
        countries: @js($countries),
        menuStyle: '',

        get isCountryLocked() {
            return {{ $isCountryLocked ? 'true' : 'false' }};
        },

        get isMobileLocked() {
            return {{ $isMobileLocked ? 'true' : 'false' }};
        },

        get current() {
            return this.countries.find(c => c.code === this.countryCode) || this.countries[0];
        },

        get filteredCountries() {
            const term = this.search.trim().toLowerCase().replace(/^\+/, '');
            if (!term) return this.countries;

            return this.countries.filter(c =>
                c.name.toLowerCase().includes(term) ||
                c.code.replace('+', '').includes(term) ||
                (c.iso || '').toLowerCase().includes(term)
            );
        },

        get maxDigits() {
            return this.current ? this.current.digits : 15;
        },

        get dynamicPlaceholder() {
            return this.current ? this.current.placeholder : 'Mobile number';
        },

        updatePosition() {
            if (!this.open || !this.$refs.trigger) return;

            const rect = this.$refs.trigger.getBoundingClientRect();
            const spaceBelow = window.innerHeight - rect.bottom - 16;
            const spaceAbove = rect.top - 16;
            const width = Math.max(rect.width, 248);
            const dropUp = spaceBelow < 260 && spaceAbove > spaceBelow;

            if (dropUp) {
                this.menuStyle = `top: auto; bottom: ${window.innerHeight - rect.top + 6}px; left: ${rect.left}px; width: ${width}px; max-height: ${spaceAbove}px;`;
            } else {
                this.menuStyle = `top: ${rect.bottom + 6}px; bottom: auto; left: ${rect.left}px; width: ${width}px; max-height: ${spaceBelow}px;`;
            }
        },

        init() {
            window.addEventListener('scroll', () => { if (this.open) this.updatePosition(); }, true);
            window.addEventListener('resize', () => { if (this.open) this.updatePosition(); });

            // Capture-phase outside click: works even inside popups/drawers that stop click propagation
            this.__outside = (e) => {
                if (!this.open) return;
                const trigger = this.$refs.trigger;
                if (trigger && trigger.contains(e.target)) return;
                if (e.target.closest && e.target.closest('[data-country-panel]')) return;
                this.open = false;
            };
            document.addEventListener('pointerdown', this.__outside, true);

            this.__escape = (e) => {
                if (e.key === 'Escape' && this.open) {
                    this.open = false;
                    if (this.$refs.trigger) this.$refs.trigger.focus();
                }
            };
            document.addEventListener('keydown', this.__escape);

            this.$watch('open', (val) => {
                if (val) this.$nextTick(() => this.updatePosition());
            });
        },

        destroy() {
            document.removeEventListener('pointerdown', this.__outside, true);
            document.removeEventListener('keydown', this.__escape);
        },

        toggle() {
            if (this.isCountryLocked) return;
            this.open = !this.open;

            if (this.open) {
                this.search = '';
                this.$nextTick(() => this.$refs.searchInput && this.$refs.searchInput.focus());
            }
        },

        select(code) {
            if (this.isCountryLocked) return;
            this.countryCode = code;
            this.open = false;
            this.search = '';

            if (this.mobile) {
                this.mobile = String(this.mobile).replace(/\D/g, '').slice(0, this.maxDigits);
            }
        },

        handleMobileInput(e) {
            if (this.isMobileLocked) return;
            let digits = e.target.value.replace(/\D/g, '').slice(0, this.maxDigits);
            e.target.value = digits;
            this.mobile = digits;
        }
    }"
>
    @if ($label)
        <label class="mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400">
            {{ $label }}
            @if ($required)
                <span class="text-rose-500">*</span>
            @endif
        </label>
    @endif

    <div class="flex gap-2">
        {{-- Country dial code selector --}}
        <div class="relative shrink-0">
            <button
                type="button"
                x-ref="trigger"
                @click="toggle()"
                @keydown.escape="open = false"
                :class="isCountryLocked
                    ? 'cursor-not-allowed border-slate-200/70 bg-slate-100/80 text-slate-500 select-none dark:border-slate-800 dark:bg-slate-800/60'
                    : 'cursor-pointer border-slate-200 bg-white text-slate-800 hover:border-slate-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100'"
                class="flex {{ $height }} w-28 items-center justify-between gap-1.5 rounded-xl border px-3 text-sm font-semibold shadow-2xs outline-none transition"
            >
                <span class="flex min-w-0 items-center gap-1.5">
                    <span class="inline-flex h-3.5 w-5 shrink-0 items-center justify-center overflow-hidden rounded-[3px] border border-slate-300/40 shadow-2xs dark:border-slate-700/60" x-html="current.svg"></span>
                    <span class="truncate" x-text="current.code"></span>
                </span>

                <template x-if="!isCountryLocked">
                    <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 transition-transform duration-200" :class="open ? 'rotate-180 text-blue-500' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/>
                    </svg>
                </template>

                <template x-if="isCountryLocked">
                    <svg class="h-3 w-3 shrink-0 text-slate-400 opacity-60" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/>
                    </svg>
                </template>
            </button>

            {{-- Teleported to body so the menu never gets clipped inside drawers / modals --}}
            <template x-teleport="body" wire:ignore>
                <div
                    x-show="open"
                    x-cloak
                    :style="menuStyle"
                    data-country-panel
                    class="fixed z-[999999] flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900"
                >
                    {{-- Live search by country name / dial code / ISO code --}}
                    <div class="relative mb-1.5 shrink-0">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-slate-400">
                            <x-heroicon-o-magnifying-glass class="h-3.5 w-3.5" />
                        </span>
                        <input
                            type="text"
                            x-ref="searchInput"
                            x-model="search"
                            @keydown.escape.prevent.stop="open = false; $refs.trigger && $refs.trigger.focus()"
                            @keydown.enter.prevent="if (filteredCountries.length) select(filteredCountries[0].code)"
                            placeholder="Search country or code..."
                            autocomplete="off"
                            class="h-9 w-full rounded-lg border border-slate-200 bg-slate-50/80 pr-2.5 pl-8 text-xs font-semibold text-slate-700 outline-none transition placeholder:font-medium placeholder:text-slate-400 focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-500/10 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-100 dark:placeholder:text-slate-500"
                        />
                    </div>

                    <div class="min-h-0 flex-1 overflow-y-auto">
                        <template x-for="item in filteredCountries" :key="item.code">
                            <button
                                type="button"
                                @click="select(item.code)"
                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold transition-colors"
                                :class="countryCode === item.code
                                    ? 'bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-400'
                                    : 'text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800'"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <span class="inline-flex h-3.5 w-5 shrink-0 items-center justify-center overflow-hidden rounded-[3px] border border-slate-300/40 shadow-2xs dark:border-slate-700/60" x-html="item.svg"></span>
                                    <span class="truncate" x-text="item.name"></span>
                                </span>
                                <span class="shrink-0 text-[10px] font-bold text-slate-400" x-text="item.code"></span>
                            </button>
                        </template>

                        <template x-if="filteredCountries.length === 0">
                            <p class="px-2.5 py-4 text-center text-[11px] font-semibold text-slate-400 dark:text-slate-500">
                                No country found
                            </p>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        {{-- Mobile number input --}}
        <input
            type="tel"
            inputmode="numeric"
            autocomplete="off"
            :placeholder="dynamicPlaceholder"
            :maxlength="maxDigits"
            :value="mobile"
            :readonly="isMobileLocked"
            @input="handleMobileInput($event)"
            :class="isMobileLocked
                ? 'cursor-not-allowed border-slate-200/70 bg-slate-100/80 text-slate-500 select-none dark:border-slate-800 dark:bg-slate-800/60'
                : 'border-slate-200 bg-white text-slate-800 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100'"
            class="w-full flex-1 {{ $height }} rounded-xl border px-3.5 text-sm font-medium shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 dark:placeholder:text-slate-500 {{ $attributes->get('class') }}"
        />
    </div>

    @error ($actualErrorKey)
        <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
    @enderror

    @if ($countryModel !== $actualErrorKey)
        @error ($countryModel)
            <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
        @enderror
    @endif
</div>
