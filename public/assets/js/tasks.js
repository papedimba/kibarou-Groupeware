// Kibarou Groupware — Kanban des tâches : glisser-déposer par la poignée (souris et doigt, Pointer Events).
// Sans JavaScript ou au clavier, le menu « Déplacer » de chaque carte fait la même chose.
(function () {
    'use strict';

    var board = document.querySelector('[data-task-board]');
    if (!board) { return; }
    var base = document.body.getAttribute('data-base') || '/';
    var csrf = (board.querySelector('input[name=_csrf]') || { value: '' }).value;
    var drag = null;

    function columnAt(x, y) {
        var el = document.elementFromPoint(x, y);
        return el ? el.closest('.kb-board-col') : null;
    }
    function count(col) {
        col.querySelector('.kb-board-count').textContent = String(col.querySelectorAll('.kb-task').length);
    }
    function clearOver() {
        board.querySelectorAll('.kb-board-col.is-over').forEach(function (c) { c.classList.remove('is-over'); });
    }

    board.addEventListener('pointerdown', function (event) {
        var grip = event.target.closest('.kb-task-grip');
        if (!grip || event.button > 0) { return; }
        var card = grip.closest('[data-task-editable]');
        if (!card) { return; }
        event.preventDefault();
        var rect = card.getBoundingClientRect();
        var ghost = card.cloneNode(true);
        ghost.classList.add('kb-task-ghost');
        ghost.style.width = rect.width + 'px';
        document.body.appendChild(ghost);
        drag = { card: card, from: card.closest('.kb-board-col'), ghost: ghost, dx: event.clientX - rect.left, dy: event.clientY - rect.top };
        card.classList.add('is-dragging');
        grip.setPointerCapture(event.pointerId);
        move(event);
    });

    function move(event) {
        if (!drag) { return; }
        drag.ghost.style.transform = 'translate(' + (event.clientX - drag.dx) + 'px,' + (event.clientY - drag.dy) + 'px)';
        clearOver();
        var col = columnAt(event.clientX, event.clientY);
        if (col) { col.classList.add('is-over'); }
    }
    board.addEventListener('pointermove', move);

    function end(event, cancelled) {
        if (!drag) { return; }
        var d = drag;
        drag = null;
        d.ghost.remove();
        d.card.classList.remove('is-dragging');
        clearOver();
        var to = cancelled ? null : columnAt(event.clientX, event.clientY);
        if (!to || to === d.from) { return; }
        to.querySelector('.kb-tasks').prepend(d.card);
        count(to); count(d.from);
        var status = to.getAttribute('data-status');
        fetch(base + 'tasks/' + d.card.getAttribute('data-task-id') + '/status', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ status: status })
        }).then(function (r) {
            if (!r.ok) { throw new Error(String(r.status)); }
            // Le menu « Déplacer » propose désormais l'ancienne colonne et plus la nouvelle.
            d.card.querySelectorAll('.kb-task-move-menu button').forEach(function (b) { b.hidden = b.value === status; });
        }).catch(function () {
            d.from.querySelector('.kb-tasks').prepend(d.card);
            count(to); count(d.from);
            window.alert('La tâche n\'a pas pu être déplacée. Vérifiez la connexion et réessayez.');
        });
    }
    board.addEventListener('pointerup', function (e) { end(e, false); });
    board.addEventListener('pointercancel', function (e) { end(e, true); });
})();
