{{-- PWA manifest, theming & OS-specific meta tags --}}

<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">

<meta name="mobile-web-app-capable" content="yes">
<meta name="application-name" content="{{ config('app.name', 'Core Structure') }}">

<meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
<meta name="theme-color" media="(prefers-color-scheme: dark)" content="#060911">

{{-- Apple iOS Safari --}}
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ config('app.name', 'Core Structure') }}">
<link rel="apple-touch-icon" href="{{ asset('assets/pwa-icons/apple-touch-icon.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('assets/pwa-icons/apple-touch-icon.png') }}">

{{-- Favicons --}}
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/pwa-icons/favicon.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ asset('assets/pwa-icons/icon-192x192.png') }}">

{{-- Windows tiles --}}
<meta name="msapplication-TileColor" content="#060911">
<meta name="msapplication-TileImage" content="{{ asset('assets/pwa-icons/icon-512x512.png') }}">
<meta name="msapplication-tap-highlight" content="no">
