@props([
    'size' => 'xs', // xs, sm, md
])

@php
    $sizes = [
        'xs' => ['btn' => 'px-2 py-2', 'icon' => 'size-3.5'],
        'sm' => ['btn' => 'px-2 py-2', 'icon' => 'size-4'],
        'md' => ['btn' => 'px-3 py-2', 'icon' => 'size-5'],
    ];
    $sData = $sizes[$size] ?? $sizes['xs'];
@endphp

<button
    type="button"
    x-data
    x-show="$store.pwa && !$store.pwa.isInstalled && ($store.pwa.deferredPrompt || $store.pwa.isIOS)"
    x-cloak
    @click="$store.pwa.openInstall()"
    title="Install App"
    aria-label="Install App"
    {{ $attributes->merge([
        'class' => 'group inline-flex cursor-pointer items-center justify-center rounded-full border border-slate-200/70 bg-white/80 text-slate-700 shadow-sm outline-none backdrop-blur-xl transition-all duration-300 hover:border-slate-300 hover:bg-white hover:shadow-md hover:text-slate-900 active:scale-95 dark:border-slate-700/60 dark:bg-slate-900/80 dark:text-slate-300 dark:hover:border-slate-600 dark:hover:bg-slate-800 dark:hover:text-white ' . $sData['btn'],
    ]) }}
>
    <span class="relative flex shrink-0 items-center justify-center text-slate-500 transition-colors group-hover:text-blue-600 dark:text-slate-400 dark:group-hover:text-blue-400 {{ $sData['icon'] }}">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="h-full w-full" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M7.5 12l4.5 4.5m0 0l4.5-4.5m-4.5 4.5V3" />
        </svg>
    </span>
</button>
