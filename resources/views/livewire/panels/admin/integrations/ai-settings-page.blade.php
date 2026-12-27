@php $status = $status ?? []; @endphp

<x-page-container>
    <x-panel-hero
        tone="violet"
        badge="Mijan AI"
        title="AI Settings"
        subtitle="Connect Mijan AI's server-side model gateway. Keys stay encrypted on the server and are never exposed to traders."
    >
        <x-slot:icon>
            <x-heroicon-o-sparkles class="h-5 w-5" />
        </x-slot:icon>
        <x-slot:actions>
            <a href="{{ route('admin.dashboard') }}" wire:navigate.hover class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white ring-1 ring-white/25 transition ring-inset hover:bg-white/25">
                <x-heroicon-o-arrow-left class="h-4 w-4" />
                Admin Dashboard
            </a>
        </x-slot:actions>
    </x-panel-hero>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-1">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-black text-slate-800 dark:text-white">Gateway status</h3>
                    @if (! ($status['enabled'] ?? true))
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Disabled
                        </span>
                    @elseif ($status['configured'] ?? false)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Ready
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span> Not configured
                        </span>
                    @endif
                </div>

                <dl class="mt-4 space-y-2.5 text-xs">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="font-semibold text-slate-400">Provider</dt>
                        <dd class="font-bold text-slate-700 dark:text-slate-200">DeepSeek</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 font-semibold text-slate-400">API key</dt>
                        <dd class="text-right">
                            @if ($status['has_key'] ?? false)
                                <span class="block font-mono text-[11px] font-bold text-slate-700 dark:text-slate-200">{{ $status['masked_key'] }}</span>
                                <span class="mt-0.5 block text-[10px] font-semibold text-emerald-600 dark:text-emerald-400">
                                    {{ ($status['key_source'] ?? 'none') === 'database' ? 'Saved · encrypted in DB' : 'From .env fallback' }}
                                </span>
                            @else
                                <span class="font-bold text-rose-600 dark:text-rose-400">Missing</span>
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 font-semibold text-slate-400">Model ID</dt>
                        <dd class="break-all text-right font-mono text-[11px] font-bold text-slate-700 dark:text-slate-200">{{ $status['model'] ?? '—' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 font-semibold text-slate-400">Base URL</dt>
                        <dd class="break-all text-right font-mono text-[10px] font-semibold text-slate-600 dark:text-slate-300">{{ $status['base_url'] ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="font-semibold text-slate-400">Thinking mode</dt>
                        <dd class="font-bold text-slate-700 dark:text-slate-200">{{ ($status['thinking'] ?? false) ? 'Enabled' : 'Off (fast replies)' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="shrink-0 font-semibold text-slate-400">Last test</dt>
                        <dd class="text-right font-bold text-slate-700 dark:text-slate-200">
                            @if (! empty($status['last_tested_at']))
                                {{ $status['last_tested_at']->timezone(config('app.timezone'))->format('d M Y H:i') }}
                                <span class="mt-0.5 block text-[10px] font-black uppercase {{ ($status['last_test_status'] ?? '') === 'connected' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                    {{ ($status['last_test_status'] ?? '') === 'connected' ? 'Connected' : 'Failed' }}
                                </span>
                            @else
                                <span class="font-semibold text-slate-400">Never tested</span>
                            @endif
                        </dd>
                    </div>
                </dl>

                @if (! empty($status['last_error']))
                    <p class="mt-3 rounded-xl bg-rose-50 px-3 py-2 text-[11px] font-semibold text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">
                        {{ $status['last_error'] }}
                    </p>
                @endif

                <p class="mt-3 rounded-xl bg-slate-50 px-3 py-2 text-[11px] leading-relaxed text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                    Key encrypted DB me save hoti hai aur sirf server-side DeepSeek request me use hoti hai. Traders ke browser/JS me kabhi nahi jaati — unhe sirf <strong class="font-bold text-slate-700 dark:text-slate-200">Mijan AI</strong> dikhta hai.
                </p>
            </div>
        </div>

        <div class="space-y-4 lg:col-span-2">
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

            @if ($testFeedback)
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                    {{ $testFeedback }}
                </div>
            @endif

            @if ($testError)
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300">
                    {{ $testError }}
                </div>
            @endif

            <form wire:submit="save" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-black text-slate-800 dark:text-white">DeepSeek API connection</h3>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-violet-50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">
                        <x-heroicon-o-cpu-chip class="h-3.5 w-3.5" />
                        Server-side gateway
                    </span>
                </div>

                <div class="mt-4 space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="ai-api-key" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300">DeepSeek API key</label>
                        @if ($status['has_key'] ?? false)
                            <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">Saved: {{ $status['masked_key'] }}</span>
                        @endif
                    </div>
                    <div class="relative" x-data="{ showKey: false }">
                        <input id="ai-api-key" type="password" wire:model="apiKey" x-bind:type="showKey ? 'text' : 'password'"
                               placeholder="{{ ($status['has_key'] ?? false) ? 'Blank chhodo to saved key unchanged rahegi' : 'sk-...' }}"
                               autocomplete="new-password" spellcheck="false"
                               class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pr-16 pl-3 font-mono text-xs font-semibold text-slate-700 outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200" />
                        <button type="button" @click="showKey = !showKey"
                                class="absolute top-1/2 right-2 inline-flex h-7 -translate-y-1/2 cursor-pointer items-center gap-1 rounded-lg px-2 text-[10px] font-black uppercase tracking-wide text-slate-500 transition hover:bg-slate-200/70 hover:text-slate-800 dark:text-slate-400 dark:hover:bg-slate-700 dark:hover:text-slate-100"
                                x-text="showKey ? 'Hide' : 'Show'">Show</button>
                    </div>
                    @error('apiKey')
                        <p class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                    <p class="text-[10px] font-medium leading-relaxed text-slate-400 dark:text-slate-500">
                        Key encrypted DB me save hoti hai (APP_KEY se). Blank chhodne par pehle wali saved key hi rahegi. <code>DEEPSEEK_API_KEY</code> in <code>.env</code> fallback ke roop me bhi use ho sakti hai.
                    </p>
                </div>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="ai-model" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300">Model ID</label>
                        <input id="ai-model" type="text" wire:model="model" list="ai-model-options" spellcheck="false" autocomplete="off"
                               placeholder="deepseek-flash"
                               class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 font-mono text-xs font-semibold text-slate-700 outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200" />
                        <datalist id="ai-model-options">
                            @foreach ($suggestedModels as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </datalist>
                        @error('model')
                            <p class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                        <div class="flex flex-wrap gap-1.5 pt-0.5">
                            @foreach ($suggestedModels as $id => $label)
                                <button type="button" wire:click="$set('model', '{{ $id }}')"
                                        class="inline-flex cursor-pointer items-center rounded-lg border px-2 py-1 font-mono text-[10px] font-bold transition {{ $model === $id ? 'border-violet-300 bg-violet-50 text-violet-700 dark:border-violet-500/40 dark:bg-violet-500/15 dark:text-violet-300' : 'border-slate-200 bg-white text-slate-500 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 dark:hover:bg-slate-800' }}">
                                    {{ $id }}
                                </button>
                            @endforeach
                        </div>
                        <p class="text-[10px] font-medium leading-relaxed text-slate-400 dark:text-slate-500">
                            DeepSeek V4.1 Flash ka API model ID <code>deepseek-flash</code> hai (vision + tool calling supported).
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="ai-base-url" class="block text-[11px] font-bold text-slate-600 dark:text-slate-300">Base URL</label>
                        <input id="ai-base-url" type="url" wire:model="baseUrl" spellcheck="false" autocomplete="off"
                               placeholder="https://api.deepseek.com"
                               class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 font-mono text-xs font-semibold text-slate-700 outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200" />
                        @error('baseUrl')
                            <p class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                        <p class="text-[10px] font-medium leading-relaxed text-slate-400 dark:text-slate-500">
                            Default: <code>https://api.deepseek.com</code> (OpenAI-compatible endpoints). Sirf HTTPS allowed hai.
                        </p>
                    </div>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800/40 dark:hover:bg-slate-800/70">
                        <input type="checkbox" wire:model="thinkingEnabled" class="mt-0.5 h-4 w-4 cursor-pointer rounded border-slate-300 text-violet-600 accent-violet-600 focus:ring-violet-500" />
                        <span>
                            <span class="block text-xs font-black text-slate-700 dark:text-slate-200">Deep thinking mode</span>
                            <span class="mt-0.5 block text-[10px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">Slower but deeper multi-step analysis. Simple chart questions ke liye off rakho.</span>
                        </span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800/40 dark:hover:bg-slate-800/70">
                        <input type="checkbox" wire:model="isEnabled" class="mt-0.5 h-4 w-4 cursor-pointer rounded border-slate-300 text-violet-600 accent-violet-600 focus:ring-violet-500" />
                        <span>
                            <span class="block text-xs font-black text-slate-700 dark:text-slate-200">Mijan AI enabled</span>
                            <span class="mt-0.5 block text-[10px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">Off karne par traders ke chat requests turant block ho jayenge.</span>
                        </span>
                    </label>
                </div>

                @php
                    $pricingModels = $status['pricing']['models'] ?? [];
                @endphp

                <div class="mt-4 rounded-2xl border border-violet-200/70 bg-violet-50/40 p-3.5 dark:border-violet-500/20 dark:bg-violet-500/[0.06]" data-ai-pricing-settings>
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-black text-slate-800 dark:text-white">Model pricing (DeepSeek — peak / off-peak)</h4>
                            <p class="mt-0.5 max-w-2xl text-[10px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">
                                Rates per 1,000,000 tokens. <strong class="font-black text-slate-700 dark:text-slate-300">Peak hours:</strong> 01:00–04:00 and 06:00–10:00 UTC, Monday–Friday (excluding Chinese public holidays). Baaki sab — weekends aur holidays — <strong class="font-black text-slate-700 dark:text-slate-300">Off-Peak</strong>.
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1 rounded-full border border-violet-200 bg-white px-2 py-0.5 text-[9px] font-black uppercase tracking-wide text-violet-700 dark:border-violet-500/20 dark:bg-slate-900/60 dark:text-violet-300">
                            Per 1M tokens
                        </span>
                    </div>

                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        <div class="w-24 space-y-1.5">
                            <label for="ai-pricing-currency" class="block text-[10px] font-black uppercase tracking-wider text-slate-500 dark:text-slate-400">Currency</label>
                            <input id="ai-pricing-currency" type="text" wire:model="currency" maxlength="3" spellcheck="false" autocomplete="off"
                                   placeholder="USD"
                                   class="h-9 w-full rounded-xl border border-slate-200 bg-white px-3 font-mono text-xs font-bold uppercase text-slate-700 outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200" />
                            @error('currency')
                                <p class="text-[10px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <p class="pb-2 text-[10px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">
                            Formula: <span class="font-mono font-bold text-slate-700 dark:text-slate-200">(cache hit ÷ 1M × hit rate) + (cache miss ÷ 1M × miss rate) + (output ÷ 1M × output rate)</span>
                        </p>
                    </div>

                    <div class="mt-3 space-y-3">
                        @foreach ($pricingModels as $modelKey => $modelMeta)
                            <div class="rounded-2xl border border-violet-200/70 bg-white/80 p-3 dark:border-violet-500/20 dark:bg-slate-900/50" data-ai-pricing-model="{{ $modelKey }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="text-[11px] font-black text-slate-800 dark:text-white">{{ $modelMeta['label'] ?? $modelKey }}</p>
                                        <p class="font-mono text-[9px] font-bold text-slate-400 dark:text-slate-500">{{ $modelKey }}</p>
                                    </div>
                                    @if (!empty($modelMeta['aliases']) && count($modelMeta['aliases']) > 1)
                                        <span class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 font-mono text-[8px] font-bold text-slate-400 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-500">legacy aliases billed at this model</span>
                                    @endif
                                </div>

                                <div class="mt-2.5 grid gap-2.5 lg:grid-cols-2">
                                    @foreach (['off_peak' => 'Off-Peak', 'peak' => 'Peak'] as $tier => $tierLabel)
                                        <div class="rounded-xl border {{ $tier === 'peak' ? 'border-rose-200/80 bg-rose-50/40 dark:border-rose-500/20 dark:bg-rose-500/[0.05]' : 'border-emerald-200/80 bg-emerald-50/40 dark:border-emerald-500/20 dark:bg-emerald-500/[0.05]' }} p-2.5" data-ai-pricing-tier="{{ $tier }}">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-[10px] font-black uppercase tracking-wider {{ $tier === 'peak' ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ $tierLabel }}</span>
                                                <span class="font-mono text-[9px] font-bold text-slate-400 dark:text-slate-500">{{ $tier === 'peak' ? '2× rate' : 'base rate' }}</span>
                                            </div>
                                            <div class="mt-2 grid grid-cols-3 gap-2">
                                                @foreach ([
                                                    'input_cache_hit_rate' => ['label' => 'Cache hit', 'hint' => 'cached input'],
                                                    'input_cache_miss_rate' => ['label' => 'Cache miss', 'hint' => 'uncached input'],
                                                    'output_rate' => ['label' => 'Output', 'hint' => 'completion'],
                                                ] as $field => $fieldMeta)
                                                    @php
                                                        $inputId = 'ai-price-'.$modelKey.'-'.$tier.'-'.$field;
                                                        $errorKey = 'pricingRates.'.$modelKey.'.'.$tier.'.'.$field;
                                                    @endphp
                                                    <div class="space-y-1">
                                                        <label for="{{ $inputId }}" class="block text-[9px] font-black text-slate-600 dark:text-slate-300">{{ $fieldMeta['label'] }}</label>
                                                        <input id="{{ $inputId }}" type="number" step="any" min="0"
                                                               wire:model="pricingRates.{{ $modelKey }}.{{ $tier }}.{{ $field }}"
                                                               data-ai-price-input="{{ $modelKey }}.{{ $tier }}.{{ $field }}"
                                                               aria-label="{{ ($modelMeta['label'] ?? $modelKey).' '.$tierLabel.' '.$fieldMeta['label'].' rate per 1M tokens' }}"
                                                               class="h-8 w-full rounded-lg border border-slate-200 bg-white px-2 font-mono text-[11px] font-bold text-slate-700 outline-none transition focus:border-violet-500 focus:ring-2 focus:ring-violet-500/20 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200" />
                                                        @error($errorKey)
                                                            <p class="text-[9px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                                        @enderror
                                                        <p class="text-[8px] font-medium text-slate-400 dark:text-slate-500">{{ $fieldMeta['hint'] }}</p>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <p class="mt-2.5 text-[10px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">
                        Naye rates sirf aage ke API calls par apply honge. Purani history ko in rates se recalculate karne ke liye server par <code class="rounded bg-slate-100 px-1 py-0.5 font-mono text-[9px] font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-300">php artisan ai:usage:backfill</code> run karo.
                    </p>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <button type="submit" wire:loading.attr="disabled" wire:target="save"
                            class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-xl bg-violet-600 px-4 text-xs font-bold text-white shadow-sm transition hover:bg-violet-700 disabled:opacity-60">
                        <x-heroicon-o-check-circle class="h-4 w-4" />
                        <span wire:loading.remove wire:target="save">Save settings</span>
                        <span wire:loading wire:target="save">Saving…</span>
                    </button>

                    <button type="button" wire:click="testConnection" wire:loading.attr="disabled" wire:target="testConnection"
                            class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-bold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                        <x-heroicon-o-arrow-path class="h-4 w-4" wire:loading.class="animate-spin" wire:target="testConnection" />
                        <span wire:loading.remove wire:target="testConnection">Test connection</span>
                        <span wire:loading wire:target="testConnection">Testing…</span>
                    </button>

                    @if ($status['has_key'] ?? false)
                        <button type="button" wire:click="removeKey" wire:confirm="Saved DeepSeek API key remove karni hai?"
                                wire:loading.attr="disabled" wire:target="removeKey"
                                class="ml-auto inline-flex h-10 cursor-pointer items-center gap-1.5 rounded-xl border border-rose-200 bg-white px-3 text-xs font-bold text-rose-600 transition hover:bg-rose-50 disabled:opacity-60 dark:border-rose-500/30 dark:bg-slate-900 dark:text-rose-300 dark:hover:bg-rose-500/10">
                            <x-heroicon-o-trash class="h-4 w-4" />
                            Remove saved key
                        </button>
                    @endif
                </div>
            </form>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <h3 class="text-sm font-black text-slate-800 dark:text-white">Kaise kaam karta hai</h3>
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50">
                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-violet-100 text-[11px] font-black text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">1</span>
                        <p class="mt-2 text-xs font-black text-slate-700 dark:text-slate-200">Admin key save karta hai</p>
                        <p class="mt-1 text-[10px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">Key encrypted DB me jaati hai. Browser, JS ya trader ko kabhi expose nahi hoti.</p>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50">
                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-violet-100 text-[11px] font-black text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">2</span>
                        <p class="mt-2 text-xs font-black text-slate-700 dark:text-slate-200">Trader prompt bhejta hai</p>
                        <p class="mt-1 text-[10px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">Server chart snapshot (symbol, timeframe, candles, drawings) + reference images ko DeepSeek ko bhejta hai.</p>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50">
                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-lg bg-violet-100 text-[11px] font-black text-violet-700 dark:bg-violet-500/15 dark:text-violet-300">3</span>
                        <p class="mt-2 text-xs font-black text-slate-700 dark:text-slate-200">Reply stream hota hai</p>
                        <p class="mt-1 text-[10px] leading-relaxed font-medium text-slate-500 dark:text-slate-400">Jawab token-by-token Mijan AI prompt box me aata hai aur conversation history DB me save hoti hai.</p>
                    </div>
                </div>
                <p class="mt-3 text-[10px] font-medium leading-relaxed text-slate-400 dark:text-slate-500">
                    Provider/model sirf yahi se control hota hai — traders ke prompt box me koi model picker nahi hai. Baad me naya provider add karna ho to gateway layer me plug karna easy rahega.
                </p>
            </div>
        </div>
    </div>
</x-page-container>
