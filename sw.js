const CACHE_VERSION = 'affiliatehub-v1.2.0';
const STATIC_ASSETS = [
  './offline.html',
  './assets/css/app.css?v=3',
  './assets/js/pwa.js?v=9',
  './assets/js/app.js',
  './assets/img/m1.png?v=3',
  './assets/icons/m1.png?v=3',
  './assets/icons/m1-192.png?v=3',
  './assets/icons/m1-512.png?v=3'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_VERSION)
      .then((cache) => cache.addAll(STATIC_ASSETS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key !== CACHE_VERSION)
          .map((key) => caches.delete(key))
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') {
    return;
  }

  const url = new URL(req.url);
  if (url.origin !== self.location.origin) {
    return;
  }

  // Always network-first for HTML/PHP navigation and API endpoints so Admin edits appear live immediately
  const isDynamic =
    req.mode === 'navigate' ||
    url.pathname.endsWith('.php') ||
    url.pathname.includes('/api/') ||
    url.pathname.endsWith('manifest.json');

  if (isDynamic) {
    event.respondWith(
      fetch(req, { cache: 'no-store' })
        .catch(() => {
          if (req.mode === 'navigate') {
            return caches.match('./offline.html');
          }
          return new Response(JSON.stringify({ ok: false, error: 'Offline' }), {
            status: 503,
            headers: { 'Content-Type': 'application/json' }
          });
        })
    );
    return;
  }

  // Stale-while-revalidate for static CSS/JS/images
  event.respondWith(
    caches.match(req).then((cached) => {
      const fetchPromise = fetch(req)
        .then((networkRes) => {
          if (networkRes && networkRes.status === 200) {
            const copy = networkRes.clone();
            caches.open(CACHE_VERSION).then((cache) => cache.put(req, copy));
          }
          return networkRes;
        })
        .catch(() => cached || Response.error());

      return cached || fetchPromise;
    })
  );
});
