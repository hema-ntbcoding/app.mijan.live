@props([
    'compact' => true, 
    'size' => 'md' // xs, sm, md, lg, xl
])

@php
    // ==========================================
    // 📏 SIZE CONFIGURATIONS
    // ==========================================
    $sizes = [
        'xs' => ['btn' => 'px-2 py-2 text-[10px] gap-1.5', 'iconWrap' => 'size-3.5'],
        'sm' => ['btn' => 'px-2 py-2 text-xs gap-2',    'iconWrap' => 'size-4'],
        'md' => ['btn' => 'px-3 py-2 text-sm gap-2',        'iconWrap' => 'size-5'],
        'lg' => ['btn' => 'px-4 py-2.5 text-base gap-2.5',  'iconWrap' => 'size-6'],
        'xl' => ['btn' => 'px-5 py-3 text-lg gap-3',        'iconWrap' => 'size-7'],
    ];

    $sData = $sizes[$size] ?? $sizes['md'];
@endphp

{{-- 🧠 ZERO-FLICKER ENGINE & ALPINE STORE INJECTION --}}
@once
<style>
    [x-cloak] { display: none !important; }
</style>
<script>
    // 🚀 Anti-FOUC Script: Runs instantly before DOM paints
    (function() {
        try {
            let mode = localStorage.getItem('theme') || 'system';
            let isDark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (isDark) document.documentElement.classList.add('dark');
            else document.documentElement.classList.remove('dark');
            document.documentElement.setAttribute('data-theme', mode);
        } catch (e) {}
    })();

    // 🚀 Alpine Global Store
    document.addEventListener('alpine:init', () => {
        const mq = window.matchMedia('(prefers-color-scheme: dark)');
        Alpine.store('theme', {
            mode: localStorage.getItem('theme') || 'system',
            animating: false,
            
            get label() { return this.mode.charAt(0).toUpperCase() + this.mode.slice(1); },
            
            applyTheme() {
                const dark = this.mode === 'dark' || (this.mode === 'system' && mq.matches);
                document.documentElement.classList.toggle('dark', dark);
                document.documentElement.setAttribute('data-theme', this.mode);
            },
            
            cycle() {
                const order = ['light', 'dark', 'system'];
                this.mode = order[(order.indexOf(this.mode) + 1) % order.length];
                if (this.mode === 'system') localStorage.removeItem('theme');
                else localStorage.setItem('theme', this.mode);
                
                this.applyTheme();
                
                // Add spinning animation duration
                this.animating = true;
                setTimeout(() => { this.animating = false; }, 400);
            },
            
            init() {
                this.applyTheme();
                mq.addEventListener('change', () => { if (this.mode === 'system') this.applyTheme(); });
                document.addEventListener('livewire:navigated', () => { this.applyTheme(); });
            },
        });
    });
</script>
@endonce

{{-- 🎨 PREMIUM BUTTON UI --}}
<button
    type="button"
    x-data
    @click="$store.theme.cycle()"
    :aria-label="'Switch theme, current: ' + $store.theme.label"
    :title="'Current theme: ' + $store.theme.label"
    class="group inline-flex cursor-pointer  items-center justify-center rounded-full border border-slate-200/70 bg-white/80 backdrop-blur-xl font-semibold text-slate-700 shadow-sm outline-none transition-all duration-300 hover:border-slate-300 hover:bg-white hover:shadow-md hover:text-slate-900 active:scale-95 dark:border-slate-700/60 dark:bg-slate-900/80 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800 dark:hover:text-white {{ $sData['btn'] }}"
>
    <span
        class="relative flex shrink-0 items-center justify-center {{ $sData['iconWrap'] }}"
        :class="$store.theme.animating ? 'animate-spin' : ''"
        style="animation-duration: 400ms;"
    >
        {{-- Sun — Light --}}
        <svg
            x-cloak
            x-show="$store.theme.mode === 'light'"
            x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 scale-50" x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-50"
            xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
            class="absolute inset-0 size-full text-amber-500"
        >
            <circle cx="12" cy="12" r="4"></circle><path d="M12 2v2"></path><path d="M12 20v2"></path><path d="m4.93 4.93 1.41 1.41"></path><path d="m17.66 17.66 1.41 1.41"></path><path d="M2 12h2"></path><path d="M20 12h2"></path><path d="m6.34 17.66-1.41 1.41"></path><path d="m19.07 4.93-1.41 1.41"></path>
        </svg>

        {{-- Moon — Dark --}}
        <svg
            x-cloak
            x-show="$store.theme.mode === 'dark'"
            x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 scale-50 -rotate-45" x-transition:enter-end="opacity-100 scale-100 rotate-0"
            x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100 scale-100 rotate-0" x-transition:leave-end="opacity-0 scale-50 rotate-45"
            xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
            class="absolute inset-0 size-full text-indigo-400"
        >
            <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"></path>
        </svg>

        {{-- Monitor — System --}}
        <svg
            x-cloak
            x-show="$store.theme.mode === 'system'"
            x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 scale-50" x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-50"
            xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
            class="absolute inset-0 size-full text-slate-500 dark:text-slate-400"
        >
            <rect width="20" height="14" x="2" y="3" rx="2"></rect><line x1="8" x2="16" y1="21" y2="21"></line><line x1="12" x2="12" y1="17" y2="21"></line>
        </svg>
    </span>

    @if(!$compact)
        <span x-text="$store.theme.label" class="leading-none pr-1"></span>
    @endif
</button>