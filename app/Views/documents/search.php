<?php
/** @var string $q @var array{files:list<array<string,mixed>>,folders:list<array<string,mixed>>} $results @var list<array<string,mixed>> $spaces @var bool $canCreateSpace */
$this->layout('layouts/app', ['title' => 'Recherche de documents', 'breadcrumbs' => [['Documents', '/documents'], ['Recherche', null]]]);
ob_start();
?>
<div class="kb-page-title"><h1>Recherche<?= $q !== '' ? ' : « ' . e($q) . ' »' : '' ?></h1></div>
<?php if (mb_strlen($q) < 2): ?>
    <div class="kb-empty"><p class="m-0">Tapez au moins 2 caractères (nom ou description d'un fichier, nom d'un dossier).</p></div>
<?php elseif ($results['files'] === [] && $results['folders'] === []): ?>
    <div class="kb-empty"><p class="m-0">Aucun résultat dans vos espaces.</p></div>
<?php else: ?>
    <?php if ($results['folders'] !== []): ?>
        <h2 class="h6">Dossiers</h2>
        <ul class="kb-doc-list mb-4">
            <?php foreach ($results['folders'] as $f): ?>
                <li class="kb-doc-row"><span class="kb-doc-icon" aria-hidden="true"><i data-lucide="folder"></i></span>
                    <div class="kb-doc-main"><a class="kb-doc-name" href="<?= e(url('/documents/spaces/' . (int) $f['space_id'] . '?folder=' . (int) $f['id'])) ?>"><?= e($f['name']) ?></a></div></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($results['files'] !== []): ?>
        <h2 class="h6">Fichiers</h2>
        <?= $this->partial('documents/_files', ['files' => $results['files'], 'where' => true]) ?>
    <?php endif; ?>
<?php endif; ?>
<?= $this->partial('documents/_layout', ['spaces' => $spaces, 'content' => (string) ob_get_clean(), 'activeSpace' => null, 'canCreateSpace' => $canCreateSpace, 'q' => $q]) ?>
