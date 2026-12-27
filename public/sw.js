// Kleiner Service Worker: macht die App installierbar und zeigt ohne Netz
// einen Hinweis statt einer Browser-Fehlerseite. Erfassen ohne Netz folgt später.
const CACHE = 'workbuddy-v2';
const OFFLINE = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll([OFFLINE, '/icons/icon.svg'])));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)))),
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    // Nur Seitenaufrufe (GET). Formulare gehen unberührt an den Server: Reicht der
    // Service Worker eine Absendung mit Dateien weiter, verliert Safari auf dem iPhone die Dateien.
    if (event.request.mode !== 'navigate' || event.request.method !== 'GET') {
        return;
    }

    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE)));
});
