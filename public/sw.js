/*
 * Service Worker von SingoldTakt: macht die Seite installierbar und offline lesbar.
 * Liegt bewusst außerhalb von Vite in public/, damit sein Scope die ganze Seite ist.
 *
 * - Seiten: erst Netz, offline die zuletzt geladene Fassung (sonst die Startseite; React routet per Pfad)
 * - /favicon.svg: erst Netz, offline aus dem Cache (sonst fehlt das Symbol im Tab)
 * - /build/*: Dateinamen tragen Hashes, also erst Cache
 * - /api/*: erst Netz, offline die letzten Daten (die Seite sagt dazu, dass es der zuletzt geladene Stand ist)
 * - alles andere (/api/internal/*, fremde Hosts, Bilder und Icons in public/) läuft am Service Worker vorbei
 */
const VERSION = 'v1';
const PAGES = `pages-${VERSION}`;
const ASSETS = `assets-${VERSION}`;
const DATA = `data-${VERSION}`;
const CURRENT = [PAGES, ASSETS, DATA];
const MAX_ASSETS = 80;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(PAGES)
      .then((cache) => cache.addAll(['/', '/favicon.svg']))
      .catch(() => undefined)
      .then(() => self.skipWaiting()),
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((key) => !CURRENT.includes(key)).map((key) => caches.delete(key))))
      .then(() => self.clients.claim()),
  );
});

async function networkFirst(request, cacheName, fallbackUrl) {
  const cache = await caches.open(cacheName);
  try {
    const response = await fetch(request);
    if (response.ok) {
      await cache.put(request, response.clone());
    }
    return response;
  } catch (error) {
    const cached = (await cache.match(request)) ?? (fallbackUrl ? await cache.match(fallbackUrl) : undefined);
    if (cached) {
      return cached;
    }
    throw error;
  }
}

async function trim(cache) {
  const keys = await cache.keys();
  await Promise.all(keys.slice(0, Math.max(0, keys.length - MAX_ASSETS)).map((key) => cache.delete(key)));
}

async function cacheFirst(request) {
  const cache = await caches.open(ASSETS);
  const cached = await cache.match(request);
  if (cached) {
    return cached;
  }
  const response = await fetch(request);
  if (response.ok) {
    await cache.put(request, response.clone());
    await trim(cache);
  }
  return response;
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') {
    return;
  }
  const url = new URL(request.url);
  if (url.origin !== self.location.origin || url.pathname.startsWith('/api/internal/')) {
    return;
  }

  if (request.mode === 'navigate') {
    event.respondWith(networkFirst(request, PAGES, '/'));
  } else if (url.pathname === '/favicon.svg') {
    event.respondWith(networkFirst(request, PAGES));
  } else if (url.pathname.startsWith('/build/')) {
    event.respondWith(cacheFirst(request));
  } else if (url.pathname.startsWith('/api/')) {
    event.respondWith(networkFirst(request, DATA));
  }
});
