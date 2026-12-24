/**
 * Searchable chart instrument switcher (live symbols + custom datasets).
 * Trigger button → dropdown panel with a live search input, grouped results and
 * keyboard navigation (↑ / ↓ / Enter / Esc; Tab closes).
 */
export class InstrumentPicker {
    constructor({ root, instruments, onSelect }) {
        this.pickerEl = root.querySelector('[data-chart-instrument-picker]');
        this.triggerEl = root.querySelector('[data-chart-instrument-trigger]');
        this.labelEl = root.querySelector('[data-chart-instrument-label]');
        this.kindEl = root.querySelector('[data-chart-instrument-kind]');
        this.panelEl = root.querySelector('[data-chart-instrument-panel]');
        this.searchEl = root.querySelector('[data-chart-instrument-search]');
        this.listEl = root.querySelector('[data-chart-instrument-list]');
        this.emptyEl = root.querySelector('[data-chart-instrument-empty]');

        this.instruments = instruments || [];
        this.onSelect = onSelect;
        this.open = false;
        this.selectedKey = null;
        this.activeIndex = -1;
        this.visible = [];

        this.onDocumentPointerDown = (event) => {
            if (this.open && this.pickerEl && !this.pickerEl.contains(event.target)) {
                this.closePanel();
            }
        };

        this.onWindowResize = () => {
            if (this.open) {
                this.positionPanel();
                this.fitPanel();
            }
        };

        // The toolbar strip scrolls horizontally on narrow screens; keep the fixed panel glued to its trigger.
        this.onWindowScroll = (event) => {
            if (!this.open) {
                return;
            }

            if (this.panelEl && event.target instanceof Node && this.panelEl.contains(event.target)) {
                return;
            }

            this.positionPanel();
            this.fitPanel();
        };

        this.triggerEl?.addEventListener('click', () => this.togglePanel());
        this.triggerEl?.addEventListener('keydown', (event) => this.handleTriggerKeyDown(event));
        this.searchEl?.addEventListener('input', () => {
            this.activeIndex = -1;
            this.render();
        });
        this.searchEl?.addEventListener('keydown', (event) => this.handleSearchKeyDown(event));
        this.listEl?.addEventListener('click', (event) => {
            const option = event.target.closest('[data-instrument-key]');

            if (option) {
                this.select(option.dataset.instrumentKey);
            }
        });
        this.listEl?.addEventListener('mousemove', (event) => {
            const option = event.target.closest('[data-instrument-key]');

            if (!option) {
                return;
            }

            const index = Number(option.dataset.instrumentIndex);

            if (Number.isInteger(index) && index !== this.activeIndex) {
                this.activeIndex = index;
                this.syncActive();
            }
        });

        document.addEventListener('pointerdown', this.onDocumentPointerDown, true);
        window.addEventListener('resize', this.onWindowResize);
        window.addEventListener('scroll', this.onWindowScroll, true);
    }

    /**
     * The panel is fixed to the viewport (not absolute inside the toolbar) so it never gets clipped
     * by the horizontally scrollable toolbar strip; position it right under the trigger.
     */
    positionPanel() {
        if (!this.panelEl || !this.triggerEl) {
            return;
        }

        const rect = this.triggerEl.getBoundingClientRect();
        const viewportWidth = window.innerWidth || document.documentElement.clientWidth;
        const width = Math.max(200, Math.min(288, viewportWidth - 16));
        const left = Math.max(8, Math.min(rect.left, viewportWidth - width - 8));

        this.panelEl.style.position = 'fixed';
        this.panelEl.style.marginTop = '0';
        this.panelEl.style.width = `${width}px`;
        this.panelEl.style.left = `${Math.round(left)}px`;
        this.panelEl.style.top = `${Math.round(rect.bottom + 6)}px`;
        this.panelEl.style.right = 'auto';
        this.panelEl.style.zIndex = '80';
    }

    /**
     * Update the trigger label + selected state (optionally with payload meta from the API).
     */
    setValue(key, meta = null) {
        const known = this.instruments.find((item) => item.key === key);
        const inst = known || meta || { key, code: key || 'Select instrument', badge: '' };

        this.selectedKey = key || null;

        if (this.labelEl) {
            this.labelEl.textContent = inst.code || key || 'Select instrument';
        }

        if (this.kindEl) {
            const badge = inst.badge ?? inst.source_name ?? '';

            this.kindEl.textContent = badge;
            this.kindEl.classList.toggle('hidden', !badge);
        }

        if (this.open) {
            this.render();
        }
    }

    togglePanel() {
        if (this.open) {
            this.closePanel();
        } else {
            this.openPanel();
        }
    }

    openPanel() {
        if (this.open || !this.panelEl) {
            return;
        }

        this.open = true;
        this.panelEl.hidden = false;
        this.panelEl.classList.remove('hidden');
        this.triggerEl?.setAttribute('aria-expanded', 'true');
        this.positionPanel();

        if (this.searchEl) {
            this.searchEl.value = '';
        }

        this.render();
        this.activeIndex = this.visible.findIndex((inst) => inst.key === this.selectedKey);
        this.syncActive();
        this.fitPanel();

        requestAnimationFrame(() => this.searchEl?.focus());
    }

    closePanel({ focusTrigger = false } = {}) {
        if (!this.open) {
            return;
        }

        this.open = false;

        if (this.panelEl) {
            this.panelEl.hidden = true;
            this.panelEl.classList.add('hidden');
        }

        this.triggerEl?.setAttribute('aria-expanded', 'false');

        if (focusTrigger) {
            this.triggerEl?.focus();
        }
    }

