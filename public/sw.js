const STATIC_CACHE = 'cmms-static-v4';
const OFFLINE_URL = '/offline.html';
const STATIC_PREFIXES = ['/build/', '/lib/', '/css/', '/js/', '/fonts/', '/icons/'];

self.addEventListener('install', event => {
    self.skipWaiting();
    event.waitUntil(caches.open(STATIC_CACHE).then(cache => cache.add(OFFLINE_URL)).catch(() => {}));
});

self.addEventListener('activate', event => event.waitUntil((async () => {
    const names = await caches.keys();
    await Promise.all(names.filter(name => name !== STATIC_CACHE).map(name => caches.delete(name)));
    await self.clients.claim();
})()));

self.addEventListener('push', event => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch { data = { body: event.data.text() }; }
    event.waitUntil(self.registration.showNotification(data.title || 'CMMS', {
        body: data.body || '',
        icon: '/icons/icon-192.png',
        badge: '/icons/badge-96.png',
        tag: data.tag || undefined,
        renotify: !!data.tag,
        dir: 'auto',
        vibrate: [200, 100, 200],
        data: { url: data.url || '/' }
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/', self.location.origin).href;
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = windows.find(client => client.url === url);
        if (open) return open.focus();
        if (windows.length && 'navigate' in windows[0]) {
            await windows[0].navigate(url);
            return windows[0].focus();
        }
        return self.clients.openWindow(url);
    })());
});

/* Addresses carry ?v=<file time>, so a changed file is fetched again and replaces its older copy. */
async function cacheFirst(request) {
    const cache = await caches.open(STATIC_CACHE);
    const hit = await cache.match(request);
    if (hit) return hit;
    const response = await fetch(request);
    if (response.ok) {
        const copy = response.clone();
        cache.delete(request, { ignoreSearch: true }).then(() => cache.put(request, copy));
    }
    return response;
}

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(async () => await caches.match(OFFLINE_URL) || Response.error()));
    } else if (STATIC_PREFIXES.some(prefix => url.pathname.startsWith(prefix))) {
        event.respondWith(cacheFirst(request));
    }
});
