<?php
/** @var array<string,mixed> $space @var list<array<string,mixed>> $folders @var list<array<string,mixed>> $files @var list<array<string,mixed>> $spaces @var bool $canCreateSpace */
use App\Modules\Documents\DocumentService;

$sid = (int) $space['id'];
$this->layout('layouts/app', ['title' => 'Corbeille', 'breadcrumbs' => [['Documents', '/documents'], [$space['name'], "/documents/spaces/$sid"], ['Corbeille', null]]]);
$left = static fn (string $deleted): int => max(0, DocumentService::TRASH_DAYS - (int) floor((time() - strtotime($deleted . ' UTC')) / 86400));
$items = [];
foreach ($folders as $f) {
    $items[] = ['type' => 'folders', 'icon' => 'folder', 'size' => null] + $f;
}
foreach ($files as $f) {
    $items[] = ['type' => 'files', 'icon' => null] + $f;
}
usort($items, static fn ($a, $b) => strcmp((string) $b['deleted_at'], (string) $a['deleted_at']));
ob_start();
?>
<div class="kb-page-title">
    <div><h1>Corbeille — <?= e($space['name']) ?></h1>
        <p class="text-secondary m-0">Les éléments sont supprimés définitivement au bout de <?= DocumentService::TRASH_DAYS ?> jours.</p></div>
</div>
<?php if ($items === []): ?>
    <div class="kb-empty"><p class="m-0">La corbeille est vide.</p></div>
<?php else: ?>
    <ul class="kb-doc-list">
        <?php foreach ($items as $it): $iid = (int) $it['id']; ?>
            <li class="kb-doc-row">
                <?php if ($it['icon'] === 'folder'): ?><span class="kb-doc-icon kb-doc-icon-folder" aria-hidden="true"><i data-lucide="folder"></i></span><?php else: ?><?= $this->partial('documents/_icon', ['ext' => strtolower(pathinfo((string) $it['name'], PATHINFO_EXTENSION))]) ?><?php endif; ?>
                <div class="kb-doc-main">
                    <span class="kb-doc-name"><?= e($it['name']) ?><?= $it['type'] === 'folders' ? ' (dossier et son contenu)' : '' ?></span>
                    <span class="kb-doc-meta">Supprimé le <?= e(format_date($it['deleted_at'])) ?> par <?= e((string) $it['deleted_by_name']) ?> · encore <?= $left((string) $it['deleted_at']) ?> jour(s)<?= $it['size'] !== null ? ' · ' . e(format_bytes((int) $it['size'])) : '' ?></span>
                </div>
                <div class="d-flex gap-2">
                    <form method="post" action="<?= e(url("/documents/trash/{$it['type']}/$iid/restore")) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary" type="submit"><i data-lucide="archive-restore" aria-hidden="true"></i> Restaurer</button></form>
                    <form method="post" action="<?= e(url("/documents/trash/{$it['type']}/$iid/purge")) ?>" data-confirm="Supprimer définitivement « <?= e($it['name']) ?> » ? Cette action est irréversible." data-confirm-action="Supprimer définitivement" data-confirm-danger>
                        <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?= $this->partial('documents/_layout', ['spaces' => $spaces, 'content' => (string) ob_get_clean(), 'activeSpace' => $sid, 'canCreateSpace' => $canCreateSpace]) ?>
