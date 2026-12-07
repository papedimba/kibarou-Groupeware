<?php
/** @var list<array<string,mixed>> $types */
$this->layout('layouts/app', ['title' => 'Types de demande', 'breadcrumbs' => [['Administration', '/admin'], ['Types de demande', null]]]);
?>
<div class="kb-page-title kb-band">
    <div><h1>Types de demande</h1><p class="kb-band-lead">Les formulaires de demande et leurs étapes de validation.</p></div>
    <a class="btn btn-primary" href="<?= e(url('/admin/workflow-types/new')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouveau type</a>
</div>
<p class="text-secondary">Une modification ne touche que les nouvelles demandes : celles déjà déposées gardent leur formulaire et leur circuit.</p>
<ul class="kb-ann-list">
    <?php foreach ($types as $t): ?>
        <li class="kb-ann-item card"><div class="card-body kb-wf-item">
            <i data-lucide="<?= e($t['icon']) ?>" aria-hidden="true"></i>
            <div>
                <a class="kb-ann-title" href="<?= e(url('/admin/workflow-types/' . (int) $t['id'])) ?>"><?= e($t['name']) ?></a>
                <p class="kb-ann-meta m-0">
                    <?php if (!(int) $t['is_active']): ?><span class="kb-badge kb-badge-muted">Désactivé</span><?php endif; ?>
                    <?php if ((int) $t['is_leave']): ?><span class="kb-badge kb-badge-info">Congé</span><?php endif; ?>
                    <?= count($t['fields']) ?> champ(s) · <?= e(implode(' → ', array_column($t['steps'], 'label'))) ?>
                </p>
            </div>
        </div></li>
    <?php endforeach; ?>
</ul>
