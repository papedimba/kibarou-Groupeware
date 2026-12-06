<?php
/**
 * Colonne des espaces et recherche, commune aux pages des documents ; $content est la page.
 * @var list<array<string,mixed>> $spaces @var string $content @var ?int $activeSpace @var bool $canCreateSpace @var string $q
 */
use App\Modules\Documents\DocumentService;

$icons = ['company' => 'building', 'department' => 'building-2', 'project' => 'folder-kanban', 'custom' => 'folder-lock'];
$groups = [];
foreach ($spaces as $s) {
    $groups[$s['kind']][] = $s;
}
?>
<div class="kb-docs">
    <aside class="kb-docs-side" aria-label="Espaces documentaires">
        <form class="kb-docs-search" method="get" action="<?= e(url('/documents/search')) ?>" role="search">
            <label class="visually-hidden" for="doc-q">Rechercher un document</label>
            <input class="form-control" type="search" id="doc-q" name="q" value="<?= e($q ?? '') ?>" placeholder="Rechercher un document" minlength="2" maxlength="100">
            <button class="btn btn-outline-primary" type="submit" aria-label="Rechercher"><i data-lucide="search" aria-hidden="true"></i></button>
        </form>
        <nav class="kb-docs-spaces">
            <a href="<?= e(url('/documents')) ?>"<?= ($activeSpace ?? null) === 0 ? ' aria-current="page"' : '' ?>><i data-lucide="history" aria-hidden="true"></i> Récents</a>
            <?php foreach (DocumentService::KINDS as $kind => $label): if (empty($groups[$kind])) { continue; } ?>
                <?php if ($kind !== 'company'): ?><p class="kb-docs-group"><?= e(['department' => 'Services', 'project' => 'Projets', 'custom' => 'Espaces libres'][$kind]) ?></p><?php endif; ?>
                <?php foreach ($groups[$kind] as $s): ?>
                    <a href="<?= e(url('/documents/spaces/' . (int) $s['id'])) ?>"<?= ($activeSpace ?? null) === (int) $s['id'] ? ' aria-current="page"' : '' ?>>
                        <i data-lucide="<?= $icons[$kind] ?>" aria-hidden="true"></i> <span><?= e($s['name']) ?></span><?php if ($s['archived']): ?> <span class="kb-badge kb-badge-muted">Archivé</span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <?php if ($canCreateSpace): ?><a class="kb-docs-new" href="<?= e(url('/documents/spaces/new')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouvel espace libre</a><?php endif; ?>
        </nav>
    </aside>
    <div class="kb-docs-main"><?= $content ?></div>
</div>
