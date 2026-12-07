// Kibarou Groupware — comportements d'interface communs (aucun script inline : CSP stricte).
(function () {
    'use strict';

    if (window.lucide) {
        window.lucide.createIcons();
    }

    // Menu mobile
    const sidebar = document.querySelector('.kb-sidebar');
    document.querySelectorAll('[data-kb-toggle="sidebar"]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const open = sidebar.classList.toggle('open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    // Fermeture du menu mobile : clic hors du menu ou touche Échap
    function closeSidebar() {
        if (sidebar && sidebar.classList.contains('open')) {
            sidebar.classList.remove('open');
            document.querySelectorAll('[data-kb-toggle="sidebar"]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
        }
    }
    document.addEventListener('click', function (event) {
        if (sidebar && !sidebar.contains(event.target) && !event.target.closest('[data-kb-toggle="sidebar"]')) {
            closeSidebar();
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') { closeSidebar(); }
    });

    // Confirmation des actions sensibles dans une fenêtre de l'application : <form data-confirm="Message">,
    // ou seulement pour un bouton : <button data-confirm-submit="Message">. Sans JavaScript, le formulaire s'envoie normalement.
    var confirmEl = document.getElementById('kb-confirm');
    var pendingForm = null, pendingSubmitter = null;
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var btn = event.submitter && event.submitter.hasAttribute('data-confirm-submit') ? event.submitter : null;
            var text = btn ? btn.getAttribute('data-confirm-submit') : form.getAttribute('data-confirm');
            if (text === null) { return; }
            // La confirmation ne vaut que pour un envoi (sinon un retour arrière la réutiliserait).
            if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
            if (!confirmEl || !window.bootstrap) { return; }
            event.preventDefault();
            event.stopImmediatePropagation();
            pendingForm = form;
            pendingSubmitter = event.submitter || null;
            confirmEl.querySelector('[data-kb-confirm-text]').textContent = text;
            var ok = confirmEl.querySelector('[data-kb-confirm-ok]');
            ok.textContent = (btn ? btn.textContent.trim() : form.getAttribute('data-confirm-action')) || 'Confirmer';
            ok.className = 'btn ' + (form.hasAttribute('data-confirm-danger') ? 'btn-danger' : 'btn-primary');
            window.bootstrap.Modal.getOrCreateInstance(confirmEl).show();
        });
    });
    if (confirmEl) {
        confirmEl.querySelector('[data-kb-confirm-ok]').addEventListener('click', function () {
            if (!pendingForm) { return; }
            pendingForm.dataset.confirmed = '1';
            window.bootstrap.Modal.getOrCreateInstance(confirmEl).hide();
            pendingForm.requestSubmit(pendingSubmitter); // garde le bouton choisi (ex. « diffuser »)
        });
        confirmEl.addEventListener('hidden.bs.modal', function () { pendingForm = null; pendingSubmitter = null; });
    }

    // Compteur de messages non lus du menu « Messagerie » (aussi appelé par chat.js).
    var setChatBadge = window.kbSetChatBadge = function (n) {
        var el = document.querySelector('[data-chat-badge]'), label = document.querySelector('[data-chat-badge-label]');
        if (!el) { return; }
        el.textContent = n > 99 ? '99+' : String(n);
        el.hidden = n === 0;
        if (label) { label.textContent = n > 0 ? ', ' + n + ' non lu' + (n > 1 ? 's' : '') : ''; }
    };

    // Mails non lus du webmail (lot 15) : menu, tuile de l'accueil et feuille « Plus ».
    var setMailBadge = function (n) {
        document.querySelectorAll('[data-mail-badge]').forEach(function (el) { el.textContent = n > 99 ? '99+' : String(n); el.hidden = n === 0; });
        document.querySelectorAll('[data-mail-badge-label]').forEach(function (el) {
            el.textContent = n > 0 ? ', ' + n + ' mail' + (n > 1 ? 's' : '') + ' non lu' + (n > 1 ? 's' : '') : '';
        });
    };

    // Anti double envoi (réseau de chantier lent) : le bouton est désactivé après le premier envoi.
    // Le formulaire de la messagerie gère lui-même ses envois (chat.js).
    document.querySelectorAll('form:not([data-chat-form]):not([data-chat-delete])').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) { return; }
            if (form.dataset.sending === '1') { event.preventDefault(); return; }
            form.dataset.sending = '1';
            // Un bouton désactivé n'est plus envoyé : sa valeur (ex. « diffuser ») passe par un champ caché.
            var by = event.submitter;
            if (by && by.name) {
                var keep = document.createElement('input');
                keep.type = 'hidden';
                keep.name = by.name;
                keep.value = by.value;
                keep.setAttribute('data-kb-submitter', '');
                form.appendChild(keep);
            }
            form.querySelectorAll('[type=submit]').forEach(function (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); });
        });
    });
    // Retour arrière depuis le cache du navigateur : réactiver les boutons.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) { return; }
        document.querySelectorAll('form[data-sending]').forEach(function (form) {
            delete form.dataset.sending;
            form.querySelectorAll('[data-kb-submitter]').forEach(function (el) { el.remove(); }); // sinon « diffuser » resterait collé
            form.querySelectorAll('[type=submit]').forEach(function (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); });
        });
    });

    // Afficher / masquer un mot de passe : <button data-toggle-password="id-du-champ">
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-toggle-password'));
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.setAttribute('aria-label', show ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        });
    });

    // Générer un mot de passe temporaire lisible (sans caractères ambigus 0/O, 1/l/I).
    document.querySelectorAll('[data-generate-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var letters = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ', digits = '23456789', all = letters + digits, out;
            do {
                var bytes = new Uint32Array(14);
                window.crypto.getRandomValues(bytes);
                out = Array.prototype.map.call(bytes, function (b) { return all[b % all.length]; }).join('');
            } while (!/[a-zA-Z]/.test(out) || !/[0-9]/.test(out));
            document.getElementById(btn.getAttribute('data-generate-password')).value = out;
        });
    });

    // Copier / imprimer (récapitulatif de création de compte)
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = document.getElementById(btn.getAttribute('data-copy')).textContent;
            navigator.clipboard.writeText(text).then(function () { btn.lastChild.textContent = ' Copié'; });
        });
    });
    document.querySelectorAll('[data-print]').forEach(function (btn) {
        btn.addEventListener('click', function () { window.print(); });
    });

    // Annuaire : filtre instantané sans rechargement (insensible aux accents et à la casse).
    var fold = function (t) { return t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim(); };
    document.querySelectorAll('[data-directory-filter]').forEach(function (input) {
        var list = document.getElementById(input.getAttribute('data-directory-filter'));
        var empty = document.getElementById(input.getAttribute('data-directory-filter') + '-empty');
        if (!list) { return; }
        input.addEventListener('input', function () {
            var q = fold(input.value), shown = 0;
            list.querySelectorAll('[data-search]').forEach(function (item) {
                var match = q === '' || fold(item.getAttribute('data-search')).indexOf(q) !== -1;
                item.hidden = !match;
                if (match) { shown++; }
            });
            if (empty) { empty.hidden = shown !== 0; }
        });
    });

    // Formulaire de statut : chantier pour « Sur chantier », détails pour chantier / déplacement / congé.
    document.querySelectorAll('[data-presence-form]').forEach(function (form) {
        var details = form.querySelector('[data-presence-details]'), site = form.querySelector('[data-presence-site]');
        var sync = function () {
            var checked = form.querySelector('input[name=status]:checked'), v = checked ? checked.value : '';
            details.hidden = ['site', 'travel', 'leave'].indexOf(v) === -1;
            site.hidden = v !== 'site';
            // Un champ masqué n'est pas envoyé : l'utilisateur ne peut pas enregistrer ce qu'il ne voit pas.
            details.querySelectorAll('input').forEach(function (i) { i.disabled = i.closest('[hidden]') !== null; });
        };
        form.querySelectorAll('input[name=status]').forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    });

    // Organigramme : sur téléphone, seul le service de l'utilisateur reste ouvert (sans JS, tout est ouvert).
    if (window.matchMedia('(max-width: 767.98px)').matches) {
        document.querySelectorAll('.kb-org details:not([data-mine])').forEach(function (d) {
            if (!d.querySelector('[data-mine]')) { d.open = false; }
        });
    }

    // Notifications : interrogation toutes les 60 s (onglet visible seulement), cloche et alertes navigateur.
    var bell = document.querySelector('[data-bell]');
    // Racine de l'application (installation possible dans un sous-dossier).
    var base = document.body.getAttribute('data-base') || '/';
    // iPadOS se présente comme un Mac : on le reconnaît à l'écran tactile.
    var isIos = (/iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) && !window.navigator.standalone;
    if ('serviceWorker' in navigator && !isIos) {
        navigator.serviceWorker.register(base + 'sw.js', { scope: base }).catch(function () { /* sans service worker : repli new Notification */ });
    }
    // Clic sur une alerte : si le téléphone n'a pas ouvert la bonne page (iOS), on y va (adresse laissée par sw.js, 60 s au plus).
    function openPending() {
        if (!window.caches) { return; }
        var key = new URL(base + '__kb_open', location.origin).href;
        caches.open('kb-open').then(function (c) {
            return c.match(key).then(function (r) {
                if (!r) { return; }
                return c.delete(key).then(function () { return r.json(); }).then(function (d) {
                    var target = new URL(d.url, location.origin);
                    if (Date.now() - d.at < 60000 && target.origin === location.origin && target.pathname !== location.pathname) {
                        location.href = target.href;
                    }
                });
            });
        }).catch(function () {});
    }
    openPending();
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { openPending(); } });
    function alertUser(item) {
        if (!('Notification' in window) || Notification.permission !== 'granted') { return; }
        var options = { body: item.title, data: { url: item.url || base + 'notifications' }, tag: 'kb-' + item.id };
        // showNotification exige un service worker ACTIF (sinon refus, alerte perdue) : on attend « ready »,
        // au plus 3 s, plutôt que new Notification(), refusé par Chrome Android.
        var pending = 'serviceWorker' in navigator && !isIos
            ? Promise.race([navigator.serviceWorker.ready, new Promise(function (done) { setTimeout(function () { done(null); }, 3000); })])
            : Promise.resolve(null);
        pending.then(function (r) {
            if (!r) { pageAlert(options); return; }
            r.showNotification('Kibarou Groupware', options).catch(function () { pageAlert(options); });
        });
    }
    function pageAlert(options) {
        try {
            var n = new Notification('Kibarou Groupware', options);
            n.onclick = function () { window.focus(); window.location.href = options.data.url; };
        } catch (e) { /* navigateur sans prise en charge : la cloche suffit */ }
    }
    if (bell) {
        var badge = bell.querySelector('[data-unread-badge]');
        var lastId = parseInt(document.body.getAttribute('data-last-id') || '0', 10);
        var timer = null, stopped = false;
        var poll = function () {
            if (stopped || document.hidden) { return; }
            fetch(base + 'api/notifications?since=' + lastId, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) {
                    if (r.status === 401 || r.status === 403) { stopped = true; clearInterval(timer); return null; }
                    return r.ok ? r.json() : null;
                })
                .then(function (data) {
                    if (!data) { return; }
                    badge.textContent = data.unread > 99 ? '99+' : String(data.unread);
                    badge.hidden = data.unread === 0;
                    bell.setAttribute('aria-label', 'Notifications, ' + data.unread + ' non lue' + (data.unread > 1 ? 's' : ''));
                    if (typeof data.chat_unread === 'number') { setChatBadge(data.chat_unread); }
                    if (typeof data.mail_unread === 'number') { setMailBadge(data.mail_unread); }
                    data.items.forEach(function (item) {
                        lastId = Math.max(lastId, item.id);
                        if (item.alert) { alertUser(item); }
                    });
                })
                .catch(function () { /* réseau faible : nouvel essai au prochain passage */ });
        };
        timer = setInterval(poll, 60000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });
    }

    // Alertes push (lot 3b) : abonnement de l'appareil, même intranet fermé ou téléphone verrouillé.
    var csrfInput = document.querySelector('input[name=_csrf]');
    var pushSupported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    // « ready » ne se résout jamais si l'enregistrement du service worker a échoué : on n'attend pas plus de 3 s.
    function swReady() {
        return Promise.race([navigator.serviceWorker.ready, new Promise(function (done) { setTimeout(function () { done(null); }, 3000); })]);
    }
    function currentSubscription() {
        if (!pushSupported) { return Promise.resolve(null); }
        return swReady().then(function (r) { return r ? r.pushManager.getSubscription() : null; }).catch(function () { return null; });
    }
    function postForm(path, fields) {
        var body = new URLSearchParams(fields);
        body.append('_csrf', csrfInput ? csrfInput.value : '');
        return fetch(base + path, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r; });
    }
    function sendSubscription(sub) {
        var json = sub.toJSON();
        return postForm('api/push/subscribe', { endpoint: json.endpoint, 'keys[p256dh]': json.keys.p256dh, 'keys[auth]': json.keys.auth });
    }
    function keyBytes(b64) {
        var raw = atob((b64 + '='.repeat((4 - b64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
        var out = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) { out[i] = raw.charCodeAt(i); }
        return out;
    }
    var pushBox = document.querySelector('[data-push]');
    if (pushBox) {
        var enableBtn = pushBox.querySelector('[data-push-enable]');
        var disableBtn = pushBox.querySelector('[data-push-disable]');
        var status = pushBox.querySelector('[data-alerts-status]');
        var say = function (t) { status.textContent = t; };
        var refresh = function () {
            return currentSubscription().then(function (sub) {
                enableBtn.hidden = !!sub;
                disableBtn.hidden = !sub;
                if (sub) { say('Les alertes sont activées sur cet appareil.'); }
                else if (Notification.permission === 'denied') { enableBtn.hidden = true; say('Les alertes sont bloquées dans les réglages de ce navigateur pour ce site.'); }
                else { say(''); }
                return sub;
            });
        };
        if (isIos) {
            enableBtn.hidden = true;
            say('Sur iPhone : touchez Partager puis « Sur l\'écran d\'accueil », ouvrez l\'intranet depuis la nouvelle icône, puis revenez sur cette page pour activer les alertes.');
        } else if (!pushSupported) {
            enableBtn.hidden = true;
            say('Ce navigateur ne prend pas en charge les alertes.');
        } else {
            // Appareil déjà abonné : on renvoie l'abonnement (il a pu changer ou passer d'une personne à l'autre).
            refresh().then(function (sub) { if (sub) { sendSubscription(sub).catch(function () {}); } });
            enableBtn.addEventListener('click', function () {
                enableBtn.disabled = true;
                say('Activation…');
                Notification.requestPermission().then(function (perm) {
                    if (perm !== 'granted') { throw new Error('permission'); }
                    return swReady();
                }).then(function (r) {
                    if (!r) { throw new Error('sw'); }
                    return r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(pushBox.getAttribute('data-vapid-key')) });
                }).then(sendSubscription).then(function () {
                    window.location.reload(); // la liste des appareils se met à jour
                }).catch(function (e) {
                    enableBtn.disabled = false;
                    refresh().then(function () {
                        if (e.message !== 'permission') { say('L\'activation a échoué. Vérifiez votre connexion et réessayez.'); }
                    });
                });
            });
            disableBtn.addEventListener('click', function () {
                disableBtn.disabled = true;
                currentSubscription().then(function (sub) {
                    if (!sub) { return null; }
                    var endpoint = sub.endpoint;
                    return sub.unsubscribe().then(function () { return postForm('api/push/unsubscribe', { endpoint: endpoint }); });
                }).then(function () { window.location.reload(); }).catch(function () {
                    disableBtn.disabled = false;
                    say('La désactivation a échoué. Réessayez.');
                });
            });
        }
    }
    // Déconnexion : l'appareil cesse de recevoir les alertes de cette personne.
    document.querySelectorAll('form[action$="/logout"]').forEach(function (form) {
        var started = false, sent = false;
        var done = function () { if (!sent) { sent = true; form.submit(); } };
        form.addEventListener('submit', function (ev) {
            ev.preventDefault(); // form.submit() ne redéclenche pas cet évènement : un seul envoi, même après un double clic
            if (started) { return; }
            started = true;
            setTimeout(done, 2000); // ne jamais bloquer la déconnexion
            currentSubscription().then(function (sub) {
                if (!sub) { return; }
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'push_endpoint';
                input.value = sub.endpoint;
                form.appendChild(input);
                return sub.unsubscribe();
            }).catch(function () {}).then(done);
        });
    });

    // Soumission automatique des filtres : <select data-autosubmit>
    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });

    // QR code de la double authentification (assets/vendor/qrcode, chargé par la page Sécurité seulement).
    document.querySelectorAll('img[data-qr]').forEach(function (img) {
        if (!window.qrcode) { return; }
        var qr = window.qrcode(0, 'M');
        qr.addData(img.getAttribute('data-qr'));
        qr.make();
        img.src = qr.createDataURL(5, 4);
    });
})();
