/* Documents : envoi découpé (100 Mo par fichier, morceaux renvoyés en cas d'échec), progression, glisser-déposer.
   Sans JavaScript, les formulaires envoient les fichiers directement (limite de l'hébergement). */
(function () {
    'use strict';
    var base = (document.body.getAttribute('data-base') || '/').replace(/\/$/, '');
    var MAX = 100 * 1024 * 1024;

    document.querySelectorAll('form[data-doc-upload]').forEach(function (form) {
        var input = form.querySelector('input[type=file]');
        var list = form.querySelector('[data-doc-progress]');
        var drop = form.querySelector('[data-doc-drop]');
        var csrf = (form.querySelector('input[name=_csrf]') || { value: '' }).value;
        var note = form.querySelector('[name=note]');
        var busy = false;

        if (drop) {
            ['dragenter', 'dragover'].forEach(function (type) {
                drop.addEventListener(type, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                drop.addEventListener(type, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
            });
            drop.addEventListener('drop', function (e) {
                if (e.dataTransfer && e.dataTransfer.files.length) { start(e.dataTransfer.files); }
            });
        }
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (input.files.length) { start(input.files); }
        });

        function post(path, body, type) {
            return fetch(base + path, {
                method: 'POST', credentials: 'same-origin', body: body,
                headers: { 'Content-Type': type, 'Accept': 'application/json', 'X-CSRF-Token': csrf }
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (data) {
                    if (!r.ok) {
                        var err = new Error(data.error || (r.status === 413 ? 'morceau refusé par le serveur (trop gros)' : 'erreur ' + r.status));
                        err.fatal = r.status >= 400 && r.status < 500; // refus définitif : inutile de réessayer
                        throw err;
                    }
                    return data;
                });
            });
        }

        function retry(fn, left) {
            return fn().catch(function (err) {
                if (err.fatal || left <= 0) { throw err; }
                return new Promise(function (res) { setTimeout(res, 2000); }).then(function () { return retry(fn, left - 1); });
            });
        }

        function row(file) {
            var li = document.createElement('li');
            var name = document.createElement('span');
            name.className = 'kb-doc-progress-name';
            name.textContent = file.name;
            var bar = document.createElement('progress');
            bar.max = 100;
            bar.value = 0;
            bar.setAttribute('aria-label', 'Envoi de ' + file.name);
            var state = document.createElement('span');
            state.className = 'kb-doc-progress-state';
            state.textContent = 'En attente';
            li.append(name, bar, state);
            list.appendChild(li);
            return { bar: bar, state: state, li: li };
        }

        function send(file, ui) {
            if (file.size === 0) { return Promise.reject(new Error('fichier vide')); }
            if (file.size > MAX) { return Promise.reject(new Error('trop lourd (100 Mo au maximum)')); }
            var init = { name: file.name, size: file.size, space: form.getAttribute('data-space'), folder: form.getAttribute('data-folder'), file: form.getAttribute('data-file') };
            return post('/documents/uploads', JSON.stringify(init), 'application/json').then(function (up) {
                var offset = 0;
                function next() {
                    if (offset >= file.size) {
                        ui.state.textContent = 'Vérification…';
                        return post('/documents/uploads/' + up.id + '/finish', JSON.stringify({ note: note ? note.value : '' }), 'application/json');
                    }
                    var from = offset;
                    return retry(function () {
                        return post('/documents/uploads/' + up.id + '/chunk?offset=' + from, file.slice(from, from + up.chunk), 'application/octet-stream');
                    }, 3).then(function (res) {
                        offset = res.received;
                        ui.bar.value = Math.round(offset / file.size * 100);
                        ui.state.textContent = ui.bar.value + ' %';
                        return next();
                    });
                }
                ui.state.textContent = '0 %';
                return next();
            });
        }

        function start(files) {
            if (busy) { return; }
            busy = true;
            list.textContent = '';
            var items = Array.prototype.slice.call(files);
            var failed = 0;
            var last = null;
            items.reduce(function (chain, file) {
                var ui = row(file);
                return chain.then(function () {
                    return send(file, ui).then(function (res) {
                        last = res;
                        ui.bar.value = 100;
                        ui.state.textContent = 'Envoyé';
                    }).catch(function (err) {
                        failed++;
                        ui.li.classList.add('is-error');
                        ui.state.textContent = 'Échec : ' + err.message;
                    });
                });
            }, Promise.resolve()).then(function () {
                busy = false;
                if (failed === 0) {
                    // Nouvelle version : retour sur la fiche ; sinon le dossier rechargé montre les fichiers.
                    window.location.href = form.hasAttribute('data-file') && last ? last.url : window.location.href;
                } else if (failed < items.length) {
                    var again = document.createElement('li');
                    var link = document.createElement('a');
                    link.href = window.location.href;
                    link.textContent = 'Afficher les fichiers envoyés';
                    again.appendChild(link);
                    list.appendChild(again);
                }
            });
        }
    });
})();
