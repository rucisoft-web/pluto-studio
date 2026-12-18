/* Pluto Player service worker: menyimpan Player di perangkat agar tetap berjalan tanpa internet. */
const CACHE = 'pluto-player-v1';
const CORE = ['/player', '/manifest.webmanifest', '/pluto-icon-192.png', '/pluto-icon-512.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(CORE)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return;
  const isPlayer = url.pathname === '/player' || url.pathname.startsWith('/build/') || CORE.includes(url.pathname);
  if (!isPlayer) return;
  // Jaringan dulu untuk halaman /player (agar pembaruan cepat masuk), cadangan dari cache bila luring.
  if (url.pathname === '/player') {
    e.respondWith(fetch(req).then((r) => { const c = r.clone(); caches.open(CACHE).then((x) => x.put(req, c)); return r; }).catch(() => caches.match(req)));
    return;
  }
  // Aset build ber-hash: cache dulu.
  e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((r) => { if (r.ok) { const c = r.clone(); caches.open(CACHE).then((x) => x.put(req, c)); } return r; })));
});
