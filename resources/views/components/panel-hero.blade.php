@props([
    'title',
    'subtitle' => null,
    'badge' => null,
    'tone' => 'blue',
])

@php
    $tones = [
        'blue' => 'from-blue-600 via-blue-600 to-indigo-600 shadow-blue-600/20',
        'violet' => 'from-violet-600 via-violet-600 to-indigo-600 shadow-violet-600/20',
        'emerald' => 'from-emerald-600 via-emerald-600 to-teal-600 shadow-emerald-600/20',
    ];
@endphp

<section class="relative overflow-hidden rounded-3xl bg-gradient-to-br {{ $tones[$tone] ?? $tones['blue'] }} px-5 py-5 text-white shadow-lg sm:px-6 sm:py-6">
    <div class="pointer-events-none absolute inset-0 opacity-25" style="background-image: radial-gradient(circle at 1px 1px, rgba(255,255,255,.4) 1px, transparent 0); background-size: 18px 18px;"></div>
    <div class="pointer-events-none absolute -top-16 -right-12 h-48 w-48 rounded-full bg-white/15 blur-2xl"></div>
    <div class="pointer-events-none absolute -bottom-20 -left-10 h-48 w-48 rounded-full bg-white/10 blur-2xl"></div>

    <div class="relative flex flex-wrap items-center justify-between gap-4">
        <div class="flex min-w-0 items-center gap-3.5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/15 ring-1 ring-white/25 backdrop-blur-sm ring-inset">
                {{ $icon }}
            </div>

            <div class="min-w-0">
                @if ($badge)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2 py-0.5 text-[9px] font-black uppercase tracking-[0.12em] ring-1 ring-white/25 ring-inset">
                        <span class="h-1 w-1 rounded-full bg-white/90"></span>
                        {{ $badge }}
                    </span>
                @endif
                <h2 class="mt-1 truncate text-lg font-black tracking-tight sm:text-xl">{{ $title }}</h2>
                @if ($subtitle)
                    <p class="mt-0.5 text-xs font-medium text-white/80">{{ $subtitle }}</p>
                @endif
            </div>
        </div>

        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>
</section>
