@props([
    'name',                  
    'title' => false,        
    'size' => 'md',          
    'position' => 'center',  
    'drawer' => false,       
    'mobile' => 'bottom-sheet', 
    'mobileSheet' => false,  // With :drawer="true": bottom sheet on mobile, side drawer from sm upwards
    'persistent' => false,   
    'closable' => true,      
])

{{-- Popup store is registered globally in resources/js/app.js (before Alpine boots). --}}

@php
    $modalSizes = [
        'sm'   => 'sm:max-w-sm', 'md' => 'sm:max-w-lg', 'lg' => 'sm:max-w-2xl',
        'xl'   => 'sm:max-w-4xl', '2xl' => 'sm:max-w-6xl', 'full' => 'sm:max-w-full sm:w-screen',
    ];
    $drawerSizes = [
        'sm'   => 'w-[85vw] sm:w-80', 'md' => 'w-[85vw] sm:w-96', 'lg' => 'w-[90vw] sm:w-[32rem]',
        'xl'   => 'w-[95vw] sm:w-[48rem]', 'full' => 'w-screen',
    ];

    $posClasses = [
        'center'       => 'sm:items-center sm:justify-center',
        'top'          => 'sm:items-start sm:justify-center',
        'bottom'       => 'sm:items-end sm:justify-center',
        'left'         => 'sm:items-center sm:justify-start',
        'right'        => 'sm:items-center sm:justify-end',
        'top-left'     => 'sm:items-start sm:justify-start',
        'top-right'    => 'sm:items-start sm:justify-end',
        'bottom-left'  => 'sm:items-end sm:justify-start',
        'bottom-right' => 'sm:items-end sm:justify-end',
    ];

    $sheetHandle = $mobile === 'bottom-sheet' && ($mobileSheet || !$drawer);

    if ($drawer) {
        if ($mobileSheet) {
            $sideSizes = [
                'sm' => 'sm:w-80', 'md' => 'sm:w-96', 'lg' => 'sm:w-[32rem]',
                'xl' => 'sm:w-[48rem]', 'full' => 'sm:w-screen',
            ];
            $wrapperAlign = $drawer === 'left'
                ? 'items-end justify-center p-0 sm:items-stretch sm:justify-start'
                : 'items-end justify-center p-0 sm:items-stretch sm:justify-end';
            $panelBase = "w-full max-h-[85dvh] rounded-t-[32px] rounded-b-none shadow-2xl flex flex-col bg-white dark:bg-slate-900 sm:h-[100dvh] sm:max-h-screen sm:rounded-none " . ($sideSizes[$size] ?? $sideSizes['md']);
            $sideStart = $drawer === 'left' ? 'sm:-translate-x-full' : 'sm:translate-x-full';
            $transitionStart = "translate-y-full sm:translate-y-0 {$sideStart}";
            $transitionEnd = 'translate-y-0 sm:translate-x-0';
            $transitionDuration = 'duration-500 ease-[cubic-bezier(0.32,0.72,0,1)] sm:duration-300 sm:ease-out';
        } else {
            $wrapperAlign = $drawer === 'left' ? 'justify-start items-stretch p-0' : 'justify-end items-stretch p-0';
            $panelBase = "h-[100dvh] max-h-screen rounded-none shadow-2xl flex flex-col bg-white dark:bg-slate-900 " . ($drawerSizes[$size] ?? $drawerSizes['md']);
            $transitionStart = $drawer === 'left' ? '-translate-x-full' : 'translate-x-full';
            $transitionEnd = 'translate-x-0';
            $transitionDuration = 'duration-300 ease-out';
        }
    } else {
        $alignDesktop = $posClasses[$position] ?? $posClasses['center'];
        
        if ($mobile === 'bottom-sheet') {
            $wrapperPadding = ($size === 'full') ? 'p-0' : 'p-0 sm:p-6 sm:pt-12';
            $wrapperAlign = "items-end justify-center {$wrapperPadding} {$alignDesktop}";
            
            if ($size === 'full') {
                $panelBase = "w-full h-[100dvh] rounded-none shadow-2xl flex flex-col bg-white dark:bg-slate-900";
            } else {
                $panelBase = "w-full rounded-t-[32px] rounded-b-none sm:rounded-[24px] shadow-[0_-10px_40px_rgba(0,0,0,0.1)] dark:shadow-[0_-10px_40px_rgba(0,0,0,0.5)] flex flex-col max-h-[80%] sm:max-h-[85%] bg-white dark:bg-slate-900";
            }
            
            $panelBase .= " " . ($modalSizes[$size] ?? $modalSizes['md']);
            $transitionStart = 'translate-y-full sm:translate-y-0 sm:scale-95 opacity-0';
            $transitionEnd = 'translate-y-0 sm:scale-100 opacity-100';
            $transitionDuration = 'duration-500 ease-[cubic-bezier(0.32,0.72,0,1)]';
        } else {
            $wrapperPadding = ($size === 'full') ? 'p-0' : 'p-4 sm:p-6 pt-12 sm:pt-6';
            $wrapperAlign = "items-center justify-center {$wrapperPadding} {$alignDesktop}";
            
            if ($size === 'full') {
                $panelBase = "w-full h-[100dvh] rounded-none shadow-2xl flex flex-col bg-white dark:bg-slate-900";
            } else {
                $panelBase = "w-full rounded-[24px] shadow-2xl flex flex-col max-h-[90dvh] bg-white dark:bg-slate-900 " . ($modalSizes[$size] ?? $modalSizes['md']);
            }
            
            $transitionStart = 'scale-95 translate-y-4 sm:translate-y-0 opacity-0';
            $transitionEnd = 'scale-100 translate-y-0 opacity-100';
            $transitionDuration = 'duration-300 ease-out';
        }
    }
