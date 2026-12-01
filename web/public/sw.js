// Application installable. RÈGLE : aucune page n'est gardée sur l'appareil — elles contiennent des
// commandes et des coordonnées, et un téléphone est parfois partagé. Seuls les fichiers de style et
// de script (dont le nom change à chaque version) et la page « hors ligne » sont mis de côté.
const CACHE = 'gaby-1';
const HORS_LIGNE = '/hors-ligne.html';

self.addEventListener('install', (evenement) => {
    evenement.waitUntil(caches.open(CACHE).then((cache) => cache.addAll([HORS_LIGNE, '/images/marque/icone-192.png'])));
    self.skipWaiting();
});

self.addEventListener('activate', (evenement) => {
    evenement.waitUntil(
        caches.keys().then((noms) => Promise.all(noms.filter((nom) => nom !== CACHE).map((nom) => caches.delete(nom)))),
    );
    self.clients.claim();
});

self.addEventListener('fetch', (evenement) => {
    const requete = evenement.request;
    const adresse = new URL(requete.url);
    if (requete.method !== 'GET' || adresse.origin !== self.location.origin) return;

    if (adresse.pathname.startsWith('/build/assets/')) {
        evenement.respondWith(
            caches.match(requete).then(
                (garde) =>
                    garde ??
                    fetch(requete).then((reponse) => {
                        if (reponse.ok) {
                            const copie = reponse.clone();
                            caches.open(CACHE).then((cache) => cache.put(requete, copie));
                        }
                        return reponse;
                    }),
            ),
        );
    } else if (requete.mode === 'navigate') {
        evenement.respondWith(fetch(requete).catch(() => caches.match(HORS_LIGNE)));
    }
});
