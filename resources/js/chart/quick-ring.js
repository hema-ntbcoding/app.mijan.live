import { DRAWING_TOOLS } from './drawings/tools';

export const QUICK_RING_STORAGE_KEY = 'mijan:chart:quick-ring';
export const QUICK_RING_POPUP = 'chart-quick-ring-settings';
export const QUICK_RING_MAX_ITEMS = 16;
export const QUICK_RING_SIZE_MIN = 70;
export const QUICK_RING_SIZE_MAX = 140;
export const QUICK_RING_SIZE_STEP = 5;
export const QUICK_RING_DEFAULT_SCALE = 100;

// Defaults are 20% smaller than the original 142px orbit / 50px item / 18px icon.
const RING_BASE_RADIUS = 113.6;
const RING_BASE_ITEM = 40;
const RING_BASE_ITEM_COMPACT = 35.2;
const RING_BASE_ICON = 14.4;
const RING_BASE_GLYPH = 8.8;
const RING_BASE_LABEL = 5.8;
const RING_BASE_HUB_ICON = 12;
const RING_BASE_HUB_LABEL = 5.2;

export const QUICK_RING_DEFAULT_ITEMS = [
    'tool:price_range',
    'tool:horizontal_line',
    'tool:vertical_line',
    'tool:rectangle',
    'tool:circle',
    'tf:1m',
    'tf:5m',
    'tf:15m',
    'tf:1h',
    'tool:long_position',
    'tool:short_position',
    'tool:fib_retracement',
];

const TOOL_META = {
    cursor: { label: 'Cursor', ringLabel: 'Cursor', hint: 'Select, move or resize drawings' },
    brush: { label: 'Pencil', ringLabel: 'Pencil', hint: 'Freehand drawing' },
    pin_point: { label: 'Pin point', ringLabel: 'Pin', hint: 'Mark price, date & time' },
    trend_line: { label: 'Trend line', ringLabel: 'Trend', hint: 'Diagonal trendline' },
    horizontal_line: { label: 'Horizontal line', ringLabel: 'H-Line', hint: 'Support / resistance' },
    vertical_line: { label: 'Vertical line', ringLabel: 'V-Line', hint: 'Time marker' },
    price_range: { label: 'Price range', ringLabel: 'Range', hint: 'Measure price range' },
    long_position: { label: 'Long position', ringLabel: 'Long', hint: 'Entry, target & stop' },
    short_position: { label: 'Short position', ringLabel: 'Short', hint: 'Entry, target & stop' },
    fib_retracement: { label: 'Fib retracement', ringLabel: 'Fib', hint: 'Fibonacci levels' },
    rectangle: { label: 'Rectangle', ringLabel: 'Rect', hint: 'Supply / demand zone' },
    circle: { label: 'Ellipse', ringLabel: 'Circle', hint: 'Highlight a zone' },
    text: { label: 'Text note', ringLabel: 'Text', hint: 'Note on chart' },
    fvg_zone: { label: 'FVG zone', ringLabel: 'FVG', hint: 'Fair value gap' },
    candle_marker: { label: 'Candle marker', ringLabel: 'Candle', hint: 'Mark a candle pattern' },
};

const FALLBACK_TOOL_ICONS = {
    fvg_zone: '<rect x="4" y="4.5" width="5" height="5" rx="1.2" /><rect x="15" y="14.5" width="5" height="5" rx="1.2" /><path d="M9 7h6M9 17h6" />',
    candle_marker: '<path d="M7 5v3M7 16v3M17 4v2M17 18v2" /><rect x="5" y="8" width="4" height="8" rx="1" /><rect x="15" y="6" width="4" height="12" rx="1" />',
    cursor: '<path d="M5.5 4.5l12.5 6.2-5.4 1.6-1.6 5.4z" />',
};

const UNIT_NAMES = {
    s: ['Second', 'Seconds'],
    m: ['Minute', 'Minutes'],
    h: ['Hour', 'Hours'],
    d: ['Day', 'Days'],
    w: ['Week', 'Weeks'],
    M: ['Month', 'Months'],
    Y: ['Year', 'Years'],
};

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

function normalizeNumber(value) {
    return String(Math.round(Number(value) * 1e6) / 1e6);
}

function svgWrap(inner) {
    return `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${inner}</svg>`;
}

