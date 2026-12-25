import './bootstrap';

import dayjs from 'dayjs';
import utc from 'dayjs/plugin/utc';
import timezone from 'dayjs/plugin/timezone';
import relativeTime from 'dayjs/plugin/relativeTime';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { registerPWAStore } from './pwa/pwa-engine.js';
import './components/date-picker';
import './components/pdf-exporter';
import { initChartWorkspaces } from './chart';
import { registerNavigationFeedback } from './navigation';

dayjs.extend(utc);
dayjs.extend(timezone);
dayjs.extend(relativeTime);

window.dayjs = dayjs;
window.Alpine = Alpine;
window.Livewire = Livewire;

registerPWAStore(Alpine);

// Global UI store for popups / drawers (registered before Alpine boots so lazily loaded markup always finds it).
Alpine.store('popup', {
    registry: {},
    loading: {},

    open(name) {
        this.registry = { ...this.registry, [name]: true };
        this.loading = { ...this.loading, [name]: false };
        document.body.style.overflow = 'hidden';
    },
    close(name) {
        this.registry = { ...this.registry, [name]: false };
        this.loading = { ...this.loading, [name]: false };
        const anyOpen = Object.values(this.registry).some((val) => val === true);
        if (!anyOpen) document.body.style.overflow = '';
        window.dispatchEvent(new CustomEvent('popup-closed', { detail: name }));
    },
    toggle(name) {
        const current = !!this.registry[name];
        this.registry = { ...this.registry, [name]: !current };
        const anyOpen = Object.values(this.registry).some((val) => val === true);
        document.body.style.overflow = anyOpen ? 'hidden' : '';
    },
    closeAll() {
        let closed = {};
        for (let k in this.registry) closed[k] = false;
        this.registry = closed;
        this.loading = {};
        document.body.style.overflow = '';
    },
    isOpen(name) {
        return !!this.registry[name];
    },
    setLoading(name, value) {
        this.loading = { ...this.loading, [name]: !!value };
    },
    isLoading(name) {
        return !!this.loading[name];
    },
    clearLoading() {
        this.loading = {};
    },
});

registerNavigationFeedback();

Livewire.start();

// Chart workspaces: initial page load + every Livewire (wire:navigate) transition
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initChartWorkspaces());
} else {
    initChartWorkspaces();
}
document.addEventListener('livewire:navigated', () => initChartWorkspaces());

// Safety net: never leave a popup stuck on its loading skeleton if a request fails.
try {
    Livewire.hook('request', ({ fail }) => {
        fail(() => window.Alpine?.store('popup')?.clearLoading?.());
    });
} catch (e) {
    // Hook unavailable in this Livewire build - non critical.
}
