@php
    $symbols = $chartConfig['symbols'] ?? [];
    $datasets = $chartConfig['datasets'] ?? [];
    $timeframes = $chartConfig['timeframes'] ?? [];
    $defaultTimeframe = $chartConfig['default_timeframe'] ?? '1m';
    $tfPresetGroups = [
        'Seconds' => ['1s', '2s', '3s', '4s', '5s', '10s', '12s', '15s', '20s', '30s', '45s'],
        'Minutes' => ['1m', '2m', '3m', '4m', '5m', '10m', '12m', '15m', '20m', '30m', '45m'],
        'Hours' => ['1h', '2h', '3h', '4h', '6h', '8h', '12h'],
        'Days' => ['1D', '2D', '3D'],
        'Weeks' => ['1W', '2W'],
    ];
    $tfDisplayUnits = [
        's' => ['Second', 'Seconds'],
        'm' => ['Minute', 'Minutes'],
        'h' => ['Hour', 'Hours'],
        'd' => ['Day', 'Days'],
        'w' => ['Week', 'Weeks'],
        'M' => ['Month', 'Months'],
        'Y' => ['Year', 'Years'],
    ];
    $tfDisplayLabel = static function (string $token) use ($tfDisplayUnits): string {
        if (! preg_match('/^(\d+)([smMhHdDwWyY])$/', trim($token), $matches)) {
            return $token;
        }

        $unit = $matches[2] === 'M' ? 'M' : strtolower($matches[2]);
        if ($unit === 'y') {
            $unit = 'Y';
        }

        $labels = $tfDisplayUnits[$unit] ?? null;
        if (! $labels) {
            return $token;
        }

        $amount = (int) $matches[1];

        return $amount.' '.($amount === 1 ? $labels[0] : $labels[1]);
    };
    $defaultTimeframeLabel = $tfDisplayLabel((string) $defaultTimeframe);
    $candleTypesConfig = $chartConfig['candle_types'] ?? [];
    $tickPresets = array_values(array_map('intval', (array) ($candleTypesConfig['ticks']['presets'] ?? [5, 10, 25, 50, 100, 250, 500, 1000, 2000])));
    $rangeMultipliers = array_values(array_map('floatval', (array) ($candleTypesConfig['range']['presets'] ?? [0.5, 1, 2, 5, 10])));
    $defaultInstrument = $chartConfig['default_instrument'] ?? null;
    $tfCustomUnits = [
        's' => 'Seconds',
        'm' => 'Minutes',
        'h' => 'Hours',
        'd' => 'Days',
        'w' => 'Weeks',
        'M' => 'Months',
        'Y' => 'Years',
    ];

    $instrumentIndex = [];
    foreach (array_merge($symbols, $datasets) as $entry) {
        $instrumentIndex[$entry['key']] = $entry;
    }
    $defaultMeta = $instrumentIndex[$defaultInstrument] ?? null;
    $defaultInstrumentLabel = $defaultMeta['code'] ?? 'Select instrument';
@endphp

