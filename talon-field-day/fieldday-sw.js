/* TARA / TALON Field Day logger - offline shell cache.
   ONLY fieldday-log.php is cached as an offline shell. Every other .php
   (the API, the live scoreboard, admin, visitor) must always go to the
   network, or the board serves a stale cached score. */
const CACHE = 'fd-logger-v2';
const SHELL = 'fieldday-log.php';

self.addEventListener('install', e => { self.skipWaiting(); });
self.addEventListener('activate', e => {
  e.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k)));
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return;

  const isLogger = url.pathname.endsWith('fieldday-log.php');

  // Dynamic endpoints (API, scoreboard, admin, visitor): always network, never cache.
  if (url.pathname.endsWith('.php') && !isLogger) return;

  // The logger is the offline shell: network-first, cached copy as fallback.
  if (isLogger) {
    e.respondWith(
      fetch(req).then(r => { const cp = r.clone(); caches.open(CACHE).then(c => c.put(SHELL, cp)); return r; })
        .catch(() => caches.open(CACHE).then(c => c.match(SHELL)).then(resp => resp || new Response('Offline - reconnect once to load the logger.', { status: 503, headers: { 'Content-Type': 'text/plain' } })))
    );
    return;
  }

  // Static assets (icons, fonts, css, js): cache-first.
  if (/\.(png|jpe?g|svg|ico|webmanifest|css|js|woff2?)$/i.test(url.pathname)) {
    e.respondWith(
      caches.match(req).then(cached => cached || fetch(req).then(r => {
        if (r.ok) { const cp = r.clone(); caches.open(CACHE).then(c => c.put(req, cp)); }
        return r;
      }).catch(() => new Response('', { status: 504 })))
    );
    return;
  }
  // everything else: straight to network
});
