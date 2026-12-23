@props(['size' => 'h-10 w-10'])

<span {{ $attributes->merge(['class' => "relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-gradient-to-br from-emerald-500 via-teal-500 to-cyan-600 text-white shadow-lg shadow-emerald-500/25 ring-1 ring-white/25 {$size}"]) }}>
    <span class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_28%_18%,rgba(255,255,255,0.38),transparent_55%)]"></span>
    <span class="pointer-events-none absolute inset-x-1 bottom-1 h-1/2 rounded-b-xl bg-black/10 blur-md"></span>

    {{-- Trading bot mark: antenna, ears, visor face --}}
    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="relative h-[74%] w-[74%]">
        <circle cx="12" cy="2.7" r="1.5" fill="currentColor" />
        <path d="M12 4.4v1.2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
        <rect x="2.3" y="10.2" width="1.9" height="4.6" rx="0.95" fill="currentColor" fill-opacity=".85" />
        <rect x="19.8" y="10.2" width="1.9" height="4.6" rx="0.95" fill="currentColor" fill-opacity=".85" />
        <rect x="4.3" y="5.5" width="15.4" height="13.9" rx="4.7" fill="currentColor" fill-opacity=".2" stroke="currentColor" stroke-width="1.7" />
        <circle cx="9.1" cy="11.9" r="1.45" fill="currentColor" />
        <circle cx="14.9" cy="11.9" r="1.45" fill="currentColor" />
        <path d="M9.5 16h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
    </svg>
</span>