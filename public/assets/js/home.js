// Accueil : carrousel des annonces (boutons précédent / suivant ; défilement tactile natif, jamais automatique).
(function () {
    'use strict';
    document.querySelectorAll('[data-carousel]').forEach(function (box) {
        var track = box.querySelector('[data-carousel-track]');
        var pos = box.querySelector('[data-carousel-pos]');
        var items = track ? track.children : [];
        if (!track || items.length < 2) { return; }
        function current() { return Math.round(track.scrollLeft / track.clientWidth); }
        function show() { if (pos) { pos.textContent = (current() + 1) + ' / ' + items.length; } }
        function go(step) {
            var i = (current() + step + items.length) % items.length;
            track.scrollTo({ left: i * track.clientWidth, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
        box.querySelector('[data-carousel-prev]').addEventListener('click', function () { go(-1); });
        box.querySelector('[data-carousel-next]').addEventListener('click', function () { go(1); });
        var t;
        track.addEventListener('scroll', function () { clearTimeout(t); t = setTimeout(show, 80); });
    });
})();
