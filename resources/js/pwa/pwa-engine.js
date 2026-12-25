/*
|--------------------------------------------------------------------------
| PWA Engine & Platform Controller
|--------------------------------------------------------------------------
| Lifecycle manager: device targeting, install prompt flow (Android/Desktop +
| iOS Safari guide), theme-color sync, service worker updates & offline shell.
|--------------------------------------------------------------------------
*/

export const PWA_PLATFORM_CONFIG = {
    platforms: {
        android: true,
        ios: true,
        windows: true,
        macos: true,
        linux: true,
    },
    rules: {
        minPromptDelay: 1500,
        dismissCooldownDays: 1,
    },
};

export const DeviceDetector = {
    getUserAgent: () => navigator.userAgent || navigator.vendor || window.opera || '',

    isStandalone: () => {
        return window.matchMedia('(display-mode: standalone)').matches ||
            window.navigator.standalone === true ||
            document.referrer.includes('android-app://');
    },

    isAndroid() {
        return /android/i.test(this.getUserAgent());
    },

    isIOS() {
        const ua = this.getUserAgent();
        return (/iPad|iPhone|iPod/.test(ua) && !window.MSStream) ||
            (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    },

    isWindows() {
        return /windows|win32|win64/i.test(this.getUserAgent());
    },

    isMacOS() {
        return /macintosh|mac os x/i.test(this.getUserAgent()) && !this.isIOS();
    },

    isLinux() {
        return /linux/i.test(this.getUserAgent()) && !this.isAndroid();
    },

    getCurrentPlatform() {
        if (this.isAndroid()) return 'android';
        if (this.isIOS()) return 'ios';
        if (this.isWindows()) return 'windows';
        if (this.isMacOS()) return 'macos';
        if (this.isLinux()) return 'linux';
        return 'desktop';
    },

    isPlatformAllowed() {
        const platform = this.getCurrentPlatform();
        return PWA_PLATFORM_CONFIG.platforms[platform] ?? true;
    },
};

// Capture install prompt as early as possible (before Alpine/Livewire boot)
let globalDeferredPrompt = null;

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    globalDeferredPrompt = event;

    if (window.Alpine && window.Alpine.store('pwa')) {
        window.Alpine.store('pwa').setPrompt(event);
    }
});

function syncThemeColorWithDOM() {
    const isDark = document.documentElement.classList.contains('dark');
    const targetColor = isDark ? '#060911' : '#ffffff';

    document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => {
        meta.setAttribute('content', targetColor);
    });
}

const themeObserver = new MutationObserver(() => syncThemeColorWithDOM());
themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
syncThemeColorWithDOM();
document.addEventListener('livewire:navigated', syncThemeColorWithDOM);

