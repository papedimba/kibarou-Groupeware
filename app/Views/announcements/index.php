<?php
/** @var string $tab @var array<string,string> $tabs @var string $q @var list<array<string,mixed>> $items @var bool $canPublish @var list<array<string,mixed>> $counters @var string $show */
$this->layout('layouts/app', ['title' => 'Annonces', 'breadcrumbs' => [['Annonces', null]]]);
$states = ['draft' => ['Brouillon', 'kb-badge-muted'], 'scheduled' => ['Programmée', 'kb-badge-info'], 'withdrawn' => ['Retirée', 'kb-badge-warn']];
?>
<div class="kb-page-title kb-band">
    <div><h1>Annonces</h1><p class="kb-band-lead">Les informations de la direction et des services, à lire et parfois à confirmer.</p></div>
    <?php if ($canPublish): ?><a class="btn btn-primary" href="<?= e(url('/announcements/new')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouvelle annonce</a><?php endif; ?>
    <?= $this->partial('partials/counters', ['counters' => $counters]) ?>
</div>
<nav class="kb-tabs kb-tabs-scroll" aria-label="Annonces">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= e(url('/announcements' . ($key === 'current' ? '' : "?tab=$key"))) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($show !== ''): ?>
    <p class="kb-filter-note"><span class="kb-badge kb-badge-warn"><?= $show === 'unread' ? 'Non lues' : 'Importantes à confirmer' ?></span> <a href="<?= e(url('/announcements')) ?>">Voir toutes les annonces</a></p>
<?php endif; ?>
<form class="kb-ann-search" method="get" action="<?= e(url('/announcements')) ?>" role="search">
    <?php if ($tab !== 'current'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
    <label class="visually-hidden" for="ann-q">Rechercher une annonce</label>
    <input class="form-control" type="search" id="ann-q" name="q" value="<?= e($q) ?>" placeholder="Rechercher une annonce" maxlength="100">
    <button class="btn btn-outline-primary" type="submit" aria-label="Rechercher"><i data-lucide="search" aria-hidden="true"></i></button>
</form>
<?php if ($items === []): ?>
    <div class="kb-empty"><p class="m-0"><?= $q !== '' ? 'Aucune annonce ne correspond.' : ['current' => 'Aucune annonce en cours.', 'archives' => 'Aucune annonce archivée.', 'mine' => 'Aucun brouillon ni annonce programmée.'][$tab] ?></p></div>
<?php else: ?>
    <ul class="kb-ann-list">
        <?php foreach ($items as $a): $unread = $a['status'] === 'published' && (int) $a['is_recipient'] === 1 && $a['read_at'] === null; ?>
            <li class="kb-ann-item card<?= $unread ? ' is-unread' : '' ?>">
                <div class="card-body">
                    <a class="kb-ann-title" href="<?= e(url('/announcements/' . (int) $a['id'])) ?>"><?= e($a['title']) ?></a>
                    <p class="kb-ann-meta m-0">
                        <?php if ((int) $a['pinned'] && $a['status'] === 'published'): ?><span class="kb-badge kb-badge-info"><i data-lucide="pin" aria-hidden="true"></i> Épinglée</span><?php endif; ?>
                        <?php if ((int) $a['important']): ?><span class="kb-badge kb-badge-warn">Importante</span><?php endif; ?>
                        <?php if ($unread): ?><span class="kb-badge kb-badge-ok">Nouveau</span><?php endif; ?>
                        <?php if (isset($states[$a['status']])): ?><span class="kb-badge <?= $states[$a['status']][1] ?>"><?= $states[$a['status']][0] ?></span><?php endif; ?>
                        <?= e((string) $a['author_name']) ?> ·
                        <?php if ($a['status'] === 'scheduled'): ?>publication le <?= e(format_date($a['publish_at'])) ?><?php elseif ($a['published_at']): ?><?= e(format_date($a['published_at'], 'd/m/Y')) ?><?php else: ?>modifié le <?= e(format_date($a['updated_at'], 'd/m/Y')) ?><?php endif; ?>
                    </p>
                    <p class="kb-ann-excerpt m-0"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', (string) $a['body']) ?? '', 0, 220, '…')) ?></p>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
