/**
 * Chart colour palettes for light / dark themes (kept in sync with the app's Tailwind palette).
 */
export function isDark() {
    return document.documentElement.classList.contains('dark');
}

export function palette(dark) {
    if (dark) {
        return {
            text: '#94a3b8',
            grid: 'rgba(148, 163, 184, 0.08)',
            border: 'rgba(148, 163, 184, 0.16)',
            crosshair: 'rgba(148, 163, 184, 0.45)',
            up: '#10b981',
            down: '#f43f5e',
            wickUp: '#10b981',
            wickDown: '#f43f5e',
            volumeUp: 'rgba(16, 185, 129, 0.32)',
            volumeDown: 'rgba(244, 63, 94, 0.32)',
            label: '#0f766e',
        };
    }

    return {
        text: '#64748b',
        grid: 'rgba(100, 116, 139, 0.10)',
        border: 'rgba(100, 116, 139, 0.18)',
        crosshair: 'rgba(100, 116, 139, 0.5)',
        up: '#10b981',
        down: '#ef4444',
        wickUp: '#10b981',
        wickDown: '#ef4444',
        volumeUp: 'rgba(16, 185, 129, 0.35)',
        volumeDown: 'rgba(239, 68, 68, 0.35)',
        label: '#0f766e',
    };
}
