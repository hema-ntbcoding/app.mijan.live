const NAVIGATE_SELECTOR = [
    'a[wire\\:navigate]',
    'a[wire\\:navigate\\.hover]',
    'a[wire\\:navigate\\.preserve-scroll]',
    'a[wire\\:navigate\\.preserve-scroll\\.hover]',
    'a[wire\\:navigate\\.hover\\.preserve-scroll]',
].join(', ');

let ui = null;
let lastNavigatingLink = null;

function routeMessageFor(url) {
    try {
        const path = new URL(url, window.location.href).pathname;

        if (/\/chart\/?$/.test(path)) {
            return 'Opening chart workspace…';
        }

        if (/\/dashboard\/?$/.test(path)) {
            return 'Opening dashboard…';
        }

        if (/\/traders\/?$/.test(path)) {
            return 'Opening traders…';
        }

        if (/\/ai-prompts\/?$/.test(path)) {
            return 'Opening AI prompts…';
        }

        if (/\/integrations\/ai\/?$/.test(path)) {
            return 'Opening AI settings…';
        }
    } catch {
        // Ignore malformed URLs and use the generic message.
    }

    return 'Loading page…';
}

function ensureUi() {
    if (ui && document.documentElement.contains(ui.progress) && document.documentElement.contains(ui.pill)) {
        return ui;
    }

    if (ui) {
        clearTimers(ui);
        ui = null;
    }

    const progress = document.createElement('div');
    progress.id = 'route-progress';
    progress.className = 'route-progress';
    progress.setAttribute('aria-hidden', 'true');
    progress.innerHTML = '<span class="route-progress-bar"></span>';

    const pill = document.createElement('div');
    pill.id = 'route-loading-pill';
    pill.className = 'route-loading-pill';
    pill.setAttribute('role', 'status');
    pill.setAttribute('aria-live', 'polite');
    pill.setAttribute('aria-atomic', 'true');

    const spinner = document.createElement('span');
    spinner.className = 'route-loading-spinner';
    spinner.setAttribute('aria-hidden', 'true');

    const label = document.createElement('span');
    label.textContent = 'Loading page…';

    pill.append(spinner, label);

    // Livewire's wire:navigate replaces <body>, so keep these outside it to survive the swap.
    document.documentElement.append(progress, pill);

    ui = {
        progress,
        bar: progress.querySelector('.route-progress-bar'),
        pill,
        label,
        active: false,
        timers: [],
        hideTimer: null,
        link: null,
    };

    return ui;
}

function clearTimers(state) {
    state.timers.forEach((timer) => clearTimeout(timer));
    state.timers = [];
    clearTimeout(state.hideTimer);
    state.hideTimer = null;
}

function resetPendingLink(link) {
    if (!link) {
        return;
    }

    link.classList.remove('route-link-pending', 'is-route-pending');
    link.removeAttribute('aria-busy');

    const textEl = link.querySelector('[data-route-pending-text]');
    if (textEl && link.dataset.routeDefaultLabel) {
        textEl.textContent = link.dataset.routeDefaultLabel;
    }
}

function clearAllPendingLinks() {
    document.querySelectorAll('.route-link-pending').forEach((link) => resetPendingLink(link));
    resetPendingLink(ui?.link);
}

function markPendingLink(link) {
    if (!link) {
        return;
    }

    link.classList.add('route-link-pending');

    if (!link.matches('[data-route-pending]')) {
        return;
    }

    link.classList.add('is-route-pending');
    link.setAttribute('aria-busy', 'true');

    const textEl = link.querySelector('[data-route-pending-text]');
    if (textEl) {
        if (!link.dataset.routeDefaultLabel) {
            link.dataset.routeDefaultLabel = textEl.textContent;
        }

        if (link.dataset.routePendingLabel) {
            textEl.textContent = link.dataset.routePendingLabel;
        }
    }
}

export function startRouteLoading(url, link = null) {
    const state = ensureUi();
    clearTimers(state);

    if (state.link && state.link !== link) {
        resetPendingLink(state.link);
    }

    state.link = link;
    state.label.textContent = routeMessageFor(url || link?.getAttribute('href') || window.location.href);
    state.progress.classList.remove('is-active');
    state.bar.style.width = '10%';
    void state.bar.offsetWidth;

    state.active = true;
    state.progress.classList.add('is-active');
    state.pill.classList.add('is-active');
    markPendingLink(link);

    window.requestAnimationFrame(() => {
        if (state.active) {
            state.bar.style.width = '44%';
        }
    });

    state.timers.push(setTimeout(() => {
        if (state.active) state.bar.style.width = '68%';
    }, 450));

    state.timers.push(setTimeout(() => {
        if (state.active) state.bar.style.width = '84%';
    }, 1300));

    state.timers.push(setTimeout(() => {
        if (state.active) state.bar.style.width = '92%';
    }, 2600));

    state.timers.push(setTimeout(() => {
        if (state.active) finishRouteLoading();
    }, 12000));
}

export function finishRouteLoading() {
    if (!ui || !ui.active) {
        return;
    }

    const state = ui;

    if (!document.documentElement.contains(state.progress) || !document.documentElement.contains(state.pill)) {
        state.active = false;
        clearTimers(state);
        clearAllPendingLinks();
        state.link = null;
        ui = null;
        return;
    }

    state.active = false;
    clearTimers(state);
    state.bar.style.width = '100%';
    state.pill.classList.remove('is-active');
    clearAllPendingLinks();
    state.link = null;

    state.hideTimer = setTimeout(() => {
        state.progress.classList.remove('is-active');

        state.timers.push(setTimeout(() => {
            if (!state.active) {
                state.bar.style.width = '0%';
            }
        }, 220));
    }, 140);
}

function captureLink(event) {
    if (!(event.target instanceof Element)) {
        return;
    }

    const link = event.target.closest(NAVIGATE_SELECTOR);
    if (link) {
        lastNavigatingLink = link;
    }
}

export function registerNavigationFeedback() {
    document.addEventListener('pointerdown', captureLink, true);
    document.addEventListener('click', captureLink, true);

    document.addEventListener('livewire:navigate', (event) => {
        const url = event.detail?.url || lastNavigatingLink?.getAttribute('href') || window.location.href;
        startRouteLoading(url, lastNavigatingLink);
    });

    document.addEventListener('livewire:navigating', () => {
        if (!ui?.active) {
            startRouteLoading(lastNavigatingLink?.getAttribute('href') || window.location.href, lastNavigatingLink);
        }
    });

    document.addEventListener('livewire:navigated', () => {
        finishRouteLoading();
        lastNavigatingLink = null;
    });

    window.addEventListener('pagehide', finishRouteLoading);
}
