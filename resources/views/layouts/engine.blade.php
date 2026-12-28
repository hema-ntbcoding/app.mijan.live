<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full w-full">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <x-pwa.meta-tags />

    {{-- Anti-FOUC: apply theme class before first paint --}}
    <script>
        function restoreTheme() {
            try {
                var s = localStorage.getItem('theme') || 'system';
                var d = window.matchMedia('(prefers-color-scheme: dark)').matches;
                var isDark = (s === 'dark' || (s === 'system' && d));
                if (isDark) document.documentElement.classList.add('dark');
                else document.documentElement.classList.remove('dark');
                document.documentElement.setAttribute('data-theme', s);

                var color = isDark ? '#060911' : '#ffffff';
                document.querySelectorAll('meta[name="theme-color"]').forEach(function (m) { m.setAttribute('content', color); });
            } catch (e) {}
        }
        restoreTheme();
        document.addEventListener('livewire:navigated', restoreTheme);

        // Apply the saved drawing-dock state before first paint so a minimized dock never flashes open on refresh.
        function restoreDrawDockState() {
            try {
                var saved = localStorage.getItem('mijan:chart:draw-dock');
                var compact = window.matchMedia && window.matchMedia('(max-width: 900px)').matches;
                if (saved === '0' || (saved === null && compact)) {
                    document.documentElement.setAttribute('data-draw-dock-collapsed', '1');
                } else {
                    document.documentElement.removeAttribute('data-draw-dock-collapsed');
                }
            } catch (e) {}
        }
        restoreDrawDockState();
        document.addEventListener('livewire:navigated', restoreDrawDockState);
    </script>

    @php
        $seoContent = trim($__env->yieldPushContent('seo_tags'));
    @endphp
    @if($seoContent !== '')
        {!! $seoContent !!}
    @else
        <title>{{ config('app.name', 'Core Structure') }}</title>
    @endif

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('head')
</head>

<body class="fixed inset-0 m-0 h-full w-full overflow-hidden bg-slate-200 p-0 font-sans text-slate-900 antialiased transition-colors duration-500 dark:bg-slate-900 dark:text-slate-100">

    @yield('content')

    <x-pwa.install-prompt />
    <x-toast position="top-right" />

    @stack('scripts')
    @livewireScriptConfig
</body>

</html>
