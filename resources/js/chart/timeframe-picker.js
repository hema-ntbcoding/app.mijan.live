/**
 * Chart timeframe picker.
 *
 * The toolbar Timeframe button opens the shared `<x-popup>` drawer (`chart-timeframe-picker`):
 * right-side drawer on desktop, draggable bottom sheet on mobile. Presets are grouped buttons;
 * the custom builder takes a number + unit (Minute / Hour / Day / Week / Month / Year), saves
 * the resulting token to localStorage and applies it immediately. Saved custom timeframes are
 * listed for one-tap reuse and can be removed.
 */
const STORAGE_KEY = 'mijan:chart:custom-timeframes';
const MAX_SAVED = 24;
const POPUP_NAME = 'chart-timeframe-picker';
const TOKEN_RE = /^(\d{1,4})([smMhHdDwWyY])$/;

const UNIT_MINUTES = { s: 1 / 60, m: 1, h: 60, d: 1440, w: 10080, M: 43200, Y: 525600 };
const UNIT_SECONDS = { s: 1, m: 60, h: 3600, d: 86400, w: 604800, M: 2592000, Y: 31536000 };
const UNIT_LABELS = { s: 'second', m: 'minute', h: 'hour', d: 'day', w: 'week', M: 'month', Y: 'year' };
const DISPLAY_UNITS = {
    s: ['Second', 'Seconds'],
    m: ['Minute', 'Minutes'],
    h: ['Hour', 'Hours'],
    d: ['Day', 'Days'],
    w: ['Week', 'Weeks'],
    M: ['Month', 'Months'],
    Y: ['Year', 'Years'],
};

