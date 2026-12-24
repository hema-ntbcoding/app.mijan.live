import { ChartWorkspace } from './workspace';

let instances = [];

function pruneDetached() {
    instances = instances.filter((instance) => {
        if (!document.body.contains(instance.root)) {
            instance.destroy();
            return false;
        }

        return true;
    });
}

/**
 * Initialise every chart workspace that is not mounted yet (initial load + Livewire navigation).
 */
export function getChartWorkspace() {
    pruneDetached();

    return instances[0] || document.querySelector('[data-chart-workspace]')?.chartWorkspace || null;
}

if (typeof window !== 'undefined') {
    // Integration hook for Trader Bot / automation scripts (workspace exposes runAiAction).
    window.mijanChart = Object.freeze({ getWorkspace: getChartWorkspace });
}

export function initChartWorkspaces() {
    pruneDetached();

    document.querySelectorAll('[data-chart-workspace]:not([data-chart-ready])').forEach((root) => {
        root.dataset.chartReady = '1';

        try {
            const instance = new ChartWorkspace(root);
            // Debug / integration hook (same pattern as lightweight-charts widgets).
            root.chartWorkspace = instance;
            instances.push(instance);
        } catch (error) {
            console.error('[chart] failed to initialise workspace', error);
        }
    });
}
