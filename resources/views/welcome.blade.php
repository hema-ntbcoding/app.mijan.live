@extends('layouts.engine')

@section('title', config('app.name').' — Trading Platform')

@section('content')
    <main class="flex min-h-screen items-center justify-center p-6">
        <div class="w-full max-w-md rounded-xl border border-border bg-surface p-8 text-center shadow-sm">
            <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-primary/10 text-primary">
                <x-heroicon-o-check class="h-6 w-6" />
            </div>

            <h1 class="text-xl font-semibold">Mijan — Trading Platform</h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Project setup complete. Laravel + Livewire + Tailwind CSS + MySQL.
            </p>

            <button
                type="button"
                x-data
                @click="$store.theme.toggle()"
                class="mt-6 inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-medium hover:bg-surface-muted"
            >
                <x-heroicon-o-moon class="h-4 w-4 dark:hidden" />
                <x-heroicon-o-sun class="hidden h-4 w-4 dark:block" />
                <span class="dark:hidden">Dark mode</span>
                <span class="hidden dark:inline">Light mode</span>
            </button>
        </div>
    </main>
@endsection
