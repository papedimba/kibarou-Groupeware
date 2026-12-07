<?php
/** @var string $q @var list<array<string,mixed>> $decisions @var \App\Modules\Calendar\EventService $calendar @var list<array<string,mixed>> $counters */
$this->layout('layouts/app', ['title' => 'Registre des décisions', 'breadcrumbs' => [['Réunions', '/meetings'], ['Décisions', null]]]);
?>
<?= $this->partial('meetings/_tabs', ['tab' => 'decisions', 'counters' => $counters]) ?>
<form class="kb-search mb-3" method="get" action="<?= e(url('/meetings/decisions')) ?>" role="search">
    <label class="visually-hidden" for="q">Rechercher une décision</label>
    <input class="form-control" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Rechercher une décision…" maxlength="100">
    <button class="btn btn-outline-primary" type="submit">Rechercher</button>
</form>
<?php if ($decisions === []): ?>
    <div class="kb-empty"><p><?= $q !== '' ? 'Aucune décision ne correspond à « ' . e($q) . ' ».' : 'Aucune décision pour l\'instant.' ?></p><p class="text-secondary small">Le registre reprend les décisions des comptes rendus diffusés des réunions auxquelles vous avez participé.</p></div>
<?php else: ?>
    <ul class="kb-decisions">
        <?php foreach ($decisions as $d): ?>
            <li class="kb-decision">
                <p class="m-0"><?= e($d['text']) ?></p>
                <a class="small" href="<?= e(url('/meetings/' . (int) $d['event_id'])) ?>"><?= e($d['meeting_title']) ?> — <?= e($calendar->when($d)) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
