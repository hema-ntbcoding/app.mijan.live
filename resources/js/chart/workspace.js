import {
    CandlestickSeries,
    ColorType,
    CrosshairMode,
    HistogramSeries,
    LineStyle,
    createChart,
} from 'lightweight-charts';
import { fetchCandles } from './api';
import { isDark, palette } from './theme';

const INITIAL_LIMIT = 300;
const HISTORY_LIMIT = 300;
const LAZY_LOAD_THRESHOLD = 20;

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

/**
 * One chart workspace = toolbar + quote strip + lightweight-charts canvas.
 * Handles instrument / timeframe switching, lazy history loading, theme sync and fullscreen.
 */
export class ChartWorkspace {
    constructor(root) {
        this.root = root;
        this.config = JSON.parse(root.dataset.chartConfig || '{}');
        this.dataUrl = this.config.dataUrl || '/chart/data/candles';
        this.digits = 2;

        this.canvasEl = root.querySelector('[data-chart-canvas]');
        this.instrumentEl = root.querySelector('[data-chart-instrument]');
        this.tfButtons = Array.from(root.querySelectorAll('[data-chart-timeframe]'));
        this.customInput = root.querySelector('[data-chart-custom-timeframe]');
        this.customApply = root.querySelector('[data-chart-apply-custom]');
        this.quoteEl = root.querySelector('[data-chart-quote-content]');
        this.loadingEl = root.querySelector('[data-chart-loading]');
        this.errorEl = root.querySelector('[data-chart-error]');
        this.fsButton = root.querySelector('[data-chart-fullscreen]');
        this.fsExpandIcon = root.querySelector('[data-chart-fs-expand]');
        this.fsCollapseIcon = root.querySelector('[data-chart-fs-collapse]');

        this.instrument = this.instrumentEl?.value || this.config.default_instrument || null;
        this.timeframe = this.config.default_timeframe || '15m';

        this.candles = [];
        this.hasMore = false;
        this.loadingOlder = false;
        this.requestSeq = 0;
        this.abortController = null;
        this.expanded = false;

        this.onKeydown = (event) => {
            if (event.key === 'Escape' && this.expanded) {
                this.setExpanded(false);
            }
        };
        this.onFullscreenChange = () => {
            if (document.fullscreenElement !== this.root && !this.expanded) {
                this.updateFullscreenIcon(false);
            } else {
                this.updateFullscreenIcon(true);
            }
        };

        this.buildChart();
        this.bindEvents();
        this.syncToolbar();

        if (this.instrument) {
            this.loadInitial();
        } else {
            this.showError('Koi chart instrument available nahi hai. Pehle symbols seed karo ya dataset generate karo.');
        }
    }

    buildChart() {
        const p = palette(isDark());

        this.chart = createChart(this.canvasEl, {
            autoSize: true,
            layout: {
                background: { type: ColorType.Solid, color: 'transparent' },
                textColor: p.text,
                fontFamily: "'Instrument Sans', ui-sans-serif, system-ui, sans-serif",
                fontSize: 11,
                attributionLogo: false,
            },
            grid: {
                vertLines: { color: p.grid },
                horzLines: { color: p.grid },
            },
            rightPriceScale: {
                borderColor: p.border,
                scaleMargins: { top: 0.08, bottom: 0.26 },
            },
            timeScale: {
                borderColor: p.border,
                timeVisible: true,
                secondsVisible: false,
                rightOffset: 6,
                minBarSpacing: 1.5,
            },
            crosshair: {
                mode: CrosshairMode.Normal,
                vertLine: { color: p.crosshair, width: 1, style: LineStyle.Dashed, labelBackgroundColor: p.label },
                horzLine: { color: p.crosshair, width: 1, style: LineStyle.Dashed, labelBackgroundColor: p.label },
            },
            handleScroll: { mouseWheel: true, pressedMouseMove: true, horzTouchDrag: true, vertTouchDrag: false },
            handleScale: { axisPressedMouseMove: { time: true, price: true }, mouseWheel: true, pinch: true },
            localization: { priceFormatter: (price) => price.toFixed(this.digits) },
        });

        this.candleSeries = this.chart.addSeries(CandlestickSeries, {
            upColor: p.up,
            downColor: p.down,
            wickUpColor: p.wickUp,
            wickDownColor: p.wickDown,
            borderVisible: false,
            priceFormat: this.priceFormat(),
        });

        this.volumeSeries = this.chart.addSeries(HistogramSeries, {
            priceScaleId: 'volume',
            priceFormat: { type: 'volume' },
            lastValueVisible: false,
            priceLineVisible: false,
        });

        this.chart.priceScale('volume').applyOptions({ scaleMargins: { top: 0.82, bottom: 0 } });
    }

    priceFormat() {
        return { type: 'price', precision: this.digits, minMove: Math.pow(10, -this.digits) };
    }

