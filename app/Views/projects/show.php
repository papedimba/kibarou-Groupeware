<?php
/**
 * @var array<string,mixed> $project @var array{total:int,done:int,percent:?int} $progress @var list<array<string,mixed>> $members
 * @var list<array<string,mixed>> $milestones @var int $overdueTasks @var list<array<string,mixed>> $history
 * @var bool $canManage @var bool $canChangeLead @var ?int $docSpace @var bool $isMember @var string $today @var string $tab @var array<string,string> $tabs
 * @var array<string,string> $errors @var array<string,mixed> $old
 */
use App\Modules\Projects\ProjectService;

$id = (int) $project['id'];
$this->layout('layouts/app', ['title' => $project['name'], 'breadcrumbs' => [['Projets', '/projects'], [$project['name'], null]]]);
$open = $project['status'] !== 'done';
$date = static fn (?string $d): string => $d ? date('d/m/Y', strtotime($d)) : '—';
$me = (int) $currentUser['id'];
$historyLabels = ['created' => 'a créé le projet', 'name' => 'nom', 'status' => 'état', 'start' => 'début prévu', 'end' => 'fin prévue', 'lead' => 'chef de projet',
    'member_added' => 'membre ajouté', 'member_removed' => 'membre retiré', 'milestone' => '', 'milestone_due' => 'date de jalon'];
