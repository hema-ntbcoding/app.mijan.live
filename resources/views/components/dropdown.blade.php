@props([
    'options' => [],        // Array of options ['value' => 'Label'] or [['value' => '1', 'label' => 'One']]
    'selected' => null,     // Default selected value
    'placeholder' => 'Select an option...',
    'searchable' => false,  // Enable live search inside dropdown
    'loading' => false,     // Skeleton state
    'size' => 'md',         // sm, md, lg
    'disabled' => false,
    'name' => null,         // For standard HTML form submission
])

@php
    // ==========================================
    // 🧠 DATA NORMALIZATION & SIZES
    // ==========================================
    $normalizedOptions = [];
    foreach ($options as $key => $value) {
        if (is_array($value) && isset($value['value']) && isset($value['label'])) {
            $normalizedOptions[] = $value;
        } else {
            $normalizedOptions[] = ['value' => (string) $key, 'label' => (string) $value];
        }
    }

    $sizes = [
        'sm' => ['box' => 'h-8 px-3 text-xs', 'icon' => 'h-3.5 w-3.5'],
        'md' => ['box' => 'h-10 px-4 text-sm', 'icon' => 'h-4.5 w-4.5'],
        'lg' => ['box' => 'h-12 px-6 text-base', 'icon' => 'h-5 w-5'],
    ];

    $sData = $sizes[$size] ?? $sizes['md'];
    
    // 🚀 GOD-LEVEL FIX: Extract Livewire model and detect if it has '.live' modifier
    $wireModel = $attributes->wire('model');
    $modelTarget = $wireModel->value();
    $isLive = $wireModel->hasModifier('live');

    // Safe JS literals (Blade escapes the quotes, the browser decodes the entities)
    $placeholderJs = json_encode((string) $placeholder, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $selectedJs = json_encode($selected === null ? '' : (string) $selected, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@endphp

@if($loading)
    {{-- SKELETON STATE --}}
    <div class="w-full {{ $sData['box'] }} bg-slate-200 dark:bg-slate-700/60 rounded-xl animate-pulse border border-slate-100 dark:border-slate-800 shrink-0"></div>
@else
    {{-- ALPINE.JS COMPONENT STATE (God Mode Teleport Architecture) --}}
    <div 
        x-data="{
            open: false,
            search: '',
            value: @if($modelTarget) $wire.entangle('{{ $modelTarget }}'){{ $isLive ? '.live' : '' }} @else {{ $selectedJs }} @endif,
            options: {{ json_encode($normalizedOptions) }},
            popoverStyle: '',
            
            get selectedLabel() {
                let selectedOption = this.options.find(opt => opt.value == this.value);
                return selectedOption ? selectedOption.label : {{ $placeholderJs }};
            },
            
            get filteredOptions() {
                const term = this.search.trim().toLowerCase();
                if (term === '') return this.options;
                return this.options.filter(opt => (opt.label + ' ' + opt.value).toLowerCase().includes(term));
            },
            
            selectOption(val) {
                this.value = val;
                this.open = false;
                this.search = '';
                // Magic dispatch to support both Alpine and native Livewire wire:model updates seamlessly
                $dispatch('input', val);
            },
            
            updatePosition() {
                if (!this.open || !this.$refs.trigger) return;
                const rect = this.$refs.trigger.getBoundingClientRect();
                
                // Screen ke edges se 16px ka safe buffer rakhenge
                const spaceBelow = window.innerHeight - rect.bottom - 16;
                const spaceAbove = rect.top - 16;
                
                // Agar niche 280px se kam jagah hai AUR upar zyada jagah hai, toh Drop-UP karo
                this.dropUp = spaceBelow < 280 && spaceAbove > spaceBelow;
                
                // 🚀 GOD-LEVEL FIX: `width: max-content` aur `min-width` use kiya taaki menu hamesha lambe content ko fit kare
                if(this.dropUp) {
                    this.popoverStyle = `top: auto; bottom: ${window.innerHeight - rect.top + 6}px; left: ${rect.left}px; min-width: ${rect.width}px; width: max-content; max-width: 350px; max-height: ${spaceAbove}px;`;
                } else {
                    this.popoverStyle = `top: ${rect.bottom + 6}px; bottom: auto; left: ${rect.left}px; min-width: ${rect.width}px; width: max-content; max-width: 350px; max-height: ${spaceBelow}px;`;
                }
            },
            
            init() {
                // Capture phase (true) listens to all scrolls anywhere in the DOM
                window.addEventListener('scroll', () => { if(this.open) this.updatePosition() }, true);
                window.addEventListener('resize', () => { if(this.open) this.updatePosition() });

                // Capture-phase outside click: works even inside popups/drawers that stop click propagation
                this.__outside = (e) => {
                    if (!this.open) return;
                    const trigger = this.$refs.trigger;
                    if (trigger && trigger.contains(e.target)) return;
                    if (e.target.closest && e.target.closest('[data-dropdown-panel]')) return;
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
                    if (val) {
                        this.search = '';
                        this.$nextTick(() => {
                            this.updatePosition();
                            if(this.$refs.searchInput) this.$refs.searchInput.focus();
                        });
                    }
                });
            },

            destroy() {
                document.removeEventListener('pointerdown', this.__outside, true);
                document.removeEventListener('keydown', this.__escape);
            }
        }"
        class="relative w-full group"
        wire:ignore
        {{ $attributes->except(['wire:model', 'wire:model.live', 'class']) }}
    >
        {{-- NATIVE FORM HIDDEN INPUT --}}
        @if($name)
            <input type="hidden" name="{{ $name }}" x-bind:value="value">
        @endif

        {{-- DROPDOWN TRIGGER BUTTON --}}
        <button 
            x-ref="trigger"
            type="button" 
            @click="if(!{{ $disabled ? 'true' : 'false' }}) { open = !open }"
            @keydown.escape="open = false"
            @class([
                'flex items-center justify-between w-full rounded-lg border bg-white dark:bg-[#0f172a] text-slate-700 dark:text-slate-300 transition-all duration-200 outline-none focus:ring-2 focus:ring-blue-500/50 dark:focus:ring-blue-500/30',
                $sData['box'],
                'border-slate-300 dark:border-slate-700 hover:border-slate-400 dark:hover:border-slate-600' => !$disabled,
                'opacity-60 cursor-not-allowed border-slate-200 dark:border-slate-800' => $disabled,
                $attributes->get('class')
            ])
            {{ $disabled ? 'disabled' : '' }}
        >
            <span class="truncate block w-full text-left " x-text="selectedLabel" :class="!value ? 'text-slate-400 dark:text-slate-500' : ''"></span>
            
            {{-- ROTATING CHEVRON --}}
            <span class="shrink-0 ml-2 text-slate-400 transition-transform duration-300" :class="open ? 'rotate-180' : ''">
                <svg class="{{ $sData['icon'] }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
            </span>
        </button>

        {{-- 🚀 DROPDOWN POPOVER MENU (Teleported strictly to body with highest z-index) --}}
        {{-- 🚀 DROPDOWN POPOVER MENU (Teleported strictly to body with highest z-index) --}}
        <template x-teleport="body" wire:ignore>
            <div 
                x-ref="popover"
                data-dropdown-panel
                x-show="open" 
                :style="popoverStyle"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-1 scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                x-transition:leave-end="opacity-0 translate-y-1 scale-95"
                style="display: none;"
                class="fixed z-999999 pointer-events-auto bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-2xl dark:shadow-[0_10px_30px_-10px_rgba(0,0,0,0.5)] p-1.5 pb-2 overflow-hidden"
            >
                {{-- LIVE SEARCH INPUT --}}
                @if($searchable)
                    <div class="p-2 border-b border-slate-100 dark:border-slate-700/60 sticky top-0 bg-white dark:bg-slate-800 z-10">
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-2.5 text-slate-400">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                            </span>
                            <input 
                                x-ref="searchInput"
                                x-model="search" 
                                @keydown.escape="open = false"
                                type="text" 
                                placeholder="Search..." 
                                class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs rounded-xl pl-8 pr-3 py-2 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition-colors"
                            >
                        </div>
                    </div>
                @endif

                {{-- OPTIONS LIST --}}
                <ul class="max-h-60 overflow-y-auto py-1.5 custom-scrollbar">
                    
                    {{-- Empty State --}}
                    <li x-show="filteredOptions.length === 0" class="px-4 py-3 text-xs text-center text-slate-500 dark:text-slate-400" style="display: none;">
                        No results found.
                    </li>

                    {{-- Option Rendering --}}
                    <template x-for="option in filteredOptions" :key="option.value">
                        <li 
                            @click="selectOption(option.value)"
                            class="px-4 py-2.5 text-sm cursor-pointer transition-colors duration-150 flex items-center justify-between group gap-4"
                            :class="value == option.value ? 'bg-blue-50 dark:bg-blue-500/10 text-blue-700 dark:text-blue-400 font-semibold' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50'"
                        >
                            {{-- 🚀 FIX: Removed truncate, added whitespace-nowrap so options always show full text --}}
                            <span x-text="option.label" class="block whitespace-nowrap "></span>
                            
                            {{-- Checkmark for selected item --}}
                            <span x-show="value == option.value" class="shrink-0 text-blue-600 dark:text-blue-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            </span>
                        </li>
                    </template>
                </ul>
            </div>
        </template>
    </div>
@endif