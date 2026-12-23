@props([
    'loading' => false,
    'isActive' => false,
    'colorOn' => 'bg-blue-600', 
    'colorOff' => 'bg-slate-300 dark:bg-slate-600',
    'size' => 'md',
    'name' => null,   
    'value' => '1',   
])

@php
    // ==========================================
    // 🧠 THE MAGIC EXTRACTOR (Jitter-Free & Exact Target)
    // ==========================================
    $modelTarget = $attributes->wire('model')->value();
    
    $clickDirective = $attributes->wire('click');
    $clickTarget = $clickDirective ? $clickDirective->value() : null;
    $hasClickAction = (bool) $clickTarget;

    $explicitTarget = $attributes->get('wire:target');
    
    $finalTarget = $explicitTarget ?: ($clickTarget ?: $modelTarget);

    // ==========================================
    // 🎨 UI SETUP & PERFECT SYMMETRICAL MATH
    // Gap Fix: Track size - (Padding*2) = Exact Thumb Size.
    // Use p-0.5 (2px) to guarantee equal spacing all around.
    // ==========================================
    $bgClass = $isActive ? $colorOn : $colorOff;

    $sizes = [
        'sm' => ['btn' => 'h-5 w-9 p-0.5', 'thumb' => 'h-4 w-4', 'translate' => 'translate-x-4', 'icon' => 'h-2.5 w-2.5'],
        'md' => ['btn' => 'h-6 w-11 p-0.5', 'thumb' => 'h-5 w-5', 'translate' => 'translate-x-5', 'icon' => 'h-3 w-3'],
        'lg' => ['btn' => 'h-8 w-14 p-0.5', 'thumb' => 'h-7 w-7', 'translate' => 'translate-x-6', 'icon' => 'h-4 w-4'],
    ];

    $s = $sizes[$size] ?? $sizes['md'];
@endphp

@if($loading)
    <div class="{{ $s['btn'] }} bg-slate-200 dark:bg-slate-700/60 rounded-full animate-pulse box-border shrink-0"></div>
@else
    <button 
        type="button"
        {{ $attributes->except(['wire:target']) }} 
        
        @if($modelTarget && !$hasClickAction)
            wire:click="$toggle('{{ $modelTarget }}')"
        @endif
        
        @if($finalTarget) 
            wire:loading.attr="disabled" 
            wire:target="{{ $finalTarget }}" 
        @endif
        
        {{-- Strict flex alignment and border-0 ensures perfect uniform gap --}}
        class="relative inline-flex {{ $s['btn'] }} shrink-0 cursor-pointer items-center justify-start rounded-full border-0 border-transparent transition-all duration-300 ease-in-out focus:outline-none active:scale-95 box-border leading-none {{ $bgClass }}"
    >
        @if($name)
            <input type="hidden" name="{{ $name }}" value="{{ $isActive ? $value : '0' }}">
        @endif

        {{-- Thumb wrapper with shrink-0 prevents internal icons from breaking the shape --}}
        <span class="relative flex {{ $s['thumb'] }} shrink-0 pointer-events-none transform items-center justify-center rounded-full bg-white transition-transform duration-300 ease-in-out shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(0,0,0,0.5)] {{ $isActive ? $s['translate'] : 'translate-x-0' }}">
            
            {{-- Spinner (Absolute & Centered - No Jitter) --}}
            @if($finalTarget)
                <svg 
                    wire:loading wire:target="{{ $finalTarget }}" 
                    class="{{ $s['icon'] }} animate-spin text-slate-400 absolute inset-0 m-auto"
                    fill="none" viewBox="0 0 24 24"
                >
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
            @endif

            {{-- Icon (Fades out via opacity instead of removing from DOM) --}}
            <span @if($finalTarget) wire:loading.class="opacity-0 scale-50" wire:target="{{ $finalTarget }}" @endif class="flex items-center justify-center {{ $s['icon'] }} text-slate-500 transition-all duration-200 w-full h-full">
                @if($isActive && isset($iconOn))
                    {{ $iconOn }}
                @elseif(!$isActive && isset($iconOff))
                    {{ $iconOff }}
                @endif
            </span>
        </span>
    </button>
@endif