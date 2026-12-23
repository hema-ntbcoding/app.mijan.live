@props([
    'variant' => 'primary', 
    'size' => 'md',         
    'loading' => false,     
    'iconOnly' => false,    
    'tooltip' => null,      
    'badge' => null,        
    'badgeColor' => 'bg-rose-500 text-white', 
    'fullWidth' => false,   
    'justify' => 'center',  // 👈 NEW FIX: Easily align content (center, start, end)
])

@php
    // ==========================================
    // 🧠 LIVEWIRE MAGIC EXTRACTOR (Fixed & Jitter-Free)
    // ==========================================
    $clickDirective = $attributes->wire('click');
    $clickTarget = $clickDirective ? $clickDirective->value() : null;
    $explicitTarget = $attributes->get('wire:target');
    
    $finalTarget = $explicitTarget ?: $clickTarget;
    $tag = $attributes->has('href') ? 'a' : 'button';

    // ==========================================
    // 🎨 UI SETUP
    // ==========================================
    $variants = [
        'primary'   => 'bg-blue-600 text-white hover:bg-blue-700 border-transparent shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(37,99,235,0.4)]',
        'secondary' => 'bg-slate-800 text-white hover:bg-slate-900 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-white border-transparent shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(255,255,255,0.1)]',
        'success'   => 'bg-emerald-500 text-white hover:bg-emerald-600 border-transparent shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(16,185,129,0.4)]',
        'warning'   => 'bg-amber-500 text-white hover:bg-amber-600 border-transparent shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(245,158,11,0.4)]',
        'danger'    => 'bg-rose-500 text-white hover:bg-rose-600 border-transparent shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(225,29,72,0.4)]',
        'info'      => 'bg-sky-500 text-white hover:bg-sky-600 border-transparent shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(14,165,233,0.4)]',
        'outline'   => 'bg-transparent text-slate-700 dark:text-slate-300 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 dark:hover:bg-slate-800',
        'soft'      => 'bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-400 border-transparent hover:bg-blue-100 dark:hover:bg-blue-500/20',
        'ghost'     => 'bg-transparent text-slate-700 dark:text-slate-300 border-transparent hover:bg-slate-100 dark:hover:bg-slate-800',
        'link'      => 'bg-transparent text-blue-600 dark:text-blue-400 border-transparent hover:underline px-0 py-0 h-auto shadow-none',
    ];

    $sizes = [
        'xs' => ['box' => 'h-7 px-2.5 text-xs',  'iconOnly' => 'h-7 w-7',   'icon' => 'h-3 w-3',     'space' => 'gap-1.5'],
        'sm' => ['box' => 'h-8 px-3 text-xs',    'iconOnly' => 'h-8 w-8',   'icon' => 'h-4 w-4',     'space' => 'gap-2'],
        'md' => ['box' => 'h-10 px-4 text-sm',   'iconOnly' => 'h-10 w-10', 'icon' => 'h-4.5 w-4.5', 'space' => 'gap-2'],
        'lg' => ['box' => 'h-12 px-6 text-base', 'iconOnly' => 'h-12 w-12', 'icon' => 'h-5 w-5',     'space' => 'gap-2.5'],
        'xl' => ['box' => 'h-14 px-8 text-lg',   'iconOnly' => 'h-14 w-14', 'icon' => 'h-6 w-6',     'space' => 'gap-3'],
    ];

    $vClass = $variants[$variant] ?? $variants['primary'];
    $sData = $sizes[$size] ?? $sizes['md'];
    
    // Layout Calculation
    if ($iconOnly) {
        $layoutClass = $sData['iconOnly'];
        $innerJustify = 'justify-center';
    } elseif ($variant === 'link') {
        $layoutClass = 'h-auto px-0 py-0 shadow-none';
        $innerJustify = 'justify-start';
    } else {
        $layoutClass = $sData['box'];
        $innerJustify = "justify-{$justify}"; // Use the prop!
    }

    if ($fullWidth) $layoutClass .= ' w-full';
    $wrapperClass = $fullWidth ? 'flex w-full' : ($variant === 'link' ? 'inline-flex w-auto' : 'inline-flex w-max');

    // 🚀 FIX: Safely merge attributes to prevent duplicate 'class' tags in HTML
    $baseClasses = "relative inline-flex items-center font-bold rounded-xl border transition-all duration-300 ease-in-out whitespace-nowrap cursor-pointer  focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-blue-500 dark:focus-visible:ring-offset-[#121212] active:scale-95 disabled:opacity-60 disabled:cursor-not-allowed disabled:pointer-events-none disabled:active:scale-100 box-border overflow-hidden {$vClass} {$layoutClass}";
    
    $mergedAttributes = $attributes->except(['wire:target'])->merge(['class' => $baseClasses]);
