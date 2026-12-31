/**
 * Fast Entry Deck — draggable + resizable keypad-style paper trading panel.
 * Lives on top of the chart canvas, binds to the trader's active paper accounts
 * via /trader/paper/accounts/{accountNo} API, and saves position/size per device.
 */

export const FAST_ENTRY_DECK_STORAGE_KEY = 'mijan:chart:fast-entry-deck';

const DECK_DEFAULT_WIDTH = 336;
const DECK_DEFAULT_HEIGHT = 540;
const DECK_MIN_WIDTH = 300;
const DECK_MAX_WIDTH = 560;
const DECK_MIN_HEIGHT = 320;
const DECK_MAX_HEIGHT = 820;
const DECK_MARGIN = 8;
const MAX_VISIBLE_TICKETS = 60;
const WHEEL_STEP_THRESHOLD = 40;
const NOTICE_TIMEOUT_MS = 4500;

function clamp(value, min, max) {
    return Math.min(Math.max(value, min), Math.max(min, max));
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

function firstErrorMessage(json, fallback) {
    if (json && json.errors && typeof json.errors === 'object') {
        const flat = Object.values(json.errors).flat().filter(Boolean);

        if (flat.length) {
            return String(flat[0]);
        }
    }

    if (json && typeof json.message === 'string' && json.message.trim() !== '') {
        return json.message;
    }

    return fallback;
}

function decimalsFromStep(step) {
    const value = Number(step);

    if (!Number.isFinite(value) || value <= 0) {
        return 2;
    }

    const text = value.toString();

    if (text.includes('e-')) {
        return Number(text.split('e-')[1]) || 2;
    }

    const parts = text.split('.');

    return parts[1] ? parts[1].length : 0;
}

function autoPriceDigits(price) {
    const abs = Math.abs(Number(price));

    if (!Number.isFinite(abs)) {
        return 2;
    }

    if (abs >= 10000) {
        return 2;
    }

    if (abs >= 1000) {
        return 3;
    }

    if (abs >= 100) {
        return 2;
    }

    if (abs >= 10) {
        return 3;
    }

    if (abs >= 1) {
        return 4;
    }

    return 5;
}

function formatMoney(value, symbol, signed = false) {
    const n = Number(value);

    if (!Number.isFinite(n)) {
        return '—';
    }

    const abs = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const sign = n < 0 ? '-' : (signed && n > 0 ? '+' : '');

    return `${sign}${symbol}${abs}`;
}

function formatQtyShort(value) {
    const n = Number(value);

    if (!Number.isFinite(n)) {
        return '0';
    }

    return String(Number(n.toFixed(8)));
}

export class FastEntryDeck {
    constructor(host) {
        this.host = host;
        this.root = host.root;
        this.el = this.root.querySelector('[data-chart-fast-entry-deck]');

        if (!this.el) {
            return;
        }

        this.stage = this.el.parentElement;
        this.paper = this.host.config?.paper || {};
        this.apiBase = String(this.paper.apiBase || '/trader/paper/accounts').replace(/\/+$/, '');
        this.accountsUrl = this.paper.accountsUrl || '#';
        this.accounts = Array.isArray(this.paper.accounts) ? this.paper.accounts.slice() : [];
        this.pollMs = Math.max(700, Number(this.paper.pollMs || 1500));

        this.storage = this.loadStorage();
        this.accountNo = this.pickAccount();
        this.account = this.accounts.find((item) => item.account_no === this.accountNo) || null;

        this.snapshot = null;
        this.instrument = null;
        this.symbolCode = null;
        this.lastChartCode = undefined;
        this.busy = false;
        this.polling = false;
        this.destroyed = false;
        this.dragging = null;
        this.resizing = null;
        this.wheelAccum = 0;
        this.noticeTimer = null;
        this.pollTimer = null;
        this.bounds = null;
        this.listeners = [];

        this.slOn = true;
        this.tpOn = true;
        this.slAuto = true;
        this.tpAuto = true;
        this.lastSide = 'buy';
        this.qtyValue = '';
        this.slValue = '';
        this.tpValue = '';

        this.els = {
            drag: this.el.querySelector('[data-deck-drag]'),
            resize: this.el.querySelector('[data-deck-resize]'),
            account: this.el.querySelector('[data-deck-account]'),
            accountsLink: this.el.querySelector('[data-deck-accounts-link]'),
            empty: this.el.querySelector('[data-deck-empty]'),
            emptyLink: this.el.querySelector('[data-deck-empty-link]'),
            ticket: this.el.querySelector('[data-deck-ticket]'),
            symbolLabel: this.el.querySelector('[data-deck-symbol-label]'),
            liveDot: this.el.querySelector('[data-deck-live-dot]'),
            balance: this.el.querySelector('[data-deck-balance]'),
            equity: this.el.querySelector('[data-deck-equity]'),
            floating: this.el.querySelector('[data-deck-floating]'),
            free: this.el.querySelector('[data-deck-free]'),
            instrumentCode: this.el.querySelector('[data-deck-instrument-code]'),
            bid: this.el.querySelector('[data-deck-bid]'),
            ask: this.el.querySelector('[data-deck-ask]'),
            allowed: this.el.querySelector('[data-deck-allowed]'),
            sides: Array.from(this.el.querySelectorAll('[data-deck-side]')),
            sellPrice: this.el.querySelector('[data-deck-sell-price]'),
            buyPrice: this.el.querySelector('[data-deck-buy-price]'),
            dial: this.el.querySelector('[data-deck-dial]'),
            qty: this.el.querySelector('[data-deck-qty]'),
            qtySteps: Array.from(this.el.querySelectorAll('[data-deck-qty-step]')),
            qtyMeta: this.el.querySelector('[data-deck-qty-meta]'),
            slRow: this.el.querySelector('[data-deck-prot="sl"]'),
            tpRow: this.el.querySelector('[data-deck-prot="tp"]'),
            slToggle: this.el.querySelector('[data-deck-sl-toggle]'),
            tpToggle: this.el.querySelector('[data-deck-tp-toggle]'),
            slInput: this.el.querySelector('[data-deck-sl-input]'),
            tpInput: this.el.querySelector('[data-deck-tp-input]'),
            priceSteps: Array.from(this.el.querySelectorAll('[data-deck-price-step]')),
            rrChip: this.el.querySelector('[data-deck-rr-chip]'),
            riskValue: this.el.querySelector('[data-deck-risk-value]'),
            notice: this.el.querySelector('[data-deck-notice]'),
            cancel: this.el.querySelector('[data-deck-cancel]'),
            pending: this.el.querySelector('[data-deck-pending]'),
            closeAll: this.el.querySelector('[data-deck-close-all]'),
            closeAllCount: this.el.querySelector('[data-deck-close-all-count]'),
            openCount: this.el.querySelector('[data-deck-open-count]'),
            positions: this.el.querySelector('[data-deck-positions]'),
            positionsEmpty: this.el.querySelector('[data-deck-positions-empty]'),
        };
        this.els.sl = this.els.slInput;
        this.els.tp = this.els.tpInput;

        this.el.hidden = false;
        this.applyAccountVisibility();
        this.renderAccounts();
        this.bindEvents();
        this.applyBounds(this.clampedBounds(this.storage));

        if (!this.account) {
            return;
        }

        this.applyProtectionState();
        this.render();
        this.updateRr();
        this.poll();
        this.pollTimer = window.setInterval(() => this.poll(), this.pollMs);
    }

    /* ---------------------------------------------------------------- storage */

    loadStorage() {
        try {
            const raw = JSON.parse(window.localStorage.getItem(FAST_ENTRY_DECK_STORAGE_KEY) || '{}');

            return raw && typeof raw === 'object' ? raw : {};
        } catch {
            return {};
        }
    }

    saveStorage(patch) {
        this.storage = { ...this.loadStorage(), ...patch };

        try {
            window.localStorage.setItem(FAST_ENTRY_DECK_STORAGE_KEY, JSON.stringify(this.storage));
        } catch {
            /* storage may be unavailable (private mode) — bounds stay session-only */
        }
    }

    pickAccount() {
        const configSelected = this.paper.selected;
        const stored = this.storage.account;

        if (configSelected && this.accounts.some((item) => item.account_no === configSelected)) {
            return configSelected;
        }

        if (stored && this.accounts.some((item) => item.account_no === stored)) {
            return stored;
        }

        return this.accounts[0]?.account_no || null;
    }

    persistBounds() {
        if (!this.bounds) {
            return;
        }

        this.saveStorage({ x: this.bounds.x, y: this.bounds.y, w: this.bounds.w, h: this.bounds.h });
    }

    /* ---------------------------------------------------------------- bounds */

    clampedBounds(bounds = {}) {
        const source = bounds || {};
        const stageWidth = Math.max(1, this.stage?.clientWidth || this.root.clientWidth || 360);
        const stageHeight = Math.max(1, this.stage?.clientHeight || this.root.clientHeight || 420);
        const maxW = Math.max(240, stageWidth - DECK_MARGIN * 2);
        const maxH = Math.max(220, stageHeight - DECK_MARGIN * 2);
        const minW = Math.min(DECK_MIN_WIDTH, maxW);
        const minH = Math.min(DECK_MIN_HEIGHT, maxH);
        // Leave room at the bottom-right for the AI mascot on the default layout.
        const defaultH = Math.max(minH, Math.min(DECK_DEFAULT_HEIGHT, stageHeight - 96));
        const w = clamp(Number(source.w) || DECK_DEFAULT_WIDTH, minW, Math.min(DECK_MAX_WIDTH, maxW));
        const h = clamp(Number(source.h) || defaultH, minH, Math.min(DECK_MAX_HEIGHT, maxH));
        const defaultX = stageWidth - w - DECK_MARGIN - 4;
        const defaultY = DECK_MARGIN + 4;
        const hasX = source.x !== undefined && source.x !== null && Number.isFinite(Number(source.x));
        const hasY = source.y !== undefined && source.y !== null && Number.isFinite(Number(source.y));
        const x = clamp(hasX ? Number(source.x) : defaultX, DECK_MARGIN, Math.max(DECK_MARGIN, stageWidth - w - DECK_MARGIN));
        const y = clamp(hasY ? Number(source.y) : defaultY, DECK_MARGIN, Math.max(DECK_MARGIN, stageHeight - h - DECK_MARGIN));

        return { x: Math.round(x), y: Math.round(y), w: Math.round(w), h: Math.round(h) };
    }

    applyBounds(bounds) {
        const next = this.clampedBounds(bounds);
        this.bounds = next;
        this.el.style.left = `${next.x}px`;
        this.el.style.top = `${next.y}px`;
        this.el.style.width = `${next.w}px`;
        this.el.style.height = `${next.h}px`;
    }

    /* ---------------------------------------------------------------- events */

    bindEvents() {
        const on = (target, type, handler, options) => {
            if (!target) {
                return;
            }

            target.addEventListener(type, handler, options);
            this.listeners.push([target, type, handler, options]);
        };

        on(this.els.drag, 'pointerdown', (event) => this.startDrag(event));
        on(this.els.drag, 'dblclick', () => {
            this.applyBounds(this.clampedBounds({}));
            this.persistBounds();
        });
        on(this.els.resize, 'pointerdown', (event) => this.startResize(event));

        on(this.els.account, 'change', () => this.switchAccount(this.els.account.value));

        this.els.sides.forEach((button) => {
            on(button, 'click', () => this.execute(button.getAttribute('data-deck-side')));
        });

        this.els.qtySteps.forEach((button) => {
            on(button, 'click', () => this.stepQty(Number(button.getAttribute('data-deck-qty-step')) || 0));
        });

        on(this.els.qty, 'input', () => {
            this.qtyValue = this.els.qty.value;
            this.els.qty.classList.remove('is-invalid');
            this.updateRr();
        });
        on(this.els.qty, 'blur', () => this.commitQty());
        on(this.els.qty, 'keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.commitQty();
                this.els.qty.blur();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.stepQty(1);
            } else if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.stepQty(-1);
            }
        });

        on(this.els.dial, 'wheel', (event) => {
            if (!this.instrument) {
                return;
            }

            event.preventDefault();
            this.wheelAccum += event.deltaY;

            if (Math.abs(this.wheelAccum) < WHEEL_STEP_THRESHOLD) {
                return;
            }

            const direction = this.wheelAccum < 0 ? 1 : -1;
            this.wheelAccum = 0;
            this.stepQty(direction);
        }, { passive: false });

        on(this.els.dial, 'pointerdown', (event) => {
            if (event.target === this.els.qty || event.target.closest('input')) {
                return;
            }

            this.startDialDrag(event);
        });

        on(this.els.slToggle, 'change', () => this.onToggle('sl'));
        on(this.els.tpToggle, 'change', () => this.onToggle('tp'));

        [['sl', this.els.slInput], ['tp', this.els.tpInput]].forEach(([which, input]) => {
            on(input, 'input', () => {
                if (which === 'sl') {
                    this.slValue = input.value;
                    this.slAuto = false;
                } else {
                    this.tpValue = input.value;
                    this.tpAuto = false;
                }

                this.updateRr();
            });
            on(input, 'blur', () => this.commitPrice(which));
            on(input, 'keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    this.commitPrice(which);
                    input.blur();
                }
            });
        });
        [this.els.slInput, this.els.tpInput].forEach((input) => {
            on(input, 'pointerdown', () => {
                if (input === this.els.slInput) {
                    this.slAuto = false;
                } else {
                    this.tpAuto = false;
                }
            });
        });

        this.els.priceSteps.forEach((button) => {
            on(button, 'click', () => {
                const [which, dir] = String(button.getAttribute('data-deck-price-step') || '').split(':');

                if (which === 'sl') {
                    this.slAuto = false;
                } else {
                    this.tpAuto = false;
                }

                this.stepPrice(which, Number(dir) || 0);
            });
        });

        on(this.els.positions, 'click', (event) => {
            const closeOne = event.target.closest('[data-deck-close]');

            if (closeOne) {
                this.closePosition(Number(closeOne.getAttribute('data-deck-close')));
                return;
            }

            const closeGroup = event.target.closest('[data-deck-group-close]');

            if (closeGroup) {
                this.closeAll(closeGroup.getAttribute('data-deck-group-close'));
            }
        });

        on(this.els.closeAll, 'click', () => this.closeAll(this.symbolCode || null));

        on(window, 'resize', () => {
            if (this.bounds && !this.destroyed) {
                this.applyBounds(this.bounds);
            }
        });

        on(document, 'visibilitychange', () => {
            if (!document.hidden) {
                this.poll();
            }
        });
    }

    startDrag(event) {
        if ((event.button !== undefined && event.button !== 0) || event.target.closest('button, select, a, input')) {
            return;
        }

        event.preventDefault();
        const grip = this.els.drag;
        const start = { px: event.clientX, py: event.clientY, bx: this.bounds.x, by: this.bounds.y };

        this.dragging = start;
        this.el.classList.add('is-dragging');

        try {
            grip.setPointerCapture(event.pointerId);
        } catch {
            /* pointer capture optional */
        }

        this.dragMove = (e) => {
            if (!this.dragging) {
                return;
            }

            this.applyBounds({
                ...this.bounds,
                x: this.dragging.bx + (e.clientX - this.dragging.px),
                y: this.dragging.by + (e.clientY - this.dragging.py),
            });
        };
        this.dragEnd = () => {
            if (!this.dragging) {
                return;
            }

            this.dragging = null;
            this.el.classList.remove('is-dragging');
            window.removeEventListener('pointermove', this.dragMove);
            window.removeEventListener('pointerup', this.dragEnd);
            window.removeEventListener('pointercancel', this.dragEnd);
            this.persistBounds();
        };

        window.addEventListener('pointermove', this.dragMove);
        window.addEventListener('pointerup', this.dragEnd);
        window.addEventListener('pointercancel', this.dragEnd);
    }

    startResize(event) {
        if (event.button !== undefined && event.button !== 0) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const start = { px: event.clientX, py: event.clientY, bw: this.bounds.w, bh: this.bounds.h };

        this.resizing = start;
        this.el.classList.add('is-resizing');

        try {
            this.els.resize.setPointerCapture(event.pointerId);
        } catch {
            /* pointer capture optional */
        }

        this.resizeMove = (e) => {
            if (!this.resizing) {
                return;
            }

            this.applyBounds({
                ...this.bounds,
                w: this.resizing.bw + (e.clientX - this.resizing.px),
                h: this.resizing.bh + (e.clientY - this.resizing.py),
            });
        };
        this.resizeEnd = () => {
            if (!this.resizing) {
                return;
            }

            this.resizing = null;
            this.el.classList.remove('is-resizing');
            window.removeEventListener('pointermove', this.resizeMove);
            window.removeEventListener('pointerup', this.resizeEnd);
            window.removeEventListener('pointercancel', this.resizeEnd);
            this.persistBounds();
        };

        window.addEventListener('pointermove', this.resizeMove);
        window.addEventListener('pointerup', this.resizeEnd);
        window.addEventListener('pointercancel', this.resizeEnd);
    }

    startDialDrag(event) {
        if (!this.instrument) {
            return;
        }

        event.preventDefault();
        const startY = event.clientY;
        const startQty = this.numericQty();

        this.dialDragging = true;
        this.els.dial.classList.add('is-dragging');

        try {
            this.els.dial.setPointerCapture(event.pointerId);
        } catch {
            /* optional */
        }

        const move = (e) => {
            if (!this.dialDragging) {
                return;
            }

            const step = Number(this.instrument?.lot_step) || 0.01;
            const steps = Math.round((startY - e.clientY) / 12);

            if (steps === 0) {
                return;
            }

            this.setQty(startQty + steps * step);
        };
        const end = () => {
            this.dialDragging = false;
            this.els.dial.classList.remove('is-dragging');
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', end);
            window.removeEventListener('pointercancel', end);
            this.commitQty();
        };

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', end);
        window.addEventListener('pointercancel', end);
    }

    /* ---------------------------------------------------------------- accounts */

    renderAccounts() {
        if (this.els.accountsLink) {
            this.els.accountsLink.setAttribute('href', this.accountsUrl);
        }

        if (this.els.emptyLink) {
            this.els.emptyLink.setAttribute('href', this.accountsUrl);
        }

        const select = this.els.account;

        if (!select) {
            return;
        }

        select.innerHTML = '';

        if (this.accounts.length === 0) {
            const option = document.createElement('option');
            option.value = '';
            option.textContent = 'No paper account';
            select.appendChild(option);
            select.disabled = true;

            return;
        }

        select.disabled = false;

        this.accounts.forEach((account) => {
            const option = document.createElement('option');
            option.value = account.account_no;
            option.textContent = `${account.name} · ${account.account_no}`;
            select.appendChild(option);
        });

        select.value = this.accountNo || '';
    }

    applyAccountVisibility() {
        const hasAccount = !!this.account;
        this.el.classList.toggle('is-no-account', !hasAccount);

        if (this.els.empty) {
            this.els.empty.hidden = hasAccount;
        }

        if (this.els.account) {
            this.els.account.disabled = this.accounts.length === 0;
        }
    }

    switchAccount(accountNo) {
        const next = this.accounts.find((item) => item.account_no === accountNo);

        if (!next) {
            return;
        }

        this.accountNo = next.account_no;
        this.account = next;
        this.snapshot = null;
        this.saveStorage({ account: this.accountNo });
        this.clearNotice();
        this.poll();
    }

    handleMissingAccount() {
        this.accounts = this.accounts.filter((item) => item.account_no !== this.accountNo);
        this.account = this.accounts[0] || null;
        this.accountNo = this.account?.account_no || null;
        this.polling = false;
        this.renderAccounts();
        this.applyAccountVisibility();

        if (!this.account) {
            this.clearPollTimer();
        }
    }

    /* ---------------------------------------------------------------- API */

    currentSymbolCode() {
        const meta = this.host.instrumentMeta;

        if (meta && meta.type === 'symbol' && typeof meta.code === 'string' && meta.code !== '') {
            return meta.code;
        }

        return null;
    }

    async request(method, url, body) {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };

        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
        }

        if (token !== '') {
            headers['X-CSRF-TOKEN'] = token;
        }

        const response = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            body: body !== undefined ? JSON.stringify(body) : undefined,
        });

        let json = null;

        try {
            json = await response.json();
        } catch {
            json = null;
        }

        return { ok: response.ok, status: response.status, json };
    }

    async poll() {
        if (this.destroyed || !this.accountNo || this.polling) {
            return;
        }

        this.polling = true;

        try {
            const chartCode = this.currentSymbolCode();
            const query = chartCode ? `?symbol=${encodeURIComponent(chartCode)}` : '';
            const response = await this.request('GET', `${this.apiBase}/${encodeURIComponent(this.accountNo)}${query}`);

            if (this.destroyed) {
                return;
            }

            if (response.status === 404) {
                this.handleMissingAccount();

                return;
            }

            if (!response.ok || !response.json) {
                this.setLiveStatus('off');

                return;
            }

            const payload = response.json;
            this.snapshot = payload;

            const instrument = payload.instrument && typeof payload.instrument === 'object' ? payload.instrument : null;
            const nextCode = instrument?.code || chartCode || null;
            const codeChanged = nextCode !== this.symbolCode || chartCode !== this.lastChartCode;

            this.lastChartCode = chartCode;
            this.instrument = instrument;
            this.symbolCode = nextCode;

            if (codeChanged && instrument) {
                this.resetTicket();
            } else if (instrument) {
                this.syncAutoProtection();
            }

            this.setLiveStatus('live');
            this.render();
        } catch {
            this.setLiveStatus('off');
        } finally {
            this.polling = false;
        }
    }

    setLiveStatus(status) {
        const dot = this.els.liveDot;

        if (!dot) {
            return;
        }

        dot.classList.toggle('is-off', status === 'off');
        dot.title = status === 'live' ? 'Paper engine live' : 'Connection issue — retry ho raha hai';
    }

    clearPollTimer() {
        if (this.pollTimer) {
            window.clearInterval(this.pollTimer);
            this.pollTimer = null;
        }
    }

    /* ---------------------------------------------------------------- ticket state */

    digits() {
        const digits = Number(this.instrument?.digits);

        return Number.isFinite(digits) ? digits : 2;
    }

    qtyDecimals() {
        return decimalsFromStep(this.instrument?.lot_step ?? 0.01);
    }

    priceStep() {
        const inst = this.instrument;
        const step = Number(inst?.price_step);

        if (Number.isFinite(step) && step > 0) {
            return step;
        }

        const tick = Number(inst?.tick_size);

        return Number.isFinite(tick) && tick > 0 ? tick * 10 : 0.01;
    }

    normalizeQty(value) {
        const inst = this.instrument;

        if (!inst) {
            return null;
        }

        const step = Number(inst.lot_step) || 0.01;
        const min = Number(inst.lot_min) || step;
        const max = Number(inst.lot_max) || 200;
        let n = Number(String(value ?? '').replace(',', '.'));

        if (!Number.isFinite(n) || n <= 0) {
            n = min;
        }

        n = Math.round(n / step) * step;
        n = clamp(n, min, max);

        return Number(n.toFixed(8));
    }

    numericQty() {
        return this.normalizeQty(this.els.qty.value) ?? Number(this.instrument?.lot_min) ?? 0.01;
    }

    setQty(value) {
        const normalized = this.normalizeQty(value);

        if (normalized === null) {
            return;
        }

        this.qtyValue = normalized.toFixed(this.qtyDecimals());
        this.els.qty.value = this.qtyValue;
        this.els.qty.classList.remove('is-invalid');
        this.updateRr();
    }

    commitQty() {
        if (!this.instrument) {
            return;
        }

        const raw = String(this.els.qty.value ?? '').trim();
        const parsed = Number(raw.replace(',', '.'));

        if (raw === '' || !Number.isFinite(parsed) || parsed <= 0) {
            this.els.qty.classList.add('is-invalid');
            this.setQty(this.instrument.lot_min);
            this.els.qty.classList.remove('is-invalid');

            return;
        }

        this.setQty(parsed);
    }

    stepQty(direction) {
        if (!this.instrument || direction === 0) {
            return;
        }

        const step = Number(this.instrument.lot_step) || 0.01;
        this.setQty(this.numericQty() + direction * step);
    }

    resetTicket() {
        const inst = this.instrument;

        if (!inst) {
            return;
        }

        const suggestion = inst.suggestions || {};

        this.slValue = suggestion.sl !== null && suggestion.sl !== undefined ? Number(suggestion.sl).toFixed(this.digits()) : '';
        this.tpValue = suggestion.tp !== null && suggestion.tp !== undefined ? Number(suggestion.tp).toFixed(this.digits()) : '';
        this.slAuto = true;
        this.tpAuto = true;
        this.lastSide = 'buy';
        this.els.sl.value = this.slValue;
        this.els.tp.value = this.tpValue;
        this.setQty(inst.lot_min ?? inst.lot_step ?? 0.01);
        this.applyProtectionState();
        this.updateRr();
    }

    /**
     * Auto mode follows live price movements with the default SL/TP suggestion
     * (so flipping BUY <-> SELL never fails direction checks on a stale default).
     * Once the trader edits a price manually, it stays exactly where they put it.
     */
    syncAutoProtection() {
        const inst = this.instrument;

        if (!inst) {
            return;
        }

        const suggestion = inst.suggestions_by_side?.[this.lastSide] || inst.suggestions || {};
        const digits = this.digits();
        let changed = false;

        if (this.slOn && this.slAuto && suggestion.sl !== null && suggestion.sl !== undefined) {
            const next = Number(suggestion.sl).toFixed(digits);

            if (this.els.sl.value !== next) {
                this.els.sl.value = next;
                this.slValue = next;
                changed = true;
            }
        }

        if (this.tpOn && this.tpAuto && suggestion.tp !== null && suggestion.tp !== undefined) {
            const next = Number(suggestion.tp).toFixed(digits);

            if (this.els.tp.value !== next) {
                this.els.tp.value = next;
                this.tpValue = next;
                changed = true;
            }
        }

        if (changed) {
            this.updateRr();
        }
    }

    onToggle(which) {
        if (which === 'sl') {
            this.slOn = !!this.els.slToggle.checked;
        } else {
            this.tpOn = !!this.els.tpToggle.checked;
        }

        const input = which === 'sl' ? this.els.sl : this.els.tp;
        const on = which === 'sl' ? this.slOn : this.tpOn;
        const isAuto = which === 'sl' ? this.slAuto : this.tpAuto;
        const suggestion = (this.instrument?.suggestions_by_side?.[this.lastSide] || this.instrument?.suggestions || {})[which];

        if (on && input && suggestion !== null && suggestion !== undefined && (isAuto || input.value.trim() === '')) {
            input.value = Number(suggestion).toFixed(this.digits());

            if (which === 'sl') {
                this.slAuto = true;
            } else {
                this.tpAuto = true;
            }
        }

        if (input) {
            if (which === 'sl') {
                this.slValue = input.value;
            } else {
                this.tpValue = input.value;
            }
        }

        this.applyProtectionState();
        this.updateRr();
    }

    applyProtectionState() {
        if (this.els.slToggle) {
            this.els.slToggle.checked = this.slOn;
        }

        if (this.els.tpToggle) {
            this.els.tpToggle.checked = this.tpOn;
        }

        this.els.slRow?.classList.toggle('is-off', !this.slOn);
        this.els.tpRow?.classList.toggle('is-off', !this.tpOn);

        const hasInstrument = !!this.instrument;

        if (this.els.slInput) {
            this.els.slInput.disabled = !this.slOn || !hasInstrument;
        }

        if (this.els.tpInput) {
            this.els.tpInput.disabled = !this.tpOn || !hasInstrument;
        }

        this.els.priceSteps.forEach((button) => {
            const which = String(button.getAttribute('data-deck-price-step') || '').split(':')[0];
            const enabled = hasInstrument && (which === 'sl' ? this.slOn : this.tpOn);
            button.disabled = !enabled;
        });
    }

    commitPrice(which) {
        const input = which === 'sl' ? this.els.sl : this.els.tp;
        const previous = which === 'sl' ? this.slValue : this.tpValue;

        if (!input) {
            return;
        }

        if (!this.instrument) {
            return;
        }

        const raw = String(input.value ?? '').trim();

        if (raw === '') {
            if (which === 'sl') {
                this.slValue = '';
            } else {
                this.tpValue = '';
            }

            this.updateRr();

            return;
        }

        const parsed = Number(raw.replace(',', '.'));

        if (!Number.isFinite(parsed) || parsed <= 0) {
            input.value = previous || '';

            return;
        }

        const formatted = parsed.toFixed(this.digits());
        input.value = formatted;

        if (which === 'sl') {
            this.slValue = formatted;
        } else {
            this.tpValue = formatted;
        }

        this.updateRr();
    }

    stepPrice(which, direction) {
        if (!this.instrument || direction === 0) {
            return;
        }

        const input = which === 'sl' ? this.els.sl : this.els.tp;

        if (!input || input.disabled) {
            return;
        }

        const current = Number(String(input.value).replace(',', '.'));
        const base = Number.isFinite(current) && current > 0 ? current : Number(this.instrument.suggestions?.[which] ?? 0);

        if (!Number.isFinite(base) || base <= 0) {
            return;
        }

        const next = (base + direction * this.priceStep()).toFixed(this.digits());
        input.value = next;

        if (which === 'sl') {
            this.slValue = next;
        } else {
            this.tpValue = next;
        }

        this.updateRr();
    }

    updateRr() {
        if (!this.els.rrChip || !this.els.riskValue) {
            return;
        }

        const inst = this.instrument;

        if (!inst) {
            this.els.rrChip.textContent = 'R:R —';
            this.els.rrChip.className = 'chart-deck__rr-chip';
            this.els.riskValue.textContent = '';
            this.els.rrChip.dataset.state = 'flat';

            return;
        }

        const qty = this.normalizeQty(this.els.qty.value);
        const slRaw = this.slOn ? Number(String(this.els.sl.value).replace(',', '.')) : NaN;
        const tpRaw = this.tpOn ? Number(String(this.els.tp.value).replace(',', '.')) : NaN;
        const sl = Number.isFinite(slRaw) && slRaw > 0 ? slRaw : null;
        const tp = Number.isFinite(tpRaw) && tpRaw > 0 ? tpRaw : null;
        const bid = Number(inst.bid);
        const ask = Number(inst.ask);
        const mid = Number.isFinite(bid) && Number.isFinite(ask) && bid > 0 && ask > 0 ? (bid + ask) / 2 : null;
        const symbol = this.account?.currency_symbol || this.snapshot?.currency_symbol || '$';
        const contract = Number(inst.contract_size) || 1;

        if (sl === null) {
            this.els.rrChip.textContent = 'No SL attached';
            this.els.rrChip.className = 'chart-deck__rr-chip is-warn';
            this.els.rrChip.dataset.state = 'no-sl';
            this.els.riskValue.textContent = qty ? `Qty ${formatQtyShort(qty)} lots` : '';

            return;
        }

        const reference = mid ?? (Number.isFinite(ask) && ask > 0 ? ask : sl);
        const riskDistance = Math.abs(reference - sl);
        const hasTp = tp !== null && Math.abs(reference - tp) > 0;
        const rewardDistance = hasTp ? Math.abs(tp - reference) : null;
        const rr = hasTp && riskDistance > 0 ? rewardDistance / riskDistance : null;
        const riskAmount = riskDistance * (qty || 0) * contract;
        const rewardAmount = rewardDistance !== null ? rewardDistance * (qty || 0) * contract : null;

        let tone = '';

        if (rr !== null) {
            tone = rr >= 1.5 ? 'is-good' : (rr < 1 ? 'is-warn' : '');
            this.els.rrChip.textContent = `R:R 1:${rr.toFixed(2)}`;
            this.els.rrChip.dataset.state = 'rr';
        } else {
            tone = 'is-warn';
            this.els.rrChip.textContent = 'TP off';
            this.els.rrChip.dataset.state = 'no-tp';
        }

        this.els.rrChip.className = `chart-deck__rr-chip ${tone}`.trim();

        if (qty) {
            this.els.riskValue.textContent = rewardAmount !== null
                ? `Risk ≈ ${formatMoney(riskAmount, symbol)} · Reward ≈ ${formatMoney(rewardAmount, symbol)}`
                : `Risk ≈ ${formatMoney(riskAmount, symbol)}`;
        } else {
            this.els.riskValue.textContent = '';
        }
    }

    /* ---------------------------------------------------------------- render */

    money(value, signed = false) {
        const symbol = this.snapshot?.currency_symbol || this.account?.currency_symbol || '$';

        return formatMoney(value, symbol, signed);
    }

    priceDigitsFor(symbol) {
        if (this.instrument && this.instrument.code === symbol) {
            return this.digits();
        }

        return null;
    }

    priceText(price, symbol) {
        const n = Number(price);

        if (!Number.isFinite(n)) {
            return '—';
        }

        return n.toFixed(this.priceDigitsFor(symbol) ?? autoPriceDigits(n));
    }

    render() {
        if (this.destroyed || !this.el) {
            return;
        }

        this.renderInstrument();

        if (!this.snapshot) {
            return;
        }

        this.renderStats(this.snapshot);
        this.renderPositions(this.snapshot);
        this.renderActions(this.snapshot);
        this.applyProtectionState();
    }

    renderStats(snapshot) {
        if (this.els.balance) {
            this.els.balance.textContent = this.money(snapshot.balance);
        }

        if (this.els.equity) {
            this.els.equity.textContent = this.money(snapshot.equity);
        }

        if (this.els.floating) {
            const floating = Number(snapshot.floating_pnl) || 0;
            this.els.floating.textContent = formatMoney(floating, snapshot.currency_symbol || '$', true);
            this.els.floating.classList.toggle('is-up', floating > 0);
            this.els.floating.classList.toggle('is-down', floating < 0);
        }

        if (this.els.free) {
            this.els.free.textContent = this.money(snapshot.free_margin);
        }
    }

    renderInstrument() {
        const inst = this.instrument;
        const chartCode = this.currentSymbolCode();
        const code = inst?.code || chartCode || null;

        if (this.els.symbolLabel) {
            this.els.symbolLabel.textContent = code || 'No symbol';
        }

        if (this.els.instrumentCode) {
            this.els.instrumentCode.textContent = code || (chartCode === null ? 'Chart not tradable' : '—');
        }

        const hasQuote = !!inst && Number(inst.bid) > 0 && Number(inst.ask) > 0;
        const bidText = hasQuote ? this.priceText(inst.bid, inst.code) : '—';
        const askText = hasQuote ? this.priceText(inst.ask, inst.code) : '—';

        if (this.els.bid) {
            this.els.bid.textContent = bidText;
        }

        if (this.els.ask) {
            this.els.ask.textContent = askText;
        }

        if (this.els.sellPrice) {
            this.els.sellPrice.textContent = bidText;
        }

        if (this.els.buyPrice) {
            this.els.buyPrice.textContent = askText;
        }

        const allowed = !!inst && inst.available !== false && inst.allowed !== false;

        if (this.els.allowed) {
            this.els.allowed.hidden = !inst || allowed;
            this.els.allowed.textContent = inst && inst.available === false ? 'No feed' : 'Not in account';
        }

        const canTrade = !!this.account && allowed && hasQuote && !this.busy;

        this.els.sides.forEach((button) => {
            button.disabled = !canTrade;
            button.title = canTrade
                ? `One-click ${button.getAttribute('data-deck-side') === 'buy' ? 'buy' : 'sell'} at market`
                : (!inst || inst.available === false ? 'Is symbol ka price available nahi hai' : (!allowed ? 'Ye symbol is paper account me allowed nahi hai' : 'Trade abhi possible nahi'));
        });

        const qtyEnabled = !!inst && !!this.account && !this.busy;

        if (this.els.qty) {
            this.els.qty.disabled = !qtyEnabled;
        }

        this.els.qtySteps.forEach((button) => {
            button.disabled = !qtyEnabled;
        });

        if (this.els.qtyMeta) {
            this.els.qtyMeta.textContent = inst
                ? `Step ${formatQtyShort(inst.lot_step)} · Min ${formatQtyShort(inst.lot_min)} · Max ${formatQtyShort(inst.lot_max)}`
                : 'Lot specs instrument load hone par aayenge';
        }
    }

    renderActions(snapshot) {
        const positions = Array.isArray(snapshot.positions) ? snapshot.positions : [];
        const currentCount = this.symbolCode ? positions.filter((p) => p.symbol === this.symbolCode).length : positions.length;

        if (this.els.closeAllCount) {
            this.els.closeAllCount.textContent = String(currentCount);
        }

        if (this.els.closeAll) {
            this.els.closeAll.disabled = this.busy || currentCount === 0;
            this.els.closeAll.title = currentCount === 0
                ? 'Koi open position nahi hai'
                : `Close all ${currentCount} ${this.symbolCode ? this.symbolCode + ' ' : ''}positions at market`;
        }

        if (this.els.cancel) {
            this.els.cancel.disabled = true;
        }

        if (this.els.pending) {
            this.els.pending.textContent = String(snapshot.pending_orders ?? 0);
        }
    }

    renderPositions(snapshot) {
        const list = this.els.positions;
        const empty = this.els.positionsEmpty;
        const positions = Array.isArray(snapshot.positions) ? snapshot.positions : [];

        if (this.els.openCount) {
            this.els.openCount.textContent = `${snapshot.open_positions ?? positions.length} open`;
        }

        if (!list) {
            return;
        }

        if (positions.length === 0) {
            list.innerHTML = '';

            if (empty) {
                empty.hidden = false;
            }

            return;
        }

        if (empty) {
            empty.hidden = true;
        }

        const previousScroll = list.scrollTop;
        const groups = new Map();

        positions.forEach((position) => {
            const symbol = position.symbol || '—';

            if (!groups.has(symbol)) {
                groups.set(symbol, { symbol, tickets: [], qty: 0, pnl: 0 });
            }

            const group = groups.get(symbol);
            group.tickets.push(position);
            group.qty += Number(position.qty) || 0;
            group.pnl += Number(position.floating_pnl) || 0;
        });

        const current = this.symbolCode;
        const ordered = Array.from(groups.values()).sort((a, b) => {
            if (a.symbol === current && b.symbol !== current) {
                return -1;
            }

            if (b.symbol === current && a.symbol !== current) {
                return 1;
            }

            return a.symbol.localeCompare(b.symbol);
        });

        const disabled = this.busy ? ' disabled' : '';

        list.innerHTML = ordered.map((group) => {
            const pnl = Number(group.pnl) || 0;
            const pnlClass = pnl > 0 ? 'chart-deck__pnl-up' : (pnl < 0 ? 'chart-deck__pnl-down' : 'chart-deck__pnl-flat');
            const pnlText = formatMoney(pnl, snapshot.currency_symbol || '$', true);
            const showTickets = group.symbol === current || !current;
            let ticketsHtml = '';

            if (showTickets) {
                const sorted = group.tickets.slice().sort((a, b) => Number(b.id) - Number(a.id));
                const visible = sorted.slice(0, MAX_VISIBLE_TICKETS);
                const hidden = sorted.length - visible.length;

                ticketsHtml = visible.map((position) => {
                    const side = position.side === 'sell' ? 'sell' : 'buy';
                    const pnlValue = Number(position.floating_pnl) || 0;
                    const tone = pnlValue > 0 ? 'chart-deck__pnl-up' : (pnlValue < 0 ? 'chart-deck__pnl-down' : 'chart-deck__pnl-flat');

                    return `<div class="chart-deck__ticket-row is-${side}" data-ticket-id="${Number(position.id)}">
                        <span class="chart-deck__ticket-side">${side === 'buy' ? 'BUY' : 'SELL'}</span>
                        <span class="chart-deck__ticket-qty">${escapeHtml(formatQtyShort(position.qty))}</span>
                        <span class="chart-deck__ticket-entry">@ ${escapeHtml(this.priceText(position.entry_price, group.symbol))}</span>
                        <span class="chart-deck__ticket-pnl ${tone}">${escapeHtml(formatMoney(pnlValue, snapshot.currency_symbol || '$', true))}</span>
                        <button type="button" class="chart-deck__ticket-close" data-deck-close="${Number(position.id)}"${disabled} aria-label="Close position ${Number(position.id)}" title="Close position #${Number(position.id)} at market">×</button>
                    </div>`;
                }).join('');

                if (hidden > 0) {
                    ticketsHtml += `<div class="chart-deck__more">+${hidden} older tickets hidden — Close All se sab ek saath exit karo</div>`;
                }
            }

            return `<div class="chart-deck__group${group.symbol === current ? ' is-current' : ''}" data-deck-group="${escapeHtml(group.symbol)}">
                <div class="chart-deck__group-head">
                    <span class="chart-deck__group-symbol">${escapeHtml(group.symbol)}</span>
                    <span class="chart-deck__group-meta">${group.tickets.length} ${group.tickets.length === 1 ? 'ticket' : 'tickets'} · ${escapeHtml(formatQtyShort(group.qty))} lots</span>
                    <span class="chart-deck__group-pnl ${pnlClass}">${escapeHtml(pnlText)}</span>
                    <button type="button" class="chart-deck__group-close" data-deck-group-close="${escapeHtml(group.symbol)}"${disabled} title="Close all ${escapeHtml(group.symbol)} positions">Close all</button>
                </div>
                ${ticketsHtml}
            </div>`;
        }).join('');

        list.scrollTop = previousScroll;
    }

    /* ---------------------------------------------------------------- actions */

    setBusy(busy) {
        this.busy = busy;
        this.el.classList.toggle('is-busy', busy);

        if (this.snapshot) {
            this.render();
        } else {
            this.renderInstrument();
        }
    }

    canExecute() {
        const inst = this.instrument;

        return !!this.accountNo && !!inst && inst.available !== false && inst.allowed !== false && !this.busy;
    }

    makeClientId() {
        return `deck-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
    }

    async execute(side) {
        if (!this.canExecute() || (side !== 'buy' && side !== 'sell')) {
            return;
        }

        const inst = this.instrument;
        const qty = this.normalizeQty(this.els.qty.value);

        if (!qty) {
            this.flash('error', 'Qty valid honi chahiye.');

            return;
        }

        // Auto mode: brackets follow the pressed side (long SL below / short SL above).
        // Manual mode: the trader's typed prices are sent exactly as shown.
        this.lastSide = side;
        const sideDefaults = inst.suggestions_by_side?.[side] || null;
        let slText = this.slOn ? String(this.els.sl.value).trim() : '';
        let tpText = this.tpOn ? String(this.els.tp.value).trim() : '';

        if (this.slOn && this.slAuto && sideDefaults && sideDefaults.sl !== null && sideDefaults.sl !== undefined) {
            slText = Number(sideDefaults.sl).toFixed(this.digits());
            this.els.sl.value = slText;
            this.slValue = slText;
        }

        if (this.tpOn && this.tpAuto && sideDefaults && sideDefaults.tp !== null && sideDefaults.tp !== undefined) {
            tpText = Number(sideDefaults.tp).toFixed(this.digits());
            this.els.tp.value = tpText;
            this.tpValue = tpText;
        }

        const payload = {
            symbol: inst.code,
            side,
            qty,
            client_order_id: this.makeClientId(),
        };

        if (this.slOn) {
            const sl = Number(slText.replace(',', '.'));

            if (Number.isFinite(sl) && sl > 0) {
                payload.sl_price = sl;
            }
        }

        if (this.tpOn) {
            const tp = Number(tpText.replace(',', '.'));

            if (Number.isFinite(tp) && tp > 0) {
                payload.tp_price = tp;
            }
        }

        this.updateRr();

        this.setBusy(true);
        this.clearNotice();

        try {
            const response = await this.request('POST', `${this.apiBase}/${encodeURIComponent(this.accountNo)}/orders`, payload);

            if (this.destroyed) {
                return;
            }

            if (response.ok && response.json?.ok) {
                if (response.json.snapshot) {
                    this.snapshot = response.json.snapshot;
                }

                const position = response.json.position || {};
                const sideLabel = side === 'buy' ? 'BUY' : 'SELL';
                const entryText = this.priceText(position.entry_price, inst.code);
                this.flash('success', `${sideLabel} ${formatQtyShort(position.qty)} ${position.symbol || inst.code} filled @ ${entryText} · #${position.id}`);

                if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                    navigator.vibrate(12);
                }
            } else if (response.status === 404) {
                this.flash('error', 'Account nahi mila — paper accounts page se account check karo.');
            } else {
                this.flash('error', firstErrorMessage(response.json, `Order reject ho gaya (${response.status}).`));
            }
        } catch {
            this.flash('error', 'Network error — order submit nahi hua.');
        } finally {
            if (!this.destroyed) {
                this.setBusy(false);
                this.render();
            }
        }
    }

    async closePosition(positionId) {
        if (this.busy || !Number.isFinite(positionId)) {
            return;
        }

        this.setBusy(true);
        this.clearNotice();

        try {
            const response = await this.request('POST', `${this.apiBase}/${encodeURIComponent(this.accountNo)}/positions/${positionId}/close`);

            if (this.destroyed) {
                return;
            }

            if (response.ok && response.json?.ok) {
                if (response.json.snapshot) {
                    this.snapshot = response.json.snapshot;
                }

                const position = response.json.position || {};
                const pnl = Number(position.realized_pnl) || 0;
                const symbol = this.snapshot?.currency_symbol || '$';
                this.flash('success', `Closed #${position.id} @ ${this.priceText(position.close_price, position.symbol)} · P&L ${formatMoney(pnl, symbol, true)}`);
            } else {
                this.flash('error', firstErrorMessage(response.json, `Close nahi ho paya (${response.status}).`));
            }
        } catch {
            this.flash('error', 'Network error — position close nahi hua.');
        } finally {
            if (!this.destroyed) {
                this.setBusy(false);
                this.render();
            }
        }
    }

    async closeAll(symbol) {
        if (this.busy || !this.accountNo) {
            return;
        }

        const body = symbol ? { symbol } : {};
        this.setBusy(true);
        this.clearNotice();

        try {
            const response = await this.request('POST', `${this.apiBase}/${encodeURIComponent(this.accountNo)}/positions/close-all`, body);

            if (this.destroyed) {
                return;
            }

            if (response.ok && response.json?.ok) {
                if (response.json.snapshot) {
                    this.snapshot = response.json.snapshot;
                }

                const closed = Number(response.json.closed) || 0;
                const total = Number(response.json.total_pnl) || 0;
                const symbolCurrency = this.snapshot?.currency_symbol || '$';

                if (closed === 0) {
                    this.flash('info', 'Koi open position nahi thi.');
                } else {
                    this.flash('success', `${closed} position${closed === 1 ? '' : 's'} closed · Total P&L ${formatMoney(total, symbolCurrency, true)}`);

                    if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                        navigator.vibrate([10, 30, 10]);
                    }
                }
            } else {
                this.flash('error', firstErrorMessage(response.json, `Close all nahi ho paya (${response.status}).`));
            }
        } catch {
            this.flash('error', 'Network error — close all nahi hua.');
        } finally {
            if (!this.destroyed) {
                this.setBusy(false);
                this.render();
            }
        }
    }

    flash(type, message) {
        const notice = this.els.notice;

        if (!notice) {
            return;
        }

        notice.textContent = message;
        notice.className = `chart-deck__notice is-${type}`;
        notice.hidden = false;

        if (this.noticeTimer) {
            window.clearTimeout(this.noticeTimer);
        }

        this.noticeTimer = window.setTimeout(() => {
            if (this.els.notice) {
                this.els.notice.hidden = true;
            }
        }, NOTICE_TIMEOUT_MS);
    }

    clearNotice() {
        if (this.noticeTimer) {
            window.clearTimeout(this.noticeTimer);
            this.noticeTimer = null;
        }

        if (this.els.notice) {
            this.els.notice.hidden = true;
            this.els.notice.textContent = '';
        }
    }

    /* ---------------------------------------------------------------- teardown */

    destroy() {
        this.destroyed = true;
        this.clearPollTimer();

        if (this.noticeTimer) {
            window.clearTimeout(this.noticeTimer);
            this.noticeTimer = null;
        }

        ['dragMove', 'dragEnd', 'resizeMove', 'resizeEnd'].forEach((key) => {
            if (this[key]) {
                window.removeEventListener('pointermove', this[key]);
                window.removeEventListener('pointerup', this[key]);
                window.removeEventListener('pointercancel', this[key]);
                this[key] = null;
            }
        });

        this.listeners.forEach(([target, type, handler, options]) => {
            target.removeEventListener(type, handler, options);
        });
        this.listeners = [];

        if (this.el) {
            this.el.remove();
        }
    }
}
