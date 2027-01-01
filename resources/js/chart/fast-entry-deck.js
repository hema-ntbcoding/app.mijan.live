/**
 * Fast Entry Deck — draggable + resizable keypad-style paper trading panel.
 * Lives on top of the chart canvas, binds to the trader's active paper accounts
 * via /trader/paper/accounts/{accountNo} API, and saves position/size per device.
 */

export const FAST_ENTRY_DECK_STORAGE_KEY = 'mijan:chart:fast-entry-deck';

const DECK_DEFAULT_WIDTH = 322;
const DECK_DEFAULT_HEIGHT = 502;
const DECK_MIN_WIDTH = 282;
const DECK_MAX_WIDTH = 560;
const DECK_MIN_HEIGHT = 300;
const DECK_MAX_HEIGHT = 820;
const DECK_MARGIN = 8;
const MAX_VISIBLE_TICKETS = 60;
const MAX_VISIBLE_ORDERS = 60;
const WHEEL_STEP_THRESHOLD = 24;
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
        this.open = this.storage.open !== false;
        this.accountNo = this.pickAccount();
        this.account = this.accounts.find((item) => item.account_no === this.accountNo) || null;

        this.snapshot = null;
        this.policy = {};
        this.instrument = null;
        this.symbolCode = null;
        this.lastChartCode = undefined;
        this.busy = false;
        this.inFlight = 0;
        this.actionQueue = Promise.resolve();
        this.activeTab = 'order';
        this.wheelTargets = ['sl', 'tp'];
        this.qtyAngle = 0;
        this.spins = {};
        this.pollSoonTimer = null;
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
        this.orderType = 'market';
        this.limitValue = '';
        this.stopValue = '';
        this.limitAuto = true;
        this.stopAuto = true;
        this.priceWheels = {};
        this.wheelAngles = [0, 0];
        this.wheelDrag = null;
        this.wheelMoveHandler = null;
        this.wheelEndHandler = null;
        this.lineLayer = null;
        this.lineEls = null;
        this.lineDrag = null;
        this.lineFrame = null;
        this.lineResizeObserver = null;

        this.els = {
            toggle: this.root.querySelector('[data-chart-fast-entry-toggle]'),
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
            types: Array.from(this.el.querySelectorAll('[data-deck-type]')),
            pendingPrices: this.el.querySelector('[data-deck-pending-prices]'),
            pendingRowStop: this.el.querySelector('[data-deck-pending-row="stop"]'),
            pendingRowLimit: this.el.querySelector('[data-deck-pending-row="limit"]'),
            stopInput: this.el.querySelector('[data-deck-stop-input]'),
            limitInput: this.el.querySelector('[data-deck-limit-input]'),
            pendingSteps: Array.from(this.el.querySelectorAll('[data-deck-pending-step]')),
            ordersWrap: this.el.querySelector('[data-deck-orders-wrap]'),
            orders: this.el.querySelector('[data-deck-orders]'),
            pendingCount: this.el.querySelector('[data-deck-pending-count]'),
            sides: Array.from(this.el.querySelectorAll('[data-deck-side]')),
            sellPrice: this.el.querySelector('[data-deck-sell-price]'),
            buyPrice: this.el.querySelector('[data-deck-buy-price]'),
            qtySpin: this.el.querySelector('[data-deck-spin="qty"]'),
            qtyRail: this.el.querySelector('[data-deck-spin-rail="qty"]'),
            qty: this.el.querySelector('[data-deck-qty]'),
            qtySteps: Array.from(this.el.querySelectorAll('[data-deck-qty-step]')),
            qtyMeta: this.el.querySelector('[data-deck-qty-meta]'),
            policyLine: this.el.querySelector('[data-deck-policy]'),
            slRow: this.el.querySelector('[data-deck-prot="sl"]'),
            tpRow: this.el.querySelector('[data-deck-prot="tp"]'),
            slToggle: this.el.querySelector('[data-deck-sl-toggle]'),
            tpToggle: this.el.querySelector('[data-deck-tp-toggle]'),
            slInput: this.el.querySelector('[data-deck-sl-input]'),
            tpInput: this.el.querySelector('[data-deck-tp-input]'),
            wheelEls: [0, 1].map((slot) => this.el.querySelector(`[data-deck-spin="${slot}"]`)),
            wheelRails: [0, 1].map((slot) => this.el.querySelector(`[data-deck-spin-rail="${slot}"]`)),
            wheelLabels: Array.from(this.el.querySelectorAll('[data-deck-wheel-cycle]')),
            wheelInputs: Array.from(this.el.querySelectorAll('[data-deck-wheel-input]')),
            wheelRows: Array.from(this.el.querySelectorAll('[data-deck-wheel-target]')),
            priceSteps: Array.from(this.el.querySelectorAll('[data-deck-price-step]')),
            rrChip: this.el.querySelector('[data-deck-rr-chip]'),
            riskValue: this.el.querySelector('[data-deck-risk-value]'),
            notice: this.el.querySelector('[data-deck-notice]'),
            tabs: Array.from(this.el.querySelectorAll('[data-deck-tab]')),
            panels: Array.from(this.el.querySelectorAll('[data-deck-panel]')),
            positionsTabBadge: this.el.querySelector('[data-deck-tab-positions-badge]'),
            ordersSummary: this.el.querySelector('[data-deck-orders-summary]'),
            openSummary: this.el.querySelector('[data-deck-open-summary]'),
            marginSummary: this.el.querySelector('[data-deck-margin-summary]'),
            posBalance: this.el.querySelector('[data-deck-pos-balance]'),
            posEquity: this.el.querySelector('[data-deck-pos-equity]'),
            posFloating: this.el.querySelector('[data-deck-pos-floating]'),
            posFree: this.el.querySelector('[data-deck-pos-free]'),
            posOrders: this.el.querySelector('[data-deck-pos-orders]'),
            cancelButtons: Array.from(this.el.querySelectorAll('[data-deck-cancel]')),
            pendingCounts: Array.from(this.el.querySelectorAll('[data-deck-pending]')),
            closeAllButtons: Array.from(this.el.querySelectorAll('[data-deck-close-all]')),
            closeAllCounts: Array.from(this.el.querySelectorAll('[data-deck-close-all-count]')),
            openCount: this.el.querySelector('[data-deck-open-count]'),
            positions: this.el.querySelector('[data-deck-positions]'),
            positionsEmpty: this.el.querySelector('[data-deck-positions-empty]'),
        };
        this.els.sl = this.els.slInput;
        this.els.tp = this.els.tpInput;

        this.el.hidden = !this.open;
        this.syncDeckToggle();
        this.applyAccountVisibility();
        this.renderAccounts();
        this.bindEvents();
        this.applyBounds(this.clampedBounds(this.storage));
        this.applyOrderTypeState();
        this.renderTabs();

        if (!this.account) {
            return;
        }

        this.applyProtectionState();
        this.render();
        this.updateRr();
        this.poll();
        this.pollTimer = window.setInterval(() => this.poll(), this.pollMs);
        this.startLineLoop();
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

    toggleDeck() {
        this.setDeckOpen(!this.open, true);
    }

    setDeckOpen(open, persist = true) {
        const next = !!open;

        if (next === this.open) {
            return;
        }

        this.open = next;
        this.el.hidden = !this.open;

        if (this.open) {
            this.applyBounds(this.bounds || this.storage);
            this.el.classList.remove('is-revealing');
            void this.el.offsetWidth;
            this.el.classList.add('is-revealing');
        }

        if (persist) {
            this.saveStorage({ open: this.open });
        }

        this.syncDeckToggle();
    }

    syncDeckToggle() {
        const toggle = this.els.toggle;

        if (!toggle) {
            return;
        }

        const label = this.open ? 'Hide Fast Entry deck' : 'Show Fast Entry deck';
        toggle.setAttribute('aria-pressed', this.open ? 'true' : 'false');
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
        toggle.classList.toggle('is-active', this.open);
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
        // Leave a small gap at the bottom so the default ticket + keypad fit on screen.
        const defaultH = Math.max(minH, Math.min(DECK_DEFAULT_HEIGHT, stageHeight - 56));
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

        on(this.els.toggle, 'click', () => this.toggleDeck());

        on(this.els.drag, 'pointerdown', (event) => this.startDrag(event));
        on(this.els.drag, 'dblclick', () => {
            this.applyBounds(this.clampedBounds({}));
            this.persistBounds();
        });
        on(this.els.resize, 'pointerdown', (event) => this.startResize(event));

        on(this.els.account, 'change', () => this.switchAccount(this.els.account.value));

        this.els.tabs.forEach((tab) => {
            on(tab, 'click', () => this.setActiveTab(tab.getAttribute('data-deck-tab')));
        });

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
        on(this.els.qty, 'focus', () => this.els.qty.select?.());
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

        this.els.types.forEach((button) => {
            on(button, 'click', () => this.setOrderType(button.getAttribute('data-deck-type')));
        });

        this.els.pendingSteps.forEach((button) => {
            on(button, 'click', () => {
                const [which, dir] = String(button.getAttribute('data-deck-pending-step') || '').split(':');

                if (which === 'stop') {
                    this.stopAuto = false;
                } else {
                    this.limitAuto = false;
                }

                this.stepPrice(which, Number(dir) || 0);
            });
        });

        [['limit', this.els.limitInput], ['stop', this.els.stopInput]].forEach(([which, input]) => {
            if (!input) {
                return;
            }

            on(input, 'input', () => {
                if (which === 'limit') {
                    this.limitValue = input.value;
                    this.limitAuto = false;
                } else {
                    this.stopValue = input.value;
                    this.stopAuto = false;
                }

                this.updateRr();
            });
            on(input, 'blur', () => this.commitPendingPrice(which));
            on(input, 'keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    this.commitPendingPrice(which);
                    input.blur();
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();

                    if (which === 'limit') {
                        this.limitAuto = false;
                    } else {
                        this.stopAuto = false;
                    }

                    this.stepPrice(which, 1);
                } else if (event.key === 'ArrowDown') {
                    event.preventDefault();

                    if (which === 'limit') {
                        this.limitAuto = false;
                    } else {
                        this.stopAuto = false;
                    }

                    this.stepPrice(which, -1);
                }
            });
            on(input, 'pointerdown', () => {
                if (which === 'limit') {
                    this.limitAuto = false;
                } else {
                    this.stopAuto = false;
                }
            });
        });

        this.bindPriceWheel(on, this.els.slRow, 'sl');
        this.bindPriceWheel(on, this.els.tpRow, 'tp');
        this.bindPriceWheel(on, this.els.pendingRowLimit, 'limit');
        this.bindPriceWheel(on, this.els.pendingRowStop, 'stop');
        this.initSpins(on);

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

        this.els.closeAllButtons.forEach((button) => {
            on(button, 'click', () => this.closeAll(null));
        });

        on(this.els.orders, 'click', (event) => {
            const cancelOne = event.target.closest('[data-deck-cancel-order]');

            if (cancelOne) {
                this.cancelOrder(Number(cancelOne.getAttribute('data-deck-cancel-order')));
            }
        });

        this.els.cancelButtons.forEach((button) => {
            on(button, 'click', () => this.cancelAllOrders());
        });

        on(window, 'resize', () => {
            if (this.bounds && !this.destroyed) {
                this.applyBounds(this.bounds);
                this.updateLinePositions();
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

        let lastSteps = 0;
        const move = (e) => {
            if (!this.dialDragging) {
                return;
            }

            const step = Number(this.instrument?.lot_step) || 0.01;
            const steps = Math.round((startY - e.clientY) / 10);

            if (steps === lastSteps) {
                return;
            }

            lastSteps = steps;
            this.setQty(startQty + steps * step);
            this.haptic(4);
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

        if (this.els.tabs) {
            this.els.tabs.forEach((tab) => {
                tab.disabled = !hasAccount;
            });
        }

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
        this.policy = {};
        this.activeTab = 'order';
        this.wheelTargets = ['sl', 'tp'];
        this.saveStorage({ account: this.accountNo });
        this.clearNotice();
        this.renderTabs();
        this.poll();
    }

    setActiveTab(tab) {
        if (!['order', 'positions'].includes(tab)) {
            return;
        }

        this.activeTab = tab;
        this.renderTabs();
    }

    renderTabs() {
        this.els.tabs.forEach((tab) => {
            const active = tab.getAttribute('data-deck-tab') === this.activeTab;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
            tab.tabIndex = active ? 0 : -1;
        });

        this.els.panels.forEach((panel) => {
            const active = panel.getAttribute('data-deck-panel') === this.activeTab;
            panel.hidden = !active;
        });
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

        this.syncOrderLines();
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
                // Auto pending prices track the live quote until the trader edits them.
                if (this.orderType !== 'market') {
                    this.applyPendingSideDefaults(this.lastSide);
                }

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

    effectiveLotMax() {
        const instMax = Number(this.instrument?.lot_max) || 200;
        const cap = Number(this.policy?.max_lot_per_order);

        return Number.isFinite(cap) && cap > 0 ? Math.min(instMax, cap) : instMax;
    }

    normalizeQty(value) {
        const inst = this.instrument;

        if (!inst) {
            return null;
        }

        const step = Number(inst.lot_step) || 0.01;
        const min = Number(inst.lot_min) || step;
        const max = this.effectiveLotMax();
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
        const step = Number(this.instrument?.lot_step) || 0.01;
        const min = Number(this.instrument?.lot_min) || step;
        const steps = Math.max(0, Math.round((normalized - min) / step));
        this.qtyAngle = (steps * 12) % 360;
        this.renderQtyDial();
        this.updateRr();
    }

    renderQtyDial() {
        const spin = this.spins.qty;
        const input = this.els.qty;

        if (input) {
            input.disabled = !(this.instrument && this.account);
        }

        if (!spin) {
            return;
        }

        if (!spin.dragging && !spin.inertia) {
            spin.pxRemainder = 0;
            spin.remSteps = 0;
            spin.velocity = 0;
            this.setSpinRailShift(spin, 0);
        }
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
        this.haptic(5);
    }

    resetTicket() {
        const inst = this.instrument;

        if (!inst) {
            return;
        }

        this.lastSide = 'buy';
        this.slAuto = true;
        this.tpAuto = true;
        this.wheelAngles = [0, 0];
        this.qtyAngle = 0;
        this.setWheelTargetsForOrderType(this.orderType);
        this.setQty(inst.lot_min ?? inst.lot_step ?? 0.01);

        if (this.orderType === 'market') {
            this.applySuggestionFields(inst.suggestions || {}, true);
        } else {
            this.resetPendingDefaults('buy');
            this.applyAutoProtection('buy', true);
        }

        this.els.sl.value = this.slValue;
        this.els.tp.value = this.tpValue;
        this.applyProtectionState();
        this.applyOrderTypeState();
        this.updateRr();
        this.syncOrderLines();
    }

    /* ---------------------------------------------------------------- order type + pending prices */

    setOrderType(type) {
        if (!['market', 'limit', 'stop_limit'].includes(type) || type === this.orderType) {
            return;
        }

        this.orderType = type;
        this.setWheelTargetsForOrderType(type);

        if (type !== 'market') {
            this.resetPendingDefaults(this.lastSide);
        }

        // Auto brackets follow the new reference (pending entry price or live market).
        this.syncAutoProtection();
        this.renderInstrument();
        this.applyOrderTypeState();
        this.updateRr();
        this.syncOrderLines();
    }

    applyOrderTypeState() {
        const pending = this.orderType !== 'market';
        const stopLimit = this.orderType === 'stop_limit';

        this.els.types.forEach((button) => {
            const active = button.getAttribute('data-deck-type') === this.orderType;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        if (this.els.pendingPrices) {
            this.els.pendingPrices.hidden = !pending;
        }

        if (this.els.pendingRowStop) {
            this.els.pendingRowStop.hidden = !stopLimit;
        }

        if (this.els.pendingRowLimit) {
            this.els.pendingRowLimit.hidden = !pending;
        }

        const enabled = !!this.instrument && !!this.account;

        this.els.types.forEach((button) => {
            button.disabled = !enabled;
        });

        [this.els.limitInput, this.els.stopInput].forEach((input) => {
            if (!input) {
                return;
            }

            const isStop = input === this.els.stopInput;
            input.disabled = !enabled || !pending || (isStop && !stopLimit);
        });

        this.els.pendingSteps.forEach((button) => {
            const which = String(button.getAttribute('data-deck-pending-step') || '').split(':')[0];
            button.disabled = !enabled || !pending || (which === 'stop' && !stopLimit);
        });
    }

    defaultPendingPrices(side) {
        const inst = this.instrument;

        if (!inst) {
            return { stop: null, limit: null, stopLimit: null };
        }

        const bid = Number(inst.bid);
        const ask = Number(inst.ask);

        if (!Number.isFinite(bid) || !Number.isFinite(ask) || bid <= 0 || ask <= 0) {
            return { stop: null, limit: null, stopLimit: null };
        }

        const step = this.priceStep();
        const buffer = Math.max(step, ask - bid);
        const buy = side !== 'sell';
        const stop = this.quantizePrice(buy ? ask + buffer : bid - buffer);
        const limit = this.quantizePrice(buy ? (bid < ask ? bid : ask - step) : (ask > bid ? ask : bid + step));
        // Stop Limit defaults keep one spread-buffer between Stop and Limit so both lines stay grabbable.
        const stopLimit = stop !== null ? this.quantizePrice(buy ? stop + buffer : stop - buffer) : null;

        return { stop, limit, stopLimit };
    }

    applyPendingSideDefaults(side) {
        if (this.orderType === 'market' || !this.instrument) {
            return;
        }

        const d = this.defaultPendingPrices(side);
        const digits = this.digits();

        if (this.orderType === 'stop_limit' && this.stopAuto && d.stop !== null) {
            const next = d.stop.toFixed(digits);

            if (this.els.stopInput.value !== next) {
                this.els.stopInput.value = next;
                this.stopValue = next;
            }
        }

        if (!this.limitAuto) {
            return;
        }

        let nextValue = null;

        if (this.orderType === 'limit' && d.limit !== null) {
            nextValue = d.limit;
        } else if (this.orderType === 'stop_limit') {
            const stop = this.stopAuto ? d.stop : this.priceValue('stop');
            const inst = this.instrument;
            const bid = Number(inst?.bid);
            const ask = Number(inst?.ask);
            const spread = Number.isFinite(bid) && Number.isFinite(ask) && ask > bid ? ask - bid : 0;
            const buffer = Math.max(this.priceStep(), spread);

            if (stop !== null) {
                nextValue = this.quantizePrice(side === 'sell' ? stop - buffer : stop + buffer);
            } else if (d.stopLimit !== null) {
                nextValue = d.stopLimit;
            }
        }

        if (nextValue !== null) {
            const next = nextValue.toFixed(digits);

            if (this.els.limitInput.value !== next) {
                this.els.limitInput.value = next;
                this.limitValue = next;
            }
        }
    }

    resetPendingDefaults(side) {
        if (this.orderType === 'market' || !this.instrument) {
            return;
        }

        this.stopAuto = true;
        this.limitAuto = true;
        this.stopValue = '';
        this.limitValue = '';

        if (this.els.stopInput) {
            this.els.stopInput.value = '';
        }

        if (this.els.limitInput) {
            this.els.limitInput.value = '';
        }

        this.applyPendingSideDefaults(side);
    }

    commitPendingPrice(which) {
        if (!this.instrument) {
            return;
        }

        const input = this.priceInput(which);

        if (!input) {
            return;
        }

        const raw = String(input.value ?? '').trim();
        const digits = this.digits();

        if (raw === '') {
            const d = this.defaultPendingPrices(this.lastSide);
            const fallback = which === 'limit'
                ? (this.orderType === 'stop_limit' ? d.stopLimit : d.limit)
                : d.stop;

            if (fallback !== null) {
                const formatted = fallback.toFixed(digits);
                input.value = formatted;

                if (which === 'limit') {
                    this.limitValue = formatted;
                } else {
                    this.stopValue = formatted;
                }
            }

            return;
        }

        const parsed = Number(raw.replace(',', '.'));

        if (!Number.isFinite(parsed) || parsed <= 0) {
            input.value = (which === 'limit' ? this.limitValue : this.stopValue) || '';

            return;
        }

        const formatted = parsed.toFixed(digits);
        input.value = formatted;

        if (which === 'limit') {
            this.limitValue = formatted;
        } else {
            this.stopValue = formatted;
        }

        this.syncAutoProtection();
        this.updateRr();
        this.syncOrderLines();
    }

    /* ---------------------------------------------------------------- price field helpers */

    priceInput(which) {
        return {
            sl: this.els.sl,
            tp: this.els.tp,
            limit: this.els.limitInput,
            stop: this.els.stopInput,
        }[which] || null;
    }

    priceValue(which) {
        const input = this.priceInput(which);

        if (!input) {
            return null;
        }

        const text = String(input.value ?? '').replace(',', '.').trim();

        if (text === '') {
            return null;
        }

        const n = Number(text);

        return Number.isFinite(n) && n > 0 ? n : null;
    }

    quantizePrice(value) {
        const inst = this.instrument;
        const digits = this.digits();
        const tick = Number(inst?.tick_size);
        let n = Number(value);

        if (!Number.isFinite(n)) {
            return null;
        }

        if (Number.isFinite(tick) && tick > 0) {
            n = Math.round(n / tick) * tick;
        }

        return Number(n.toFixed(digits));
    }

    midPrice() {
        const inst = this.instrument;
        const bid = Number(inst?.bid);
        const ask = Number(inst?.ask);

        return Number.isFinite(bid) && Number.isFinite(ask) && bid > 0 && ask > 0 ? (bid + ask) / 2 : null;
    }

    entryReference() {
        const mid = this.midPrice();

        if (this.orderType === 'market') {
            return mid ?? (Number(this.instrument?.ask) > 0 ? Number(this.instrument.ask) : null);
        }

        const limit = this.priceValue('limit');

        if (limit !== null) {
            return limit;
        }

        if (this.orderType === 'stop_limit') {
            const stop = this.priceValue('stop');

            if (stop !== null) {
                return stop;
            }
        }

        return mid;
    }

    pendingBracket(side) {
        const inst = this.instrument;
        const entry = this.entryReference();
        const distance = Number(inst?.default_sl_distance);
        const rr = Number(inst?.default_tp_rr) > 0 ? Number(inst.default_tp_rr) : 2;

        if (!inst || entry === null || !Number.isFinite(distance) || distance <= 0) {
            return { sl: null, tp: null };
        }

        const sl = side === 'sell' ? entry + distance : entry - distance;
        const tp = side === 'sell' ? entry - distance * rr : entry + distance * rr;

        return { sl: this.quantizePrice(sl), tp: this.quantizePrice(tp) };
    }

    suggestionFor(side) {
        const inst = this.instrument;

        if (!inst) {
            return { sl: null, tp: null };
        }

        if (this.orderType !== 'market') {
            return this.pendingBracket(side);
        }

        return inst.suggestions_by_side?.[side] || inst.suggestions || { sl: null, tp: null };
    }

    applySuggestionFields(suggestion, force = false) {
        const digits = this.digits();
        let changed = false;

        if (this.slOn && this.slAuto && suggestion.sl !== null && suggestion.sl !== undefined) {
            const next = Number(suggestion.sl).toFixed(digits);

            if (force || this.els.sl.value !== next) {
                this.els.sl.value = next;
                this.slValue = next;
                changed = true;
            }
        }

        if (this.tpOn && this.tpAuto && suggestion.tp !== null && suggestion.tp !== undefined) {
            const next = Number(suggestion.tp).toFixed(digits);

            if (force || this.els.tp.value !== next) {
                this.els.tp.value = next;
                this.tpValue = next;
                changed = true;
            }
        }

        return changed;
    }

    applyAutoProtection(side, force = false) {
        return this.applySuggestionFields(this.suggestionFor(side), force);
    }

    /**
     * Auto mode follows live price movements with the default SL/TP suggestion
     * (so flipping BUY <-> SELL never fails direction checks on a stale default).
     * For Limit / Stop Limit the suggestion is derived from the pending entry price.
     * Once the trader edits a price manually, it stays exactly where they put it.
     */
    syncAutoProtection() {
        if (!this.instrument) {
            return;
        }

        if (this.applyAutoProtection(this.lastSide)) {
            this.updateRr();
            this.syncOrderLines();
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
        const suggestion = this.suggestionFor(this.lastSide)[which];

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
        this.syncOrderLines();
    }

    applyProtectionState() {
        const requireSl = !!(this.policy?.require_stop_loss && this.instrument);

        if (requireSl && !this.slOn) {
            this.slOn = true;
        }

        if (this.els.slToggle) {
            this.els.slToggle.checked = this.slOn;
            this.els.slToggle.disabled = requireSl;
            this.els.slToggle.title = requireSl ? 'Risk policy: Stop Loss mandatory hai' : '';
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
        this.syncOrderLines();
    }

    stepPrice(which, direction) {
        if (!this.instrument || direction === 0) {
            return;
        }

        const input = this.priceInput(which);

        if (!input || input.disabled) {
            return;
        }

        let base = this.priceValue(which);

        if (base === null) {
            if (which === 'limit' || which === 'stop') {
                const d = this.defaultPendingPrices(this.lastSide);
                base = which === 'limit'
                    ? (this.orderType === 'stop_limit' ? d.stopLimit : d.limit)
                    : d.stop;
            } else {
                base = Number(this.instrument.suggestions?.[which] ?? 0);
            }
        }

        if (!Number.isFinite(base) || base <= 0) {
            return;
        }

        const next = this.quantizePrice(base + direction * this.priceStep());

        if (next === null || next <= 0) {
            return;
        }

        const formatted = next.toFixed(this.digits());
        input.value = formatted;

        if (which === 'sl') {
            this.slValue = formatted;
        } else if (which === 'tp') {
            this.tpValue = formatted;
        } else if (which === 'limit') {
            this.limitValue = formatted;
        } else {
            this.stopValue = formatted;
        }

        if (which === 'limit' || which === 'stop') {
            this.syncAutoProtection();
        }

        this.updateRr();
        this.syncOrderLines();
        this.renderPriceWheels();
    }

    updateRr() {
        this.renderPriceWheels();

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
            this.els.riskValue.classList.remove('is-policy-warn');

            return;
        }

        const reference = this.entryReference() ?? mid ?? (Number.isFinite(ask) && ask > 0 ? ask : sl);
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
            let riskText = rewardAmount !== null
                ? `Risk ≈ ${formatMoney(riskAmount, symbol)} · Reward ≈ ${formatMoney(rewardAmount, symbol)}`
                : `Risk ≈ ${formatMoney(riskAmount, symbol)}`;
            const riskCapPct = Number(this.policy?.max_risk_per_trade_pct);
            const balance = Number(this.snapshot?.balance || 0);
            let policyOver = false;

            if (Number.isFinite(riskCapPct) && riskCapPct > 0 && balance > 0) {
                const riskPct = riskAmount / balance * 100;

                if (riskPct > riskCapPct + 1e-9) {
                    policyOver = true;
                    riskText = `⚠ Risk ${riskPct.toFixed(2)}% > cap ${formatQtyShort(riskCapPct)}% · ${riskText}`;
                }
            }

            this.els.riskValue.textContent = riskText;
            this.els.riskValue.classList.toggle('is-policy-warn', policyOver);
        } else {
            this.els.riskValue.textContent = '';
            this.els.riskValue.classList.remove('is-policy-warn');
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
        this.renderPolicy(this.snapshot);
        this.renderPendingOrders(this.snapshot);
        this.renderPositions(this.snapshot);
        this.renderActions(this.snapshot);
        this.applyProtectionState();
        this.applyOrderTypeState();
        this.syncOrderLines();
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

        const total = Number(snapshot.orders_total ?? 0) || 0;
        const filled = Number(snapshot.orders_filled ?? 0) || 0;
        const open = Number(snapshot.open_positions ?? (Array.isArray(snapshot.positions) ? snapshot.positions.length : 0)) || 0;
        const pending = Number(snapshot.pending_orders ?? (Array.isArray(snapshot.orders) ? snapshot.orders.length : 0)) || 0;
        const marginUsed = Number(snapshot.margin_used) || 0;
        const equity = Number(snapshot.equity) || 0;
        const marginPct = equity > 0 ? marginUsed / equity * 100 : 0;

        if (this.els.ordersSummary) {
            this.els.ordersSummary.textContent = `Orders ${filled}/${total} filled`;
        }

        if (this.els.openSummary) {
            this.els.openSummary.textContent = `${open} open \u00b7 ${pending} working`;
        }

        if (this.els.marginSummary) {
            this.els.marginSummary.textContent = `Margin ${marginPct > 0 ? marginPct.toFixed(1) + '%' : '0%'}`;
        }

        if (this.els.positionsTabBadge) {
            this.els.positionsTabBadge.textContent = String(open);
            this.els.positionsTabBadge.classList.toggle('is-zero', open === 0);
        }

        if (this.els.posBalance) {
            this.els.posBalance.textContent = this.money(snapshot.balance);
        }

        if (this.els.posEquity) {
            this.els.posEquity.textContent = this.money(snapshot.equity);
        }

        if (this.els.posFloating) {
            const floating = Number(snapshot.floating_pnl) || 0;
            this.els.posFloating.textContent = formatMoney(floating, snapshot.currency_symbol || '$', true);
            this.els.posFloating.classList.toggle('is-up', floating > 0);
            this.els.posFloating.classList.toggle('is-down', floating < 0);
        }

        if (this.els.posFree) {
            this.els.posFree.textContent = this.money(snapshot.free_margin);
        }

        if (this.els.posOrders) {
            this.els.posOrders.textContent = `Orders ${filled}/${total} \u00b7 ${open} open \u00b7 ${pending} working \u00b7 Margin ${marginPct > 0 ? marginPct.toFixed(1) + '%' : '0%'}`;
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

        const canTrade = !!this.account && allowed && hasQuote;

        this.els.sides.forEach((button) => {
            const side = button.getAttribute('data-deck-side') === 'buy' ? 'buy' : 'sell';
            const word = side === 'buy' ? 'Buy' : 'Sell';
            const label = this.orderType === 'limit'
                ? `Place ${word} Limit order`
                : (this.orderType === 'stop_limit' ? `Place ${word} Stop Limit order` : `One-click ${side} at market`);

            button.disabled = !canTrade;
            button.setAttribute('aria-label', label);
            button.title = canTrade
                ? label
                : (!inst || inst.available === false ? 'Is symbol ka price available nahi hai' : (!allowed ? 'Ye symbol is paper account me allowed nahi hai' : 'Trade abhi possible nahi'));
        });

        if (this.els.types.length) {
            const typesEnabled = !!inst && !!this.account && inst.available !== false;
            this.els.types.forEach((button) => {
                button.disabled = !typesEnabled;
            });
        }

        const qtyEnabled = !!inst && !!this.account;

        if (this.els.qty) {
            this.els.qty.disabled = !qtyEnabled;
        }

        this.els.qtySteps.forEach((button) => {
            button.disabled = !qtyEnabled;
        });

        if (this.els.qtyMeta) {
            if (inst) {
                const cap = Number(this.policy?.max_lot_per_order);
                const capActive = Number.isFinite(cap) && cap > 0 && cap < (Number(inst.lot_max) || 200);
                this.els.qtyMeta.textContent = `Step ${formatQtyShort(inst.lot_step)} · Min ${formatQtyShort(inst.lot_min)} · Max ${formatQtyShort(this.effectiveLotMax())}${capActive ? ' (policy)' : ''}`;
            } else {
                this.els.qtyMeta.textContent = 'Lot specs instrument load hone par aayenge';
            }
        }

        this.applyOrderTypeState();
    }

    renderPolicy(snapshot) {
        const policy = snapshot?.policy && typeof snapshot.policy === 'object' ? snapshot.policy : {};
        this.policy = policy;

        // Mandatory SL policy cannot be switched off from the deck.
        if (policy.require_stop_loss && !this.slOn) {
            this.slOn = true;
        }

        const line = this.els.policyLine;

        if (line) {
            const parts = [];

            if (policy.require_stop_loss) {
                parts.push('SL required');
            }

            if (Number(policy.max_lot_per_order) > 0) {
                parts.push(`Lot ≤ ${formatQtyShort(policy.max_lot_per_order)}`);
            }

            if (Number(policy.max_risk_per_trade_pct) > 0) {
                parts.push(`Risk ≤ ${formatQtyShort(policy.max_risk_per_trade_pct)}%`);
            }

            if (Number(policy.max_margin_usage_pct) > 0) {
                parts.push(`Margin ≤ ${formatQtyShort(policy.max_margin_usage_pct)}%`);
            }

            const open = Number(snapshot?.open_positions ?? 0);
            const pending = Number(snapshot?.pending_orders ?? 0);
            const maxOpen = Number(policy.max_positions_per_account);
            const maxPending = Number(policy.max_pending_orders_per_account);

            parts.push(`Open ${open}/${Number.isFinite(maxOpen) && maxOpen > 0 ? maxOpen : '—'}`);
            parts.push(`Pending ${pending}/${Number.isFinite(maxPending) && maxPending > 0 ? maxPending : '—'}`);

            const text = `Policy · ${parts.join(' · ')}`;
            line.textContent = text;
            line.title = text;
            line.hidden = false;
        }

        this.applyProtectionState();
        this.updateRr();
    }

    renderPendingOrders(snapshot) {
        const wrap = this.els.ordersWrap;
        const list = this.els.orders;

        if (!wrap || !list) {
            return;
        }

        const orders = Array.isArray(snapshot.orders) ? snapshot.orders : [];

        if (this.els.pendingCount) {
            this.els.pendingCount.textContent = `${orders.length} working`;
        }

        if (orders.length === 0) {
            wrap.hidden = true;
            list.innerHTML = '';

            return;
        }

        wrap.hidden = false;

        const current = this.symbolCode;
        const ordered = orders.slice().sort((a, b) => {
            const aCurrent = a.symbol === current ? 0 : 1;
            const bCurrent = b.symbol === current ? 0 : 1;

            if (aCurrent !== bCurrent) {
                return aCurrent - bCurrent;
            }

            return Number(b.id) - Number(a.id);
        });
        const visible = ordered.slice(0, MAX_VISIBLE_ORDERS);
        const hidden = ordered.length - visible.length;
        const disabled = '';

        list.innerHTML = visible.map((order) => {
            const side = order.side === 'sell' ? 'sell' : 'buy';
            const typeLabel = order.type === 'stop_limit' ? 'STOP LIMIT' : 'LIMIT';
            const triggered = order.status === 'triggered';
            const statusLabel = triggered ? 'TRIGGERED' : 'PENDING';
            const limitText = this.priceText(order.price, order.symbol);
            const prices = [];

            if (order.type === 'stop_limit') {
                prices.push(`Stop ${this.priceText(order.stop_price, order.symbol)} → Limit ${limitText}`);
            } else {
                prices.push(`@ ${limitText}`);
            }

            const brackets = [];

            if (order.sl_price !== null && order.sl_price !== undefined) {
                brackets.push(`SL ${this.priceText(order.sl_price, order.symbol)}`);
            }

            if (order.tp_price !== null && order.tp_price !== undefined) {
                brackets.push(`TP ${this.priceText(order.tp_price, order.symbol)}`);
            }

            if (brackets.length) {
                prices.push(brackets.join(' · '));
            }

            const title = `${side.toUpperCase()} ${typeLabel} ${formatQtyShort(order.qty)} ${order.symbol} — ${prices.join(' · ')}`;

            return `<div class="chart-deck__order-row is-${side}${triggered ? ' is-triggered' : ''}" data-order-id="${Number(order.id)}" title="${escapeHtml(title)}">
                <span class="chart-deck__order-side">${side === 'buy' ? 'BUY' : 'SELL'}</span>
                <span class="chart-deck__order-body">
                    <span class="chart-deck__order-top"><span class="chart-deck__order-type">${typeLabel}</span> ${escapeHtml(formatQtyShort(order.qty))} ${escapeHtml(order.symbol || '—')}</span>
                    <span class="chart-deck__order-prices">${escapeHtml(prices.join(' · '))}</span>
                </span>
                <span class="chart-deck__order-status${triggered ? ' is-triggered' : ''}">${statusLabel}</span>
                <button type="button" class="chart-deck__order-cancel" data-deck-cancel-order="${Number(order.id)}"${disabled} aria-label="Cancel order ${Number(order.id)}" title="Cancel order #${Number(order.id)}">×</button>
            </div>`;
        }).join('');

        if (hidden > 0) {
            list.innerHTML += `<div class="chart-deck__more">+${hidden} older working orders hidden — Cancel Orders se sab cancel karo</div>`;
        }
    }

    renderActions(snapshot) {
        const positions = Array.isArray(snapshot.positions) ? snapshot.positions : [];
        const totalOpen = Number(snapshot.open_positions ?? positions.length) || 0;

        this.els.closeAllCounts.forEach((el) => {
            el.textContent = String(totalOpen);
        });

        this.els.closeAllButtons.forEach((button) => {
            button.disabled = totalOpen === 0;
            button.title = totalOpen === 0
                ? 'Koi open position nahi hai'
                : `Exit all ${totalOpen} open position${totalOpen === 1 ? '' : 's'} at market`;
        });

        const orders = Array.isArray(snapshot.orders) ? snapshot.orders : [];
        const totalPending = Number(snapshot.pending_orders ?? orders.length) || 0;
        const currentWorking = this.symbolCode ? orders.filter((order) => order.symbol === this.symbolCode).length : totalPending;
        const scope = this.symbolCode && currentWorking > 0 ? ` ${this.symbolCode}` : '';
        const cancelCount = currentWorking || totalPending;

        this.els.pendingCounts.forEach((el) => {
            el.textContent = String(totalPending);
        });

        this.els.cancelButtons.forEach((button) => {
            button.disabled = totalPending === 0;
            button.title = totalPending === 0
                ? 'Koi working Limit / Stop Limit order nahi hai'
                : `Cancel ${cancelCount}${scope} working order${cancelCount === 1 ? '' : 's'}`;
        });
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

        const disabled = '';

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

    enqueue(task) {
        const run = this.actionQueue.then(task, task);
        this.actionQueue = run.catch(() => {});

        return run;
    }

    beginWork() {
        this.inFlight += 1;
        this.busy = true;
        this.el.classList.add('is-busy');
    }

    endWork() {
        this.inFlight = Math.max(0, this.inFlight - 1);
        this.busy = this.inFlight > 0;
        this.el.classList.toggle('is-busy', this.busy);

        if (!this.destroyed) {
            this.render();

            if (this.inFlight === 0) {
                this.pollSoon(60);
            }
        }
    }

    pollSoon(delay = 60) {
        if (this.destroyed || this.pollSoonTimer) {
            return;
        }

        this.pollSoonTimer = window.setTimeout(() => {
            this.pollSoonTimer = null;

            if (this.destroyed) {
                return;
            }

            if (this.polling) {
                this.pollSoon(80);

                return;
            }

            this.poll();
        }, delay);
    }

    canExecute() {
        const inst = this.instrument;

        return !!this.accountNo && !!inst && inst.available !== false && inst.allowed !== false;
    }

    makeClientId() {
        return `deck-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
    }

    execute(side) {
        if (side !== 'buy' && side !== 'sell') {
            return;
        }

        const button = this.els.sides.find((item) => item.getAttribute('data-deck-side') === side);
        button?.classList.add('is-firing');
        window.setTimeout(() => button?.classList.remove('is-firing'), 180);
        this.haptic(8);
        this.executeNow(side).catch(() => {});
    }

    async executeNow(side) {
        if (!this.canExecute()) {
            return;
        }

        const inst = this.instrument;
        const qty = this.normalizeQty(this.els.qty.value);
        const type = this.orderType;

        if (!qty) {
            this.flash('error', 'Qty valid honi chahiye.');

            return;
        }

        // Auto mode: pending entry prices + brackets follow the pressed side.
        // Manual mode: the trader's typed prices are sent exactly as shown.
        this.lastSide = side;

        if (type !== 'market') {
            this.applyPendingSideDefaults(side);
            this.applyOrderTypeState();
        }

        const sideDefaults = this.suggestionFor(side);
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

        if (type !== 'market') {
            const limitPrice = this.priceValue('limit');

            if (limitPrice === null) {
                this.flash('error', 'Limit price valid honi chahiye.');

                return;
            }

            payload.type = type;
            payload.price = limitPrice;

            if (type === 'stop_limit') {
                const stopPrice = this.priceValue('stop');

                if (stopPrice === null) {
                    this.flash('error', 'Stop trigger price valid honi chahiye.');

                    return;
                }

                payload.stop_price = stopPrice;
            }
        }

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

        const sideLabel = side === 'buy' ? 'BUY' : 'SELL';
        this.updateRr();
        this.syncOrderLines();

        this.flash('info', `${sideLabel} ${formatQtyShort(qty)} ${inst.code} bheja ja raha hai\u2026`);
        this.beginWork();

        try {
            const response = await this.request('POST', `${this.apiBase}/${encodeURIComponent(this.accountNo)}/orders`, payload);

            if (this.destroyed) {
                return;
            }

            if (response.ok && response.json?.ok) {
                if (response.json.snapshot) {
                    this.snapshot = response.json.snapshot;
                }

                if (type === 'market') {
                    const position = response.json.position || {};
                    const entryText = this.priceText(position.entry_price, inst.code);
                    this.flash('success', `${sideLabel} ${formatQtyShort(position.qty)} ${position.symbol || inst.code} filled @ ${entryText} · #${position.id}`);
                } else {
                    const order = response.json.order || {};
                    const typeLabel = type === 'stop_limit' ? 'STOP LIMIT' : 'LIMIT';

                    if (order.status === 'filled') {
                        this.flash('success', `${sideLabel} ${typeLabel} ${formatQtyShort(order.qty)} ${order.symbol || inst.code} filled @ ${this.priceText(order.filled_price, inst.code)} · #${order.id}`);
                    } else if (order.status === 'triggered') {
                        this.flash('success', `${sideLabel} ${typeLabel} ${formatQtyShort(order.qty)} ${order.symbol || inst.code} triggered → limit ${this.priceText(order.price, inst.code)} · #${order.id}`);
                    } else {
                        const priceLabel = type === 'stop_limit'
                            ? `stop ${this.priceText(order.stop_price, inst.code)} → limit ${this.priceText(order.price, inst.code)}`
                            : `@ ${this.priceText(order.price, inst.code)}`;
                        this.flash('success', `${sideLabel} ${typeLabel} ${formatQtyShort(order.qty)} ${order.symbol || inst.code} placed ${priceLabel} · #${order.id}`);
                    }
                }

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
            this.endWork();
        }
    }

    closePosition(positionId) {
        if (!Number.isFinite(positionId)) {
            return;
        }

        this.enqueue(() => this.closePositionNow(positionId));
    }

    async closePositionNow(positionId) {
        if (!this.accountNo) {
            return;
        }

        this.beginWork();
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
            this.endWork();
        }
    }

    closeAll(symbol) {
        this.enqueue(() => this.closeAllNow(symbol));
    }

    async closeAllNow(symbol) {
        if (!this.accountNo) {
            return;
        }

        const body = symbol ? { symbol } : {};
        this.beginWork();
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
            this.endWork();
        }
    }

    cancelOrder(orderId) {
        if (!Number.isFinite(orderId)) {
            return;
        }

        this.enqueue(() => this.cancelOrderNow(orderId));
    }

    async cancelOrderNow(orderId) {
        if (!this.accountNo) {
            return;
        }

        this.beginWork();
        this.clearNotice();

        try {
            const response = await this.request('POST', `${this.apiBase}/${encodeURIComponent(this.accountNo)}/orders/${orderId}/cancel`);

            if (this.destroyed) {
                return;
            }

            if (response.ok && response.json?.ok) {
                if (response.json.snapshot) {
                    this.snapshot = response.json.snapshot;
                }

                const order = response.json.order || {};
                this.flash('info', `Order #${order.id} cancelled${order.symbol ? ' · ' + order.symbol : ''}`);
            } else {
                this.flash('error', firstErrorMessage(response.json, `Order cancel nahi hua (${response.status}).`));
            }
        } catch {
            this.flash('error', 'Network error — order cancel nahi hua.');
        } finally {
            this.endWork();
        }
    }

    cancelAllOrders(symbol) {
        const orders = Array.isArray(this.snapshot?.orders) ? this.snapshot.orders : [];
        const currentWorking = this.symbolCode ? orders.filter((order) => order.symbol === this.symbolCode).length : 0;
        const scope = symbol === undefined ? (currentWorking > 0 ? this.symbolCode : null) : symbol;

        this.enqueue(() => this.cancelAllOrdersNow(scope));
    }

    async cancelAllOrdersNow(symbol) {
        if (!this.accountNo) {
            return;
        }

        const body = symbol ? { symbol } : {};
        this.beginWork();
        this.clearNotice();

        try {
            const response = await this.request('POST', `${this.apiBase}/${encodeURIComponent(this.accountNo)}/orders/cancel-all`, body);

            if (this.destroyed) {
                return;
            }

            if (response.ok && response.json?.ok) {
                if (response.json.snapshot) {
                    this.snapshot = response.json.snapshot;
                }

                const cancelled = Number(response.json.cancelled) || 0;

                if (cancelled === 0) {
                    this.flash('info', 'Koi working order nahi tha.');
                } else {
                    this.flash('info', `${cancelled} working order${cancelled === 1 ? '' : 's'} cancelled`);
                }
            } else {
                this.flash('error', firstErrorMessage(response.json, `Cancel orders fail hua (${response.status}).`));
            }
        } catch {
            this.flash('error', 'Network error — orders cancel nahi hue.');
        } finally {
            this.endWork();
        }
    }

    /* ---------------------------------------------------------------- 2 side-by-side price wheels */

    availableWheelTargets() {
        const targets = [];

        if (this.orderType === 'stop_limit') {
            targets.push('stop');
        }

        if (this.orderType !== 'market') {
            targets.push('limit');
        }

        if (this.slOn) {
            targets.push('sl');
        }

        if (this.tpOn) {
            targets.push('tp');
        }

        return targets;
    }

    normalizeWheelTargets() {
        const available = this.availableWheelTargets();
        const used = new Set();

        this.wheelTargets = [0, 1].map((slot) => {
            let target = this.wheelTargets[slot];

            if (!target || !available.includes(target) || used.has(target)) {
                target = available.find((item) => !used.has(item)) || null;
            }

            if (target) {
                used.add(target);
            }

            return target;
        });
    }

    setWheelTargetsForOrderType(type) {
        this.wheelTargets = type === 'stop_limit' ? ['stop', 'limit'] : (type === 'limit' ? ['limit', 'sl'] : ['sl', 'tp']);
        this.normalizeWheelTargets();
    }

    assignWheelTarget(which) {
        if (!this.wheelEnabled(which)) {
            return;
        }

        const existing = this.wheelTargets.indexOf(which);

        if (existing === 0) {
            return;
        }

        if (existing === 1) {
            this.wheelTargets[1] = this.wheelTargets[0];
            this.wheelTargets[0] = which;
        } else {
            this.wheelTargets[0] = which;
            this.normalizeWheelTargets();
        }

        this.renderPriceWheels();
    }

    cycleWheelTarget(slot) {
        const available = this.availableWheelTargets();

        if (available.length === 0) {
            return;
        }

        const current = this.wheelTargets[slot];
        const index = available.indexOf(current);
        const next = available[(index + 1) % available.length];
        const other = 1 - slot;

        if (this.wheelTargets[other] === next) {
            this.wheelTargets[other] = current;
        }

        this.wheelTargets[slot] = next;
        this.normalizeWheelTargets();
        this.renderPriceWheels();
        this.haptic(6);
    }

    haptic(duration = 6) {
        try {
            if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                navigator.vibrate(duration);
            }
        } catch {
            /* vibration optional */
        }
    }

    initSpins(on) {
        const configs = [
            { key: 'qty', kind: 'qty', el: this.els.qtySpin, input: this.els.qty, rail: this.els.qtyRail },
            { key: '0', kind: 'price', slot: 0, el: this.els.wheelEls[0], input: this.els.wheelInputs[0], rail: this.els.wheelRails[0] },
            { key: '1', kind: 'price', slot: 1, el: this.els.wheelEls[1], input: this.els.wheelInputs[1], rail: this.els.wheelRails[1] },
        ];

        configs.forEach((cfg) => {
            if (!cfg.el) {
                return;
            }

            const spin = {
                ...cfg,
                pxPerStep: 14,
                pxRemainder: 0,
                remSteps: 0,
                velocity: 0,
                dragging: false,
                inertia: false,
                applying: false,
                raf: null,
                lastY: 0,
                lastT: 0,
                lastHaptic: 0,
                wheelAccum: 0,
            };
            this.spins[cfg.key] = spin;

            on(cfg.el, 'pointerdown', (event) => this.startSpinDrag(event, spin));
            on(cfg.el, 'wheel', (event) => this.onSpinWheel(event, spin), { passive: false });
            on(cfg.el, 'keydown', (event) => this.onSpinKeydown(event, spin));
        });

        this.els.wheelLabels.forEach((button, slot) => {
            on(button, 'click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                this.cycleWheelTarget(slot);
            });
        });

        this.els.wheelInputs.forEach((input, slot) => {
            on(input, 'input', () => this.onWheelInput(slot));
            on(input, 'blur', () => this.commitWheelInput(slot));
            on(input, 'keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    this.commitWheelInput(slot);
                    input.blur();
                } else if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                    event.preventDefault();
                    const steps = (event.key === 'ArrowUp' ? 1 : -1) * (event.shiftKey ? 5 : 1);
                    this.applyWheelSteps(slot, steps, { feedback: true });
                } else if (event.key === 'Escape') {
                    input.blur();
                    this.renderPriceWheels();
                }
            });
        });

        this.els.wheelRows.forEach((row) => {
            on(row, 'click', (event) => {
                if (event.target.closest('input, button, label')) {
                    return;
                }

                this.assignWheelTarget(row.getAttribute('data-deck-wheel-target'));
            });
        });

        this.renderSpins();
    }

    renderSpins() {
        Object.values(this.spins).forEach((spin) => {
            if (spin.kind === 'qty' && spin.input) {
                spin.input.disabled = !(this.instrument && this.account);
            }

            this.updateSpinVisual(spin);
        });
    }

    setSpinRailShift(spin, px) {
        if (!spin || !spin.el) {
            return;
        }

        const value = Number.isFinite(px) ? px : 0;
        spin.el.style.setProperty('--spin-shift', `${value.toFixed(2)}px`);
    }

    updateSpinVisual(spin) {
        if (!spin) {
            return;
        }

        this.setSpinRailShift(spin, -(spin.pxRemainder || 0));
    }

    spinAllowed(spin) {
        if (!this.instrument || !this.account) {
            return false;
        }

        if (spin.kind === 'qty') {
            return true;
        }

        const target = this.wheelTargets[spin.slot];

        return !!target && this.wheelEnabled(target);
    }

    applySpinDelta(spin, delta) {
        if (!delta) {
            return false;
        }

        if (spin.kind === 'qty') {
            if (!this.instrument) {
                return false;
            }

            const step = Number(this.instrument.lot_step) || 0.01;
            const before = this.numericQty();
            this.setQty(before + delta * step);

            return Math.abs(this.numericQty() - before) > 1e-12;
        }

        const target = this.wheelTargets[spin.slot];

        if (!target || !this.wheelEnabled(target)) {
            return false;
        }

        this.applyWheelSteps(spin.slot, delta, { feedback: false });

        return true;
    }

    applySpinSteps(spin, steps, feedback = true) {
        if (!spin || !steps || !this.spinAllowed(spin)) {
            return false;
        }

        const changed = this.applySpinDelta(spin, steps);

        if (!changed) {
            spin.velocity = 0;
            spin.pxRemainder = 0;
            spin.remSteps = 0;
            spin.el?.classList.remove('is-settling');
            this.setSpinRailShift(spin, 0);

            return false;
        }

        if (feedback) {
            spin.lastHaptic = performance.now();
            this.haptic(Math.min(10, 3 + Math.abs(steps) * 2));
        }

        return true;
    }

    cancelSpinInertia(spin) {
        if (spin?.raf) {
            cancelAnimationFrame(spin.raf);
        }

        if (spin) {
            spin.raf = null;
            spin.inertia = false;
        }
    }

    startSpinDrag(event, spin) {
        if (!spin || event.target.closest('button, a, select')) {
            return;
        }

        if (event.button !== undefined && event.button !== 0) {
            return;
        }

        if (!this.spinAllowed(spin)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        this.cancelSpinInertia(spin);
        spin.el.classList.remove('is-settling');

        const inputTarget = event.target.closest('input');
        const startY = event.clientY;
        const pointerId = event.pointerId;
        let active = false;

        spin.lastY = startY;
        spin.lastT = performance.now();
        spin.velocity = 0;
        spin.pxRemainder = 0;
        spin.remSteps = 0;

        const activate = () => {
            active = true;
            spin.dragging = true;
            spin.el.classList.add('is-dragging');
            spin.lastY = startY;
            spin.lastT = performance.now();
            spin.velocity = 0;
            spin.pxRemainder = 0;
            this.setSpinRailShift(spin, 0);

            try {
                spin.el.setPointerCapture?.(pointerId);
            } catch {
                /* pointer capture optional */
            }
        };

        if (!inputTarget) {
            activate();
        }

        const move = (e) => {
            if (!active) {
                if (Math.abs(e.clientY - startY) < 4) {
                    return;
                }

                activate();

                return;
            }

            if (!spin.dragging) {
                return;
            }

            const now = performance.now();
            const dy = spin.lastY - e.clientY;
            const dt = Math.max(1, now - spin.lastT) / 1000;
            spin.lastY = e.clientY;
            spin.lastT = now;
            const instant = (dy / spin.pxPerStep) / dt;
            spin.velocity = spin.velocity * 0.55 + instant * 0.45;
            spin.pxRemainder += dy;

            const steps = Math.trunc(spin.pxRemainder / spin.pxPerStep);

            if (steps !== 0) {
                spin.pxRemainder -= steps * spin.pxPerStep;

                if (!this.applySpinSteps(spin, steps)) {
                    spin.pxRemainder = 0;
                }
            }

            this.setSpinRailShift(spin, -spin.pxRemainder);
        };
        const end = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', end);
            window.removeEventListener('pointercancel', end);

            if (!active) {
                if (inputTarget) {
                    inputTarget.focus({ preventScroll: true });
                    inputTarget.select?.();
                }

                return;
            }

            spin.dragging = false;
            spin.el.classList.remove('is-dragging');
            const idle = performance.now() - spin.lastT;
            const flick = idle > 180 ? 0 : spin.velocity;

            if (Math.abs(flick) > 1.1) {
                spin.velocity = Math.max(-45, Math.min(45, flick));
                this.startSpinInertia(spin);
            } else {
                spin.velocity = 0;
                this.settleSpinVisual(spin);
            }
        };

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', end);
        window.addEventListener('pointercancel', end);
    }

    startSpinInertia(spin) {
        spin.inertia = true;
        spin.remSteps = 0;
        let last = performance.now();

        const tick = (now) => {
            if (!spin.inertia || !this.spinAllowed(spin)) {
                spin.inertia = false;
                spin.raf = null;
                spin.velocity = 0;
                this.settleSpinVisual(spin);

                return;
            }

            const dt = Math.min(0.05, Math.max(0.001, (now - last) / 1000));
            last = now;
            spin.remSteps += spin.velocity * dt;
            const steps = Math.trunc(spin.remSteps);

            if (steps !== 0) {
                spin.remSteps -= steps;

                if (!this.applySpinSteps(spin, steps)) {
                    spin.inertia = false;
                    spin.raf = null;
                    spin.velocity = 0;
                    this.settleSpinVisual(spin);

                    return;
                }
            }

            const frac = spin.remSteps - Math.trunc(spin.remSteps);
            this.setSpinRailShift(spin, -(frac * spin.pxPerStep));
            spin.velocity *= Math.exp(-3.2 * dt);

            if (Math.abs(spin.velocity) > 0.25) {
                spin.raf = requestAnimationFrame(tick);
            } else {
                spin.inertia = false;
                spin.raf = null;
                spin.velocity = 0;
                this.settleSpinVisual(spin);
            }
        };

        spin.raf = requestAnimationFrame(tick);
    }

    settleSpinVisual(spin) {
        if (!spin) {
            return;
        }

        spin.remSteps = 0;
        spin.el?.classList.add('is-settling');
        this.setSpinRailShift(spin, 0);
        window.setTimeout(() => spin.el?.classList.remove('is-settling'), 150);
    }

    stepSpinDirect(spin, steps) {
        if (!spin || !steps || !this.spinAllowed(spin)) {
            return;
        }

        this.cancelSpinInertia(spin);

        if (this.applySpinSteps(spin, steps)) {
            spin.pxRemainder = 0;
            this.setSpinRailShift(spin, 0);
        }
    }

    onSpinWheel(event, spin) {
        if (!spin || !this.spinAllowed(spin)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        spin.wheelAccum += event.deltaY;

        if (Math.abs(spin.wheelAccum) < WHEEL_STEP_THRESHOLD) {
            return;
        }

        const direction = spin.wheelAccum < 0 ? 1 : -1;
        spin.wheelAccum = 0;
        this.stepSpinDirect(spin, direction);
    }

    onSpinKeydown(event, spin) {
        if (!spin || event.target.closest('input, button') || !this.spinAllowed(spin)) {
            return;
        }

        if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
            return;
        }

        event.preventDefault();
        const steps = (event.key === 'ArrowUp' ? 1 : -1) * (event.shiftKey ? 5 : 1);
        this.stepSpinDirect(spin, steps);
    }

    wheelEnabled(which) {
        if (!which || !this.instrument || !this.account) {
            return false;
        }

        if (which === 'sl') {
            return this.slOn;
        }

        if (which === 'tp') {
            return this.tpOn;
        }

        if (which === 'limit') {
            return this.orderType !== 'market';
        }

        if (which === 'stop') {
            return this.orderType === 'stop_limit';
        }

        return false;
    }

    markWheelManual(which) {
        if (which === 'sl') {
            this.slAuto = false;
        } else if (which === 'tp') {
            this.tpAuto = false;
        } else if (which === 'limit') {
            this.limitAuto = false;
        } else if (which === 'stop') {
            this.stopAuto = false;
        }
    }

    applyWheelSteps(slot, steps, { rotate = 0, feedback = true } = {}) {
        const target = this.wheelTargets[slot];

        if (!steps || !target || !this.wheelEnabled(target)) {
            return;
        }

        this.markWheelManual(target);
        const direction = steps > 0 ? 1 : -1;

        for (let i = 0; i < Math.abs(steps); i++) {
            this.stepPrice(target, direction);
        }

        if (rotate) {
            this.wheelAngles[slot] = (this.wheelAngles[slot] || 0) + steps * rotate;
        }

        this.renderPriceWheels();

        if (feedback) {
            this.haptic(Math.min(12, Math.abs(steps) * 4));
        }
    }

    onPriceWheelEvent(event, slot) {
        const target = this.wheelTargets[slot];

        if (!target || !this.wheelEnabled(target)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const key = `wheel:${slot}:${target}`;
        const acc = (this.priceWheels[key] || 0) + event.deltaY;

        if (Math.abs(acc) < WHEEL_STEP_THRESHOLD) {
            this.priceWheels[key] = acc;

            return;
        }

        this.priceWheels[key] = 0;
        this.applyWheelSteps(slot, acc < 0 ? 1 : -1, { rotate: 15 });
    }

    startWheelDrag(event, slot) {
        if (event.target.closest('input, button')) {
            return;
        }

        const target = this.wheelTargets[slot];

        if ((event.button !== undefined && event.button !== 0) || !target || !this.wheelEnabled(target)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const wheel = this.els.wheelEls[slot];

        if (!wheel) {
            return;
        }

        wheel.classList.add('is-turning');

        try {
            wheel.setPointerCapture?.(event.pointerId);
        } catch {
            /* pointer capture optional */
        }

        const startY = event.clientY;
        const startAngle = this.wheelAngles[slot] || 0;
        let lastStep = 0;
        const pxPerStep = 10;

        const move = (e) => {
            if (!this.wheelDrag || this.wheelDrag.slot !== slot) {
                return;
            }

            this.wheelAngles[slot] = startAngle - (e.clientY - startY) * 2.4;
            const step = Math.round((startY - e.clientY) / pxPerStep);
            const delta = step - lastStep;

            if (delta === 0) {
                this.renderPriceWheels();

                return;
            }

            lastStep = step;
            this.applyWheelSteps(slot, delta, { feedback: true });
        };
        const end = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', end);
            window.removeEventListener('pointercancel', end);
            this.wheelDrag = null;
            this.wheelMoveHandler = null;
            this.wheelEndHandler = null;
            wheel.classList.remove('is-turning');
            this.syncAutoProtection();
            this.updateRr();
            this.syncOrderLines();
            this.renderPriceWheels();
        };

        this.wheelDrag = { slot, wheel };
        this.wheelMoveHandler = move;
        this.wheelEndHandler = end;
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', end);
        window.addEventListener('pointercancel', end);
    }

    onWheelKeydown(event, slot) {
        if (event.target.closest('input, button')) {
            return;
        }

        if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
            return;
        }

        const target = this.wheelTargets[slot];

        if (!target || !this.wheelEnabled(target)) {
            return;
        }

        event.preventDefault();
        const steps = (event.key === 'ArrowUp' ? 1 : -1) * (event.shiftKey ? 5 : 1);
        this.applyWheelSteps(slot, steps, { rotate: 15 });
    }

    onWheelInput(slot) {
        const target = this.wheelTargets[slot];
        const input = this.els.wheelInputs[slot];
        const underlying = target ? this.priceInput(target) : null;

        if (!target || !input || !underlying) {
            return;
        }

        this.markWheelManual(target);
        underlying.value = input.value;
        this.updateRr();
        this.syncOrderLines();
    }

    commitWheelInput(slot) {
        const target = this.wheelTargets[slot];
        const input = this.els.wheelInputs[slot];

        if (!target || !input) {
            return;
        }

        if (target === 'sl' || target === 'tp') {
            this.commitPrice(target);
        } else {
            this.commitPendingPrice(target);
        }

        this.renderPriceWheels();
        this.haptic(4);
    }

    renderPriceWheels() {
        const hasInstrument = !!this.instrument;
        const labels = { sl: 'SL', tp: 'TP', limit: 'LIMIT', stop: 'STOP' };
        this.normalizeWheelTargets();

        this.els.wheelEls.forEach((wheel, slot) => {
            if (!wheel) {
                return;
            }

            const target = this.wheelTargets[slot];
            const enabled = hasInstrument && !!this.account && !!target && this.wheelEnabled(target);
            const value = enabled ? this.priceValue(target) : null;
            const text = value !== null ? this.priceText(value, this.instrument?.code) : '\u2014';
            const label = target ? labels[target] : '\u2014';
            const kind = target || 'sl';

            wheel.classList.remove('is-kind-sl', 'is-kind-tp', 'is-kind-limit', 'is-kind-stop');
            wheel.classList.add(`is-kind-${kind}`);
            wheel.classList.toggle('is-off', !enabled);
            wheel.classList.toggle('is-empty', !hasInstrument || value === null);
            wheel.setAttribute('aria-disabled', enabled ? 'false' : 'true');
            wheel.setAttribute('tabindex', enabled ? '0' : '-1');
            wheel.setAttribute('aria-valuenow', value !== null ? String(value) : '');
            wheel.setAttribute('aria-valuetext', `${label} ${text}`);
            wheel.title = target ? `${label} \u00b7 scroll / drag / type` : 'Koi active field nahi';

            const labelBtn = this.els.wheelLabels[slot];

            if (labelBtn) {
                labelBtn.textContent = label;
                labelBtn.disabled = !hasInstrument || !this.account;
                labelBtn.setAttribute('aria-label', `Wheel ${slot + 1} field: ${label} - tap to switch`);
            }

            const input = this.els.wheelInputs[slot];

            if (input) {
                input.disabled = !enabled;
                input.setAttribute('aria-label', `${label} price`);
                input.setAttribute('aria-valuetext', `${label} ${text}`);

                if (document.activeElement !== input && input.value !== text) {
                    input.value = text;
                }
            }

            const spin = this.spins[String(slot)];

            if (spin) {
                this.updateSpinVisual(spin);
            }
        });

        this.els.wheelRows.forEach((row) => {
            const which = row.getAttribute('data-deck-wheel-target');
            row.classList.toggle('is-wheel-active', !!which && this.wheelTargets.includes(which) && this.wheelEnabled(which));
        });
    }

    /* ---------------------------------------------------------------- chart-linked order lines */

    bindPriceWheel(on, element, which) {
        if (!element) {
            return;
        }

        on(element, 'wheel', (event) => {
            const input = this.priceInput(which);

            if (!this.instrument || !input || input.disabled) {
                return;
            }

            event.preventDefault();

            const key = `row:${which}`;
            const acc = (this.priceWheels[key] || 0) + event.deltaY;

            if (Math.abs(acc) < WHEEL_STEP_THRESHOLD) {
                this.priceWheels[key] = acc;

                return;
            }

            this.priceWheels[key] = 0;
            const direction = acc < 0 ? 1 : -1;
            const slot = this.wheelTargets.indexOf(which);

            if (slot >= 0) {
                this.applyWheelSteps(slot, direction, { rotate: 15 });
            } else {
                this.markWheelManual(which);
                this.stepPrice(which, direction);
                this.renderPriceWheels();
                this.haptic(5);
            }
        }, { passive: false });
    }

    lineDefinitions() {
        const inst = this.instrument;

        if (!inst || inst.available === false || inst.allowed === false || !this.account) {
            return [];
        }

        const defs = [];

        if (this.orderType === 'stop_limit') {
            const stop = this.priceValue('stop');

            if (stop !== null) {
                defs.push({ key: 'stop', tag: 'STOP', price: stop, cls: 'is-stop' });
            }
        }

        if (this.orderType !== 'market') {
            const limit = this.priceValue('limit');

            if (limit !== null) {
                defs.push({ key: 'limit', tag: 'LIMIT', price: limit, cls: 'is-limit' });
            }
        }

        if (this.slOn) {
            const sl = this.priceValue('sl');

            if (sl !== null) {
                defs.push({ key: 'sl', tag: 'SL', price: sl, cls: 'is-sl' });
            }
        }

        if (this.tpOn) {
            const tp = this.priceValue('tp');

            if (tp !== null) {
                defs.push({ key: 'tp', tag: 'TP', price: tp, cls: 'is-tp' });
            }
        }

        return defs.concat(this.positionLineDefinitions(inst.code));
    }

    positionLineDefinitions(instCode) {
        const defs = [];
        const positions = Array.isArray(this.snapshot?.positions) ? this.snapshot.positions : [];
        const symbol = this.symbolCode || instCode;
        const currency = this.snapshot?.currency_symbol || this.account?.currency_symbol || '$';
        const visible = positions.filter((position) => position.symbol === symbol).slice(0, 12);

        visible.forEach((position, index) => {
            const id = Number(position.id);
            const side = position.side === 'sell' ? 'sell' : 'buy';
            const sideWord = side === 'buy' ? 'BUY' : 'SELL';
            const qty = formatQtyShort(position.qty);
            const entry = Number(position.entry_price);
            const pnl = Number(position.floating_pnl);
            const pnlText = Number.isFinite(pnl) ? formatMoney(pnl, currency, true) : '\u2014';
            // Two horizontal lanes keep stacked position tags readable next to draft lines.
            const tagOffset = 220 + (index % 2) * 100;

            if (Number.isFinite(entry) && entry > 0) {
                defs.push({
                    key: `pos-${id}-entry`,
                    cls: `is-pos-entry is-${side} is-readonly`,
                    interactive: false,
                    price: entry,
                    tagOffset,
                    text: `${sideWord} ${qty} \u00b7 ${pnlText}`,
                    title: `${sideWord} ${qty} ${symbol} @ ${this.priceText(entry, symbol)} \u00b7 Live P&L ${pnlText}`,
                });
            }

            const sl = Number(position.sl_price);

            if (Number.isFinite(sl) && sl > 0) {
                const slPnl = Number(position.sl_pnl);
                const slPnlText = Number.isFinite(slPnl) ? ` \u00b7 ${formatMoney(slPnl, currency, true)}` : '';

                defs.push({
                    key: `pos-${id}-sl`,
                    cls: 'is-pos-sl is-readonly',
                    interactive: false,
                    price: sl,
                    tagOffset,
                    text: `SL ${this.priceText(sl, symbol)}${slPnlText}`,
                    title: `Position #${id} Stop Loss ${this.priceText(sl, symbol)}${Number.isFinite(slPnl) ? ' \u00b7 At SL ' + formatMoney(slPnl, currency, true) : ''}`,
                });
            }

            const tp = Number(position.tp_price);

            if (Number.isFinite(tp) && tp > 0) {
                const tpPnl = Number(position.tp_pnl);
                const tpPnlText = Number.isFinite(tpPnl) ? ` \u00b7 ${formatMoney(tpPnl, currency, true)}` : '';

                defs.push({
                    key: `pos-${id}-tp`,
                    cls: 'is-pos-tp is-readonly',
                    interactive: false,
                    price: tp,
                    tagOffset,
                    text: `TP ${this.priceText(tp, symbol)}${tpPnlText}`,
                    title: `Position #${id} Take Profit ${this.priceText(tp, symbol)}${Number.isFinite(tpPnl) ? ' \u00b7 At TP ' + formatMoney(tpPnl, currency, true) : ''}`,
                });
            }
        });

        return defs;
    }

    ensureLineLayer() {
        if (this.lineLayer && this.lineLayer.isConnected) {
            return true;
        }

        if (!this.stage || !this.el) {
            return false;
        }

        const layer = document.createElement('div');
        layer.className = 'chart-deck__lines';
        layer.setAttribute('data-chart-deck-lines', '');
        this.stage.insertBefore(layer, this.el);
        this.lineLayer = layer;
        this.lineEls = {};

        return true;
    }

    ensureLineElement(def) {
        if (!this.lineEls) {
            this.lineEls = {};
        }

        let entry = this.lineEls[def.key];

        if (entry && entry.el.isConnected) {
            return entry;
        }

        const interactive = def.interactive !== false;
        const el = document.createElement('div');
        el.className = `chart-deck__price-line ${def.cls}`;
        el.setAttribute('data-deck-line', def.key);

        if (interactive) {
            el.setAttribute('role', 'slider');
            el.setAttribute('tabindex', '0');
            el.setAttribute('aria-label', `${def.tag} price line — drag, scroll or use arrow keys to adjust`);
        } else {
            el.setAttribute('aria-hidden', 'true');
        }

        const tag = document.createElement('span');
        tag.className = 'chart-deck__price-line-tag';
        el.appendChild(tag);

        if (interactive) {
            el.addEventListener('pointerdown', (event) => this.startLineDrag(event, def.key));
            el.addEventListener('wheel', (event) => this.onLineWheel(event, def.key), { passive: false });
            el.addEventListener('keydown', (event) => {
                if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
                    return;
                }

                event.preventDefault();
                const base = this.priceValue(def.key);

                if (base === null) {
                    return;
                }

                const next = this.quantizePrice(base + (event.key === 'ArrowUp' ? 1 : -1) * this.priceStep());

                if (next !== null && next > 0) {
                    this.applyLinePrice(def.key, next);
                }
            });
        }

        this.lineLayer.appendChild(el);
        entry = { el, tag, lastY: null, lastRight: null, lastText: null, lastDisplay: null };
        this.lineEls[def.key] = entry;

        return entry;
    }

    syncOrderLines() {
        if (this.destroyed || !this.el) {
            return;
        }

        const defs = this.lineDefinitions();

        if (defs.length === 0) {
            if (this.lineLayer) {
                this.lineLayer.hidden = true;
            }

            return;
        }

        if (!this.ensureLineLayer()) {
            return;
        }

        this.lineLayer.hidden = false;

        const keys = new Set(defs.map((def) => def.key));

        Object.keys(this.lineEls || {}).forEach((key) => {
            if (!keys.has(key)) {
                const entry = this.lineEls[key];
                entry?.el?.remove();
                delete this.lineEls[key];
            }
        });

        const code = this.instrument?.code;

        defs.forEach((def) => {
            const entry = this.ensureLineElement(def);

            if (!entry.el.classList.contains('is-dragging')) {
                entry.el.className = `chart-deck__price-line ${def.cls}`;
            }

            const text = def.text !== undefined ? def.text : `${def.tag} ${this.priceText(def.price, code)}`;

            if (entry.lastText !== text) {
                entry.tag.textContent = text;
                entry.el.setAttribute('aria-valuetext', text);
                entry.lastText = text;
            }

            if (def.title) {
                entry.el.title = def.title;
            }

            entry.tag.style.marginLeft = def.tagOffset !== undefined ? `${def.tagOffset}px` : '';
        });

        this.updateLinePositions();
    }

    updateLinePositions() {
        if (!this.lineLayer || this.lineLayer.hidden) {
            return;
        }

        const series = this.host?.candleSeries;
        const chart = this.host?.chart;

        if (!series || !chart) {
            this.lineLayer.hidden = true;

            return;
        }

        let right = 0;

        try {
            right = Math.max(0, Math.round(chart.priceScale('right').width()) || 0);
        } catch {
            right = 0;
        }

        const stageHeight = this.stage?.clientHeight || 0;
        const code = this.instrument?.code;

        this.lineDefinitions().forEach((def) => {
            const entry = this.lineEls?.[def.key];

            if (!entry) {
                return;
            }

            const y = series.priceToCoordinate(def.price);
            const visible = Number.isFinite(y) && y >= -12 && y <= stageHeight + 12;
            const display = visible ? '' : 'none';

            if (entry.lastDisplay !== display) {
                entry.el.style.display = display;
                entry.lastDisplay = display;
            }

            if (!visible) {
                return;
            }

            const roundedY = Math.round(y * 2) / 2;

            if (entry.lastY !== roundedY) {
                entry.el.style.top = `${roundedY}px`;
                entry.lastY = roundedY;
            }

            if (entry.lastRight !== right) {
                entry.el.style.right = `${right}px`;
                entry.lastRight = right;
            }

            const text = def.text !== undefined ? def.text : `${def.tag} ${this.priceText(def.price, code)}`;

            if (entry.lastText !== text) {
                entry.tag.textContent = text;
                entry.el.setAttribute('aria-valuetext', text);
                entry.lastText = text;
            }

            if (def.title && entry.el.title !== def.title) {
                entry.el.title = def.title;
            }

            const offset = def.tagOffset !== undefined ? `${def.tagOffset}px` : '';

            if (entry.tag.style.marginLeft !== offset) {
                entry.tag.style.marginLeft = offset;
            }
        });
    }

    startLineLoop() {
        if (this.lineFrame || this.destroyed) {
            return;
        }

        const step = () => {
            this.lineFrame = null;

            if (this.destroyed) {
                return;
            }

            this.updateLinePositions();
            this.lineFrame = window.requestAnimationFrame(step);
        };

        this.lineFrame = window.requestAnimationFrame(step);
    }

    startLineDrag(event, which) {
        if ((event.button !== undefined && event.button !== 0) || !this.instrument) {
            return;
        }

        const series = this.host?.candleSeries;
        const stageRect = this.stage?.getBoundingClientRect();

        if (!series || !stageRect) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const el = this.lineEls?.[which]?.el || null;

        this.lineDrag = { which, el, moved: false };
        el?.classList.add('is-dragging');

        try {
            el?.setPointerCapture?.(event.pointerId);
        } catch {
            /* pointer capture optional */
        }

        const move = (e) => {
            if (!this.lineDrag) {
                return;
            }

            const y = e.clientY - stageRect.top;
            const snapped = this.quantizePrice(series.coordinateToPrice(y));

            if (snapped === null || snapped <= 0) {
                return;
            }

            this.lineDrag.moved = true;
            this.applyLinePrice(which, snapped);
        };
        const end = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', end);
            window.removeEventListener('pointercancel', end);
            this.lineMoveHandler = null;
            this.lineEndHandler = null;

            const drag = this.lineDrag;
            this.lineDrag = null;
            drag?.el?.classList.remove('is-dragging');

            if (drag?.moved) {
                this.syncAutoProtection();
                this.updateRr();
                this.syncOrderLines();
            }
        };

        this.lineMoveHandler = move;
        this.lineEndHandler = end;
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', end);
        window.addEventListener('pointercancel', end);
    }

    /**
     * Apply a new price to a chart line / wheel / keyboard adjustment.
     * SL/TP entries keep manual values; moving Stop carries Limit along while Limit is still auto.
     */
    applyLinePrice(which, price) {
        if (!this.instrument) {
            return;
        }

        const input = this.priceInput(which);

        if (!input) {
            return;
        }

        const digits = this.digits();
        const formatted = Number(price).toFixed(digits);

        if (which === 'stop') {
            // Incremental delta: Limit travels with Stop, preserving the stop→limit offset.
            const oldStop = this.priceValue('stop');
            const currentLimit = this.priceValue('limit');

            this.stopAuto = false;
            input.value = formatted;
            this.stopValue = formatted;

            if (this.orderType === 'stop_limit' && this.limitAuto && oldStop !== null && currentLimit !== null) {
                const nextLimit = this.quantizePrice(currentLimit + (price - oldStop));

                if (nextLimit !== null && nextLimit > 0) {
                    const limitText = nextLimit.toFixed(digits);
                    this.els.limitInput.value = limitText;
                    this.limitValue = limitText;
                }
            }
        } else if (which === 'limit') {
            this.limitAuto = false;
            input.value = formatted;
            this.limitValue = formatted;
        } else if (which === 'sl') {
            this.slAuto = false;
            input.value = formatted;
            this.slValue = formatted;
        } else if (which === 'tp') {
            this.tpAuto = false;
            input.value = formatted;
            this.tpValue = formatted;
        }

        if (which === 'limit' || which === 'stop') {
            this.syncAutoProtection();
        }

        this.updateRr();
        this.syncOrderLines();
    }

    onLineWheel(event, which) {
        if (!this.instrument || this.lineDrag) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const key = `line:${which}`;
        const acc = (this.priceWheels[key] || 0) + event.deltaY;

        if (Math.abs(acc) < WHEEL_STEP_THRESHOLD) {
            this.priceWheels[key] = acc;

            return;
        }

        this.priceWheels[key] = 0;

        const base = this.priceValue(which);

        if (base === null) {
            return;
        }

        const direction = acc < 0 ? 1 : -1;
        const next = this.quantizePrice(base + direction * this.priceStep());

        if (next !== null && next > 0) {
            this.applyLinePrice(which, next);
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

        if (this.lineFrame) {
            window.cancelAnimationFrame(this.lineFrame);
            this.lineFrame = null;
        }

        if (this.lineMoveHandler) {
            window.removeEventListener('pointermove', this.lineMoveHandler);
            this.lineMoveHandler = null;
        }

        if (this.lineEndHandler) {
            window.removeEventListener('pointerup', this.lineEndHandler);
            window.removeEventListener('pointercancel', this.lineEndHandler);
            this.lineEndHandler = null;
        }

        if (this.wheelMoveHandler) {
            window.removeEventListener('pointermove', this.wheelMoveHandler);
            this.wheelMoveHandler = null;
        }

        if (this.wheelEndHandler) {
            window.removeEventListener('pointerup', this.wheelEndHandler);
            window.removeEventListener('pointercancel', this.wheelEndHandler);
            this.wheelEndHandler = null;
        }

        this.wheelDrag = null;
        this.lineDrag = null;

        if (this.lineLayer) {
            this.lineLayer.remove();
            this.lineLayer = null;
            this.lineEls = null;
        }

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
