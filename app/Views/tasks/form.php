<?php
/**
 * @var array<string,mixed>|null $edit @var array<string,mixed> $values @var list<array<string,mixed>> $people @var array<string,string> $priorities
 * @var array<string,string> $errors @var array<string,mixed> $old
 */
$editing = $edit !== null;
$v = $old !== [] ? $old + $values : $values;
$title = $editing ? 'Modifier la tâche' : 'Nouvelle tâche';
$this->layout('layouts/app', ['title' => $title, 'breadcrumbs' => $editing
    ? [['Tâches', '/tasks'], [$edit['task']['title'], '/tasks/' . (int) $edit['task']['id']], ['Modifier', null]]
    : [['Tâches', '/tasks'], [$title, null]]]);
$canReassign = !$editing || $edit['canReassign'];
/** @var list<array<string,mixed>> $projects */
$projectLabel = static fn (array $p): string => ($p['code'] ? $p['code'] . ' · ' : '') . $p['name'];
$watchers = array_map('intval', (array) ($v['watchers'] ?? []));
?>
<div class="kb-page-title"><h1><?= e($title) ?></h1></div>
<form method="post" action="<?= e(url($editing ? '/tasks/' . (int) $edit['task']['id'] : '/tasks')) ?>" class="card kb-narrow">
    <div class="card-body">
        <?= csrf_field() ?>
        <div class="mb-3">
            <label class="form-label" for="title">Titre</label>
            <input class="form-control<?= invalid($errors, 'title') ?>" id="title" name="title" maxlength="200" required value="<?= e($v['title'] ?? '') ?>" placeholder="Par exemple : commander le ciment pour le chantier de Sotuba">
            <?= field_error($errors, 'title') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="description">Description <span class="text-secondary">(facultative)</span></label>
            <textarea class="form-control<?= invalid($errors, 'description') ?>" id="description" name="description" rows="4" maxlength="10000"><?= e($v['description'] ?? '') ?></textarea>
            <div class="form-text">Visible des seules personnes concernées, jamais dans les notifications.</div>
            <?= field_error($errors, 'description') ?>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <label class="form-label" for="assignee">Responsable</label>
                <?php if ($canReassign): ?>
                    <select class="form-select<?= invalid($errors, 'assignee') ?>" id="assignee" name="assignee" required>
                        <?php foreach ($people as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"<?= (string) ($v['assignee'] ?? '') === (string) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?><?= (int) $p['id'] === (int) $currentUser['id'] ? ' (moi)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'assignee') ?>
                <?php else: ?>
                    <p class="form-control-plaintext" id="assignee"><?= e($edit['task']['assignee_name']) ?></p>
                    <div class="form-text">Seuls le créateur de la tâche et le chef de projet changent de responsable.</div>
                <?php endif; ?>
            </div>
            <div class="col-sm-3">
                <label class="form-label" for="due">Échéance</label>
                <input class="form-control<?= invalid($errors, 'due') ?>" type="date" id="due" name="due" value="<?= e($v['due'] ?? '') ?>">
                <?= field_error($errors, 'due') ?>
            </div>
            <div class="col-sm-3">
                <label class="form-label" for="priority">Priorité</label>
                <select class="form-select<?= invalid($errors, 'priority') ?>" id="priority" name="priority">
                    <?php foreach ($priorities as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= ($v['priority'] ?? 'normal') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?php if ($projects !== [] && $canReassign): // rattacher à un projet : créateur et chef de projet ?>
            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label class="form-label" for="project">Projet <span class="text-secondary">(facultatif)</span></label>
                    <select class="form-select<?= invalid($errors, 'project') ?>" id="project" name="project">
                        <option value="">Aucun projet</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"<?= (string) ($v['project'] ?? '') === (string) $p['id'] ? ' selected' : '' ?>><?= e($projectLabel($p)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Le responsable devient membre du projet s'il ne l'est pas.</div>
                    <?= field_error($errors, 'project') ?>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="milestone">Jalon <span class="text-secondary">(du même projet)</span></label>
                    <select class="form-select<?= invalid($errors, 'milestone') ?>" id="milestone" name="milestone">
                        <option value="">Aucun jalon</option>
                        <?php foreach ($projects as $p): if ($p['milestones'] === []) { continue; } ?>
                            <optgroup label="<?= e($projectLabel($p)) ?>">
                                <?php foreach ($p['milestones'] as $m): ?>
                                    <option value="<?= (int) $m['id'] ?>"<?= (string) ($v['milestone'] ?? '') === (string) $m['id'] ? ' selected' : '' ?>><?= e($m['title']) ?> (<?= e(date('d/m/Y', strtotime((string) $m['due_date']))) ?>)</option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'milestone') ?>
                </div>
            </div>
        <?php endif; ?>
        <?php if (!$editing && ($v['return'] ?? '') === 'project'): ?><input type="hidden" name="return" value="project"><?php endif; ?>
        <fieldset class="mb-3">
            <legend class="form-label fs-6 fw-semibold">Observateurs <span class="text-secondary fw-normal">(tenus informés des commentaires)</span></legend>
            <label class="visually-hidden" for="people-filter">Rechercher un collègue</label>
            <input class="form-control mb-2" type="search" id="people-filter" placeholder="Rechercher un collègue" autocomplete="off" data-directory-filter="task-people">
            <div class="kb-chat-people kb-chat-people-sm" id="task-people">
                <?php foreach ($people as $p): if ((int) $p['id'] === (int) $currentUser['id']) { continue; } ?>
                    <label class="kb-check-row" for="w<?= (int) $p['id'] ?>" data-search="<?= e($p['name']) ?>">
                        <input class="form-check-input" type="checkbox" name="watchers[]" value="<?= (int) $p['id'] ?>" id="w<?= (int) $p['id'] ?>"<?= in_array((int) $p['id'], $watchers, true) ? ' checked' : '' ?>>
                        <span><?= e($p['name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="text-secondary small mt-2" id="task-people-empty" hidden>Aucun collègue ne correspond.</p>
            <?= field_error($errors, 'watchers') ?>
        </fieldset>
        <div class="d-flex gap-2">
            <button class="btn btn-primary" type="submit"><?= $editing ? 'Enregistrer' : 'Créer la tâche' ?></button>
            <a class="btn btn-light" href="<?= e(url($editing ? '/tasks/' . (int) $edit['task']['id'] : '/tasks')) ?>">Annuler</a>
        </div>
    </div>
</form>
