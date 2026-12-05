<?php
/** @var array<string,mixed> $event @var array<string,mixed> $meeting @var list<array<string,mixed>> $items @var list<array<string,mixed>> $participants @var array<string,string> $errors @var array<string,mixed> $old */
$id = (int) $event['id'];
$this->layout('layouts/app', ['title' => 'Ordre du jour', 'breadcrumbs' => [['Réunions', '/meetings'], [$event['title'], "/meetings/$id"], ['Ordre du jour', null]]]);
$rows = $old !== [] ? array_values(array_filter((array) ($old['items'] ?? []), 'is_array'))
    : array_map(static fn ($i) => ['id' => $i['id'], 'title' => $i['title'], 'duration' => $i['duration_minutes'], 'presenter' => $i['presenter_id']], $items);
$rows = array_merge($rows, array_fill(0, 3, ['title' => '', 'duration' => '', 'presenter' => '']));
$version = $old['version'] ?? $meeting['version'];
?>
<div class="kb-page-title"><h1>Ordre du jour — <?= e($event['title']) ?></h1></div>
<?php if (isset($errors['version'])): ?><div class="alert alert-danger" role="alert"><?= e($errors['version']) ?></div><?php endif; ?>
<?php if (isset($errors['items'])): ?><div class="alert alert-danger" role="alert"><?= e($errors['items']) ?></div><?php endif; ?>
<form method="post" action="<?= e(url("/meetings/$id/agenda")) ?>" class="card">
    <?= csrf_field() ?>
    <input type="hidden" name="version" value="<?= (int) $version ?>">
    <div class="card-body">
        <p class="small text-secondary">Videz l'intitulé d'un point pour le retirer. Changez les numéros pour réordonner.</p>
        <?php foreach ($rows as $i => $row): ?>
            <fieldset class="kb-agenda-row">
                <legend class="visually-hidden">Point <?= $i + 1 ?></legend>
                <?php if (!empty($row['id'])): ?><input type="hidden" name="items[<?= $i ?>][id]" value="<?= (int) $row['id'] ?>"><?php endif; ?>
                <div class="kb-agenda-order">
                    <label class="form-label small" for="order-<?= $i ?>">N°</label>
                    <input class="form-control" type="number" min="1" max="99" id="order-<?= $i ?>" name="items[<?= $i ?>][order]" value="<?= $i + 1 ?>">
                </div>
                <div class="kb-agenda-title">
                    <label class="form-label small" for="title-<?= $i ?>">Intitulé</label>
                    <input class="form-control<?= invalid($errors, "items.$i.title") ?>" id="title-<?= $i ?>" name="items[<?= $i ?>][title]" maxlength="200" value="<?= e($row['title'] ?? '') ?>">
                    <?= field_error($errors, "items.$i.title") ?>
                </div>
                <div class="kb-agenda-duration">
                    <label class="form-label small" for="duration-<?= $i ?>">Durée (min)</label>
                    <input class="form-control<?= invalid($errors, "items.$i.duration") ?>" type="number" min="1" max="600" id="duration-<?= $i ?>" name="items[<?= $i ?>][duration]" value="<?= e((string) ($row['duration'] ?? '')) ?>">
                    <?= field_error($errors, "items.$i.duration") ?>
                </div>
                <div class="kb-agenda-presenter">
                    <label class="form-label small" for="presenter-<?= $i ?>">Intervenant</label>
                    <select class="form-select<?= invalid($errors, "items.$i.presenter") ?>" id="presenter-<?= $i ?>" name="items[<?= $i ?>][presenter]">
                        <option value="">—</option>
                        <?php foreach ($participants as $p): ?>
                            <option value="<?= (int) $p['user_id'] ?>"<?= (int) ($row['presenter'] ?? 0) === (int) $p['user_id'] ? ' selected' : '' ?>><?= e($p['first_name'] . ' ' . $p['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, "items.$i.presenter") ?>
                </div>
            </fieldset>
        <?php endforeach; ?>
    </div>
    <div class="card-body border-top d-flex flex-wrap gap-2">
        <button class="btn btn-primary" type="submit">Enregistrer</button>
        <button class="btn btn-outline-secondary" type="submit" name="more" value="1"><i data-lucide="plus" aria-hidden="true"></i> Enregistrer et ajouter des lignes</button>
        <a class="btn btn-light" href="<?= e(url("/meetings/$id")) ?>">Retour</a>
    </div>
</form>
