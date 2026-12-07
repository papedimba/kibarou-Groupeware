<?php
/**
 * @var array<string,mixed> $request @var array<string,mixed> $snapshot @var array<string,mixed> $answers @var list<array<string,mixed>> $attachments
 * @var list<array<string,mixed>> $events @var list<array<string,mixed>> $timeline @var bool $canDecide @var bool $canCancel @var bool $canEdit
 * @var bool $canReassign @var array<string,string> $statuses @var array<int,string> $people
 */
$r = $request;
$id = (int) $r['id'];
$this->layout('layouts/app', ['title' => $r['title'], 'breadcrumbs' => [['Demandes', '/workflows'], [$r['title'], null]]]);
$badge = ['pending' => 'kb-badge-info', 'returned' => 'kb-badge-warn', 'approved' => 'kb-badge-ok', 'rejected' => 'kb-badge-danger', 'cancelled' => 'kb-badge-muted'];
$day = static fn (string $d): string => (new DateTimeImmutable($d))->format('d/m/Y');
$actions = ['submitted' => 'Demande déposée', 'approved' => 'Validée', 'rejected' => 'Refusée', 'returned' => 'Renvoyée pour complément', 'resubmitted' => 'Complétée et renvoyée',
    'cancelled' => 'Annulée', 'reassigned' => 'Réattribuée', 'skipped' => 'Étape sautée', 'reminded' => 'Rappel automatique au validateur'];
$states = ['todo' => ['À venir', 'circle'], 'current' => ['En cours', 'clock'], 'approved' => ['Validée', 'check-circle'], 'rejected' => ['Refusée', 'x-circle'],
    'returned' => ['Renvoyée', 'corner-up-left'], 'skipped' => ['Non requise', 'minus-circle']];
?>
<div class="kb-page-title">
    <div>
        <h1><?= e($r['title']) ?></h1>
        <p class="text-secondary m-0">
            <span class="kb-badge <?= $badge[$r['status']] ?>"><?= e($statuses[$r['status']]) ?></span>
            <?= e($r['requester_name']) ?><?php if ($r['requester_department']): ?> (<?= e($r['requester_department']) ?>)<?php endif; ?> · déposée le <?= e(format_date($r['created_at'])) ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canEdit): ?><a class="btn btn-primary" href="<?= e(url("/workflows/$id/edit")) ?>"><i data-lucide="pencil" aria-hidden="true"></i> Compléter</a><?php endif; ?>
        <?php if ($canCancel): ?>
            <form method="post" action="<?= e(url("/workflows/$id/cancel")) ?>" data-confirm="Annuler cette demande ?" data-confirm-action="Annuler la demande" data-confirm-danger>
                <?= csrf_field() ?><button class="btn btn-outline-danger" type="submit"><i data-lucide="x" aria-hidden="true"></i> Annuler la demande</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<ol class="kb-wf-steps" aria-label="Étapes de validation">
    <?php foreach ($timeline as $i => $s): [$label, $icon] = $states[$s['state']]; ?>
        <li class="is-<?= e($s['state']) ?>">
            <i data-lucide="<?= $icon ?>" aria-hidden="true"></i>
            <span><strong><?= e($s['label']) ?></strong>
                <span class="small"><?= e($label) ?><?php if ($s['who']): ?> — <?= e($s['who']) ?><?php elseif ($s['event'] && $s['event']['user_name']): ?> — <?= e($s['event']['user_name']) ?>, <?= e(format_date($s['event']['created_at'])) ?><?php endif; ?></span></span>
        </li>
    <?php endforeach; ?>
</ol>

<?php if ($canDecide): ?>
    <form class="card mb-4 kb-wf-decide" method="post" action="<?= e(url("/workflows/$id/decide")) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="step" value="<?= (int) $r['current_step'] ?>">
        <div class="card-body">
            <h2 class="h6">Votre décision</h2>
            <label class="form-label" for="comment">Commentaire <span class="text-secondary">(obligatoire pour refuser ou renvoyer)</span></label>
            <textarea class="form-control<?= invalid($errors, 'comment') ?>" id="comment" name="comment" rows="2" maxlength="2000"><?= e((string) ($old['comment'] ?? '')) ?></textarea>
            <?= field_error($errors, 'comment') ?>
            <?php if (isset($errors['decision'])): ?><p class="text-danger small m-0"><?= e($errors['decision']) ?></p><?php endif; ?>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button class="btn btn-primary" type="submit" name="decision" value="approve"><i data-lucide="check" aria-hidden="true"></i> Approuver</button>
                <button class="btn btn-outline-primary" type="submit" name="decision" value="return"><i data-lucide="corner-up-left" aria-hidden="true"></i> Renvoyer pour complément</button>
                <button class="btn btn-outline-danger" type="submit" name="decision" value="reject"><i data-lucide="x" aria-hidden="true"></i> Refuser</button>
            </div>
        </div>
    </form>
