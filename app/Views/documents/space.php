<?php
/**
 * @var array<string,mixed> $space @var array<string,mixed>|null $folder @var list<array<string,mixed>> $trail
 * @var list<array<string,mixed>> $folders @var list<array<string,mixed>> $files @var bool $following
 * @var list<array{id:int,label:string,depth:int}> $moveTargets @var list<array<string,mixed>> $spaces @var bool $canCreateSpace
 * @var array<string,string> $errors @var array<string,mixed> $old
 */
use App\Modules\Documents\DocumentService;

$sid = (int) $space['id'];
$fid = $folder !== null ? (int) $folder['id'] : null;
$canWrite = DocumentService::allows($space, 'write') && !$space['archived'];
$canManage = DocumentService::allows($space, 'manage');
$here = $folder !== null ? $folder['name'] : $space['name'];
$crumbs = [['Documents', '/documents'], [$space['name'], $folder !== null ? "/documents/spaces/$sid" : null]];
foreach ($trail as $i => $t) {
    $crumbs[] = [$t['name'], $i < count($trail) - 1 ? "/documents/spaces/$sid?folder=" . (int) $t['id'] : null];
}
$this->layout('layouts/app', ['title' => $here, 'breadcrumbs' => $crumbs]);
$me = (int) $currentUser['id'];
ob_start();
?>
<div class="kb-page-title">
    <div>
        <h1><?= e($here) ?></h1>
        <p class="text-secondary m-0">
            <?= e(DocumentService::KINDS[$space['kind']]) ?> · vos droits : <?= e(DocumentService::ROLES[$space['role']]) ?>
            <?php if ($space['archived']): ?> · <span class="kb-badge kb-badge-muted">Archivé, lecture seule</span><?php endif; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <form method="post" action="<?= e(url("/documents/spaces/$sid/follow")) ?>">
            <?= csrf_field() ?><input type="hidden" name="folder" value="<?= (int) $fid ?>"><input type="hidden" name="on" value="<?= $following ? '0' : '1' ?>">
            <button class="btn btn-outline-primary" type="submit"><i data-lucide="<?= $following ? 'bell-off' : 'bell' ?>" aria-hidden="true"></i> <?= $following ? 'Ne plus suivre' : 'Suivre' ?></button>
        </form>
        <?php if ($canManage && !$space['archived']): ?><a class="btn btn-outline-primary" href="<?= e(url("/documents/spaces/$sid/trash")) ?>"><i data-lucide="trash-2" aria-hidden="true"></i> Corbeille</a><?php endif; ?>
        <?php if ($canManage && $space['kind'] === 'custom'): ?><a class="btn btn-outline-primary" href="<?= e(url("/documents/spaces/$sid/settings")) ?>"><i data-lucide="settings" aria-hidden="true"></i> Membres</a><?php endif; ?>
    </div>
</div>

<?php if ($canWrite): ?>
    <div class="kb-doc-tools">
        <form class="kb-doc-upload" method="post" action="<?= e(url("/documents/spaces/$sid/upload")) ?>" enctype="multipart/form-data"
              data-doc-upload data-space="<?= $sid ?>" data-folder="<?= (int) $fid ?>">
            <?= csrf_field() ?><input type="hidden" name="folder" value="<?= (int) $fid ?>">
            <div class="kb-doc-drop" data-doc-drop>
                <i data-lucide="upload" aria-hidden="true"></i>
                <label class="form-label m-0" for="doc-files">Envoyer des fichiers <span class="kb-doc-hint d-none d-md-inline">(ou glissez-les ici)</span></label>
                <input class="form-control" type="file" id="doc-files" name="files[]" multiple required aria-describedby="doc-files-help">
                <button class="btn btn-primary" type="submit">Envoyer</button>
            </div>
            <p class="form-text m-0" id="doc-files-help">100 Mo au maximum par fichier. PDF, Word, Excel, PowerPoint, OpenDocument, photos, plans DWG/DXF, ZIP, texte et CSV. Un fichier du même nom devient une nouvelle version.</p>
            <ul class="kb-doc-progress" data-doc-progress aria-live="polite"></ul>
        </form>
        <details class="kb-doc-newfolder"<?= isset($errors['name']) ? ' open' : '' ?>>
            <summary class="btn btn-outline-primary"><i data-lucide="folder-plus" aria-hidden="true"></i> Nouveau dossier</summary>
            <form method="post" action="<?= e(url("/documents/spaces/$sid/folders")) ?>" class="kb-inline-form">
                <?= csrf_field() ?><input type="hidden" name="parent" value="<?= (int) $fid ?>">
                <label class="visually-hidden" for="folder-name">Nom du dossier</label>
                <input class="form-control<?= invalid($errors, 'name') ?>" id="folder-name" name="name" maxlength="150" required placeholder="Nom du dossier" value="<?= e($old['name'] ?? '') ?>">
                <button class="btn btn-primary" type="submit">Créer</button>
                <?= field_error($errors, 'name') ?>
            </form>
        </details>
    </div>
