// Connexion directe au webmail : envoie le formulaire de session dès l'ouverture de la page.
(function () {
    var form = document.querySelector('[data-webmail-sso]');
    if (form) { form.submit(); }
})();