export function formatTimeframeLabel(token) {
    const value = String(token ?? '').trim();
    const match = /^(\d+)([smMhHdDwWyY])$/.exec(value);

    if (!match) {
        return value;
    }

    const rawUnit = match[2];
    const unit = rawUnit === 'M' ? 'M' : (rawUnit.toLowerCase() === 'y' ? 'Y' : rawUnit.toLowerCase());
    const labels = DISPLAY_UNITS[unit];

    if (!labels) {
        return value;
    }

    const amount = parseInt(match[1], 10);

    return `${amount} ${amount === 1 ? labels[0] : labels[1]}`;
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

function isValidToken(token) {
    return typeof token === 'string' && TOKEN_RE.test(token);
}

function tokenUnit(token) {
    const match = /^(\d+)([smMhHdDwWyY])$/.exec(token || '');

    return match ? match[2] : null;
}

function tokenMinutes(token) {
    const match = /^(\d+)([smMhHdDwWyY])$/.exec(token || '');

    if (!match) {
        return 0;
    }

    const rawUnit = match[2];
    const unit = rawUnit === 'M' || rawUnit === 'Y' ? rawUnit : rawUnit.toLowerCase();

    return parseInt(match[1], 10) * (UNIT_MINUTES[unit] || 1);
}

function tokenSeconds(token) {
    const match = /^(\d+)([smMhHdDwWyY])$/.exec(token || '');

    if (!match) {
        return 0;
    }

    const rawUnit = match[2];
    const unit = rawUnit === 'M' || rawUnit === 'Y' ? rawUnit : rawUnit.toLowerCase();

    return parseInt(match[1], 10) * (UNIT_SECONDS[unit] || 1);
}

function normalizeUnit(unit) {
    if (unit === 'D') {
        return 'd';
    }

    if (unit === 'W') {
        return 'w';
    }

    return unit;
}

function tokenSuffix(unit) {
    if (unit === 'd') {
        return 'D';
    }

    if (unit === 'w') {
        return 'W';
    }

    return unit;
}

export class TimeframePicker {
    constructor({
        root,
        initial,
        limits,
        standards = [],
        enabled = true,
        onSelect,
        candleTypes = {},
        onCandleTypeSelect = null,
        digits = 2,
        price = null,
    }) {
        this.popupEl = root.querySelector('[data-chart-timeframe-popup]');
        this.triggerEl = root.querySelector('[data-chart-timeframe-trigger]');
        this.labelEl = root.querySelector('[data-chart-timeframe-label]');
        this.currentEl = this.popupEl?.querySelector('[data-chart-tf-current]') || root.querySelector('[data-chart-tf-current]');
        this.amountEl = this.popupEl?.querySelector('[data-chart-tf-amount]');
        this.unitEl = this.popupEl?.querySelector('[data-chart-tf-unit]');
        this.applyEl = this.popupEl?.querySelector('[data-chart-tf-apply]');
        this.errorEl = this.popupEl?.querySelector('[data-chart-tf-error]');
        this.savedWrapEl = this.popupEl?.querySelector('[data-chart-tf-saved-wrap]');
        this.savedListEl = this.popupEl?.querySelector('[data-chart-tf-saved]');
        this.savedEmptyEl = this.popupEl?.querySelector('[data-chart-tf-saved-empty]');
        this.presetEls = this.popupEl ? Array.from(this.popupEl.querySelectorAll('[data-chart-tf-preset]')) : [];
        this.candleTypeEls = this.popupEl ? Array.from(this.popupEl.querySelectorAll('[data-chart-candle-type]')) : [];
        this.candlePanels = this.popupEl ? Array.from(this.popupEl.querySelectorAll('[data-chart-candle-panel]')) : [];
        this.candleSizeEls = this.popupEl ? Array.from(this.popupEl.querySelectorAll('[data-chart-candle-size]')) : [];
        this.rangeBaseEl = this.popupEl?.querySelector('[data-chart-range-base]') || null;

        this.onSelect = onSelect;
        this.onCandleTypeSelect = onCandleTypeSelect;
        const ticksCfg = candleTypes?.ticks || {};
        const rangeCfg = candleTypes?.range || {};
        this.candleTypesConfig = {
            ticks: {
                enabled: ticksCfg.enabled !== false,
                default: Number(ticksCfg.default) || 100,
                presets: Array.isArray(ticksCfg.presets) && ticksCfg.presets.length > 0
                    ? ticksCfg.presets.map(Number)
                    : [5, 10, 25, 50, 100, 250, 500, 1000, 2000],
                min: Number(ticksCfg.min) || 5,
                max: Number(ticksCfg.max) || 5000,
            },
            range: {
                enabled: rangeCfg.enabled !== false,
                presets: Array.isArray(rangeCfg.presets) && rangeCfg.presets.length > 0
                    ? rangeCfg.presets.map(Number)
                    : [0.5, 1, 2, 5, 10],
                priceFactor: Number(rangeCfg.price_factor) || 0.00025,
            },
        };
        this.candleType = 'time';
        this.candleSize = null;
        this.digits = Number.isFinite(Number(digits)) ? Number(digits) : 2;
        this.price = Number(price) > 0 ? Number(price) : 0;
        this.limits = { s: 300, m: 9999, h: 8760, d: 365, w: 52, M: 120, Y: 20, ...(limits || {}) };
        this.enabled = enabled !== false;
        this.standards = new Set(Array.isArray(standards) ? standards.map(String) : []);
        this.selected = initial || '1m';
        this.isOpen = false;
        this.popupName = POPUP_NAME;
        this.saved = this.loadSaved();
        this.presetMinutes = Array.from(new Set([
            ...this.presetEls.map((btn) => btn.dataset.chartTfPreset || ''),
            ...this.standards,
        ]))
            .filter((token) => ['s', 'm', 'h', 'd', 'w'].includes(tokenUnit(token)))
            .map((token) => ({ token, minutes: tokenMinutes(token), seconds: tokenSeconds(token) }));

        this.onTriggerClick = () => this.toggle();
        this.onPresetClick = (event) => this.select(event.currentTarget.dataset.chartTfPreset);
        this.onSavedClick = (event) => {
            const removeBtn = event.target.closest('[data-chart-tf-remove]');

            if (removeBtn) {
                event.preventDefault();
                event.stopPropagation();
                this.removeSaved(removeBtn.getAttribute('data-chart-tf-remove'));

                return;
            }

            const item = event.target.closest('[data-chart-tf-saved-item]');

            if (item) {
                this.select(item.getAttribute('data-chart-tf-saved-item'));
            }
        };
        this.onApplyClick = () => this.applyCustom();
        this.onCustomKeydown = (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.applyCustom();
            }
        };
        this.onCustomInput = () => this.clearError();
        this.onCustomChange = () => this.clearError();
        this.unitValue = 'm';
        this.onUnitChange = (event) => {
            const detail = event?.detail;
            const hidden = this.unitEl?.querySelector('input[type="hidden"]');
            const raw = typeof detail === 'string' && detail ? detail : (hidden?.value || this.unitValue || 'm');

            this.unitValue = normalizeUnit(raw) || 'm';
            this.clearError();
        };
        this.onPopupClosed = (event) => {
            if (event.detail !== this.popupName) {
                return;
            }

            this.handleClosed();
        };

        this.onCandleTypeClick = (event) => {
            const type = event.currentTarget.dataset.chartCandleType;

            if (type && type !== this.candleType) {
                this.activateCandleType(type);
            }
        };
        this.onCandleSizeClick = (event) => {
            const btn = event.currentTarget;
            const type = btn.dataset.chartCandleSize;

            if (type === 'ticks') {
                this.applyCandleSelection('ticks', Number(btn.dataset.chartCandleValue));
            } else if (type === 'range') {
                const multiplier = Number(btn.dataset.chartCandleMultiplier) || 1;
                this.applyCandleSelection('range', this.rangeSizeForMultiplier(multiplier));
            }
        };

        this.triggerEl?.addEventListener('click', this.onTriggerClick);
        this.presetEls.forEach((btn) => btn.addEventListener('click', this.onPresetClick));
        this.candleTypeEls.forEach((btn) => btn.addEventListener('click', this.onCandleTypeClick));
        this.candleSizeEls.forEach((btn) => btn.addEventListener('click', this.onCandleSizeClick));
        this.savedListEl?.addEventListener('click', this.onSavedClick);
        this.applyEl?.addEventListener('click', this.onApplyClick);
        this.amountEl?.addEventListener('keydown', this.onCustomKeydown);
        this.amountEl?.addEventListener('input', this.onCustomInput);
        this.unitEl?.addEventListener('input', this.onUnitChange);
        this.unitEl?.addEventListener('change', this.onUnitChange);
        window.addEventListener('popup-closed', this.onPopupClosed);

        this.sync();
    }

    popupStore() {
        return window.Alpine?.store?.('popup');
    }

    loadSaved() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '[]');

            if (!Array.isArray(raw)) {
                return [];
            }

            return Array.from(new Set(raw.filter(isValidToken))).slice(-MAX_SAVED);
        } catch (error) {
            return [];
        }
    }

    persistSaved() {
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(this.saved));
        } catch (error) {
            // Storage unavailable — saved list simply lasts for this session.
        }
    }

    setValue(token) {
        this.selected = String(token || this.selected || '1m');
        this.sync();
    }

    setContext({ timeframe = this.selected, candleType = this.candleType, candleSize = undefined, digits = this.digits, price = this.price } = {}) {
        if (timeframe) {
            this.selected = String(timeframe);
        }

        if (['time', 'ticks', 'range'].includes(candleType)) {
            this.candleType = candleType;
        }

        if (candleSize !== undefined) {
            this.candleSize = candleSize === null || candleSize === '' ? null : Number(candleSize);
        } else if (this.candleType === 'time') {
            this.candleSize = null;
        }

        if (Number.isFinite(Number(digits))) {
            this.digits = Number(digits);
        }

        if (Number(price) > 0) {
            this.price = Number(price);
        }

        this.sync();
    }

    rangeDigits() {
        return Math.min(8, Math.max(0, Math.round(Number(this.digits) || 0)));
    }

    roundRange(value) {
        const scale = Math.pow(10, this.rangeDigits());

        return Math.round((value + Number.EPSILON) * scale) / scale;
    }

    formatRangeSize(size) {
        return Number(size).toFixed(this.rangeDigits());
    }

    autoRangeBase() {
        const digits = this.rangeDigits();
        const point = Math.pow(10, -digits);
        const minRange = point * 10;
        const price = this.price > 0 ? this.price : point * Math.pow(10, Math.max(1, digits));
        const raw = Math.max(minRange, Math.abs(price) * Math.max(0.000001, this.candleTypesConfig.range.priceFactor));
        const exponent = Math.floor(Math.log10(raw));
        const scale = Math.pow(10, exponent);
        const fraction = raw / scale;
        const steps = [1, 2, 2.5, 5, 10];
        let best = steps[0];

        for (const step of steps) {
            if (Math.abs(step - fraction) < Math.abs(best - fraction)) {
                best = step;
            }
        }

        return this.roundRange(Math.max(minRange, best * scale));
    }

    rangeSizeForMultiplier(multiplier) {
        const base = this.autoRangeBase();
        const point = Math.pow(10, -this.rangeDigits());
        const value = this.roundRange(base * (Number(multiplier) || 1));

        return Math.max(point * 10, value);
    }

    selectionLabel() {
        if (this.candleType === 'ticks') {
            const count = Math.max(1, Math.round(Number(this.candleSize) || this.candleTypesConfig.ticks.default));

            return `${count} ${count === 1 ? 'Tick' : 'Ticks'}`;
        }

        if (this.candleType === 'range') {
            const size = Number(this.candleSize) || this.autoRangeBase();

            return `Range ${this.formatRangeSize(size)}`;
        }

        return formatTimeframeLabel(this.selected);
    }

    renderRangePresets() {
        const base = this.autoRangeBase();

        if (this.rangeBaseEl) {
            this.rangeBaseEl.textContent = base > 0 ? this.formatRangeSize(base) : '—';
        }

        this.candleSizeEls.forEach((btn) => {
            if (btn.dataset.chartCandleSize !== 'range') {
                return;
            }

            const multiplier = Number(btn.dataset.chartCandleMultiplier) || 1;
            const size = this.rangeSizeForMultiplier(multiplier);
            btn.dataset.chartCandleValue = String(size);
            btn.textContent = this.formatRangeSize(size);
        });
    }

    isSizeActive(type, value) {
        if (this.candleSize === null || this.candleSize === undefined) {
            return false;
        }

        if (type === 'range') {
            const tolerance = Math.pow(10, -this.rangeDigits()) / 2 + 1e-12;

            return Math.abs(Number(value) - Number(this.candleSize)) <= tolerance;
        }

        return Number(value) === Number(this.candleSize);
    }

    sync() {
        const displayLabel = this.selectionLabel();

        this.renderRangePresets();

        if (this.labelEl) {
            this.labelEl.textContent = displayLabel;
        }

        if (this.currentEl) {
            this.currentEl.textContent = displayLabel;
        }

        if (this.triggerEl) {
            this.triggerEl.dataset.candleType = this.candleType;
            this.triggerEl.title = `Timeframe: ${displayLabel} — click to change`;
            this.triggerEl.setAttribute('aria-label', `Chart timeframe: ${displayLabel}`);
        }

        this.candleTypeEls.forEach((btn) => {
            const active = btn.dataset.chartCandleType === this.candleType;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        this.candlePanels.forEach((panel) => {
            const active = panel.dataset.chartCandlePanel === this.candleType;
            panel.hidden = !active;
            panel.classList.toggle('hidden', !active);
        });

        this.presetEls.forEach((btn) => {
            const active = this.candleType === 'time' && btn.dataset.chartTfPreset === this.selected;

            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        this.candleSizeEls.forEach((btn) => {
            const type = btn.dataset.chartCandleSize;
            const active = this.candleType === type && this.isSizeActive(type, btn.dataset.chartCandleValue);
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        this.renderSaved();
    }

    activateCandleType(type) {
        if (type === 'ticks' && !this.candleTypesConfig.ticks.enabled) {
            return;
        }

        if (type === 'range' && !this.candleTypesConfig.range.enabled) {
            return;
        }

        let size = null;

        if (type === 'ticks') {
            size = Math.max(1, Math.round(this.candleTypesConfig.ticks.default));
        } else if (type === 'range') {
            size = this.rangeSizeForMultiplier(1);
        }

        this.candleType = type;
        this.candleSize = size;
        this.sync();
        this.onCandleTypeSelect?.(type, size, { close: false });
    }

    applyCandleSelection(type, size) {
        this.candleType = type;
        this.candleSize = size;
        this.sync();
        this.close();
        this.onCandleTypeSelect?.(type, size, { close: true });
    }

    renderSaved() {
        if (!this.savedListEl || !this.savedWrapEl) {
            return;
        }

        if (this.saved.length === 0) {
            this.savedListEl.innerHTML = '';
            this.savedWrapEl.classList.add('hidden');
            this.savedWrapEl.hidden = true;
            this.savedEmptyEl?.classList.remove('hidden');

            if (this.savedEmptyEl) {
                this.savedEmptyEl.hidden = false;
            }

            return;
        }

        this.savedWrapEl.classList.remove('hidden');
        this.savedWrapEl.hidden = false;
        this.savedEmptyEl?.classList.add('hidden');

        if (this.savedEmptyEl) {
            this.savedEmptyEl.hidden = true;
        }

        this.savedListEl.innerHTML = this.saved
            .map((token) => {
                const active = token === this.selected;
                const safe = escapeHtml(token);

                return `<span class="chart-tf-chip-wrap${active ? ' is-active' : ''}"><button type="button" data-chart-tf-saved-item="${safe}" aria-pressed="${active ? 'true' : 'false'}" title="Use ${safe}" class="chart-tf-chip">${safe}</button><button type="button" data-chart-tf-remove="${safe}" aria-label="Remove saved timeframe ${safe}" title="Remove" class="chart-tf-chip-remove">&times;</button></span>`;
            })
            .join('');
    }

    ensureSaved(token) {
        if (!isValidToken(token)) {
            return;
        }

        this.saved = this.saved.filter((item) => item !== token);
        this.saved.push(token);

        if (this.saved.length > MAX_SAVED) {
            this.saved = this.saved.slice(-MAX_SAVED);
        }

        this.persistSaved();
    }

    removeSaved(token) {
        if (!token) {
            return;
        }

        this.saved = this.saved.filter((item) => item !== token);
        this.persistSaved();
        this.renderSaved();
    }

    canonicalToken(amount, unit) {
        const normalized = normalizeUnit(unit);

        if (normalized === 's') {
            const preset = this.presetMinutes.find((item) => item.seconds === amount);

            return preset ? preset.token : `${amount}s`;
        }

        if (!['m', 'h', 'd', 'w'].includes(normalized)) {
            return `${amount}${tokenSuffix(normalized)}`;
        }

        const minutes = amount * (UNIT_MINUTES[normalized] || 1);
        const preset = this.presetMinutes.find((item) => item.seconds === minutes * 60);

        return preset ? preset.token : `${amount}${tokenSuffix(normalized)}`;
    }

    normalizeTokenUnit(unit) {
        const raw = String(unit ?? '').trim();

        if (raw === 'M') {
            return 'M';
        }

        const lower = raw.toLowerCase();

        if (['s', 'sec', 'secs', 'second', 'seconds'].includes(lower)) {
            return 's';
        }

        if (['m', 'min', 'mins', 'minute', 'minutes'].includes(lower)) {
            return 'm';
        }

        if (['h', 'hr', 'hrs', 'hour', 'hours'].includes(lower)) {
            return 'h';
        }

        if (['d', 'day', 'days'].includes(lower)) {
            return 'd';
        }

        if (['w', 'wk', 'wks', 'week', 'weeks'].includes(lower)) {
            return 'w';
        }

        if (['month', 'months'].includes(lower)) {
            return 'M';
        }

        if (['y', 'yr', 'yrs', 'year', 'years'].includes(lower)) {
            return 'Y';
        }

        return null;
    }

    resolveToken(value, unit = null) {
        let amount;
        let normalizedUnit;

        if (unit !== null && unit !== undefined && String(unit).trim() !== '') {
            const rawAmount = String(value ?? '').trim();
            amount = Number(rawAmount);
            normalizedUnit = this.normalizeTokenUnit(unit);

            if (!/^\d+$/.test(rawAmount) || !Number.isInteger(amount) || amount < 1) {
                throw new Error('Custom timeframe amount must be a whole number of 1 or more.');
            }
        } else {
            const raw = String(value ?? '').trim();
            const match = /^(\d{1,4})\s*([smMhHdDwWyY])$/.exec(raw);

            if (!match) {
                throw new Error(`Invalid timeframe "${raw || '(empty)'}". Use tokens like 1s, 5s, 1m, 15m, 1h, 4h, 1D, 1W or custom like 7s, 7m, 90m, 2D, 2M, 1Y.`);
            }

            amount = parseInt(match[1], 10);
            normalizedUnit = match[2] === 'M' ? 'M' : this.normalizeTokenUnit(match[2]);
        }

        if (!['s', 'm', 'h', 'd', 'w', 'M', 'Y'].includes(normalizedUnit)) {
            throw new Error('Timeframe unit must be one of s, m, h, d, w, M, Y.');
        }

        const token = this.canonicalToken(amount, normalizedUnit);

        if (!this.standards.has(token)) {
            if (!this.enabled) {
                throw new Error('Custom timeframes are disabled.');
            }

            const max = Math.max(1, Number(this.limits[normalizedUnit] ?? 9999));
            const label = UNIT_LABELS[normalizedUnit] || 'unit';

            if (amount < 1 || amount > max) {
                throw new Error(`Custom timeframe ${amount}${tokenSuffix(normalizedUnit)} is outside the allowed range (max ${max} ${label}${max === 1 ? '' : 's'}).`);
            }
        }

        return token;
    }

    toggle() {
        if (this.isOpen) {
            this.close();
        } else {
            this.openPanel();
        }
    }

    openPanel() {
        if (this.isOpen) {
            return;
        }

        const store = this.popupStore();

        if (!store) {
            return;
        }

        this.clearError();
        this.renderSaved();
        this.sync();
        store.open(this.popupName);
        this.isOpen = true;
        this.triggerEl?.setAttribute('aria-expanded', 'true');
        this.triggerEl?.classList.add('is-open');

        // Desktop right-side drawer: focus the active preset once the slide-in settles.
        if (window.matchMedia && !window.matchMedia('(max-width: 639px)').matches) {
            window.setTimeout(() => {
                if (!this.isOpen) {
                    return;
                }

                const active = this.presetEls.find((btn) => btn.classList.contains('is-active'));

                active?.focus({ preventScroll: true });
            }, 320);
        }
    }

    close({ focusTrigger = false } = {}) {
        const store = this.popupStore();

        if (this.isOpen) {
            this.handleClosed();

            if (store?.isOpen?.(this.popupName)) {
                store.close(this.popupName);
            }
        }

        if (focusTrigger) {
            this.triggerEl?.focus({ preventScroll: true });
        }
    }

    handleClosed() {
        this.isOpen = false;
        this.triggerEl?.setAttribute('aria-expanded', 'false');
        this.triggerEl?.classList.remove('is-open');
        this.clearError();
    }

    select(token) {
        if (!isValidToken(token)) {
            return;
        }

        this.selected = token;
        this.candleType = 'time';
        this.candleSize = null;
        this.sync();
        this.close();
        this.onSelect?.(token);
    }

    applyCustom() {
        if (!this.amountEl || !this.unitEl) {
            return;
        }

        if (!this.enabled) {
            this.showError('Custom timeframes are disabled.');

            return;
        }

        const raw = String(this.amountEl.value || '').trim();
        const amount = Number(raw);
        const hiddenUnit = this.unitEl.querySelector('input[type="hidden"]')?.value;
        const unit = normalizeUnit(hiddenUnit || this.unitValue || 'm') || 'm';
        const max = Math.max(1, Number(this.limits[unit] ?? 9999));
        const label = UNIT_LABELS[unit] || 'unit';

        if (!/^\d+$/.test(raw) || !Number.isInteger(amount) || amount < 1) {
            this.showError('Enter a whole number of 1 or more.');

            return;
        }

        if (amount > max) {
            this.showError(`Max ${max} ${label}${max === 1 ? '' : 's'} for a custom timeframe.`);

            return;
        }

        const token = this.canonicalToken(amount, unit);

        this.ensureSaved(token);
        this.clearError();

        if (this.amountEl) {
            this.amountEl.value = '';
        }

        this.select(token);
    }

    showError(message) {
        if (!this.errorEl) {
            return;
        }

        this.errorEl.textContent = message;
        this.errorEl.classList.add('is-visible');
    }

    clearError() {
        if (!this.errorEl) {
            return;
        }

        this.errorEl.textContent = '';
        this.errorEl.classList.remove('is-visible');
    }

    destroy() {
        this.triggerEl?.removeEventListener('click', this.onTriggerClick);
        this.presetEls.forEach((btn) => btn.removeEventListener('click', this.onPresetClick));
        this.candleTypeEls.forEach((btn) => btn.removeEventListener('click', this.onCandleTypeClick));
        this.candleSizeEls.forEach((btn) => btn.removeEventListener('click', this.onCandleSizeClick));
        this.savedListEl?.removeEventListener('click', this.onSavedClick);
        this.applyEl?.removeEventListener('click', this.onApplyClick);
        this.amountEl?.removeEventListener('keydown', this.onCustomKeydown);
        this.amountEl?.removeEventListener('input', this.onCustomInput);
        this.unitEl?.removeEventListener('input', this.onUnitChange);
        this.unitEl?.removeEventListener('change', this.onUnitChange);
        window.removeEventListener('popup-closed', this.onPopupClosed);

        if (this.isOpen) {
            this.popupStore()?.close?.(this.popupName);
        }

        this.isOpen = false;
    }
}