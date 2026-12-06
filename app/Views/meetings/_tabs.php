<?php /** @var string $tab */ ?>
<div class="kb-page-title">
    <h1>Réunions</h1>
    <a class="btn btn-primary" href="<?= e(url('/calendar/events/new?meeting=1')) ?>"><i data-lucide="plus" aria-hidden="true"></i> Nouvelle réunion</a>
</div>
<nav class="kb-tabs kb-tabs-scroll" aria-label="Réunions">
    <?php foreach (['upcoming' => ['/meetings', 'À venir'], 'past' => ['/meetings?tab=past', 'Passées'], 'actions' => ['/tasks?source=meeting', 'Mes actions'], 'decisions' => ['/meetings/decisions', 'Décisions']] as $key => [$href, $label]): ?>
        <a href="<?= e(url($href)) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
