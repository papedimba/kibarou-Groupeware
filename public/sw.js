// Service worker : coque hors ligne (lot 10), notifications push (lot 3b) et clic.
// Hors ligne : seule la coque (styles, scripts, icônes, page « Hors ligne ») est gardée sur l'appareil ;
// jamais une page ni une réponse de l'API (données d'utilisateur, téléphones partagés).
'use strict';

var SHELL = 'kb-shell-v2'; // à changer si la liste ci-dessous change
var SHELL_FILES = [
    'offline.html', 'favicon.png', 'assets/img/logo.webp', 'assets/css/app.css', 'assets/js/app.js',
    'assets/vendor/bootstrap/bootstrap.min.css', 'assets/vendor/bootstrap/bootstrap.bundle.min.js', 'assets/vendor/lucide/lucide.min.js',
    'assets/vendor/inter/inter-latin-wght-normal.woff2', 'assets/vendor/inter/inter-latin-ext-wght-normal.woff2',
    'assets/img/icon-192.png', 'assets/img/badge-72.png'
];

self.addEventListener('install', function (event) {
    event.waitUntil(caches.open(SHELL).then(function (c) {
        return c.addAll(SHELL_FILES.map(function (f) { return new Request(self.registration.scope + f, { cache: 'reload' }); }));
    }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k.indexOf('kb-shell-') === 0 && k !== SHELL; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

// Page hors ligne servie à l'adresse demandée : <base> pour ses styles, « Réessayer » rouvre l'adresse demandée.
function offlinePage(url) {
    return caches.match(self.registration.scope + 'offline.html').then(function (r) {
        if (!r) { return Response.error(); }
        return r.text().then(function (html) {
            var esc = function (v) { return v.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); };
            html = html.replace('<head>', '<head><base href="' + esc(self.registration.scope) + '">').replace('href="" data-kb-retry', 'href="' + esc(url) + '" data-kb-retry');
            return new Response(html,
                { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } });
        });
    });
}

self.addEventListener('fetch', function (event) {
    var req = event.request;
    if (req.method !== 'GET' || req.url.indexOf(self.registration.scope) !== 0) { return; }
    if (req.mode === 'navigate') {
        // Réseau d'abord, la page n'est jamais gardée.
        event.respondWith(fetch(req).catch(function () { return offlinePage(req.url); }));
        return;
    }
    if (req.url.indexOf(self.registration.scope + 'assets/') !== 0) { return; } // API, photos, fichiers : jamais en cache
    // Réseau d'abord (version à jour), copie de la coque en secours ; une entrée par fichier, sans le ?v=.
    var key = req.url.split('?')[0];
    event.respondWith(fetch(req).then(function (res) {
        if (res.ok && SHELL_FILES.indexOf(key.slice(self.registration.scope.length)) !== -1) {
            var copy = res.clone();
            caches.open(SHELL).then(function (c) { return c.put(key, copy); });
        }
        return res;
    }).catch(function () {
        return caches.match(key).then(function (r) { return r || Response.error(); });
    }));
});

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
