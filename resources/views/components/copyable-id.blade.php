@props([
    'value' => null,
    'active' => true,
    'title' => 'Copy ID',
])

@php
    $idValue = (string) ($value ?? '');
@endphp

<div
    x-data="{ copied: false }"
    @click="if (!{{ json_encode($idValue) }}) return; copied = true; navigator.clipboard.writeText({{ json_encode($idValue) }}); setTimeout(() => copied = false, 2000)"
    title="{{ $title }}"
    {{ $attributes->merge(['class' => 'group/copy relative flex w-max cursor-pointer items-center gap-1.5 outline-none focus:outline-none']) }}
>
    <span class="rounded px-1.5 py-0.5 font-mono text-[10px] font-bold tracking-wider transition-colors duration-200 {{ $active
        ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400 group-hover/copy:bg-emerald-100 dark:group-hover/copy:bg-emerald-500/20'
        : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400 group-hover/copy:bg-slate-200 dark:group-hover/copy:bg-slate-700' }}">
        {{ $idValue !== '' ? $idValue : 'N/A' }}
    </span>

    <svg x-show="!copied" class="h-3 w-3 shrink-0 text-slate-400 transition-colors group-hover/copy:text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
    </svg>
    <svg x-cloak x-show="copied" class="h-3 w-3 shrink-0 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
    </svg>
</div>
