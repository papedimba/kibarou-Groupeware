<?php
/**
 * Éditeur sans JavaScript : 10 lignes de champs et 4 lignes d'étapes ; une ligne sans libellé est ignorée.
 * @var array<string,mixed> $type @var array<int,string> $people @var array<string,string> $errors @var array<string,mixed> $old
 */
use App\Modules\Workflows\WorkflowService as W;

$new = (int) $type['id'] === 0;
$title = $new ? 'Nouveau type de demande' : 'Type : ' . $type['name'];
$this->layout('layouts/app', ['title' => $title, 'breadcrumbs' => [['Administration', '/admin'], ['Types de demande', '/admin/workflow-types'], [$new ? 'Nouveau' : $type['name'], null]]]);
$v = $old !== [] ? $old + ['is_leave' => 0, 'is_active' => 0] : $type;
$fields = array_values((array) ($old['fields'] ?? array_map(static fn ($f) => $f + ['options' => []], $type['fields'])));
$steps = array_values((array) ($old['steps'] ?? $type['steps']));
?>
<div class="kb-page-title"><h1><?= e($title) ?></h1></div>
<form method="post" action="<?= e(url($new ? '/admin/workflow-types' : '/admin/workflow-types/' . (int) $type['id'])) ?>" class="card card-body kb-wf-typeform">
    <?= csrf_field() ?>
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label" for="name">Nom</label>
            <input class="form-control<?= invalid($errors, 'name') ?>" id="name" name="name" maxlength="80" required value="<?= e((string) ($v['name'] ?? '')) ?>">
            <?= field_error($errors, 'name') ?>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="icon">Icône</label>
            <select class="form-select" id="icon" name="icon">
                <?php foreach (W::ICONS as $i): ?><option<?= ($v['icon'] ?? '') === $i ? ' selected' : '' ?>><?= e($i) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <label class="form-label" for="description">Description (facultative)</label>
            <input class="form-control" id="description" name="description" maxlength="255" value="<?= e((string) ($v['description'] ?? '')) ?>">
        </div>
    </div>

    <fieldset class="mb-4">
        <legend class="h6">Champs du formulaire</legend>
        <p class="form-text">Pour une liste de choix, séparez les choix par « ; ». Laissez le libellé vide pour ne pas utiliser une ligne.</p>
        <?php if (isset($errors['fields'])): ?><p class="text-danger small"><?= e($errors['fields']) ?></p><?php endif; ?>
        <?php for ($i = 0; $i < W::MAX_FIELDS; $i++): $f = $fields[$i] ?? []; $opts = is_array($f['options'] ?? null) ? implode(' ; ', $f['options']) : (string) ($f['options'] ?? ''); ?>
            <div class="kb-wf-row">
                <input type="hidden" name="fields[<?= $i ?>][key]" value="<?= e((string) ($f['key'] ?? '')) ?>">
                <div><label class="form-label small" for="fl<?= $i ?>">Libellé <?= $i + 1 ?></label><input class="form-control" id="fl<?= $i ?>" name="fields[<?= $i ?>][label]" maxlength="80" value="<?= e((string) ($f['label'] ?? '')) ?>"></div>
                <div><label class="form-label small" for="ft<?= $i ?>">Type</label><select class="form-select" id="ft<?= $i ?>" name="fields[<?= $i ?>][type]">
                    <?php foreach (W::FIELD_TYPES as $k => $label): ?><option value="<?= $k ?>"<?= ($f['type'] ?? 'text') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select></div>
                <div><label class="form-label small" for="fo<?= $i ?>">Choix</label><input class="form-control" id="fo<?= $i ?>" name="fields[<?= $i ?>][options]" value="<?= e($opts) ?>"></div>
                <label class="kb-check-row"><input class="form-check-input" type="checkbox" name="fields[<?= $i ?>][required]" value="1"<?= !empty($f['required']) ? ' checked' : '' ?>> Obligatoire</label>
            </div>
        <?php endfor; ?>
    </fieldset>

    <fieldset class="mb-4">
        <legend class="h6">Étapes de validation (dans l'ordre)</legend>
        <p class="form-text">« Jours ouvrés minimum » : l'étape n'est demandée que si la période de la demande compte au moins ce nombre de jours ouvrés (0 = toujours).</p>
        <?php if (isset($errors['steps'])): ?><p class="text-danger small"><?= e($errors['steps']) ?></p><?php endif; ?>
        <?php for ($i = 0; $i < W::MAX_STEPS; $i++): $s = $steps[$i] ?? []; ?>
            <div class="kb-wf-row">
                <div><label class="form-label small" for="sl<?= $i ?>">Étape <?= $i + 1 ?></label><input class="form-control" id="sl<?= $i ?>" name="steps[<?= $i ?>][label]" maxlength="80" value="<?= e((string) ($s['label'] ?? '')) ?>"></div>
                <div><label class="form-label small" for="sa<?= $i ?>">Validée par</label><select class="form-select" id="sa<?= $i ?>" name="steps[<?= $i ?>][approver]">
                    <?php foreach (W::APPROVERS as $k => $label): ?><option value="<?= $k ?>"<?= ($s['approver'] ?? 'manager') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select></div>
                <div><label class="form-label small" for="su<?= $i ?>">Personne (si nommée)</label><select class="form-select" id="su<?= $i ?>" name="steps[<?= $i ?>][user_id]">
                    <option value="">—</option>
                    <?php foreach ($people as $pid => $name): ?><option value="<?= (int) $pid ?>"<?= (int) ($s['user_id'] ?? 0) === (int) $pid ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                </select></div>
                <div><label class="form-label small" for="sm<?= $i ?>">Jours ouvrés minimum</label><input class="form-control" type="number" min="0" max="60" id="sm<?= $i ?>" name="steps[<?= $i ?>][min_days]" value="<?= (int) ($s['min_days'] ?? 0) ?>"></div>
            </div>
        <?php endfor; ?>
    </fieldset>

    <div class="mb-3">
        <label class="form-label" for="notify">Personne prévenue quand la demande est approuvée (facultatif)</label>
        <select class="form-select<?= invalid($errors, 'notify_user_id') ?>" id="notify" name="notify_user_id">
            <option value="">Personne</option>
            <?php foreach ($people as $pid => $name): ?><option value="<?= (int) $pid ?>"<?= (int) ($v['notify_user_id'] ?? 0) === (int) $pid ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
        </select>
        <?= field_error($errors, 'notify_user_id') ?>
    </div>
    <label class="kb-check-row"><input class="form-check-input" type="checkbox" name="is_leave" value="1"<?= !empty($v['is_leave']) ? ' checked' : '' ?>> Congé : une fois approuvée, met le statut « Congé » dans l'annuaire pour la période</label>
    <?php if (isset($errors['is_leave'])): ?><p class="text-danger small m-0"><?= e($errors['is_leave']) ?></p><?php endif; ?>
    <label class="kb-check-row mb-3"><input class="form-check-input" type="checkbox" name="is_active" value="1"<?= !empty($v['is_active']) ? ' checked' : '' ?>> Actif (proposé dans « Nouvelle demande »)</label>
    <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-primary" type="submit">Enregistrer</button>
        <a class="btn btn-link" href="<?= e(url('/admin/workflow-types')) ?>">Annuler</a>
    </div>
</form>
