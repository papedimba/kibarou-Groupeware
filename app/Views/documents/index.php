<?php
/** @var list<array<string,mixed>> $recent @var list<array<string,mixed>> $spaces @var bool $canCreateSpace */
$this->layout('layouts/app', ['title' => 'Documents', 'breadcrumbs' => [['Documents', null]]]);
ob_start();
?>
<div class="kb-page-title"><h1>Documents récents</h1></div>
<?php if ($recent === []): ?>
    <div class="kb-empty"><p class="m-0">Aucun document pour l'instant. Choisissez un espace pour envoyer vos premiers fichiers.</p></div>
<?php else: ?>
    <?= $this->partial('documents/_files', ['files' => $recent, 'where' => true]) ?>
<?php endif; ?>
<?= $this->partial('documents/_layout', ['spaces' => $spaces, 'content' => (string) ob_get_clean(), 'activeSpace' => 0, 'canCreateSpace' => $canCreateSpace]) ?>
