// Service worker : alertes de l'onglet ouvert (lot 3), notifications push (lot 3b) et clic.
// Pas de cache : le lot 10 enrichira ce fichier.
'use strict';

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });

// Push : titre et lien seulement (jamais le texte d'un message). Même étiquette que l'alerte de l'onglet :
// si les deux arrivent, la seconde remplace la première sans nouvelle sonnerie.
self.addEventListener('push', function (event) {
    var data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
    var path = typeof data.url === 'string' && data.url.charAt(0) === '/' ? data.url.slice(1) : 'notifications';
    var target = new URL(path, self.registration.scope).href;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
        // Conversation déjà ouverte et visible à l'écran : pas d'alerte, comme WhatsApp.
        for (var i = 0; i < list.length; i++) {
            if (list[i].visibilityState === 'visible' && list[i].url.split('#')[0].split('?')[0] === target) { return null; }
        }
        // renotify : même conversation = même entrée sur le téléphone, mais chaque message sonne.
        return self.registration.showNotification(data.title || 'Kibarou Groupware', {
            body: data.body || 'Nouvelle notification',
            tag: data.tag || undefined,
            renotify: !!data.tag,
            icon: self.registration.scope + 'assets/img/icon-192.png',
            badge: self.registration.scope + 'assets/img/badge-72.png',
            data: { url: target }
        });
    }));
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var fallback = self.registration.scope + 'notifications';
    var url = fallback;
    try {
        // Liens de l'intranet uniquement : même origine que le service worker.
        var target = new URL((event.notification.data && event.notification.data.url) || fallback, self.location.origin);
        if (target.origin === self.location.origin) { url = target.href; }
    } catch (e) { url = fallback; }
    // iOS (application installée) ouvre l'application sans suivre l'adresse : on la laisse en attente,
    // la page la reprend dès qu'elle s'affiche (assets/js/app.js).
    var remember = self.caches ? self.caches.open('kb-open').then(function (c) {
        return c.put(self.registration.scope + '__kb_open', new Response(JSON.stringify({ url: url, at: Date.now() })));
    }).catch(function () {}) : Promise.resolve();
    event.waitUntil(remember.then(function () { return self.clients.matchAll({ type: 'window' }); }).then(function (list) {
        // D'abord naviguer, puis donner le focus : focus() consomme le droit d'ouvrir une fenêtre accordé par le
        // clic (Android) ; s'il passait en premier et que navigate() échouait, plus rien ne pourrait s'ouvrir.
        var client = list.find(function (c) { return new URL(c.url).origin === self.location.origin; });
        if (!client) { return self.clients.openWindow(url); }
        return client.navigate(url).then(function (c) {
            if (!c) { throw new Error('navigation refusée'); }
            return c.focus();
        }).catch(function () { return self.clients.openWindow(url); });
    }));
});
