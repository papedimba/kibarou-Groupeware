<?php /** @var array<string,mixed> $a @var string $back */ ?>
<form method="post" action="<?= e(url('/meetings/actions/' . (int) $a['id'])) ?>" class="kb-action-toggle">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($back) ?>">
    <?php if (!empty($from)): ?><input type="hidden" name="from" value="<?= (int) $from ?>"><?php endif; ?>
    <?php if ($a['status'] === 'open'): ?>
        <input type="hidden" name="done" value="1">
        <button class="btn btn-outline-success btn-sm" type="submit" aria-label="Marquer « <?= e($a['title']) ?> » comme faite"><i data-lucide="check" aria-hidden="true"></i> Fait</button>
    <?php else: ?>
        <input type="hidden" name="done" value="0">
        <button class="btn btn-outline-secondary btn-sm" type="submit" aria-label="Rouvrir « <?= e($a['title']) ?> »">Rouvrir</button>
    <?php endif; ?>
</form>
