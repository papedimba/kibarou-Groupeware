<?php
/**
 * @var array<string,mixed> $task @var list<array<string,mixed>> $watchers @var list<array<string,mixed>> $comments @var list<array<string,mixed>> $history
 * @var bool $canEdit @var bool $isCreator @var bool $canComment @var string $today @var array<string,string> $errors @var array<string,mixed> $old
 */
use App\Modules\Tasks\TaskService;

$id = (int) $task['id'];
$this->layout('layouts/app', ['title' => $task['title'], 'breadcrumbs' => [['Tâches', '/tasks'], [$task['title'], null]]]);
$overdue = $task['status'] !== 'done' && $task['due_date'] !== null && $task['due_date'] < $today;
$date = static fn (?string $d): string => $d ? date('d/m/Y', strtotime($d)) : 'aucune';
$fieldLabels = ['created' => 'a créé la tâche', 'status' => 'état', 'assignee' => 'responsable', 'due' => 'échéance', 'priority' => 'priorité', 'title' => 'titre', 'meeting' => '', 'project' => 'projet'];
$value = static fn (string $field, ?string $v): string => match ($field) {
    'status' => TaskService::STATUSES[$v] ?? (string) $v,
    'priority' => TaskService::PRIORITIES[$v] ?? (string) $v,
    'due' => $date($v),
    default => (string) ($v ?? '—'),
};
?>
<div class="kb-page-title">
    <div>
        <h1><?= e($task['title']) ?></h1>
        <p class="text-secondary m-0">
            <span class="kb-badge <?= $task['status'] === 'done' ? 'kb-badge-ok' : 'kb-badge-info' ?>"><?= e(TaskService::STATUSES[$task['status']]) ?></span>
            <?php if ($task['priority'] !== 'normal'): ?><span class="kb-badge <?= $task['priority'] === 'urgent' ? 'kb-badge-warn' : 'kb-badge-info' ?>">Priorité <?= e(mb_strtolower(TaskService::PRIORITIES[$task['priority']])) ?></span><?php endif; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canEdit): ?><a class="btn btn-outline-primary" href="<?= e(url("/tasks/$id/edit")) ?>"><i data-lucide="pencil" aria-hidden="true"></i> Modifier</a><?php endif; ?>
        <?php if ($isCreator): ?>
            <form method="post" action="<?= e(url("/tasks/$id/delete")) ?>" data-confirm="Supprimer cette tâche ? Elle disparaîtra pour tout le monde." data-confirm-action="Supprimer">
                <?= csrf_field() ?><button class="btn btn-outline-danger" type="submit"><i data-lucide="trash-2" aria-hidden="true"></i> Supprimer</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <?php if ($canEdit): ?>
            <form method="post" action="<?= e(url("/tasks/$id/status")) ?>" class="kb-task-states mb-3" aria-label="Changer l'état">
                <?= csrf_field() ?>
                <?php foreach (TaskService::STATUSES as $key => $label): ?>
                    <button class="btn <?= $task['status'] === $key ? 'btn-primary' : 'btn-outline-primary' ?>" type="submit" name="status" value="<?= e($key) ?>"<?= $task['status'] === $key ? ' aria-pressed="true" disabled' : ' aria-pressed="false"' ?>>
                        <?php if ($key === 'done'): ?><i data-lucide="check" aria-hidden="true"></i> <?php endif; ?><?= e($label) ?>
                    </button>
                <?php endforeach; ?>
            </form>
        <?php endif; ?>
        <section class="card mb-4" aria-labelledby="desc-title">
            <h2 class="card-header h6 m-0" id="desc-title">Description</h2>
            <div class="card-body kb-prewrap"><?= $task['description'] !== null ? e($task['description']) : '<span class="text-secondary">Pas de description.</span>' ?></div>
        </section>

        <section class="card mb-4" id="comments" aria-labelledby="comments-title">
            <h2 class="card-header h6 m-0" id="comments-title">Commentaires (<?= count($comments) ?>)</h2>
            <div class="card-body">
                <?php if ($comments === []): ?><p class="text-secondary">Aucun commentaire.</p><?php endif; ?>
                <ol class="kb-comments">
                    <?php foreach ($comments as $c): ?>
                        <li class="kb-comment">
                            <?= avatar(['id' => $c['user_id'], 'first_name' => $c['first_name'] ?? '?', 'last_name' => $c['last_name'] ?? '', 'avatar_path' => $c['avatar_path'] ?? null], 'kb-avatar-sm') ?>
                            <div class="kb-comment-body">
                                <p class="kb-comment-head"><strong><?= e(trim(($c['first_name'] ?? 'Ancien') . ' ' . ($c['last_name'] ?? 'collaborateur'))) ?></strong> <span class="text-secondary"><?= e(relative_time((string) $c['created_at'])) ?></span></p>
                                <?php if ($c['body'] !== ''): ?><p class="kb-prewrap m-0"><?= e($c['body']) ?></p><?php endif; ?>
                                <?php if ($c['attachments'] !== []): ?>
                                    <ul class="kb-task-files">
                                        <?php foreach ($c['attachments'] as $a): $url = url('/tasks/attachments/' . (int) $a['id']); ?>
                                            <li>
                                                <?php if ($a['kind'] === 'image'): ?>
                                                    <a href="<?= e($url) ?>" target="_blank" rel="noopener"><img src="<?= e(url('/tasks/attachments/' . (int) $a['id'] . '/thumb')) ?>" alt="<?= e($a['original_name']) ?>" loading="lazy" width="<?= (int) ($a['width'] ?: 160) ?>" height="<?= (int) ($a['height'] ?: 120) ?>"></a>
                                                <?php else: ?>
                                                    <a class="btn btn-light btn-sm" href="<?= e($url) ?>"><i data-lucide="file-down" aria-hidden="true"></i> <?= e($a['original_name']) ?></a>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if (!$canComment): ?>
                    <p class="text-secondary mt-3 mb-0">Vous consultez ce projet en lecture seule.</p>
                <?php else: ?>
                <form method="post" action="<?= e(url("/tasks/$id/comments")) ?>" enctype="multipart/form-data" id="comment" class="mt-3">
                    <?= csrf_field() ?>
                    <label class="form-label" for="body">Ajouter un commentaire</label>
                    <textarea class="form-control<?= invalid($errors, 'body') ?>" id="body" name="body" rows="3" maxlength="5000"><?= e($old['body'] ?? '') ?></textarea>
                    <?= field_error($errors, 'body') ?>
                    <label class="form-label mt-2" for="files">Pièces jointes <span class="text-secondary">(<?= TaskService::MAX_FILES ?> au plus : photos, PDF, Word, Excel)</span></label>
                    <input class="form-control<?= invalid($errors, 'files') ?>" type="file" id="files" name="files[]" multiple accept="image/*,.pdf,.docx,.xlsx">
                    <?= field_error($errors, 'files') ?>
                    <button class="btn btn-primary mt-3" type="submit"><i data-lucide="send" aria-hidden="true"></i> Publier</button>
                </form>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="col-lg-4">
        <section class="card mb-4" aria-labelledby="info-title">
            <h2 class="card-header h6 m-0" id="info-title">Détails</h2>
            <dl class="card-body kb-task-facts m-0">
                <dt>Responsable</dt><dd><?= e($task['assignee_name']) ?></dd>
                <dt>Échéance</dt><dd class="<?= $overdue ? 'text-alert fw-semibold' : '' ?>"><?= e($date($task['due_date'])) ?><?= $overdue ? ' · en retard' : '' ?></dd>
                <dt>Créée par</dt><dd><?= e($task['creator_name'] ?? 'Ancien collaborateur') ?>, <?= e(relative_time((string) $task['created_at'])) ?></dd>
                <?php if ($task['project_id'] !== null): ?>
                    <dt>Projet</dt>
                    <dd><a href="<?= e(url('/projects/' . (int) $task['project_id'])) ?>"><?= e(($task['project_code'] ? $task['project_code'] . ' · ' : '') . $task['project_name']) ?></a><?= $task['milestone_title'] ? ' · jalon « ' . e($task['milestone_title']) . ' »' : '' ?></dd>
                <?php endif; ?>
                <?php if ($task['event_id'] !== null): ?>
                    <dt>Origine</dt>
                    <dd>Réunion : <?php if ((int) $task['can_open_event'] === 1): ?><a href="<?= e(url('/meetings/' . (int) $task['event_id'])) ?>"><?= e($task['event_title']) ?></a><?php else: ?><?= e($task['event_title'] ?? '—') ?><?php endif; ?></dd>
                <?php endif; ?>
                <dt>Observateurs</dt>
                <dd><?= $watchers === [] ? '<span class="text-secondary">Aucun</span>' : e(implode(', ', array_map(static fn ($w) => $w['first_name'] . ' ' . $w['last_name'], $watchers))) ?></dd>
            </dl>
        </section>
        <details class="card kb-task-history">
            <summary class="card-header">Historique (<?= count($history) ?>)</summary>
            <ol class="card-body m-0">
                <?php foreach ($history as $h): ?>
                    <li>
                        <span class="text-secondary"><?= e(relative_time((string) $h['created_at'])) ?></span> —
                        <?php if ($h['field'] === 'created'): ?>
                            <?= e($h['user_name'] ?? 'Système') ?> a créé la tâche
                        <?php elseif ($h['field'] === 'meeting'): ?>
                            <?= e($h['old_value']) ?>
                        <?php else: ?>
                            <?= e($h['user_name'] ?? 'Système') ?> : <?= e($fieldLabels[$h['field']] ?? $h['field']) ?> <?= e($value($h['field'], $h['old_value'])) ?> → <strong><?= e($value($h['field'], $h['new_value'])) ?></strong>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </details>
    </div>
</div>
