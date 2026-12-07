<?php /** @var string $tab @var list<array<string,mixed>> $counters */ ?>
<div class="kb-page-title kb-band">
    <div><h1>Réunions</h1><p class="kb-band-lead">Ordres du jour, convocations, comptes rendus, décisions et actions.</p></div>
    <a class="btn btn-primary" href="<?= e(url('/calendar/events/new?meeting=1')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouvelle réunion</a>
    <?= $this->partial('partials/counters', ['counters' => $counters]) ?>
</div>
<nav class="kb-tabs kb-tabs-scroll" aria-label="Réunions">
    <?php foreach (['upcoming' => ['/meetings', 'À venir'], 'past' => ['/meetings?tab=past', 'Passées'], 'actions' => ['/tasks?source=meeting', 'Mes actions'], 'decisions' => ['/meetings/decisions', 'Décisions']] as $key => [$href, $label]): ?>
        <a href="<?= e(url($href)) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
