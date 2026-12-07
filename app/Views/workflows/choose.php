<?php
/** @var list<array<string,mixed>> $types */
$this->layout('layouts/app', ['title' => 'Nouvelle demande', 'breadcrumbs' => [['Demandes', '/workflows'], ['Nouvelle demande', null]]]);
?>
<div class="kb-page-title"><h1>Nouvelle demande</h1></div>
<?php if ($types === []): ?>
    <div class="kb-empty"><p class="m-0">Aucun type de demande n'est disponible pour le moment.</p></div>
<?php else: ?>
    <ul class="kb-wf-types">
        <?php foreach ($types as $t): ?>
            <li class="card">
                <a class="card-body" href="<?= e(url('/workflows/new/' . (int) $t['id'])) ?>">
                    <i data-lucide="<?= e($t['icon']) ?>" aria-hidden="true"></i>
                    <span><strong><?= e($t['name']) ?></strong><?php if ($t['description']): ?><span class="text-secondary"><?= e($t['description']) ?></span><?php endif; ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
