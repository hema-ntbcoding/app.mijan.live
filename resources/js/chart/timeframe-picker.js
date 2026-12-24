/**
 * Chart timeframe picker.
 *
 * Trigger button in the toolbar opens a popover on desktop and a bottom sheet (drawer) on
 * phones (≤640px). Presets are grouped buttons; the custom builder takes a number + unit
 * (Minute / Hour / Day / Week / Month / Year), saves the resulting token to localStorage and
 * applies it immediately. Saved custom timeframes are listed for one-tap reuse and can be removed.
 */
const STORAGE_KEY = 'mijan:chart:custom-timeframes';
const MAX_SAVED = 24;
const SHEET_QUERY = '(max-width: 640px)';
const TOKEN_RE = /^(\d{1,4})([mMhHdDwWyY])$/;

const UNIT_MINUTES = { m: 1, h: 60, d: 1440, w: 10080, M: 43200, Y: 525600 };
const UNIT_LABELS = { m: 'minute', h: 'hour', d: 'day', w: 'week', M: 'month', Y: 'year' };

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
    const match = /^(\d+)([mMhHdDwWyY])$/.exec(token || '');

    return match ? match[2] : null;
}

function tokenMinutes(token) {
    const match = /^(\d+)([mMhHdDwWyY])$/.exec(token || '');

    if (!match) {
        return 0;
    }

    const rawUnit = match[2];
    const unit = rawUnit === 'M' || rawUnit === 'Y' ? rawUnit : rawUnit.toLowerCase();

    return parseInt(match[1], 10) * (UNIT_MINUTES[unit] || 1);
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
    constructor({ root, initial, limits, onSelect }) {
        this.pickerEl = root.querySelector('[data-chart-timeframe-picker]');
        this.triggerEl = root.querySelector('[data-chart-timeframe-trigger]');
        this.labelEl = root.querySelector('[data-chart-timeframe-label]');
        this.currentEl = root.querySelector('[data-chart-tf-current]');
        this.panelEl = root.querySelector('[data-chart-tf-panel]');
        this.backdropEl = root.querySelector('[data-chart-tf-backdrop]');
        this.closeEl = root.querySelector('[data-chart-tf-close]');
        this.amountEl = root.querySelector('[data-chart-tf-amount]');
        this.unitEl = root.querySelector('[data-chart-tf-unit]');
        this.applyEl = root.querySelector('[data-chart-tf-apply]');
        this.errorEl = root.querySelector('[data-chart-tf-error]');
        this.savedWrapEl = root.querySelector('[data-chart-tf-saved-wrap]');
        this.savedListEl = root.querySelector('[data-chart-tf-saved]');
        this.savedEmptyEl = root.querySelector('[data-chart-tf-saved-empty]');
        this.presetEls = Array.from(root.querySelectorAll('[data-chart-tf-preset]'));

        this.onSelect = onSelect;
        this.limits = { m: 9999, h: 8760, d: 365, w: 52, M: 120, Y: 20, ...(limits || {}) };
        this.selected = initial || '15m';
        this.isOpen = false;
        this.saved = this.loadSaved();
        this.sheetMql = typeof window.matchMedia === 'function' ? window.matchMedia(SHEET_QUERY) : null;
        this.presetMinutes = this.presetEls
            .map((btn) => btn.dataset.chartTfPreset || '')
            .filter((token) => ['m', 'h', 'd', 'w'].includes(tokenUnit(token)))
            .map((token) => ({ token, minutes: tokenMinutes(token) }));

        this.onTriggerClick = () => this.toggle();
        this.onCloseClick = () => this.close({ focusTrigger: true });
        this.onBackdropClick = (event) => {
            event.preventDefault();
            this.close();
        };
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
        this.onResize = () => {
            if (this.isOpen) {
                this.positionPanel();
            }
        };
        this.onScroll = (event) => {
            if (!this.isOpen || this.isSheet()) {
                return;
            }

            if (this.panelEl && event.target instanceof Node && this.panelEl.contains(event.target)) {
                return;
            }

            this.positionPanel();
        };
        this.onSheetChange = () => {
            if (this.isOpen) {
                this.positionPanel();
            }
        };

        this.triggerEl?.addEventListener('click', this.onTriggerClick);
        this.closeEl?.addEventListener('click', this.onCloseClick);
        this.backdropEl?.addEventListener('click', this.onBackdropClick);
        this.presetEls.forEach((btn) => btn.addEventListener('click', this.onPresetClick));
        this.savedListEl?.addEventListener('click', this.onSavedClick);
        this.applyEl?.addEventListener('click', this.onApplyClick);
        this.amountEl?.addEventListener('keydown', this.onCustomKeydown);
        this.amountEl?.addEventListener('input', this.onCustomInput);
        this.unitEl?.addEventListener('change', this.onCustomChange);
        window.addEventListener('resize', this.onResize);
        window.addEventListener('scroll', this.onScroll, true);

        if (this.sheetMql) {
            if (typeof this.sheetMql.addEventListener === 'function') {
                this.sheetMql.addEventListener('change', this.onSheetChange);
            } else if (typeof this.sheetMql.addListener === 'function') {
                this.sheetMql.addListener(this.onSheetChange);
            }
        }

        this.sync();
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

    isSheet() {
        return this.sheetMql ? this.sheetMql.matches : window.innerWidth <= 640;
    }

    setValue(token) {
        this.selected = String(token || this.selected || '15m');
        this.sync();
    }

    sync() {
        if (this.labelEl) {
            this.labelEl.textContent = this.selected;
        }

        if (this.currentEl) {
            this.currentEl.textContent = this.selected;
        }

        if (this.triggerEl) {
            this.triggerEl.title = `Timeframe: ${this.selected} — click to change`;
            this.triggerEl.setAttribute('aria-label', `Chart timeframe: ${this.selected}`);
        }

        this.presetEls.forEach((btn) => {
            const active = btn.dataset.chartTfPreset === this.selected;

            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        this.renderSaved();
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
            this.savedEmptyEl && (this.savedEmptyEl.hidden = false);

            return;
        }

        this.savedWrapEl.classList.remove('hidden');
        this.savedWrapEl.hidden = false;
        this.savedEmptyEl?.classList.add('hidden');
        this.savedEmptyEl && (this.savedEmptyEl.hidden = true);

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

        if (!['m', 'h', 'd', 'w'].includes(normalized)) {
            return `${amount}${tokenSuffix(normalized)}`;
        }

        const minutes = amount * (UNIT_MINUTES[normalized] || 1);
        const preset = this.presetMinutes.find((item) => item.minutes === minutes);

        return preset ? preset.token : `${amount}${tokenSuffix(normalized)}`;
    }

    toggle() {
        if (this.isOpen) {
            this.close();
        } else {
            this.openPanel();
        }
    }

    openPanel() {
        if (this.isOpen || !this.panelEl) {
            return;
        }

        this.isOpen = true;
        this.clearError();
        this.panelEl.hidden = false;
        this.panelEl.classList.remove('hidden');
        this.backdropEl && (this.backdropEl.hidden = false);
        this.backdropEl?.classList.remove('hidden');
        this.triggerEl?.setAttribute('aria-expanded', 'true');
        this.triggerEl?.classList.add('is-open');
        this.renderSaved();
        this.positionPanel();

        if (!this.isSheet()) {
            window.requestAnimationFrame(() => {
                const active = this.presetEls.find((btn) => btn.classList.contains('is-active'));

                active?.focus({ preventScroll: true });
            });
        }
    }

    close({ focusTrigger = false } = {}) {
        if (!this.isOpen) {
            return;
        }

        this.isOpen = false;

        if (this.panelEl) {
            this.panelEl.hidden = true;
            this.panelEl.classList.add('hidden');
        }

        if (this.backdropEl) {
            this.backdropEl.hidden = true;
            this.backdropEl.classList.add('hidden');
        }

        this.triggerEl?.setAttribute('aria-expanded', 'false');
        this.triggerEl?.classList.remove('is-open');
        this.clearError();

        if (focusTrigger) {
            this.triggerEl?.focus({ preventScroll: true });
        }
    }

    positionPanel() {
        if (!this.panelEl) {
            return;
        }

        if (this.isSheet()) {
            this.panelEl.classList.add('is-sheet');
            ['left', 'top', 'right', 'bottom', 'width', 'maxHeight'].forEach((prop) => this.panelEl.style.removeProperty(prop));

            return;
        }

        this.panelEl.classList.remove('is-sheet');

        const rect = this.triggerEl.getBoundingClientRect();
        const vw = window.innerWidth || document.documentElement.clientWidth;
        const vh = window.innerHeight || document.documentElement.clientHeight;
        const width = Math.max(260, Math.min(340, vw - 16));
        const left = Math.max(8, Math.min(rect.left, vw - width - 8));

        this.panelEl.style.position = 'fixed';
        this.panelEl.style.marginTop = '0';
        this.panelEl.style.right = 'auto';
        this.panelEl.style.bottom = 'auto';
        this.panelEl.style.maxHeight = `${Math.max(220, vh - 16)}px`;
        this.panelEl.style.width = `${width}px`;
        this.panelEl.style.left = `${Math.round(left)}px`;

        const height = this.panelEl.offsetHeight || 360;
        let top = rect.bottom + 6;

        if (top + height > vh - 8) {
            top = Math.max(8, vh - height - 8);
        }

        this.panelEl.style.top = `${Math.round(top)}px`;
    }

    select(token) {
        if (!isValidToken(token)) {
            return;
        }

        this.selected = token;
        this.sync();
        this.close();
        this.onSelect?.(token);
    }

    applyCustom() {
        if (!this.amountEl || !this.unitEl) {
            return;
        }

        const raw = String(this.amountEl.value || '').trim();
        const amount = Number(raw);
        const unit = normalizeUnit(this.unitEl.value || 'm');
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
        this.closeEl?.removeEventListener('click', this.onCloseClick);
        this.backdropEl?.removeEventListener('click', this.onBackdropClick);
        this.presetEls.forEach((btn) => btn.removeEventListener('click', this.onPresetClick));
        this.savedListEl?.removeEventListener('click', this.onSavedClick);
        this.applyEl?.removeEventListener('click', this.onApplyClick);
        this.amountEl?.removeEventListener('keydown', this.onCustomKeydown);
        this.amountEl?.removeEventListener('input', this.onCustomInput);
        this.unitEl?.removeEventListener('change', this.onCustomChange);
        window.removeEventListener('resize', this.onResize);
        window.removeEventListener('scroll', this.onScroll, true);

        if (this.sheetMql) {
            if (typeof this.sheetMql.removeEventListener === 'function') {
                this.sheetMql.removeEventListener('change', this.onSheetChange);
            } else if (typeof this.sheetMql.removeListener === 'function') {
                this.sheetMql.removeListener(this.onSheetChange);
            }
        }

        this.isOpen = false;
    }
}
