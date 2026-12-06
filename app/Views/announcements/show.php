<?php
/**
 * @var array<string,mixed> $announcement @var list<array<string,mixed>> $departments @var list<array<string,mixed>> $attachments
 * @var bool $canManage @var array<string,mixed>|null $tracking
 */
$a = $announcement;
$id = (int) $a['id'];
$this->layout('layouts/app', ['title' => $a['title'], 'breadcrumbs' => [['Annonces', '/announcements'], [$a['title'], null]]]);
$expired = $a['expires_at'] !== null && $a['expires_at'] <= now_utc();
$people = static fn (array $rows): string => implode(', ', array_map(static fn ($r) => e($r['first_name'] . ' ' . $r['last_name']) . ($r['department'] ? ' <span class="text-secondary">(' . e($r['department']) . ')</span>' : ''), $rows));
?>
<article class="kb-ann">
    <div class="kb-page-title">
        <div>
            <h1><?= e($a['title']) ?></h1>
            <p class="text-secondary m-0">
                <?php if ((int) $a['important']): ?><span class="kb-badge kb-badge-warn">Importante</span><?php endif; ?>
                <?= e((string) $a['author_name']) ?>
                <?php if ($a['published_at']): ?> · publiée le <?= e(format_date($a['published_at'])) ?><?php elseif ($a['status'] === 'scheduled'): ?> · programmée le <?= e(format_date($a['publish_at'])) ?><?php else: ?> · brouillon<?php endif; ?>
                <?php if ($a['edited_at']): ?> · modifiée le <?= e(format_date($a['edited_at'])) ?><?php endif; ?>
                <?php if ($a['expires_at']): ?> · <?= $expired ? 'expirée' : 'visible jusqu\'au' ?> <?= e(format_date(gmdate('Y-m-d H:i:s', strtotime($a['expires_at'] . ' UTC') - 1), 'd/m/Y')) ?><?php endif; ?>
                · <?= $a['audience'] === 'all' ? 'Toute l\'entreprise' : e(implode(', ', array_column($departments, 'name'))) ?>
                <?php if ($a['status'] === 'withdrawn'): ?> · <span class="kb-badge kb-badge-warn">Retirée</span><?php endif; ?>
            </p>
        </div>
        <?php if ($canManage && $a['status'] !== 'withdrawn'): ?>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-primary" href="<?= e(url("/announcements/$id/edit")) ?>"><i data-lucide="pencil" aria-hidden="true"></i> Modifier</a>
                <form method="post" action="<?= e(url("/announcements/$id/withdraw")) ?>" data-confirm="<?= $a['status'] === 'published' ? 'Retirer cette annonce ? Elle disparaîtra pour tous ses destinataires.' : 'Supprimer ce brouillon ?' ?>" data-confirm-action="<?= $a['status'] === 'published' ? 'Retirer' : 'Supprimer' ?>" data-confirm-danger>
                    <?= csrf_field() ?><button class="btn btn-outline-danger" type="submit"><i data-lucide="trash-2" aria-hidden="true"></i> <?= $a['status'] === 'published' ? 'Retirer' : 'Supprimer' ?></button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if ((int) $a['important'] && $a['is_recipient'] && $a['status'] === 'published' && (int) $a['author_id'] !== (int) $currentUser['id']): ?>
        <?php if ($a['acknowledged_at'] === null): ?>
            <form class="kb-ann-ack" method="post" action="<?= e(url("/announcements/$id/acknowledge")) ?>">
                <?= csrf_field() ?>
                <p class="m-0"><strong>Cette annonce demande votre confirmation.</strong> Lisez-la, puis confirmez.</p>
                <button class="btn btn-primary" type="submit"><i data-lucide="check" aria-hidden="true"></i> J'ai pris connaissance</button>
            </form>
        <?php else: ?>
            <p class="kb-ann-acked"><i data-lucide="check-circle" aria-hidden="true"></i> Vous avez confirmé votre prise de connaissance le <?= e(format_date($a['acknowledged_at'])) ?>.</p>
        <?php endif; ?>
    <?php endif; ?>

    <div class="card mb-4"><div class="card-body kb-ann-body"><?= linkify((string) $a['body']) ?></div></div>

    <?php if ($attachments !== []): ?>
        <section class="mb-4" aria-labelledby="att-title">
            <h2 class="h6" id="att-title">Pièces jointes</h2>
            <ul class="kb-ann-files">
                <?php foreach ($attachments as $f): $url = url('/announcements/attachments/' . (int) $f['id']); ?>
                    <li>
                        <?php if ($f['kind'] === 'image'): ?>
                            <a href="<?= e($url) ?>" target="_blank" rel="noopener"><img src="<?= e($url . '/thumb') ?>" alt="<?= e($f['original_name']) ?>" loading="lazy" width="<?= (int) ($f['width'] ?: 160) ?>" height="<?= (int) ($f['height'] ?: 120) ?>"></a>
                        <?php else: ?>
                            <a class="btn btn-light" href="<?= e($url) ?>"><i data-lucide="download" aria-hidden="true"></i> <?= e($f['original_name']) ?> <span class="text-secondary">(<?= e(format_bytes((int) $f['size'])) ?>)</span></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($tracking !== null): ?>
        <section class="card" aria-labelledby="track-title">
            <h2 class="card-header h6 m-0" id="track-title">Suivi</h2>
            <div class="card-body">
                <p class="kb-ann-stats">
                    <span><strong><?= $tracking['read'] ?></strong> / <?= $tracking['total'] ?> ont lu</span>
                    <?php if ((int) $a['important']): ?><span><strong><?= $tracking['acknowledged'] ?></strong> / <?= $tracking['total'] ?> ont confirmé</span><?php endif; ?>
                </p>
                <?php if ((int) $a['important'] && $tracking['unacknowledged'] !== []): ?>
                    <p class="small"><strong>Pas encore confirmé :</strong> <?= $people($tracking['unacknowledged']) ?></p>
                <?php elseif ($tracking['unread'] !== []): ?>
                    <p class="small"><strong>Pas encore lu :</strong> <?= $people($tracking['unread']) ?></p>
                <?php else: ?>
                    <p class="small m-0">Tout le monde est à jour.</p>
                <?php endif; ?>
                <?php if ($tracking['canRemind'] && ($tracking['unread'] !== [] || $tracking['unacknowledged'] !== [])): ?>
                    <form method="post" action="<?= e(url("/announcements/$id/remind")) ?>">
                        <?= csrf_field() ?><button class="btn btn-outline-primary" type="submit"><i data-lucide="bell-ring" aria-hidden="true"></i> Relancer</button>
                    </form>
                <?php elseif ($a['reminded_at']): ?>
                    <p class="small text-secondary m-0">Dernière relance le <?= e(format_date($a['reminded_at'])) ?> (une par 24 h au plus).</p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</article>