export class QuickRing {
    constructor(host) {
        this.host = host;
        this.root = host.root;
        this.canvasEl = host.canvasEl;
        this.layerEl = this.root.querySelector('[data-chart-quick-ring]');
        this.trackEl = this.root.querySelector('[data-chart-quick-ring-track]');
        this.itemsEl = this.root.querySelector('[data-chart-quick-ring-items]');
        this.backdropEl = this.root.querySelector('[data-chart-quick-ring-backdrop]');
        this.closeBtn = this.root.querySelector('[data-chart-quick-ring-close]');
        this.settingsEl = this.root.querySelector('[data-chart-quick-ring-settings]');
        this.panelEl = this.settingsEl?.querySelector('[x-ref="panel"]') || this.settingsEl;
        this.els = {
            selectedList: this.settingsEl?.querySelector('[data-chart-quick-ring-selected-list]') || null,
            selectedCount: this.settingsEl?.querySelector('[data-chart-quick-ring-selected-count]') || null,
            tools: this.settingsEl?.querySelector('[data-chart-quick-ring-tools]') || null,
            timeframes: this.settingsEl?.querySelector('[data-chart-quick-ring-timeframes]') || null,
            savedWrap: this.settingsEl?.querySelector('[data-chart-quick-ring-saved-wrap]') || null,
            savedTimeframes: this.settingsEl?.querySelector('[data-chart-quick-ring-saved]') || null,
            ticks: this.settingsEl?.querySelector('[data-chart-quick-ring-ticks]') || null,
            ranges: this.settingsEl?.querySelector('[data-chart-quick-ring-ranges]') || null,
            tfAmount: this.settingsEl?.querySelector('[data-chart-quick-ring-tf-amount]') || null,
            tfUnit: this.settingsEl?.querySelector('[data-chart-quick-ring-tf-unit]') || null,
            tfError: this.settingsEl?.querySelector('[data-chart-quick-ring-tf-error]') || null,
            candleKind: this.settingsEl?.querySelector('[data-chart-quick-ring-candle-kind]') || null,
            candleValue: this.settingsEl?.querySelector('[data-chart-quick-ring-candle-value]') || null,
            candleError: this.settingsEl?.querySelector('[data-chart-quick-ring-candle-error]') || null,
            error: this.settingsEl?.querySelector('[data-chart-quick-ring-error]') || null,
            ringScale: this.settingsEl?.querySelector('[data-chart-quick-ring-ring-scale]') || null,
            ringScaleValue: this.settingsEl?.querySelector('[data-chart-quick-ring-ring-scale-value]') || null,
            iconScale: this.settingsEl?.querySelector('[data-chart-quick-ring-icon-scale]') || null,
            iconScaleValue: this.settingsEl?.querySelector('[data-chart-quick-ring-icon-scale-value]') || null,
        };
        this.isOpen = false;
        this.ringItems = [];
        this.tapStart = null;
        this.closeTimer = null;
        this.state = this.loadState();

        this.onCanvasDown = (event) => this.handleCanvasPointerDown(event);
        this.onWindowMove = (event) => this.handleWindowPointerMove(event);
        this.onWindowUp = (event) => this.handleWindowPointerUp(event);
        this.onWindowCancel = () => {
            this.tapStart = null;
        };
        this.onWindowKeydown = (event) => {
            if (event.key === 'Escape' && this.isOpen) {
                event.preventDefault();
                event.stopPropagation();
                this.close();
            }
        };
        this.onWindowResize = () => {
            if (this.isOpen) {
                this.close();
            }
        };
        this.onSettingsClick = (event) => this.handleSettingsClick(event);
        this.onSettingsInput = (event) => this.handleSettingsInput(event);

        this.bind();
        this.applyEnabledUi();
        this.renderSettings();
    }

    bind() {
        this.canvasEl?.addEventListener('pointerdown', this.onCanvasDown);
        window.addEventListener('pointermove', this.onWindowMove, { passive: true });
        window.addEventListener('pointerup', this.onWindowUp, true);
        window.addEventListener('pointercancel', this.onWindowCancel, true);
        window.addEventListener('keydown', this.onWindowKeydown, true);
        window.addEventListener('resize', this.onWindowResize);
        this.backdropEl?.addEventListener('pointerdown', (event) => {
            event.preventDefault();
            event.stopPropagation();
            this.close();
        });
        this.closeBtn?.addEventListener('click', () => this.close());
        this.itemsEl?.addEventListener('click', (event) => {
            const button = event.target.closest?.('[data-chart-quick-ring-item]');

            if (button) {
                event.preventDefault();
                this.runItem(button.dataset.chartQuickRingItem);
            }
        });
        this.root.querySelectorAll('[data-chart-quick-ring-enabled]').forEach((input) => {
            input.addEventListener('change', () => this.setEnabled(input.checked));
        });
        this.root.querySelectorAll('[data-chart-quick-ring-customize]').forEach((button) => {
            button.addEventListener('click', (event) => {
                event.preventDefault();
                this.openSettings();
            });
        });
        this.panelEl?.addEventListener('click', this.onSettingsClick);
        this.panelEl?.addEventListener('input', this.onSettingsInput);
        this.panelEl?.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') {
                return;
            }

