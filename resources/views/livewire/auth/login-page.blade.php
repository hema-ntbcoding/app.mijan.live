@php
    $inputCls = 'w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-emerald-400';
    $labelCls = 'mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400';
    $iconCls = 'pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 dark:text-slate-500';
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';

    $candles = [
        [12, 110, 34, true], [28, 103, 22, true], [44, 97, 24, true], [60, 103, 17, false], [76, 90, 24, true],
        [92, 82, 22, true], [108, 76, 26, true], [124, 84, 16, false], [140, 72, 24, true], [156, 62, 24, true],
        [172, 68, 15, false], [188, 55, 26, true], [204, 49, 21, true], [220, 55, 14, false], [236, 44, 20, true],
        [252, 36, 22, true], [268, 42, 13, false], [284, 30, 20, true], [300, 23, 22, true], [316, 15, 26, true],
    ];

    $tickers = [
        ['pair' => 'BTC/USDT', 'price' => '97,842.10', 'change' => '+2.41%', 'up' => true],
        ['pair' => 'ETH/USDT', 'price' => '3,482.65', 'change' => '+1.18%', 'up' => true],
        ['pair' => 'SOL/USDT', 'price' => '214.30', 'change' => '-0.62%', 'up' => false],
        ['pair' => 'XAU/USD', 'price' => '2,412.80', 'change' => '+0.34%', 'up' => true],
        ['pair' => 'EUR/USD', 'price' => '1.0842', 'change' => '-0.12%', 'up' => false],
        ['pair' => 'BNB/USDT', 'price' => '642.15', 'change' => '+0.87%', 'up' => true],
    ];
@endphp

