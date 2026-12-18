/*
 * Service worker — makes the admin installable and gives it a friendly offline
 * screen. It deliberately does NOT cache pages or API responses: every page
 * holds student, fee and salary data behind a login, so HTML always comes
 * fresh from the server (and never lingers on a shared phone or tablet).
 *
 * Only static files are cached: hashed build assets, vendor scripts, icons,
 * and web fonts. Bump VERSION to force every device to drop its old caches.
 */
const VERSION = 'v1';
const STATIC_CACHE = `static-${VERSION}`;
const OFFLINE_URL = '/offline.html';

const PRECACHE = [
    OFFLINE_URL,
    '/favicon.svg',
    '/pwa/icon-192.png',
    '/pwa/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((k) => k !== STATIC_CACHE).map((k) => caches.delete(k))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return; // never touch form posts / logout

    const url = new URL(request.url);

    // Page loads: always network. Offline → the static offline screen.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL))
        );
        return;
    }

    // Vite output is content-hashed, so a cached copy can never be stale.
    if (url.origin === location.origin && url.pathname.startsWith('/build/assets/')) {
        event.respondWith(cacheFirst(request));
        return;
    }

    // Vendor scripts, icons and fonts: serve the cached copy, refresh behind it.
    const isStatic =
        (url.origin === location.origin &&
            (url.pathname.startsWith('/assets/') ||
                url.pathname.startsWith('/pwa/') ||
                url.pathname === '/favicon.svg')) ||
        url.hostname === 'fonts.googleapis.com' ||
        url.hostname === 'fonts.gstatic.com';

    if (isStatic) {
        event.respondWith(staleWhileRevalidate(request));
    }
    // Everything else (JSON, uploads, signed documents…) goes straight to the network.
});

async function cacheFirst(request) {
    const cache = await caches.open(STATIC_CACHE);
    const hit = await cache.match(request);
    if (hit) return hit;
    const response = await fetch(request);
    if (response.ok) cache.put(request, response.clone());
    return response;
}

async function staleWhileRevalidate(request) {
    const cache = await caches.open(STATIC_CACHE);
    const hit = await cache.match(request);
    const refresh = fetch(request)
        .then((response) => {
            // Opaque (no-cors font/CSS) responses have ok=false but are still usable.
            if (response.ok || response.type === 'opaque') cache.put(request, response.clone());
            return response;
        })
        .catch(() => hit);
    return hit || refresh;
}
