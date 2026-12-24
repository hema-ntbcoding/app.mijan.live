/**
 * Chart instrument picker (live symbols + custom datasets).
 *
 * The toolbar shows only the selected symbol + a search icon; clicking it opens the shared
 * `<x-popup>` drawer (`chart-instrument-picker`) — right-side drawer on desktop, draggable
 * bottom sheet on mobile. Inside: live search, grouped results and keyboard navigation.
 */
export class InstrumentPicker {
    constructor({ root, instruments, onSelect }) {
        this.popupEl = root.querySelector('[data-chart-instrument-popup]');
        this.triggerEl = root.querySelector('[data-chart-instrument-trigger]');
        this.labelEl = root.querySelector('[data-chart-instrument-label]');
        this.currentEl = this.popupEl?.querySelector('[data-chart-instrument-current]');
        this.searchEl = this.popupEl?.querySelector('[data-chart-instrument-search]');
        this.listEl = this.popupEl?.querySelector('[data-chart-instrument-list]');
        this.emptyEl = this.popupEl?.querySelector('[data-chart-instrument-empty]');

        this.instruments = instruments || [];
        this.onSelect = onSelect;
        this.isOpen = false;
        this.popupName = 'chart-instrument-picker';
        this.selectedKey = null;
        this.activeIndex = -1;
        this.visible = [];

        this.onTriggerClick = () => this.toggle();
        this.onTriggerKeydown = (event) => this.handleTriggerKeyDown(event);
        this.onSearchInput = () => {
            this.activeIndex = -1;
            this.render();
        };
        this.onSearchKeydown = (event) => this.handleSearchKeyDown(event);
        this.onListClick = (event) => {
            const option = event.target.closest('[data-instrument-key]');

            if (option) {
                this.select(option.dataset.instrumentKey);
            }
        };
        this.onListMousemove = (event) => {
            const option = event.target.closest('[data-instrument-key]');

            if (!option) {
                return;
            }

            const index = Number(option.dataset.instrumentIndex);

            if (Number.isInteger(index) && index !== this.activeIndex) {
                this.activeIndex = index;
                this.syncActive();
            }
        };
        this.onPopupClosed = (event) => {
            if (event.detail !== this.popupName) {
                return;
            }

            this.handleClosed();
        };

        this.triggerEl?.addEventListener('click', this.onTriggerClick);
        this.triggerEl?.addEventListener('keydown', this.onTriggerKeydown);
        this.searchEl?.addEventListener('input', this.onSearchInput);
        this.searchEl?.addEventListener('keydown', this.onSearchKeydown);
        this.listEl?.addEventListener('click', this.onListClick);
        this.listEl?.addEventListener('mousemove', this.onListMousemove);
        window.addEventListener('popup-closed', this.onPopupClosed);
    }

    popupStore() {
        return window.Alpine?.store?.('popup');
    }

    /**
     * Update the trigger label + selected state (optionally with payload meta from the API).
     */
    setValue(key, meta = null) {
        const known = this.instruments.find((item) => item.key === key);
        const inst = known || meta || { key, code: key || 'Select instrument' };
        const label = inst.code || key || 'Select instrument';

        this.selectedKey = key || null;

        if (this.labelEl) {
            this.labelEl.textContent = label;
        }

        if (this.currentEl) {
            this.currentEl.textContent = label;
        }

        if (this.triggerEl) {
            this.triggerEl.title = `Instrument: ${label} — click to change`;
            this.triggerEl.setAttribute('aria-label', `Chart instrument: ${label}`);
        }

        if (this.isOpen) {
            this.render();
        }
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

        this.isOpen = true;
        store.open(this.popupName);
        this.triggerEl?.setAttribute('aria-expanded', 'true');
        this.triggerEl?.classList.add('is-open');

        if (this.searchEl) {
            this.searchEl.value = '';
        }

        this.render();
        this.activeIndex = this.visible.findIndex((inst) => inst.key === this.selectedKey);
        this.syncActive();

        // Desktop right-side drawer: focus the search box once the slide-in settles.
        if (window.matchMedia && !window.matchMedia('(max-width: 639px)').matches) {
            window.setTimeout(() => {
                if (!this.isOpen) {
                    return;
                }

                this.searchEl?.focus({ preventScroll: true });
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
    }

    select(key) {
        const inst = this.instruments.find((item) => item.key === key);

        if (!inst) {
            return;
        }

        const unchanged = this.selectedKey === key;

        this.close();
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
            heading.className = 'chart-instrument-group-label';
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
        if (!this.isOpen && (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            this.openPanel();

            return;
        }

        if (event.key === 'Escape' && this.isOpen) {
            event.preventDefault();
            this.close();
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
            this.close({ focusTrigger: true });
        } else if (event.key === 'Tab') {
            this.close();
        }
    }

    destroy() {
        this.triggerEl?.removeEventListener('click', this.onTriggerClick);
        this.triggerEl?.removeEventListener('keydown', this.onTriggerKeydown);
        this.searchEl?.removeEventListener('input', this.onSearchInput);
        this.searchEl?.removeEventListener('keydown', this.onSearchKeydown);
        this.listEl?.removeEventListener('click', this.onListClick);
        this.listEl?.removeEventListener('mousemove', this.onListMousemove);
        window.removeEventListener('popup-closed', this.onPopupClosed);

        if (this.isOpen) {
            this.popupStore()?.close?.(this.popupName);
        }

        this.isOpen = false;
    }
}
