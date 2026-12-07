<?php
/**
 * @var array<string,mixed> $doc @var array<string,mixed> $space @var list<array<string,mixed>> $trail @var list<array<string,mixed>> $versions
 * @var list<array<string,mixed>> $history @var bool $canWrite @var bool $canDelete @var list<array{id:int,label:string,depth:int}> $moveTargets
 * @var list<array<string,mixed>> $spaces @var bool $canCreateSpace @var array<string,string> $errors @var array<string,mixed> $old
 */
use App\Modules\Documents\DocumentService;

$id = (int) $doc['id'];
$sid = (int) $space['id'];
$crumbs = [['Documents', '/documents'], [$space['name'], "/documents/spaces/$sid"]];
foreach ($trail as $t) {
    $crumbs[] = [$t['name'], "/documents/spaces/$sid?folder=" . (int) $t['id']];
}
$crumbs[] = [$doc['name'], null];
$this->layout('layouts/app', ['title' => $doc['name'], 'breadcrumbs' => $crumbs]);
$inline = isset(DocumentService::INLINE[$doc['ext']]);
$actions = ['created' => 'a envoyé le fichier', 'version' => 'a déposé', 'restored_version' => 'a rétabli une version :', 'renamed' => 'a renommé', 'moved' => 'a déplacé',
    'deleted' => 'a mis le fichier à la corbeille', 'restored' => 'a restauré le fichier'];
$current = (int) $doc['current_version_id'];
ob_start();
?>
<div class="kb-page-title kb-no-icon">
    <div class="kb-doc-title">
        <?= $this->partial('documents/_icon', ['ext' => $doc['ext']]) ?>
        <div>
            <h1><?= e($doc['name']) ?></h1>
            <p class="text-secondary m-0"><?= e(format_bytes((int) $doc['size'])) ?> · version <?= (int) $doc['version'] ?> · <?= e(format_date($doc['updated_at'])) ?> · <?= e((string) $doc['author']) ?></p>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="<?= e(url("/documents/files/$id/download")) ?>"><i data-lucide="download" aria-hidden="true"></i> Télécharger</a>
        <?php if ($inline): ?><a class="btn btn-outline-primary" href="<?= e(url("/documents/files/$id/view")) ?>" target="_blank" rel="noopener">Ouvrir</a><?php endif; ?>
        <?php if ($canDelete && !$space['archived']): ?>
            <form method="post" action="<?= e(url("/documents/files/$id/delete")) ?>" data-confirm="Mettre « <?= e($doc['name']) ?> » à la corbeille ? Un gestionnaire de l'espace pourra le restaurer pendant <?= DocumentService::TRASH_DAYS ?> jours." data-confirm-action="Mettre à la corbeille" data-confirm-danger>
                <?= csrf_field() ?><button class="btn btn-outline-danger" type="submit"><i data-lucide="trash-2" aria-hidden="true"></i> Corbeille</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php if ($doc['description'] !== null): ?><p class="kb-doc-description"><?= e($doc['description']) ?></p><?php endif; ?>
<?php if ($doc['thumb_path'] !== null): ?>
    <a class="kb-doc-preview" href="<?= e(url("/documents/files/$id/view")) ?>" target="_blank" rel="noopener"><img src="<?= e(url("/documents/files/$id/thumb")) ?>" alt="Aperçu de <?= e($doc['name']) ?>"></a>
<?php endif; ?>

<?php if ($canWrite): ?>
    <section class="card mb-4" aria-labelledby="version-title">
        <h2 class="card-header h6 m-0" id="version-title">Nouvelle version</h2>
        <div class="card-body">
            <form class="kb-doc-upload" method="post" action="<?= e(url("/documents/files/$id/versions")) ?>" enctype="multipart/form-data" data-doc-upload data-file="<?= $id ?>">
                <?= csrf_field() ?>
                <div class="row g-2 align-items-end">
                    <div class="col-md-5"><label class="form-label" for="v-file">Fichier (.<?= e($doc['ext']) ?>)</label>
                        <input class="form-control" type="file" id="v-file" name="files[]" accept=".<?= e($doc['ext']) ?>" required></div>
                    <div class="col-md-5"><label class="form-label" for="v-note">Note (facultative)</label>
                        <input class="form-control" id="v-note" name="note" maxlength="255" placeholder="Ex. : indice B, cotes corrigées"></div>
                    <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Déposer</button></div>
                </div>
                <ul class="kb-doc-progress" data-doc-progress aria-live="polite"></ul>
            </form>
        </div>
    </section>
