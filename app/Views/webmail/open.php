<?php
/** Connexion directe au webmail : formulaire envoyé automatiquement (webmail.js), bouton si JavaScript est coupé. @var array{action:string,session:string} $sso */
$this->layout('layouts/app', ['title' => 'Webmail', 'hideTabbar' => true]);
?>
<div class="kb-page-title"><h1>Webmail</h1></div>
<div class="card"><div class="card-body">
    <form method="post" action="<?= e($sso['action']) ?>" data-webmail-sso>
        <input type="hidden" name="session" value="<?= e($sso['session']) ?>">
        <?php /* Arrivée directe dans Roundcube, sans l'écran de choix d'application de cPanel. */ ?>
        <input type="hidden" name="goto_uri" value="/3rdparty/roundcube/">
        <p>Ouverture de votre messagerie…</p>
        <button class="btn btn-primary" type="submit"><i data-lucide="mail" aria-hidden="true"></i> Ouvrir le webmail</button>
    </form>
</div></div>
<script src="<?= e(asset('js/webmail.js')) ?>"></script>