    bindEvents() {
        this.instrumentEl?.addEventListener('change', () => {
            this.instrument = this.instrumentEl.value;
            this.loadInitial();
        });

        this.tfButtons.forEach((button) => {
            button.addEventListener('click', () => {
                this.timeframe = button.dataset.chartTimeframe;
                this.syncToolbar();
                this.loadInitial();
            });
        });

        const applyCustom = () => {
            const value = (this.customInput?.value || '').trim();

            if (!value) {
                return;
            }

            this.timeframe = value;
            this.syncToolbar();
            this.loadInitial();
        };

        this.customApply?.addEventListener('click', applyCustom);
        this.customInput?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                applyCustom();
            }
        });

        this.fsButton?.addEventListener('click', () => this.toggleFullscreen());
        document.addEventListener('fullscreenchange', this.onFullscreenChange);
        window.addEventListener('keydown', this.onKeydown);

        this.chart.timeScale().subscribeVisibleLogicalRangeChange((range) => {
            if (range && range.from < LAZY_LOAD_THRESHOLD) {
                this.loadOlder();
            }
        });

        this.themeObserver = new MutationObserver(() => this.applyTheme());
        this.themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    }

    syncToolbar() {
        const activeClasses = ['bg-emerald-500/10', 'text-emerald-700', 'ring-1', 'ring-emerald-500/30', 'dark:bg-emerald-500/15', 'dark:text-emerald-300'];

        this.tfButtons.forEach((button) => {
            const active = button.dataset.chartTimeframe === this.timeframe;

            activeClasses.forEach((cls) => button.classList.toggle(cls, active));
        });

        if (this.customInput && !this.tfButtons.some((b) => b.dataset.chartTimeframe === this.timeframe)) {
            this.customInput.value = this.timeframe;
        }
    }

    setLoading(show) {
        if (!this.loadingEl) {
            return;
        }

        this.loadingEl.classList.toggle('hidden', !show);
        this.loadingEl.classList.toggle('flex', show);
    }

    showError(message) {
        if (!this.errorEl) {
            return;
        }

        this.errorEl.textContent = message;
        this.errorEl.classList.remove('hidden');
    }

    hideError() {
        this.errorEl?.classList.add('hidden');
    }

    setDigits(digits) {
        const next = Number.isFinite(Number(digits)) ? Number(digits) : 2;

        if (next === this.digits) {
            return;
        }

        this.digits = next;
        this.candleSeries.applyOptions({ priceFormat: this.priceFormat() });
        this.chart.applyOptions({ localization: { priceFormatter: (price) => price.toFixed(this.digits) } });
    }

    async loadInitial() {
        if (!this.instrument) {
            return;
        }

        const seq = ++this.requestSeq;
        this.abortController?.abort();
        this.abortController = new AbortController();
        this.loadingOlder = false;
        this.setLoading(true);
        this.hideError();

        try {
            const payload = await fetchCandles(
                this.dataUrl,
                { instrument: this.instrument, timeframe: this.timeframe, limit: INITIAL_LIMIT },
                this.abortController.signal
            );

            if (seq !== this.requestSeq) {
                return;
            }

            this.hasMore = !!payload.has_more;
            this.candles = (payload.candles || []).map((candle) => ({ ...candle }));
            this.setDigits(payload.instrument?.digits ?? 2);
            this.renderQuote(payload);
            this.applySeriesData();
            this.focusRecent();
        } catch (error) {
            if (error.name === 'AbortError' || seq !== this.requestSeq) {
                return;
            }

            this.candles = [];
            this.hasMore = false;
            this.applySeriesData();
            this.quoteEl.textContent = '—';
            this.showError(error.message || 'Chart data load nahi ho paya.');
        } finally {
            if (seq === this.requestSeq) {
                this.setLoading(false);
            }
        }
    }

    focusRecent() {
        const len = this.candles.length;

        if (len === 0) {
            return;
        }

        const visible = Math.min(len, 140);
        this.chart.timeScale().setVisibleLogicalRange({ from: len - visible, to: len + 4 });
    }

    async loadOlder() {
        if (this.loadingOlder || !this.hasMore || this.candles.length === 0) {
            return;
        }

        const seq = this.requestSeq;
        const oldest = this.candles[0].time;
        this.loadingOlder = true;
        this.setLoading(true);

        try {
            const payload = await fetchCandles(this.dataUrl, {
                instrument: this.instrument,
                timeframe: this.timeframe,
                limit: HISTORY_LIMIT,
                before: oldest,
            });

            if (seq !== this.requestSeq) {
                return;
            }

            const older = (payload.candles || []).filter((candle) => candle.time < this.candles[0].time);

            if (older.length > 0) {
                const range = this.chart.timeScale().getVisibleLogicalRange();
                this.candles = [...older, ...this.candles];
                this.hasMore = !!payload.has_more;
                this.applySeriesData();

                if (range) {
                    this.chart.timeScale().setVisibleLogicalRange({
                        from: range.from + older.length,
                        to: range.to + older.length,
                    });
                }
            } else {
                this.hasMore = false;
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.showError(error.message || 'Older candles load nahi hui.');
            }
        } finally {
            this.loadingOlder = false;

            if (seq === this.requestSeq) {
                this.setLoading(false);
            }
        }
    }

    volumeData() {
        const p = palette(isDark());

        return this.candles.map((candle) => ({
            time: candle.time,
            value: candle.volume ?? 0,
            color: candle.close >= candle.open ? p.volumeUp : p.volumeDown,
        }));
    }

    applySeriesData() {
        this.candleSeries.setData(
            this.candles.map((candle) => ({
                time: candle.time,
                open: candle.open,
                high: candle.high,
                low: candle.low,
                close: candle.close,
            }))
        );
        this.volumeSeries.setData(this.volumeData());
    }

    renderQuote(payload) {
        if (!this.quoteEl) {
            return;
        }

        const instrument = payload.instrument || {};
        const last = payload.candles?.[payload.candles.length - 1];
        const d = this.digits;
        const sep = '<span class="text-slate-300 dark:text-slate-600">·</span>';
        const parts = [];

        parts.push(`<span class="font-black tracking-tight text-slate-800 dark:text-slate-100">${escapeHtml(instrument.code || '')}</span>`);

        if (instrument.source_name) {
            parts.push(`<span class="rounded-md bg-slate-200/70 px-1.5 py-0.5 text-[10px] font-bold tracking-wide uppercase text-slate-500 dark:bg-slate-700/60 dark:text-slate-300">${escapeHtml(instrument.source_name)}</span>`);
        }

        if (payload.quote) {
            const quote = payload.quote;
            parts.push(`<span>BID <b class="text-rose-600 dark:text-rose-400">${quote.bid.toFixed(d)}</b></span>`);
            parts.push(`<span>ASK <b class="text-emerald-600 dark:text-emerald-400">${quote.ask.toFixed(d)}</b></span>`);
            parts.push(`<span>SPREAD <b class="text-slate-700 dark:text-slate-200">${quote.spread.toFixed(d)}</b></span>`);
        } else if (last) {
            parts.push(`<span>LAST <b class="text-slate-800 dark:text-slate-100">${last.close.toFixed(d)}</b></span>`);
        }

        if (last) {
            const rising = last.close >= last.open;
            const tone = rising ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400';
            parts.push(`<span class="${tone}">${rising ? '▲' : '▼'} ${last.is_final ? 'CLOSED' : 'LIVE'}</span>`);
        }

        this.quoteEl.innerHTML = parts.join(sep);
    }

    applyTheme() {
        const p = palette(isDark());

        this.chart.applyOptions({
            layout: { textColor: p.text },
            grid: { vertLines: { color: p.grid }, horzLines: { color: p.grid } },
            rightPriceScale: { borderColor: p.border },
            timeScale: { borderColor: p.border },
            crosshair: {
                vertLine: { color: p.crosshair },
                horzLine: { color: p.crosshair },
            },
        });
        this.candleSeries.applyOptions({ upColor: p.up, downColor: p.down, wickUpColor: p.wickUp, wickDownColor: p.wickDown });
        this.volumeSeries.setData(this.volumeData());
    }

    toggleFullscreen() {
        if (document.fullscreenElement === this.root) {
            document.exitFullscreen?.();
            return;
        }

        if (this.expanded) {
            this.setExpanded(false);
            return;
        }

        if (typeof this.root.requestFullscreen === 'function') {
            this.root.requestFullscreen().catch(() => this.setExpanded(true));
        } else {
            this.setExpanded(true);
        }
    }

    setExpanded(on) {
        this.expanded = on;
        this.root.classList.toggle('is-expanded', on);
        document.documentElement.classList.toggle('chart-fullscreen-lock', on);
        this.updateFullscreenIcon(on);
    }

    updateFullscreenIcon(active) {
        this.fsExpandIcon?.classList.toggle('hidden', active);
        this.fsExpandIcon?.classList.toggle('flex', !active);
        this.fsCollapseIcon?.classList.toggle('hidden', !active);
        this.fsCollapseIcon?.classList.toggle('flex', active);
    }

    destroy() {
        this.abortController?.abort();
        this.themeObserver?.disconnect();
        window.removeEventListener('keydown', this.onKeydown);
        document.removeEventListener('fullscreenchange', this.onFullscreenChange);

        if (this.expanded) {
            document.documentElement.classList.remove('chart-fullscreen-lock');
        }

        if (document.fullscreenElement === this.root) {
            document.exitFullscreen?.().catch(() => {});
        }

        this.chart?.remove();
    }
}
