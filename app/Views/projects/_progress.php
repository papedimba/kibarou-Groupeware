<?php /** Barre d'avancement (élément natif : accessible, sans style en ligne). @var array{total:int,done:int,percent:?int} $progress */ ?>
<?php if ($progress['percent'] === null): ?>
    <p class="kb-progress-label text-secondary">Pas encore de tâche</p>
<?php else: ?>
    <div class="kb-progress">
        <progress max="100" value="<?= (int) $progress['percent'] ?>" aria-label="Avancement"><?= (int) $progress['percent'] ?> %</progress>
        <span class="kb-progress-label"><strong><?= (int) $progress['percent'] ?> %</strong> · <?= (int) $progress['done'] ?>/<?= (int) $progress['total'] ?> tâche(s) terminée(s)</span>
    </div>
<?php endif; ?>
