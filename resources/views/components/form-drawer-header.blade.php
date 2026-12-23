@props([
    'title',
    'subtitle' => null,
    'badge' => null,
    'close' => null,
    'titleId' => null,
])

<div class="relative overflow-hidden bg-gradient-to-br from-blue-600 via-blue-600 to-indigo-600 px-4 py-3 text-white">
    <div class="pointer-events-none absolute inset-0 opacity-25" style="background-image: radial-gradient(circle at 1px 1px, rgba(255,255,255,.4) 1px, transparent 0); background-size: 16px 16px;"></div>
    <div class="pointer-events-none absolute -top-14 -right-10 h-36 w-36 rounded-full bg-white/15 blur-2xl"></div>
    <div class="pointer-events-none absolute -bottom-16 -left-8 h-36 w-36 rounded-full bg-indigo-300/25 blur-2xl"></div>

    <div class="relative flex items-center gap-2.5">
        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/15 ring-1 ring-white/25 backdrop-blur-sm ring-inset">
            {{ $icon }}
        </div>

        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
                <h3 @if ($titleId) id="{{ $titleId }}" @endif class="truncate text-sm font-black tracking-tight">{{ $title }}</h3>
                @if ($badge)
                    <span class="shrink-0 rounded-full bg-white/15 px-1.5 py-0.5 text-[9px] font-black uppercase tracking-[0.1em] ring-1 ring-white/25 ring-inset">{{ $badge }}</span>
                @endif
            </div>
            @if ($subtitle)
                <p class="mt-0.5 truncate text-[11px] font-medium text-blue-100/85">{{ $subtitle }}</p>
            @endif
        </div>

        @if ($close)
            <button
                type="button"
                @click="$store.popup.close('{{ $close }}')"
                aria-label="Close"
                class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full bg-white/10 text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/20 focus:outline-none"
            >
                <x-heroicon-o-x-mark class="h-4 w-4" />
            </button>
        @endif
    </div>
</div>
