// Hope Relief service worker. Makes the site installable and keeps it always current:
// pages and data always come from the server (never cached, so no private data is stored on the device);
// only the versioned build files (/build/, fonts, brand images) are kept so the shell loads fast.
// Other offline parts of the site keep their own caches, so only this worker's own old ones are removed.
const ASSETS = 'hc-assets-v1';
const OFFLINE = '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Hope Relief</title><body style="font-family:sans-serif;text-align:center;padding:3rem 1rem"><h2>لا يوجد اتصال بالإنترنت</h2><p>No internet connection. Reconnect and try again.</p><button onclick="location.reload()" style="padding:.7rem 1.4rem;font-size:1rem">إعادة المحاولة / Retry</button></body>';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k.startsWith('hc-assets-') && k !== ASSETS).map((k) => caches.delete(k)))).then(() => self.clients.claim())
));

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;
    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => new Response(OFFLINE, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
        return;
    }
    if (url.pathname.startsWith('/assets/')) {
        // Not versioned: ask the server first so a changed file is picked up, use the stored copy only offline.
        e.respondWith(fetch(req).then((res) => { if (res.ok) caches.open(ASSETS).then((c) => c.put(req, res.clone())); return res; }).catch(() => caches.match(req)));
        return;
    }
    if (url.pathname.startsWith('/build/')) {
        e.respondWith(caches.open(ASSETS).then(async (c) => {
            const hit = await c.match(req);
            if (hit) return hit;
            const res = await fetch(req);
            if (res.ok) c.put(req, res.clone());
            return res;
        }));
    }
});
