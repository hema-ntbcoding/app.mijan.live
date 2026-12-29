@php $status = $status ?? []; @endphp

<x-page-container>
    <x-panel-hero
        tone="blue"
        badge="Market Data"
        title="Fyers Integration"
        subtitle="Connect a data-only Fyers account to load NSE, BSE, MCX and currency market data."
    >
        <x-slot:icon>
            <x-heroicon-o-chart-bar-square class="h-5 w-5" />
        </x-slot:icon>
        <x-slot:actions>
            <a href="{{ route('admin.dashboard') }}" wire:navigate.hover class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-arrow-left class="h-4 w-4" />
                Admin Dashboard
            </a>
        </x-slot:actions>
    </x-panel-hero>

    @if (session('fyers_feedback'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
            {{ session('fyers_feedback') }}
        </div>
    @endif

    @if (session('fyers_error'))
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300">
            {{ session('fyers_error') }}
        </div>
    @endif

    @if ($feedback)
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
            {{ $feedback }}
        </div>
    @endif

    @if ($error)
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300">
            {{ $error }}
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-1">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-black text-slate-800 dark:text-white">Connection status</h3>
                    @if (($status['connected'] ?? false) && ! ($status['expired'] ?? false))
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Connected
                        </span>
                    @elseif ($status['connected'] ?? false)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Expired
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span> Not connected
                        </span>
                    @endif
                </div>

                <dl class="mt-4 space-y-2.5 text-xs">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="font-semibold text-slate-400">Credentials</dt>
                        <dd class="font-bold {{ ($status['configured'] ?? false) ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                            {{ ($status['configured'] ?? false) ? 'Configured in .env' : 'Missing in .env' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="font-semibold text-slate-400">App ID</dt>
                        <dd class="font-mono font-bold text-slate-700 dark:text-slate-200">{{ $status['client_id'] ?? '—' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 font-semibold text-slate-400">Redirect URI</dt>
                        <dd class="break-all text-right font-mono text-[10px] font-semibold text-slate-600 dark:text-slate-300">{{ $status['redirect_uri'] ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="font-semibold text-slate-400">Token expires</dt>
                        <dd class="font-bold text-slate-700 dark:text-slate-200">
                            {{ ! empty($status['expires_at']) ? \Carbon\Carbon::parse($status['expires_at'])->format('d M Y H:i') . ' UTC' : '—' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="font-semibold text-slate-400">Connected at</dt>
                        <dd class="font-bold text-slate-700 dark:text-slate-200">
                            {{ ! empty($status['connected_at']) ? \Carbon\Carbon::parse($status['connected_at'])->format('d M Y H:i') . ' UTC' : '—' }}
                        </dd>
                    </div>
                </dl>

                @if (! empty($status['last_error']))
                    <div class="mt-3 rounded-xl bg-rose-50 px-3 py-2 text-[11px] font-semibold text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">
                        <p class="text-[10px] font-black uppercase tracking-wide text-rose-500/90 dark:text-rose-300/80">
                            Last Fyers API error{{ ! empty($status['last_error_at']) ? ' · '.\Carbon\Carbon::parse($status['last_error_at'])->timezone('Asia/Kolkata')->format('d M Y H:i').' IST' : '' }}
                        </p>
                        <p class="mt-1">{{ $status['last_error'] }}</p>
                    </div>
                @endif

                <p class="mt-3 text-[11px] leading-relaxed text-slate-400 dark:text-slate-500">
                    Fyers access tokens expire daily at <strong>6:30 AM IST</strong>. Reconnect using the login link whenever the status shows Expired. App Secret stays only in your server <code>.env</code>.
                </p>

                @if ($status['connected'] ?? false)
                    <button type="button" wire:click="disconnect" wire:confirm="Remove the saved Fyers connection?"
                            class="mt-3 inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border border-rose-200 bg-white px-3 text-xs font-bold text-rose-600 transition hover:bg-rose-50 dark:border-rose-500/30 dark:bg-slate-900 dark:text-rose-300 dark:hover:bg-rose-500/10">
                        Disconnect Fyers
                    </button>
                @endif
            </div>
        </div>

        <div class="space-y-4 lg:col-span-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <h3 class="text-sm font-black text-slate-800 dark:text-white">1. Login &amp; auth code</h3>
                <p class="mt-1 text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                    Login link open karo, Fyers credentials se sign in karo. Redirect ke baad URL me aane wala <code>auth_code</code> ya poora redirect URL niche paste karo. Default redirect page use kar rahe ho to code URL / page se copy kar lo.
                </p>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="generateLogin" wire:loading.attr="disabled"
                            class="inline-flex h-9 cursor-pointer items-center gap-2 rounded-xl bg-emerald-600 px-3.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700 disabled:opacity-60">
                        <x-heroicon-o-arrow-top-right-on-square class="h-4 w-4" />
                        Generate Fyers login link
                    </button>
                </div>

                @if ($loginUrl)
                    <div class="mt-3 space-y-2">
                        <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2 dark:border-slate-700 dark:bg-slate-800/60">
                            <code class="min-w-0 flex-1 break-all text-[10px] font-semibold text-slate-600 dark:text-slate-300">{{ $loginUrl }}</code>
                            <a href="{{ $loginUrl }}" target="_blank" rel="noopener"
                               class="inline-flex h-8 shrink-0 items-center gap-1 rounded-lg bg-blue-600 px-2.5 text-[11px] font-bold text-white transition hover:bg-blue-700">
                                Open
                                <x-heroicon-o-arrow-top-right-on-square class="h-3.5 w-3.5" />
                            </a>
                        </div>
                        <p class="text-[10px] font-medium text-amber-600 dark:text-amber-400">Link 30 minutes me expire hota hai. Expire ho jaye to naya generate kar lena.</p>
                    </div>
                @endif

                <div class="mt-4 space-y-2">
                    <label for="fyers-auth-code" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300">Auth code or redirect URL</label>
                    <textarea id="fyers-auth-code" wire:model="authCode" rows="3" spellcheck="false" autocomplete="off"
                              placeholder="Paste auth_code or https://trade.fyers.in/api-login/redirect-uri/index.html?auth_code=..."
                              class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-[11px] font-semibold text-slate-700 outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200"></textarea>
                    @error('authCode')
                        <p class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                    <button type="button" wire:click="connect" wire:loading.attr="disabled"
                            class="inline-flex h-9 cursor-pointer items-center gap-2 rounded-xl bg-slate-900 px-3.5 text-xs font-bold text-white transition hover:bg-slate-800 disabled:opacity-60 dark:bg-white dark:text-slate-900 dark:hover:bg-slate-100">
                        <x-heroicon-o-link class="h-4 w-4" />
                        Connect Fyers
                    </button>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <h3 class="text-sm font-black text-slate-800 dark:text-white">2. Symbol master sync</h3>
                <p class="mt-1 text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                    Fyers ke public symbol master files se instruments local catalog me import karo. <code>NSE_CM</code> = NSE Equity + Indices. F&amp;O file bahut badi hai, isliye select karke/limit laga kar chalao.
                </p>

                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label for="fyers-segments" class="mb-1 block text-[10px] font-black uppercase tracking-wide text-slate-400">Segments</label>
                        <input id="fyers-segments" type="text" wire:model="segments" placeholder="NSE_CM,BSE_CM,NSE_CD,MCX_COM"
                               class="h-9 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200" />
                    </div>
                    <div>
                        <label for="fyers-limit" class="mb-1 block text-[10px] font-black uppercase tracking-wide text-slate-400">Limit / segment</label>
                        <input id="fyers-limit" type="number" min="0" wire:model="limit"
                               class="h-9 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200" />
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="button" wire:click="syncSymbols" wire:loading.attr="disabled" wire:target="syncSymbols"
                            class="inline-flex h-9 cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                        <x-heroicon-o-arrow-path class="h-4 w-4" wire:loading.class="animate-spin" wire:target="syncSymbols" />
                        Sync symbols
                    </button>
                    <span class="text-[10px] font-medium text-slate-400">Ya CLI: <code>php artisan market:fyers:sync-symbols --segments=NSE_CM</code></span>
                </div>

                @if ($syncSummary)
                    <p class="mt-3 rounded-xl bg-emerald-50 px-3 py-2 text-[11px] font-bold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">{{ $syncSummary }}</p>
                @endif
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <h3 class="text-sm font-black text-slate-800 dark:text-white">3. Historical data &amp; live quotes</h3>
                <p class="mt-1 text-[11px] font-medium leading-relaxed text-slate-500 dark:text-slate-400">
                    Fyers connected + symbols synced hone ke baad historical candles backfill karo aur live poll chalao:
                </p>
                <div class="mt-3 space-y-2 rounded-xl bg-slate-950 p-3 font-mono text-[10px] leading-relaxed text-slate-200 dark:bg-black/50">
                    <div><span class="text-slate-500"># NSE symbol backfill (last 3 days 1m)</span></div>
                    <div>php artisan market:backfill "NSE:SBIN-EQ" --timeframe=1m --from="2026-12-22 00:00"</div>
                    <div class="pt-2"><span class="text-slate-500"># Live candles + bid/ask poll (one cycle)</span></div>
                    <div>php artisan market:collect "NSE:SBIN-EQ" --once</div>
                    <div class="pt-2"><span class="text-slate-500"># Truncated BSE/currency/MCX segments</span></div>
                    <div>php artisan market:fyers:sync-symbols --segments=BSE_CM,NSE_CD,MCX_COM</div>
                </div>
                <p class="mt-2 text-[10px] font-medium leading-relaxed text-slate-400 dark:text-slate-500">
                    Tip: Fyers intraday history max 100 days per request; our provider automatically chunks requests. Custom/higher timeframes local 1m archive se aggregate hote hain.
                </p>
            </div>
        </div>
    </div>
</x-page-container>
