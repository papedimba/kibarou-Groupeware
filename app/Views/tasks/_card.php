<?php
/** Carte de tâche (liste ou Kanban). @var array<string,mixed> $t @var int $me @var string $back @var bool $board */
use App\Modules\Tasks\TaskService;

$id = (int) $t['id'];
$editable = (int) $t['assignee_id'] === $me || (int) $t['created_by'] === $me || (int) ($t['project_lead_id'] ?? 0) === $me;
$done = $t['status'] === 'done';
?>
<li class="kb-task<?= $done ? ' kb-task-done' : '' ?>" data-task-id="<?= $id ?>"<?= $editable && $board ? ' data-task-editable' : '' ?>>
    <?php if ($editable && $board): ?><span class="kb-task-grip" aria-hidden="true" title="Glisser vers une autre colonne"><i data-lucide="grip-vertical"></i></span><?php endif; ?>
    <div class="kb-task-body">
        <a class="kb-task-title" href="<?= e(url('/tasks/' . $id)) ?>"><?= e($t['title']) ?></a>
        <span class="kb-task-meta">
            <?= avatar(['id' => $t['assignee_id'], 'first_name' => $t['first_name'], 'last_name' => $t['last_name'], 'avatar_path' => $t['avatar_path']], 'kb-avatar-xs') ?>
            <span><?= e($t['assignee_name']) ?></span>
            <?php if ($t['due_date'] !== null): ?>
                <span class="<?= (int) $t['overdue'] === 1 ? 'text-alert fw-semibold' : '' ?>"><?= (int) $t['overdue'] === 1 ? 'En retard · ' : '' ?><?= e(date('d/m', strtotime((string) $t['due_date']))) ?></span>
            <?php endif; ?>
            <?php if ($t['priority'] !== 'normal'): ?><span class="kb-badge <?= $t['priority'] === 'urgent' ? 'kb-badge-warn' : 'kb-badge-info' ?>"><?= e(TaskService::PRIORITIES[$t['priority']]) ?></span><?php endif; ?>
            <?php if (!$board): ?><span class="kb-badge kb-badge-muted"><?= e(TaskService::STATUSES[$t['status']]) ?></span><?php endif; ?>
            <?php if (!empty($t['project_name']) && empty($hideProject)): ?><span class="kb-task-project" title="Projet"><i data-lucide="folder-kanban" aria-hidden="true"></i> <?= e($t['project_code'] ?: $t['project_name']) ?></span><?php endif; ?>
            <?php if ($t['source'] === 'meeting'): ?><span title="Issue d'une réunion"><i data-lucide="clipboard-list" aria-hidden="true"></i><span class="visually-hidden">Issue d'une réunion</span></span><?php endif; ?>
            <?php if ((int) $t['comment_count'] > 0): ?><span><i data-lucide="message-square" aria-hidden="true"></i> <?= (int) $t['comment_count'] ?><span class="visually-hidden"> commentaire(s)</span></span><?php endif; ?>
        </span>
    </div>
    <?php if ($editable): ?>
        <details class="kb-task-move">
            <summary class="btn btn-light btn-sm" aria-label="Déplacer « <?= e($t['title']) ?> »"><i data-lucide="move-right" aria-hidden="true"></i><span class="kb-task-move-label">Déplacer</span></summary>
            <form method="post" action="<?= e(url('/tasks/' . $id . '/status')) ?>" class="kb-task-move-menu">
                <?= csrf_field() ?>
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <?php foreach (TaskService::STATUSES as $key => $label): ?>
                    <button class="btn btn-light btn-sm" type="submit" name="status" value="<?= e($key) ?>"<?= $key === $t['status'] ? ' hidden' : '' ?>><?= e($label) ?></button>
                <?php endforeach; ?>
            </form>
        </details>
    <?php endif; ?>
</li>
