<?php
/**
 * @var array<string,mixed>|null $edit @var array<string,mixed> $values @var list<array<string,mixed>> $people
 * @var array<string,string> $errors @var array<string,mixed> $old
 */
use App\Modules\Projects\ProjectService;

$editing = $edit !== null;
$v = $old !== [] ? $old + $values : $values;
$title = $editing ? 'Modifier le projet' : 'Nouveau projet';
$this->layout('layouts/app', ['title' => $title, 'breadcrumbs' => $editing
    ? [['Projets', '/projects'], [$edit['project']['name'], '/projects/' . (int) $edit['project']['id']], ['Modifier', null]]
    : [['Projets', '/projects'], [$title, null]]]);
$canChangeLead = !$editing || $edit['canChangeLead'];
$members = array_map('intval', (array) ($v['members'] ?? []));
$lead = (int) ($v['lead'] ?? 0);
?>
<div class="kb-page-title"><h1><?= e($title) ?></h1></div>
<?php if ($editing && !$edit['canManage']): // créateur du projet : il ne peut que changer de chef de projet ?>
    <form method="post" action="<?= e(url('/projects/' . (int) $edit['project']['id'])) ?>" class="card kb-narrow">
        <div class="card-body">
            <?= csrf_field() ?>
            <p class="text-secondary">Vous avez créé ce projet : vous pouvez en changer le chef. Le reste est géré par le chef de projet.</p>
            <label class="form-label" for="lead">Chef de projet</label>
            <select class="form-select<?= invalid($errors, 'lead') ?>" id="lead" name="lead" required>
                <?php foreach ($people as $p): ?>
                    <option value="<?= (int) $p['id'] ?>"<?= $lead === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'lead') ?>
            <div class="d-flex gap-2 mt-3">
                <button class="btn btn-primary" type="submit">Enregistrer</button>
                <a class="btn btn-light" href="<?= e(url('/projects/' . (int) $edit['project']['id'])) ?>">Annuler</a>
            </div>
        </div>
    </form>
<?php return; endif; ?>
<form method="post" action="<?= e(url($editing ? '/projects/' . (int) $edit['project']['id'] : '/projects')) ?>" class="card kb-narrow">
    <div class="card-body">
        <?= csrf_field() ?>
        <div class="row g-3 mb-3">
            <div class="col-sm-8">
                <label class="form-label" for="name">Nom</label>
                <input class="form-control<?= invalid($errors, 'name') ?>" id="name" name="name" maxlength="150" required value="<?= e($v['name'] ?? '') ?>" placeholder="Par exemple : pont de Sotuba">
                <?= field_error($errors, 'name') ?>
            </div>
            <div class="col-sm-4">
                <label class="form-label" for="code">Code <span class="text-secondary">(facultatif)</span></label>
                <input class="form-control<?= invalid($errors, 'code') ?>" id="code" name="code" maxlength="30" value="<?= e($v['code'] ?? '') ?>" placeholder="N° de chantier">
                <?= field_error($errors, 'code') ?>
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <label class="form-label" for="lead">Chef de projet</label>
                <?php if ($canChangeLead): ?>
                    <select class="form-select<?= invalid($errors, 'lead') ?>" id="lead" name="lead" required>
                        <?php foreach ($people as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"<?= $lead === (int) $p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'lead') ?>
                <?php else: ?>
                    <input type="hidden" name="lead" value="<?= $lead ?>">
                    <p class="form-control-plaintext" id="lead"><?= e($edit['project']['lead_name']) ?></p>
                <?php endif; ?>
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="status">État</label>
                <select class="form-select<?= invalid($errors, 'status') ?>" id="status" name="status">
                    <?php foreach (ProjectService::STATUSES as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= ($v['status'] ?? '') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <label class="form-label" for="start">Début prévu</label>
                <input class="form-control<?= invalid($errors, 'start') ?>" type="date" id="start" name="start" value="<?= e($v['start'] ?? '') ?>">
                <?= field_error($errors, 'start') ?>
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="end">Fin prévue</label>
                <input class="form-control<?= invalid($errors, 'end') ?>" type="date" id="end" name="end" value="<?= e($v['end'] ?? '') ?>">
                <?= field_error($errors, 'end') ?>
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-sm-6">
                <label class="form-label" for="client">Client <span class="text-secondary">(facultatif)</span></label>
                <input class="form-control<?= invalid($errors, 'client') ?>" id="client" name="client" maxlength="150" value="<?= e($v['client'] ?? '') ?>">
                <?= field_error($errors, 'client') ?>
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="location">Lieu <span class="text-secondary">(facultatif)</span></label>
                <input class="form-control<?= invalid($errors, 'location') ?>" id="location" name="location" maxlength="150" value="<?= e($v['location'] ?? '') ?>">
                <?= field_error($errors, 'location') ?>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="description">Description <span class="text-secondary">(facultative)</span></label>
            <textarea class="form-control<?= invalid($errors, 'description') ?>" id="description" name="description" rows="3" maxlength="10000"><?= e($v['description'] ?? '') ?></textarea>
            <?= field_error($errors, 'description') ?>
        </div>
        <fieldset class="mb-3">
            <legend class="form-label fs-6 fw-semibold">Membres <span class="text-secondary fw-normal">(le chef de projet en fait toujours partie)</span></legend>
            <label class="visually-hidden" for="people-filter">Rechercher un collègue</label>
            <input class="form-control mb-2" type="search" id="people-filter" placeholder="Rechercher un collègue" autocomplete="off" data-directory-filter="project-people">
            <div class="kb-chat-people" id="project-people">
                <?php foreach ($people as $p): ?>
                    <label class="kb-check-row" for="m<?= (int) $p['id'] ?>" data-search="<?= e($p['name']) ?>">
                        <input class="form-check-input" type="checkbox" name="members[]" value="<?= (int) $p['id'] ?>" id="m<?= (int) $p['id'] ?>"<?= in_array((int) $p['id'], $members, true) ? ' checked' : '' ?>>
                        <span><?= e($p['name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="text-secondary small mt-2" id="project-people-empty" hidden>Aucun collègue ne correspond.</p>
            <?= field_error($errors, 'members') ?>
        </fieldset>
        <div class="d-flex gap-2">
            <button class="btn btn-primary" type="submit"><?= $editing ? 'Enregistrer' : 'Créer le projet' ?></button>
            <a class="btn btn-light" href="<?= e(url($editing ? '/projects/' . (int) $edit['project']['id'] : '/projects')) ?>">Annuler</a>
        </div>
    </div>
</form>
