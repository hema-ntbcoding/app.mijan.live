/*
|--------------------------------------------------------------------------
| Mijan — PWA Service Worker
|--------------------------------------------------------------------------
| Strategy: Stale-While-Revalidate (assets) | Network-First (navigation)
|--------------------------------------------------------------------------
*/

const APP_VERSION = '1.0.124';
const CACHE_PREFIX = 'mijan-pwa-cache';
const STATIC_CACHE = `${CACHE_PREFIX}-v${APP_VERSION}`;
const OFFLINE_URL = '/pwa-offline.html';

const PRECACHE_ASSETS = [
    OFFLINE_URL,
    '/assets/pwa-icons/icon-192x192.png',
    '/assets/pwa-icons/icon-512x512.png',
    '/assets/pwa-icons/icon-maskable-512x512.png',
    '/assets/pwa-icons/apple-touch-icon.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE_ASSETS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((cacheNames) => Promise.all(
                cacheNames
                    .filter((name) => name.startsWith(CACHE_PREFIX) && name !== STATIC_CACHE)
                    .map((name) => caches.delete(name))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') return;

    // Livewire requests are dynamic — never intercept
    if (request.headers.get('X-Livewire') || request.headers.get('X-Livewire-Navigate')) return;

    const url = new URL(request.url);

    // Bypass manifest & backend APIs
    if (
        url.pathname.includes('manifest.webmanifest') ||
        url.pathname.includes('/livewire/') ||
        url.pathname.includes('/api/')
    ) {
        return;
    }

    // Static build assets — Stale-While-Revalidate
    if (
        url.pathname.startsWith('/build/') ||
        url.pathname.startsWith('/assets/') ||
        /\.(css|js|woff2?|ttf|png|jpe?g|svg|webp|ico)$/.test(url.pathname)
    ) {
        event.respondWith(
            caches.match(request).then((cachedResponse) => {
                const fetchPromise = fetch(request)
                    .then((networkResponse) => {
                        if (networkResponse && networkResponse.status === 200) {
                            const clone = networkResponse.clone();
                            caches.open(STATIC_CACHE).then((cache) => cache.put(request, clone));
                        }
                        return networkResponse;
                    })
                    .catch(() => cachedResponse);

                return cachedResponse || fetchPromise;
            })
        );
        return;
    }

    // Navigations — Network-First with offline page fallback
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
        return;
    }

    event.respondWith(
        fetch(request).catch(() => caches.match(request).then((cached) => cached || Response.error()))
    );
});

// Instant activation when user taps "Reload App" on the update pill
self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});
