@php
    $inputCls = 'w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-2xs outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/10 dark:border-slate-700 dark:bg-slate-900/60 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-emerald-400';
    $labelCls = 'mb-1.5 flex items-center gap-1 text-[10px] font-bold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400';
    $iconCls = 'pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400 dark:text-slate-500';
    $errorCls = 'mt-1.5 flex items-start gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400';

    $feed = [
        ['tag' => 'BOT', 'name' => 'Momentum Scalper', 'metric' => '+18.4%', 'up' => true],
        ['tag' => 'BOT', 'name' => 'RSI Reversal', 'metric' => '+6.2%', 'up' => true],
        ['tag' => 'STRAT', 'name' => 'EMA Cross 9/21', 'metric' => '+11.7%', 'up' => true],
        ['tag' => 'TEST', 'name' => 'VWAP Breakout', 'metric' => '68% win', 'up' => true],
        ['tag' => 'SCRIPT', 'name' => 'Funding Arb', 'metric' => 'running', 'up' => true],
        ['tag' => 'BOT', 'name' => 'Grid Bot', 'metric' => '-0.8%', 'up' => false],
    ];

    $indicators = ['RSI 14', 'MACD 12·26·9', 'EMA 50/200', 'VWAP', 'BOLL 20·2'];
@endphp

