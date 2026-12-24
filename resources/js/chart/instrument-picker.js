/**
 * Chart instrument picker (live symbols + custom datasets).
 *
 * The toolbar shows only the selected symbol + a search icon; clicking it opens the shared
 * `<x-popup>` drawer (`chart-instrument-picker`) — right-side drawer on desktop, draggable
 * bottom sheet on mobile. Inside: live search, grouped results and keyboard navigation.
 */
export class InstrumentPicker {
    constructor({ root, instruments, allowedTypes = null, onSelect, searchUrl = null }) {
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
        this.typesEl = this.popupEl?.querySelector('[data-chart-instrument-types]');
        this.metaRowEl = this.popupEl?.querySelector('[data-chart-instrument-meta-row]');
        this.sourcesRowEl = this.popupEl?.querySelector('[data-chart-instrument-sources-row]');
        this.typesRowEl = this.popupEl?.querySelector('[data-chart-instrument-types-row]');
        this.listEl = this.popupEl?.querySelector('[data-chart-instrument-list]');
        this.loadingEl = this.popupEl?.querySelector('[data-chart-instrument-loading]');
        this.moreEl = this.popupEl?.querySelector('[data-chart-instrument-more]');
        this.emptyEl = this.popupEl?.querySelector('[data-chart-instrument-empty]');
        this.emptyTitleEl = this.popupEl?.querySelector('[data-chart-instrument-empty-title]');
        this.emptyTextEl = this.popupEl?.querySelector('[data-chart-instrument-empty-text]');
        this.resetEl = this.popupEl?.querySelector('[data-chart-instrument-reset]');

        this.instruments = instruments || [];
        this.allowedTypes = Array.isArray(allowedTypes) ? allowedTypes.map(String) : null;
        this.searchUrl = searchUrl;
        this.onSelect = onSelect;
        this.isOpen = false;
        this.popupName = 'chart-instrument-picker';
        this.selectedKey = null;
        this.activeIndex = -1;
        this.activeSource = 'all';
        this.activeType = 'all';
        this.visible = [];
        this.results = [];
        this.facets = [];
        this.types = [];
        this.totalMatches = 0;
        this.nextOffset = 0;
        this.hasMore = false;
        this.loading = false;
        this.searchError = null;
        this.searchSeq = 0;
        this.searchAbort = null;
        this.searchTimer = null;
        this.searchDelay = 140;
        this.pageSize = 60;
        this.recent = this.loadRecent();

        if (this.kbdEl) {
            const isMac = /Mac|iPhone|iPad/.test(window.navigator?.platform || '');
            this.kbdEl.textContent = isMac ? '⌘K' : 'Ctrl K';
        }

        this.onTriggerClick = () => this.toggle();
        this.onTriggerKeydown = (event) => this.handleTriggerKeyDown(event);
        this.onSearchInput = () => {
            const query = (this.searchEl?.value || '').trim();
            this.clearEl?.classList.toggle('hidden', query.length === 0);
            this.scheduleSearch();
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

            if (source === 'custom') {
                this.activeType = 'all';
            }

            this.activeIndex = -1;
            this.runSearch({ reset: true });
            this.searchEl?.focus({ preventScroll: true });
        };
        this.onTypeClick = (event) => {
            const chip = event.target.closest('[data-instrument-type]');

            if (!chip) {
                return;
            }

            const type = chip.dataset.instrumentType || 'all';

            if (type === this.activeType) {
                return;
            }

            this.activeType = type;
            this.activeIndex = -1;
            this.runSearch({ reset: true });
            this.searchEl?.focus({ preventScroll: true });
        };
        this.onMoreClick = () => {
            if (this.loading || !this.hasMore) {
                return;
            }

            this.runSearch({ append: true });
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
        this.typesEl?.addEventListener('click', this.onTypeClick);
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

            if (!Array.isArray(parsed)) {
                return [];
            }

            const allowedKeys = new Set(this.instruments.map((item) => item.key));
            const allowedTypes = new Set(
                this.allowedTypes ?? this.instruments.map((item) => item.market_type).filter((type) => Boolean(type)),
            );

            return parsed
                .filter((item) => item && typeof item === 'object' && item.key && item.code)
                .map((item) => ({
                    key: String(item.key),
                    type: item.type === 'dataset' ? 'dataset' : 'symbol',
                    code: String(item.code),
                    name: String(item.name || ''),
                    market_type: item.market_type ? String(item.market_type) : null,
                    source: String(item.source || (item.type === 'dataset' ? 'custom' : 'other')),
                    source_name: String(item.source_name || ''),
                    digits: Number(item.digits) || 2,
                }))
                .filter(
                    (item) =>
                        allowedKeys.has(item.key) ||
                        (item.market_type !== null && allowedTypes.has(item.market_type)),
                )
                .slice(0, 6);
        } catch {
            return [];
        }
    }