<?php endif; ?>

<section class="card mb-4" aria-labelledby="versions-title">
    <h2 class="card-header h6 m-0" id="versions-title">Versions (<?= count($versions) ?>)</h2>
    <ul class="list-group list-group-flush">
        <?php foreach ($versions as $v): $vid = (int) $v['id']; ?>
            <li class="list-group-item kb-doc-version">
                <div>
                    <strong>Version <?= (int) $v['number'] ?></strong><?= $vid === $current ? ' <span class="kb-badge kb-badge-ok">Actuelle</span>' : '' ?>
                    <span class="kb-doc-meta d-block"><?= e(format_date($v['created_at'])) ?> · <?= e((string) $v['uploader']) ?> · <?= e(format_bytes((int) $v['size'])) ?><?= $v['note'] !== null ? ' · ' . e($v['note']) : '' ?></span>
                </div>
                <div class="d-flex gap-2">
                    <a class="btn btn-light btn-sm" href="<?= e(url("/documents/versions/$vid/download")) ?>" aria-label="Télécharger la version <?= (int) $v['number'] ?>"><i data-lucide="download" aria-hidden="true"></i></a>
                    <?php if ($canWrite && $vid !== $current): ?>
                        <form method="post" action="<?= e(url("/documents/versions/$vid/restore")) ?>" data-confirm="Rétablir la version <?= (int) $v['number'] ?> ? Elle deviendra la version la plus récente ; les autres restent disponibles." data-confirm-action="Rétablir">
                            <?= csrf_field() ?><button class="btn btn-sm btn-outline-primary" type="submit">Rétablir</button>
                        </form>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

<?php if ($canWrite): ?>
    <section class="card mb-4" aria-labelledby="edit-title">
        <h2 class="card-header h6 m-0" id="edit-title">Nom, description et emplacement</h2>
        <div class="card-body">
            <form method="post" action="<?= e(url("/documents/files/$id")) ?>" class="mb-3">
                <?= csrf_field() ?>
                <div class="mb-2"><label class="form-label" for="f-name">Nom</label>
                    <input class="form-control<?= invalid($errors, 'name') ?>" id="f-name" name="name" maxlength="160" required value="<?= e($old['name'] ?? $doc['name']) ?>"><?= field_error($errors, 'name') ?></div>
                <div class="mb-2"><label class="form-label" for="f-desc">Description</label>
                    <textarea class="form-control" id="f-desc" name="description" maxlength="500" rows="2"><?= e($old['description'] ?? (string) $doc['description']) ?></textarea></div>
                <button class="btn btn-outline-primary" type="submit">Enregistrer</button>
            </form>
            <form method="post" action="<?= e(url("/documents/files/$id/move")) ?>" class="kb-inline-form">
                <?= csrf_field() ?><label class="form-label m-0" for="f-move">Déplacer vers</label>
                <select class="form-select" id="f-move" name="target">
                    <option value="0"<?= $doc['folder_id'] === null ? ' selected' : '' ?>>Racine de l'espace</option>
                    <?php foreach ($moveTargets as $t): ?><option value="<?= $t['id'] ?>"<?= (int) $doc['folder_id'] === $t['id'] ? ' selected' : '' ?>><?= str_repeat('  ', $t['depth']) . e($t['label']) ?></option><?php endforeach; ?>
                </select>
                <button class="btn btn-outline-primary" type="submit">Déplacer</button>
            </form>
        </div>
    </section>
<?php endif; ?>

<section class="card" aria-labelledby="history-title">
    <h2 class="card-header h6 m-0" id="history-title">Journal</h2>
    <ul class="list-group list-group-flush">
        <?php foreach ($history as $h): ?>
            <li class="list-group-item small"><?= e(format_date($h['created_at'])) ?> — <?= e((string) ($h['user_name'] ?? 'Système')) ?> <?= e($actions[$h['action']] ?? $h['action']) ?><?= $h['detail'] !== null ? ' ' . e($h['detail']) : '' ?></li>
        <?php endforeach; ?>
    </ul>
</section>
<?= $this->partial('documents/_layout', ['spaces' => $spaces, 'content' => (string) ob_get_clean(), 'activeSpace' => $sid, 'canCreateSpace' => $canCreateSpace]) ?>
