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
        this.searchRowEl = this.popupEl?.querySelector('[data-chart-instrument-search-row]');
        this.searchEl = this.popupEl?.querySelector('[data-chart-instrument-search]');
        this.clearEl = this.popupEl?.querySelector('[data-chart-instrument-clear]');
        this.kbdEl = this.popupEl?.querySelector('[data-chart-instrument-kbd]');
        this.countEl = this.popupEl?.querySelector('[data-chart-instrument-count]');
        this.chipsEl = this.popupEl?.querySelector('[data-chart-instrument-chips]');
        this.listEl = this.popupEl?.querySelector('[data-chart-instrument-list]');
        this.moreEl = this.popupEl?.querySelector('[data-chart-instrument-more]');
        this.emptyEl = this.popupEl?.querySelector('[data-chart-instrument-empty]');
        this.emptyTitleEl = this.popupEl?.querySelector('[data-chart-instrument-empty-title]');
        this.emptyTextEl = this.popupEl?.querySelector('[data-chart-instrument-empty-text]');
        this.resetEl = this.popupEl?.querySelector('[data-chart-instrument-reset]');

        this.instruments = instruments || [];
        this.onSelect = onSelect;
        this.isOpen = false;
        this.popupName = 'chart-instrument-picker';
        this.selectedKey = null;
        this.activeIndex = -1;
        this.activeSource = 'all';
        this.visible = [];
        this.totalMatches = 0;
        this.renderLimit = 60;
        this.renderStep = 60;
        this.recentKeys = this.loadRecent();
        this.sources = this.collectSources();

        if (this.kbdEl) {
            const isMac = /Mac|iPhone|iPad/.test(window.navigator?.platform || '');
            this.kbdEl.textContent = isMac ? '⌘K' : 'Ctrl K';
        }

        this.onTriggerClick = () => this.toggle();
        this.onTriggerKeydown = (event) => this.handleTriggerKeyDown(event);
        this.onSearchInput = () => {
            this.activeIndex = -1;
            this.renderLimit = this.renderStep;
            this.render();
        };
        this.onSearchKeydown = (event) => this.handleSearchKeyDown(event);
        this.onSearchRowClick = (event) => {
            if (!event.target.closest('button')) {
                this.searchEl?.focus({ preventScroll: true });
            }
        };
        this.onClearClick = (event) => {
            event.preventDefault();
            event.stopPropagation();
            this.clearSearch(true);
        };
        this.onChipClick = (event) => {
            const chip = event.target.closest('[data-instrument-source]');

            if (!chip) {
                return;
            }

            const source = chip.dataset.instrumentSource || 'all';

            if (source === this.activeSource) {
                return;
            }

            this.activeSource = source;
            this.activeIndex = -1;
            this.renderLimit = this.renderStep;
            this.render();
            this.searchEl?.focus({ preventScroll: true });
        };
        this.onMoreClick = () => {
            this.renderLimit += this.renderStep;
            this.render();
        };
        this.onResetClick = () => this.clearSearch(true);
        this.onGlobalKeydown = (event) => this.handleGlobalKeyDown(event);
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
        this.searchRowEl?.addEventListener('click', this.onSearchRowClick);
        this.searchEl?.addEventListener('input', this.onSearchInput);
        this.searchEl?.addEventListener('keydown', this.onSearchKeydown);
        this.clearEl?.addEventListener('click', this.onClearClick);
        this.chipsEl?.addEventListener('click', this.onChipClick);
        this.moreEl?.addEventListener('click', this.onMoreClick);
        this.resetEl?.addEventListener('click', this.onResetClick);
        this.listEl?.addEventListener('click', this.onListClick);
        this.listEl?.addEventListener('mousemove', this.onListMousemove);
        window.addEventListener('keydown', this.onGlobalKeydown);
        window.addEventListener('popup-closed', this.onPopupClosed);
    }

    popupStore() {
        return window.Alpine?.store?.('popup');
    }

    loadRecent() {
        try {
            const raw = window.localStorage.getItem('mijan:chart:recent-instruments');
            const parsed = raw ? JSON.parse(raw) : [];

            return Array.isArray(parsed) ? parsed.filter((key) => typeof key === 'string').slice(0, 6) : [];
        } catch {
            return [];
        }
    }

    rememberRecent(key) {
        if (!key) {
            return;
        }

        this.recentKeys = [key, ...this.recentKeys.filter((item) => item !== key)].slice(0, 6);

        try {
            window.localStorage.setItem('mijan:chart:recent-instruments', JSON.stringify(this.recentKeys));
        } catch {
            // Recent history is a convenience; private mode/storage limits must never break switching.
        }
    }

    collectSources() {
        const map = new Map();

        for (const inst of this.instruments) {
            const key = inst.source || 'other';

            if (!map.has(key)) {
                map.set(key, {
                    key,
                    label: key === 'custom' ? 'Datasets' : inst.source_name || key,
                    count: 0,
                });
            }

            map.get(key).count += 1;
        }

        return [...map.values()].sort((a, b) => b.count - a.count || a.label.localeCompare(b.label));
    }

    sourceLabel(key) {
        return this.sources.find((source) => source.key === key)?.label || key;
    }

    clearSearch(focus = false) {
        if (this.searchEl) {
            this.searchEl.value = '';
        }

        this.activeSource = 'all';
        this.activeIndex = -1;
        this.renderLimit = this.renderStep;
        this.render();

        if (focus) {
            this.searchEl?.focus({ preventScroll: true });
        }
    }

    handleGlobalKeyDown(event) {
        const key = String(event.key || '').toLowerCase();
        const isCommandK = (event.ctrlKey || event.metaKey) && !event.altKey && key === 'k';
        const target = event.target;
        const isTyping =
            target instanceof HTMLElement && (target.matches('input, textarea, select') || target.isContentEditable);
        const isSlash = event.key === '/' && !isTyping && !event.ctrlKey && !event.metaKey && !event.altKey;

        if (isCommandK) {
            event.preventDefault();

            if (this.isOpen) {
                this.searchEl?.focus({ preventScroll: true });
            } else {
                this.openPanel();
            }

            return;
        }

        if (isSlash && !this.isOpen) {
            event.preventDefault();
            this.openPanel();
        }
    }

    /**
     * Ranking for instant local search: exact ticker > ticker prefix > local ticker > phrase hit > name/keyword hit.
     * Returns -1 when every token must be present but at least one is missing.
     */
    scoreInstrument(inst, tokens, phrase) {
        if (tokens.length === 0) {
            return 100;
        }

        const code = String(inst.code || '').toLowerCase();
        const name = String(inst.name || '').toLowerCase();
        const source = `${inst.source || ''} ${inst.source_name || ''}`.toLowerCase();
        const keywords = String(inst.keywords || '').toLowerCase();
        const local = code.includes(':') ? code.slice(code.indexOf(':') + 1) : code;
        const bare = local.replace(/-(eq|index|be|bl)$/, '');
        const haystack = `${code} ${name} ${source} ${keywords}`;
        const words = haystack.split(/[^a-z0-9]+/).filter(Boolean);
        const matched = tokens.every(
            (token) => code.includes(token) || words.some((word) => word.startsWith(token)),
        );

        if (!matched) {
            return -1;
        }

        if (code === phrase || bare === phrase) {
            return 0;
        }

        if (code.startsWith(phrase) || bare.startsWith(phrase)) {
            return 1;
        }

        if (local.startsWith(phrase) || local.includes(phrase)) {
            return 2;
        }

        if (haystack.includes(phrase)) {
            return 3;
        }

        if (tokens.every((token) => words.some((word) => word.startsWith(token)))) {
            return 4;
        }

        return 5;
    }

    highlight(text, tokens) {
        const fragment = document.createDocumentFragment();
        const value = String(text ?? '');

        if (!value) {
            return fragment;
        }

        const activeTokens = tokens.filter(Boolean).sort((a, b) => b.length - a.length);

        if (activeTokens.length === 0) {
            fragment.appendChild(document.createTextNode(value));

            return fragment;
        }

        const escaped = activeTokens.map((token) => token.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
        const pattern = new RegExp(`(${escaped.join('|')})`, 'gi');
        const tokenSet = new Set(activeTokens);

        for (const part of value.split(pattern)) {
            if (!part) {
                continue;
            }

            if (tokenSet.has(part.toLowerCase())) {
                const mark = document.createElement('mark');
                mark.className = 'instrument-option__hit';
                mark.textContent = part;
                fragment.appendChild(mark);
            } else {
                fragment.appendChild(document.createTextNode(part));
            }
        }

        return fragment;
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

        this.activeSource = 'all';
        this.activeIndex = -1;
        this.renderLimit = this.renderStep;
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

        if (document.activeElement === this.searchEl) {
            this.searchEl.blur();
        }
    }

    select(key) {
        const inst = this.instruments.find((item) => item.key === key);

        if (!inst) {
            return;
        }

        const unchanged = this.selectedKey === key;

        this.rememberRecent(key);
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

        const rawQuery = (this.searchEl?.value || '').trim();
        const tokens = rawQuery.toLowerCase().split(/\s+/).filter(Boolean);
        const phrase = tokens.join(' ');
        this.renderChips();

        const matches = [];

        for (const inst of this.instruments) {
            const source = inst.source || 'other';

            if (this.activeSource !== 'all' && source !== this.activeSource) {
                continue;
            }

            const score = this.scoreInstrument(inst, tokens, phrase);

            if (score >= 0) {
                matches.push({ inst, score });
            }
        }

        if (tokens.length > 0) {
            matches.sort((a, b) => {
                const aIndex = String(a.inst.code || '').toUpperCase().endsWith('-INDEX') ? 0 : 1;
                const bIndex = String(b.inst.code || '').toUpperCase().endsWith('-INDEX') ? 0 : 1;

                return (
                    a.score - b.score ||
                    aIndex - bIndex ||
                    String(a.inst.code || '').length - String(b.inst.code || '').length ||
                    String(a.inst.code || '').localeCompare(String(b.inst.code || ''))
                );
            });
        }

        let rest = matches.map((entry) => entry.inst);
        let recentItems = [];

        if (tokens.length === 0 && this.recentKeys.length > 0) {
            const byKey = new Map(rest.map((inst) => [inst.key, inst]));
            const seen = new Set();

            for (const key of this.recentKeys) {
                const inst = byKey.get(key);

                if (inst && !seen.has(key)) {
                    recentItems.push(inst);
                    seen.add(key);
                }
            }

            rest = rest.filter((inst) => !seen.has(inst.key));
        }

        this.totalMatches = matches.length;
        const restLimited = rest.slice(0, this.renderLimit);
        this.visible = [...recentItems, ...restLimited];

        if (this.activeIndex >= this.visible.length) {
            this.activeIndex = this.visible.length ? this.visible.length - 1 : -1;
        }

        this.renderSummary(rawQuery, tokens);
        this.listEl.textContent = '';

        const groups = [];

        if (recentItems.length > 0) {
            groups.push({ label: 'Recent', items: recentItems });
        }

        if (restLimited.length > 0) {
            let label = 'All instruments';

            if (tokens.length > 0) {
                label = 'Best matches';
            } else if (this.activeSource !== 'all') {
                label = `${this.sourceLabel(this.activeSource)} instruments`;
            }

            groups.push({ label, items: restLimited });
        }

        const fragment = document.createDocumentFragment();
        let flatIndex = 0;

        for (const group of groups) {
            const heading = document.createElement('div');
            heading.className = 'chart-instrument-group-label';
            heading.textContent = group.label;
            fragment.appendChild(heading);

            for (const inst of group.items) {
                const index = flatIndex++;
                const source = inst.source || 'other';
                const option = document.createElement('button');
                option.type = 'button';
                option.dataset.instrumentKey = inst.key;
                option.dataset.instrumentIndex = String(index);
                option.dataset.instrumentSourceKey = source;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', inst.key === this.selectedKey ? 'true' : 'false');
                option.className =
                    'instrument-option' +
                    (inst.key === this.selectedKey ? ' is-selected' : '') +
                    (index === this.activeIndex ? ' is-active' : '');

                const localCode = String(inst.code || '').split(':').pop() || '';
                const monogram =
                    (localCode.replace(/[^a-z0-9]/gi, '').slice(0, 2) || '?').toUpperCase();

                const icon = document.createElement('span');
                icon.className = 'instrument-option__icon';
                icon.dataset.source = source;
                icon.textContent = monogram;
                icon.setAttribute('aria-hidden', 'true');

                const body = document.createElement('span');
                body.className = 'instrument-option__body';

                const top = document.createElement('span');
                top.className = 'instrument-option__top';

                const code = document.createElement('span');
                code.className = 'instrument-option__code';
                code.appendChild(this.highlight(inst.code, tokens));

                const badge = document.createElement('span');
                badge.className = 'instrument-option__badge';
                badge.dataset.source = source;
                badge.textContent = inst.type === 'dataset' ? 'Dataset' : inst.source_name || inst.source || 'Market';

                top.append(code, badge);

                const meta = document.createElement('span');
                meta.className = 'instrument-option__meta';
                meta.appendChild(this.highlight(inst.name || '—', tokens));

                body.append(top, meta);

                const check = document.createElement('span');
                check.className = 'instrument-option__check';
                check.innerHTML =
                    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.2 4.2L19 7" /></svg>';

                option.append(icon, body, check);
                fragment.appendChild(option);
            }
        }

        this.listEl.appendChild(fragment);

        const remaining = rest.length - restLimited.length;

        if (this.moreEl) {
            this.moreEl.classList.toggle('hidden', remaining <= 0);

            if (remaining > 0) {
                const nextCount = Math.min(this.renderStep, remaining);
                this.moreEl.textContent = `Show ${nextCount} more · ${remaining.toLocaleString()} remaining`;
            }
        }

        const hasResults = this.visible.length > 0;

        if (this.emptyEl) {
            this.emptyEl.classList.toggle('hidden', hasResults);

            if (!hasResults) {
                if (this.emptyTitleEl) {
                    this.emptyTitleEl.textContent = rawQuery
                        ? `No matches for “${rawQuery}”`
                        : 'No instruments available';
                }

                if (this.emptyTextEl) {
                    this.emptyTextEl.textContent = rawQuery
                        ? 'Try a shorter ticker, company name, or switch the provider filter.'
                        : 'Sync a market provider or import a dataset to start searching.';
                }

                this.resetEl?.classList.toggle('hidden', !rawQuery && this.activeSource === 'all');
            }
        }
    }

    renderSummary(rawQuery, tokens) {
        if (this.countEl) {
            const count = this.totalMatches.toLocaleString();
            const noun = tokens.length > 0 ? (this.totalMatches === 1 ? 'match' : 'matches') : this.totalMatches === 1 ? 'instrument' : 'instruments';
            const scope = this.activeSource === 'all' ? '' : ` · ${this.sourceLabel(this.activeSource)}`;
            this.countEl.textContent = `${count} ${noun}${scope}`;
        }

        this.clearEl?.classList.toggle('hidden', rawQuery.length === 0);
    }

    renderChips() {
        if (!this.chipsEl) {
            return;
        }

        this.chipsEl.textContent = '';
        const chips = [{ key: 'all', label: 'All', count: this.instruments.length }, ...this.sources];
        const fragment = document.createDocumentFragment();

        for (const source of chips) {
            const active = source.key === this.activeSource;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'chart-instrument-chip' + (active ? ' is-active' : '');
            button.dataset.instrumentSource = source.key;
            button.setAttribute('aria-pressed', active ? 'true' : 'false');

            if (source.key !== 'all') {
                const dot = document.createElement('span');
                dot.className = 'chart-instrument-chip__dot';
                dot.dataset.source = source.key;
                dot.setAttribute('aria-hidden', 'true');
                button.appendChild(dot);
            }

            const label = document.createElement('span');
            label.className = 'chart-instrument-chip__label';
            label.textContent = source.label;

            const count = document.createElement('span');
            count.className = 'chart-instrument-chip__count';
            count.textContent = source.count.toLocaleString();

            button.append(label, count);
            fragment.appendChild(button);
        }

        this.chipsEl.appendChild(fragment);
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

            const target = this.visible[this.activeIndex] || this.visible[0] || null;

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
        this.searchRowEl?.removeEventListener('click', this.onSearchRowClick);
        this.searchEl?.removeEventListener('input', this.onSearchInput);
        this.searchEl?.removeEventListener('keydown', this.onSearchKeydown);
        this.clearEl?.removeEventListener('click', this.onClearClick);
        this.chipsEl?.removeEventListener('click', this.onChipClick);
        this.moreEl?.removeEventListener('click', this.onMoreClick);
        this.resetEl?.removeEventListener('click', this.onResetClick);
        this.listEl?.removeEventListener('click', this.onListClick);
        this.listEl?.removeEventListener('mousemove', this.onListMousemove);
        window.removeEventListener('keydown', this.onGlobalKeydown);
        window.removeEventListener('popup-closed', this.onPopupClosed);

        if (this.isOpen) {
            this.popupStore()?.close?.(this.popupName);
        }

        this.isOpen = false;
    }
}
