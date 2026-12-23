@props(['align' => 'left', 'checkbox' => false, 'value' => null])

@php
    // Modern approach using PHP 8 match expression
    $alignClass = match ($align) {
        'center' => 'text-center',
        'right'  => 'text-right',
        default  => 'text-left',
    };

    // If slot contains block elements (buttons, badges), we need flex alignment
    $flexAlignClass = match ($align) {
        'center' => 'flex justify-center',
        'right'  => 'flex justify-end',
        default  => 'flex justify-start',
    };
@endphp

<td {{ $attributes->class([
    'px-6 py-4 whitespace-nowrap text-sm text-slate-600 dark:text-slate-300 border-b border-slate-100 dark:border-slate-800',
    '!px-5 text-center sticky left-0 z-10 bg-inherit' => $checkbox,
    $alignClass => !$checkbox,
]) }}>
    @if($checkbox)
        {{-- 🚀 GOD-LEVEL: Inbuilt Row Checkbox with Dynamic Value --}}
        <div class="flex items-center justify-center">
            <input type="checkbox" 
                   x-model="selectedRecords" 
                   value="{{ $value }}" 
                   @change="if(!$el.checked) isAllRecordsSelected = false" 
                   class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-900 cursor-pointer w-4.5 h-4.5 transition-all hover:scale-110 shadow-sm dark:shadow-[0_10px_30px_-10px_rgba(0,0,0,0.5)]">
        </div>
    @else
        {{-- Wrapper ensures even block-level UI components align correctly --}}
        <div class="{{ $flexAlignClass }} items-center w-full">
            {{ $slot }}
        </div>
    @endif
</td>