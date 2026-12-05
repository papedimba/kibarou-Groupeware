<?php
/** Récapitulatif à remettre (création avec mot de passe temporaire, ou nouveau mot de passe temporaire). @var array<string,mixed> $target @var string $tempPassword @var string $loginUrl @var int $ttlMinutes @var bool $isReset */
$name = $target['first_name'] . ' ' . $target['last_name'];
$heading = $isReset ? 'Nouveau mot de passe temporaire' : 'Compte créé';
$this->layout('layouts/app', ['title' => $heading, 'breadcrumbs' => [['Administration', '/admin'], ['Utilisateurs', '/admin/users'], [$heading, null]]]);
?>
<div class="kb-page-title"><h1><?= e($heading) ?> pour <?= e($name) ?></h1></div>
<div class="card col-lg-7">
    <div class="card-body">
        <p>Remettez ces informations à <?= e($name) ?> de vive voix ou sur papier, jamais par messagerie. <strong>Elles ne seront plus affichées</strong> après « Terminé », ni au-delà de <?= (int) $ttlMinutes ?> minutes.</p>
        <dl class="row kb-handover mb-4">
            <dt class="col-sm-4">Adresse de connexion</dt><dd class="col-sm-8"><?= e($loginUrl) ?></dd>
            <dt class="col-sm-4">Identifiant</dt><dd class="col-sm-8"><?= e($target['email']) ?></dd>
            <dt class="col-sm-4">Mot de passe temporaire</dt><dd class="col-sm-8"><span class="kb-secret" id="kb-temp-pass"><?= e($tempPassword) ?></span></dd>
        </dl>
        <p class="small text-secondary"><?= $isReset ? 'Son ancien mot de passe ne fonctionne plus et ses sessions ouvertes ont été fermées. À sa prochaine connexion' : 'À sa première connexion' ?>, cette personne devra choisir son propre mot de passe.</p>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-primary" type="button" data-copy="kb-temp-pass"><i data-lucide="copy" aria-hidden="true"></i> Copier le mot de passe</button>
            <button class="btn btn-outline-primary" type="button" data-print><i data-lucide="printer" aria-hidden="true"></i> Imprimer</button>
            <form method="post" action="<?= e(url('/admin/users/' . (int) $target['id'] . '/handover/done')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn-primary" type="submit">Terminé, voir la fiche</button>
            </form>
        </div>
    </div>
</div>
