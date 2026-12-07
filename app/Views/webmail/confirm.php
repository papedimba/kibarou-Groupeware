<?php
/** Ouverture du webmail demandée depuis un autre site : la personne confirme d'un clic (lien interne). */
$this->layout('layouts/app', ['title' => 'Webmail', 'hideTabbar' => true]);
?>
<div class="kb-page-title"><h1>Webmail</h1></div>
<div class="card"><div class="card-body">
    <p>Ouvrir votre messagerie, déjà connectée ?</p>
    <a class="btn btn-primary" href="<?= e(url('/courriel')) ?>"><i data-lucide="mail" aria-hidden="true"></i> Ouvrir mes mails</a>
</div></div>
