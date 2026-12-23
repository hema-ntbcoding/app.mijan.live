@props([
    'title' => null,
    'description' => 'Core Structure Panel',
    'role' => null,
    'login' => true,
])

@php
    $defaultRole = 'default';

    $requireLoginUI = $login && ! auth()->check();

    $requestedRole = $role ?? (auth()->user()?->role ?? $defaultRole);

    // Only render a role layout if its folder exists, otherwise fall back to default
    $activeRole = view()->exists("layouts.panels.{$requestedRole}.layout")
        ? $requestedRole
        : $defaultRole;

    if ($title) {
        $pageTitle = $title;
    } else {
        $currentPath = request()->path();
        $lastSegment = $currentPath === '/' ? 'Dashboard' : basename($currentPath);
        $pageTitle = str($lastSegment)->lower()->replace(['-', '_'], ' ')->title()->toString();
    }

    $fullTitle = $pageTitle . ' | ' . config('app.name', 'Core Structure');
    $layoutViewPath = "layouts.panels.{$activeRole}.layout";
@endphp

@push('seo_tags')
    <title>{{ $fullTitle }}</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="{{ $description }}">
@endpush

@extends('layouts.engine')

@section('content')
    @if ($requireLoginUI)
        <x-responsive-layout>
            <div class="flex h-full w-full flex-col items-center justify-center bg-slate-50 px-6 text-center dark:bg-slate-950">
                <div class="mb-6 flex h-24 w-24 items-center justify-center rounded-full bg-white shadow-xl shadow-rose-500/10 ring-1 ring-rose-100 dark:bg-slate-900 dark:ring-rose-500/20">
                    <div class="flex h-16 w-16 items-center justify-center rounded-full bg-rose-50 dark:bg-rose-500/10">
                        <x-heroicon-o-lock-closed class="h-8 w-8 text-rose-500" />
                    </div>
                </div>
                <h2 class="mb-2 text-2xl font-black tracking-tight text-slate-900 dark:text-white">Login Required</h2>
                <p class="mb-8 max-w-sm text-sm font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                    To access this dashboard you have to be logged in.
                </p>
                <x-button variant="primary" size="md" href="{{ \Illuminate\Support\Facades\Route::has('auth.login') ? route('auth.login') : '#' }}">Login to Dashboard</x-button>
            </div>
        </x-responsive-layout>
    @else
        @component($layoutViewPath, [
            'userRole' => $activeRole,
            'pageTitle' => $pageTitle,
        ])
            {{ $slot }}
        @endcomponent
    @endif
@endsection
