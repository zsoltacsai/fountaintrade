const VERSION = '__VERSION__';
const CACHE = 'pos-terminal-' + VERSION;
const SHELL = '/pos-terminal';
const PRECACHE = __PRECACHE__;
const PRECACHED = new Set(PRECACHE);
const MANIFEST = SHELL + '/manifest.webmanifest';
const FONT = /^\/build\/assets\/.+\.woff2$/;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key.startsWith('pos-terminal-') && key !== CACHE)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

async function shellResponse(request) {
    const cache = await caches.open(CACHE);

    try {
        const response = await fetch(request);

        if (response.ok) {
            await cache.put(SHELL, response.clone());
        }

        return response;
    } catch {
        const cached = await cache.match(SHELL);

        if (cached) {
            return cached;
        }

        throw new Error('offline');
    }
}

async function manifestResponse(request) {
    const cache = await caches.open(CACHE);

    try {
        const response = await fetch(request);

        if (response.ok) {
            await cache.put(request, response.clone());
        }

        return response;
    } catch {
        const cached = await cache.match(request);

        if (cached) {
            return cached;
        }

        throw new Error('offline');
    }
}

async function assetResponse(request) {
    const cache = await caches.open(CACHE);
    const cached = await cache.match(request);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok) {
        await cache.put(request, response.clone());
    }

    return response;
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate' && (url.pathname === SHELL || url.pathname === SHELL + '/' || url.pathname === SHELL + '/display' || url.pathname === SHELL + '/display/')) {
        event.respondWith(shellResponse(request));

        return;
    }

    if (url.pathname === MANIFEST) {
        event.respondWith(manifestResponse(request));

        return;
    }

    if (PRECACHED.has(url.pathname) || FONT.test(url.pathname)) {
        event.respondWith(assetResponse(request));
    }
});