export function registerPWAStore(AlpineInstance) {
    const alpine = AlpineInstance || window.Alpine;
    if (!alpine || alpine.store('pwa')) return;

    alpine.store('pwa', {
        deferredPrompt: globalDeferredPrompt,
        showInstallPrompt: false,
        promptTimer: null,
        showIOSGuide: false,
        updateAvailable: false,
        swRegistration: null,
        isInstalled: DeviceDetector.isStandalone(),
        isIOS: DeviceDetector.isIOS(),
        platform: DeviceDetector.getCurrentPlatform(),

        init() {
            if (this.isInstalled || !DeviceDetector.isPlatformAllowed()) return;

            if (globalDeferredPrompt) {
                this.setPrompt(globalDeferredPrompt);
            }

            // iOS Safari has no beforeinstallprompt — show manual Add to Home Screen steps
            if (this.isIOS && !this.isInstalled) {
                setTimeout(() => {
                    if (!this.isInstalled && this.canAutoPrompt() && !this.showIOSGuide && !this.showInstallPrompt) {
                        this.showIOSGuide = true;
                    }
                }, PWA_PLATFORM_CONFIG.rules.minPromptDelay);
            }

            window.addEventListener('appinstalled', () => {
                this.clearPromptTimer();
                this.isInstalled = true;
                this.showIOSGuide = false;
                this.showInstallPrompt = false;
                this.deferredPrompt = null;
            });
        },

        clearPromptTimer() {
            if (this.promptTimer) {
                clearTimeout(this.promptTimer);
                this.promptTimer = null;
            }
        },

        scheduleInstallPrompt(delay = PWA_PLATFORM_CONFIG.rules.minPromptDelay) {
            if (this.isInstalled || this.isIOS || !this.deferredPrompt || !DeviceDetector.isPlatformAllowed()) return;

            this.clearPromptTimer();
            this.promptTimer = setTimeout(() => {
                this.promptTimer = null;

                if (this.isInstalled || this.showInstallPrompt || !this.deferredPrompt) return;
                if (!this.canAutoPrompt()) return;

                this.showInstallPrompt = true;
            }, Math.max(0, Number(delay) || 0));
        },

        canAutoPrompt() {
            if (!DeviceDetector.isPlatformAllowed()) return false;

            try {
                const lastDismissed = Number(localStorage.getItem('pwa_prompt_dismissed'));

                if (!Number.isFinite(lastDismissed) || lastDismissed <= 0) return true;

                const days = (Date.now() - lastDismissed) / (1000 * 60 * 60 * 24);
                return days >= PWA_PLATFORM_CONFIG.rules.dismissCooldownDays;
            } catch (e) {
                return true;
            }
        },

        hasPrompt() {
            return !!this.deferredPrompt;
        },

        setPrompt(promptEvent) {
            this.deferredPrompt = promptEvent;
            this.scheduleInstallPrompt();
        },

        // Triggered from header button / profile menu.
        // Chromium & desktop: opens the browser's native install dialog directly (same as address-bar icon).
        // iOS Safari: opens the Add to Home Screen guide card.
        openInstall() {
            if (this.isInstalled) return;

            if (this.deferredPrompt) {
                this.showInstallPrompt = false;
                this.clearPromptTimer();
                this.triggerInstall();
            } else if (this.isIOS) {
                this.showIOSGuide = true;
            }
        },

        async triggerInstall() {
            this.showInstallPrompt = false;

            if (!this.deferredPrompt) {
                if (this.isIOS) this.showIOSGuide = true;
                return;
            }

            const promptEvent = this.deferredPrompt;
            this.deferredPrompt = null;
            this.clearPromptTimer();

            try {
                promptEvent.prompt();
                const choice = await promptEvent.userChoice;

                if (choice?.outcome === 'accepted') {
                    this.isInstalled = true;
                } else {
                    try {
                        localStorage.setItem('pwa_prompt_dismissed', Date.now().toString());
                    } catch (e) {}
                }
            } catch (e) {
                // Browser refused the native prompt — keep the UI clean, next event will retry.
            }
        },

        dismissPrompt() {
            this.showIOSGuide = false;
            this.showInstallPrompt = false;
            this.clearPromptTimer();
            try {
                localStorage.setItem('pwa_prompt_dismissed', Date.now().toString());
            } catch (e) {}
        },

        applyUpdate() {
            if (this.swRegistration && this.swRegistration.waiting) {
                this.swRegistration.waiting.postMessage({ type: 'SKIP_WAITING' });
                navigator.serviceWorker.addEventListener('controllerchange', () => {
                    window.location.reload();
                });
            } else {
                window.location.reload();
            }
        },
    });
}

if (
    'serviceWorker' in navigator &&
    (window.location.protocol === 'https:' ||
        window.location.hostname === 'localhost' ||
        window.location.hostname === '127.0.0.1')
) {
    window.addEventListener('load', async () => {
        try {
            const reg = await navigator.serviceWorker.register('/pwa-sw.js', { scope: '/' });

            const store = window.Alpine?.store('pwa');
            if (store) store.swRegistration = reg;

            if (reg.waiting && navigator.serviceWorker.controller && store) {
                store.updateAvailable = true;
            }

            reg.addEventListener('updatefound', () => {
                const newWorker = reg.installing;
                if (!newWorker) return;

                newWorker.addEventListener('statechange', () => {
                    if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                        const pwa = window.Alpine?.store('pwa');
                        if (pwa) pwa.updateAvailable = true;
                    }
                });
            });

            const refreshWorker = () => reg.update().catch(() => {});
            window.addEventListener('focus', refreshWorker);
            document.addEventListener('livewire:navigated', refreshWorker);
            setInterval(refreshWorker, 60000);
        } catch (e) {
            console.warn('[PWA] Service Worker registration failed:', e);
        }
    });
}