<?php endif; ?>

<?php if ($folders === [] && $files === []): ?>
    <div class="kb-empty"><p class="m-0"><?= $folder !== null ? 'Ce dossier est vide.' : 'Cet espace est vide.' ?></p></div>
<?php else: ?>
    <ul class="kb-doc-list">
        <?php foreach ($folders as $sub): $subId = (int) $sub['id']; ?>
            <li class="kb-doc-row">
                <span class="kb-doc-icon kb-doc-icon-folder" aria-hidden="true"><i data-lucide="folder"></i></span>
                <div class="kb-doc-main">
                    <a class="kb-doc-name" href="<?= e(url("/documents/spaces/$sid?folder=$subId")) ?>"><?= e($sub['name']) ?></a>
                    <span class="kb-doc-meta"><?= (int) $sub['item_count'] ?> élément(s)</span>
                </div>
                <?php if ($canWrite): ?>
                    <details class="kb-doc-menu">
                        <summary class="btn btn-light btn-sm" aria-label="Actions sur le dossier <?= e($sub['name']) ?>"><i data-lucide="more-horizontal" aria-hidden="true"></i></summary>
                        <div class="kb-doc-menu-body">
                            <form method="post" action="<?= e(url("/documents/folders/$subId")) ?>" class="kb-inline-form">
                                <?= csrf_field() ?><label class="visually-hidden" for="rn-<?= $subId ?>">Nouveau nom</label>
                                <input class="form-control form-control-sm" id="rn-<?= $subId ?>" name="name" value="<?= e($sub['name']) ?>" maxlength="150" required>
                                <button class="btn btn-sm btn-outline-primary" type="submit">Renommer</button>
                            </form>
                            <form method="post" action="<?= e(url("/documents/folders/$subId/move")) ?>" class="kb-inline-form">
                                <?= csrf_field() ?><label class="visually-hidden" for="mv-<?= $subId ?>">Déplacer vers</label>
                                <select class="form-select form-select-sm" id="mv-<?= $subId ?>" name="target">
                                    <option value="0">Racine de l'espace</option>
                                    <?php foreach ($moveTargets as $t): if ($t['id'] === $subId) { continue; } ?><option value="<?= $t['id'] ?>"><?= str_repeat('  ', $t['depth']) . e($t['label']) ?></option><?php endforeach; ?>
                                </select>
                                <button class="btn btn-sm btn-outline-primary" type="submit">Déplacer</button>
                            </form>
                            <?php if ($canManage || ((int) $sub['created_by'] === $me && (int) $sub['item_count'] === 0)): ?>
                                <form method="post" action="<?= e(url("/documents/folders/$subId/delete")) ?>" data-confirm="Mettre le dossier « <?= e($sub['name']) ?> » et tout son contenu à la corbeille ? Il pourra être restauré pendant <?= DocumentService::TRASH_DAYS ?> jours." data-confirm-action="Mettre à la corbeille" data-confirm-danger>
                                    <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" type="submit"><i data-lucide="trash-2" aria-hidden="true"></i> Corbeille</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        <?php foreach ($files as $f): ?>
            <li class="kb-doc-row">
                <?php if ($f['thumb_path'] !== null): ?>
                    <img class="kb-doc-thumb" src="<?= e(url('/documents/files/' . (int) $f['id'] . '/thumb')) ?>" alt="" loading="lazy" width="44" height="44">
                <?php else: ?><?= $this->partial('documents/_icon', ['ext' => $f['ext']]) ?><?php endif; ?>
                <div class="kb-doc-main">
                    <a class="kb-doc-name" href="<?= e(url('/documents/files/' . (int) $f['id'])) ?>"><?= e($f['name']) ?></a>
                    <span class="kb-doc-meta"><?= e(format_bytes((int) $f['size'])) ?> · <?= e(format_date($f['updated_at'], 'd/m/Y H:i')) ?> · <?= e((string) $f['author']) ?><?= (int) $f['version'] > 1 ? ' · version ' . (int) $f['version'] : '' ?></span>
                </div>
                <a class="btn btn-light btn-sm kb-doc-action" href="<?= e(url('/documents/files/' . (int) $f['id'] . '/download')) ?>" aria-label="Télécharger <?= e($f['name']) ?>"><i data-lucide="download" aria-hidden="true"></i></a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?= $this->partial('documents/_layout', ['spaces' => $spaces, 'content' => (string) ob_get_clean(), 'activeSpace' => $sid, 'canCreateSpace' => $canCreateSpace]) ?>
