<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full w-full">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Login — {{ config('app.name', 'Core Structure') }}</title>

    <x-pwa.meta-tags />

    <script>
        (function () {
            try {
                var s = localStorage.getItem('theme') || 'system';
                var d = window.matchMedia('(prefers-color-scheme: dark)').matches;
                var isDark = (s === 'dark' || (s === 'system' && d));
                if (isDark) document.documentElement.classList.add('dark');
                document.documentElement.setAttribute('data-theme', s);

                var color = isDark ? '#060911' : '#ffffff';
                document.querySelectorAll('meta[name="theme-color"]').forEach(function (m) { m.setAttribute('content', color); });
            } catch (e) {}
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('head')
</head>

<body class="fixed inset-0 m-0 h-full w-full overflow-hidden bg-slate-200 p-0 font-sans text-slate-900 antialiased transition-colors duration-500 dark:bg-slate-900 dark:text-slate-100">

    <x-responsive-layout>
        {{ $slot }}
    </x-responsive-layout>

    <x-pwa.install-prompt />
    <x-toast position="top-right" />

    @livewireScriptConfig
</body>

</html>