    rememberRecent(inst) {
        if (!inst?.key || !inst?.code) {
            return;
        }

        const entry = {
            key: String(inst.key),
            type: inst.type === 'dataset' ? 'dataset' : 'symbol',
            code: String(inst.code),
            name: String(inst.name || ''),
            market_type: inst.market_type ? String(inst.market_type) : null,
            source: String(inst.source || (inst.type === 'dataset' ? 'custom' : 'other')),
            source_name: String(inst.source_name || ''),
            digits: Number(inst.digits) || 2,
        };

        this.recent = [entry, ...this.recent.filter((item) => item.key !== entry.key)].slice(0, 6);

        try {
            window.localStorage.setItem('mijan:chart:recent-instruments', JSON.stringify(this.recent));
        } catch {
            // Recent history is a convenience; private mode/storage limits must never break switching.
        }
    }

    findInstrument(key) {
        if (!key) {
            return null;
        }

        return (
            this.instruments.find((item) => item.key === key) ||
            this.results.find((item) => item.key === key) ||
            this.recent.find((item) => item.key === key) ||
            this.visible.find((item) => item.key === key) ||
            null
        );
    }

    sourceLabel(key) {
        return this.facets.find((source) => source.key === key)?.label || key;
    }

    typeLabel(key) {
        return this.types.find((type) => type.key === key)?.label || key;
    }

    scheduleSearch() {
        clearTimeout(this.searchTimer);
        this.searchTimer = window.setTimeout(() => {
            this.searchTimer = null;
            this.runSearch({ reset: true });
        }, this.searchDelay);
    }

