<?php /** @var array<string,mixed> $a @var \App\Modules\Calendar\EventService $calendar @var string $back */ ?>
<li class="kb-action<?= $a['status'] === 'done' ? ' kb-action-done' : '' ?>">
    <div class="kb-action-text">
        <span class="kb-action-title"><?= e($a['title']) ?></span>
        <span class="kb-action-meta">
            <?php if ($a['status'] === 'done'): ?>Faite<?php elseif ($a['due_date'] !== null): ?><span class="<?= (int) $a['overdue'] === 1 ? 'text-alert fw-semibold' : '' ?>"><?= (int) $a['overdue'] === 1 ? 'En retard · ' : '' ?>pour le <?= e(date('d/m/Y', strtotime((string) $a['due_date']))) ?></span><?php else: ?>Sans échéance<?php endif; ?>
            · <?php if ((int) $a['can_open'] > 0): ?><a href="<?= e(url('/meetings/' . (int) $a['event_id'])) ?>"><?= e($a['meeting_title']) ?></a><?php else: ?><?= e($a['meeting_title']) ?><?php endif; ?>, <?= e($calendar->when($a)) ?>
        </span>
    </div>
    <?= $this->partial('meetings/_action_toggle', ['a' => $a, 'back' => $back]) ?>
</li>
