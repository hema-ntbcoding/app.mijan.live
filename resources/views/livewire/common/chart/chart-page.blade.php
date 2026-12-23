@php
    $symbols = $chartConfig['symbols'] ?? [];
    $datasets = $chartConfig['datasets'] ?? [];
    $timeframes = $chartConfig['timeframes'] ?? [];
    $defaultInstrument = $chartConfig['default_instrument'] ?? null;
@endphp

<x-page-container padding="none" spacing="none" class="h-full min-h-0">
    <div class="flex h-full min-h-[480px] w-full flex-col p-2 sm:p-3">
        <div data-chart-workspace
             data-chart-config="{{ json_encode($chartConfig) }}"
             class="chart-workspace relative flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">

            {{-- Toolbar: instrument picker · timeframes · custom TF · fullscreen --}}
            <div class="flex flex-wrap items-center gap-2 border-b border-slate-200/80 px-2.5 py-2 sm:px-3 dark:border-slate-800">
                <select data-chart-instrument aria-label="Chart instrument"
                        class="h-8 w-full min-w-0 cursor-pointer rounded-lg border border-slate-200 bg-slate-50 px-2 text-xs font-bold text-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 sm:w-auto sm:max-w-[240px] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    @if (count($symbols))
                        <optgroup label="Live market data">
                            @foreach ($symbols as $symbol)
                                <option value="{{ $symbol['key'] }}" @selected($symbol['key'] === $defaultInstrument)>{{ $symbol['code'] }} — {{ $symbol['source_name'] }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                    @if (count($datasets))
                        <optgroup label="Custom datasets">
                            @foreach ($datasets as $dataset)
                                <option value="{{ $dataset['key'] }}" @selected($dataset['key'] === $defaultInstrument)>{{ $dataset['code'] }} — {{ $dataset['name'] }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>

                <div class="hide-scrollbar flex min-w-0 flex-1 items-center gap-1 overflow-x-auto py-0.5">
                    @foreach ($timeframes as $tf)
                        <button type="button" data-chart-timeframe="{{ $tf }}"
                                class="shrink-0 cursor-pointer rounded-lg px-2 py-1 text-[11px] font-bold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">{{ $tf }}</button>
                    @endforeach
                </div>

                <div class="flex items-center gap-1">
                    <input data-chart-custom-timeframe type="text" inputmode="text" maxlength="8" placeholder="7m · 90m · 3D" aria-label="Custom timeframe"
                           class="h-8 w-24 rounded-lg border border-slate-200 bg-slate-50 px-2 text-[11px] font-bold text-slate-700 outline-none placeholder:font-medium placeholder:text-slate-400 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100" />
                    <button type="button" data-chart-apply-custom
                            class="h-8 shrink-0 cursor-pointer rounded-lg bg-emerald-600 px-2.5 text-[11px] font-bold text-white transition hover:bg-emerald-700">Apply</button>
                </div>

                <button type="button" data-chart-fullscreen aria-label="Toggle fullscreen" title="Toggle fullscreen"
                        class="ml-auto flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <span data-chart-fs-expand class="flex items-center"><x-heroicon-o-arrows-pointing-out class="h-4 w-4" /></span>
                    <span data-chart-fs-collapse class="hidden items-center"><x-heroicon-o-arrows-pointing-in class="h-4 w-4" /></span>
                </button>
            </div>

            {{-- Quote strip --}}
            <div class="flex min-h-7 flex-wrap items-center gap-x-2 gap-y-0.5 border-b border-slate-200/70 bg-slate-50/60 px-2.5 py-1 text-[11px] font-semibold text-slate-500 sm:px-3 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-400">
                <span data-chart-quote-content>Loading market data…</span>
                <span data-chart-countdown class="ml-auto hidden shrink-0 items-center gap-1 rounded-md bg-slate-200/70 px-1.5 py-0.5 text-[10px] font-black tracking-wide text-slate-600 uppercase tabular-nums dark:bg-slate-700/60 dark:text-slate-200"></span>
            </div>

            {{-- Chart canvas --}}
            <div class="relative min-h-0 flex-1">
                <div data-chart-canvas class="absolute inset-0"></div>

                {{-- Crosshair OHLC legend --}}
                <div data-chart-legend class="pointer-events-none absolute top-2 left-2 z-10 flex max-w-[calc(100%-1rem)] flex-wrap items-center gap-x-2.5 gap-y-0.5 rounded-lg bg-white/85 px-2.5 py-1.5 text-[11px] font-semibold text-slate-500 shadow-sm ring-1 ring-slate-200/80 backdrop-blur-sm dark:bg-slate-900/85 dark:text-slate-400 dark:ring-slate-700/80">
                    <span>—</span>
                </div>

                <div data-chart-loading class="pointer-events-none absolute inset-0 z-10 hidden items-center justify-center bg-white/50 backdrop-blur-[1px] dark:bg-slate-900/50">
                    <span class="mijan-pulse-dot h-2.5 w-2.5 rounded-full bg-emerald-500"></span>
                </div>

                <div data-chart-error class="absolute inset-x-3 top-3 z-20 hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-bold text-rose-700 shadow-sm dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"></div>
            </div>
        </div>
    </div>
</x-page-container>