$historyValue = static fn (string $field, ?string $v): string => match ($field) {
    'status' => ProjectService::STATUSES[$v] ?? (string) $v,
    'start', 'end' => $date($v),
    default => (string) ($v ?? '—'),
};
?>
<div class="kb-page-title">
    <div>
        <h1><?= $project['code'] ? '<span class="kb-project-code">' . e($project['code']) . '</span> ' : '' ?><?= e($project['name']) ?></h1>
        <p class="text-secondary m-0">
            <span class="kb-badge <?= ['active' => 'kb-badge-info', 'preparing' => 'kb-badge-muted', 'paused' => 'kb-badge-warn', 'done' => 'kb-badge-ok'][$project['status']] ?>"><?= e(ProjectService::STATUSES[$project['status']]) ?></span>
            Chef de projet : <?= e($project['lead_name']) ?>
            <?php if ($project['start_date'] || $project['end_date']): ?> · <?= e($date($project['start_date'])) ?> → <?= e($date($project['end_date'])) ?><?php endif; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($isMember && $open): ?><a class="btn btn-primary" href="<?= e(url("/tasks/new?project=$id&return=project")) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouvelle tâche</a><?php endif; ?>
        <?php if ($docSpace !== null): ?>
            <a class="btn btn-outline-primary" href="<?= e(url("/documents/spaces/$docSpace")) ?>"><i data-lucide="folder-open" aria-hidden="true"></i> Documents du projet</a>
        <?php elseif ((int) $project['lead_id'] === $me && $project['deleted_at'] === null && can('documents.use')): ?>
            <form method="post" action="<?= e(url("/projects/$id/documents")) ?>"><?= csrf_field() ?><button class="btn btn-outline-primary" type="submit"><i data-lucide="folder-open" aria-hidden="true"></i> Créer les documents du projet</button></form>
        <?php endif; ?>
        <?php if (!$canManage && $canChangeLead): ?><a class="btn btn-outline-primary" href="<?= e(url("/projects/$id/edit")) ?>">Changer de chef de projet</a><?php endif; ?>
        <?php if ($canManage): ?>
            <a class="btn btn-outline-primary" href="<?= e(url("/projects/$id/edit")) ?>"><i data-lucide="pencil" aria-hidden="true"></i> Modifier</a>
            <form method="post" action="<?= e(url("/projects/$id/delete")) ?>" data-confirm="Supprimer ce projet ? Il disparaîtra pour tous ses membres ; ses tâches terminées restent visibles de leurs intéressés, sans projet." data-confirm-action="Supprimer">
                <?= csrf_field() ?><button class="btn btn-outline-danger" type="submit"><i data-lucide="trash-2" aria-hidden="true"></i> Supprimer</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<nav class="kb-tabs kb-tabs-scroll" aria-label="Projet">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= e(url("/projects/$id" . ($key === 'overview' ? '' : "?tab=$key"))) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?><?= $key === 'milestones' ? ' (' . count($milestones) . ')' : '' ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'overview'): /** @var list<array<string,mixed>> $overdue */ ?>
    <div class="row g-4">
        <div class="col-lg-8">
            <section class="card mb-4" aria-labelledby="progress-title">
                <h2 class="card-header h6 m-0" id="progress-title">Avancement</h2>
                <div class="card-body">
                    <?= $this->partial('projects/_progress', ['progress' => $progress]) ?>
                    <?php if ($overdueTasks > 0): ?><p class="text-alert fw-semibold mb-0 mt-2"><?= $overdueTasks ?> tâche(s) en retard</p><?php endif; ?>
                </div>
            </section>
            <?php $next = array_slice(array_values(array_filter($milestones, static fn ($m) => $m['reached_at'] === null)), 0, 4); ?>
            <section class="card mb-4" aria-labelledby="next-title">
                <h2 class="card-header h6 m-0 d-flex justify-content-between align-items-center" id="next-title">Prochains jalons <a class="small fw-normal" href="<?= e(url("/projects/$id?tab=milestones")) ?>">Tous les jalons</a></h2>
                <?php if ($next === []): ?>
                    <p class="card-body text-secondary m-0">Aucun jalon à venir.</p>
                <?php else: ?>
                    <ul class="kb-milestones kb-milestones-compact">
                        <?php foreach ($next as $m): ?>
                            <li class="kb-milestone"><span class="kb-milestone-title"><?= e($m['title']) ?></span><span class="<?= $m['overdue'] ? 'text-alert fw-semibold' : 'text-secondary' ?>"><?= $m['overdue'] ? 'En retard · ' : '' ?><?= e($date($m['due_date'])) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
            <?php if ($overdue !== []): ?>
                <section class="mb-4" aria-labelledby="late-title">
                    <h2 class="kb-task-group text-alert" id="late-title">Tâches en retard</h2>
                    <ul class="kb-tasks kb-tasks-list">
                        <?php foreach ($overdue as $t): ?><?= $this->partial('tasks/_card', ['t' => $t, 'me' => $me, 'back' => "/projects/$id", 'board' => false, 'hideProject' => true]) ?><?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php if ($project['description']): ?>
                <section class="card mb-4" aria-labelledby="pdesc-title">
                    <h2 class="card-header h6 m-0" id="pdesc-title">Description</h2>
                    <div class="card-body kb-prewrap"><?= e($project['description']) ?></div>
                </section>
            <?php endif; ?>
        </div>
        <div class="col-lg-4">
            <section class="card mb-4" aria-labelledby="pinfo-title">
                <h2 class="card-header h6 m-0" id="pinfo-title">Détails</h2>
                <dl class="card-body kb-task-facts m-0">
                    <?php if ($project['client']): ?><dt>Client</dt><dd><?= e($project['client']) ?></dd><?php endif; ?>
                    <?php if ($project['location']): ?><dt>Lieu</dt><dd><?= e($project['location']) ?></dd><?php endif; ?>
                    <dt>Créé par</dt><dd><?= e($project['creator_name'] ?? 'Ancien collaborateur') ?>, <?= e(relative_time((string) $project['created_at'])) ?></dd>
                </dl>
            </section>
            <section class="card mb-4" aria-labelledby="members-title">
                <h2 class="card-header h6 m-0" id="members-title">Membres (<?= count($members) ?>)</h2>
                <ul class="kb-project-members card-body m-0">
                    <?php foreach ($members as $m): ?>
                        <li>
                            <?= avatar($m, 'kb-avatar-sm') ?>
                            <span class="kb-project-member">
                                <a href="<?= e(url("/projects/$id?tab=tasks&assignee=" . (int) $m['id'])) ?>"><?= e($m['first_name'] . ' ' . $m['last_name']) ?></a>
                                <span class="text-secondary small"><?= (int) $m['id'] === (int) $project['lead_id'] ? 'Chef de projet · ' : '' ?><?= (int) $m['open_tasks'] ?> tâche(s) ouverte(s)</span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <details class="card kb-task-history">
                <summary class="card-header">Journal du projet (<?= count($history) ?>)</summary>
                <ol class="card-body m-0">
                    <?php foreach ($history as $h): ?>
                        <li>
                            <span class="text-secondary"><?= e(relative_time((string) $h['created_at'])) ?></span> — <?= e($h['user_name'] ?? 'Système') ?>
                            <?php if ($h['field'] === 'created'): ?> a créé le projet
                            <?php elseif ($h['field'] === 'milestone'): ?> : <?= e($h['new_value']) ?>
                            <?php elseif ($h['field'] === 'member_added'): ?> : membre ajouté, <strong><?= e($h['new_value']) ?></strong>
                            <?php elseif ($h['field'] === 'member_removed'): ?> : membre retiré, <?= e($h['old_value']) ?>
                            <?php else: ?> : <?= e($historyLabels[$h['field']] ?? $h['field']) ?> <?= e($historyValue($h['field'], $h['old_value'])) ?> → <strong><?= e($historyValue($h['field'], $h['new_value'])) ?></strong>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </details>
        </div>
    </div>

