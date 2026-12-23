@props(['size' => 'h-10 w-10'])

<span {{ $attributes->merge(['class' => "relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-gradient-to-br from-emerald-500 via-teal-500 to-cyan-600 text-white shadow-lg shadow-emerald-500/25 ring-1 ring-white/25 {$size}"]) }}>
    <span class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_28%_18%,rgba(255,255,255,0.38),transparent_55%)]"></span>
    <span class="pointer-events-none absolute inset-x-1 bottom-1 h-1/2 rounded-b-xl bg-black/10 blur-md"></span>

    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="relative h-[64%] w-[64%]">
        <rect x="3.1" y="13.6" width="2.3" height="5.6" rx="1" fill="currentColor" opacity=".55" />
        <rect x="7.3" y="10.6" width="2.3" height="8.6" rx="1" fill="currentColor" opacity=".8" />
        <rect x="11.5" y="12.2" width="2.3" height="7" rx="1" fill="currentColor" opacity=".65" />
        <rect x="15.7" y="8.2" width="2.3" height="11" rx="1" fill="currentColor" />
        <path d="M2.6 9.8 7.4 5.6l3.3 2.2L19.6 2.8" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" />
        <path d="M15.8 2.8h3.8V6.6" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
</span>
