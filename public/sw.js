/* Route Connect service worker.
 * Conservative MPA strategy: network-first navigations, cache-first hashed build assets.
 * Bump CACHE_VERSION to force an update after changing precached assets.
 */
const CACHE_VERSION = 'route-connect-v1';
const PRECACHE = [
  './offline.html',
  './manifest.webmanifest',
  './favicon.ico',
  './icons/icon-192.png',
  './icons/icon-512.png',
  './icons/icon-maskable-512.png',
  './icons/apple-touch-icon.png',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_VERSION).then((cache) =>
      cache.addAll(PRECACHE.map((url) => new URL(url, self.registration.scope).toString()))
    )
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((key) => key !== CACHE_VERSION).map((key) => caches.delete(key)))
    )
  );
  self.clients.claim();
});

function isSameOrigin(requestUrl) {
  return requestUrl.origin === self.location.origin;
}

function isBuildAsset(requestUrl) {
  // Vite emits content-hashed files under /build/ (including /build/assets/*).
  const scopePath = new URL(self.registration.scope).pathname;
  const buildPath = scopePath.replace(/\/?$/, '/') + 'build/';
  return requestUrl.pathname.startsWith(buildPath);
}

function isPrecachedAsset(requestUrl) {
  const scopePath = new URL(self.registration.scope).pathname.replace(/\/?$/, '/');
  const path = requestUrl.pathname;
  return (
    path === scopePath + 'offline.html' ||
    path === scopePath + 'manifest.webmanifest' ||
    path === scopePath + 'favicon.ico' ||
    path.startsWith(scopePath + 'icons/')
  );
}

async function networkFirst(request) {
  try {
    const response = await fetch(request);
    return response;
  } catch (error) {
    const cached = await caches.match(request);
    if (cached) return cached;
    if (request.mode === 'navigate') {
      const offline = await caches.match(new URL('./offline.html', self.registration.scope).toString());
      if (offline) return offline;
    }
    throw error;
  }
}

async function cacheFirst(request) {
  const cached = await caches.match(request);
  if (cached) return cached;
  const response = await fetch(request);
  if (response && response.ok) {
    const cache = await caches.open(CACHE_VERSION);
    cache.put(request, response.clone());
  }
  return response;
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  if (!isSameOrigin(url)) return;

  if (request.mode === 'navigate') {
    event.respondWith(networkFirst(request));
    return;
  }

  if (isBuildAsset(url) || isPrecachedAsset(url)) {
    event.respondWith(cacheFirst(request));
    return;
  }

  // Default: network passthrough for dynamic JSON/HTML fragments/etc.
});
