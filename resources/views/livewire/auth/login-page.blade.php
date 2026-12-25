@php
    $inputCls = 'w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-emerald-400';
    $labelCls = 'mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400';
    $iconCls = 'pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 dark:text-slate-500';
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';

    $curve = 'M 14 96 C 38 94 48 88 64 88 S 90 76 106 78 S 132 64 150 66 S 176 52 192 56 S 220 38 238 42 S 266 28 284 22 S 312 16 326 10';
@endphp

<div class="relative flex min-h-full w-full shrink-0 flex-col bg-slate-50 dark:bg-slate-950">

    {{-- Backdrop: grid + glowing orbs, clipped to this section so they never add scroll area --}}
    <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <div class="absolute inset-0" style="background-image: linear-gradient(to right, rgb(100 116 139 / 0.09) 1px, transparent 1px), linear-gradient(to bottom, rgb(100 116 139 / 0.09) 1px, transparent 1px); background-size: 42px 42px; -webkit-mask-image: radial-gradient(ellipse 85% 75% at 50% 42%, black 25%, transparent 80%); mask-image: radial-gradient(ellipse 85% 75% at 50% 42%, black 25%, transparent 80%);"></div>
        <div class="mijan-float-slow absolute -top-28 -left-28 h-96 w-96 rounded-full bg-emerald-400/25 blur-3xl dark:bg-emerald-500/15"></div>
        <div class="mijan-float-slow mijan-float-delay absolute -right-24 -bottom-24 h-[26rem] w-[26rem] rounded-full bg-cyan-400/20 blur-3xl dark:bg-cyan-500/10"></div>
        <div class="mijan-float-slow absolute top-1/3 right-1/3 h-64 w-64 rounded-full bg-violet-400/10 blur-3xl dark:bg-violet-500/10"></div>
    </div>

    <main class="relative z-10 mx-auto flex w-full max-w-6xl flex-1 items-center px-3 py-5 sm:px-6 sm:py-6 lg:py-8">
        <div class="grid w-full min-w-0 items-center gap-8 lg:grid-cols-[1.05fr_0.95fr] lg:gap-10 xl:gap-14">

            {{-- LEFT — compact algo-trading story: bot + strategy testing + discipline (desktop only) --}}
            <section class="relative hidden min-w-0 flex-col lg:flex">
                <div class="flex items-center gap-3">
                    <x-brand-logo size="h-11 w-11" />
                    <div class="min-w-0">
                        <p class="text-base leading-tight font-black tracking-tight text-slate-900 dark:text-white">{{ config('app.name', 'Mijan') }}</p>
                        <p class="text-[10px] font-bold tracking-[0.16em] text-emerald-600 uppercase dark:text-emerald-400">Trading Automation</p>
                    </div>
                </div>

                <h2 class="mt-5 max-w-lg text-3xl leading-[1.1] font-black tracking-tight text-slate-900 xl:text-4xl dark:text-white">
                    The future of trading is
                    <span class="bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500 bg-clip-text text-transparent">automated.</span>
                </h2>
                <p class="mt-2.5 max-w-md text-[13px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">
                    Backtest strategies, deploy bots and trade with discipline — in one workspace.
                </p>

                {{-- Compact strategy card --}}
                <div class="relative mt-5 w-full max-w-xl overflow-hidden rounded-3xl border border-slate-200/80 bg-white/85 p-4 shadow-2xl shadow-slate-900/10 backdrop-blur-xl dark:border-slate-800/80 dark:bg-slate-900/80">
                    <div class="mijan-glow pointer-events-none absolute -top-16 right-10 h-40 w-40 rounded-full bg-emerald-400/20 blur-3xl"></div>

                    <div class="relative flex items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/25 ring-inset dark:text-emerald-400">
                                <x-heroicon-o-cpu-chip class="h-4 w-4" />
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-xs font-black tracking-tight text-slate-900 dark:text-white">Momentum Scalper</p>
                                <p class="truncate text-[10px] font-semibold text-slate-400 dark:text-slate-500">Bot · Strategy test · BTC/USDT · 5m</p>
                            </div>
                        </div>
                        <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[9px] font-black tracking-[0.12em] text-emerald-700 uppercase dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300">
                            <span class="mijan-pulse-dot h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                            Live
                        </span>
                    </div>

                    {{-- KPI strip --}}
                    <div class="relative mt-3.5 grid grid-cols-4 gap-2">
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-2 py-1.5 dark:border-slate-800 dark:bg-slate-950/40">
                            <p class="text-[8px] font-bold tracking-wider text-slate-400 uppercase dark:text-slate-500">Net return</p>
                            <p class="font-mono text-xs font-black text-emerald-600 dark:text-emerald-400">+184.2%</p>
                        </div>
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-2 py-1.5 dark:border-slate-800 dark:bg-slate-950/40">
                            <p class="text-[8px] font-bold tracking-wider text-slate-400 uppercase dark:text-slate-500">Win rate</p>
                            <p class="font-mono text-xs font-black text-slate-800 dark:text-slate-100">68.4%</p>
                        </div>
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-2 py-1.5 dark:border-slate-800 dark:bg-slate-950/40">
                            <p class="text-[8px] font-bold tracking-wider text-slate-400 uppercase dark:text-slate-500">Max DD</p>
                            <p class="font-mono text-xs font-black text-rose-600 dark:text-rose-400">−6.8%</p>
                        </div>
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-2 py-1.5 dark:border-slate-800 dark:bg-slate-950/40">
                            <p class="text-[8px] font-bold tracking-wider text-slate-400 uppercase dark:text-slate-500">Sharpe</p>
                            <p class="font-mono text-xs font-black text-slate-800 dark:text-slate-100">2.41</p>
                        </div>
                    </div>

                    {{-- Backtest equity curve (compact) --}}
                    <div class="relative mt-3 overflow-hidden rounded-2xl border border-slate-200/70 bg-slate-50/70 px-2 pt-6 pb-1 dark:border-slate-800/70 dark:bg-slate-950/50">
                        <span class="absolute top-2 left-2.5 rounded-md bg-white/80 px-1.5 py-0.5 font-mono text-[9px] font-bold text-slate-500 ring-1 ring-slate-200/70 dark:bg-slate-900/80 dark:text-slate-400 dark:ring-slate-700/70">backtest · 180d</span>
                        <span class="absolute top-2 right-2.5 font-mono text-[10px] font-black text-emerald-600 dark:text-emerald-400">+184.2%</span>

                        <svg viewBox="0 0 340 110" class="h-24 w-full sm:h-[7.5rem]" preserveAspectRatio="none" aria-hidden="true">
                            <defs>
                                <linearGradient id="mijan-login-area" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#10b981" stop-opacity="0.30" />
                                    <stop offset="100%" stop-color="#10b981" stop-opacity="0" />
                                </linearGradient>
                                <linearGradient id="mijan-login-line" x1="0" y1="0" x2="1" y2="0">
                                    <stop offset="0%" stop-color="#34d399" />
                                    <stop offset="100%" stop-color="#06b6d4" />
                                </linearGradient>
                            </defs>

                            {{-- grid --}}
                            <g class="text-slate-300 dark:text-slate-700" stroke="currentColor" stroke-width="1" stroke-dasharray="2 6" opacity=".5">
                                <line x1="0" y1="22" x2="340" y2="22" />
                                <line x1="0" y1="48" x2="340" y2="48" />
                                <line x1="0" y1="74" x2="340" y2="74" />
                                <line x1="0" y1="100" x2="340" y2="100" />
                            </g>

                            {{-- area under equity curve --}}
                            <path d="{{ $curve }} L 326 108 L 14 108 Z" fill="url(#mijan-login-area)" />

                            {{-- trade markers (bot entries / exits) --}}
                            <g>
                                <circle cx="64" cy="88" r="2.8" fill="#10b981" />
                                <circle cx="106" cy="76" r="2.8" fill="#10b981" />
                                <circle cx="150" cy="65" r="2.8" fill="#10b981" />
                                <circle cx="192" cy="53" r="2.8" fill="#f43f5e" />
                                <circle cx="238" cy="41" r="2.8" fill="#10b981" />
                                <circle cx="284" cy="21" r="2.8" fill="#10b981" />
                            </g>

                            {{-- animated equity curve --}}
                            <path class="mijan-dash" pathLength="100" d="{{ $curve }}" fill="none" stroke="url(#mijan-login-line)" stroke-width="2.4" stroke-linecap="round" />
                        </svg>
                    </div>

                    {{-- Discipline rules --}}
                    <div class="relative mt-3 flex flex-wrap items-center gap-1.5">
                        <span class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2 py-1 text-[9px] font-bold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                            <x-heroicon-o-shield-check class="h-3 w-3" />
                            Risk &le; 1% / trade
                        </span>
                        <span class="inline-flex items-center rounded-lg bg-slate-100 px-2 py-1 text-[9px] font-bold text-slate-600 dark:bg-slate-800/70 dark:text-slate-300">
                            Daily loss cap −2%
                        </span>
                        <span class="inline-flex items-center rounded-lg bg-slate-100 px-2 py-1 text-[9px] font-bold text-slate-600 dark:bg-slate-800/70 dark:text-slate-300">
                            Stop-loss always
                        </span>
                        <span class="inline-flex items-center rounded-lg bg-slate-100 px-2 py-1 text-[9px] font-bold text-slate-600 dark:bg-slate-800/70 dark:text-slate-300">
                            No revenge trades
                        </span>
                    </div>
                </div>
            </section>

            {{-- RIGHT — login card --}}
            <section class="relative mx-auto w-full min-w-0 max-w-md">
                <div class="relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white/90 shadow-2xl shadow-slate-900/10 backdrop-blur-xl dark:border-slate-800/80 dark:bg-slate-900/85">
                    <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-emerald-500/70 to-transparent"></div>

                    {{-- Theme toggle + hard refresh — inside the form area --}}
                    <div class="absolute top-3 right-3 z-10 flex items-center gap-1.5 sm:top-4 sm:right-4">
                        <x-reload-btn size="xs" />
                        <x-theme-toggle size="sm" />
                    </div>

                    <div class="px-4 pt-5 sm:px-8 sm:pt-8">
                        <div class="flex min-w-0 items-center gap-2.5 pr-20 lg:hidden">
                            <x-brand-logo size="h-9 w-9 sm:h-10 sm:w-10" />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-black tracking-tight text-slate-900 dark:text-white">{{ config('app.name', 'Mijan') }}</p>
                                <p class="truncate text-[9px] font-bold tracking-[0.12em] text-emerald-600 uppercase sm:text-[10px] dark:text-emerald-400">Trading Automation</p>
                            </div>
                        </div>

                        <div class="mt-4 sm:mt-5 lg:mt-0">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[9px] font-black tracking-[0.12em] text-emerald-700 uppercase dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300">
                                <span class="mijan-pulse-dot h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                Secure Login
                            </span>
                            <h1 class="mt-3 text-xl font-black tracking-tight text-slate-900 sm:text-2xl dark:text-white">Welcome back</h1>
                            <p class="mt-1 text-xs font-medium text-slate-500 dark:text-slate-400">Sign in to your bots, strategies and backtests.</p>
                        </div>
                    </div>

                    <div class="px-4 pt-4 pb-5 sm:px-8 sm:pt-5 sm:pb-8">
                        <form wire:submit="login" class="space-y-4">

                            <div class="min-w-0">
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

                            <div class="min-w-0" x-data="{ show: false }">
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
                                        class="{{ $inputCls }} pr-14 pl-10"
                                    />
                                    <button type="button" @click="show = !show" class="absolute inset-y-0 right-2.5 flex cursor-pointer items-center text-[10px] font-bold tracking-wide whitespace-nowrap text-slate-400 uppercase hover:text-emerald-600 dark:hover:text-emerald-400" x-text="show ? 'Hide' : 'Show'"></button>
                                </div>
                                @error('password')
                                    <p class="{{ $errorCls }}"><x-heroicon-o-exclamation-triangle class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Session toggle: trust badge flips + springy switch --}}
                            <label class="group flex cursor-pointer items-center gap-2.5 rounded-2xl border border-slate-200/90 bg-slate-50/80 px-3 py-2.5 sm:gap-3 transition-all duration-300 select-none hover:border-emerald-300/80 hover:bg-emerald-50/40 has-checked:border-emerald-400/70 has-checked:bg-emerald-50/80 has-checked:shadow-[0_10px_24px_-14px_rgba(16,185,129,0.7)] has-checked:hover:border-emerald-400 has-checked:hover:bg-emerald-50 has-focus-visible:ring-4 has-focus-visible:ring-emerald-500/20 dark:border-slate-700/80 dark:bg-slate-800/40 dark:hover:border-emerald-500/40 dark:hover:bg-emerald-500/[0.06] dark:has-checked:border-emerald-500/45 dark:has-checked:bg-emerald-500/10 dark:has-checked:hover:border-emerald-400/60 dark:has-checked:hover:bg-emerald-500/15">
                                <input type="checkbox" wire:model="remember" class="sr-only" />

                                <span class="relative flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white text-slate-400 ring-1 ring-slate-200 transition-all duration-300 group-has-checked:bg-gradient-to-br group-has-checked:from-emerald-500 group-has-checked:to-teal-500 group-has-checked:text-white group-has-checked:shadow-md group-has-checked:shadow-emerald-500/35 group-has-checked:ring-emerald-500 dark:bg-slate-900 dark:text-slate-500 dark:ring-slate-700">
                                    <x-heroicon-o-clock class="absolute h-4 w-4 transition-all duration-300 group-has-checked:scale-50 group-has-checked:opacity-0" />
                                    <x-heroicon-s-bolt class="absolute h-4 w-4 -rotate-45 scale-50 opacity-0 transition-all duration-300 group-has-checked:rotate-0 group-has-checked:scale-100 group-has-checked:opacity-100" />
                                </span>

                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs leading-tight font-bold text-slate-700 transition-colors duration-300 group-has-checked:text-emerald-800 dark:text-slate-200 dark:group-has-checked:text-emerald-200">Keep me signed in</span>
                                    <span class="mt-0.5 block text-[10px] leading-tight font-medium text-balance text-slate-400 dark:text-slate-500">Stay signed in on this device</span>
                                </span>

                                <span class="relative h-5 w-9 shrink-0 rounded-full bg-slate-200 ring-1 ring-slate-300/70 ring-inset transition-all duration-300 group-has-checked:bg-emerald-500 group-has-checked:ring-emerald-600/30 dark:bg-slate-700 dark:ring-slate-600/60">
                                    <span class="absolute top-0.5 left-0.5 h-4 w-4 rounded-full bg-white shadow-sm transition-transform duration-300 ease-[cubic-bezier(0.34,1.56,0.64,1)] group-has-checked:translate-x-4"></span>
                                </span>
                            </label>

                            <x-button type="submit" variant="success" size="lg" :fullWidth="true" wire:target="login">
                                <x-slot:leftIcon>
                                    <x-heroicon-o-arrow-right-on-rectangle class="h-4.5 w-4.5" />
                                </x-slot:leftIcon>
                                Sign in
                            </x-button>
                        </form>

                        <p class="mt-5 flex items-center justify-center gap-1.5 text-center text-[11px] font-medium text-slate-400 dark:text-slate-500">
                            <x-heroicon-o-shield-check class="h-3.5 w-3.5 shrink-0" />
                            Protected by rate limiting &amp; session security
                        </p>
                    </div>
                </div>

                <p class="mt-4 text-center text-[11px] font-medium text-slate-400 dark:text-slate-500">
                    © {{ date('Y') }} {{ config('app.name', 'Mijan') }} · Automated trading workspace
                </p>
            </section>
        </div>
    </main>
</div>
