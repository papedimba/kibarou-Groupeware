<?php
/** @var list<array<string,mixed>> $actions @var \App\Modules\Calendar\EventService $calendar */
$this->layout('layouts/app', ['title' => 'Mes actions', 'breadcrumbs' => [['Réunions', '/meetings'], ['Mes actions', null]]]);
?>
<?= $this->partial('meetings/_tabs', ['tab' => 'actions']) ?>
<?php if ($actions === []): ?>
    <div class="kb-empty"><p>Aucune action ne vous est confiée.</p><p class="text-secondary small">Les actions apparaissent ici quand le compte rendu d'une réunion est diffusé.</p></div>
<?php else: ?>
    <ul class="kb-actions">
        <?php foreach ($actions as $a): ?>
            <?= $this->partial('meetings/_action_row', ['a' => $a, 'calendar' => $calendar, 'back' => 'actions']) ?>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