<x-page-container padding="none" spacing="none" class="h-full min-h-0">
    <div class="chart-page-pad flex h-full min-h-[220px] w-full flex-col p-1 sm:p-1.5">
        <div data-chart-workspace
             data-chart-config="{{ json_encode($chartConfig) }}"
             class="chart-workspace relative flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">

            {{-- Toolbar: Instrument + Timeframe always stay left; a flexible spacer keeps all other controls/icons right-aligned (space-between) while the indicator strip wraps below only when both cannot fit --}}
            <div data-chart-toolbar class="chart-toolbar flex flex-wrap items-center gap-x-1 gap-y-1.5 border-b border-slate-200/80 px-1.5 py-1.5 sm:px-2 dark:border-slate-800">
                <button type="button" data-chart-toolbar-prev aria-label="Previous toolbar item" title="Previous"
                        class="hidden h-7 w-6 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 6l-6 6 6 6" /></svg>
                </button>

                <div data-chart-toolbar-scroll class="chart-toolbar-main chart-toolbar-scroll relative flex min-w-0 flex-nowrap items-center gap-1.5 overflow-x-auto">
                {{-- Instrument button: only the selected symbol + search icon → opens the x-popup drawer below --}}
                <div data-chart-instrument-picker data-chart-toolbar-item class="min-w-0 shrink-0">
                    <button type="button" data-chart-instrument-trigger aria-haspopup="dialog" aria-expanded="false" aria-label="Chart instrument: {{ $defaultInstrumentLabel }}" title="Instrument: {{ $defaultInstrumentLabel }} — click to change"
                            class="chart-instrument-trigger flex h-7 w-auto max-w-[160px] cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2 text-left text-[11px] leading-none font-bold whitespace-nowrap text-slate-700 outline-none transition hover:bg-slate-100 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700">
                        <span data-chart-instrument-label class="min-w-0 truncate">{{ $defaultInstrumentLabel }}</span>
                        <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 dark:text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20.5 20.5l-3.6-3.6" /></svg>
                    </button>
                </div>

                {{-- Timeframe button (like the OHLC button) → opens the x-popup drawer below --}}
                <div data-chart-timeframe-picker data-chart-toolbar-item class="relative shrink-0">
                    <button type="button" data-chart-timeframe-trigger aria-haspopup="dialog" aria-expanded="false" aria-label="Chart timeframe" title="Timeframe"
                            class="chart-tf-trigger flex h-7 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2 text-[11px] leading-none font-bold whitespace-nowrap text-slate-700 outline-none transition hover:bg-slate-100 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700">
                        <span data-chart-timeframe-label class="chart-tf-label-full">{{ $defaultTimeframeLabel }}</span>
                        <span data-chart-timeframe-short class="chart-tf-label-short">{{ $defaultTimeframe }}</span>
                        <svg class="h-3 w-3 shrink-0 text-slate-400 dark:text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
                    </button>
                </div>

                <button type="button" data-chart-fast-entry-toggle data-chart-toolbar-item aria-controls="chart-fast-entry-deck" aria-pressed="false" aria-label="Show Fast Entry deck" title="Show Fast Entry deck"
                        class="chart-toolbar-icon-btn chart-fast-entry-toggle">
                    <span class="chart-fast-entry-toggle__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M13.4 2.2 4.8 13.1c-.3.4 0 .9.5.9h5.1l-1 7.1c-.1.7.8 1 1.2.5l8.6-10.9c.3-.4 0-.9-.5-.9h-5.1l1-7.1c.1-.7-.8-1-1.2-.5Z" /></svg>
                    </span>
                    <span class="chart-btn-label">Fast Entry</span>
                    <span class="chart-fast-entry-toggle__dot" aria-hidden="true"></span>
                </button>

                <div data-chart-toolbar-spacer class="chart-toolbar-spacer" aria-hidden="true"></div>

                <div data-chart-toolbar-desktop-actions class="chart-toolbar-desktop-actions flex shrink-0 items-center gap-1.5">
                    <button type="button" data-chart-drawings-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-drawings-popup" aria-label="Open drawings list" title="Drawings list"
                            class="chart-drawings-toggle relative flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12" /><circle cx="4" cy="6" r="1" /><circle cx="4" cy="12" r="1" /><circle cx="4" cy="18" r="1" /></svg>
                        <span data-chart-drawings-count hidden class="chart-drawings-count">0</span>
                    </button>

                    <button type="button" data-chart-canvas-settings-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-label="Open canvas settings" title="Canvas settings"
                            class="flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                        <x-heroicon-o-cog-6-tooth class="h-4 w-4" />
                    </button>

                </div>

                <button type="button" data-chart-indicators-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-indicators-popup" aria-label="Indicators" title="Indicators — Volume, Levels, FVG, Blocks, MA, Fib"
                        class="chart-toolbar-icon-btn chart-indicators-toggle relative inline-flex h-7 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-lg border border-slate-200 px-2 text-[10px] leading-none font-black tracking-wide text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h9M17 7h3M4 17h3M11 17h9" /><circle cx="15" cy="7" r="2" /><circle cx="9" cy="17" r="2" /></svg>
                    <span class="chart-btn-label">Indicators</span>
                    <span data-chart-indicators-count class="chart-indicators-count" hidden>0</span>
                </button>

                <button type="button" data-chart-goto-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-goto-popup" aria-label="Go to date and time" title="Go to date &amp; time — chart ko selected timezone ke hisaab se wahan le jao"
                        class="chart-toolbar-icon-btn chart-goto-toggle flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <x-heroicon-o-calendar-days class="h-4 w-4" />
                </button>

                <button type="button" data-chart-replay-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-replay-popup" aria-pressed="false" aria-label="Chart replay" title="Replay — jump to a date and replay candles with synchronized timeframes"
                        class="chart-toolbar-icon-btn chart-replay-toggle flex h-7 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-lg border border-slate-200 px-1.5 text-[10px] leading-none font-black tracking-wide text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4.5v15l14-7.5-14-7.5Z" /></svg>
                    <span class="chart-btn-label">Replay</span>
                </button>

                <button type="button" data-chart-fullscreen data-chart-toolbar-item aria-label="Toggle fullscreen" title="Toggle fullscreen"
                        class="chart-toolbar-icon-btn flex h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <span data-chart-fs-expand class="flex items-center"><x-heroicon-o-arrows-pointing-out class="h-4 w-4" /></span>
                    <span data-chart-fs-collapse class="hidden items-center"><x-heroicon-o-arrows-pointing-in class="h-4 w-4" /></span>
                </button>

                <button type="button" data-chart-more-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-more-tools-popup" aria-label="More chart tools" title="More chart tools — drawings list, canvas settings"
                        class="chart-mobile-only chart-toolbar-icon-btn h-7 w-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.7" /><circle cx="12" cy="12" r="1.7" /><circle cx="19" cy="12" r="1.7" /></svg>
                </button>
                </div>

                <button type="button" data-chart-toolbar-next aria-label="Next toolbar item" title="Next"
                        class="hidden h-7 w-6 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                </button>

                <div data-chart-toolbar-indicators class="chart-toolbar-indicators flex items-center gap-1.5">
                <button type="button" data-chart-levels-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-levels-popup" aria-pressed="false" aria-label="Levels indicator" title="Levels — SMC swing levels (STH/STL, ITH/ITL, LTH/LTL)"
                        class="chart-levels-toggle flex h-7 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-lg border border-slate-200 px-1.5 text-[10px] leading-none font-black tracking-wide text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 3 7.5 12 12l9-4.5L12 3Z" /><path d="m3 12 9 4.5 9-4.5" /><path d="m3 16.5 9 4.5 9-4.5" /></svg>
                    <span>Levels</span>
                </button>

                <button type="button" data-chart-fvg-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-fvg-popup" aria-pressed="false" aria-label="FVG indicator" title="FVG — Fair Value Gaps & imbalances (BISI, SIBI, IFVG, VI)"
                        class="chart-fvg-toggle flex h-7 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-lg border border-slate-200 px-1.5 text-[10px] leading-none font-black tracking-wide text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="5.5" height="14" rx="1.4" /><rect x="15" y="5" width="5.5" height="14" rx="1.4" /><path d="M9 9h6M9 15h6" /></svg>
                    <span>FVG</span>
                </button>

                <button type="button" data-chart-blocks-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-blocks-popup" aria-pressed="false" aria-label="Blocks indicator" title="Blocks — SMC order blocks, breakers & rejection blocks (OB, BB, RB)"
                        class="chart-blocks-toggle flex h-7 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-lg border border-slate-200 px-1.5 text-[10px] leading-none font-black tracking-wide text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4" width="17" height="5" rx="1.3" /><rect x="3.5" y="10" width="11" height="5" rx="1.3" /><rect x="3.5" y="16" width="14" height="5" rx="1.3" /></svg>
                    <span>Blocks</span>
                </button>

                <button type="button" data-chart-ma-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-ma-popup" aria-pressed="false" aria-label="Moving averages indicator" title="Moving Averages — SMA / EMA, multiple overlays, periods, sources, colours & line styles"
                        class="chart-ma-toggle flex h-7 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-lg border border-slate-200 px-1.5 text-[10px] leading-none font-black tracking-wide text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 16.5c2.3 0 3.4-1.6 4.6-4.1 1.3-2.8 2.7-6.9 5.1-6.9s3.8 4.1 5.1 6.9c1.2 2.5 2.3 4.1 4.6 4.1" /><path d="M3 7.5h4.5M16.5 7.5H21" opacity=".45" /></svg>
                    <span>MA</span>
                </button>

                <button type="button" data-chart-fib-toggle data-chart-toolbar-item aria-haspopup="dialog" aria-expanded="false" aria-controls="chart-auto-fib-popup" aria-pressed="false" aria-label="Auto Fibonacci indicator" title="Auto Fibonacci — latest closed candles high/low, levels, zones &amp; saved templates"
                        class="chart-fib-toggle flex h-7 shrink-0 cursor-pointer items-center justify-center gap-1 rounded-lg border border-slate-200 px-1.5 text-[10px] leading-none font-black tracking-wide text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16M4 9h16M4 13h16M4 17h16M4 21h16" /><path d="M8 3v19" opacity=".5" /></svg>
                    <span>Fib</span>
                </button>
                </div>
            </div>

            {{-- OHLC legend strip — single line directly under the header toolbar (toggle from Canvas settings → OHLC legend) --}}
            <div data-chart-legend-bar class="chart-legend-bar flex shrink-0 items-center gap-2 border-b border-slate-200/70 bg-slate-50/70 px-2 py-1 text-[10px] leading-4 font-semibold text-slate-500 dark:border-slate-800 dark:bg-slate-800/40 dark:text-slate-400">
                <div data-chart-legend class="flex min-w-0 flex-1 flex-nowrap items-center overflow-hidden">
                    <span>—</span>
                </div>

                {{-- Chart display timezone: click to switch between Auto (device), Exchange/Source, UTC or any IANA zone --}}
                <div data-chart-timezone-picker class="relative shrink-0">
                    <button type="button" data-chart-timezone-trigger aria-haspopup="listbox" aria-expanded="false" aria-label="Chart timezone" title="Chart timezone — click to change"
                            class="chart-tz-trigger flex h-5 max-w-[15rem] cursor-pointer items-center gap-1 rounded-md border border-slate-200 bg-white px-1.5 text-[10px] leading-none font-bold whitespace-nowrap text-slate-600 transition hover:bg-slate-100 hover:text-slate-800 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-100">
                        <svg class="h-3 w-3 shrink-0 text-slate-400 dark:text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><path d="M12 7.5V12l3 2" /></svg>
                        <span data-chart-timezone-label class="truncate">UTC</span>
                        <svg class="h-2.5 w-2.5 shrink-0 text-slate-400 dark:text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
                    </button>
                    <div data-chart-timezone-menu hidden role="listbox" aria-label="Chart timezone options"
                         class="chart-tz-menu absolute top-full right-0 z-40 mt-1 w-72 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-900">
                        <div class="border-b border-slate-200/70 p-2 dark:border-slate-800">
                            <input type="search" data-chart-timezone-search placeholder="Search timezone… (e.g. Asia/Kolkata)" aria-label="Search timezone" autocomplete="off"
                                   class="h-8 w-full rounded-lg border border-slate-200 bg-slate-50 px-2.5 text-[11px] font-semibold text-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100" />
                        </div>
                        <div data-chart-timezone-list class="max-h-64 overflow-y-auto p-1"></div>
                    </div>
                </div>
            </div>

            {{-- Chart canvas --}}
            <div class="relative min-h-0 flex-1">
                <div data-chart-canvas class="absolute inset-0"></div>

                @include('livewire.common.chart.partials.fast-entry-deck')

                {{-- Replay control widget: draggable + resizable, default bottom-center near thumb --}}
                <div data-chart-replay-bar class="chart-replay-widget hidden" role="group" aria-label="Replay controls">
                    <div data-chart-replay-drag class="chart-replay-widget__top" title="Drag to move · double-click to reset position">
                        <span class="chart-replay-widget__grip" aria-hidden="true">
                            <svg viewBox="0 0 10 16" fill="currentColor"><circle cx="2.5" cy="2.5" r="1.2"/><circle cx="7.5" cy="2.5" r="1.2"/><circle cx="2.5" cy="8" r="1.2"/><circle cx="7.5" cy="8" r="1.2"/><circle cx="2.5" cy="13.5" r="1.2"/><circle cx="7.5" cy="13.5" r="1.2"/></svg>
                        </span>
                        <span class="chart-replay-widget__badge"><span class="chart-replay-widget__dot" aria-hidden="true"></span><span data-chart-replay-badge-label>Replay</span></span>
                        <span data-chart-replay-time class="chart-replay-widget__time">—</span>
                        <button type="button" data-chart-replay-exit class="chart-replay-widget__icon-btn" aria-label="Exit replay" title="Exit replay">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
                        </button>
                    </div>

                    <div class="chart-replay-widget__body">
                        <div class="chart-replay-widget__controls">
                            <button type="button" data-chart-replay-play class="chart-replay-widget__play" aria-label="Play replay">
                                <span class="chart-replay-widget__icon-play" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 5.2v13.6L19 12 7 5.2Z" /></svg>
                                </span>
                                <span class="chart-replay-widget__icon-pause" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="currentColor"><rect x="6.5" y="5" width="4" height="14" rx="1" /><rect x="13.5" y="5" width="4" height="14" rx="1" /></svg>
                                </span>
                                <span data-chart-replay-play-label>Play</span>
                            </button>

                            <button type="button" data-chart-replay-step class="chart-replay-widget__step" aria-label="Step one minute">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 5l8 7-8 7V5Z" /><path d="M19 5v14" /></svg>
                                <span>Step</span>
                            </button>

                            <label class="chart-replay-widget__speed">
                                <span class="sr-only">Replay speed</span>
                                <select data-chart-replay-speed aria-label="Replay speed">
                                    <option value="0.25">0.25x</option>
                                    <option value="0.5">0.5x</option>
                                    <option value="0.75">0.75x</option>
                                    <option value="1" selected>1x</option>
                                    <option value="1.25">1.25x</option>
                                    <option value="1.5">1.5x</option>
                                    <option value="1.75">1.75x</option>
                                    <option value="2">2x</option>
                                </select>
                                <svg class="chart-replay-widget__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6" /></svg>
                            </label>

                            <span data-chart-replay-countdown class="chart-replay-widget__countdown">—</span>
                        </div>
                    </div>

                    <button type="button" data-chart-replay-resize class="chart-replay-widget__resize" aria-label="Resize replay controls" title="Drag to resize">
                        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" aria-hidden="true"><path d="M13.5 8.5 8.5 13.5M13.5 12.5l-1 1M10.5 13.5l-1 1" /></svg>
                    </button>
                </div>

                {{-- Drawing tools dock (left side) — toggleable, scrolls when it overflows --}}
                <div data-chart-draw-dock
                     class="chart-draw-dock absolute top-1/2 left-2 z-20 flex max-h-[calc(100%-1rem)] -translate-y-1/2 flex-col items-center rounded-xl border border-slate-200/80 bg-white/95 p-1 shadow-lg backdrop-blur-sm dark:border-slate-700/80 dark:bg-slate-900/95">
                    <button type="button" data-chart-draw-toggle aria-label="Hide drawing tools" aria-expanded="true" title="Hide drawing tools"
                            class="chart-tool-btn chart-dock-toggle">
                        <span data-chart-dock-collapse-icon class="flex items-center">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 6l-6 6 6 6" /></svg>
                        </span>
                        <span data-chart-dock-expand-icon class="hidden items-center">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                        </span>
                    </button>

                    <div data-chart-draw-dock-scroll class="chart-dock-scroll flex min-h-0 flex-1 flex-col items-center gap-0.5 overflow-y-auto">
                        <button type="button" data-chart-favorites-toggle aria-label="Show favorites box" aria-pressed="false" title="Favorites - pin your most-used tools" class="chart-tool-btn chart-favorites-toggle">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3.6l2.5 5.1 5.6.8-4 3.9.9 5.6L12 16.4 7 19l.9-5.6-4-3.9 5.6-.8L12 3.6z" /></svg>
                        </button>
                        <span class="chart-dock-sep"></span>
                        <button type="button" data-chart-tool="cursor" title="Cursor — select, move and resize drawings" aria-label="Cursor tool" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 4.5l12.5 6.2-5.4 1.6-1.6 5.4z" /></svg>
                        </button>
                        <button type="button" data-chart-tool="brush" title="Pencil — freehand drawing" aria-label="Pencil" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1-4L16.2 4.8a2.1 2.1 0 0 1 3 3L8 19l-4 1z" /><path d="M14.5 6.5l3 3" /></svg>
                        </button>
                        <button type="button" data-chart-tool="pin_point" title="Pin point — mark price, date & time" aria-label="Pin point" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s6.5-5.6 6.5-11a6.5 6.5 0 1 0-13 0C5.5 15.4 12 21 12 21z" /><circle cx="12" cy="10" r="2.3" /></svg>
                        </button>
                        <span class="chart-dock-sep"></span>
                        <button type="button" data-chart-tool="trend_line" title="Trend line — Space + L" aria-label="Trend line" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.25 17.75L18.75 6.25" /><circle cx="5.25" cy="17.75" r="2" fill="currentColor" stroke="none" /><circle cx="18.75" cy="6.25" r="2" fill="currentColor" stroke="none" /></svg>
                        </button>
                        <button type="button" data-chart-tool="horizontal_line" title="Horizontal line (support / resistance) — Space + H" aria-label="Horizontal line" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18" /><circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none" /></svg>
                        </button>
                        <button type="button" data-chart-tool="vertical_line" title="Vertical line (time marker) — Space + V" aria-label="Vertical line" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v18" /><circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none" /></svg>
                        </button>
                        <button type="button" data-chart-tool="price_range" title="Price range / measure — Space + P" aria-label="Price range measure" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 4v16M5.5 6.5L8 4l2.5 2.5M16 20V4M13.5 17.5L16 20l2.5-2.5" /></svg>
                        </button>
                        <button type="button" data-chart-tool="long_position" title="Long position (entry → target → stop) — Space + B" aria-label="Long position" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 19h14M12 16V5M8 9l4-4 4 4" /></svg>
                        </button>
                        <button type="button" data-chart-tool="short_position" title="Short position (entry → target → stop) — Space + S" aria-label="Short position" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 5h14M12 8v11M8 15l4 4 4-4" /></svg>
                        </button>
                        <button type="button" data-chart-tool="fib_retracement" title="Fibonacci retracement — Space + F" aria-label="Fibonacci retracement" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16M4 9.5h10M4 14h16M4 18.5h10" /></svg>
                        </button>
                        <button type="button" data-chart-tool="rectangle" title="Rectangle — Space + R" aria-label="Rectangle" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="6" width="16" height="12" rx="1.5" /></svg>
                        </button>
                        <button type="button" data-chart-tool="circle" title="Ellipse — Space + E" aria-label="Ellipse" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="12" rx="8.5" ry="7" /></svg>
                        </button>
                        <button type="button" data-chart-tool="text" title="Text note — Space + T" aria-label="Text note" aria-pressed="false" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 6V4.5h14V6M12 4.5v15M9 19.5h6" /></svg>
                        </button>
                        <span class="chart-dock-sep"></span>
                        <button type="button" data-chart-draw-scope disabled title="Select a drawing to change its timeframe scope" aria-label="Toggle drawing timeframe scope" class="chart-tool-btn chart-scope-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a9 9 0 100 18 9 9 0 000-18zM3 12h18M12 3c2.5 2.6 3.8 5.7 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.7-3.8-9S9.5 5.6 12 3z" /></svg>
                            <span data-chart-draw-scope-label class="chart-scope-label">ALL</span>
                        </button>
                        <button type="button" data-chart-draw-props disabled title="Select a drawing to edit its properties" aria-label="Drawing properties" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h9M16.5 8H21M3 16h4.5M12 16h9" /><circle cx="14.25" cy="8" r="2.1" /><circle cx="9.75" cy="16" r="2.1" /></svg>
                        </button>
                        <span class="chart-dock-sep"></span>
                        <button type="button" data-chart-draw-undo disabled title="Undo (Ctrl+Z)" aria-label="Undo drawing change" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 14L4 9l5-5M4 9h10a6 6 0 010 12h-4" /></svg>
                        </button>
                        <button type="button" data-chart-draw-redo disabled title="Redo (Ctrl+Shift+Z)" aria-label="Redo drawing change" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 14l5-5-5-5M20 9H10a6 6 0 000 12h4" /></svg>
                        </button>
                        <button type="button" data-chart-draw-delete disabled title="Remove all drawings — Ctrl+Z to undo" aria-label="Remove all drawings" class="chart-tool-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6.5 7l1 12.5h9l1-12.5M9.5 7V4.5h5V7" /></svg>
                        </button>
                    </div>

                    {{-- Subtle "more tools below / above" hint (replaces the visible scrollbar) --}}
                    <span data-chart-dock-scrollhint class="chart-dock-scrollhint" hidden aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6" /></svg>
                    </span>
                </div>

                {{-- Favorites floating tools box - draggable, shows only starred shortcuts --}}
                <div data-chart-favorites-box class="chart-favorites-box absolute z-20 hidden" role="region" aria-label="Favorite drawing tools">
                    <div data-chart-favorites-drag class="chart-favorites-head" title="Drag to move favorites box">
                        <span class="chart-favorites-grip" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.4" /><circle cx="15" cy="6" r="1.4" /><circle cx="9" cy="12" r="1.4" /><circle cx="15" cy="12" r="1.4" /><circle cx="9" cy="18" r="1.4" /><circle cx="15" cy="18" r="1.4" /></svg>
                        </span>
                        <span class="chart-favorites-star" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 3.6l2.5 5.1 5.6.8-4 3.9.9 5.6L12 16.4 7 19l.9-5.6-4-3.9 5.6-.8L12 3.6z" /></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="chart-favorites-title">Favorites</p>
                            <p class="chart-favorites-sub"><span data-chart-favorites-count>0</span> pinned</p>
                        </div>
                        <button type="button" data-chart-favorites-close aria-label="Turn off favorites" title="Turn off favorites" class="chart-favorites-close">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                        </button>
                    </div>
                    <div data-chart-favorites-list class="chart-favorites-list"></div>
                    <p data-chart-favorites-empty class="chart-favorites-empty">Hover any tool and tap its star to pin it here.</p>
                </div>

                {{-- Jump to latest: stays floating at the bottom-right of the plot area (only when scrolled back) --}}
                <div data-chart-view-controls class="chart-view-controls absolute z-20" role="group" aria-label="Chart view controls" hidden>
                    <button type="button" data-chart-jump-latest hidden aria-label="Jump to latest candle" title="Jump to latest candle" class="chart-view-btn chart-view-btn--jump">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h11" /><path d="M11 6l6 6-6 6" /><path d="M20 5v14" /></svg>
                    </button>
                </div>

                {{-- Auto is the default: no button needed. Dragging / pinching the price scale auto-switches to Free, and only then this compact "Auto" button appears to return to auto-fit + follow. --}}
                <div data-chart-mode-controls class="chart-view-controls chart-mode-corner absolute z-20" role="group" aria-label="Chart scale mode" hidden>
                    <button type="button" data-chart-view-mode-toggle role="switch" aria-checked="true" aria-label="Chart mode: Auto — price scale auto-fit + latest candle follow" title="Auto mode — price scale auto-fit + latest candle pe aligned" class="chart-mode-switch">
                        <span class="chart-mode-switch__label" data-chart-mode-label="auto">Auto</span>
                    </button>
                </div>

                <div data-chart-loading class="pointer-events-none absolute inset-0 z-10 hidden items-center justify-center bg-white/60 backdrop-blur-[2px] dark:bg-slate-900/60" role="status" aria-live="polite">
                    <div class="flex items-center gap-2 rounded-xl border border-slate-200/80 bg-white/95 px-3 py-2 text-[11px] font-bold text-slate-600 shadow-lg shadow-slate-900/5 dark:border-slate-700 dark:bg-slate-900/95 dark:text-slate-200">
                        <span class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-slate-200 border-t-emerald-500 dark:border-slate-700 dark:border-t-emerald-400" aria-hidden="true"></span>
                        Loading chart…
                    </div>
                </div>

                <div data-chart-history-loading class="pointer-events-none absolute bottom-3 left-3 z-20 hidden items-center gap-1.5 rounded-full border border-slate-200/80 bg-white/90 px-2.5 py-1 text-[10px] font-bold text-slate-600 shadow-sm backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/90 dark:text-slate-300" role="status" aria-live="polite">
                    <span class="h-3 w-3 animate-spin rounded-full border-[1.5px] border-slate-300 border-t-emerald-500 dark:border-slate-600 dark:border-t-emerald-400"></span>
                    <span data-chart-history-loading-label>Loading older candles…</span>
                </div>

                <div data-chart-error class="absolute inset-x-3 top-3 z-20 hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-bold text-rose-700 shadow-sm dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"></div>

                {{-- Keyboard arrow movement hint (selected drawing / Free mode) — auto-hides after 7s, dismissible --}}
                <div data-chart-key-hint hidden class="chart-key-hint" role="note" aria-live="polite">
                    <span data-chart-key-hint-text></span>
                    <button type="button" data-chart-key-hint-close aria-label="Dismiss keyboard hint" title="Dismiss keyboard hint" class="chart-key-hint__close">&times;</button>
                </div>

                {{-- Drawing hint (visible while a drawing tool is active) --}}
                <div data-chart-draw-hint class="pointer-events-none absolute bottom-8 left-2 z-10 hidden items-center rounded-lg bg-slate-900/85 px-2.5 py-1 text-[10px] font-bold text-white shadow-sm backdrop-blur-sm dark:bg-slate-100/90 dark:text-slate-900"></div>

                {{-- Drawing persistence error toast --}}
                <div data-chart-draw-toast class="pointer-events-none absolute right-2 bottom-8 z-30 hidden max-w-[calc(100%-1rem)] rounded-lg bg-rose-600 px-2.5 py-1 text-[10px] font-bold text-white shadow-md"></div>

                {{-- Inline text note editor --}}
                <input data-chart-text-editor type="text" maxlength="200" placeholder="Type note…" aria-label="Drawing text note"
                       class="absolute z-30 hidden h-7 w-48 rounded-md border border-blue-500 bg-white px-2 text-xs font-semibold text-slate-800 shadow-lg ring-2 ring-blue-500/25 outline-none dark:bg-slate-800 dark:text-slate-100" />

                {{-- Floating drawing actions pill — always bottom-centre of the chart while a drawing is selected --}}
                <div data-chart-quick-edit role="group" aria-label="Drawing actions"
                     class="chart-quick-edit absolute z-30 hidden h-8 items-center gap-0.5 rounded-full border border-slate-200 bg-white p-0.5 shadow-lg dark:border-slate-700 dark:bg-slate-900">
                    <button type="button" data-chart-quick-edit-properties title="Edit drawing settings" aria-label="Edit drawing settings"
                            class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-50">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h9M16.5 8H21M3 16h4.5M12 16h9" /><circle cx="14.25" cy="8" r="2.1" /><circle cx="9.75" cy="16" r="2.1" /></svg>
                    </button>
                    <button type="button" data-chart-quick-edit-visibility title="Hide drawing" aria-label="Hide drawing" aria-pressed="false"
                            class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-50">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="3" /></svg>
                    </button>
                    <button type="button" data-chart-quick-edit-lock title="Lock drawing position" aria-label="Lock drawing position" aria-pressed="false"
                            class="chart-quick-edit-lock inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-50">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.2" /><path d="M8.5 10.5V7.8a3.5 3.5 0 0 1 7 0v2.7" /><circle cx="12" cy="15.5" r="1.2" fill="currentColor" stroke="none" /></svg>
                    </button>
                    <button type="button" data-chart-quick-edit-duplicate title="Duplicate drawing" aria-label="Duplicate drawing"
                            class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-slate-50">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2" /><path d="M5 15h-.2A1.8 1.8 0 0 1 3 13.2V4.8A1.8 1.8 0 0 1 4.8 3h8.4A1.8 1.8 0 0 1 15 4.8V5" /></svg>
                    </button>
                    <button type="button" data-chart-quick-edit-delete title="Delete drawing" aria-label="Delete drawing"
                            class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-rose-500 transition hover:bg-rose-50 hover:text-rose-600 dark:text-rose-400 dark:hover:bg-rose-500/15 dark:hover:text-rose-300">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16" /><path d="M9 7V4.8A.8.8 0 0 1 9.8 4h4.4a.8.8 0 0 1 .8.8V7" /><path d="M6 7l.8 12.2A1.8 1.8 0 0 0 8.6 21h6.8a1.8 1.8 0 0 0 1.8-1.8L18 7" /><path d="M10 11v6M14 11v6" /></svg>
                    </button>
                </div>

                @if ($aiBotAllowed ?? true)
                    @include('livewire.common.chart.partials.ai-prompt')
                @endif
            </div>

            {{-- Drawing properties: side drawer on desktop, bottom sheet on mobile --}}
            <div data-chart-props-popup>
                <x-popup name="chart-drawing-properties" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/20 dark:text-emerald-400">
                                <x-heroicon-o-adjustments-horizontal class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 id="modal-title-chart-drawing-properties" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Drawing properties</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500" data-chart-prop-tool>—</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-drawing-properties')" aria-label="Close drawing properties"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props space-y-4">
                        <p data-chart-prop-empty hidden class="rounded-xl border border-dashed border-slate-200 bg-slate-50 px-3 py-2.5 text-[11px] font-semibold text-slate-500 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-400">
                            Is drawing me style options nahi hain — coordinates niche se (ya drag karke) position adjust karo.
                        </p>

                        <section data-chart-prop-section="position" hidden>
                            <span class="chart-prop-label">Position &amp; risk</span>
                            <div class="chart-prop-box mt-1.5 space-y-2.5">
                                <div class="chart-prop-row">
                                    <div class="grid grid-cols-2 gap-2">
                                        <label class="block">
                                            <span class="chart-prop-row-label">Quantity (Qty)</span>
                                            <input type="number" min="0" step="any" inputmode="decimal" autocomplete="off" data-chart-prop-qty aria-label="Quantity" class="chart-prop-input chart-prop-input--compact mt-1" />
                                        </label>
                                        <label class="block">
                                            <span class="chart-prop-row-label">Price per qty</span>
                                            <input type="number" min="0" step="any" inputmode="decimal" autocomplete="off" data-chart-prop-price-per-qty aria-label="Price per quantity" class="chart-prop-input chart-prop-input--compact mt-1" />
                                        </label>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between gap-2">
                                        <label for="chart-prop-leverage" class="chart-prop-row-label">Leverage</label>
                                        <div class="flex items-center gap-1">
                                            <input id="chart-prop-leverage" type="number" min="1" max="1000" step="any" inputmode="decimal" autocomplete="off" data-chart-prop-leverage aria-label="Leverage" class="chart-prop-input chart-prop-input--compact w-20 text-right" />
                                            <span class="text-[10px] font-black text-slate-400 dark:text-slate-500">x</span>
                                        </div>
                                    </div>
                                    <div class="mt-2 grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-white px-2.5 py-2 dark:border-slate-700 dark:bg-slate-900">
                                        <div>
                                            <span class="block text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Position value</span>
                                            <span data-chart-prop-position-value class="block text-[11px] font-black text-slate-700 tabular-nums dark:text-slate-200">—</span>
                                        </div>
                                        <div>
                                            <span class="block text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Margin required</span>
                                            <span data-chart-prop-margin-value class="block text-[11px] font-black text-slate-700 tabular-nums dark:text-slate-200">—</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="chart-prop-row">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="chart-prop-row-label">Risk : Reward shortcuts</span>
                                        <span data-chart-prop-rr-value class="chart-prop-badge">—</span>
                                    </div>
                                    <div data-chart-prop-rr-list class="mt-1.5 flex flex-wrap gap-1.5" role="group" aria-label="Risk reward shortcuts"></div>
                                    <div class="chart-prop-fib-add-row">
                                        <input data-chart-prop-rr-input type="number" min="0.01" max="1000" step="any" inputmode="decimal" autocomplete="off" placeholder="Add R:R e.g. 1.5 or 5" aria-label="New risk reward shortcut" class="chart-prop-input chart-prop-input--compact chart-prop-fib-input" />
                                        <button type="button" data-chart-prop-rr-add class="chart-prop-fib-add">Add</button>
                                    </div>
                                    <p data-chart-prop-rr-error class="chart-prop-fib-error" role="alert" aria-live="polite"></p>
                                    <p class="chart-prop-hint">Default 1:1–1:4 · custom R:R add karo · click se TP set · × se remove</p>
                                </div>

                                <div class="chart-prop-row">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="chart-prop-row-label">Stop loss (SL)</span>
                                        <div class="chart-prop-units" role="group" aria-label="Stop loss unit">
                                            <button type="button" data-chart-prop-sl-mode="points" aria-pressed="false" title="Stop loss in price points">Pts</button>
                                            <button type="button" data-chart-prop-sl-mode="percent" aria-pressed="false" title="Stop loss in percent">%</button>
                                            <button type="button" data-chart-prop-sl-mode="amount" aria-pressed="false" title="Stop loss in amount">Amt</button>
                                        </div>
                                    </div>
                                    <input type="number" min="0" step="any" inputmode="decimal" autocomplete="off" data-chart-prop-sl-value aria-label="Stop loss value" class="chart-prop-input chart-prop-input--compact" />
                                    <p data-chart-prop-sl-hint class="chart-prop-hint">—</p>
                                </div>

                                <div class="chart-prop-row">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="chart-prop-row-label">Take profit (TP)</span>
                                        <div class="chart-prop-units" role="group" aria-label="Take profit unit">
                                            <button type="button" data-chart-prop-tp-mode="points" aria-pressed="false" title="Take profit in price points">Pts</button>
                                            <button type="button" data-chart-prop-tp-mode="percent" aria-pressed="false" title="Take profit in percent">%</button>
                                            <button type="button" data-chart-prop-tp-mode="amount" aria-pressed="false" title="Take profit in amount">Amt</button>
                                        </div>
                                    </div>
                                    <input type="number" min="0" step="any" inputmode="decimal" autocomplete="off" data-chart-prop-tp-value aria-label="Take profit value" class="chart-prop-input chart-prop-input--compact" />
                                    <p data-chart-prop-tp-hint class="chart-prop-hint">—</p>
                                </div>
                            </div>
                        </section>

                        <section data-chart-prop-section="labels" hidden>
                            <span class="chart-prop-label">Labels</span>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span>
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Chart labels</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Target, stop &amp; entry info pills</span>
                                    </span>
                                    <input type="checkbox" data-chart-prop-show-labels class="chart-prop-switch" aria-label="Show chart labels" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span>
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Price axis labels</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Entry, target &amp; stop price tags on the price axis</span>
                                    </span>
                                    <input type="checkbox" data-chart-prop-show-axis-labels class="chart-prop-switch" aria-label="Show price axis labels" />
                                </label>
                            </div>
                        </section>

                        <section data-chart-prop-section="pin" hidden>
                            <span class="chart-prop-label">Pin label</span>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Price</span>
                                    <input type="checkbox" data-chart-prop-pin-price class="chart-prop-switch" aria-label="Show price" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Date</span>
                                    <input type="checkbox" data-chart-prop-pin-date class="chart-prop-switch" aria-label="Show date" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Time</span>
                                    <input type="checkbox" data-chart-prop-pin-time class="chart-prop-switch" aria-label="Show time" />
                                </label>
                            </div>
                            <p class="mt-1.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Choose what the pin badge shows — the label resizes automatically.</p>

                            <div class="mt-3">
                                <div class="mb-1.5 flex items-center justify-between">
                                    <span class="chart-prop-label">Info box color</span>
                                    <span data-chart-prop-pin-color-value class="font-mono text-[10px] font-bold tracking-wide text-slate-400 tabular-nums dark:text-slate-500">—</span>
                                </div>
                                <div data-chart-prop-pin-palette class="grid grid-cols-10 gap-1 sm:gap-1.5"></div>
                                <label class="mt-2 flex w-fit cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 py-1 pr-2.5 pl-1 text-[11px] font-bold text-slate-500 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-400 dark:hover:bg-slate-800">
                                    <input type="color" data-chart-prop-pin-color-custom aria-label="Custom info box color" class="h-5 w-6 cursor-pointer rounded border-0 bg-transparent p-0" />
                                    <span>Custom color</span>
                                </label>
                            </div>

                            <div class="mt-3">
                                <span class="chart-prop-label">Info box position</span>
                                <div class="mt-1.5 grid grid-cols-4 gap-1.5" role="group" aria-label="Info box position around pin">
                                    @foreach (['top' => 'Top', 'right' => 'Right', 'bottom' => 'Bottom', 'left' => 'Left'] as $position => $positionLabel)
                                        <button type="button" data-chart-prop-pin-position="{{ $position }}" aria-pressed="{{ $position === 'top' ? 'true' : 'false' }}" title="Place info box {{ strtolower($positionLabel) }} of pin" class="chart-prop-rr">{{ $positionLabel }}</button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="mt-3">
                                <span class="chart-prop-label">Auto lines at pin</span>
                                <div class="mt-1.5 space-y-1.5">
                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-1.5 dark:border-slate-700 dark:bg-slate-800/60">
                                        <label class="flex min-w-0 flex-1 cursor-pointer items-center justify-between gap-2">
                                            <span class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Horizontal (HR)</span>
                                            <input type="checkbox" data-chart-prop-pin-hline class="chart-prop-switch" aria-label="Draw horizontal line at pin" />
                                        </label>
                                        <label class="flex shrink-0 cursor-pointer items-center gap-1 rounded-lg border border-slate-200 bg-white px-1.5 py-1 dark:border-slate-700 dark:bg-slate-900" title="HR line color">
                                            <input type="color" data-chart-prop-pin-hcolor aria-label="Horizontal line color" class="h-5 w-6 cursor-pointer rounded border-0 bg-transparent p-0" />
                                            <span data-chart-prop-pin-hcolor-value class="font-mono text-[9px] font-bold text-slate-500 tabular-nums dark:text-slate-400">#64748B</span>
                                        </label>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-1.5 dark:border-slate-700 dark:bg-slate-800/60">
                                        <label class="flex min-w-0 flex-1 cursor-pointer items-center justify-between gap-2">
                                            <span class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Vertical (VR)</span>
                                            <input type="checkbox" data-chart-prop-pin-vline class="chart-prop-switch" aria-label="Draw vertical line at pin" />
                                        </label>
                                        <label class="flex shrink-0 cursor-pointer items-center gap-1 rounded-lg border border-slate-200 bg-white px-1.5 py-1 dark:border-slate-700 dark:bg-slate-900" title="VR line color">
                                            <input type="color" data-chart-prop-pin-vcolor aria-label="Vertical line color" class="h-5 w-6 cursor-pointer rounded border-0 bg-transparent p-0" />
                                            <span data-chart-prop-pin-vcolor-value class="font-mono text-[9px] font-bold text-slate-500 tabular-nums dark:text-slate-400">#64748B</span>
                                        </label>
                                    </div>
                                </div>
                                <p class="mt-1.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Toggle HR / VR lines independently; they follow the pin and use their own colors.</p>
                            </div>
                        </section>

                        <section data-chart-prop-section="lineText" hidden>
                            <label for="chart-prop-line-text" class="chart-prop-label">Custom text</label>
                            <input id="chart-prop-line-text" type="text" maxlength="120" autocomplete="off" spellcheck="false" data-chart-prop-line-text placeholder="Text on line / pinâ€¦" class="chart-prop-input mt-1.5" />
                            <div class="mt-2.5">
                                <span class="chart-prop-label">Text position</span>
                                <div class="mt-1.5 grid grid-cols-3 gap-1.5" role="group" aria-label="Custom text position">
                                    @foreach (['left' => 'Left', 'center' => 'Center', 'right' => 'Right'] as $align => $alignLabel)
                                        <button type="button" data-chart-prop-text-align="{{ $align }}" aria-pressed="{{ $align === 'right' ? 'true' : 'false' }}" title="Place custom text {{ $align }}" class="chart-prop-rr">{{ $alignLabel }}</button>
                                    @endforeach
                                </div>
                            </div>
                            <p class="mt-1.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Shown on HR / VR lines and inside the pin badge; right is the default.</p>
                        </section>

                        <section data-chart-prop-section="color" hidden>
                            <div class="mb-1.5 flex items-center justify-between">
                                <span class="chart-prop-label">Color</span>
                                <span data-chart-prop-color-value class="font-mono text-[10px] font-bold tracking-wide text-slate-400 tabular-nums dark:text-slate-500">—</span>
                            </div>
                            <div data-chart-prop-palette class="grid grid-cols-10 gap-1 sm:gap-1.5"></div>
                            <label class="mt-2 flex w-fit cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 py-1 pr-2.5 pl-1 text-[11px] font-bold text-slate-500 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-400 dark:hover:bg-slate-800">
                                <input type="color" data-chart-prop-color-custom aria-label="Custom color" class="h-5 w-6 cursor-pointer rounded border-0 bg-transparent p-0" />
                                <span>Custom color</span>
                            </label>
                        </section>

                        <section data-chart-prop-section="width" hidden>
                            <span class="chart-prop-label">Line width</span>
                            <div class="mt-1.5 grid grid-cols-4 gap-1.5">
                                @foreach ([1, 2, 3, 4] as $width)
                                    <button type="button" data-chart-prop-width="{{ $width }}" aria-pressed="false" aria-label="Line width {{ $width }}" title="Line width {{ $width }}" class="chart-prop-width">
                                        <span class="chart-prop-width-bar" style="height: {{ $width }}px"></span>
                                        <span class="chart-prop-width-num">{{ $width }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </section>

                        <section data-chart-prop-section="fill" hidden>
                            <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                <span>
                                    <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Fill area</span>
                                    <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Translucent fill inside the shape</span>
                                </span>
                                <input type="checkbox" data-chart-prop-fill class="chart-prop-switch" aria-label="Fill area" />
                            </label>
                        </section>

                        <section data-chart-prop-section="rectangle" hidden>
                            <span class="chart-prop-label">Rectangle</span>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span>
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Extend left</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Stretch the box to the left chart edge</span>
                                    </span>
                                    <input type="checkbox" data-chart-prop-extend-left class="chart-prop-switch" aria-label="Extend rectangle to left" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span>
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Extend right</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Stretch the box to the right chart edge</span>
                                    </span>
                                    <input type="checkbox" data-chart-prop-extend-right class="chart-prop-switch" aria-label="Extend rectangle to right" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span>
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Price labels</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Show top &amp; bottom prices on the price axis</span>
                                    </span>
                                    <input type="checkbox" data-chart-prop-show-price-labels class="chart-prop-switch" aria-label="Show rectangle price labels" />
                                </label>
                            </div>
                        </section>

                        <section data-chart-prop-section="range" hidden>
                            <span class="chart-prop-label">Range tool</span>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span>
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Auto direction colors</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Green for up moves, red for down moves — off karke custom color lagao</span>
                                    </span>
                                    <input type="checkbox" data-chart-prop-range-auto-color class="chart-prop-switch" aria-label="Auto direction colors" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Dashed diagonal</span>
                                    <input type="checkbox" data-chart-prop-range-show-diagonal class="chart-prop-switch" aria-label="Show dashed diagonal" />
                                </label>
                                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Measure label</span>
                                    <input type="checkbox" data-chart-prop-range-show-label class="chart-prop-switch" aria-label="Show measure label" />
                                </label>
                            </div>

                            <div class="mt-3">
                                <span class="chart-prop-label">Label position</span>
                                <div class="mt-1.5 grid grid-cols-3 gap-1.5" role="group" aria-label="Range label position">
                                    @foreach (['top' => 'Top', 'inside' => 'Inside', 'bottom' => 'Bottom'] as $position => $positionLabel)
                                        <button type="button" data-chart-prop-range-label-position="{{ $position }}" aria-pressed="{{ $position === 'top' ? 'true' : 'false' }}" title="Place range label {{ strtolower($positionLabel) }}" class="chart-prop-rr">{{ $positionLabel }}</button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="mt-3">
                                <label for="chart-prop-range-label" class="chart-prop-label">Custom label</label>
                                <input id="chart-prop-range-label" type="text" maxlength="80" autocomplete="off" spellcheck="false" data-chart-prop-range-label placeholder="Optional title e.g. Swing range…" class="chart-prop-input mt-1.5" />
                                <p class="mt-1 text-[10px] font-medium text-slate-400 dark:text-slate-500">Optional heading shown above the measurement chip.</p>
                            </div>

                            <div class="mt-3">
                                <span class="chart-prop-label">Measure details</span>
                                <div class="mt-1.5 space-y-1.5">
                                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Percentage change</span>
                                        <input type="checkbox" data-chart-prop-range-show-percent class="chart-prop-switch" aria-label="Show percentage change" />
                                    </label>
                                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Points</span>
                                        <input type="checkbox" data-chart-prop-range-show-points class="chart-prop-switch" aria-label="Show points" />
                                    </label>
                                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Price difference</span>
                                        <input type="checkbox" data-chart-prop-range-show-price-diff class="chart-prop-switch" aria-label="Show price difference" />
                                    </label>
                                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Bar count</span>
                                        <input type="checkbox" data-chart-prop-range-show-bars class="chart-prop-switch" aria-label="Show bar count" />
                                    </label>
                                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Duration</span>
                                        <input type="checkbox" data-chart-prop-range-show-duration class="chart-prop-switch" aria-label="Show duration" />
                                    </label>
                                </div>
                            </div>
                        </section>

                        <section data-chart-prop-section="fib" hidden>
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Fibonacci levels</span>
                                <span data-chart-prop-fib-count class="chart-prop-badge">0</span>
                            </div>
                            <div class="chart-prop-fib-box">
                                <p class="chart-prop-fib-hint">Remove any level with ×, or add your own ratio such as 0.236, 1.618 or 2.618.</p>
                                <div data-chart-prop-fib-levels class="chart-prop-fib-list" role="list" aria-label="Fibonacci levels"></div>
                                <div class="chart-prop-fib-add-row">
                                    <input data-chart-prop-fib-input type="number" min="-100" max="100" step="any" inputmode="decimal" autocomplete="off" placeholder="Add level e.g. 1.618" aria-label="New Fibonacci level" class="chart-prop-input chart-prop-input--compact chart-prop-fib-input" />
                                    <button type="button" data-chart-prop-fib-add class="chart-prop-fib-add">Add</button>
                                </div>
                                <p data-chart-prop-fib-error class="chart-prop-fib-error" role="alert" aria-live="polite"></p>
                            </div>
                        </section>

                        <section data-chart-prop-section="text" hidden>
                            <label for="chart-prop-text" class="chart-prop-label">Note text</label>
                            <input id="chart-prop-text" type="text" maxlength="200" autocomplete="off" spellcheck="false" data-chart-prop-text placeholder="Type note…" class="chart-prop-input" />
                        </section>

                        <section data-chart-prop-section="fontSize" hidden>
                            <div class="flex items-center justify-between">
                                <label for="chart-prop-fontsize" class="chart-prop-label">Font size</label>
                                <span data-chart-prop-fontsize-value class="rounded bg-slate-200/70 px-1.5 py-0.5 text-[10px] font-black text-slate-600 tabular-nums dark:bg-slate-700/60 dark:text-slate-200">12px</span>
                            </div>
                            <input id="chart-prop-fontsize" type="range" min="10" max="32" step="1" value="12" data-chart-prop-fontsize class="chart-prop-range" aria-label="Font size" />
                        </section>

                        <section data-chart-prop-section="coordinates" hidden>
                            <span class="chart-prop-label">Coordinates</span>
                            <div data-chart-prop-points class="mt-1.5 space-y-1.5"></div>
                        </section>
                    </div>

                    <x-slot:footer>
                        <div class="flex w-full items-center justify-between gap-2">
                            <button type="button" data-chart-prop-reset
                                    class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-bold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                                <x-heroicon-o-arrow-path class="h-3.5 w-3.5" />
                                Reset
                            </button>
                            <button type="button" @click="$store.popup.close('chart-drawing-properties')"
                                    class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 text-[11px] font-bold text-white shadow-sm transition hover:bg-emerald-700">
                                <x-heroicon-o-check class="h-4 w-4" />
                                Done
                            </button>
                        </div>
                    </x-slot:footer>
                </x-popup>
            </div>

            {{-- Drawings list: right drawer on desktop, bottom sheet on mobile — opened from the toolbar list icon --}}
            <div id="chart-drawings-popup" data-chart-drawings-popup>
                <x-popup name="chart-drawings-list" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-md shadow-emerald-500/25">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12" /><circle cx="4" cy="6" r="1" /><circle cx="4" cy="12" r="1" /><circle cx="4" cy="18" r="1" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <h3 id="modal-title-chart-drawings-list" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Drawings</h3>
                                    <span data-chart-drawings-popup-count class="chart-drawings-header-count">0</span>
                                </div>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Select, hide, lock or delete drawings</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-drawings-list')" aria-label="Close drawings list"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-drawings-panel">
                        <div data-chart-drawings-bulk class="chart-drawings-bulk" hidden>
                            <button type="button" data-chart-drawings-toggle-all class="chart-drawings-bulk-btn" title="Hide all drawings" aria-label="Hide all drawings">
                                <svg class="chart-drawings-bulk-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="3" /></svg>
                                <span data-chart-drawings-toggle-all-label>Hide all</span>
                            </button>
                            <button type="button" data-chart-drawings-lock-all class="chart-drawings-bulk-btn" title="Lock all drawings" aria-label="Lock all drawings" aria-pressed="false">
                                <svg class="chart-drawings-bulk-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.2" /><path d="M8.5 10.5V7.8a3.5 3.5 0 0 1 7 0v2.7" /></svg>
                                <span data-chart-drawings-lock-all-label>Lock all</span>
                            </button>
                            <button type="button" data-chart-drawings-delete-all class="chart-drawings-bulk-btn is-danger" title="Delete all drawings — Ctrl+Z to undo" aria-label="Delete all drawings">
                                <svg class="chart-drawings-bulk-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16" /><path d="M9 7V4.5h6V7" /><path d="M6.5 7l.9 12.5h9.2L17.5 7" /><path d="M10 11v5M14 11v5" /></svg>
                                <span>Delete all</span>
                            </button>
                        </div>
                        <div data-chart-drawings-empty class="chart-drawings-empty">
                            <span class="chart-drawings-empty-icon" aria-hidden="true">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9l-4-4L4 16v4Z" /><path d="M13.5 6.5l4 4" /><path d="M4 20l3.2-.8" /></svg>
                            </span>
                            <p class="chart-drawings-empty-title">No drawings yet</p>
                            <p class="chart-drawings-empty-text">Chart pe abhi koi drawing nahi hai. Tools dock se draw karo ya Trader Bot se mark karwao.</p>
                        </div>
                        <div data-chart-drawings-list class="chart-drawings-list" role="list" aria-label="Chart drawings" hidden></div>
                    </div>
                </x-popup>
            </div>

            {{-- SMC swing Levels: ported from the MT5 SMC Visual Engine (STH/STL, ITH/ITL, LTH/LTL) --}}
            <div data-chart-levels-panel>
                <x-popup name="chart-levels" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 text-white shadow-md shadow-sky-500/25">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 3 7.5 12 12l9-4.5L12 3Z" /><path d="m3 12 9 4.5 9-4.5" /><path d="m3 16.5 9 4.5 9-4.5" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 id="chart-levels-title" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">SMC swing levels</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">STH · ITH · LTH structure</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-levels')" aria-label="Close swing levels"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props chart-levels-panel space-y-3.5">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-sky-500/15 bg-sky-50/70 px-3 py-2.5 dark:border-sky-500/20 dark:bg-sky-500/10">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-sky-600 shadow-sm ring-1 ring-sky-500/15 dark:bg-slate-900 dark:text-sky-400 dark:ring-sky-500/20">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l4-6 4 3 5-8 5 7" /><path d="M3 21h18" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p data-chart-levels-summary class="text-[11px] font-bold text-slate-700 dark:text-slate-200">0 levels · 0 loaded candles</p>
                                <p class="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Auto-plots on every loaded candle and follows live updates. STH/STL draw dots, ITH/ITL/LTH/LTL draw tags.</p>
                            </div>
                        </div>

                        <label class="chart-canvas-toggle">
                            <span class="chart-canvas-toggle-icon bg-sky-500/10 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="2.5" /></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Show levels on chart</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Master switch for all six swing levels</span>
                            </span>
                            <input type="checkbox" data-chart-levels-enabled class="chart-prop-switch" aria-label="Show swing levels on chart" />
                        </label>

                        @php
                            $levelGroups = [
                                ['title' => 'Short-Term', 'hint' => 'Minor swings · dots + level lines', 'types' => [
                                    ['key' => 'STH', 'name' => 'Short-Term High', 'color' => '#f08080', 'label' => 'STH', 'placeholder' => 'Optional tag'],
                                    ['key' => 'STL', 'name' => 'Short-Term Low', 'color' => '#3cb371', 'label' => 'STL', 'placeholder' => 'Optional tag'],
                                ]],
                                ['title' => 'Intermediate-Term', 'hint' => 'Structure tags · ITH / ITL', 'types' => [
                                    ['key' => 'ITH', 'name' => 'Intermediate High', 'color' => '#1e90ff', 'label' => 'ITH', 'placeholder' => 'Tag text'],
                                    ['key' => 'ITL', 'name' => 'Intermediate Low', 'color' => '#ff7f50', 'label' => 'ITL', 'placeholder' => 'Tag text'],
                                ]],
                                ['title' => 'Long-Term', 'hint' => 'Major structure tags · LTH / LTL', 'types' => [
                                    ['key' => 'LTH', 'name' => 'Long-Term High', 'color' => '#dc143c', 'label' => 'LTH', 'placeholder' => 'Tag text'],
                                    ['key' => 'LTL', 'name' => 'Long-Term Low', 'color' => '#228b22', 'label' => 'LTL', 'placeholder' => 'Tag text'],
                                ]],
                            ];
                        @endphp

                        @foreach ($levelGroups as $group)
                            <section data-chart-levels-group="{{ $group['title'] }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="chart-prop-label">{{ $group['title'] }}</span>
                                    <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">{{ $group['hint'] }}</span>
                                </div>
                                <div class="mt-1.5 space-y-1.5">
                                    @foreach ($group['types'] as $type)
                                        <div class="chart-fvg-row chart-level-card" data-chart-level-row="{{ $type['key'] }}">
                                            <div class="chart-fvg-row-top">
                                                <input type="color" class="chart-fvg-color-input" data-chart-levels-color="{{ $type['key'] }}" value="{{ $type['color'] }}" title="Change {{ $type['name'] }} color" aria-label="{{ $type['name'] }} color" />
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="text-[11px] font-black tracking-wide text-slate-800 dark:text-slate-100">{{ $type['key'] }}</span>
                                                        <span class="chart-level-count" data-chart-levels-count="{{ $type['key'] }}">0</span>
                                                        <span class="truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">{{ $type['name'] }}</span>
                                                    </div>
                                                </div>
                                                <label class="chart-level-toggle" title="{{ $type['key'] }} marker">
                                                    <span>Mark</span>
                                                    <input type="checkbox" class="chart-prop-switch" data-chart-levels-mark="{{ $type['key'] }}" aria-label="Show {{ $type['key'] }} marker" checked />
                                                </label>
                                                <label class="chart-level-toggle" title="{{ $type['key'] }} line">
                                                    <span>Line</span>
                                                    <input type="checkbox" class="chart-prop-switch" data-chart-levels-line="{{ $type['key'] }}" aria-label="Show {{ $type['key'] }} line" checked />
                                                </label>
                                            </div>
                                            <div class="chart-fvg-label-row">
                                                <span class="chart-fvg-label-caption">Label</span>
                                                <input type="text" class="chart-fvg-label-input" data-chart-levels-label="{{ $type['key'] }}" value="{{ $type['label'] }}" maxlength="24" placeholder="{{ $type['placeholder'] }}" aria-label="{{ $type['name'] }} label text" autocomplete="off" spellcheck="false" />
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach

                        <section data-chart-levels-used>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Used levels</span>
                                <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Swept · grey style</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-slate-500/10 text-slate-600 dark:bg-slate-500/15 dark:text-slate-300">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6.5" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Grey out used levels</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Broken / swept levels turn grey; active levels keep their type color</span>
                                    </span>
                                    <input type="checkbox" data-chart-levels-grey-used class="chart-prop-switch" aria-label="Grey out used levels" checked />
                                </label>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-slate-500/10 text-slate-600 dark:bg-slate-500/15 dark:text-slate-300">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="2.5" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Show used levels</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Show or hide broken (swept) swing levels</span>
                                    </span>
                                    <input type="checkbox" data-chart-levels-show-used class="chart-prop-switch" aria-label="Show used levels" checked />
                                </label>
                                <div class="chart-fvg-used-grid">
                                    <label class="chart-fvg-field">
                                        <span class="chart-fvg-field-caption">Used color</span>
                                        <input type="color" class="chart-fvg-color-input chart-fvg-used-color" data-chart-levels-used-color value="#64748b" aria-label="Used level color" title="Used level color" />
                                    </label>
                                    <label class="chart-fvg-field flex-1">
                                        <span class="chart-fvg-field-caption">Used label text</span>
                                        <input type="text" class="chart-fvg-label-input" data-chart-levels-used-label value="Used" maxlength="24" placeholder="Used" aria-label="Used level label text" autocomplete="off" spellcheck="false" />
                                    </label>
                                </div>
                            </div>
                        </section>

                        <section>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Display</span>
                                <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Overlay style</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <div class="chart-fvg-opacity">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="chart-prop-label">Line &amp; marker opacity</span>
                                        <span data-chart-levels-opacity-value class="text-[10px] font-black tabular-nums text-sky-600 dark:text-sky-400">100%</span>
                                    </div>
                                    <input type="range" class="chart-fvg-range" data-chart-levels-opacity min="20" max="100" step="1" value="100" aria-label="Levels line and marker opacity" />
                                </div>
                            </div>
                        </section>

                    </div>

                    <x-slot:footer>
                        <div class="flex w-full items-center gap-2">
                            <button type="button" data-chart-levels-reset
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white text-[11px] font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                                Reset defaults
                            </button>
                            <button type="button" @click="$store.popup.close('chart-levels')"
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 text-[11px] font-black text-white shadow-md shadow-sky-500/20 transition hover:brightness-105">
                                Done
                            </button>
                        </div>
                    </x-slot:footer>
                </x-popup>
            </div>

            {{-- FVG & imbalances: ported from the MT5 SMC Visual Engine (Imbalance.mqh / ImbalanceRenderer.mqh) --}}
            <div data-chart-fvg-panel>
                <x-popup name="chart-fvg" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md shadow-amber-500/25">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="5.5" height="14" rx="1.4" /><rect x="15" y="5" width="5.5" height="14" rx="1.4" /><path d="M9 9h6M9 15h6" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 id="chart-fvg-title" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">FVG &amp; imbalances</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">BISI · SIBI · IFVG · VI</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-fvg')" aria-label="Close FVG settings"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props chart-fvg-panel space-y-3.5">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-amber-500/15 bg-amber-50/70 px-3 py-2.5 dark:border-amber-500/20 dark:bg-amber-500/10">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-amber-600 shadow-sm ring-1 ring-amber-500/15 dark:bg-slate-900 dark:text-amber-400 dark:ring-amber-500/20">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="5.5" height="14" rx="1.4" /><rect x="15" y="5" width="5.5" height="14" rx="1.4" /><path d="M9 9h6M9 15h6" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p data-chart-fvg-summary class="text-[11px] font-bold text-slate-700 dark:text-slate-200">0 zones · 0 loaded candles</p>
                                <p class="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Auto-detects on every loaded candle and follows live updates. Soft boxes mark each gap; toggles pick which types stay visible.</p>
                            </div>
                        </div>

                        <label class="chart-canvas-toggle">
                            <span class="chart-canvas-toggle-icon bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="2.5" /></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Show FVG zones on chart</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Master switch for all fair value gaps &amp; imbalances</span>
                            </span>
                            <input type="checkbox" data-chart-fvg-enabled class="chart-prop-switch" aria-label="Show FVG zones on chart" />
                        </label>

                        @php
                            $fvgGroups = [
                                ['title' => 'Standard FVG', 'hint' => '3-candle gaps · BISI / SIBI', 'types' => [
                                    ['key' => 'FVG_BULL', 'code' => 'BISI', 'name' => 'Bullish FVG', 'tag' => 'FVG [Buy]', 'color' => '#089981', 'checked' => true],
                                    ['key' => 'FVG_BEAR', 'code' => 'SIBI', 'name' => 'Bearish FVG', 'tag' => 'FVG [Sell]', 'color' => '#dc3232', 'checked' => true],
                                ]],
                                ['title' => 'Inversion FVG', 'hint' => 'Flip zones · IFVG', 'types' => [
                                    ['key' => 'IFVG_BULL', 'code' => 'IFVG-B', 'name' => 'IFVG Support', 'tag' => 'IFVG [Support]', 'color' => '#00bfff', 'checked' => true],
                                    ['key' => 'IFVG_BEAR', 'code' => 'IFVG-S', 'name' => 'IFVG Resistance', 'tag' => 'IFVG [Resist]', 'color' => '#ff4500', 'checked' => true],
                                ]],
                                ['title' => 'Volume Imbalance', 'hint' => 'Body gap · wicks overlap', 'types' => [
                                    ['key' => 'VOL_IMB', 'code' => 'VI', 'name' => 'Volume Imbalance', 'tag' => 'VI', 'color' => '#708090', 'checked' => false],
                                ]],
                            ];
                        @endphp

                        @foreach ($fvgGroups as $group)
                            <section data-chart-fvg-group="{{ $group['title'] }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="chart-prop-label">{{ $group['title'] }}</span>
                                    <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">{{ $group['hint'] }}</span>
                                </div>
                                <div class="mt-1.5 space-y-1.5">
                                    @foreach ($group['types'] as $type)
                                        <div class="chart-fvg-row" data-chart-fvg-row="{{ $type['key'] }}">
                                            <div class="chart-fvg-row-top">
                                                <input type="color" class="chart-fvg-color-input" data-chart-fvg-color="{{ $type['key'] }}" value="{{ $type['color'] }}" title="Change {{ $type['name'] }} color" aria-label="{{ $type['name'] }} color" />
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="text-[11px] font-black tracking-wide text-slate-800 dark:text-slate-100">{{ $type['code'] }}</span>
                                                        <span class="chart-level-count" data-chart-fvg-count="{{ $type['key'] }}">0</span>
                                                        <span class="truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">{{ $type['name'] }}</span>
                                                    </div>
                                                </div>
                                                <label class="chart-level-toggle" title="Show {{ $type['tag'] }}">
                                                    <span>Show</span>
                                                    <input type="checkbox" class="chart-prop-switch" data-chart-fvg-type="{{ $type['key'] }}" aria-label="Show {{ $type['tag'] }}" @checked($type['checked']) />
                                                </label>
                                            </div>
                                            <div class="chart-fvg-label-row">
                                                <span class="chart-fvg-label-caption">Label</span>
                                                <input type="text" class="chart-fvg-label-input" data-chart-fvg-label="{{ $type['key'] }}" value="{{ $type['tag'] }}" maxlength="24" placeholder="Text on chart" aria-label="{{ $type['name'] }} label text" autocomplete="off" spellcheck="false" />
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach

                        <section data-chart-fvg-used>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Used zones</span>
                                <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Mitigated · grey style</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-slate-500/10 text-slate-600 dark:bg-slate-500/15 dark:text-slate-300">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6.5" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Grey out used zones</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Mitigated standard FVG turns grey; inverted IFVG keeps its type color</span>
                                    </span>
                                    <input type="checkbox" data-chart-fvg-grey-used class="chart-prop-switch" aria-label="Grey out used zones" checked />
                                </label>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-slate-500/10 text-slate-600 dark:bg-slate-500/15 dark:text-slate-300">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="2.5" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Show used zones</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Show or hide mitigated standard FVGs</span>
                                    </span>
                                    <input type="checkbox" data-chart-fvg-show-used class="chart-prop-switch" aria-label="Show used zones" checked />
                                </label>
                                <div class="chart-fvg-used-grid">
                                    <label class="chart-fvg-field">
                                        <span class="chart-fvg-field-caption">Used color</span>
                                        <input type="color" class="chart-fvg-color-input chart-fvg-used-color" data-chart-fvg-used-color value="#64748b" aria-label="Used zone color" title="Used zone color" />
                                    </label>
                                    <label class="chart-fvg-field flex-1">
                                        <span class="chart-fvg-field-caption">Used label text</span>
                                        <input type="text" class="chart-fvg-label-input" data-chart-fvg-used-label value="Used" maxlength="24" placeholder="Used" aria-label="Used zone label text" autocomplete="off" spellcheck="false" />
                                    </label>
                                </div>
                            </div>
                        </section>

                        <section>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Display</span>
                                <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">MQL overlays</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <div class="chart-fvg-opacity">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="chart-prop-label">Fill opacity</span>
                                        <span data-chart-fvg-fill-opacity-value class="text-[10px] font-black tabular-nums text-amber-600 dark:text-amber-400">14%</span>
                                    </div>
                                    <input type="range" class="chart-fvg-range" data-chart-fvg-fill-opacity min="4" max="60" step="1" value="14" aria-label="FVG fill opacity" />
                                </div>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18" stroke-dasharray="3 3" /><path d="M6 7v10M18 7v10" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">50% C.E. midline</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Consequent Encroachment dotted line at zone midpoint</span>
                                    </span>
                                    <input type="checkbox" data-chart-fvg-midline class="chart-prop-switch" aria-label="Show 50% C.E. midline" />
                                </label>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8L4 5Z" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Unmitigated only</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Hide filled zones · IFVG zones are mitigated by definition</span>
                                    </span>
                                    <input type="checkbox" data-chart-fvg-unmitigated class="chart-prop-switch" aria-label="Show unmitigated zones only" />
                                </label>
                            </div>
                        </section>
                    </div>

                    <x-slot:footer>
                        <div class="flex w-full items-center gap-2">
                            <button type="button" data-chart-fvg-reset
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white text-[11px] font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                                Reset defaults
                            </button>
                            <button type="button" @click="$store.popup.close('chart-fvg')"
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 text-[11px] font-black text-white shadow-md shadow-amber-500/20 transition hover:brightness-105">
                                Done
                            </button>
                        </div>
                    </x-slot:footer>
                </x-popup>
            </div>

            {{-- SMC blocks: ported from the MT5 SMC Visual Engine (OrderBlocks.mqh / OrderBlockRenderer.mqh) --}}
            <div data-chart-blocks-panel>
                <x-popup name="chart-blocks" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-violet-500 to-purple-600 text-white shadow-md shadow-violet-500/25">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4" width="17" height="5" rx="1.3" /><rect x="3.5" y="10" width="11" height="5" rx="1.3" /><rect x="3.5" y="16" width="14" height="5" rx="1.3" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 id="chart-blocks-title" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">SMC blocks</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">OB · BB · RB structure</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-blocks')" aria-label="Close blocks settings"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props chart-blocks-panel space-y-3.5">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-violet-500/15 bg-violet-50/70 px-3 py-2.5 dark:border-violet-500/20 dark:bg-violet-500/10">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-violet-600 shadow-sm ring-1 ring-violet-500/15 dark:bg-slate-900 dark:text-violet-400 dark:ring-violet-500/20">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4" width="17" height="5" rx="1.3" /><rect x="3.5" y="10" width="11" height="5" rx="1.3" /><rect x="3.5" y="16" width="14" height="5" rx="1.3" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p data-chart-blocks-summary class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Blocks hidden · 0 loaded candles</p>
                                <p class="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Auto-detects on every loaded candle and follows live updates. Transparent glass boxes with labels inside and a 50% mean threshold midline.</p>
                            </div>
                        </div>

                        <label class="chart-canvas-toggle">
                            <span class="chart-canvas-toggle-icon bg-violet-500/10 text-violet-600 dark:bg-violet-500/15 dark:text-violet-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="2.5" /></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Show blocks on chart</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Master switch for order blocks, breakers &amp; rejection blocks</span>
                            </span>
                            <input type="checkbox" data-chart-blocks-enabled class="chart-prop-switch" aria-label="Show blocks on chart" />
                        </label>

                        @php
                            $blockGroups = [
                                ['title' => 'Order Block', 'hint' => 'Validated OB · demand / supply', 'types' => [
                                    ['key' => 'OB_BULL', 'code' => 'OB-D', 'name' => 'Bullish OB', 'tag' => 'OB [Demand]', 'color' => '#089981', 'checked' => true],
                                    ['key' => 'OB_BEAR', 'code' => 'OB-S', 'name' => 'Bearish OB', 'tag' => 'OB [Supply]', 'color' => '#dc3232', 'checked' => true],
                                ]],
                                ['title' => 'Breaker Block', 'hint' => 'OB flip · support / resistance', 'types' => [
                                    ['key' => 'BREAKER_BULL', 'code' => 'BB-S', 'name' => 'Bullish Breaker', 'tag' => 'BB [Support]', 'color' => '#00bfff', 'checked' => true],
                                    ['key' => 'BREAKER_BEAR', 'code' => 'BB-R', 'name' => 'Bearish Breaker', 'tag' => 'BB [Resist]', 'color' => '#ff4500', 'checked' => true],
                                ]],
                                ['title' => 'Rejection Block', 'hint' => 'Wick absorption · opt-in', 'types' => [
                                    ['key' => 'REJECT_BULL', 'code' => 'RB-D', 'name' => 'Bullish Rejection', 'tag' => 'RB [Wick Demand]', 'color' => '#9370db', 'checked' => false],
                                    ['key' => 'REJECT_BEAR', 'code' => 'RB-S', 'name' => 'Bearish Rejection', 'tag' => 'RB [Wick Supply]', 'color' => '#9932cc', 'checked' => false],
                                ]],
                            ];
                        @endphp

                        @foreach ($blockGroups as $group)
                            <section data-chart-blocks-group="{{ $group['title'] }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="chart-prop-label">{{ $group['title'] }}</span>
                                    <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">{{ $group['hint'] }}</span>
                                </div>
                                <div class="mt-1.5 space-y-1.5">
                                    @foreach ($group['types'] as $type)
                                        <div class="chart-fvg-row chart-blocks-row" data-chart-blocks-row="{{ $type['key'] }}">
                                            <div class="chart-fvg-row-top">
                                                <input type="color" class="chart-fvg-color-input" data-chart-blocks-color="{{ $type['key'] }}" value="{{ $type['color'] }}" title="Change {{ $type['name'] }} color" aria-label="{{ $type['name'] }} color" />
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="shrink-0 whitespace-nowrap text-[11px] font-black tracking-wide text-slate-800 dark:text-slate-100">{{ $type['code'] }}</span>
                                                        <span class="chart-level-count shrink-0" data-chart-blocks-count="{{ $type['key'] }}">0</span>
                                                        <span class="truncate text-[10px] font-medium text-slate-400 dark:text-slate-500">{{ $type['name'] }}</span>
                                                    </div>
                                                </div>
                                                <label class="chart-level-toggle" title="Show {{ $type['tag'] }}">
                                                    <span>Show</span>
                                                    <input type="checkbox" class="chart-prop-switch" data-chart-blocks-type="{{ $type['key'] }}" aria-label="Show {{ $type['tag'] }}" @checked($type['checked']) />
                                                </label>
                                            </div>
                                            <div class="chart-fvg-label-row">
                                                <span class="chart-fvg-label-caption">Label</span>
                                                <input type="text" class="chart-fvg-label-input" data-chart-blocks-label="{{ $type['key'] }}" value="{{ $type['tag'] }}" maxlength="24" placeholder="Text on chart" aria-label="{{ $type['name'] }} label text" autocomplete="off" spellcheck="false" />
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach

                        <section data-chart-blocks-used>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Used blocks</span>
                                <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Mitigated · grey style</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-slate-500/10 text-slate-600 dark:bg-slate-500/15 dark:text-slate-300">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12.5 9.5 18 20 6.5" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Grey out used blocks</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Mitigated OB / RB turns grey; breaker blocks are active flipped zones and keep their color</span>
                                    </span>
                                    <input type="checkbox" data-chart-blocks-grey-used class="chart-prop-switch" aria-label="Grey out used blocks" checked />
                                </label>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-slate-500/10 text-slate-600 dark:bg-slate-500/15 dark:text-slate-300">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z" /><circle cx="12" cy="12" r="2.5" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Show used blocks</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Show or hide mitigated order &amp; rejection blocks</span>
                                    </span>
                                    <input type="checkbox" data-chart-blocks-show-used class="chart-prop-switch" aria-label="Show used blocks" checked />
                                </label>
                                <div class="chart-fvg-used-grid">
                                    <label class="chart-fvg-field">
                                        <span class="chart-fvg-field-caption">Used color</span>
                                        <input type="color" class="chart-fvg-color-input chart-fvg-used-color" data-chart-blocks-used-color value="#64748b" aria-label="Used block color" title="Used block color" />
                                    </label>
                                    <label class="chart-fvg-field flex-1">
                                        <span class="chart-fvg-field-caption">Used label text</span>
                                        <input type="text" class="chart-fvg-label-input" data-chart-blocks-used-label value="Used" maxlength="24" placeholder="Used" aria-label="Used block label text" autocomplete="off" spellcheck="false" />
                                    </label>
                                </div>
                            </div>
                        </section>

                        <section>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Display</span>
                                <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">MQL overlays</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <div class="chart-fvg-opacity">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="chart-prop-label">Fill opacity</span>
                                        <span data-chart-blocks-fill-opacity-value class="text-[10px] font-black tabular-nums text-violet-600 dark:text-violet-400">14%</span>
                                    </div>
                                    <input type="range" class="chart-fvg-range" data-chart-blocks-fill-opacity min="4" max="60" step="1" value="14" aria-label="Block fill opacity" />
                                </div>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-violet-500/10 text-violet-600 dark:bg-violet-500/15 dark:text-violet-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18" stroke-dasharray="3 3" /><path d="M6 7v10M18 7v10" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">50% mean threshold midline</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Dotted line at each block midpoint (Mean)</span>
                                    </span>
                                    <input type="checkbox" data-chart-blocks-midline class="chart-prop-switch" aria-label="Show 50% mean threshold midline" />
                                </label>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-violet-500/10 text-violet-600 dark:bg-violet-500/15 dark:text-violet-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16l-6 7v6l-4 2v-8L4 5Z" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Unmitigated only</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Hide filled zones · mirror MQL filter (hides mitigated blocks)</span>
                                    </span>
                                    <input type="checkbox" data-chart-blocks-unmitigated class="chart-prop-switch" aria-label="Show unmitigated blocks only" />
                                </label>
                            </div>
                        </section>
                    </div>

                    <x-slot:footer>
                        <div class="flex w-full items-center gap-2">
                            <button type="button" data-chart-blocks-reset
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white text-[11px] font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                                Reset defaults
                            </button>
                            <button type="button" @click="$store.popup.close('chart-blocks')"
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-violet-500 to-purple-600 text-[11px] font-black text-white shadow-md shadow-violet-500/20 transition hover:brightness-105">
                                Done
                            </button>
                        </div>
                    </x-slot:footer>
                </x-popup>
            </div>

            {{-- Moving averages: multiple SMA / EMA overlays with full per-line customization --}}
            <div data-chart-ma-panel>
                <x-popup name="chart-ma" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-rose-500 to-pink-600 text-white shadow-md shadow-rose-500/25">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 16.5c2.3 0 3.4-1.6 4.6-4.1 1.3-2.8 2.7-6.9 5.1-6.9s3.8 4.1 5.1 6.9c1.2 2.5 2.3 4.1 4.6 4.1" /><path d="M3 7.5h4.5M16.5 7.5H21" opacity=".45" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 id="chart-ma-title" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Moving averages</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">SMA · EMA · multiple overlays</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-ma')" aria-label="Close moving averages settings"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props chart-ma-panel space-y-3">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-rose-500/15 bg-rose-50/70 px-3 py-2.5 dark:border-rose-500/20 dark:bg-rose-500/10">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-rose-600 shadow-sm ring-1 ring-rose-500/15 dark:bg-slate-900 dark:text-rose-400 dark:ring-rose-500/20">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 16.5c2.3 0 3.4-1.6 4.6-4.1 1.3-2.8 2.7-6.9 5.1-6.9s3.8 4.1 5.1 6.9c1.2 2.5 2.3 4.1 4.6 4.1" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p data-chart-ma-summary class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Moving averages hidden · 0 loaded candles</p>
                                <p class="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Har loaded candle par calculate hota hai aur live updates + replay steps ke saath auto-refresh. Settings is device par save rehti hain.</p>
                            </div>
                        </div>

                        <label class="chart-canvas-toggle">
                            <span class="chart-canvas-toggle-icon bg-rose-500/10 text-rose-600 dark:bg-rose-500/15 dark:text-rose-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 16.5c2.3 0 3.4-1.6 4.6-4.1 1.3-2.8 2.7-6.9 5.1-6.9s3.8 4.1 5.1 6.9c1.2 2.5 2.3 4.1 4.6 4.1" /></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Show moving averages on chart</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Master switch — sabhi configured MA lines ek saath hide / show</span>
                            </span>
                            <input type="checkbox" data-chart-ma-enabled class="chart-prop-switch" aria-label="Show moving averages on chart" />
                        </label>

                        <div class="chart-ma-toolbar">
                            <div class="min-w-0">
                                <span class="chart-prop-label">Overlays</span>
                                <p class="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Ek se zyada averages — har line ka apna type, period, source aur style.</p>
                            </div>
                            <button type="button" data-chart-ma-add class="chart-ma-add" aria-label="Add moving average" title="Add another moving average">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                                <span>Add MA</span>
                            </button>
                        </div>

                        <div data-chart-ma-empty hidden class="chart-ma-empty">
                            <span class="chart-ma-empty-icon">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 16.5c2.3 0 3.4-1.6 4.6-4.1 1.3-2.8 2.7-6.9 5.1-6.9s3.8 4.1 5.1 6.9c1.2 2.5 2.3 4.1 4.6 4.1" /></svg>
                            </span>
                            <span>Koi moving average add nahi hai — <strong>Add MA</strong> par click karke SMA ya EMA overlay banayein.</span>
                        </div>

                        <div data-chart-ma-list class="chart-ma-list"></div>
                    </div>

                    <x-slot:footer>
                        <div class="flex w-full items-center gap-2">
                            <button type="button" data-chart-ma-reset
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white text-[11px] font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                                <x-heroicon-o-arrow-path class="h-3.5 w-3.5" />
                                Reset defaults
                            </button>
                            <button type="button" @click="$store.popup.close('chart-ma')"
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-rose-500 to-pink-600 text-[11px] font-black text-white shadow-md shadow-rose-500/20 transition hover:brightness-105">
                                <x-heroicon-o-check class="h-4 w-4" />
                                Done
                            </button>
                        </div>
                    </x-slot:footer>
                </x-popup>
            </div>

            {{-- Auto Fibonacci: latest N closed candles high/low + levels, zones and saved templates --}}
            <div data-chart-fib-panel>
                <x-popup name="chart-auto-fib" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md shadow-amber-500/25">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16M4 9h16M4 13h16M4 17h16M4 21h16" /><path d="M8 3v19" opacity=".5" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 id="chart-auto-fib-title" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Auto Fibonacci</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Source timeframe · combined OHLC</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-auto-fib')" aria-label="Close Auto Fibonacci settings"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props chart-fib-panel space-y-3">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-amber-500/15 bg-amber-50/70 px-3 py-2.5 dark:border-amber-500/20 dark:bg-amber-500/10">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-amber-600 shadow-sm ring-1 ring-amber-500/15 dark:bg-slate-900 dark:text-amber-400 dark:ring-amber-500/20">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16M4 9h16M4 13h16M4 17h16M4 21h16" /><path d="M8 3v19" opacity=".5" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p data-chart-fib-summary class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Auto Fibonacci hidden · latest closed 1 candle</p>
                                <p data-chart-fib-ohlc class="chart-fib-ohlc-line">Combined OHLC — data load hone par yahan dikhega</p>
                                <p class="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Sirf latest closed candles use hote hain — forming candle ignore. Source timeframe chart se same ya higher ho sakta hai; live ticks aur replay par auto-refresh.</p>
                            </div>
                        </div>

                        <label class="chart-canvas-toggle">
                            <span class="chart-canvas-toggle-icon bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 10h16M4 14h16M4 18h16" /><path d="M8 4v16" opacity=".5" /></svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Show Auto Fibonacci on chart</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Master switch — levels, zones aur H/L markers ek saath</span>
                            </span>
                            <input type="checkbox" data-chart-fib-enabled class="chart-prop-switch" aria-label="Show Auto Fibonacci on chart" />
                        </label>

                        <section class="chart-fib-section">
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Quick templates</span>
                                <span class="chart-fib-hint">One click ready setups</span>
                            </div>
                            <div data-chart-fib-templates class="chart-fib-template-chips"></div>
                            <div class="chart-fib-template-save">
                                <input type="text" data-chart-fib-template-name maxlength="32" placeholder="Save template… e.g. Golden 5m" aria-label="Template name" class="chart-fib-input" />
                                <button type="button" data-chart-fib-save-template class="chart-fib-save-btn" title="Save current settings as a reusable template">
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h11l3 3v13H5V4Z" /><path d="M8 4v5h7V4M8 20v-6h8v6" /></svg>
                                    <span>Save</span>
                                </button>
                            </div>
                            <p data-chart-fib-template-message class="chart-fib-template-message" hidden></p>
                        </section>

                        <section class="chart-fib-section">
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Anchor range</span>
                                <span class="chart-fib-hint">Closed candles only</span>
                            </div>
                            <div class="chart-fib-grid-2">
                                <label class="chart-fib-field">
                                    <span>Source timeframe</span>
                                    <select data-chart-fib-source-timeframe aria-label="Fibonacci source timeframe" class="chart-fib-select">
                                        <option value="chart">Chart timeframe</option>
                                    </select>
                                </label>
                                <label class="chart-fib-field">
                                    <span>Lookback candles</span>
                                    <input type="number" data-chart-fib-lookback min="1" max="500" step="1" value="1" inputmode="numeric" aria-label="Lookback closed candles" class="chart-fib-input chart-fib-number" />
                                </label>
                            </div>
                            <div class="chart-fib-quick-lookbacks" role="group" aria-label="Quick lookback candles">
                                @foreach ([1, 3, 5, 10, 20, 50, 100, 200] as $lookback)
                                    <button type="button" data-chart-fib-lookback-chip="{{ $lookback }}" aria-pressed="{{ $lookback === 1 ? 'true' : 'false' }}" class="chart-fib-lookback-chip{{ $lookback === 1 ? ' is-active' : '' }}">{{ $lookback }}</button>
                                @endforeach
                            </div>
                            <div class="chart-fib-grid-2">
                                <label class="chart-fib-field">
                                    <span>Fib anchor pair</span>
                                    <select data-chart-fib-anchor-mode aria-label="Fibonacci anchor pair mode" class="chart-fib-select">
                                        <option value="auto">Auto (direction H/L)</option>
                                        <option value="manual">Manual OHLC pair</option>
                                    </select>
                                </label>
                                <label class="chart-fib-field">
                                    <span>Extend lines</span>
                                    <select data-chart-fib-extend-mode aria-label="Fibonacci line extension" class="chart-fib-select">
                                        <option value="chart">Full chart width</option>
                                        <option value="range">Anchor range only</option>
                                        <option value="custom">Extend right (bars)</option>
                                    </select>
                                </label>
                            </div>
                            <div data-chart-fib-pair-wrap class="chart-fib-pair-wrap" hidden>
                                <div class="chart-fib-grid-2">
                                    <label class="chart-fib-field">
                                        <span>From (A · 100%)</span>
                                        <select data-chart-fib-from-field aria-label="Fibonacci anchor from OHLC field" class="chart-fib-select">
                                            <option value="open">Open</option>
                                            <option value="high">High</option>
                                            <option value="low" selected>Low</option>
                                            <option value="close">Close</option>
                                        </select>
                                    </label>
                                    <label class="chart-fib-field">
                                        <span>To (B · 0%)</span>
                                        <select data-chart-fib-to-field aria-label="Fibonacci anchor to OHLC field" class="chart-fib-select">
                                            <option value="open">Open</option>
                                            <option value="high" selected>High</option>
                                            <option value="low">Low</option>
                                            <option value="close">Close</option>
                                        </select>
                                    </label>
                                </div>
                                <p class="chart-fib-pair-note">Formula: 0% = To (B), 100% = From (A). Combined N candles ka OHLC use hota hai — O = first candle open, H = max high, L = min low, C = last candle close.</p>
                            </div>
                            <div class="chart-fib-grid-2">
                                <div data-chart-fib-extend-bars-wrap hidden>
                                    <label class="chart-fib-field">
                                        <span>Right extension (bars)</span>
                                        <input type="number" data-chart-fib-extend-bars min="1" max="200" step="1" value="20" inputmode="numeric" aria-label="Right extension bars" class="chart-fib-input chart-fib-number" />
                                    </label>
                                </div>
                                <label class="chart-fib-field">
                                    <span>Label position</span>
                                    <select data-chart-fib-label-side aria-label="Fibonacci label position" class="chart-fib-select">
                                        <option value="right">Right edge</option>
                                        <option value="left">Left edge</option>
                                    </select>
                                </label>
                            </div>
                            <div class="chart-fib-toggles">
                                <label class="chart-fib-toggle-row">
                                    <input type="checkbox" data-chart-fib-swing-line checked />
                                    <span>Anchor connector line</span>
                                </label>
                                <label class="chart-fib-toggle-row">
                                    <input type="checkbox" data-chart-fib-swing-markers checked />
                                    <span>Anchor markers</span>
                                </label>
                            </div>
                        </section>

                        <section class="chart-fib-section">
                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <span class="chart-prop-label">Fibonacci levels</span>
                                    <p class="mt-0.5 text-[9px] font-medium text-slate-400 dark:text-slate-500">Ratio, label, colour, style, width, price/ratio tag — sab editable.</p>
                                </div>
                                <button type="button" data-chart-fib-add-level class="chart-fib-add-btn" aria-label="Add Fibonacci level" title="Add custom Fibonacci level">
                                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                                    <span>Level</span>
                                </button>
                            </div>
                            <div class="chart-fib-label-controls">
                                <label class="chart-fib-toggle-row chart-fib-label-master">
                                    <input type="checkbox" data-chart-fib-show-labels checked />
                                    <span>All labels</span>
                                </label>
                                <label class="chart-fib-toggle-row">
                                    <input type="checkbox" data-chart-fib-show-ratios checked />
                                    <span>Ratio</span>
                                </label>
                                <label class="chart-fib-toggle-row">
                                    <input type="checkbox" data-chart-fib-show-prices checked />
                                    <span>Price</span>
                                </label>
                            </div>
                            <div data-chart-fib-levels-empty hidden class="chart-fib-empty">Koi Fib level enabled nahi — <strong>Level</strong> par click karke add karein.</div>
                            <div data-chart-fib-levels-list class="chart-fib-list"></div>
                        </section>

                        <section class="chart-fib-section">
                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <span class="chart-prop-label">Zones</span>
                                    <p class="mt-0.5 text-[9px] font-medium text-slate-400 dark:text-slate-500">Golden Zone, OTE, Scalp ya custom fill zones — ratio range + opacity.</p>
                                </div>
                                <button type="button" data-chart-fib-add-zone class="chart-fib-add-btn" aria-label="Add Fibonacci zone" title="Add custom zone">
                                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
                                    <span>Zone</span>
                                </button>
                            </div>
                            <div data-chart-fib-zones-empty hidden class="chart-fib-empty">Koi zone nahi — <strong>Zone</strong> add karein ya Golden Zone template apply karein.</div>
                            <div data-chart-fib-zones-list class="chart-fib-list"></div>
                        </section>
                    </div>

                    <x-slot:footer>
                        <div class="flex w-full items-center gap-2">
                            <button type="button" data-chart-fib-reset
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white text-[11px] font-bold text-slate-600 transition hover:bg-slate-50 hover:text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                                <x-heroicon-o-arrow-path class="h-3.5 w-3.5" />
                                Reset defaults
                            </button>
                            <button type="button" @click="$store.popup.close('chart-auto-fib')"
                                    class="flex h-8 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 text-[11px] font-black text-white shadow-md shadow-amber-500/20 transition hover:brightness-105">
                                <x-heroicon-o-check class="h-4 w-4" />
                                Done
                            </button>
                        </div>
                    </x-slot:footer>
                </x-popup>
            </div>

            {{-- Chart Replay: date jump + bar-close replay with synchronized multi-timeframe forming candle --}}
            <div data-chart-replay-panel>
                <x-popup name="chart-replay" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-md shadow-amber-500/25">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4.5v15l14-7.5-14-7.5Z" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Chart replay</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Date jump · synchronized timeframes</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-replay')" aria-label="Close replay"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props space-y-3.5 p-3.5">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-amber-500/15 bg-amber-50/70 px-3 py-2.5 dark:border-amber-500/20 dark:bg-amber-500/10">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-amber-600 shadow-sm ring-1 ring-amber-500/15 dark:bg-slate-900 dark:text-amber-400 dark:ring-amber-500/20">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><path d="M12 7.5V12l3 2" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p data-chart-replay-range class="text-[11px] font-bold text-slate-700 dark:text-slate-200">History range load ho raha hai…</p>
                                <p class="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Replay sirf completed candles reveal karta hai — Time par 1m base se (seconds timeframes 1s candles se, higher timeframe current candle revealed candles se banta hai), Ticks/Range par raw tick bars se. Koi future data nahi.</p>
                            </div>
                        </div>

                        <div class="block">
                            <span class="mb-1.5 block text-[10px] font-black tracking-wide text-slate-500 uppercase dark:text-slate-400">Replay from (<span data-chart-replay-tz-label>UTC</span>) <span class="font-bold normal-case tracking-normal text-slate-400 dark:text-slate-500">· Time: seconds / minutes+ · Ticks/Range: seconds + ms</span></span>
                            <div class="flex items-center gap-2">
                                <input type="datetime-local" step="60" data-chart-replay-at
                                       class="h-9 min-w-0 flex-1 rounded-xl border border-slate-200 bg-slate-50 px-2.5 text-[11px] font-bold text-slate-700 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100" />
                                <div data-chart-replay-ms-wrap class="flex shrink-0 items-center gap-1" hidden>
                                    <input type="number" data-chart-replay-ms min="0" max="999" step="1" value="0" aria-label="Replay milliseconds"
                                           class="h-9 w-[4.8rem] rounded-xl border border-slate-200 bg-slate-50 px-2 text-[11px] font-bold text-slate-700 outline-none focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100" />
                                    <span class="text-[10px] font-bold text-slate-400 dark:text-slate-500">ms</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-start gap-2">
                            <p data-chart-replay-availability class="chart-replay-availability" role="status" aria-live="polite" hidden></p>
                            <button type="button" data-chart-replay-use-nearest hidden
                                    class="h-7 shrink-0 cursor-pointer rounded-lg border border-amber-300 bg-amber-50 px-2 text-[10px] font-bold text-amber-800 transition hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-300">Use nearest</button>
                        </div>

                        <p data-chart-replay-type-note class="chart-replay-note" hidden></p>

                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button" data-chart-replay-quick="oldest" class="h-7 rounded-lg border border-slate-200 bg-white px-2 text-[10px] font-bold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">Oldest</button>
                            <button type="button" data-chart-replay-quick="1y" class="h-7 rounded-lg border border-slate-200 bg-white px-2 text-[10px] font-bold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">1Y ago</button>
                            <button type="button" data-chart-replay-quick="latest" class="h-7 rounded-lg border border-slate-200 bg-white px-2 text-[10px] font-bold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">Latest</button>
                        </div>

                        <p data-chart-replay-error class="hidden rounded-xl border border-rose-200 bg-rose-50 px-2.5 py-2 text-[10px] font-bold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300" role="alert"></p>

                        <p class="text-[10px] leading-relaxed font-medium text-slate-400 dark:text-slate-500">
                            Replay paused state me start hota hai. Play dabao ya Step se agla bar aage badho. Time replay seconds se lekar months/years tak har timeframe par chalta hai (seconds timeframes 1s candles se); Ticks/Range replay milliseconds precision par (seconds + ms).
                        </p>
                    </div>

                    <x-slot:footer>
                        <button type="button" data-chart-replay-start
                                class="flex h-9 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 text-[11px] font-black text-white shadow-md shadow-amber-500/20 transition hover:brightness-105 disabled:cursor-not-allowed disabled:opacity-50">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4.5v15l14-7.5-14-7.5Z" /></svg>
                            Start replay at this candle
                        </button>
                    </x-slot:footer>
                </x-popup>
            </div>

            {{-- Go to date & time: jump the chart straight to a wall-clock date/time interpreted in the active chart timezone --}}
            <div data-chart-goto-popup>
                <x-popup name="chart-goto" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 text-white shadow-md shadow-sky-500/25">
                                <x-heroicon-o-calendar-days class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Go to date &amp; time</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Chart timezone ke hisaab se</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-goto')" aria-label="Close go to date and time"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props space-y-3 p-3.5">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-sky-500/15 bg-sky-50/70 px-3 py-2.5 dark:border-sky-500/20 dark:bg-sky-500/10">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-sky-600 shadow-sm ring-1 ring-sky-500/15 dark:bg-slate-900 dark:text-sky-400 dark:ring-sky-500/20">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><path d="M12 7.5V12l3 2" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p data-chart-goto-hint class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Selected timezone me date &amp; time choose karo — chart automatically wahan slide karega.</p>
                                <p class="mt-1 text-[10px] font-bold text-sky-700 dark:text-sky-300">Chart timezone: <span data-chart-goto-tz>UTC</span></p>
                            </div>
                        </div>

                        <label class="block">
                            <span class="mb-1.5 block text-[10px] font-black tracking-wide text-slate-500 uppercase dark:text-slate-400">Date &amp; time</span>
                            <input type="datetime-local" step="60" data-chart-goto-at aria-label="Go to date and time"
                                   class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 text-[12px] font-bold text-slate-700 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100" />
                        </label>

                        <p data-chart-goto-error class="hidden rounded-xl border border-rose-200 bg-rose-50 px-2.5 py-2 text-[10px] font-bold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300" role="alert"></p>

                        <p class="text-[10px] leading-relaxed font-medium text-slate-400 dark:text-slate-500">
                            Time chart ke active timezone me interpret hota hai. History load karni ho to chart seedha us time ke aas-paas ki candles le aata hai aur nearest available candle par focus karta hai.
                        </p>
                    </div>

                    <x-slot:footer>
                        <button type="button" data-chart-goto-submit
                                class="flex h-9 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 text-[11px] font-black text-white shadow-md shadow-sky-500/20 transition hover:brightness-105 disabled:cursor-not-allowed disabled:opacity-50">
                            <x-heroicon-o-arrow-right class="h-3.5 w-3.5" />
                            <span data-chart-goto-submit-label>Go to time</span>
                        </button>
                    </x-slot:footer>
                </x-popup>
            </div>

            @include('livewire.common.chart.partials.quick-ring')

            {{-- Canvas settings: opened from the header settings icon or by right-clicking the chart (browser context menu disabled) --}}
            <div data-chart-canvas-settings>
                <x-popup name="chart-canvas-settings" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-md shadow-emerald-500/25">
                                <x-heroicon-o-cog-6-tooth class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Canvas settings</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Live overlays · candle appearance</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-canvas-settings')" aria-label="Close canvas settings"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-props chart-canvas-settings space-y-4">
                        <div class="flex items-start gap-2.5 rounded-2xl border border-emerald-500/15 bg-emerald-50/70 px-3 py-2.5 dark:border-emerald-500/20 dark:bg-emerald-500/10">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-emerald-600 shadow-sm ring-1 ring-emerald-500/15 dark:bg-slate-900 dark:text-emerald-400 dark:ring-emerald-500/20">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 3.5h6a2 2 0 0 1 2 2V9h3.5a2 2 0 0 1 2 2v2a2 2 0 0 1-2 2H17v3.5a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V15H3.5a2 2 0 0 1-2-2v-2a2 2 0 0 1 2-2H7V5.5a2 2 0 0 1 2-2Z" /><path d="M12 9v6M9 12h6" /></svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Header icon or right-click opens canvas settings</p>
                                <p class="mt-0.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Changes save automatically on this device.</p>
                            </div>
                        </div>

                        <section>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Live overlays</span>
                                <span class="chart-prop-badge">Real-time</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3.2 2" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Candle timer</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Progress ring + time left until candle close</span>
                                    </span>
                                    <input type="checkbox" data-chart-canvas-setting="showTimer" class="chart-prop-switch" aria-label="Show candle timer" />
                                </label>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h14m0 0-3-3m3 3-3 3M20 16H6m0 0 3-3m-3 3 3 3" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Spread</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Live bid-ask spread in the quote card</span>
                                    </span>
                                    <input type="checkbox" data-chart-canvas-setting="showSpread" class="chart-prop-switch" aria-label="Show spread" />
                                </label>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-teal-500/10 text-teal-600 dark:bg-teal-500/15 dark:text-teal-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5m0 0-4.5 4.5M12 5l4.5 4.5" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Ask price</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Green ask line and price axis tag</span>
                                    </span>
                                    <input type="checkbox" data-chart-canvas-setting="showAsk" class="chart-prop-switch" aria-label="Show ask price" />
                                </label>
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-rose-500/10 text-rose-600 dark:bg-rose-500/15 dark:text-rose-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14m0 0-4.5-4.5M12 19l4.5-4.5" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Bid price</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Red bid line and price axis tag</span>
                                    </span>
                                    <input type="checkbox" data-chart-canvas-setting="showBid" class="chart-prop-switch" aria-label="Show bid price" />
                                </label>
                            </div>
                        </section>

                        <section>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Display</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-sky-500/10 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">OHLC legend</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Show the O H L C strip under the toolbar</span>
                                    </span>
                                    <input type="checkbox" data-chart-canvas-setting="showLegend" class="chart-prop-switch" aria-label="Show OHLC legend" />
                                </label>

                                <div class="rounded-xl border border-slate-200 bg-white p-2.5 dark:border-slate-700 dark:bg-slate-900">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-slate-700 dark:text-slate-200">
                                            <svg class="h-4 w-4 text-slate-400 dark:text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><path d="M12 7.5V12l3 2" /></svg>
                                            Timezone
                                        </span>
                                        <span class="text-[10px] font-medium text-slate-400 dark:text-slate-500">Axis · drawings · replay</span>
                                    </div>
                                    <select id="chart-canvas-timezone" data-chart-canvas-timezone aria-label="Chart timezone"
                                            class="chart-canvas-select mt-1.5 h-9 w-full cursor-pointer rounded-xl border border-slate-200 bg-slate-50 px-2.5 text-[11px] font-bold text-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"></select>
                                </div>
                            </div>
                        </section>

                        <section>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Quick ring</span>
                                <span class="chart-prop-badge">Tap menu</span>
                            </div>
                            <div class="mt-1.5 space-y-1.5">
                                <label class="chart-canvas-toggle">
                                    <span class="chart-canvas-toggle-icon bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="2.1" /><circle cx="12" cy="4.5" r="1.7" /><circle cx="18.4" cy="8.2" r="1.7" /><circle cx="18.4" cy="15.8" r="1.7" /><circle cx="12" cy="19.5" r="1.7" /><circle cx="5.6" cy="15.8" r="1.7" /><circle cx="5.6" cy="8.2" r="1.7" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Quick ring on chart tap</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Tap chart → radial tools &amp; timeframe menu</span>
                                    </span>
                                    <input type="checkbox" data-chart-quick-ring-enabled class="chart-prop-switch" aria-label="Enable quick ring" checked />
                                </label>

                                <button type="button" data-chart-quick-ring-customize
                                        class="flex w-full cursor-pointer items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-left transition hover:border-emerald-300 hover:bg-emerald-50/50 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-emerald-500/40 dark:hover:bg-emerald-500/10">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h9M17 7h3M4 17h3M11 17h9" /><circle cx="15" cy="7" r="2" /><circle cx="9" cy="17" r="2" /></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Customize quick ring</span>
                                        <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Tools, timeframes, ticks &amp; range — apni marji se choose karo</span>
                                    </span>
                                    <span class="inline-flex shrink-0 items-center gap-1">
                                        <span class="rounded-full bg-emerald-50 px-1.5 py-0.5 font-mono text-[10px] font-black text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300" data-chart-quick-ring-count>12</span>
                                        <svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                                    </span>
                                </button>
                            </div>
                        </section>

                        <section>
                            <div class="flex items-center justify-between gap-2">
                                <span class="chart-prop-label">Candle colors</span>
                                <span class="chart-prop-badge">Live preview</span>
                            </div>
                            <div class="mt-1.5 grid grid-cols-2 gap-1.5" role="group" aria-label="Candle color presets">
                                @foreach ([
                                    'classic' => ['label' => 'Classic', 'up' => '#10b981', 'down' => '#ef4444'],
                                    'mint' => ['label' => 'Mint', 'up' => '#2dd4bf', 'down' => '#fb7185'],
                                    'ocean' => ['label' => 'Ocean', 'up' => '#38bdf8', 'down' => '#f97316'],
                                    'violet' => ['label' => 'Violet', 'up' => '#8b5cf6', 'down' => '#f472b6'],
                                ] as $presetId => $preset)
                                    <button type="button" data-chart-canvas-preset="{{ $presetId }}" aria-pressed="false" title="{{ $preset['label'] }} candle colors" class="chart-canvas-preset">
                                        <span class="flex items-center -space-x-1">
                                            <span class="h-3.5 w-3.5 rounded-full ring-2 ring-white dark:ring-slate-900" style="background-color: {{ $preset['up'] }}"></span>
                                            <span class="h-3.5 w-3.5 rounded-full ring-2 ring-white dark:ring-slate-900" style="background-color: {{ $preset['down'] }}"></span>
                                        </span>
                                        <span>{{ $preset['label'] }}</span>
                                    </button>
                                @endforeach
                            </div>

                            <div class="mt-2 grid grid-cols-2 gap-2">
                                <label class="chart-canvas-color-card">
                                    <span class="flex items-center justify-between gap-2">
                                        <span class="chart-prop-row-label">Bullish</span>
                                        <span data-chart-canvas-color-value="up" class="font-mono text-[10px] font-bold tracking-wide text-slate-400 tabular-nums dark:text-slate-500">#10B981</span>
                                    </span>
                                    <span class="mt-2 flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2 py-1.5 dark:border-slate-700 dark:bg-slate-900">
                                        <input type="color" data-chart-canvas-color="up" aria-label="Bullish candle color" class="chart-canvas-color-input" />
                                        <span class="text-[10px] font-semibold text-slate-400 dark:text-slate-500">Pick color</span>
                                    </span>
                                </label>
                                <label class="chart-canvas-color-card">
                                    <span class="flex items-center justify-between gap-2">
                                        <span class="chart-prop-row-label">Bearish</span>
                                        <span data-chart-canvas-color-value="down" class="font-mono text-[10px] font-bold tracking-wide text-slate-400 tabular-nums dark:text-slate-500">#EF4444</span>
                                    </span>
                                    <span class="mt-2 flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2 py-1.5 dark:border-slate-700 dark:bg-slate-900">
                                        <input type="color" data-chart-canvas-color="down" aria-label="Bearish candle color" class="chart-canvas-color-input" />
                                        <span class="text-[10px] font-semibold text-slate-400 dark:text-slate-500">Pick color</span>
                                    </span>
                                </label>
                            </div>
                            <p class="mt-1.5 text-[10px] font-medium text-slate-400 dark:text-slate-500">Wicks and volume bars follow these colors. Presets or your own custom pair.</p>
                        </section>
                    </div>

                    <x-slot:footer>
                        <div class="flex w-full items-center justify-between gap-2">
                            <button type="button" data-chart-canvas-reset
                                    class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-bold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                                <x-heroicon-o-arrow-path class="h-3.5 w-3.5" />
                                Reset defaults
                            </button>
                            <button type="button" @click="$store.popup.close('chart-canvas-settings')"
                                    class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 text-[11px] font-bold text-white shadow-sm transition hover:bg-emerald-700">
                                <x-heroicon-o-check class="h-4 w-4" />
                                Done
                            </button>
                        </div>
                    </x-slot:footer>
                </x-popup>
            </div>

            {{-- Compact toolbar (phones / short landscape): Indicators sheet --}}
            <div data-chart-indicators-sheet>
                <x-popup name="chart-indicators" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 text-white shadow-md shadow-sky-500/25">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h9M17 7h3M4 17h3M11 17h9" /><circle cx="15" cy="7" r="2" /><circle cx="9" cy="17" r="2" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Indicators</h3>
                                <p class="mt-0.5 truncate text-[9px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Volume · Levels · FVG · Blocks · MA · Fib</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-indicators')" aria-label="Close indicators"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="space-y-2 p-3.5">
                        <button type="button" data-chart-volume-toggle data-chart-indicators-volume class="chart-sheet-row is-active" aria-label="Hide volume" title="Hide volume" aria-pressed="true">
                            <span class="chart-sheet-row__icon bg-sky-500/10 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20v-6M9 20V9M14 20v-8M19 20V5" /><path d="M3 20h18" /></svg>
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block text-[12px] font-bold text-slate-700 dark:text-slate-200">Volume</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Show or hide the volume histogram</span>
                            </span>
                            <span data-chart-indicator-state="volume" class="chart-sheet-state">On</span>
                        </button>

                        <button type="button" data-chart-indicators-open="levels" class="chart-sheet-row">
                            <span class="chart-sheet-row__icon bg-sky-500/10 text-sky-600 dark:bg-sky-500/15 dark:text-sky-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 3 7.5 12 12l9-4.5L12 3Z" /><path d="m3 12 9 4.5 9-4.5" /><path d="m3 16.5 9 4.5 9-4.5" /></svg>
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block text-[12px] font-bold text-slate-700 dark:text-slate-200">Levels</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">SMC swing levels — STH/STL, ITH/ITL, LTH/LTL</span>
                            </span>
                            <span data-chart-indicator-state="levels" class="chart-sheet-state">Off</span>
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                        </button>

                        <button type="button" data-chart-indicators-open="fvg" class="chart-sheet-row">
                            <span class="chart-sheet-row__icon bg-violet-500/10 text-violet-600 dark:bg-violet-500/15 dark:text-violet-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="5.5" height="14" rx="1.4" /><rect x="15" y="5" width="5.5" height="14" rx="1.4" /><path d="M9 9h6M9 15h6" /></svg>
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block text-[12px] font-bold text-slate-700 dark:text-slate-200">FVG</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Fair Value Gaps &amp; imbalances — BISI, SIBI, IFVG, VI</span>
                            </span>
                            <span data-chart-indicator-state="fvg" class="chart-sheet-state">Off</span>
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                        </button>

                        <button type="button" data-chart-indicators-open="blocks" class="chart-sheet-row">
                            <span class="chart-sheet-row__icon bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4" width="17" height="5" rx="1.3" /><rect x="3.5" y="10" width="11" height="5" rx="1.3" /><rect x="3.5" y="16" width="14" height="5" rx="1.3" /></svg>
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block text-[12px] font-bold text-slate-700 dark:text-slate-200">Blocks</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">SMC order blocks, breakers &amp; rejection blocks — OB, BB, RB</span>
                            </span>
                            <span data-chart-indicator-state="blocks" class="chart-sheet-state">Off</span>
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                        </button>

                        <button type="button" data-chart-indicators-open="ma" class="chart-sheet-row">
                            <span class="chart-sheet-row__icon bg-rose-500/10 text-rose-600 dark:bg-rose-500/15 dark:text-rose-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 16.5c2.3 0 3.4-1.6 4.6-4.1 1.3-2.8 2.7-6.9 5.1-6.9s3.8 4.1 5.1 6.9c1.2 2.5 2.3 4.1 4.6 4.1" /><path d="M3 7.5h4.5M16.5 7.5H21" opacity=".45" /></svg>
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block text-[12px] font-bold text-slate-700 dark:text-slate-200">Moving averages</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Multiple SMA / EMA overlays — period, source, colour &amp; style</span>
                            </span>
                            <span data-chart-indicator-state="ma" class="chart-sheet-state">Off</span>
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                        </button>

                        <button type="button" data-chart-indicators-open="fib" class="chart-sheet-row">
                            <span class="chart-sheet-row__icon bg-amber-500/10 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16M4 9h16M4 13h16M4 17h16M4 21h16" /><path d="M8 3v19" opacity=".5" /></svg>
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block text-[12px] font-bold text-slate-700 dark:text-slate-200">Auto Fibonacci</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Latest closed candles high/low — levels, zones, Golden Zone &amp; templates</span>
                            </span>
                            <span data-chart-indicator-state="fib" class="chart-sheet-state">Off</span>
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                        </button>
                    </div>
                </x-popup>
            </div>

            {{-- Compact toolbar (phones / short landscape): More chart tools sheet --}}
            <div data-chart-more-tools>
                <x-popup name="chart-more-tools" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-slate-700 to-slate-900 text-white shadow-md shadow-slate-900/25 dark:from-slate-600 dark:to-slate-800">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.7" /><circle cx="12" cy="12" r="1.7" /><circle cx="19" cy="12" r="1.7" /></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Chart tools</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Drawings · settings</p>
                            </div>
                            <button type="button" @click="$store.popup.close('chart-more-tools')" aria-label="Close chart tools"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="space-y-2 p-3.5">
                        <button type="button" data-chart-more-action="drawings" class="chart-sheet-row">
                            <span class="chart-sheet-row__icon bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12" /><circle cx="4" cy="6" r="1" /><circle cx="4" cy="12" r="1" /><circle cx="4" cy="18" r="1" /></svg>
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block text-[12px] font-bold text-slate-700 dark:text-slate-200">Drawings list</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Manage, select and delete saved drawings</span>
                            </span>
                            <span data-chart-more-drawings-count class="chart-sheet-state" hidden>0</span>
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                        </button>

                        <button type="button" data-chart-more-action="canvas-settings" class="chart-sheet-row">
                            <span class="chart-sheet-row__icon bg-slate-500/10 text-slate-600 dark:bg-slate-500/15 dark:text-slate-300">
                                <x-heroicon-o-cog-6-tooth class="h-4 w-4" />
                            </span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block text-[12px] font-bold text-slate-700 dark:text-slate-200">Canvas settings</span>
                                <span class="block text-[10px] font-medium text-slate-400 dark:text-slate-500">Candle timer, spread, OHLC legend, timezone &amp; colors</span>
                            </span>
                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 6l6 6-6 6" /></svg>
                        </button>
                    </div>
                </x-popup>
            </div>

            {{-- Instrument picker: shared x-popup drawer — right-side drawer on desktop, draggable bottom sheet on mobile --}}
            <div data-chart-instrument-popup>
                <x-popup name="chart-instrument-picker" :drawer="true" :mobile-sheet="true" size="md" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/20 dark:text-emerald-400">
                                <x-heroicon-o-magnifying-glass class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 id="modal-title-chart-instrument-picker" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Search markets</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Quick switch · currently <span data-chart-instrument-current class="text-emerald-700 dark:text-emerald-400">{{ $defaultInstrumentLabel }}</span></p>
                            </div>
                            <button type="button" data-chart-instrument-close @click="$store.popup.close('chart-instrument-picker')" aria-label="Close instrument picker" title="Close"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-instrument-sections">
                        <div data-chart-instrument-search-row class="chart-instrument-search-row">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20.5 20.5l-3.6-3.6" /></svg>
                            <input data-chart-instrument-search type="text" inputmode="search" autocomplete="off" spellcheck="false" placeholder="Search symbol, company or exchange…" aria-label="Search chart instrument" class="chart-instrument-search" />
                            <button type="button" data-chart-instrument-clear class="chart-instrument-clear hidden" aria-label="Clear search" title="Clear search">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
                            </button>
                            <kbd data-chart-instrument-kbd class="chart-instrument-kbd">Ctrl K</kbd>
                        </div>
                        <div data-chart-instrument-meta-row class="chart-instrument-meta-row">
                            <span data-chart-instrument-count class="chart-instrument-count" aria-live="polite">Loading markets…</span>
                            <span class="chart-instrument-hints" aria-hidden="true"><kbd>↑</kbd><kbd>↓</kbd> navigate <kbd>↵</kbd> select</span>
                        </div>
                        <div data-chart-instrument-sources-row class="chart-instrument-filter">
                            <span class="chart-instrument-filter__label">Market</span>
                            <div data-chart-instrument-chips class="chart-instrument-chips" role="group" aria-label="Filter instruments by provider"></div>
                        </div>
                        <div data-chart-instrument-types-row class="chart-instrument-filter">
                            <span class="chart-instrument-filter__label">Type</span>
                            <div data-chart-instrument-types class="chart-instrument-types" role="group" aria-label="Filter instruments by type"></div>
                        </div>
                        <div data-chart-instrument-list role="listbox" aria-label="Chart instruments" class="chart-instrument-list"></div>
                        <div data-chart-instrument-loading class="chart-instrument-loading hidden" role="status" aria-live="polite" aria-label="Loading markets" aria-hidden="true">
                            <div class="chart-instrument-loading__status">
                                <span class="chart-instrument-loading__spinner" aria-hidden="true"></span>
                                <span>Loading markets…</span>
                            </div>
                            <div class="chart-instrument-loading__filters" aria-hidden="true">
                                <div class="chart-instrument-loading__filter">
                                    <span class="chart-instrument-loading__label"></span>
                                    <div class="chart-instrument-loading__chips">
                                        <span class="chart-instrument-loading__chip"></span>
                                        <span class="chart-instrument-loading__chip"></span>
                                        <span class="chart-instrument-loading__chip"></span>
                                        <span class="chart-instrument-loading__chip"></span>
                                    </div>
                                </div>
                                <div class="chart-instrument-loading__filter">
                                    <span class="chart-instrument-loading__label"></span>
                                    <div class="chart-instrument-loading__chips">
                                        <span class="chart-instrument-loading__chip"></span>
                                        <span class="chart-instrument-loading__chip"></span>
                                        <span class="chart-instrument-loading__chip"></span>
                                        <span class="chart-instrument-loading__chip"></span>
                                    </div>
                                </div>
                            </div>
                            <div class="chart-instrument-loading__list" aria-hidden="true">
                                <span class="chart-instrument-loading__row"></span>
                                <span class="chart-instrument-loading__row"></span>
                                <span class="chart-instrument-loading__row"></span>
                                <span class="chart-instrument-loading__row"></span>
                            </div>
                        </div>
                        <button type="button" data-chart-instrument-more class="chart-instrument-more hidden">Show more</button>
                        <div data-chart-instrument-empty class="chart-instrument-empty hidden">
                            <span class="chart-instrument-empty__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7" /><path d="M20.5 20.5l-3.6-3.6" /><path d="M8.5 11h5" /></svg>
                            </span>
                            <p data-chart-instrument-empty-title class="chart-instrument-empty__title">No instruments found</p>
                            <p data-chart-instrument-empty-text class="chart-instrument-empty__text">Try a different symbol or clear the filters.</p>
                            <button type="button" data-chart-instrument-reset class="chart-instrument-empty__btn">Clear filters</button>
                        </div>
                    </div>
                </x-popup>
            </div>

            {{-- Timeframe picker: same x-popup drawer as drawing properties — right-side drawer on desktop, draggable bottom sheet on mobile --}}
            <div data-chart-timeframe-popup>
                <x-popup name="chart-timeframe-picker" :drawer="true" :mobile-sheet="true" size="sm" :title="false" :closable="false">
                    <x-slot:header>
                        <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/20 dark:text-emerald-400">
                                <x-heroicon-o-clock class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <h3 id="modal-title-chart-timeframe-picker" class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Timeframe</h3>
                                <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Currently <span data-chart-tf-current class="text-emerald-700 dark:text-emerald-400">{{ $defaultTimeframeLabel }}</span></p>
                            </div>
                            <button type="button" data-chart-tf-close @click="$store.popup.close('chart-timeframe-picker')" aria-label="Close timeframe picker" title="Close"
                                    class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                                <x-heroicon-o-x-mark class="h-4 w-4" />
                            </button>
                        </div>
                    </x-slot:header>

                    <div class="chart-tf-sections">
                        <section class="chart-tf-section chart-candle-type-section">
                            <p class="chart-tf-label">Candle type</p>
                            <div class="chart-candle-type-tabs" role="group" aria-label="Candle type">
                                <button type="button" data-chart-candle-type="time" aria-pressed="true" class="chart-candle-type-btn is-active">Time</button>
                                <button type="button" data-chart-candle-type="ticks" aria-pressed="false" class="chart-candle-type-btn">Ticks</button>
                                <button type="button" data-chart-candle-type="range" aria-pressed="false" class="chart-candle-type-btn">Range</button>
                            </div>
                        </section>

                        <div class="chart-candle-panel" data-chart-candle-panel="time">
                            @foreach ($tfPresetGroups as $groupLabel => $tokens)
                                <section class="chart-tf-section">
                                    <p class="chart-tf-label">{{ $groupLabel }}</p>
                                    <div class="chart-tf-grid" role="group" aria-label="{{ $groupLabel }} timeframes">
                                        @foreach ($tokens as $tf)
                                            <button type="button" data-chart-tf-preset="{{ $tf }}" aria-pressed="{{ $tf === $defaultTimeframe ? 'true' : 'false' }}" class="chart-tf-preset{{ $tf === $defaultTimeframe ? ' is-active' : '' }}">{{ $tf }}</button>
                                        @endforeach
                                    </div>
                                </section>
                            @endforeach

                            <section class="chart-tf-section">
                                <p class="chart-tf-label">Your custom</p>
                                <div data-chart-tf-saved-wrap class="hidden" hidden>
                                    <div data-chart-tf-saved class="chart-tf-saved-list"></div>
                                </div>
                                <p data-chart-tf-saved-empty class="chart-tf-empty">No saved custom timeframes yet — create one below.</p>
                            </section>

                            <section class="chart-tf-section chart-tf-custom">
                                <p class="chart-tf-label">Custom timeframe</p>
                                <p class="chart-tf-hint">Enter a number and choose Second / Minute / Hour / Day / Week / Month / Year — it is saved here for next time.</p>
                                <div class="chart-tf-custom-row">
                                    <input data-chart-tf-amount type="number" inputmode="numeric" min="1" max="9999" step="1" placeholder="e.g. 7" autocomplete="off" aria-label="Custom timeframe amount" class="chart-tf-input" />
                                    <div class="chart-tf-unit-wrap">
                                        <x-dropdown
                                            data-chart-tf-unit
                                            name="chart-tf-unit"
                                            :options="$tfCustomUnits"
                                            selected="m"
                                            size="sm"
                                            class="chart-tf-unit-btn"
                                        />
                                    </div>
                                    <button type="button" data-chart-tf-apply class="chart-tf-apply">Set</button>
                                </div>
                                <p data-chart-tf-error class="chart-tf-error" role="alert" aria-live="polite"></p>
                            </section>
                        </div>

                        <div class="chart-candle-panel" data-chart-candle-panel="ticks" hidden>
                            <section class="chart-tf-section">
                                <p class="chart-tf-label">Ticks per candle</p>
                                <p class="chart-tf-hint">Har candle itne raw broker ticks ke baad close hoti hai.</p>
                                <div class="chart-tf-grid chart-candle-size-grid" role="group" aria-label="Ticks per candle">
                                    @foreach ($tickPresets as $ticks)
                                        <button type="button" data-chart-candle-size="ticks" data-chart-candle-value="{{ $ticks }}" aria-pressed="false" class="chart-tf-preset chart-candle-size-preset">{{ $ticks }}</button>
                                    @endforeach
                                </div>
                            </section>

                            <section class="chart-tf-section">
                                <p class="chart-tf-label">Your custom</p>
                                <div data-chart-ticks-saved-wrap class="hidden" hidden>
                                    <div data-chart-ticks-saved class="chart-tf-saved-list"></div>
                                </div>
                                <p data-chart-ticks-saved-empty class="chart-tf-empty">No saved custom tick sizes yet — create one below.</p>
                            </section>

                            <section class="chart-tf-section chart-tf-custom">
                                <p class="chart-tf-label">Custom ticks</p>
                                <p class="chart-tf-hint">Apne hisaab se ticks per candle set karo — allowed <span data-chart-ticks-custom-limits class="font-bold text-emerald-700 dark:text-emerald-400">—</span>. Saved values next time ke liye yahin rehte hain.</p>
                                <div class="chart-tf-custom-row chart-tf-custom-row--single">
                                    <input data-chart-ticks-custom-input type="number" inputmode="numeric" min="5" max="5000" step="1" placeholder="e.g. 75" autocomplete="off" aria-label="Custom ticks per candle" class="chart-tf-input" />
                                    <button type="button" data-chart-ticks-custom-apply class="chart-tf-apply">Set</button>
                                </div>
                                <p data-chart-ticks-custom-error class="chart-tf-error" role="alert" aria-live="polite"></p>
                            </section>
                        </div>

                        <div class="chart-candle-panel" data-chart-candle-panel="range" hidden>
                            <section class="chart-tf-section">
                                <p class="chart-tf-label">Range size</p>
                                <p class="chart-tf-hint">Auto base range <span data-chart-range-base class="font-bold text-emerald-700 dark:text-emerald-400">—</span> · symbol digits &amp; price ke hisaab se adjust hota hai.</p>
                                <div class="chart-tf-grid chart-candle-size-grid" role="group" aria-label="Range candles">
                                    @foreach ($rangeMultipliers as $multiplier)
                                        <button type="button" data-chart-candle-size="range" data-chart-candle-multiplier="{{ $multiplier }}" aria-pressed="false" class="chart-tf-preset chart-candle-size-preset">{{ number_format($multiplier, 2) }}×</button>
                                    @endforeach
                                </div>
                            </section>

                            <section class="chart-tf-section">
                                <p class="chart-tf-label">Your custom</p>
                                <div data-chart-range-saved-wrap class="hidden" hidden>
                                    <div data-chart-range-saved class="chart-tf-saved-list"></div>
                                </div>
                                <p data-chart-range-saved-empty class="chart-tf-empty">No saved custom range sizes for this symbol yet — create one below.</p>
                            </section>

                            <section class="chart-tf-section chart-tf-custom">
                                <p class="chart-tf-label">Custom range size</p>
                                <p class="chart-tf-hint">Apni price distance (range) set karo — allowed <span data-chart-range-custom-limits class="font-bold text-emerald-700 dark:text-emerald-400">—</span> for this symbol. Saved values per symbol rehte hain.</p>
                                <div class="chart-tf-custom-row chart-tf-custom-row--single">
                                    <input data-chart-range-custom-input type="number" inputmode="decimal" step="any" placeholder="e.g. 1.500" autocomplete="off" aria-label="Custom range size" class="chart-tf-input" />
                                    <button type="button" data-chart-range-custom-apply class="chart-tf-apply">Set</button>
                                </div>
                                <p data-chart-range-custom-error class="chart-tf-error" role="alert" aria-live="polite"></p>
                            </section>
                        </div>
                    </div>
                </x-popup>
            </div>
        </div>
    </div>
</x-page-container>
