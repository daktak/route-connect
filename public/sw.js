/* Route Connect service worker.
 * Conservative MPA strategy: network-first navigations, cache-first hashed build assets.
 * Bump CACHE_VERSION to force an update after changing precached assets.
 */
const CACHE_VERSION = 'route-connect-v5';
const SHARE_CACHE = 'route-connect-share-target';
const PRECACHE = [
  './offline.html',
  './manifest.webmanifest',
  './favicon.ico',
  './icons/icon-192.png',
  './icons/icon-512.png',
  './icons/icon-maskable-512.png',
  './icons/apple-touch-icon.png',
];

function scopePathname() {
  return new URL(self.registration.scope).pathname.replace(/\/?$/, '/');
}

function shareFileKey() {
  return new URL('./__share-target/shared-gpx', self.registration.scope).toString();
}

function isShareTargetAction(url) {
  return url.pathname === scopePathname() + 'share-target/routes';
}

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
      Promise.all(
        keys
          .filter((key) => key !== CACHE_VERSION && key !== SHARE_CACHE)
          .map((key) => caches.delete(key))
      )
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
    return await fetch(request);
  } catch (error) {
    if (request.mode === 'navigate') {
      // On mobile, a transient network error during wake/resume can throw
      // even when connectivity is available. Retry once before showing offline.
      try {
        return await fetch(request);
      } catch (_) {
        // fall through
      }

      // Some Android browsers reject navigate-mode Request objects in SW fetch().
      try {
        return await fetch(request.url, { credentials: 'include', cache: 'no-store' });
      } catch (_) {
        // fall through to offline fallback
      }

      const cached = await caches.match(request);
      if (cached) return cached;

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

async function handleShareTarget(request) {
  const redirectUrl = new URL('./routes/create?shared=gpx', self.registration.scope).toString();

  try {
    const formData = await request.formData();
    const files = formData.getAll('gpx_file').filter((value) => value && typeof value === 'object' && typeof value.size === 'number' && value.size > 0);
    const file = files.find((value) => typeof value.name === 'string' && value.name.toLowerCase().endsWith('.gpx')) || files[0];

    if (file) {
      const cache = await caches.open(SHARE_CACHE);
      const headers = new Headers({
        'Content-Type': file.type || 'application/octet-stream',
        'X-Share-Filename': encodeURIComponent(file.name || 'shared.gpx'),
      });
      await cache.put(shareFileKey(), new Response(file, { headers }));
    }
  } catch (_) {
    // Fall through to redirect; create page handles a missing shared file.
  }

  return Response.redirect(redirectUrl, 303);
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);

  if (request.method === 'POST') {
    if (isSameOrigin(url) && isShareTargetAction(url)) {
      event.respondWith(handleShareTarget(request));
    }
    return;
  }

  if (request.method !== 'GET') return;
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

function scopeUrl(path) {
  return new URL(path || './', self.registration.scope).toString();
}

function resolveTargetUrl(rawUrl) {
  if (!rawUrl) return scopeUrl('./');

  try {
    const url = new URL(rawUrl, self.registration.scope);
    if (url.origin !== self.location.origin) return scopeUrl('./');
    return url.toString();
  } catch {
    return scopeUrl('./');
  }
}

self.addEventListener('push', (event) => {
  let payload = {};
  if (event.data) {
    try {
      payload = event.data.json();
    } catch {
      payload = { title: 'Route Connect', body: event.data.text() };
    }
  }

  const title = payload.title || 'Route Connect';
  const options = {
    body: payload.body || '',
    icon: payload.icon || scopeUrl('./icons/icon-192.png'),
    badge: payload.badge || scopeUrl('./icons/favicon-32x32.png'),
    data: {
      ...(payload.data || {}),
      url: resolveTargetUrl(payload.data?.url || payload.url || './'),
    },
    tag: payload.tag,
    renotify: payload.renotify === true,
    requireInteraction: payload.requireInteraction === true,
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();

  const targetUrl = resolveTargetUrl(event.notification?.data?.url);

  event.waitUntil((async () => {
    const clientList = await clients.matchAll({ type: 'window', includeUncontrolled: true });

    for (const client of clientList) {
      if (client.url === targetUrl && 'focus' in client) {
        return client.focus();
      }
    }

    for (const client of clientList) {
      if ('focus' in client) {
        try {
          await client.navigate(targetUrl);
          return client.focus();
        } catch {
          // Fall back to opening a new window.
        }
      }
    }

    if (clients.openWindow) {
      return clients.openWindow(targetUrl);
    }
  })());
});

self.addEventListener('pushsubscriptionchange', (event) => {
  const subscribeOptions = event.oldSubscription ? {
    userVisibleOnly: true,
    applicationServerKey: event.oldSubscription.options.applicationServerKey,
  } : null;

  if (!subscribeOptions) return;

  event.waitUntil((async () => {
    try {
      const newSubscription = await self.registration.pushManager.subscribe(subscribeOptions);
      await fetch(scopeUrl('./push-subscriptions'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
        },
        body: JSON.stringify(newSubscription.toJSON()),
      });
    } catch {
      // Best-effort resubscribe; user can re-enable from profile.
    }
  })());
});
