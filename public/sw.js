// Kleiner Service Worker ohne eigene Aufgabe: Er fängt keine Anfragen ab.
// Seitenaufrufe und Formulare gehen direkt an den Server. Ein Service Worker, der
// Seitenaufrufe selbst weiterreicht, kann auf dem iPhone hängen bleiben; dann öffnet
// die installierte App keine Links mehr, und Uploads verlieren ihre Dateien.
// Erfassen ohne Netz folgt später und braucht dann einen eigenen, geprüften Weg.
self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    // Reste älterer Fassungen (Hinweisseite ohne Netz) entfernen.
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});
