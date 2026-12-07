<?php
/**
 * Cartes-compteurs cliquables (accueil et bandeaux des pages, lots 11 et 12).
 * @var list<array{n:int,label:string,short?:string,url:string,icon:string,tone:string}> $counters
 */
?>
<ul class="kb-counters">
    <?php foreach ($counters as $c): ?>
        <li>
            <a class="kb-counter" href="<?= e(url($c['url'])) ?>">
                <span class="kb-tone kb-tone-<?= e($c['tone']) ?>" aria-hidden="true"><i data-lucide="<?= e($c['icon']) ?>"></i></span>
                <span><strong class="kb-tone-text-<?= e($c['tone']) ?>"><span aria-hidden="true"><?= str_pad((string) min(99, $c['n']), 2, '0', STR_PAD_LEFT) ?><?= $c['n'] > 99 ? '+' : '' ?></span><span class="visually-hidden"><?= (int) $c['n'] ?> </span></strong><span class="kb-counter-label"><span class="kb-long"><?= e($c['label']) ?></span><span class="kb-short" aria-hidden="true"><?= e($c['short'] ?? $c['label']) ?></span></span></span>
                <i class="kb-counter-go" data-lucide="chevron-right" aria-hidden="true"></i>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
