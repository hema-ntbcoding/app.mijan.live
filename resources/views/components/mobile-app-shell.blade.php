@props([
    'showHeader' => true,
    'showBottomNav' => true,
    'maxWidth' => '430px',
])

{{-- Mobile app frame: phone-width on desktop, full-screen on mobile, internal scroll + fixed header/bottom dock --}}
<x-responsive-layout
    :enable-custom-config="true"
    width="100%"
    height="100%"
    minWidth="320px"
    minHeight="360px"
    :maxWidth="$maxWidth"
    maxHeight="none"
    :show-scrollbar="false"
    :border-show="true"
    borderWidth="0.08rem"
    borderRadius="0rem"
    borderColor="rgba(148, 163, 184, 0.28)"
>
    <div class="relative flex min-h-0 w-full flex-1 flex-col overflow-hidden bg-slate-50 font-sans text-slate-900 transition-colors duration-200 dark:bg-slate-950 dark:text-slate-100">

        @if (session()->has('impersonated_by') || session()->has('impersonator_id'))
            <div class="w-full shrink-0">
                <x-impersonate-banner :compact="true" />
            </div>
        @endif

        @if ($showHeader && isset($header))
            <header class="relative z-40 w-full shrink-0 border-b border-slate-200/80 bg-white/85 backdrop-blur-xl transition-colors duration-200 dark:border-slate-800/80 dark:bg-slate-950/85">
                {{ $header }}
            </header>
        @endif

        <main id="app-main" class="relative min-h-0 w-full flex-1 overflow-x-hidden overflow-y-auto bg-slate-50 [scrollbar-width:none] transition-colors duration-200 [&::-webkit-scrollbar]:hidden dark:bg-slate-950">
            {{ $slot }}
        </main>

        @if ($showBottomNav && isset($bottomNav))
            <div class="relative z-40 w-full shrink-0">
                {{ $bottomNav }}
            </div>
        @endif

        @if (isset($sheet))
            <div class="pointer-events-none absolute inset-0 z-60">
                {{ $sheet }}
            </div>
        @endif

    </div>
</x-responsive-layout>
