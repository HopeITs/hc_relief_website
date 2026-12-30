// Offline trial (O01 of the plan): keeps this folder's page on the device. Made-up data only. Its narrower scope wins over /sw.js here.
// Change VERSION when a file below changes.
const PREFIX = 'hr-offline-trial-';
const VERSION = PREFIX + '1';
const FILES = ['index.html', 'trial.css', 'trial.js', 'jsQR.js', 'manifest.webmanifest', 'card-1.svg', 'card-2.svg', 'card-3.svg',
    '/assets/fonts/SomarSans-Regular.woff2', '/assets/fonts/SomarSans-SemiBold.woff2', '/assets/icons/icon-192.png'];

self.addEventListener('install', (e) => e.waitUntil(
    caches.open(VERSION).then((c) => c.addAll(FILES.map((f) => new Request(f, { cache: 'reload' })))).then(() => self.skipWaiting())
));
self.addEventListener('activate', (e) => e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k.startsWith(PREFIX) && k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim())
));
self.addEventListener('fetch', (e) => {
    const url = new URL(e.request.url);
    if (e.request.method !== 'GET' || url.origin !== location.origin || url.pathname.endsWith('/ping.txt')) return;
    // The stored copy first: with a weak connection, waiting for the network is as bad as having none.
    const wanted = e.request.mode === 'navigate' ? 'index.html' : e.request;
    e.respondWith(caches.open(VERSION).then((c) => c.match(wanted, { ignoreSearch: true })).then((hit) => hit || fetch(e.request)));
});