<?php endif; ?>

<section class="card mb-4" aria-labelledby="wf-data">
    <h2 class="card-header h6 m-0" id="wf-data"><?= e($snapshot['name']) ?></h2>
    <dl class="card-body kb-wf-data m-0">
        <?php foreach ($snapshot['fields'] as $f): $k = $f['key']; ?>
            <?php if ($f['type'] === 'file'): $mine = array_values(array_filter($attachments, static fn ($a) => $a['field_key'] === $k)); if ($mine === []) { continue; } ?>
                <dt><?= e($f['label']) ?></dt>
                <dd><ul class="kb-ann-files">
                    <?php foreach ($mine as $a): $url = url('/workflows/attachments/' . (int) $a['id']); ?>
                        <li><?php if ($a['kind'] === 'image'): ?><a href="<?= e($url) ?>" target="_blank" rel="noopener"><img src="<?= e($url . '/thumb') ?>" alt="<?= e($a['original_name']) ?>" loading="lazy" width="<?= (int) ($a['width'] ?: 160) ?>" height="<?= (int) ($a['height'] ?: 120) ?>"></a>
                        <?php else: ?><a class="btn btn-light" href="<?= e($url) ?>"><i data-lucide="download" aria-hidden="true"></i> <?= e($a['original_name']) ?> <span class="text-secondary">(<?= e(format_bytes((int) $a['size'])) ?>)</span></a><?php endif; ?></li>
                    <?php endforeach; ?>
                </ul></dd>
            <?php elseif (isset($answers[$k])): $val = $answers[$k]; ?>
                <dt><?= e($f['label']) ?></dt>
                <dd><?php if ($f['type'] === 'period'): ?>du <?= e($day($val['from'])) ?> au <?= e($day($val['to'])) ?>
                    <?php elseif ($f['type'] === 'date'): ?><?= e($day($val)) ?>
                    <?php elseif ($f['type'] === 'checkbox'): ?>Oui
                    <?php else: ?><?= linkify((string) $val) ?><?php endif; ?></dd>
            <?php endif; ?>
        <?php endforeach; ?>
    </dl>
</section>

<?php if ($canReassign): ?>
    <details class="card mb-4">
        <summary class="card-header h6 m-0">Réattribuer l'étape en cours</summary>
        <form class="card-body" method="post" action="<?= e(url("/workflows/$id/reassign")) ?>">
            <?= csrf_field() ?>
            <label class="form-label" for="reassign-to">Confier à</label>
            <select class="form-select mb-2" id="reassign-to" name="user_id" required>
                <option value="">Choisir…</option>
                <?php foreach ($people as $pid => $name): if ($pid === (int) $r['requester_id']) { continue; } ?><option value="<?= (int) $pid ?>"><?= e($name) ?></option><?php endforeach; ?>
            </select>
            <label class="form-label" for="reassign-comment">Commentaire (facultatif)</label>
            <input class="form-control mb-3" id="reassign-comment" name="comment" maxlength="1000">
            <button class="btn btn-outline-primary" type="submit">Réattribuer</button>
        </form>
    </details>
<?php endif; ?>

<section class="card" aria-labelledby="wf-history">
    <h2 class="card-header h6 m-0" id="wf-history">Historique</h2>
    <ul class="list-group list-group-flush">
        <?php foreach ($events as $ev): ?>
            <li class="list-group-item">
                <strong><?= e($actions[$ev['action']]) ?></strong><?php if ($ev['step'] !== null && isset($snapshot['steps'][(int) $ev['step']])): ?> · <?= e($snapshot['steps'][(int) $ev['step']]['label']) ?><?php endif; ?>
                <span class="text-secondary small"> — <?= $ev['user_name'] ? e($ev['user_name']) . ', ' : '' ?><?= e(format_date($ev['created_at'])) ?></span>
                <?php if ($ev['comment']): ?><p class="m-0 kb-wf-comment"><?= linkify((string) $ev['comment']) ?></p><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