<?php elseif ($tab === 'tasks'): /** @var string $mode @var int|null $assignee @var int|null $milestone @var list<array<string,mixed>> $tasks */
    $back = "/projects/$id?" . http_build_query(array_filter(['tab' => 'tasks', 'assignee' => $assignee, 'milestone' => $milestone])); ?>
    <div class="kb-task-toolbar">
        <form method="get" action="<?= e(url("/projects/$id")) ?>" class="kb-task-filter">
            <input type="hidden" name="tab" value="tasks">
            <label class="visually-hidden" for="f-assignee">Responsable</label>
            <select class="form-select" id="f-assignee" name="assignee">
                <option value="">Tous les responsables</option>
                <?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"<?= $assignee === (int) $m['id'] ? ' selected' : '' ?>><?= e($m['first_name'] . ' ' . $m['last_name']) ?></option><?php endforeach; ?>
            </select>
            <?php if ($milestones !== []): ?>
                <label class="visually-hidden" for="f-milestone">Jalon</label>
                <select class="form-select" id="f-milestone" name="milestone">
                    <option value="">Tous les jalons</option>
                    <?php foreach ($milestones as $m): ?><option value="<?= (int) $m['id'] ?>"<?= $milestone === (int) $m['id'] ? ' selected' : '' ?>><?= e($m['title']) ?></option><?php endforeach; ?>
                </select>
            <?php endif; ?>
            <button class="btn btn-outline-primary" type="submit">Filtrer</button>
        </form>
        <div class="btn-group" role="group" aria-label="Affichage">
            <a class="btn btn-sm <?= $mode === 'list' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e(url($back . '&view=list')) ?>"<?= $mode === 'list' ? ' aria-current="true"' : '' ?>><i data-lucide="list" aria-hidden="true"></i> Liste</a>
            <a class="btn btn-sm <?= $mode === 'board' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e(url($back . '&view=board')) ?>"<?= $mode === 'board' ? ' aria-current="true"' : '' ?>><i data-lucide="columns-3" aria-hidden="true"></i> Kanban</a>
        </div>
    </div>
    <?= $this->partial('tasks/_tasks', ['tasks' => $tasks, 'mode' => $mode, 'me' => $me, 'back' => $back, 'today' => $today, 'flat' => false, 'hideProject' => true,
        'empty' => $assignee || $milestone ? 'Aucune tâche ne correspond à ce filtre.' : 'Pas encore de tâche dans ce projet.']) ?>