@endphp

<div
    x-data="{ 
        name: '{{ $name }}',
        startY: 0,
        currentY: 0,
        swiping: false,
        get isOpen() { return $store.popup ? $store.popup.isOpen(this.name) : false; },
        close() { if ($store.popup) $store.popup.close(this.name); },

        handleTouchStart(e) {
            if ({{ $persistent ? 'true' : 'false' }} || '{{ $mobile }}' !== 'bottom-sheet' || window.innerWidth >= 640) return;
            let el = e.target;
            while(el && el !== this.$refs.panel) {
                if (el.classList && el.classList.contains('custom-scrollbar')) { if (el.scrollTop > 0) return; }
                el = el.parentNode;
            }
            this.startY = e.touches[0].clientY; this.currentY = 0; this.swiping = true;
        },
        handleTouchMove(e) {
            if (!this.swiping) return;
            let deltaY = e.touches[0].clientY - this.startY;
            if (deltaY > 0) { this.currentY = deltaY; if (e.cancelable) e.preventDefault(); } else { this.currentY = 0; }
        },
        handleTouchEnd(e) {
            if (!this.swiping) return;
            this.swiping = false;
            if (this.currentY > 120) { this.close(); }
            this.currentY = 0; 
        }
    }"
    x-init="$watch('isOpen', val => { if(!val) $dispatch('popup-closed', name) })"
    @close-popup.window="if ($event.detail === name || $event.detail === '*') close()"
    class="relative z-[99999]"
    aria-labelledby="modal-title-{{ $name }}" 
    role="dialog" 
    aria-modal="true"
>
    {{-- 🚀 FIX: x-teleport REMOVED. Ab form strictly Livewire ke pass rahega --}}
    <div x-show="isOpen" style="display: none;" class="fixed inset-0 z-[99999] overflow-hidden flex {{ $wrapperAlign }}">
        
        <div 
            x-show="isOpen"
            x-transition:enter="ease-out duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="ease-in duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="absolute inset-0 bg-slate-900/40 dark:bg-slate-950/80 backdrop-blur-sm transition-opacity"
            @if(!$persistent) @click="close()" @endif
            aria-hidden="true"
        ></div>

        <div 
            x-ref="panel"
            x-show="isOpen"
            x-transition:enter="{{ $transitionDuration ?? 'ease-out duration-300' }}"
            x-transition:enter-start="{{ $transitionStart }}"
            x-transition:enter-end="{{ $transitionEnd }}"
            x-transition:leave="ease-in duration-200"
            x-transition:leave-start="{{ $transitionEnd }}"
            x-transition:leave-end="{{ $transitionStart }}"
            @click.stop
            @touchstart="handleTouchStart"
            @touchmove="handleTouchMove"
            @touchend="handleTouchEnd"
            :style="swiping ? `transform: translateY(${currentY}px); transition: none;` : ''"
            class="relative transform text-left transition-all border border-slate-200 dark:border-slate-700/60 overflow-hidden {{ $panelBase }}"
        >
            @if($sheetHandle)
                <div class="pointer-events-none absolute top-2 left-1/2 z-10 h-1.5 w-12 -translate-x-1/2 rounded-full bg-slate-300 sm:hidden dark:bg-slate-600"></div>
            @endif
            
            @if(isset($header))
            {{-- Custom header slot: fixed at top, body scrolls independently --}}
            <div class="relative shrink-0">
                {{ $header }}
            </div>
            @elseif($title !== false || $closable || $sheetHandle)
            <div class="relative flex items-center justify-between px-4 sm:px-4 py-2 border-b border-slate-100 dark:border-slate-800 shrink-0 {{ (!$drawer && $mobile === 'bottom-sheet') ? 'pt-6 sm:pt-4' : ($mobileSheet ? 'pt-6 sm:pt-2' : '') }}">

                @if($title !== false)
                    <h3 id="modal-title-{{ $name }}" class="font-extrabold text-lg tracking-tight text-slate-800 dark:text-white truncate pr-4">
                        {{ $title }}
                    </h3>
                @else
                    <div></div> 
                @endif

                @if($closable)
                <button 
                    type="button" 
                    @click="close()"
                    class="cursor-pointer rounded-full w-8 h-8 flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:text-slate-200 dark:hover:bg-slate-800 transition-colors focus:outline-none shrink-0 -mr-2 sm:-mr-1"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
                @endif
            </div>
            @endif

            <div class="px-4 sm:px-4 py-4 flex-1 min-h-0 overflow-y-auto custom-scrollbar relative text-slate-600 dark:text-slate-300">
                {{ $slot }}
            </div>

            @isset($footer)
            <div class="px-4 py-3 bg-slate-50 dark:bg-slate-800/30 border-t border-slate-100 dark:border-slate-800 shrink-0 flex items-center justify-end gap-2.5 {{ $mobileSheet ? 'rounded-b-none' : ((!$drawer && $mobile === 'bottom-sheet') ? 'rounded-b-none sm:rounded-b-[24px]' : 'rounded-b-[24px]') }}">
                {{ $footer }}
            </div>
            @endisset
            
        </div>
    </div>
</div>

<style>
    .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background-color: #cbd5e1; border-radius: 10px; }
    .dark .custom-scrollbar::-webkit-scrollbar-thumb { background-color: #334155; }
</style>