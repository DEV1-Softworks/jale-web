// Jale's service worker.
//
// It keeps one thing for when there is no connection: the page that says so,
// with its stylesheet. Every other page is always fetched: a quote, a payment
// status or a receipt that is out of date is worse than no page, and what a
// signed-in worker sees must not stay on a phone after they sign out.
//
// It only answers GET requests of this origin. Forms and the polling of a
// payment status never pass through it.

// Change the version to make every phone fetch the offline page again.
const CACHE = 'jale-shell-v1';
const OFFLINE_URL = '/offline';
const STYLESHEET = /^\/build\/assets\/[\w.-]+\.css$/;

self.addEventListener('install', (event) => {
    event.waitUntil(storeOfflinePage().then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(removeOldCaches().then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => offlinePage()));

        return;
    }

    if (STYLESHEET.test(url.pathname)) {
        event.respondWith(caches.match(url.pathname, { ignoreVary: true }).then((stored) => stored ?? fetch(request)));
    }
});

/**
 * Stores the offline page and the stylesheets it links. The page is requested
 * without cookies, so the copy is the same for everybody.
 */
async function storeOfflinePage() {
    const response = await fetch(OFFLINE_URL, { credentials: 'omit', cache: 'reload' });

    if (!response.ok || response.redirected) {
        throw new Error(`The offline page answered ${response.status}.`);
    }

    const html = await response.clone().text();
    const linked = [...html.matchAll(/<link[^>]+href="([^"]+)"/g)]
        .map((match) => new URL(match[1], self.location.origin))
        .filter((url) => url.origin === self.location.origin && STYLESHEET.test(url.pathname))
        .map((url) => url.pathname);

    // The page links its stylesheet twice (once to preload it), and addAll()
    // refuses a list that repeats an address.
    const stylesheets = [...new Set(linked)];

    // The stylesheet goes first: if it fails, nothing is stored and the
    // browser tries the whole installation again later.
    const cache = await caches.open(CACHE);

    await cache.addAll(stylesheets);
    await cache.put(OFFLINE_URL, response);
}

async function removeOldCaches() {
    const names = await caches.keys();

    await Promise.all(names.filter((name) => name !== CACHE).map((name) => caches.delete(name)));
}

async function offlinePage() {
    return (await caches.match(OFFLINE_URL, { ignoreVary: true })) ?? Response.error();
}
