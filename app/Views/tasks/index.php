<?php
/**
 * @var array<string,string> $tabs @var string $tab @var string $mode @var bool $meetingOnly @var list<array<string,mixed>> $tasks @var string $today
 */
use App\Modules\Tasks\TaskService;

$this->layout('layouts/app', ['title' => 'Tâches', 'breadcrumbs' => [['Tâches', null]]]);
$me = (int) $currentUser['id'];
$query = static fn (array $p): string => '/tasks?' . http_build_query($p);
$back = $query(array_filter(['tab' => $tab, 'source' => $meetingOnly ? 'meeting' : null]));
$empty = ['mine' => 'Rien à faire pour le moment.', 'delegated' => 'Vous n\'avez confié aucune tâche en cours.', 'team' => 'Aucune tâche en cours dans votre équipe.', 'done' => 'Aucune tâche terminée.'][$tab];
// Liste : regroupée par échéance (les terminées récentes à la fin).
$weekEnd = (new DateTimeImmutable($today))->modify('sunday this week')->format('Y-m-d');
$group = static function (array $t) use ($today, $weekEnd): string {
    if ($t['status'] === 'done') { return 'Terminées récemment'; }
    if ($t['due_date'] === null) { return 'Sans échéance'; }
    return match (true) { $t['due_date'] < $today => 'En retard', $t['due_date'] === $today => 'Aujourd\'hui', $t['due_date'] <= $weekEnd => 'Cette semaine', default => 'Plus tard' };
};
?>
<div class="kb-page-title">
    <h1>Tâches</h1>
    <a class="btn btn-primary" href="<?= e(url('/tasks/new')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouvelle tâche</a>
</div>
<nav class="kb-tabs kb-tabs-scroll" aria-label="Tâches">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= e(url($query(['tab' => $key]))) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<div class="kb-task-toolbar">
    <?php if ($meetingOnly): ?>
        <p class="m-0">Tâches issues de réunions · <a href="<?= e(url($query(['tab' => $tab]))) ?>">voir toutes les tâches</a></p>
    <?php else: ?><span></span><?php endif; ?>
    <?php if ($tab !== 'done'): ?>
        <div class="btn-group" role="group" aria-label="Affichage">
            <a class="btn btn-sm <?= $mode === 'list' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e(url($back . '&view=list')) ?>"<?= $mode === 'list' ? ' aria-current="true"' : '' ?>><i data-lucide="list" aria-hidden="true"></i> Liste</a>
            <a class="btn btn-sm <?= $mode === 'board' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e(url($back . '&view=board')) ?>"<?= $mode === 'board' ? ' aria-current="true"' : '' ?>><i data-lucide="columns-3" aria-hidden="true"></i> Kanban</a>
        </div>
    <?php endif; ?>
</div>
<?php if ($mode === 'board'): ?>
    <div class="kb-board" data-task-board data-back="<?= e($back) ?>">
        <?= csrf_field() ?>
        <?php foreach (TaskService::STATUSES as $status => $label): $col = array_values(array_filter($tasks, static fn ($t) => $t['status'] === $status)); ?>
            <section class="kb-board-col" data-status="<?= e($status) ?>" aria-labelledby="col-<?= e($status) ?>">
                <h2 class="kb-board-title" id="col-<?= e($status) ?>"><?= e($label) ?> <span class="kb-board-count"><?= count($col) ?></span></h2>
                <ul class="kb-tasks">
                    <?php foreach ($col as $t): ?><?= $this->partial('tasks/_card', ['t' => $t, 'me' => $me, 'back' => $back, 'board' => true]) ?><?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>
    <p class="text-secondary small mt-2">Glissez une carte par sa poignée vers une autre colonne, ou utilisez « Déplacer ». Les tâches terminées depuis plus de <?= TaskService::DONE_VISIBLE_DAYS ?> jours sont dans « Terminées ».</p>
<?php elseif ($tasks === []): ?>
    <div class="kb-empty"><p class="m-0"><?= e($empty) ?></p></div>
<?php elseif ($tab === 'done'): ?>
    <ul class="kb-tasks kb-tasks-list">
        <?php foreach ($tasks as $t): ?><?= $this->partial('tasks/_card', ['t' => $t, 'me' => $me, 'back' => $back, 'board' => false]) ?><?php endforeach; ?>
    </ul>
<?php else: $groups = []; foreach ($tasks as $t) { $groups[$group($t)][] = $t; } ?>
    <?php foreach (['En retard', 'Aujourd\'hui', 'Cette semaine', 'Plus tard', 'Sans échéance', 'Terminées récemment'] as $name): if (!isset($groups[$name])) { continue; } ?>
        <h2 class="kb-task-group<?= $name === 'En retard' ? ' text-alert' : '' ?>"><?= e($name) ?> <span class="kb-board-count"><?= count($groups[$name]) ?></span></h2>
        <ul class="kb-tasks kb-tasks-list">
            <?php foreach ($groups[$name] as $t): ?><?= $this->partial('tasks/_card', ['t' => $t, 'me' => $me, 'back' => $back, 'board' => false]) ?><?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
<?php endif; ?>