<div class="relative flex min-h-full w-full flex-col overflow-hidden bg-slate-50 dark:bg-slate-950">

    {{-- Backdrop: subtle grid + slow glowing orbs --}}
    <div class="pointer-events-none absolute inset-0" style="background-image: linear-gradient(to right, rgb(100 116 139 / 0.09) 1px, transparent 1px), linear-gradient(to bottom, rgb(100 116 139 / 0.09) 1px, transparent 1px); background-size: 42px 42px; -webkit-mask-image: radial-gradient(ellipse 85% 75% at 50% 42%, black 25%, transparent 80%); mask-image: radial-gradient(ellipse 85% 75% at 50% 42%, black 25%, transparent 80%);"></div>
    <div class="mijan-float-slow pointer-events-none absolute -top-28 -left-28 h-96 w-96 rounded-full bg-emerald-400/25 blur-3xl dark:bg-emerald-500/15"></div>
    <div class="mijan-float-slow mijan-float-delay pointer-events-none absolute -right-24 -bottom-24 h-[26rem] w-[26rem] rounded-full bg-cyan-400/20 blur-3xl dark:bg-cyan-500/10"></div>
    <div class="mijan-float-slow pointer-events-none absolute top-1/3 right-1/3 h-64 w-64 rounded-full bg-violet-400/10 blur-3xl dark:bg-violet-500/10"></div>

    <main class="relative z-10 mx-auto flex w-full max-w-6xl flex-1 items-center px-3 py-6 sm:px-6 sm:py-8 lg:py-10">
        <div class="grid w-full min-w-0 items-center gap-8 lg:grid-cols-[1.08fr_0.92fr] lg:gap-10 xl:gap-14">

            {{-- LEFT — future-of-trading story + algo workspace preview (desktop only) --}}
            <section class="relative hidden min-w-0 flex-col lg:flex">
                <div class="flex items-center gap-3">
                    <x-brand-logo size="h-12 w-12" />
                    <div class="min-w-0">
                        <p class="text-lg font-black tracking-tight text-slate-900 dark:text-white">{{ config('app.name', 'Mijan') }}</p>
                        <p class="text-[10px] font-bold tracking-[0.16em] text-emerald-600 uppercase dark:text-emerald-400">Trading Automation</p>
                    </div>
                </div>

                <h2 class="mt-8 max-w-xl text-4xl leading-[1.08] font-black tracking-tight text-slate-900 dark:text-white xl:text-[2.6rem]">
                    The future of trading is
                    <span class="bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500 bg-clip-text text-transparent">automated.</span>
                </h2>
                <p class="mt-3 max-w-md text-sm leading-relaxed font-medium text-slate-500 dark:text-slate-400">
                    Build bots, code strategies, run backtests and combine indicators — all in one trading workspace.
                </p>

                <div class="relative mt-14 w-full max-w-xl">
                    {{-- Floating chip: backtest complete --}}
                    <div class="mijan-float absolute -top-12 -left-5 z-20 hidden items-center gap-2.5 rounded-2xl border border-slate-200/80 bg-white/90 px-3.5 py-2.5 shadow-xl shadow-slate-900/10 backdrop-blur-xl xl:flex dark:border-slate-700/70 dark:bg-slate-900/90">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-400">
                            <x-heroicon-o-beaker class="h-4 w-4" />
                        </span>
                        <div class="leading-tight">
                            <p class="text-[10px] font-black tracking-wider text-slate-400 uppercase dark:text-slate-500">Backtest complete</p>
                            <p class="text-[11px] font-bold text-slate-800 dark:text-slate-100">1,284 trades · 68.4% win rate</p>
                        </div>
                    </div>

                    {{-- Floating chip: bot deployed --}}
                    <div class="mijan-float mijan-float-delay absolute -right-5 -bottom-8 z-20 hidden items-center gap-2.5 rounded-2xl border border-slate-200/80 bg-white/90 px-3.5 py-2.5 shadow-xl shadow-slate-900/10 backdrop-blur-xl xl:flex dark:border-slate-700/70 dark:bg-slate-900/90">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400">
                            <x-heroicon-o-rocket-launch class="h-4 w-4" />
                        </span>
                        <div class="leading-tight">
                            <p class="text-[10px] font-black tracking-wider text-slate-400 uppercase dark:text-slate-500">Bot deployed</p>
                            <p class="text-[11px] font-bold text-slate-800 dark:text-slate-100">Momentum Scalper · BTC/USDT</p>
                        </div>
                    </div>

                    {{-- Algo workspace preview card --}}
                    <div class="relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white/85 p-4 shadow-2xl shadow-slate-900/10 backdrop-blur-xl sm:p-5 dark:border-slate-800/80 dark:bg-slate-900/80">
                        <div class="mijan-glow pointer-events-none absolute -top-16 right-10 h-40 w-40 rounded-full bg-emerald-400/20 blur-3xl"></div>

                        {{-- Header: strategy + live switch --}}
                        <div class="relative flex items-center justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/25 ring-inset dark:text-emerald-400">
                                    <x-heroicon-o-cpu-chip class="h-4.5 w-4.5" />
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-black tracking-tight text-slate-900 dark:text-white">Momentum Scalper</p>
                                    <p class="truncate text-[10px] font-semibold text-slate-400 dark:text-slate-500">Strategy · BTC/USDT · 5m</p>
                                </div>
                            </div>
                            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[9px] font-black tracking-[0.12em] text-emerald-700 uppercase dark:border-emerald-500/25 dark:bg-emerald-500/10 dark:text-emerald-300">
                                <span class="mijan-pulse-dot h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                Live
                            </span>
                        </div>

                        {{-- KPI tiles --}}
                        <div class="relative mt-4 grid grid-cols-4 gap-2">
                            <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-2.5 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                                <p class="text-[9px] font-bold tracking-wider text-slate-400 uppercase dark:text-slate-500">Net return</p>
                                <p class="mt-0.5 font-mono text-[13px] font-black text-emerald-600 dark:text-emerald-400">+184.2%</p>
                            </div>
                            <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-2.5 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                                <p class="text-[9px] font-bold tracking-wider text-slate-400 uppercase dark:text-slate-500">Win rate</p>
                                <p class="mt-0.5 font-mono text-[13px] font-black text-slate-800 dark:text-slate-100">68.4%</p>
                            </div>
                            <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-2.5 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                                <p class="text-[9px] font-bold tracking-wider text-slate-400 uppercase dark:text-slate-500">Max DD</p>
                                <p class="mt-0.5 font-mono text-[13px] font-black text-rose-600 dark:text-rose-400">−6.8%</p>
                            </div>
                            <div class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-2.5 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                                <p class="text-[9px] font-bold tracking-wider text-slate-400 uppercase dark:text-slate-500">Sharpe</p>
                                <p class="mt-0.5 font-mono text-[13px] font-black text-slate-800 dark:text-slate-100">2.41</p>
                            </div>
                        </div>

                        {{-- Backtest equity curve --}}
                        <div class="relative mt-3 overflow-hidden rounded-2xl border border-slate-200/70 bg-slate-50/70 px-2 pt-4 pb-1 dark:border-slate-800/70 dark:bg-slate-950/50">
                            <span class="absolute top-2 left-2.5 rounded-md bg-white/80 px-1.5 py-0.5 font-mono text-[9px] font-bold text-slate-500 ring-1 ring-slate-200/70 dark:bg-slate-900/80 dark:text-slate-400 dark:ring-slate-700/70">backtest · 180d</span>
                            <span class="absolute top-2 right-2.5 font-mono text-[10px] font-black text-emerald-600 dark:text-emerald-400">+184.2%</span>

                            <svg viewBox="0 0 340 150" class="h-auto w-full" preserveAspectRatio="none" aria-hidden="true">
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
                                    <line x1="0" y1="34" x2="340" y2="34" />
                                    <line x1="0" y1="68" x2="340" y2="68" />
                                    <line x1="0" y1="102" x2="340" y2="102" />
                                    <line x1="0" y1="136" x2="340" y2="136" />
                                </g>

                                {{-- area under equity curve --}}
                                <path d="M 14 132 C 40 128 48 120 64 121 S 90 104 106 107 S 132 90 150 93 S 176 76 192 80 S 220 58 238 63 S 266 42 284 34 S 312 26 326 14 L 326 144 L 14 144 Z" fill="url(#mijan-login-area)" />

                                {{-- trade markers (bot entries) --}}
                                <g>
                                    <circle cx="64" cy="116" r="3.2" fill="#10b981" />
                                    <circle cx="106" cy="101" r="3.2" fill="#10b981" />
                                    <circle cx="150" cy="87" r="3.2" fill="#10b981" />
                                    <circle cx="192" cy="74" r="3.2" fill="#f43f5e" />
                                    <circle cx="238" cy="56" r="3.2" fill="#10b981" />
                                    <circle cx="284" cy="28" r="3.2" fill="#10b981" />
                                </g>

                                {{-- animated equity curve --}}
                                <path class="mijan-dash" pathLength="100" d="M 14 132 C 40 128 48 120 64 121 S 90 104 106 107 S 132 90 150 93 S 176 76 192 80 S 220 58 238 63 S 266 42 284 34 S 312 26 326 14" fill="none" stroke="url(#mijan-login-line)" stroke-width="2.4" stroke-linecap="round" />
                            </svg>
                        </div>

                        {{-- Indicator chips --}}
                        <div class="relative mt-3 flex flex-wrap items-center gap-1.5">
                            @foreach ($indicators as $ind)
                                <span class="rounded-lg border border-slate-200/80 bg-slate-50/80 px-2 py-0.5 font-mono text-[9px] font-bold text-slate-500 dark:border-slate-800 dark:bg-slate-950/40 dark:text-slate-400">{{ $ind }}</span>
                            @endforeach
                        </div>

                        {{-- Strategy script peek --}}
                        <div class="relative mt-3 overflow-hidden rounded-xl border border-slate-200/80 bg-slate-900 px-3 py-2.5 font-mono text-[10px] leading-relaxed text-slate-300 dark:border-slate-700/70 dark:bg-slate-950/80">
                            <span class="text-sky-400">bot</span>.<span class="text-emerald-400">when</span>(<span class="text-amber-300">rsi</span>(<span class="text-violet-300">14</span>) &lt; <span class="text-violet-300">30</span> &amp;&amp; <span class="text-amber-300">ema</span>(<span class="text-violet-300">9</span>) &gt; <span class="text-amber-300">ema</span>(<span class="text-violet-300">21</span>))<br />
                            &nbsp;&nbsp;.<span class="text-emerald-400">buy</span>({ qty: <span class="text-violet-300">0.25</span>, sl: <span class="text-violet-300">-1.5%</span>, tp: <span class="text-violet-300">+3.0%</span> })
                        </div>

                        {{-- Live feed marquee --}}
                        <div class="relative mt-3 overflow-hidden" style="-webkit-mask-image: linear-gradient(to right, transparent, black 8%, black 92%, transparent); mask-image: linear-gradient(to right, transparent, black 8%, black 92%, transparent);">
                            <div class="mijan-ticker-track flex items-center gap-5 pr-5">
                                @for ($pass = 0; $pass < 2; $pass++)
                                    @foreach ($feed as $item)
                                        <span class="inline-flex shrink-0 items-center gap-1.5 text-[10px] font-bold">
                                            <span class="rounded bg-slate-200/80 px-1 font-mono text-[8px] tracking-wider text-slate-500 uppercase dark:bg-slate-700/70 dark:text-slate-300">{{ $item['tag'] }}</span>
                                            <span class="text-slate-500 dark:text-slate-400">{{ $item['name'] }}</span>
                                            <span class="font-mono {{ $item['up'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">{{ $item['metric'] }}</span>
                                        </span>
                                    @endforeach
                                @endfor
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- RIGHT — login card --}}
            <section class="relative mx-auto w-full min-w-0 max-w-md">
                <div class="relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white/90 shadow-2xl shadow-slate-900/10 backdrop-blur-xl dark:border-slate-800/80 dark:bg-slate-900/85">
                    <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-emerald-500/70 to-transparent"></div>

                    {{-- Theme toggle — inside the form area --}}
                    <div class="absolute top-3 right-3 z-10 sm:top-4 sm:right-4">
                        <x-theme-toggle size="sm" />
                    </div>

                    <div class="px-4 pt-5 sm:px-8 sm:pt-8">
                        <div class="flex min-w-0 items-center gap-2.5 pr-12 lg:hidden">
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

                            <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                                <input type="checkbox" wire:model="remember" class="h-4 w-4 shrink-0 cursor-pointer rounded border-slate-300 accent-emerald-600 dark:border-slate-600" />
                                Keep me signed in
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