    /**
     * Cap the results list to the space left inside the chart workspace so the panel
     * is never clipped on short viewports (e.g. landscape phones).
     */
    fitPanel() {
        if (!this.panelEl || !this.listEl) {
            return;
        }

        const host = this.pickerEl?.closest('[data-chart-workspace]') || document.documentElement;
        const hostBottom = host.getBoundingClientRect().bottom;
        const panelTop = this.panelEl.getBoundingClientRect().top;
        const searchRow = this.searchEl?.parentElement;
        const chrome = (searchRow?.offsetHeight || 0) + 20;
        const available = Math.floor(hostBottom - panelTop - chrome);

        this.listEl.style.maxHeight = `${Math.max(96, Math.min(256, available))}px`;
    }

    select(key) {
        const inst = this.instruments.find((item) => item.key === key);

        if (!inst) {
            return;
        }

        const unchanged = this.selectedKey === key;

        this.closePanel();
        this.setValue(key, inst);

        if (!unchanged) {
            this.onSelect?.(key);
        }
    }

    render() {
        if (!this.listEl) {
            return;
        }

        const query = (this.searchEl?.value || '').trim().toLowerCase();
        const tokens = query.split(/\s+/).filter(Boolean);

        this.visible = this.instruments.filter((inst) => {
            if (tokens.length === 0) {
                return true;
            }

            // Word-prefix matching on code / name / source (+ keywords like "live" / "dataset"),
            // or substring on the code itself (so "usdt" finds every USDT pair but "eth" does not
            // accidentally match "Tether").
            const code = String(inst.code || '').toLowerCase();
            const words = `${inst.code} ${inst.name || ''} ${inst.source_name || ''} ${inst.keywords || ''}`
                .toLowerCase()
                .split(/[^a-z0-9]+/)
                .filter(Boolean);

            return tokens.every((token) => code.includes(token) || words.some((word) => word.startsWith(token)));
        });

        if (this.activeIndex >= this.visible.length) {
            this.activeIndex = this.visible.length ? this.visible.length - 1 : -1;
        }

        this.listEl.textContent = '';

        const groups = [
            { type: 'symbol', label: 'Live market data' },
            { type: 'dataset', label: 'Custom datasets' },
        ];
        const fragment = document.createDocumentFragment();
        let flatIndex = 0;

        for (const group of groups) {
            const items = this.visible.filter((inst) => inst.type === group.type);

            if (items.length === 0) {
                continue;
            }

            const heading = document.createElement('div');
            heading.className = 'px-2 pt-1.5 pb-1 text-[9px] font-black tracking-wider text-slate-400 uppercase';
            heading.textContent = group.label;
            fragment.appendChild(heading);

            for (const inst of items) {
                const index = flatIndex++;
                const option = document.createElement('button');
                option.type = 'button';
                option.dataset.instrumentKey = inst.key;
                option.dataset.instrumentIndex = String(index);
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', inst.key === this.selectedKey ? 'true' : 'false');
                option.className =
                    'instrument-option' +
                    (inst.key === this.selectedKey ? ' is-selected' : '') +
                    (index === this.activeIndex ? ' is-active' : '');

                const code = document.createElement('span');
                code.className = 'instrument-option__code';
                code.textContent = inst.code;

                const meta = document.createElement('span');
                meta.className = 'instrument-option__meta';
                meta.textContent = [inst.name, inst.type === 'dataset' ? 'Dataset' : inst.source_name].filter(Boolean).join(' · ');

                const check = document.createElement('span');
                check.className = 'instrument-option__check';
                check.innerHTML =
                    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.2 4.2L19 7" /></svg>';

                option.append(code, meta, check);
                fragment.appendChild(option);
            }
        }

        this.listEl.appendChild(fragment);

        if (this.emptyEl) {
            this.emptyEl.classList.toggle('hidden', this.visible.length > 0);
        }
    }

    syncActive() {
        if (!this.listEl) {
            return;
        }

        let activeOption = null;

        this.listEl.querySelectorAll('[data-instrument-key]').forEach((option) => {
            const isActive = Number(option.dataset.instrumentIndex) === this.activeIndex;

            option.classList.toggle('is-active', isActive);

            if (isActive) {
                activeOption = option;
            }
        });

        activeOption?.scrollIntoView({ block: 'nearest' });
    }

    moveActive(delta) {
        if (this.visible.length === 0) {
            return;
        }

        const count = this.visible.length;

        if (this.activeIndex < 0) {
            this.activeIndex = delta > 0 ? 0 : count - 1;
        } else {
            this.activeIndex = (this.activeIndex + delta + count) % count;
        }

        this.syncActive();
    }

    handleTriggerKeyDown(event) {
        if (!this.open && (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            this.openPanel();

            return;
        }

        if (event.key === 'Escape' && this.open) {
            event.preventDefault();
            this.closePanel();
        }
    }

    handleSearchKeyDown(event) {
        // Keep chart shortcuts (Delete, Ctrl+Z, Esc fullscreen …) from firing while typing here.
        event.stopPropagation();

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            this.moveActive(1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            this.moveActive(-1);
        } else if (event.key === 'Enter') {
            event.preventDefault();

            const target = this.visible[this.activeIndex] || (this.visible.length === 1 ? this.visible[0] : null);

            if (target) {
                this.select(target.key);
            }
        } else if (event.key === 'Escape') {
            event.preventDefault();
            this.closePanel({ focusTrigger: true });
        } else if (event.key === 'Tab') {
            this.closePanel();
        }
    }

    destroy() {
        document.removeEventListener('pointerdown', this.onDocumentPointerDown, true);
        window.removeEventListener('resize', this.onWindowResize);
        window.removeEventListener('scroll', this.onWindowScroll, true);
    }
}
