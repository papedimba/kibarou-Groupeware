<?php
/**
 * @var list<array<string,mixed>> $projects @var int|null $projectId
 * @var array<string,string> $tabs @var array<string,int> $tabCounts @var string $due @var list<array<string,mixed>> $counters
 * @var string $tab @var string $mode @var bool $meetingOnly @var list<array<string,mixed>> $tasks @var string $today
 */
use App\Modules\Tasks\TaskService;

$this->layout('layouts/app', ['title' => 'Tâches', 'breadcrumbs' => [['Tâches', null]]]);
$me = (int) $currentUser['id'];
$query = static fn (array $p): string => '/tasks?' . http_build_query($p);
$back = $query(array_filter(['tab' => $tab, 'source' => $meetingOnly ? 'meeting' : null, 'project' => $projectId]));
$empty = ['mine' => 'Rien à faire pour le moment.', 'delegated' => 'Vous n\'avez confié aucune tâche en cours.', 'team' => 'Aucune tâche en cours dans votre équipe.', 'done' => 'Aucune tâche terminée.'][$tab];
?>
<div class="kb-page-title kb-band">
    <div><h1>Tâches</h1><p class="kb-band-lead">Ce que vous avez à faire, ce que vous avez confié, et où en est votre équipe.</p></div>
    <a class="btn btn-primary" href="<?= e(url('/tasks/new')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouvelle tâche</a>
    <?= $this->partial('partials/counters', ['counters' => $counters]) ?>
</div>
<nav class="kb-tabs kb-tabs-scroll" aria-label="Tâches">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= e(url($query(array_filter(['tab' => $key, 'project' => $projectId])))) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?><?= isset($tabCounts[$key]) ? '<span class="kb-tab-n">(' . (int) $tabCounts[$key] . ')</span>' : '' ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($due !== ''): ?>
    <p class="kb-filter-note"><span class="kb-badge kb-badge-warn"><?= $due === 'late' ? 'En retard' : 'À faire aujourd\'hui' ?></span> <a href="<?= e(url('/tasks')) ?>">Voir toutes mes tâches</a></p>
<?php endif; ?>
<div class="kb-task-toolbar">
    <?php if ($meetingOnly): ?>
        <p class="m-0">Tâches issues de réunions · <a href="<?= e(url($query(['tab' => $tab]))) ?>">voir toutes les tâches</a></p>
    <?php elseif ($projects !== []): ?>
        <form method="get" action="<?= e(url('/tasks')) ?>" class="kb-task-filter">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <label class="visually-hidden" for="filter-project">Projet</label>
            <select class="form-select" id="filter-project" name="project">
                <option value="">Tous les projets</option>
                <?php foreach ($projects as $p): ?>
                    <option value="<?= (int) $p['id'] ?>"<?= $projectId === (int) $p['id'] ? ' selected' : '' ?>><?= e(($p['code'] ? $p['code'] . ' · ' : '') . $p['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-outline-primary" type="submit">Filtrer</button>
        </form>
    <?php else: ?><span></span><?php endif; ?>
    <?php if ($tab !== 'done'): ?>
        <div class="btn-group" role="group" aria-label="Affichage">
            <a class="btn btn-sm <?= $mode === 'list' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e(url($back . '&view=list')) ?>"<?= $mode === 'list' ? ' aria-current="true"' : '' ?>><i data-lucide="list" aria-hidden="true"></i> Liste</a>
            <a class="btn btn-sm <?= $mode === 'board' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e(url($back . '&view=board')) ?>"<?= $mode === 'board' ? ' aria-current="true"' : '' ?>><i data-lucide="columns-3" aria-hidden="true"></i> Kanban</a>
        </div>
    <?php endif; ?>
</div>
<?= $this->partial('tasks/_tasks', ['tasks' => $tasks, 'mode' => $mode, 'me' => $me, 'back' => $back, 'today' => $today, 'empty' => $empty, 'flat' => $tab === 'done']) ?>
