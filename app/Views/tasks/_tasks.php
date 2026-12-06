<?php
/**
 * Tâches en liste (regroupée par échéance, ou à plat) ou en Kanban.
 * @var list<array<string,mixed>> $tasks @var string $mode @var int $me @var string $back @var string $today @var string $empty @var bool $flat
 */
use App\Modules\Tasks\TaskService;

// Liste : regroupée par échéance (les terminées récentes à la fin).
$weekEnd = (new DateTimeImmutable($today))->modify('sunday this week')->format('Y-m-d');
$group = static function (array $t) use ($today, $weekEnd): string {
    if ($t['status'] === 'done') { return 'Terminées récemment'; }
    if ($t['due_date'] === null) { return 'Sans échéance'; }
    return match (true) { $t['due_date'] < $today => 'En retard', $t['due_date'] === $today => 'Aujourd\'hui', $t['due_date'] <= $weekEnd => 'Cette semaine', default => 'Plus tard' };
};
?>
<?php if ($mode === 'board'): ?>
    <div class="kb-board" data-task-board data-back="<?= e($back) ?>">
        <?= csrf_field() ?>
        <?php foreach (TaskService::STATUSES as $status => $label): $col = array_values(array_filter($tasks, static fn ($t) => $t['status'] === $status)); ?>
            <section class="kb-board-col" data-status="<?= e($status) ?>" aria-labelledby="col-<?= e($status) ?>">
                <h2 class="kb-board-title" id="col-<?= e($status) ?>"><?= e($label) ?> <span class="kb-board-count"><?= count($col) ?></span></h2>
                <ul class="kb-tasks">
                    <?php foreach ($col as $t): ?><?= $this->partial('tasks/_card', ['t' => $t, 'me' => $me, 'back' => $back, 'board' => true, 'hideProject' => $hideProject ?? false]) ?><?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>
    <p class="text-secondary small mt-2">Glissez une carte par sa poignée vers une autre colonne, ou utilisez « Déplacer ». Les tâches terminées depuis plus de <?= TaskService::DONE_VISIBLE_DAYS ?> jours sont dans « Terminées ».</p>
<?php elseif ($tasks === []): ?>
    <div class="kb-empty"><p class="m-0"><?= e($empty) ?></p></div>
<?php elseif ($flat): ?>
    <ul class="kb-tasks kb-tasks-list">
        <?php foreach ($tasks as $t): ?><?= $this->partial('tasks/_card', ['t' => $t, 'me' => $me, 'back' => $back, 'board' => false, 'hideProject' => $hideProject ?? false]) ?><?php endforeach; ?>
    </ul>
<?php else: $groups = []; foreach ($tasks as $t) { $groups[$group($t)][] = $t; } ?>
    <?php foreach (['En retard', 'Aujourd\'hui', 'Cette semaine', 'Plus tard', 'Sans échéance', 'Terminées récemment'] as $name): if (!isset($groups[$name])) { continue; } ?>
        <h2 class="kb-task-group<?= $name === 'En retard' ? ' text-alert' : '' ?>"><?= e($name) ?> <span class="kb-board-count"><?= count($groups[$name]) ?></span></h2>
        <ul class="kb-tasks kb-tasks-list">
            <?php foreach ($groups[$name] as $t): ?><?= $this->partial('tasks/_card', ['t' => $t, 'me' => $me, 'back' => $back, 'board' => false, 'hideProject' => $hideProject ?? false]) ?><?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
<?php endif; ?>
