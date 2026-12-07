<?php
/** @var string $tab @var array<string,string> $tabs @var string $status @var array<string,string> $statuses @var list<array<string,mixed>> $items
 * @var list<array<string,mixed>> $counters @var array<string,int> $tabCounts */
$this->layout('layouts/app', ['title' => 'Demandes', 'breadcrumbs' => [['Demandes', null]]]);
$badge = ['pending' => 'kb-badge-info', 'returned' => 'kb-badge-warn', 'approved' => 'kb-badge-ok', 'rejected' => 'kb-badge-danger', 'cancelled' => 'kb-badge-muted'];
?>
<div class="kb-page-title kb-band">
    <div><h1>Demandes</h1><p class="kb-band-lead">Congés, achats, autorisations : déposez une demande et suivez sa validation.</p></div>
    <a class="btn btn-primary" href="<?= e(url('/workflows/new')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouvelle demande</a>
    <?= $this->partial('partials/counters', ['counters' => $counters]) ?>
</div>
<nav class="kb-tabs kb-tabs-scroll" aria-label="Demandes">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= e(url('/workflows?tab=' . $key)) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?><?= !empty($tabCounts[$key]) ? '<span class="kb-tab-n">(' . (int) $tabCounts[$key] . ')</span>' : '' ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($tab !== 'todo'): ?>
    <form class="kb-wf-filter" method="get" action="<?= e(url('/workflows')) ?>">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <label class="visually-hidden" for="wf-status">Statut</label>
        <select class="form-select" id="wf-status" name="status">
            <option value="">Tous les statuts</option>
            <?php foreach ($statuses as $k => $label): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-outline-primary" type="submit">Filtrer</button>
    </form>
<?php endif; ?>
<?php if ($items === []): ?>
    <div class="kb-empty"><p class="m-0"><?= ['mine' => 'Vous n\'avez encore fait aucune demande.', 'todo' => 'Aucune demande à valider.', 'all' => 'Aucune demande.'][$tab] ?></p></div>
<?php else: ?>
    <ul class="kb-ann-list">
        <?php foreach ($items as $r): $snap = json_decode((string) $r['type_snapshot'], true) ?: []; ?>
            <li class="kb-ann-item card">
                <div class="card-body kb-wf-item">
                    <i data-lucide="<?= e($snap['icon'] ?? 'clipboard-list') ?>" aria-hidden="true"></i>
                    <div>
                        <a class="kb-ann-title" href="<?= e(url('/workflows/' . (int) $r['id'])) ?>"><?= e($r['title']) ?></a>
                        <p class="kb-ann-meta m-0">
                            <span class="kb-badge <?= $badge[$r['status']] ?>"><?= e($statuses[$r['status']]) ?></span>
                            <?php if ($tab !== 'mine'): ?><?= e($r['requester_name']) ?> ·<?php endif; ?>
                            déposée le <?= e(format_date($r['created_at'], 'd/m/Y')) ?>
                            <?php if ($r['status'] === 'pending'): ?>· chez <?= e($r['approver_name'] ?? 'la direction') ?><?php endif; ?>
                        </p>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