<div class="relative flex min-h-full w-full flex-col overflow-hidden bg-slate-50 dark:bg-slate-950">

    {{-- Backdrop: subtle grid + slow glowing orbs --}}
    <div class="pointer-events-none absolute inset-0" style="background-image: linear-gradient(to right, rgb(100 116 139 / 0.09) 1px, transparent 1px), linear-gradient(to bottom, rgb(100 116 139 / 0.09) 1px, transparent 1px); background-size: 46px 46px; -webkit-mask-image: radial-gradient(ellipse 85% 75% at 50% 42%, black 25%, transparent 80%); mask-image: radial-gradient(ellipse 85% 75% at 50% 42%, black 25%, transparent 80%);"></div>
    <div class="mijan-float-slow pointer-events-none absolute -top-28 -left-28 h-96 w-96 rounded-full bg-emerald-400/25 blur-3xl dark:bg-emerald-500/15"></div>
    <div class="mijan-float-slow mijan-float-delay pointer-events-none absolute -right-24 -bottom-24 h-[26rem] w-[26rem] rounded-full bg-cyan-400/20 blur-3xl dark:bg-cyan-500/10"></div>

    <main class="relative z-10 mx-auto flex w-full max-w-6xl flex-1 items-center px-4 py-8 sm:px-6 lg:py-10">
        <div class="grid w-full items-center gap-10 lg:grid-cols-[1.05fr_0.95fr] xl:gap-14">

            {{-- LEFT — brand story + live-feel market preview (desktop only) --}}
            <section class="relative hidden min-w-0 flex-col lg:flex">
                <div class="flex items-center gap-3">
                    <x-brand-logo size="h-12 w-12" />
                    <div>
                        <p class="text-lg font-black tracking-tight text-slate-900 dark:text-white">{{ config('app.name', 'Mijan') }}</p>
                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-600 dark:text-emerald-400">Trading Platform</p>
                    </div>
                </div>

                <h2 class="mt-9 max-w-lg text-4xl leading-[1.08] font-black tracking-tight text-slate-900 dark:text-white xl:text-[2.7rem]">
                    Trade with
                    <span class="bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500 bg-clip-text text-transparent">clarity.</span>
                </h2>
                <p class="mt-3 max-w-md text-sm leading-relaxed font-medium text-slate-500 dark:text-slate-400">
                    Paper trading terminal with live market data — track orders, P&amp;L and price alerts with zero risk.
                </p>

                <div class="relative mt-9 w-full max-w-xl">
                    {{-- Floating chip: order filled --}}
                    <div class="mijan-float absolute -top-6 -left-5 z-20 hidden items-center gap-2.5 rounded-2xl border border-slate-200/80 bg-white/90 px-3.5 py-2.5 shadow-xl shadow-slate-900/10 backdrop-blur-xl xl:flex dark:border-slate-700/70 dark:bg-slate-900/90">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
                            <x-heroicon-o-check class="h-4 w-4" />
                        </span>
                        <div class="leading-tight">
                            <p class="text-[10px] font-black tracking-wider text-slate-400 uppercase dark:text-slate-500">Order filled</p>
                            <p class="text-[11px] font-bold text-slate-800 dark:text-slate-100">0.25 BTC @ $97,842</p>
                        </div>
                    </div>

                    {{-- Floating chip: price alert --}}
                    <div class="mijan-float mijan-float-delay absolute -right-5 -bottom-6 z-20 hidden items-center gap-2.5 rounded-2xl border border-slate-200/80 bg-white/90 px-3.5 py-2.5 shadow-xl shadow-slate-900/10 backdrop-blur-xl xl:flex dark:border-slate-700/70 dark:bg-slate-900/90">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400">
                            <x-heroicon-o-bell-alert class="h-4 w-4" />
                        </span>
                        <div class="leading-tight">
                            <p class="text-[10px] font-black tracking-wider text-slate-400 uppercase dark:text-slate-500">Price alert</p>
                            <p class="text-[11px] font-bold text-slate-800 dark:text-slate-100">ETH crossed $3,480</p>
                        </div>
                    </div>

                    {{-- Market preview card --}}
                    <div class="relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white/85 p-4 shadow-2xl shadow-slate-900/10 backdrop-blur-xl sm:p-5 dark:border-slate-800/80 dark:bg-slate-900/80">
                        <div class="mijan-glow pointer-events-none absolute -top-16 right-10 h-40 w-40 rounded-full bg-emerald-400/20 blur-3xl"></div>

                        <div class="relative flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-400/15 text-amber-500 ring-1 ring-amber-400/30 ring-inset">
                                    <x-heroicon-o-currency-dollar class="h-4.5 w-4.5" />
                                </span>
                                <div>
                                    <p class="text-xs font-black tracking-tight text-slate-900 dark:text-white">BTC/USDT</p>
                                    <p class="flex items-center gap-1.5 text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                                        <span class="mijan-pulse-dot h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                        Live market
                                    </p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="font-mono text-lg font-black tracking-tight text-slate-900 dark:text-white">$97,842.10</p>
                                <p class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-600 dark:text-emerald-400">
                                    <x-heroicon-s-arrow-trending-up class="h-3.5 w-3.5" />
                                    +2.41%
                                </p>
                            </div>
                        </div>

                        {{-- Chart --}}
                        <div class="relative mt-4 overflow-hidden rounded-2xl border border-slate-200/70 bg-slate-50/70 px-2 pt-2 dark:border-slate-800/70 dark:bg-slate-950/50">
                            <svg viewBox="0 0 340 160" class="h-auto w-full" preserveAspectRatio="none" aria-hidden="true">
                                <defs>
                                    <linearGradient id="mijan-login-area" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#10b981" stop-opacity="0.28" />
                                        <stop offset="100%" stop-color="#10b981" stop-opacity="0" />
                                    </linearGradient>
                                    <linearGradient id="mijan-login-line" x1="0" y1="0" x2="1" y2="0">
                                        <stop offset="0%" stop-color="#34d399" />
                                        <stop offset="100%" stop-color="#06b6d4" />
                                    </linearGradient>
                                </defs>

                                {{-- grid --}}
                                <g class="text-slate-300 dark:text-slate-700" stroke="currentColor" stroke-width="1" stroke-dasharray="2 6" opacity=".55">
                                    <line x1="0" y1="32" x2="340" y2="32" />
                                    <line x1="0" y1="64" x2="340" y2="64" />
                                    <line x1="0" y1="96" x2="340" y2="96" />
                                    <line x1="0" y1="128" x2="340" y2="128" />
                                </g>

                                {{-- area --}}
                                <path d="M 16 132 C 44 128 52 112 68 108 S 100 96 118 88 S 150 82 164 70 S 196 68 212 56 S 244 52 258 42 S 292 34 320 18 L 320 156 L 16 156 Z" fill="url(#mijan-login-area)" />

                                {{-- candles with a gentle breathing motion --}}
                                @foreach ($candles as $i => [$cx, $cy, $ch, $up])
                                    <g class="mijan-candle" style="animation-delay: {{ number_format(-$i * 0.35, 2) }}s">
                                        <line x1="{{ $cx + 4.5 }}" y1="{{ $cy - 7 }}" x2="{{ $cx + 4.5 }}" y2="{{ $cy + $ch + 7 }}" stroke="{{ $up ? '#10b981' : '#f43f5e' }}" stroke-width="1.2" stroke-linecap="round" opacity=".55" />
                                        <rect x="{{ $cx }}" y="{{ $cy }}" width="9" height="{{ $ch }}" rx="2" fill="{{ $up ? '#10b981' : '#f43f5e' }}" opacity="{{ $up ? '.9' : '.85' }}" />
                                    </g>
                                @endforeach

                                {{-- trend line (animated draw) --}}
                                <path class="mijan-dash" pathLength="100" d="M 16 132 C 44 128 52 112 68 108 S 100 96 118 88 S 150 82 164 70 S 196 68 212 56 S 244 52 258 42 S 292 34 320 18" fill="none" stroke="url(#mijan-login-line)" stroke-width="2.4" stroke-linecap="round" />
                            </svg>
                        </div>

                        {{-- Ticker marquee --}}
                        <div class="relative mt-3 overflow-hidden" style="-webkit-mask-image: linear-gradient(to right, transparent, black 8%, black 92%, transparent); mask-image: linear-gradient(to right, transparent, black 8%, black 92%, transparent);">
                            <div class="mijan-ticker-track flex items-center gap-6 pr-6">
                                @for ($pass = 0; $pass < 2; $pass++)
                                    @foreach ($tickers as $tk)
                                        <span class="inline-flex shrink-0 items-center gap-1.5 text-[11px] font-bold">
                                            <span class="text-slate-500 dark:text-slate-400">{{ $tk['pair'] }}</span>
                                            <span class="font-mono text-slate-800 dark:text-slate-200">{{ $tk['price'] }}</span>
                                            <span class="{{ $tk['up'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">{{ $tk['change'] }}</span>
                                        </span>
                                    @endforeach
                                @endfor
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- RIGHT — login card --}}
            <section class="relative mx-auto w-full max-w-md">
                <div class="relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white/90 shadow-2xl shadow-slate-900/10 backdrop-blur-xl dark:border-slate-800/80 dark:bg-slate-900/85">
                    <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-emerald-500/70 to-transparent"></div>

                    {{-- Theme toggle — inside the form area --}}
                    <div class="absolute top-4 right-4 z-10">
                        <x-theme-toggle size="sm" />
                    </div>

                    <div class="px-6 pt-6 sm:px-8 sm:pt-8">
                        <div class="flex items-center gap-3 pr-14 lg:hidden">
                            <x-brand-logo size="h-10 w-10" />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-black tracking-tight text-slate-900 dark:text-white">{{ config('app.name', 'Mijan') }}</p>
                                <p class="text-[10px] font-bold tracking-[0.14em] text-emerald-600 uppercase dark:text-emerald-400">Trading Platform</p>
                            </div>
                        </div>

                        <div class="mt-5 lg:mt-0">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[9px] font-black tracking-[0.12em] text-emerald-700 uppercase dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300">
                                <span class="mijan-pulse-dot h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                Secure Login
                            </span>
                            <h1 class="mt-3 text-2xl font-black tracking-tight text-slate-900 dark:text-white">Welcome back</h1>
                            <p class="mt-1 text-xs font-medium text-slate-500 dark:text-slate-400">Sign in to continue to your Mijan trading desk.</p>
                        </div>
                    </div>

                    <div class="px-6 pt-5 pb-6 sm:px-8 sm:pb-8">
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
                                    <button type="button" @click="show = !show" class="absolute inset-y-0 right-3 flex cursor-pointer items-center text-[10px] font-bold tracking-wide text-slate-400 uppercase hover:text-emerald-600 dark:hover:text-emerald-400" x-text="show ? 'Hide' : 'Show'"></button>
                                </div>
                                @error('password')
                                    <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                                @enderror
                            </div>

                            <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                                <input type="checkbox" wire:model="remember" class="h-4 w-4 cursor-pointer rounded border-slate-300 accent-emerald-600 dark:border-slate-600" />
                                Keep me signed in
                            </label>

                            <x-button type="submit" variant="success" size="lg" :fullWidth="true" wire:target="login">
                                <x-slot:leftIcon>
                                    <x-heroicon-o-arrow-right-on-rectangle class="h-4.5 w-4.5" />
                                </x-slot:leftIcon>
                                Sign in
                            </x-button>
                        </form>

                        <div class="mt-5 rounded-2xl border border-slate-200/80 bg-slate-50/80 p-3.5 dark:border-slate-800 dark:bg-slate-800/40">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[10px] font-bold tracking-[0.08em] text-slate-400 uppercase dark:text-slate-500">Demo accounts</p>
                                <p class="text-[10px] font-bold tracking-[0.08em] text-slate-400 uppercase dark:text-slate-500">password: <span class="font-mono text-slate-600 normal-case dark:text-slate-300">password</span></p>
                            </div>
                            <div class="mt-2.5 grid grid-cols-2 gap-2">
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
            </section>
        </div>
    </main>
</div>