@endphp

@if($loading)
    <div class="relative group {{ $wrapperClass }}">
        <div class="inline-flex {{ $layoutClass }} bg-slate-200 dark:bg-slate-700/60 rounded-xl animate-pulse box-border border border-slate-100 dark:border-slate-800"></div>
    </div>
@else
    <div class="relative group {{ $wrapperClass }}">
        
        <{{ $tag }} 
            @if($tag === 'button' && !$attributes->has('type')) type="button" @endif
            {{ $mergedAttributes }}
            @if($finalTarget) 
                wire:loading.attr="disabled" 
                wire:target="{{ $finalTarget }}" 
            @endif
        >
            {{-- ABSOLUTE SPINNER (Jitter Free) --}}
            @if($finalTarget)
                <span wire:loading wire:target="{{ $finalTarget }}" class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 flex items-center justify-center">
                    <svg class="animate-spin {{ $sData['icon'] }} text-current" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                </span>
            @endif

            {{-- BUTTON CONTENT (Inner flex container handles alignment) --}}
            <div @if($finalTarget) wire:loading.class="opacity-0" wire:target="{{ $finalTarget }}" @endif class="flex items-center {{ $sData['space'] }} transition-opacity duration-200 w-full {{ $innerJustify }} pointer-events-none">
                @if(isset($leftIcon))
                    <span class="flex items-center justify-center shrink-0 {{ $sData['icon'] }}">{{ $leftIcon }}</span>
                @endif
                @if(!$iconOnly)
                    <span class="truncate">{{ $slot }}</span>
                @endif
                @if(isset($rightIcon))
                    <span class="flex items-center justify-center shrink-0 {{ $sData['icon'] }}">{{ $rightIcon }}</span>
                @endif
            </div>
        </{{ $tag }}>

        {{-- PREMIUM HOVER TOOLTIP --}}
        @if($tooltip)
            <div class="absolute bottom-full left-1/2 -translate-x-1/2 mb-2 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-[100] w-max max-w-[260px] pointer-events-none">
                <div class="relative bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-semibold leading-relaxed rounded-xl py-2 px-3 shadow-xl dark:shadow-[0_10px_30px_-10px_rgba(0,0,0,0.5)] whitespace-normal border border-slate-200 dark:border-slate-700/60 text-center">
                    {{ $tooltip }}
                    <div class="absolute -bottom-1.5 left-1/2 -translate-x-1/2 w-3 h-3 bg-white dark:bg-slate-800 transform rotate-45 rounded-sm border-b border-r border-slate-200 dark:border-slate-700/60"></div>
                </div>
            </div>
        @endif
        
        {{-- BADGE --}}
        @if($badge)
            <span class="absolute -top-1.5 -right-1.5 flex items-center justify-center min-w-[20px] h-5 px-1.5 text-[10px] font-bold rounded-full {{ $badgeColor }} shadow-sm z-10 border-2 border-white dark:border-slate-900">
                {{ $badge }}
            </span>
        @endif
    </div>
@endif