            if (event.target === this.els.tfAmount || event.target === this.els.tfUnit) {
                event.preventDefault();
                this.addCustomTimeframe();
            } else if (event.target === this.els.candleValue || event.target === this.els.candleKind) {
                event.preventDefault();
                this.addCustomCandle();
            }
        });
    }

    destroy() {
        clearTimeout(this.closeTimer);
        this.canvasEl?.removeEventListener('pointerdown', this.onCanvasDown);
        window.removeEventListener('pointermove', this.onWindowMove);
        window.removeEventListener('pointerup', this.onWindowUp, true);
        window.removeEventListener('pointercancel', this.onWindowCancel, true);
        window.removeEventListener('keydown', this.onWindowKeydown, true);
        window.removeEventListener('resize', this.onWindowResize);
        this.panelEl?.removeEventListener('click', this.onSettingsClick);
        this.panelEl?.removeEventListener('input', this.onSettingsInput);
        this.isOpen = false;
    }

    // ---------------------------------------------------------------- state & persistence

    resolveItems(ids) {
        const seen = new Set();
        const resolved = [];

        for (const raw of Array.isArray(ids) ? ids : []) {
            const item = this.parseItem(raw);

            if (item && !seen.has(item.id)) {
                seen.add(item.id);
                resolved.push(item.id);
            }
        }

        return resolved;
    }

    normalizeScale(value) {
        const numeric = Number(value);
        const fallback = QUICK_RING_DEFAULT_SCALE;

        if (!Number.isFinite(numeric)) {
            return fallback;
        }

        const stepped = Math.round(numeric / QUICK_RING_SIZE_STEP) * QUICK_RING_SIZE_STEP;

        return Math.min(QUICK_RING_SIZE_MAX, Math.max(QUICK_RING_SIZE_MIN, stepped));
    }

    scaleValue(value) {
        return this.normalizeScale(value) / 100;
    }

    loadState() {
        const fallback = {
            enabled: true,
            items: this.resolveItems(QUICK_RING_DEFAULT_ITEMS),
            ringScale: QUICK_RING_DEFAULT_SCALE,
            iconScale: QUICK_RING_DEFAULT_SCALE,
        };
        let raw = null;

        try {
            raw = JSON.parse(window.localStorage.getItem(QUICK_RING_STORAGE_KEY) || 'null');
        } catch (error) {
            raw = null;
        }

        if (!raw || typeof raw !== 'object') {
            return fallback;
        }

        const items = this.resolveItems(raw.items);

        return {
            enabled: raw.enabled !== false,
            items: items.length > 0 ? items.slice(0, QUICK_RING_MAX_ITEMS) : fallback.items,
            ringScale: this.normalizeScale(raw.ringScale),
            iconScale: this.normalizeScale(raw.iconScale),
        };
    }

    saveState() {
        try {
            window.localStorage.setItem(QUICK_RING_STORAGE_KEY, JSON.stringify(this.state));
        } catch (error) {
            // Storage unavailable — the ring still works for this session.
        }
    }

    setEnabled(enabled) {
        this.state.enabled = !!enabled;
        this.saveState();
        this.applyEnabledUi();

        if (!this.state.enabled) {
            this.close();
        }
    }

    applyEnabledUi() {
        this.root.querySelectorAll('[data-chart-quick-ring-enabled]').forEach((input) => {
            input.checked = this.state.enabled === true;
        });
        this.root.querySelectorAll('[data-chart-quick-ring-count]').forEach((el) => {
            el.textContent = String(this.state.items.length);
        });
        this.root.classList.toggle('is-quick-ring-enabled', this.state.enabled === true);
    }

    // ---------------------------------------------------------------- item parsing & display

    validToken(token) {
        return /^\d{1,4}[smMhHdDwWyY]$/.test(String(token ?? ''));
    }

    ticksLimits() {
        const cfg = this.host.timeframePicker?.candleTypesConfig?.ticks || {};

        return { enabled: cfg.enabled !== false, min: Number(cfg.min) || 1, max: Number(cfg.max) || 100000 };
    }

    rangeLimits() {
        const cfg = this.host.timeframePicker?.candleTypesConfig?.range || {};

        return { enabled: cfg.enabled !== false, min: Number(cfg.minMultiplier) || 0.01, max: Number(cfg.maxMultiplier) || 100 };
    }

    parseItem(raw) {
        if (typeof raw !== 'string' || !raw.includes(':')) {
            return null;
        }

        const separator = raw.indexOf(':');
        const kind = raw.slice(0, separator);
        const value = raw.slice(separator + 1);

        if (kind === 'tool') {
            if (value !== 'cursor' && !Object.prototype.hasOwnProperty.call(DRAWING_TOOLS, value)) {
                return null;
            }

            return { id: `tool:${value}`, type: 'tool', tool: value };
        }

        if (kind === 'tf') {
            const picker = this.host.timeframePicker;
            let token = value;

            try {
                token = picker?.resolveToken ? picker.resolveToken(value) : value;
            } catch (error) {
                return null;
            }

            if (!this.validToken(token)) {
                return null;
            }

            return { id: `tf:${token}`, type: 'timeframe', token };
        }

        if (kind === 'ticks') {
            const limits = this.ticksLimits();
            const size = Math.round(Number(value));

            if (!limits.enabled || !Number.isInteger(size) || size < limits.min || size > limits.max) {
                return null;
            }

            return { id: `ticks:${size}`, type: 'ticks', size };
        }

        if (kind === 'range') {
            const limits = this.rangeLimits();
            const multiplier = Number(value);

            if (!limits.enabled || !Number.isFinite(multiplier) || multiplier < limits.min || multiplier > limits.max) {
                return null;
            }

            return { id: `range:${normalizeNumber(multiplier)}`, type: 'range', multiplier: Math.round(multiplier * 1e6) / 1e6 };
        }

        return null;
    }

    toolIcon(tool) {
        const source = this.host.toolButtons?.find((button) => button.dataset.chartTool === tool)?.querySelector('svg');

        if (source) {
            return source.outerHTML;
        }

        return svgWrap(FALLBACK_TOOL_ICONS[tool] || '<circle cx="12" cy="12" r="7" /><path d="M12 8v8M8 12h8" />');
    }

    timeframeShortLabel(token) {
        const match = /^(\d+)([smMhHdDwWyY])$/.exec(String(token || ''));
        const unit = match?.[2];
        const names = unit ? UNIT_NAMES[unit] : null;
        const amount = match ? parseInt(match[1], 10) : 1;

        return names ? names[amount === 1 ? 0 : 1] : String(token || '');
    }

    isRangeActive(multiplier) {
        if (this.host.candleType !== 'range') {
            return false;
        }

        const picker = this.host.timeframePicker;
        const current = Number(this.host.candleSize);

        if (!picker?.rangeSizeForMultiplier || !Number.isFinite(current)) {
            return false;
        }

        return Math.abs(Number(picker.rangeSizeForMultiplier(multiplier)) - current) < 1e-9;
    }

    displayItem(item) {
        if (item.type === 'tool') {
            const meta = TOOL_META[item.tool] || { label: item.tool, ringLabel: item.tool, hint: 'Drawing tool' };

            return {
                label: meta.label,
                shortLabel: meta.ringLabel,
                hint: meta.hint,
                icon: this.toolIcon(item.tool),
                glyph: null,
                active: (this.host.engine?.tool || 'cursor') === item.tool,
            };
        }

        if (item.type === 'timeframe') {
            return {
                label: `Timeframe ${item.token}`,
                shortLabel: this.timeframeShortLabel(item.token),
                hint: 'Switch chart timeframe',
                icon: null,
                glyph: item.token,
                active: this.host.candleType === 'time' && String(this.host.timeframeToken || this.host.timeframe) === item.token,
            };
        }

        if (item.type === 'ticks') {
            return {
                label: `${item.size} Ticks`,
                shortLabel: 'Ticks',
                hint: 'Ticks per candle',
                icon: null,
                glyph: String(item.size),
                active: this.host.candleType === 'ticks' && Number(this.host.candleSize) === item.size,
            };
        }

        return {
            label: `Range ${normalizeNumber(item.multiplier)}×`,
            shortLabel: 'Range',
            hint: 'Range chart multiplier',
            icon: null,
            glyph: `${normalizeNumber(item.multiplier)}×`,
            active: this.isRangeActive(item.multiplier),
        };
    }

    // ---------------------------------------------------------------- tap detection & ring

    hasBlockingOverlay() {
        const store = window.Alpine?.store?.('popup');
        const anyPopup = !!store?.registry && Object.values(store.registry).some((value) => value === true);

        return anyPopup
            || !!this.host.timezoneMenuOpen
            || !!this.host.instrumentPicker?.isOpen
            || !!this.host.timeframePicker?.isOpen
            || !!this.host.engine?.editor
            || !!this.host.engine?.textEditor;
    }

    handleCanvasPointerDown(event) {
        this.tapStart = null;

        if (!this.state.enabled || this.isOpen || this.state.items.length === 0) {
            return;
        }

        if (event.pointerType === 'mouse' && event.button !== 0) {
            return;
        }

        if (!this.canvasEl?.contains(event.target)) {
            return;
        }

        if ((this.host.engine?.tool || 'cursor') !== 'cursor' || this.host.chartInteractionEnabled === false) {
            return;
        }

        if (this.hasBlockingOverlay()) {
            return;
        }

        this.tapStart = {
            pointerId: event.pointerId,
            x: event.clientX,
            y: event.clientY,
            time: performance.now(),
        };
    }

    handleWindowPointerMove(event) {
        if (!this.tapStart || event.pointerId !== this.tapStart.pointerId) {
            return;
        }

        if (Math.hypot(event.clientX - this.tapStart.x, event.clientY - this.tapStart.y) > 9) {
            this.tapStart = null;
        }
    }

    handleWindowPointerUp(event) {
        const start = this.tapStart;

        if (!start || event.pointerId !== start.pointerId) {
            return;
        }

        this.tapStart = null;

        if (!this.state.enabled || this.isOpen || this.state.items.length === 0) {
            return;
        }

        if (event.pointerType === 'mouse' && event.button !== 0) {
            return;
        }

        if (performance.now() - start.time > 550) {
            return;
        }

        if (Math.hypot(event.clientX - start.x, event.clientY - start.y) > 9) {
            return;
        }

        if ((this.host.engine?.tool || 'cursor') !== 'cursor' || this.host.engine?.draft || this.host.engine?.drag) {
            return;
        }

        if (this.hasBlockingOverlay() || this.host.chartInteractionEnabled === false) {
            return;
        }

        event.preventDefault();
        this.openAt(event.clientX, event.clientY);
    }

    openAt(clientX, clientY) {
        if (!this.layerEl || !this.trackEl || !this.itemsEl) {
            return;
        }

        const items = this.resolveItems(this.state.items);

        if (items.length === 0) {
            return;
        }

        const rect = this.root.getBoundingClientRect();
        const width = rect.width || this.root.clientWidth || 320;
        const height = rect.height || this.root.clientHeight || 320;
        const count = items.length;
        const margin = 8;
        const maxExtent = Math.max(60, Math.min(width, height) / 2 - margin);
        const ringScale = this.scaleValue(this.state.ringScale);
        const iconScale = this.scaleValue(this.state.iconScale);
        const baseSize = (count > 12 ? RING_BASE_ITEM_COMPACT : RING_BASE_ITEM) * iconScale;
        let size = baseSize;
        let radius = Math.min(RING_BASE_RADIUS * ringScale, maxExtent - size / 2);
        const chord = 2 * radius * Math.sin(Math.PI / count);

        if (chord < size * 1.04) {
            size = Math.max(26, Math.min(size, chord / 1.04));
        }

        radius = Math.max(24, Math.min(radius, maxExtent - size / 2));
        const fit = baseSize > 0 ? size / baseSize : 1;
        const iconPx = RING_BASE_ICON * iconScale * fit;
        const glyphPx = RING_BASE_GLYPH * iconScale * fit;
        const labelPx = Math.max(5, RING_BASE_LABEL * iconScale * fit);
        const hubIconPx = RING_BASE_HUB_ICON * iconScale * fit;
        const hubLabelPx = Math.max(4.6, RING_BASE_HUB_LABEL * iconScale * fit);

        const extent = radius + size / 2 + margin;
        const rawX = clientX - rect.left;
        const rawY = clientY - rect.top;
        const clampAxis = (value, total) => {
            if (total <= extent * 2) {
                return total / 2;
            }

            return Math.min(Math.max(value, extent), total - extent);
        };
        const cx = clampAxis(rawX, width);
        const cy = clampAxis(rawY, height);

        this.ringItems = items;
        this.trackEl.style.left = `${cx}px`;
        this.trackEl.style.top = `${cy}px`;
        this.trackEl.style.width = `${radius * 2 + size}px`;
        this.trackEl.style.height = `${radius * 2 + size}px`;
        this.trackEl.style.setProperty('--ring-radius', `${radius}px`);
        this.trackEl.style.setProperty('--ring-orbit', `${radius * 2}px`);
        this.trackEl.style.setProperty('--ring-size', `${size}px`);
        this.trackEl.style.setProperty('--ring-icon-size', `${iconPx.toFixed(2)}px`);
        this.trackEl.style.setProperty('--ring-glyph-size', `${glyphPx.toFixed(2)}px`);
        this.trackEl.style.setProperty('--ring-label-size', `${labelPx.toFixed(2)}px`);
        this.trackEl.style.setProperty('--ring-hub-icon-size', `${hubIconPx.toFixed(2)}px`);
        this.trackEl.style.setProperty('--ring-hub-label-size', `${hubLabelPx.toFixed(2)}px`);

        this.itemsEl.textContent = '';

        items.forEach((id, index) => {
            const item = this.parseItem(id);

            if (!item) {
                return;
            }

            const display = this.displayItem(item);
            const angle = -Math.PI / 2 + (index * Math.PI * 2) / count;
            const button = document.createElement('button');

            button.type = 'button';
            button.className = 'chart-quick-ring__item';
            button.dataset.chartQuickRingItem = item.id;
            button.setAttribute('role', 'menuitem');
            button.setAttribute('aria-label', `${display.label} — ${display.hint}`);
            button.title = `${display.label} · ${display.hint}`;
            button.style.setProperty('--ring-x', `${(Math.cos(angle) * radius).toFixed(2)}px`);
            button.style.setProperty('--ring-y', `${(Math.sin(angle) * radius).toFixed(2)}px`);
            button.style.setProperty('--ring-index', String(index));
            button.style.setProperty('--ring-size', `${size}px`);

            if (display.active) {
                button.classList.add('is-active');
                button.setAttribute('aria-current', 'true');
            }

            const iconMarkup = display.glyph !== null
                ? `<span class="chart-quick-ring__glyph">${escapeHtml(display.glyph)}</span>`
                : `<span class="chart-quick-ring__svg">${display.icon}</span>`;
            button.innerHTML = `<span class="chart-quick-ring__icon">${iconMarkup}</span><span class="chart-quick-ring__label">${escapeHtml(display.shortLabel)}</span>`;
            this.itemsEl.appendChild(button);
        });

        clearTimeout(this.closeTimer);
        this.layerEl.hidden = false;
        this.layerEl.setAttribute('aria-hidden', 'false');
        this.isOpen = true;
        window.requestAnimationFrame(() => this.layerEl.classList.add('is-open'));
        this.haptic(6);
    }

    close() {
        if (!this.layerEl) {
            return;
        }

        const active = document.activeElement;

        if (active && this.layerEl.contains(active) && typeof active.blur === 'function') {
            active.blur();
        }

        this.layerEl.classList.remove('is-open');
        this.isOpen = false;
        clearTimeout(this.closeTimer);
        this.closeTimer = window.setTimeout(() => {
            this.layerEl.hidden = true;
            this.layerEl.setAttribute('aria-hidden', 'true');
        }, 180);
    }

    syncState() {
        if (!this.isOpen || !this.itemsEl) {
            return;
        }

        this.itemsEl.querySelectorAll('[data-chart-quick-ring-item]').forEach((button) => {
            const item = this.parseItem(button.dataset.chartQuickRingItem);
            const active = item ? this.displayItem(item).active : false;

            button.classList.toggle('is-active', active);

            if (active) {
                button.setAttribute('aria-current', 'true');
            } else {
                button.removeAttribute('aria-current');
            }
        });
    }

    async runItem(id) {
        const item = this.parseItem(id);

        if (!item) {
            return;
        }

        this.close();
        this.haptic(8);

        try {
            if (item.type === 'tool') {
                this.host.engine?.setTool?.(item.tool);
            } else if (item.type === 'timeframe') {
                await this.host.selectTimeframeForAi(item.token);
            } else if (item.type === 'ticks') {
                await this.host.selectCandleTypeForAi({ candle_type: 'ticks', size: item.size });
            } else if (item.type === 'range') {
                await this.host.selectCandleTypeForAi({ candle_type: 'range', range_multiplier: item.multiplier });
            }
        } catch (error) {
            this.host.showDrawToast?.(error?.message || 'Quick ring action apply nahi ho paya.');
        }
    }

    haptic(duration = 8) {
        try {
            window.navigator?.vibrate?.(duration);
        } catch (error) {
            // Haptics unavailable — ignore.
        }
    }

    // ---------------------------------------------------------------- settings panel

    openSettings() {
        const store = window.Alpine?.store?.('popup');

        if (!store) {
            return;
        }

        this.close();
        this.renderSettings();
        store.close?.('chart-canvas-settings');
        store.open(QUICK_RING_POPUP);
    }

    setError(el, message) {
        if (!el) {
            return;
        }

        el.textContent = message || '';
        el.hidden = !message;
    }

    clearErrors() {
        this.setError(this.els.error, '');
        this.setError(this.els.tfError, '');
        this.setError(this.els.candleError, '');
        this.applyEnabledUi();
    }

    toggleItem(id, { silent = false } = {}) {
        const item = this.parseItem(id);

        if (!item) {
            return;
        }

        const index = this.state.items.indexOf(item.id);

        if (index >= 0) {
            if (this.state.items.length <= 1) {
                if (!silent) {
                    this.setError(this.els.error, 'Kam se kam 1 quick item ring me rakhna zaroori hai.');
                }

                return;
            }

            this.state.items.splice(index, 1);
        } else {
            if (this.state.items.length >= QUICK_RING_MAX_ITEMS) {
                if (!silent) {
                    this.setError(this.els.error, `Maximum ${QUICK_RING_MAX_ITEMS} items ring me aa sakte hain. Koi item hatao pehle.`);
                }

                return;
            }

            this.state.items.push(item.id);
        }

        this.clearErrors();
        this.saveState();
        this.renderSettings();
        this.haptic(4);
    }

    addItem(id, errorEl = null) {
        const item = this.parseItem(id);

        if (!item) {
            return false;
        }

        if (this.state.items.includes(item.id)) {
            this.setError(errorEl, 'Ye item pehle se ring me hai.');
            return false;
        }

        if (this.state.items.length >= QUICK_RING_MAX_ITEMS) {
            this.setError(errorEl, `Maximum ${QUICK_RING_MAX_ITEMS} items ring me aa sakte hain. Koi item hatao pehle.`);
            return false;
        }

        this.state.items.push(item.id);
        this.clearErrors();
        this.saveState();
        this.renderSettings();
        this.haptic(4);

        return true;
    }

    moveItem(index, direction) {
        const target = index + direction;

        if (index < 0 || target < 0 || index >= this.state.items.length || target >= this.state.items.length) {
            return;
        }

        const items = [...this.state.items];
        [items[index], items[target]] = [items[target], items[index]];
        this.state.items = items;
        this.saveState();
        this.renderSettings();
    }

    removeItem(index) {
        if (index < 0 || index >= this.state.items.length) {
            return;
        }

        if (this.state.items.length <= 1) {
            this.setError(this.els.error, 'Kam se kam 1 quick item ring me rakhna zaroori hai.');

            return;
        }

        this.state.items.splice(index, 1);
        this.clearErrors();
        this.saveState();
        this.renderSettings();
    }

    resetDefaults() {
        this.state.items = this.resolveItems(QUICK_RING_DEFAULT_ITEMS);
        this.state.ringScale = QUICK_RING_DEFAULT_SCALE;
        this.state.iconScale = QUICK_RING_DEFAULT_SCALE;
        this.clearErrors();
        this.saveState();
        this.renderSettings();
        this.haptic(4);
    }

    setRingScale(value) {
        this.state.ringScale = this.normalizeScale(value);
        this.saveState();
        this.syncSizeSliders();
    }

    setIconScale(value) {
        this.state.iconScale = this.normalizeScale(value);
        this.saveState();
        this.syncSizeSliders();
    }

    resetSizes() {
        this.state.ringScale = QUICK_RING_DEFAULT_SCALE;
        this.state.iconScale = QUICK_RING_DEFAULT_SCALE;
        this.saveState();
        this.syncSizeSliders();
        this.haptic(4);
    }

    syncSizeSliders() {
        if (this.els.ringScale) {
            this.els.ringScale.value = String(this.state.ringScale);
        }

        if (this.els.iconScale) {
            this.els.iconScale.value = String(this.state.iconScale);
        }

        if (this.els.ringScaleValue) {
            this.els.ringScaleValue.textContent = `${this.state.ringScale}%`;
        }

        if (this.els.iconScaleValue) {
            this.els.iconScaleValue.textContent = `${this.state.iconScale}%`;
        }
    }

    handleSettingsInput(event) {
        if (event.target.matches?.('[data-chart-quick-ring-ring-scale]')) {
            this.setRingScale(event.target.value);
        } else if (event.target.matches?.('[data-chart-quick-ring-icon-scale]')) {
            this.setIconScale(event.target.value);
        }
    }

    addCustomTimeframe() {
        const picker = this.host.timeframePicker;
        const amount = this.els.tfAmount?.value?.trim() || '';
        const unit = this.els.tfUnit?.value || 'm';

        try {
            if (!picker?.resolveToken) {
                throw new Error('Timeframe picker is not ready.');
            }

            const token = picker.resolveToken(amount, unit);
            picker.ensureSaved?.(token);

            if (this.addItem(`tf:${token}`, this.els.tfError) && this.els.tfAmount) {
                this.els.tfAmount.value = '';
            }

            this.renderSettings();
        } catch (error) {
            this.setError(this.els.tfError, error?.message || 'Custom timeframe add nahi ho paya.');
        }
    }

    addCustomCandle() {
        const kind = this.els.candleKind?.value || 'ticks';
        const raw = this.els.candleValue?.value?.trim() || '';
        const value = Number(raw);

        try {
            if (raw === '' || !Number.isFinite(value)) {
                throw new Error('Valid number daalo.');
            }

            if (kind === 'ticks') {
                const limits = this.ticksLimits();
                const size = Math.round(value);

                if (!Number.isInteger(value) || size < limits.min || size > limits.max) {
                    throw new Error(`Ticks ${limits.min} se ${limits.max} ke beech integer hona chahiye.`);
                }

                if (this.addItem(`ticks:${size}`, this.els.candleError) && this.els.candleValue) {
                    this.els.candleValue.value = '';
                }
            } else {
                const limits = this.rangeLimits();

                if (value < limits.min || value > limits.max) {
                    throw new Error(`Range multiplier ${normalizeNumber(limits.min)}× se ${normalizeNumber(limits.max)}× ke beech hona chahiye.`);
                }

                if (this.addItem(`range:${normalizeNumber(value)}`, this.els.candleError) && this.els.candleValue) {
                    this.els.candleValue.value = '';
                }
            }

            this.renderSettings();
        } catch (error) {
            this.setError(this.els.candleError, error?.message || 'Custom candle type add nahi ho paya.');
        }
    }

    handleSettingsClick(event) {
        const move = event.target.closest?.('[data-chart-quick-ring-move]');

        if (move) {
            event.preventDefault();
            const index = Number(move.dataset.chartQuickRingIndex);
            this.moveItem(index, move.dataset.chartQuickRingMove === 'up' ? -1 : 1);

            return;
        }

        const remove = event.target.closest?.('[data-chart-quick-ring-remove]');

        if (remove) {
            event.preventDefault();
            this.removeItem(Number(remove.dataset.chartQuickRingRemove));

            return;
        }

        const toggle = event.target.closest?.('[data-chart-quick-ring-toggle]');

        if (toggle) {
            event.preventDefault();
            this.toggleItem(toggle.dataset.chartQuickRingToggle);

            return;
        }

        const reset = event.target.closest?.('[data-chart-quick-ring-reset]');

        if (reset) {
            event.preventDefault();
            this.resetDefaults();

            return;
        }

        if (event.target.closest?.('[data-chart-quick-ring-size-reset]')) {
            event.preventDefault();
            this.resetSizes();

            return;
        }

        if (event.target.closest?.('[data-chart-quick-ring-tf-add]')) {
            event.preventDefault();
            this.addCustomTimeframe();

            return;
        }

        if (event.target.closest?.('[data-chart-quick-ring-candle-add]')) {
            event.preventDefault();
            this.addCustomCandle();
        }
    }

    renderSettings() {
        if (!this.settingsEl) {
            return;
        }

        const items = this.resolveItems(this.state.items);
        this.state.items = items;

        if (this.els.selectedList) {
            if (items.length === 0) {
                this.els.selectedList.innerHTML = '<p class="chart-quick-ring-settings__empty">Ring empty hai — niche se tools add karo.</p>';
            } else {
                this.els.selectedList.innerHTML = items.map((id, index) => {
                    const item = this.parseItem(id);
                    const display = item ? this.displayItem(item) : null;

                    if (!item || !display) {
                        return '';
                    }

                    const icon = display.glyph !== null
                        ? `<span class="chart-quick-ring-settings__glyph">${escapeHtml(display.glyph)}</span>`
                        : `<span class="chart-quick-ring-settings__svg">${display.icon}</span>`;

                    return `<div class="chart-quick-ring-settings__row" data-chart-quick-ring-row="${escapeHtml(id)}">
                        <span class="chart-quick-ring-settings__pos">${index + 1}</span>
                        <span class="chart-quick-ring-settings__icon">${icon}</span>
                        <span class="chart-quick-ring-settings__text">
                            <span class="chart-quick-ring-settings__name">${escapeHtml(display.label)}</span>
                            <span class="chart-quick-ring-settings__hint">${escapeHtml(display.hint)}</span>
                        </span>
                        <span class="chart-quick-ring-settings__actions">
                            <button type="button" data-chart-quick-ring-move="up" data-chart-quick-ring-index="${index}" aria-label="Move ${escapeHtml(display.label)} up" title="Move up"${index === 0 ? ' disabled' : ''}>↑</button>
                            <button type="button" data-chart-quick-ring-move="down" data-chart-quick-ring-index="${index}" aria-label="Move ${escapeHtml(display.label)} down" title="Move down"${index === items.length - 1 ? ' disabled' : ''}>↓</button>
                            <button type="button" data-chart-quick-ring-remove="${index}" aria-label="Remove ${escapeHtml(display.label)} from ring" title="Remove"${items.length <= 1 ? ' disabled' : ''}>×</button>
                        </span>
                    </div>`;
                }).join('');
            }
        }

        if (this.els.selectedCount) {
            this.els.selectedCount.textContent = `${items.length} / ${QUICK_RING_MAX_ITEMS}`;
        }

        if (this.els.tools) {
            const toolNames = ['cursor', ...Object.keys(DRAWING_TOOLS)];
            this.els.tools.innerHTML = toolNames.map((tool) => {
                const item = this.parseItem(`tool:${tool}`);
                const display = this.displayItem(item);
                const selected = this.state.items.includes(item.id);

                return `<button type="button" class="chart-quick-ring-settings__pick${selected ? ' is-selected' : ''}" data-chart-quick-ring-toggle="${escapeHtml(item.id)}" aria-pressed="${selected ? 'true' : 'false'}" title="${escapeHtml(display.label)} — ${escapeHtml(display.hint)}">
                    <span class="chart-quick-ring-settings__pick-icon">${display.icon}</span>
                    <span class="chart-quick-ring-settings__pick-label">${escapeHtml(display.label)}</span>
                    <span class="chart-quick-ring-settings__pick-check" aria-hidden="true"></span>
                </button>`;
            }).join('');
        }

        const picker = this.host.timeframePicker;
        const standards = Array.from(new Set([
            ...(Array.isArray(this.host.config.timeframes) ? this.host.config.timeframes : []),
            ...(picker?.standards ? Array.from(picker.standards) : []),
        ])).filter((token) => this.validToken(token));
        const saved = Array.from(new Set(Array.isArray(picker?.saved) ? picker.saved : [])).filter((token) => this.validToken(token) && !standards.includes(token));

        const renderTfChips = (tokens) => tokens.map((token) => {
            const id = `tf:${token}`;
            const selected = this.state.items.includes(id);

            return `<button type="button" class="chart-quick-ring-settings__chip${selected ? ' is-selected' : ''}" data-chart-quick-ring-toggle="${escapeHtml(id)}" aria-pressed="${selected ? 'true' : 'false'}" title="Timeframe ${escapeHtml(token)}">${escapeHtml(token)}</button>`;
        }).join('');

        if (this.els.timeframes) {
            this.els.timeframes.innerHTML = renderTfChips(standards);
        }

        if (this.els.savedTimeframes) {
            this.els.savedTimeframes.innerHTML = renderTfChips(saved);
        }

        if (this.els.savedWrap) {
            this.els.savedWrap.hidden = saved.length === 0;
        }

        const ticksCfg = picker?.candleTypesConfig?.ticks || {};
        const rangeCfg = picker?.candleTypesConfig?.range || {};
        const ticks = Array.from(new Set([
            ...(Array.isArray(ticksCfg.presets) ? ticksCfg.presets.map(Number) : []),
            ...(Array.isArray(picker?.ticksSaved) ? picker.ticksSaved.map(Number) : []),
        ])).filter((size) => Number.isInteger(size) && size > 0);

        if (this.els.ticks) {
            this.els.ticks.innerHTML = ticks.map((size) => {
                const id = `ticks:${size}`;
                const selected = this.state.items.includes(id);

                return `<button type="button" class="chart-quick-ring-settings__chip${selected ? ' is-selected' : ''}" data-chart-quick-ring-toggle="${escapeHtml(id)}" aria-pressed="${selected ? 'true' : 'false'}" title="${size} ticks per candle">${size} Ticks</button>`;
            }).join('');
        }

        const ranges = Array.from(new Set((Array.isArray(rangeCfg.presets) ? rangeCfg.presets : []).map((value) => normalizeNumber(value))));

        if (this.els.ranges) {
            this.els.ranges.innerHTML = ranges.map((value) => {
                const id = `range:${value}`;
                const selected = this.state.items.includes(id);

                return `<button type="button" class="chart-quick-ring-settings__chip${selected ? ' is-selected' : ''}" data-chart-quick-ring-toggle="${escapeHtml(id)}" aria-pressed="${selected ? 'true' : 'false'}" title="Range ${escapeHtml(value)}× multiplier">Range ${escapeHtml(value)}×</button>`;
            }).join('');
        }

        if (this.els.tfUnit) {
            const current = this.els.tfUnit.value || 'm';
            const units = [
                ['s', 'Seconds'],
                ['m', 'Minutes'],
                ['h', 'Hours'],
                ['d', 'Days'],
                ['w', 'Weeks'],
                ['M', 'Months'],
                ['Y', 'Years'],
            ];
            this.els.tfUnit.innerHTML = units.map(([value, label]) => `<option value="${value}"${value === current ? ' selected' : ''}>${label}</option>`).join('');
        }

        this.syncSizeSliders();
        this.applyEnabledUi();
    }
}
