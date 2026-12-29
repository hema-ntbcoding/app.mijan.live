{{-- Quick ring — tap anywhere on the chart (Cursor tool) to open a radial quick menu of favourite tools & timeframes --}}
<div data-chart-quick-ring class="chart-quick-ring" hidden aria-hidden="true">
    <div data-chart-quick-ring-backdrop class="chart-quick-ring__backdrop"></div>
    <div data-chart-quick-ring-track class="chart-quick-ring__track" role="menu" aria-label="Quick tools ring">
        <span class="chart-quick-ring__orbit" aria-hidden="true"></span>
        <div data-chart-quick-ring-items class="chart-quick-ring__items"></div>
        <button type="button" data-chart-quick-ring-close class="chart-quick-ring__hub" aria-label="Close quick tools ring" title="Close quick ring">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
            <span class="chart-quick-ring__hub-label">Close</span>
        </button>
    </div>
</div>

<div data-chart-quick-ring-settings>
    <x-popup name="chart-quick-ring-settings" :drawer="true" :mobile-sheet="true" size="md" :title="false" :closable="false">
        <x-slot:header>
            <div class="flex items-center gap-2.5 border-b border-slate-100 bg-white px-3.5 pb-2.5 pt-7 sm:pt-2.5 dark:border-slate-800 dark:bg-slate-900">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-md shadow-emerald-500/25">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="2.2" /><circle cx="12" cy="5" r="2" /><circle cx="18.2" cy="8.4" r="2" /><circle cx="18.2" cy="15.6" r="2" /><circle cx="12" cy="19" r="2" /><circle cx="5.8" cy="15.6" r="2" /><circle cx="5.8" cy="8.4" r="2" /></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <h3 class="truncate text-sm font-black tracking-tight text-slate-800 dark:text-white">Quick ring</h3>
                    <p class="mt-0.5 truncate text-[10px] font-bold tracking-wide text-slate-400 uppercase dark:text-slate-500">Radial tap menu · tools &amp; timeframes</p>
                </div>
                <button type="button" @click="$store.popup.close('chart-quick-ring-settings')" aria-label="Close quick ring settings"
                        class="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                    <x-heroicon-o-x-mark class="h-4 w-4" />
                </button>
            </div>
        </x-slot:header>

        <div class="chart-quick-ring-settings space-y-4">
            <div class="flex items-start gap-2.5 rounded-2xl border border-emerald-500/15 bg-emerald-50/70 px-3 py-2.5 dark:border-emerald-500/20 dark:bg-emerald-500/10">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-emerald-600 shadow-sm ring-1 ring-emerald-500/15 dark:bg-slate-900 dark:text-emerald-400 dark:ring-emerald-500/20">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11.5 11 13.5 15.5 9" /><circle cx="12" cy="12" r="9" /></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Tap anywhere on the chart to open the ring</p>
                    <p class="mt-0.5 text-[10px] font-medium text-slate-500 dark:text-slate-400">Cursor tool active hone par single tap se ring usi point par khulti hai. Ring settings sirf is device par save hoti hain.</p>
                </div>
            </div>

            <label class="chart-canvas-toggle">
                <span class="chart-canvas-toggle-icon bg-emerald-500/10 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-400">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><circle cx="12" cy="4" r="1.3" fill="currentColor" stroke="none" /><circle cx="19.5" cy="16" r="1.3" fill="currentColor" stroke="none" /><circle cx="4.5" cy="16" r="1.3" fill="currentColor" stroke="none" /></svg>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-[11px] font-bold text-slate-700 dark:text-slate-200">Quick ring</span>
                    <span class="block text-[10px] font-medium text-slate-500 dark:text-slate-400">Chart tap par radial quick tools menu enable karo</span>
                </span>
                <input type="checkbox" data-chart-quick-ring-enabled class="chart-prop-switch" aria-label="Enable quick ring" checked />
            </label>

            <section>
                <div class="flex items-center justify-between gap-2">
                    <span class="chart-prop-label">Ring &amp; icon size</span>
                    <span class="chart-prop-badge">70% – 140%</span>
                </div>
                <p class="mt-1 text-[10px] font-medium text-slate-500 dark:text-slate-400">100% default hai — pehle se 20% compact. Ring ka radius aur icons/buttons ka size alag-alag adjust karo.</p>
                <div class="chart-quick-ring-settings__sizes mt-1.5">
                    <div class="chart-quick-ring-settings__size-row">
                        <div class="chart-quick-ring-settings__size-head">
                            <span class="chart-quick-ring-settings__size-name">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5" stroke-dasharray="2.5 2.5" /><circle cx="12" cy="12" r="2.2" /></svg>
                                Ring size
                            </span>
                            <output data-chart-quick-ring-ring-scale-value class="chart-quick-ring-settings__size-value" for="chart-quick-ring-ring-scale">100%</output>
                        </div>
                        <input id="chart-quick-ring-ring-scale" type="range" data-chart-quick-ring-ring-scale min="70" max="140" step="5" value="100" aria-label="Quick ring radius size percentage" />
                    </div>
                    <div class="chart-quick-ring-settings__size-row">
                        <div class="chart-quick-ring-settings__size-head">
                            <span class="chart-quick-ring-settings__size-name">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5" /><circle cx="12" cy="12" r="4.5" /><circle cx="12" cy="12" r="1.2" fill="currentColor" stroke="none" /></svg>
                                Icon &amp; button size
                            </span>
                            <output data-chart-quick-ring-icon-scale-value class="chart-quick-ring-settings__size-value" for="chart-quick-ring-icon-scale">100%</output>
                        </div>
                        <input id="chart-quick-ring-icon-scale" type="range" data-chart-quick-ring-icon-scale min="70" max="140" step="5" value="100" aria-label="Quick ring icon and button size percentage" />
                    </div>
                    <div class="chart-quick-ring-settings__size-footer">
                        <span class="chart-quick-ring-settings__size-note">Chhote screen par ring auto-fit hoti hai.</span>
                        <button type="button" data-chart-quick-ring-size-reset class="chart-quick-ring-settings__size-reset">
                            <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7" /><path d="M3 4v5h5" /></svg>
                            Reset sizes
                        </button>
                    </div>
                </div>
            </section>

            <section>
                <div class="flex items-center justify-between gap-2">
                    <span class="chart-prop-label">Ring items</span>
                    <span class="chart-prop-badge" data-chart-quick-ring-selected-count>12 / 16</span>
                </div>
                <p class="mt-1 text-[10px] font-medium text-slate-500 dark:text-slate-400">Ring me order aapke upar wale list se decide hota hai (1 = top / 12 o'clock, phir clockwise). Arrow buttons se reorder karo.</p>
                <div data-chart-quick-ring-selected-list class="chart-quick-ring-settings__selected mt-1.5"></div>
                <p data-chart-quick-ring-error class="chart-quick-ring-settings__error" hidden></p>
            </section>

            <section>
                <div class="flex items-center justify-between gap-2">
                    <span class="chart-prop-label">Drawing tools</span>
                    <span class="chart-prop-badge">All tools</span>
                </div>
                <p class="mt-1 text-[10px] font-medium text-slate-500 dark:text-slate-400">Tap a tool to add or remove it from the ring. Cursor, trend line, lines, positions, fib, shapes, pencil, pin, text, FVG zone aur candle marker — sab available hain.</p>
                <div data-chart-quick-ring-tools class="chart-quick-ring-settings__grid mt-1.5"></div>
            </section>

            <section>
                <div class="flex items-center justify-between gap-2">
                    <span class="chart-prop-label">Timeframes</span>
                    <span class="chart-prop-badge">Seconds → Years</span>
                </div>
                <p class="mt-1 text-[10px] font-medium text-slate-500 dark:text-slate-400">Standard timeframes — tap to add/remove.</p>
                <div data-chart-quick-ring-timeframes class="chart-quick-ring-settings__chips mt-1.5"></div>
                <div data-chart-quick-ring-saved-wrap class="mt-2" hidden>
                    <p class="text-[10px] font-bold text-slate-500 dark:text-slate-400">Saved custom timeframes</p>
                    <div data-chart-quick-ring-saved class="chart-quick-ring-settings__chips mt-1.5"></div>
                </div>
                <p class="mt-2.5 text-[10px] font-bold text-slate-500 dark:text-slate-400">Custom timeframe builder</p>
                <div class="chart-quick-ring-settings__builder">
                    <input type="number" data-chart-quick-ring-tf-amount inputmode="numeric" min="1" max="9999" step="1" placeholder="e.g. 90" autocomplete="off" aria-label="Custom timeframe amount" />
                    <select data-chart-quick-ring-tf-unit aria-label="Custom timeframe unit">
                        <option value="s">Seconds</option>
                        <option value="m" selected>Minutes</option>
                        <option value="h">Hours</option>
                        <option value="d">Days</option>
                        <option value="w">Weeks</option>
                        <option value="M">Months</option>
                        <option value="Y">Years</option>
                    </select>
                    <button type="button" data-chart-quick-ring-tf-add>+ Add to ring</button>
                </div>
                <p class="mt-1 text-[10px] font-medium text-slate-400 dark:text-slate-500">Examples: 90 Minutes = 90m, 2 Hours = 2h, 7 Seconds = 7s, 2 Days = 2D. Add karte hi ring item ban jayega aur saved custom list me bhi aa jayega.</p>
                <p data-chart-quick-ring-tf-error class="chart-quick-ring-settings__error" hidden></p>
            </section>

            <section>
                <div class="flex items-center justify-between gap-2">
                    <span class="chart-prop-label">Ticks &amp; Range</span>
                    <span class="chart-prop-badge">Candle types</span>
                </div>
                <p class="mt-1 text-[10px] font-medium text-slate-500 dark:text-slate-400">Ticks presets — tap to add/remove.</p>
                <div data-chart-quick-ring-ticks class="chart-quick-ring-settings__chips mt-1.5"></div>
                <p class="mt-2.5 text-[10px] font-medium text-slate-500 dark:text-slate-400">Range multipliers — tap to add/remove.</p>
                <div data-chart-quick-ring-ranges class="chart-quick-ring-settings__chips mt-1.5"></div>
                <p class="mt-2.5 text-[10px] font-bold text-slate-500 dark:text-slate-400">Custom ticks / range builder</p>
                <div class="chart-quick-ring-settings__builder">
                    <select data-chart-quick-ring-candle-kind aria-label="Custom candle chart type">
                        <option value="ticks">Ticks per candle</option>
                        <option value="range">Range multiplier</option>
                    </select>
                    <input type="number" data-chart-quick-ring-candle-value inputmode="decimal" step="any" placeholder="e.g. 75 or 1.5" autocomplete="off" aria-label="Custom ticks or range value" />
                    <button type="button" data-chart-quick-ring-candle-add>+ Add to ring</button>
                </div>
                <p class="mt-1 text-[10px] font-medium text-slate-400 dark:text-slate-500">Ticks: per-candle tick count (e.g. 75). Range: multiplier of the instrument auto base range (e.g. 1.5×).</p>
                <p data-chart-quick-ring-candle-error class="chart-quick-ring-settings__error" hidden></p>
            </section>
        </div>

        <x-slot:footer>
            <div class="flex w-full items-center justify-between gap-2">
                <button type="button" data-chart-quick-ring-reset
                        class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 text-[11px] font-bold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
                    <x-heroicon-o-arrow-path class="h-3.5 w-3.5" />
                    Reset defaults
                </button>
                <button type="button" @click="$store.popup.close('chart-quick-ring-settings')"
                        class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 text-[11px] font-bold text-white shadow-sm transition hover:bg-emerald-700">
                    <x-heroicon-o-check class="h-4 w-4" />
                    Done
                </button>
            </div>
        </x-slot:footer>
    </x-popup>
</div>
