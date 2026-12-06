<?php
/** Liste de fichiers (récents, recherche). @var list<array<string,mixed>> $files @var bool $where afficher l'espace et le dossier */
?>
<ul class="kb-doc-list">
    <?php foreach ($files as $f): ?>
        <li class="kb-doc-row">
            <?= $this->partial('documents/_icon', ['ext' => $f['ext']]) ?>
            <div class="kb-doc-main">
                <a class="kb-doc-name" href="<?= e(url('/documents/files/' . (int) $f['id'])) ?>"><?= e($f['name']) ?></a>
                <span class="kb-doc-meta">
                    <?php if ($where): ?><?= e($f['space_name']) ?><?= $f['folder_name'] !== null ? ' › ' . e($f['folder_name']) : '' ?> · <?php endif; ?>
                    <?= e(format_bytes((int) $f['size'])) ?> · <?= e(format_date($f['updated_at'], 'd/m/Y')) ?> · <?= e((string) $f['author']) ?><?= (int) $f['version'] > 1 ? ' · v' . (int) $f['version'] : '' ?>
                </span>
            </div>
            <a class="btn btn-light btn-sm kb-doc-action" href="<?= e(url('/documents/files/' . (int) $f['id'] . '/download')) ?>" aria-label="Télécharger <?= e($f['name']) ?>"><i data-lucide="download" aria-hidden="true"></i></a>
        </li>
    <?php endforeach; ?>
</ul>