<?php else: ?>
    <?php if ($milestones === []): ?><div class="kb-empty mb-4"><p class="m-0">Aucun jalon. Les jalons sont les dates repères du projet (fondations coulées, réception…).</p></div><?php endif; ?>
    <ul class="kb-milestones mb-4">
        <?php foreach ($milestones as $m): $mid = (int) $m['id']; ?>
            <li class="kb-milestone<?= $m['reached_at'] !== null ? ' kb-milestone-done' : '' ?>">
                <div class="kb-milestone-body">
                    <span class="kb-milestone-title"><?= e($m['title']) ?></span>
                    <span class="kb-task-meta">
                        <span class="<?= $m['overdue'] ? 'text-alert fw-semibold' : '' ?>"><?= $m['reached_at'] !== null ? 'Atteint · ' : ($m['overdue'] ? 'En retard · ' : '') ?>prévu le <?= e($date($m['due_date'])) ?></span>
                        <a href="<?= e(url("/projects/$id?tab=tasks&milestone=$mid")) ?>"><?= $m['percent'] === null ? 'aucune tâche' : (int) $m['done'] . '/' . (int) $m['total'] . ' tâche(s), ' . (int) $m['percent'] . ' %' ?></a>
                    </span>
                </div>
                <?php if ($canManage && $open): ?>
                    <form method="post" action="<?= e(url("/projects/milestones/$mid/reached")) ?>">
                        <?= csrf_field() ?><input type="hidden" name="reached" value="<?= $m['reached_at'] === null ? '1' : '0' ?>">
                        <button class="btn btn-sm <?= $m['reached_at'] === null ? 'btn-outline-success' : 'btn-outline-secondary' ?>" type="submit" aria-label="<?= $m['reached_at'] === null ? 'Marquer « ' . e($m['title']) . ' » comme atteint' : 'Rouvrir « ' . e($m['title']) . ' »' ?>">
                            <?php if ($m['reached_at'] === null): ?><i data-lucide="flag" aria-hidden="true"></i> Atteint<?php else: ?>Rouvrir<?php endif; ?>
                        </button>
                    </form>
                    <details class="kb-milestone-edit">
                        <summary class="btn btn-light btn-sm" aria-label="Modifier « <?= e($m['title']) ?> »"><i data-lucide="pencil" aria-hidden="true"></i></summary>
                        <div class="kb-milestone-edit-panel">
                            <form method="post" action="<?= e(url("/projects/milestones/$mid")) ?>">
                                <?= csrf_field() ?>
                                <label class="form-label small" for="mt-<?= $mid ?>">Intitulé</label>
                                <input class="form-control" id="mt-<?= $mid ?>" name="title" maxlength="150" required value="<?= e($m['title']) ?>">
                                <label class="form-label small mt-2" for="md-<?= $mid ?>">Date prévue</label>
                                <input class="form-control" type="date" id="md-<?= $mid ?>" name="due" required value="<?= e($m['due_date']) ?>">
                                <button class="btn btn-primary btn-sm mt-2" type="submit">Enregistrer</button>
                            </form>
                            <form method="post" action="<?= e(url("/projects/milestones/$mid/delete")) ?>" data-confirm="Supprimer ce jalon ? Ses tâches restent dans le projet, sans jalon." data-confirm-action="Supprimer">
                                <?= csrf_field() ?><button class="btn btn-outline-danger btn-sm mt-2" type="submit">Supprimer le jalon</button>
                            </form>
                        </div>
                    </details>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($canManage && $open): ?>
        <form method="post" action="<?= e(url("/projects/$id/milestones")) ?>" class="card kb-narrow">
            <div class="card-body">
                <h2 class="h6">Ajouter un jalon</h2>
                <?= csrf_field() ?>
                <div class="row g-3">
                    <div class="col-sm-7">
                        <label class="form-label" for="milestone-title">Intitulé</label>
                        <input class="form-control<?= invalid($errors, 'milestone_title') ?>" id="milestone-title" name="title" maxlength="150" required value="<?= e($old['title'] ?? '') ?>" placeholder="Par exemple : fondations coulées">
                        <?= field_error($errors, 'milestone_title') ?>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label" for="milestone-due">Date prévue</label>
                        <input class="form-control<?= invalid($errors, 'milestone_due') ?>" type="date" id="milestone-due" name="due" required value="<?= e($old['due'] ?? '') ?>">
                        <?= field_error($errors, 'milestone_due') ?>
                    </div>
                </div>
                <button class="btn btn-primary mt-3" type="submit"><i data-lucide="plus" aria-hidden="true"></i> Ajouter</button>
            </div>
        </form>
    <?php endif; ?>
<?php endif; ?>