    async runSearch({ reset = false, append = false } = {}) {
        if (append && (this.loading || !this.hasMore)) {
            return;
        }

        clearTimeout(this.searchTimer);
        this.searchTimer = null;

        if (!this.searchUrl) {
            this.loading = false;
            this.searchError = 'Search endpoint is not configured.';
            this.render();

            return;
        }

        if (!append) {
            this.searchAbort?.abort();
            this.results = [];
            this.facets = [];
            this.types = [];
            this.activeIndex = -1;
            this.hasMore = false;
            this.nextOffset = 0;
            this.totalMatches = 0;
        }

        const seq = ++this.searchSeq;
        this.loading = true;
        this.searchError = null;
        this.searchAbort = new AbortController();
        this.render();

        const query = (this.searchEl?.value || '').trim();
        const params = new URLSearchParams({
            q: query,
            limit: String(this.pageSize),
            offset: String(append ? this.nextOffset : 0),
        });

        if (this.activeSource !== 'all') {
            params.set('source', this.activeSource);
        }

        if (this.activeType !== 'all') {
            params.set('type', this.activeType);
        }

        try {
            const response = await fetch(`${this.searchUrl}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: this.searchAbort.signal,
            });

            let payload = null;

            try {
                payload = await response.json();
            } catch {
                payload = null;
            }

            if (!response.ok) {
                throw new Error(payload?.message || `Search failed (${response.status})`);
            }

            if (seq !== this.searchSeq) {
                return;
            }

            const items = Array.isArray(payload?.items) ? payload.items : [];
            this.facets = Array.isArray(payload?.facets) ? payload.facets : this.facets;
            this.types = Array.isArray(payload?.types) ? payload.types : this.types;
            this.totalMatches = Number(payload?.total) || 0;
            this.hasMore = Boolean(payload?.has_more);
            this.nextOffset = Number(payload?.next_offset ?? this.nextOffset + items.length);

            if (append) {
                const seen = new Set(this.results.map((item) => item.key));
                this.results = [...this.results, ...items.filter((item) => !seen.has(item.key))];
            } else {
                this.results = items;
            }

            this.loading = false;
            this.render();
        } catch (error) {
            if (error?.name === 'AbortError' || seq !== this.searchSeq) {
                return;
            }

            this.loading = false;
            this.searchError = error?.message || 'Search failed. Please try again.';
            this.render();
        }
    }

    clearSearch(focus = false) {
        if (this.searchEl) {
            this.searchEl.value = '';
        }

        this.activeSource = 'all';
        this.activeType = 'all';
        this.activeIndex = -1;
        this.clearEl?.classList.add('hidden');
        this.runSearch({ reset: true });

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
        const known = this.findInstrument(key);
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
        this.activeType = 'all';
        this.activeIndex = -1;
        this.results = [];
        this.facets = [];
        this.types = [];
        this.totalMatches = 0;
        this.hasMore = false;
        this.nextOffset = 0;
        this.searchError = null;
        this.loading = true;
        this.clearEl?.classList.add('hidden');
        this.render();
        this.runSearch({ reset: true });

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
        this.searchSeq++;
        this.searchAbort?.abort();
        this.searchAbort = null;
        this.loading = false;
        clearTimeout(this.searchTimer);
        this.searchTimer = null;
        this.triggerEl?.setAttribute('aria-expanded', 'false');
        this.triggerEl?.classList.remove('is-open');

        if (document.activeElement === this.searchEl) {
            this.searchEl.blur();
        }
    }

    select(key) {
        const inst = this.findInstrument(key);

        if (!inst) {
            return;
        }

        const unchanged = this.selectedKey === key;

        this.rememberRecent(inst);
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
        const showFullLoading = this.loading && this.results.length === 0;

        this.metaRowEl?.classList.toggle('hidden', showFullLoading);
        this.sourcesRowEl?.classList.toggle('hidden', showFullLoading);

        if (showFullLoading) {
            this.popupEl?.setAttribute('data-instrument-loading', 'true');
            this.loadingEl?.classList.remove('hidden');
            this.loadingEl?.setAttribute('aria-hidden', 'false');
            this.typesRowEl?.classList.add('hidden');
            if (this.chipsEl) {
                this.chipsEl.textContent = '';
            }
            if (this.typesEl) {
                this.typesEl.textContent = '';
            }
            this.listEl.textContent = '';
            this.listEl.classList.add('hidden');
            this.visible = [];
            this.activeIndex = -1;
            this.moreEl?.classList.add('hidden');
            this.emptyEl?.classList.add('hidden');

            return;
        }

        this.popupEl?.removeAttribute('data-instrument-loading');
        this.loadingEl?.classList.add('hidden');
        this.loadingEl?.setAttribute('aria-hidden', 'true');
        this.listEl.classList.remove('hidden');
        this.renderChips();
        this.renderTypes();

        const recentItems =
            tokens.length === 0
                ? this.recent
                      .filter(
                          (item) =>
                              (this.activeSource === 'all' || (item.source || 'other') === this.activeSource) &&
                              (this.activeType === 'all' || item.market_type === this.activeType),
                      )
                      .slice(0, 6)
                : [];
        const recentKeys = new Set(recentItems.map((item) => item.key));
        const remoteItems = this.results.filter((item) => !recentKeys.has(item.key));
        this.visible = [...recentItems, ...remoteItems];

        if (this.activeIndex >= this.visible.length) {
            this.activeIndex = this.visible.length ? this.visible.length - 1 : -1;
        }

        this.renderSummary(rawQuery, tokens);
        this.listEl.textContent = '';

        const groups = [];

        if (recentItems.length > 0) {
            groups.push({ label: 'Recent', items: recentItems });
        }

        if (remoteItems.length > 0) {
            let label = 'All instruments';

            if (tokens.length > 0) {
                label = 'Best matches';
            } else if (this.activeSource !== 'all') {
                label = `${this.sourceLabel(this.activeSource)} instruments`;
            }

            groups.push({ label, items: remoteItems });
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

        const remaining = Math.max(0, this.totalMatches - this.results.length);

        if (this.moreEl) {
            const showMore = !this.loading && this.hasMore && remaining > 0;
            this.moreEl.classList.toggle('hidden', !showMore);

            if (showMore) {
                const nextCount = Math.min(this.pageSize, remaining);
                this.moreEl.textContent = `Show ${nextCount} more · ${remaining.toLocaleString()} remaining`;
            }
        }

        const showEmpty = !this.loading && this.visible.length === 0;

        if (this.emptyEl) {
            this.emptyEl.classList.toggle('hidden', !showEmpty);

            if (showEmpty) {
                if (this.emptyTitleEl) {
                    this.emptyTitleEl.textContent = this.searchError
                        ? 'Search unavailable'
                        : rawQuery
                          ? `No matches for “${rawQuery}”`
                          : 'No instruments available';
                }

                if (this.emptyTextEl) {
                    this.emptyTextEl.textContent = this.searchError
                        ? this.searchError
                        : rawQuery
                          ? 'Try a shorter ticker, company name, or switch the provider filter.'
                          : 'Sync a market provider or import a dataset to start searching.';
                }

                this.resetEl?.classList.toggle('hidden', !rawQuery && this.activeSource === 'all');
            }
        }
    }

    renderSummary(rawQuery, tokens) {
        if (this.countEl) {
            if (this.loading && this.results.length === 0) {
                this.countEl.textContent = 'Searching markets…';
            } else if (this.loading) {
                this.countEl.textContent = 'Loading more…';
            } else if (this.searchError) {
                this.countEl.textContent = 'Search unavailable';
            } else {
                const count = this.totalMatches.toLocaleString();
                const noun =
                    tokens.length > 0
                        ? this.totalMatches === 1
                            ? 'match'
                            : 'matches'
                        : this.totalMatches === 1
                          ? 'instrument'
                          : 'instruments';
                const sourceScope = this.activeSource === 'all' ? '' : ` · ${this.sourceLabel(this.activeSource)}`;
                const typeScope = this.activeType === 'all' ? '' : ` · ${this.typeLabel(this.activeType)}`;
                this.countEl.textContent = `${count} ${noun}${sourceScope}${typeScope}`;
            }
        }

        this.clearEl?.classList.toggle('hidden', rawQuery.length === 0);
    }

    renderChips() {
        if (!this.chipsEl) {
            return;
        }

        this.chipsEl.textContent = '';
        this.sourcesRowEl?.classList.toggle('hidden', this.facets.length === 0);

        if (this.facets.length === 0) {
            return;
        }

        const total = this.facets.reduce((sum, facet) => sum + (Number(facet.count) || 0), 0);
        const visibleFacets = this.facets.filter(
            (facet) => (Number(facet.count) || 0) > 0 || facet.key === this.activeSource,
        );
        const chips = [{ key: 'all', label: 'All', count: total }, ...visibleFacets];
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
            count.textContent = (Number(source.count) || 0).toLocaleString();

            button.append(label, count);
            fragment.appendChild(button);
        }

        this.chipsEl.appendChild(fragment);
    }

    renderTypes() {
        if (!this.typesEl) {
            return;
        }

        this.typesEl.textContent = '';
        this.typesRowEl?.classList.toggle('hidden', this.types.length === 0);

        if (this.types.length === 0) {
            return;
        }

        const total = this.types.reduce((sum, type) => sum + (Number(type.count) || 0), 0);
        const chips = [{ key: 'all', label: 'All', count: total }, ...this.types];
        const fragment = document.createDocumentFragment();

        for (const type of chips) {
            const active = type.key === this.activeType;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'chart-instrument-chip chart-instrument-chip--type' + (active ? ' is-active' : '');
            button.dataset.instrumentType = type.key;
            button.setAttribute('aria-pressed', active ? 'true' : 'false');

            const label = document.createElement('span');
            label.className = 'chart-instrument-chip__label';
            label.textContent = type.label;

            const count = document.createElement('span');
            count.className = 'chart-instrument-chip__count';
            count.textContent = (Number(type.count) || 0).toLocaleString();

            button.append(label, count);
            fragment.appendChild(button);
        }

        this.typesEl.appendChild(fragment);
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
        clearTimeout(this.searchTimer);
        this.searchTimer = null;
        this.searchAbort?.abort();
        this.searchAbort = null;
        this.triggerEl?.removeEventListener('click', this.onTriggerClick);
        this.triggerEl?.removeEventListener('keydown', this.onTriggerKeydown);
        this.searchRowEl?.removeEventListener('click', this.onSearchRowClick);
        this.searchEl?.removeEventListener('input', this.onSearchInput);
        this.searchEl?.removeEventListener('keydown', this.onSearchKeydown);
        this.clearEl?.removeEventListener('click', this.onClearClick);
        this.chipsEl?.removeEventListener('click', this.onChipClick);
        this.typesEl?.removeEventListener('click', this.onTypeClick);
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
