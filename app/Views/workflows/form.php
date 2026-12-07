<?php
/**
 * Formulaire généré d'après le type (ou sa copie dans la demande).
 * @var array<string,mixed> $snapshot @var string $action @var array<string,mixed> $values @var list<array<string,mixed>> $attachments
 * @var int $maxFiles @var string $heading @var string $cancel @var array<string,string> $errors @var array<string,mixed> $old
 */
$v = isset($old['f']) ? (array) $old['f'] : $values;
$this->layout('layouts/app', ['title' => $heading, 'breadcrumbs' => [['Demandes', '/workflows'], [$heading, null]]]);
$err = static fn (string $k): string => isset($errors[$k]) ? '<p class="text-danger small m-0" id="err-' . e($k) . '">' . e($errors[$k]) . '</p>' : '';
$inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid" aria-describedby="err-' . e($k) : '';
?>
<div class="kb-page-title"><h1><?= e($heading) ?></h1></div>
<form method="post" action="<?= e(url($action)) ?>" enctype="multipart/form-data" class="card card-body kb-ann-form">
    <?= csrf_field() ?>
    <?php foreach ($snapshot['fields'] as $f): $k = $f['key']; $id = 'wf-' . $k; $req = $f['required'] ? ' required' : ''; $star = $f['required'] ? ' <span class="text-danger" aria-hidden="true">*</span>' : ''; ?>
        <?php if ($f['type'] === 'period'): ?>
            <fieldset class="mb-3">
                <legend class="form-label"><?= e($f['label']) ?><?= $star ?></legend>
                <div class="row g-2">
                    <div class="col-sm-6"><label class="form-label small" for="<?= $id ?>-from">Du</label>
                        <input class="form-control<?= $inv($k) ?>" type="date" id="<?= $id ?>-from" name="f[<?= e($k) ?>][from]" value="<?= e($v[$k]['from'] ?? '') ?>"<?= $req ?>></div>
                    <div class="col-sm-6"><label class="form-label small" for="<?= $id ?>-to">Au (inclus)</label>
                        <input class="form-control<?= $inv($k) ?>" type="date" id="<?= $id ?>-to" name="f[<?= e($k) ?>][to]" value="<?= e($v[$k]['to'] ?? '') ?>"<?= $req ?>></div>
                </div>
                <?= $err($k) ?>
            </fieldset>
        <?php elseif ($f['type'] === 'checkbox'): ?>
            <div class="mb-3">
                <label class="kb-check-row"><input class="form-check-input<?= $inv($k) ?>" type="checkbox" name="f[<?= e($k) ?>]" value="1"<?= !empty($v[$k]) ? ' checked' : '' ?><?= $req ?>> <?= e($f['label']) ?><?= $star ?></label>
                <?= $err($k) ?>
            </div>
        <?php elseif ($f['type'] === 'file'): ?>
            <div class="mb-3">
                <?php $mine = array_values(array_filter($attachments, static fn ($a) => $a['field_key'] === $k)); ?>
                <?php foreach ($mine as $a): ?>
                    <label class="kb-check-row"><input class="form-check-input" type="checkbox" name="remove_files[]" value="<?= (int) $a['id'] ?>"> Retirer « <?= e($a['original_name']) ?> »</label>
                <?php endforeach; ?>
                <label class="form-label" for="<?= $id ?>"><?= e($f['label']) ?><?= $star ?></label>
                <input class="form-control<?= $inv($k) ?>" type="file" id="<?= $id ?>" name="file_<?= e($k) ?>[]" multiple accept="image/*,.pdf,.docx,.xlsx"<?= $f['required'] && $mine === [] ? ' required' : '' ?>>
                <p class="form-text m-0">Photos, PDF, Word (.docx), Excel (.xlsx) ; 6 Mo par fichier, <?= (int) $maxFiles ?> au plus par demande.</p>
                <?= $err($k) ?>
            </div>
        <?php else: ?>
            <div class="mb-3">
                <label class="form-label" for="<?= $id ?>"><?= e($f['label']) ?><?= $star ?></label>
                <?php if ($f['type'] === 'textarea'): ?>
                    <textarea class="form-control<?= $inv($k) ?>" id="<?= $id ?>" name="f[<?= e($k) ?>]" rows="4" maxlength="5000"<?= $req ?>><?= e((string) ($v[$k] ?? '')) ?></textarea>
                <?php elseif ($f['type'] === 'choice'): ?>
                    <select class="form-select<?= $inv($k) ?>" id="<?= $id ?>" name="f[<?= e($k) ?>]"<?= $req ?>>
                        <option value="">Choisir…</option>
                        <?php foreach ($f['options'] as $o): ?><option<?= ($v[$k] ?? '') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input class="form-control<?= $inv($k) ?>" id="<?= $id ?>" name="f[<?= e($k) ?>]" value="<?= e((string) ($v[$k] ?? '')) ?>"<?= $req ?>
                        <?= ['date' => ' type="date"', 'number' => ' type="number" step="any" inputmode="decimal"', 'text' => ' maxlength="200"'][$f['type']] ?? '' ?>>
                <?php endif; ?>
                <?= $err($k) ?>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
    <?= $err('files') ?>
    <p class="small text-secondary">Circuit : <?= e(implode(' → ', array_column($snapshot['steps'], 'label'))) ?>.</p>
    <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-primary" type="submit"><i data-lucide="send" aria-hidden="true"></i> Envoyer la demande</button>
        <a class="btn btn-link" href="<?= e(url($cancel)) ?>">Annuler</a>
    </div>
</form>
