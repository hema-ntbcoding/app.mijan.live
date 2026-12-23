@props(['align' => 'left', 'checkbox' => false])

@php
    // Precise text alignment via PHP 8 Match
    $alignClass = match ($align) {
        'center' => 'text-center',
        'right'  => 'text-right',
        default  => 'text-left',
    };

    // Bulletproof Flex alignment for complex slots (like text + sorting icons)
    $flexAlignClass = match ($align) {
        'center' => 'flex justify-center',
        'right'  => 'flex justify-end',
        default  => 'flex justify-start',
    };
@endphp

<th {{ $attributes->class([
    'px-6 py-4 whitespace-nowrap text-[11px] font-black uppercase tracking-widest text-slate-500 bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700/60',
    '!px-5 !w-12 text-center sticky left-0 z-20' => $checkbox,
    $alignClass => !$checkbox,
]) }}>
    @if($checkbox)
        {{-- 🚀 GOD-LEVEL: Inbuilt Alpine Sync Checkbox --}}
        <div class="flex items-center justify-center w-full">
            <input type="checkbox" 
                   :checked="allPageSelected" 
                   @change="toggleSelectAll()" 
                   class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-900 cursor-pointer w-4.5 h-4.5 transition-all hover:scale-110 shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(0,0,0,0.5)]">
        </div>
    @else
        {{-- Wrapper ensures sorting icons align perfectly with the text --}}
        <div class="{{ $flexAlignClass }} items-center w-full gap-2">
            {{ $slot }}
        </div>
    @endif
</th>