@php
    $inputCls = 'w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-blue-400';
    $labelCls = 'mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400';
    $iconCls = 'pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 dark:text-slate-500';
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';
@endphp

<div class="flex min-h-full w-full flex-col">

    <header class="sticky top-0 z-20 shrink-0 border-b border-slate-200/70 bg-white/75 backdrop-blur-xl dark:border-slate-800/80 dark:bg-slate-950/70">
        <div class="mx-auto flex w-full max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 text-white shadow-lg shadow-blue-500/30">
                    <x-heroicon-o-cube class="h-5 w-5" />
                </span>
                <span class="truncate text-sm font-extrabold tracking-tight text-slate-900 dark:text-white">{{ config('app.name', 'Core Structure') }}</span>
            </a>

            <div class="flex shrink-0 items-center gap-2">
                <x-theme-toggle />
            </div>
        </div>
    </header>

    <main class="flex flex-1 items-center justify-center px-4 py-8">
        <div class="w-full max-w-md">

            <div class="overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-xl shadow-slate-900/5 dark:border-slate-800 dark:bg-slate-900">

                {{-- Hero header --}}
                <div class="relative overflow-hidden bg-gradient-to-br from-blue-600 via-blue-600 to-indigo-600 px-5 py-5 text-white sm:px-6 sm:py-6">
                    <div class="pointer-events-none absolute inset-0 opacity-25" style="background-image: radial-gradient(circle at 1px 1px, rgba(255,255,255,.4) 1px, transparent 0); background-size: 16px 16px;"></div>
                    <div class="pointer-events-none absolute -top-14 -right-10 h-36 w-36 rounded-full bg-white/15 blur-2xl"></div>
                    <div class="pointer-events-none absolute -bottom-16 -left-8 h-36 w-36 rounded-full bg-indigo-300/25 blur-2xl"></div>

                    <div class="relative flex items-center gap-3">
                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/15 ring-1 ring-white/25 backdrop-blur-sm ring-inset">
                            <x-heroicon-o-shield-check class="h-5 w-5" />
                        </div>
                        <div class="min-w-0">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2 py-0.5 text-[9px] font-black uppercase tracking-[0.12em] ring-1 ring-white/25 ring-inset">
                                <span class="h-1 w-1 rounded-full bg-white/90"></span>
                                Secure Login
                            </span>
                            <h1 class="mt-1.5 text-lg font-black tracking-tight sm:text-xl">Welcome back</h1>
                            <p class="mt-0.5 text-xs font-medium text-blue-100/85">Sign in to access your panel.</p>
                        </div>
                    </div>
                </div>

                <div class="p-5 sm:p-6">
                    <form wire:submit="login" class="space-y-4">

                        <div>
                            <label for="identity" class="{{ $labelCls }}">Email or Username <span class="text-rose-500">*</span></label>
                            <div class="relative">
                                <span class="{{ $iconCls }}">
                                    <x-heroicon-o-user class="h-4 w-4" />
                                </span>
                                <input
                                    id="identity"
                                    type="text"
                                    wire:model="identity"
                                    autocomplete="username"
                                    autofocus
                                    placeholder="you@example.com"
                                    class="{{ $inputCls }} pl-10"
                                />
                            </div>
                            @error('identity')
                                <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                            @enderror
                        </div>

                        <div x-data="{ show: false }">
                            <label for="password" class="{{ $labelCls }}">Password <span class="text-rose-500">*</span></label>
                            <div class="relative">
                                <span class="{{ $iconCls }}">
                                    <x-heroicon-o-lock-closed class="h-4 w-4" />
                                </span>
                                <input
                                    id="password"
                                    :type="show ? 'text' : 'password'"
                                    wire:model="password"
                                    autocomplete="current-password"
                                    placeholder="••••••••"
                                    class="{{ $inputCls }} pr-16 pl-10"
                                />
                                <button type="button" @click="show = !show" class="absolute inset-y-0 right-3 flex cursor-pointer items-center text-[10px] font-bold uppercase tracking-wide text-slate-400 hover:text-blue-600 dark:hover:text-blue-400" x-text="show ? 'Hide' : 'Show'"></button>
                            </div>
                            @error('password')
                                <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                            @enderror
                        </div>

                        <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                            <input type="checkbox" wire:model="remember" class="h-4 w-4 cursor-pointer rounded border-slate-300 accent-blue-600 dark:border-slate-600" />
                            Keep me signed in
                        </label>

                        <x-button type="submit" variant="primary" size="lg" :fullWidth="true" wire:target="login">
                            <x-slot:leftIcon>
                                <x-heroicon-o-arrow-right-on-rectangle class="h-4.5 w-4.5" />
                            </x-slot:leftIcon>
                            Sign in
                        </x-button>
                    </form>

                    <div class="mt-5 rounded-2xl border border-slate-200/80 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-800/40">
                        <p class="text-[10px] font-bold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">Demo accounts · password: <span class="text-slate-600 dark:text-slate-300">password</span></p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <button type="button" @click="$wire.identity = 'admin@mijan.live'; $wire.password = 'password'"
                                class="cursor-pointer rounded-xl border border-slate-200 bg-white px-2 py-2 text-[11px] font-bold text-blue-700 shadow-2xs transition hover:border-blue-300 hover:bg-blue-50 dark:border-slate-700 dark:bg-slate-900/60 dark:text-blue-300 dark:hover:bg-blue-500/10">
                                admin
                            </button>
                            <button type="button" @click="$wire.identity = 'trader@mijan.live'; $wire.password = 'password'"
                                class="cursor-pointer rounded-xl border border-slate-200 bg-white px-2 py-2 text-[11px] font-bold text-emerald-700 shadow-2xs transition hover:border-emerald-300 hover:bg-emerald-50 dark:border-slate-700 dark:bg-slate-900/60 dark:text-emerald-300 dark:hover:bg-emerald-500/10">
                                trader
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <p class="mt-4 text-center text-[11px] font-medium text-slate-400 dark:text-slate-500">
                Role-based access · admin / trader
            </p>
        </div>
    </main>
</div>
