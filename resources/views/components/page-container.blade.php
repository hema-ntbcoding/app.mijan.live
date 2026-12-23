{{-- 
    =========================================================================
    📦 PAGE CONTAINER COMPONENT
    - fluid: boolean (true = 100% full width, no max-width)
    - maxWidth: '7xl', '8xl', 'full', 'screen-2xl', 'none'
    - padding: 'default', 'compact', 'loose', 'none', ya true/false
    - spacing: 'default', 'compact', 'loose', 'none', ya true/false
    - relative: boolean (default true for modal/portal isolation)
    =========================================================================
--}}
@props([
    'fluid'    => false,
    'maxWidth' => 'full',
    'padding'  => 'compact',
    'spacing'  => 'default',
    'relative' => true,
])

@php
    // 1. Max Width Normalization
    $maxWidthClasses = [
        '7xl'        => 'max-w-7xl',
        '8xl'        => 'max-w-8xl',
        'screen-2xl' => 'max-w-screen-2xl',
        'full'       => 'max-w-full',
        'none'       => 'max-w-none',
    ];
    $maxW = $fluid ? 'max-w-none w-full' : ($maxWidthClasses[$maxWidth] ?? 'max-w-full');

    // 2. Padding Normalization
    $paddingClasses = [
        'default' => 'p-2.5 sm:p-4 md:p-6',
        'compact' => 'p-2 sm:p-3',
        'loose'   => 'p-4 sm:p-6 md:p-8',
        'none'    => 'p-0',
    ];
    if ($padding === false || $padding === 'none') {
        $pad = 'p-0';
    } elseif ($padding === true || $padding === 'default') {
        $pad = $paddingClasses['default'];
    } else {
        $pad = $paddingClasses[$padding] ?? $padding;
    }

    // 3. Vertical Spacing (Space between child widgets)
    $spacingClasses = [
        'default' => 'space-y-4 sm:space-y-6',
        'compact' => 'space-y-3 sm:space-y-4',
        'loose'   => 'space-y-6 sm:space-y-8',
        'none'    => 'space-y-0',
    ];
    if ($spacing === false || $spacing === 'none') {
        $space = 'space-y-0';
    } elseif ($spacing === true || $spacing === 'default') {
        $space = $spacingClasses['default'];
    } else {
        $space = $spacingClasses[$spacing] ?? $spacing;
    }
@endphp

{{-- 🚀 MASTER CONTAINER WRAPPER --}}
<div {{ $attributes->class([
    'mx-auto w-full flex flex-col font-sans',
    'relative' => $relative,
    $maxW,
    $pad,
    $space,
]) }}>
    {{ $slot }}
</div>