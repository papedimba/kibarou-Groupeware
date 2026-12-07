<?php
/** @var list<array<string,mixed>> $recent @var list<array<string,mixed>> $spaces @var bool $canCreateSpace @var list<array<string,mixed>> $counters */
$this->layout('layouts/app', ['title' => 'Documents', 'breadcrumbs' => [['Documents', null]]]);
?>
<div class="kb-page-title kb-band">
    <div><h1>Documents</h1><p class="kb-band-lead">Les fichiers de l'entreprise, de votre service et de vos projets, avec leurs versions.</p></div>
    <?= $this->partial('partials/counters', ['counters' => $counters]) ?>
</div>
<?php ob_start(); ?>
<h2 class="h5 fw-bold mb-3">Documents récents</h2>
<?php if ($recent === []): ?>
    <div class="kb-empty"><p class="m-0">Aucun document pour l'instant. Choisissez un espace pour envoyer vos premiers fichiers.</p></div>
<?php else: ?>
    <?= $this->partial('documents/_files', ['files' => $recent, 'where' => true]) ?>
<?php endif; ?>
<?= $this->partial('documents/_layout', ['spaces' => $spaces, 'content' => (string) ob_get_clean(), 'activeSpace' => 0, 'canCreateSpace' => $canCreateSpace]) ?>
