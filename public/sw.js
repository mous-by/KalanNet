/*
 * Service worker de KalanNet (web).
 *
 *  - Pages : toujours demandées au réseau, jamais gardées en cache (elles contiennent des données d'élèves, de
 *    paiements… qui ne doivent pas rester sur un ordinateur partagé). Sans réseau : page « Hors connexion ».
 *  - Fichiers techniques (styles, scripts, images, polices) : réseau d'abord, copie en cache en secours.
 *
 * Changer CACHE_NAME vide les anciens caches (la version 1 gardait aussi les pages : elle est supprimée ; la version 2
 * pouvait resservir d'anciens scripts gardés par le navigateur ; la version 3 gardait une copie par numéro de version
 * « ?v=… » — une par page ouverte pour la feuille des thèmes — et grossissait sans fin sur les téléphones).
 *
 *  - Une seule copie par fichier : la clé du cache est l'adresse sans « ?v=… ». Le réseau passe toujours d'abord, donc
 *    une mise à jour du site arrive tout de suite ; la copie ne sert que hors connexion.
 */
const CACHE_NAME = 'kalannet-v4';
const OFFLINE_URL = '/offline.html';

const STATIC_ASSETS = [
    OFFLINE_URL,
    '/manifest.json',
    '/assets/css/bootstrap.min.css',
    '/assets/css/style.css',
    '/assets/css/icons.css',
    '/assets/js/bootstrap.bundle.min.js',
    '/assets/js/jquery.min.js',
];

const STATIC_PATH = /^\/(assets|css|js|fonts|build|vendor)\/|\.(css|js|png|jpe?g|webp|svg|gif|ico|woff2?|ttf)$/i;

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            // La page hors connexion est indispensable ; le reste est facultatif.
            return cache.add(OFFLINE_URL).then(function () {
                return Promise.all(STATIC_ASSETS.slice(1).map(function (url) {
                    return cache.add(url).catch(function () {});
                }));
            });
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(
                keys.filter(function (key) { return key !== CACHE_NAME; })
                    .map(function (key) { return caches.delete(key); })
            );
        })
    );
    self.clients.claim();
});

self.addEventListener('fetch', function (event) {
    const request = event.request;
    if (request.method !== 'GET' || !request.url.startsWith(self.location.origin)) return;

    // Navigation (ouverture d'une page) : réseau seulement, page « Hors connexion » en cas d'échec.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(function () {
                return caches.match(OFFLINE_URL);
            })
        );
        return;
    }

    const path = new URL(request.url).pathname;
    if (!STATIC_PATH.test(path)) return; // Données (AJAX, téléchargements…) : jamais en cache.

    // « no-cache » : toujours vérifier auprès du serveur (304 si inchangé), jamais resservir une vieille copie du
    // navigateur après une mise à jour.
    const cle = self.location.origin + path; // sans « ?v=… » : une seule copie par fichier
    event.respondWith(
        fetch(request, { cache: 'no-cache' })
            .then(function (response) {
                if (response && response.status === 200 && response.type === 'basic') {
                    const clone = response.clone();
                    caches.open(CACHE_NAME).then(function (cache) {
                        cache.put(cle, clone);
                    });
                }
                return response;
            })
            .catch(function () {
                return caches.match(cle).then(function (copie) {
                    return copie || caches.match(request, { ignoreSearch: true });
                });
            })
    );
});

// Notification reçue alors que KalanNet est fermé : elle s'affiche sur l'appareil.
self.addEventListener('push', function (event) {
    let donnees = {};
    try { donnees = event.data ? event.data.json() : {}; } catch (e) { donnees = { message: event.data ? event.data.text() : '' }; }
    const titre = donnees.titre || 'KalanNet';
    event.waitUntil(self.registration.showNotification(titre, {
        body: donnees.message || '',
        icon: '/assets/images/icons/kalannet-192.png',
        badge: '/assets/images/icons/kalannet-96.png',
        tag: donnees.id ? 'kalannet-' + donnees.id : undefined,
        data: { lien: donnees.lien || '/dashboard' },
    }));
});

// Toucher la notification : ouvre la page concernée (dans KalanNet s'il est déjà ouvert).
self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    let lien = (event.notification.data && event.notification.data.lien) || '/dashboard';
    try {
        const url = new URL(lien, self.location.origin);
        lien = url.origin === self.location.origin ? url.href : self.location.origin + '/dashboard';
    } catch (e) { lien = self.location.origin + '/dashboard'; }
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (fenetres) {
            for (const fenetre of fenetres) {
                if (fenetre.url.startsWith(self.location.origin) && 'focus' in fenetre) {
                    return fenetre.focus().then(function () { return fenetre.navigate ? fenetre.navigate(lien) : null; });
                }
            }
            return self.clients.openWindow(lien);
        })
    );
});
