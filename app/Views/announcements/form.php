<?php
/**
 * @var array<string,mixed>|null $edit @var array<string,mixed> $values @var array<int,string> $targets @var bool $canAll @var int $maxFiles
 * @var array<string,string> $errors @var array<string,mixed> $old
 */
$v = $old + $values;
$published = $edit !== null && $edit['announcement']['status'] === 'published';
$title = $edit === null ? 'Nouvelle annonce' : 'Modifier l\'annonce';
$this->layout('layouts/app', ['title' => $title, 'breadcrumbs' => [['Annonces', '/announcements'], [$title, null]]]);
$action = $edit === null ? '/announcements' : '/announcements/' . (int) $edit['announcement']['id'];
$checkedDeps = array_map('intval', (array) ($v['departments'] ?? []));
?>
<div class="kb-page-title"><h1><?= e($title) ?></h1></div>
<form method="post" action="<?= e(url($action)) ?>" enctype="multipart/form-data" class="card card-body kb-ann-form">
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label" for="title">Titre</label>
        <input class="form-control<?= invalid($errors, 'title') ?>" id="title" name="title" maxlength="150" required value="<?= e($v['title'] ?? '') ?>">
        <?= field_error($errors, 'title') ?>
    </div>
    <div class="mb-3">
        <label class="form-label" for="body">Texte</label>
        <textarea class="form-control<?= invalid($errors, 'body') ?>" id="body" name="body" rows="8" maxlength="10000" required aria-describedby="body-help"><?= e($v['body'] ?? '') ?></textarea>
        <p class="form-text" id="body-help">Texte simple : les retours à la ligne et les liens sont conservés.</p>
        <?= field_error($errors, 'body') ?>
    </div>

    <?php if ($edit !== null && $edit['attachments'] !== []): ?>
        <fieldset class="mb-3">
            <legend class="form-label">Pièces jointes actuelles</legend>
            <?php foreach ($edit['attachments'] as $f): ?>
                <label class="kb-check-row"><input class="form-check-input" type="checkbox" name="remove_files[]" value="<?= (int) $f['id'] ?>"> Retirer « <?= e($f['original_name']) ?> »</label>
            <?php endforeach; ?>
        </fieldset>
    <?php endif; ?>
    <div class="mb-3">
        <label class="form-label" for="files">Ajouter des pièces jointes</label>
        <input class="form-control<?= invalid($errors, 'files') ?>" type="file" id="files" name="files[]" multiple accept="image/*,.pdf,.docx,.xlsx" aria-describedby="files-help">
        <p class="form-text" id="files-help">Photos, PDF, Word (.docx), Excel (.xlsx) ; 6 Mo par fichier, <?= $maxFiles ?> au plus.</p>
        <?= field_error($errors, 'files') ?>
    </div>

    <fieldset class="mb-3">
        <legend class="form-label">Destinataires</legend>
        <?php if ($published): ?>
            <p class="text-secondary m-0">Le public d'une annonce publiée ne change plus.</p>
        <?php else: ?>
            <?php if ($canAll): ?>
                <label class="kb-check-row"><input class="form-check-input" type="radio" name="audience" value="all"<?= ($v['audience'] ?? 'all') === 'all' ? ' checked' : '' ?>> Toute l'entreprise</label>
            <?php endif; ?>
            <label class="kb-check-row"><input class="form-check-input" type="radio" name="audience" value="departments"<?= ($v['audience'] ?? '') === 'departments' || !$canAll ? ' checked' : '' ?>> Des services (sous-services compris)</label>
            <?= field_error($errors, 'audience') ?>
            <div class="kb-ann-deps">
                <?php foreach ($targets as $did => $name): ?>
                    <label class="kb-check-row"><input class="form-check-input" type="checkbox" name="departments[]" value="<?= (int) $did ?>"<?= in_array((int) $did, $checkedDeps, true) ? ' checked' : '' ?>> <?= e($name) ?></label>
                <?php endforeach; ?>
            </div>
            <?php if (isset($errors['departments'])): ?><p class="text-danger small m-0"><?= e($errors['departments']) ?></p><?php endif; ?>
        <?php endif; ?>
    </fieldset>

    <fieldset class="mb-3">
        <legend class="form-label">Options</legend>
        <label class="kb-check-row"><input class="form-check-input" type="checkbox" name="important" value="1"<?= !empty($v['important']) ? ' checked' : '' ?>>
            <span><strong>Importante</strong> — chaque destinataire doit confirmer « J'ai pris connaissance » ; alerte et email immédiats.</span></label>
        <label class="kb-check-row"><input class="form-check-input" type="checkbox" name="pinned" value="1"<?= !empty($v['pinned']) ? ' checked' : '' ?>> Épingler en tête des annonces</label>
    </fieldset>

    <div class="row g-3 mb-3">
        <?php if (!$published): ?>
            <fieldset class="col-md-7">
                <legend class="form-label">Publication</legend>
                <label class="kb-check-row"><input class="form-check-input" type="radio" name="when" value="now"<?= ($v['when'] ?? 'now') !== 'later' ? ' checked' : '' ?>> Dès maintenant</label>
                <label class="kb-check-row"><input class="form-check-input" type="radio" name="when" value="later"<?= ($v['when'] ?? '') === 'later' ? ' checked' : '' ?>> Le</label>
                <label class="visually-hidden" for="publish_at">Date et heure de publication</label>
                <input class="form-control<?= invalid($errors, 'publish_at') ?>" type="datetime-local" id="publish_at" name="publish_at" value="<?= e($v['publish_at'] ?? '') ?>">
                <?= field_error($errors, 'publish_at') ?>
            </fieldset>
        <?php endif; ?>
        <div class="col-md-5">
            <label class="form-label" for="expires">Visible jusqu'au (facultatif)</label>
            <input class="form-control<?= invalid($errors, 'expires') ?>" type="date" id="expires" name="expires" value="<?= e($v['expires'] ?? '') ?>">
            <?= field_error($errors, 'expires') ?>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <?php if ($published): ?>
            <button class="btn btn-primary" type="submit" name="action" value="publish">Enregistrer</button>
        <?php else: ?>
            <button class="btn btn-primary" type="submit" name="action" value="publish">Publier ou programmer</button>
            <button class="btn btn-outline-primary" type="submit" name="action" value="draft">Enregistrer le brouillon</button>
        <?php endif; ?>
        <a class="btn btn-link" href="<?= e(url($edit === null ? '/announcements' : '/announcements/' . (int) $edit['announcement']['id'])) ?>">Annuler</a>
    </div>
</form>
