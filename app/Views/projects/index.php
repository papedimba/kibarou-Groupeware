<?php
/** @var bool $done @var list<array<string,mixed>> $projects @var bool $canCreate @var string $today @var bool $late @var list<array<string,mixed>> $counters */
use App\Modules\Projects\ProjectService;

$this->layout('layouts/app', ['title' => 'Projets', 'breadcrumbs' => [['Projets', null]]]);
?>
<div class="kb-page-title kb-band">
    <div><h1>Projets</h1><p class="kb-band-lead">Vos chantiers et dossiers : avancement, jalons et tâches en retard.</p></div>
    <?php if ($canCreate): ?><a class="btn btn-primary" href="<?= e(url('/projects/new')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouveau projet</a><?php endif; ?>
    <?= $this->partial('partials/counters', ['counters' => $counters]) ?>
</div>
<nav class="kb-tabs" aria-label="Projets">
    <a href="<?= e(url('/projects')) ?>"<?= !$done ? ' aria-current="page"' : '' ?>>En cours</a>
    <a href="<?= e(url('/projects?tab=done')) ?>"<?= $done ? ' aria-current="page"' : '' ?>>Terminés</a>
</nav>
<?php if ($late): ?>
    <p class="kb-filter-note"><span class="kb-badge kb-badge-warn">En retard</span> <a href="<?= e(url('/projects')) ?>">Voir tous les projets en cours</a></p>
<?php endif; ?>
<?php if ($projects === []): ?>
    <div class="kb-empty">
        <p class="m-0"><?= $done ? 'Aucun projet terminé.' : 'Vous ne faites partie d\'aucun projet en cours.' ?></p>
        <?php if (!$done && $canCreate): ?><p class="text-secondary small mt-2 mb-0">Créez un projet pour regrouper les tâches d'un chantier ou d'un dossier.</p><?php endif; ?>
    </div>
<?php else: ?>
    <ul class="kb-projects">
        <?php foreach ($projects as $p): $pr = ProjectService::percent((int) $p['task_count'], (int) $p['done_count']); [$msDue, $msTitle] = $p['next_milestone'] ? explode('|', (string) $p['next_milestone'], 2) : [null, null]; ?>
            <li class="kb-project card">
                <div class="card-body">
                    <div class="kb-project-head">
                        <a class="kb-project-name" href="<?= e(url('/projects/' . (int) $p['id'])) ?>"><?= $p['code'] ? '<span class="kb-project-code">' . e($p['code']) . '</span> ' : '' ?><?= e($p['name']) ?></a>
                        <span class="kb-badge <?= ['active' => 'kb-badge-info', 'preparing' => 'kb-badge-muted', 'paused' => 'kb-badge-warn', 'done' => 'kb-badge-ok'][$p['status']] ?>"><?= e(ProjectService::STATUSES[$p['status']]) ?></span>
                    </div>
                    <p class="kb-project-meta">Chef de projet : <?= e($p['lead_name']) ?><?= $p['client'] ? ' · ' . e($p['client']) : '' ?></p>
                    <?= $this->partial('projects/_progress', ['progress' => $pr]) ?>
                    <p class="kb-project-meta m-0">
                        <?php if ($msTitle !== null): ?>Prochain jalon : <?= e($msTitle) ?>, <span class="<?= $msDue < $today ? 'text-alert fw-semibold' : '' ?>"><?= e(date('d/m/Y', strtotime($msDue))) ?></span><?php else: ?>Aucun jalon à venir<?php endif; ?>
                        <?php if ((int) $p['overdue_count'] > 0): ?> · <span class="text-alert fw-semibold"><?= (int) $p['overdue_count'] ?> tâche(s) en retard</span><?php endif; ?>
                    </p>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
