const CACHE_NAME = 'chatboot-v9';
const APP_SHELL = [
  './',
  './index.php',
  './login.php',
  './manifest.webmanifest',
  './assets/style.css',
  './assets/login.css',
  './assets/password-toggle.js',
  './assets/pwa.js',
  './assets/i18n.js',
  './assets/profile-photo.js',
  './img/new-logo-mayan.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(APP_SHELL))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(
      keys
        .filter((key) => key !== CACHE_NAME)
        .map((key) => caches.delete(key))
    )).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') {
    return;
  }

  const requestUrl = new URL(event.request.url);
  if (requestUrl.origin !== self.location.origin) {
    return;
  }

  if (event.request.mode === 'navigate' || requestUrl.pathname.endsWith('.php')) {
    event.respondWith(fetch(event.request));
    return;
  }

  const cachedRequest = requestUrl.search
    ? caches.match(event.request)
    : caches.match(event.request, { ignoreSearch: true });

  event.respondWith(
    cachedRequest.then((cachedResponse) => {
      if (cachedResponse) {
        return cachedResponse;
      }

      return fetch(event.request)
        .then((response) => {
          if (response && response.status === 200) {
            const responseClone = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(event.request, responseClone));
          }
          return response;
        })
        .catch(() => {
          const unversionedUrl = new URL(event.request.url);
          unversionedUrl.search = '';
          return caches.match(unversionedUrl.href).then((cachedAsset) => cachedAsset || caches.match('./index.php'));
        });
    })
  );
});
