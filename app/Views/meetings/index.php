<?php
/** @var string $tab @var list<array<string,mixed>> $meetings @var \App\Modules\Calendar\EventService $calendar @var list<array<string,mixed>> $counters @var bool $todoOnly */
$this->layout('layouts/app', ['title' => 'Réunions', 'breadcrumbs' => [['Réunions', null]]]);
$state = static fn (array $m): array => match (true) {
    $m['status'] === 'cancelled' => ['Annulée', 'kb-badge-muted'],
    $m['minutes_status'] === 'published' => ['Compte rendu diffusé', 'kb-badge-ok'],
    $tab === 'past' => ['Compte rendu à rédiger', 'kb-badge-warn'],
    $m['convened_at'] !== null => ['Convocation envoyée', 'kb-badge-info'],
    default => ['En préparation', 'kb-badge-muted'],
};
?>
<?= $this->partial('meetings/_tabs', ['tab' => $tab, 'counters' => $counters]) ?>
<?php if ($todoOnly): ?>
    <p class="kb-filter-note"><span class="kb-badge kb-badge-warn">Comptes rendus à rédiger</span> <a href="<?= e(url('/meetings?tab=past')) ?>">Voir toutes les réunions passées</a></p>
<?php endif; ?>
<?php if ($meetings === []): ?>
    <div class="kb-empty">
        <p><?= $tab === 'past' ? 'Aucune réunion passée.' : 'Aucune réunion prévue.' ?></p>
        <p class="text-secondary small">Une réunion part d'un évènement du calendrier : créez-en une avec « Nouvelle réunion », ou ouvrez un de vos évènements et choisissez « Préparer la réunion ».</p>
    </div>
<?php else: ?>
    <ul class="kb-meetings">
        <?php foreach ($meetings as $m): [$label, $class] = $state($m); ?>
            <li class="kb-meeting">
                <a class="kb-meeting-link" href="<?= e(url('/meetings/' . (int) $m['id'])) ?>">
                    <span class="kb-meeting-title<?= $m['status'] === 'cancelled' ? ' text-decoration-line-through' : '' ?>"><?= e($m['title']) ?></span>
                    <span class="kb-meeting-meta"><?= e($calendar->when($m)) ?><?= $m['location'] ? ' · ' . e($m['location']) : '' ?> · <?= (int) $m['item_count'] ?> point(s) à l'ordre du jour</span>
                </a>
                <span class="kb-badge <?= $class ?>"><?= e($label) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
