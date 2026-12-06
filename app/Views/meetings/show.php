<?php
/**
 * @var array<string,mixed> $event @var array<string,mixed> $meeting @var list<array<string,mixed>> $items @var list<array<string,mixed>> $decisions
 * @var list<array<string,mixed>> $actions @var list<array<string,mixed>> $participants @var list<array<string,mixed>> $previousActions
 * @var bool $isOrganizer @var bool $canEdit @var bool $canWriteMinutes @var \App\Modules\Calendar\EventService $calendar @var array<string,string> $errors
 */
$id = (int) $event['id'];
$this->layout('layouts/app', ['title' => $event['title'], 'breadcrumbs' => [['Réunions', '/meetings'], [$event['title'], null]]]);
$published = $meeting['minutes_status'] === 'published';
$cancelled = $event['status'] !== 'confirmed';
$showMinutes = $published || $canEdit; // brouillon : rédacteurs seulement
$hasMinutes = $published || array_filter(array_column($items, 'notes')) !== [] || $decisions !== [] || $actions !== [];
$attendance = ['present' => 'Présent', 'absent' => 'Absent', 'excused' => 'Excusé'];
$me = (int) $currentUser['id'];
$decisionsBy = $actionsBy = [];
foreach ($decisions as $d) { $decisionsBy[(int) $d['item_id']][] = $d; }
foreach ($actions as $a) { $actionsBy[(int) $a['item_id']][] = $a; }
$today = (new DateTimeImmutable('now', $calendar->timezone()))->format('Y-m-d');
$block = function (int $itemId) use ($decisionsBy, $actionsBy, $me, $event, $today): string {
    $html = '';
    foreach ($decisionsBy[$itemId] ?? [] as $d) {
        $html .= '<p class="kb-minutes-decision"><strong>Décision :</strong> ' . e($d['text']) . '</p>';
    }
    if (($actionsBy[$itemId] ?? []) !== []) {
        $html .= '<ul class="kb-actions kb-actions-compact">';
        foreach ($actionsBy[$itemId] as $a) {
            $a += ['overdue' => $a['status'] === 'open' && $a['due_date'] !== null && $a['due_date'] < $today];
            $html .= '<li class="kb-action' . ($a['status'] === 'done' ? ' kb-action-done' : '') . '"><div class="kb-action-text"><span class="kb-action-title">' . (!empty($a['linked_task_id']) && ((int) $a['assignee_id'] === $me || (int) $event['organizer_id'] === $me) ? '<a href="' . e(url('/tasks/' . (int) $a['linked_task_id'])) . '">' . e($a['title']) . '</a>' : e($a['title'])) . '</span>'
                . '<span class="kb-action-meta">' . e($a['assignee_name']) . ($a['due_date'] ? ' · pour le ' . e(date('d/m/Y', strtotime((string) $a['due_date']))) : '') . ($a['status'] === 'done' ? ' · faite' : ($a['overdue'] ? ' · <span class="text-alert fw-semibold">en retard</span>' : '')) . '</span></div>'
                . ((int) $a['assignee_id'] === $me || (int) $event['organizer_id'] === $me ? $this->partial('meetings/_action_toggle', ['a' => $a, 'back' => 'meeting']) : '')
                . '</li>';
        }
        $html .= '</ul>';
    }
    return $html;
};
?>
<div class="kb-page-title">
    <div>
        <h1><?= e($event['title']) ?></h1>
        <p class="text-secondary m-0"><?= e($calendar->when($event)) ?><?= $event['location'] ? ' · ' . e($event['location']) : '' ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2 kb-no-print">
        <a class="btn btn-light" href="<?= e(url("/calendar/events/$id")) ?>"><i data-lucide="calendar-days" aria-hidden="true"></i> Évènement</a>
        <?php if ($canEdit && !$cancelled && !$published): ?>
            <a class="btn btn-outline-primary" href="<?= e(url("/meetings/$id/agenda")) ?>"><i data-lucide="list-ordered" aria-hidden="true"></i> Ordre du jour</a>
            <?php if ($items !== []): ?>
                <form method="post" action="<?= e(url("/meetings/$id/convene")) ?>" data-confirm="Envoyer la convocation aux participants (notification et email) ?" data-confirm-action="Envoyer">
                    <?= csrf_field() ?><button class="btn btn-outline-primary" type="submit"><i data-lucide="send" aria-hidden="true"></i> <?= $meeting['convened_at'] ? 'Renvoyer la convocation' : 'Envoyer la convocation' ?></button>
                </form>
            <?php endif; ?>
            <?php if ($canWriteMinutes): ?>
                <a class="btn btn-primary" href="<?= e(url("/meetings/$id/minutes")) ?>"><i data-lucide="notebook-pen" aria-hidden="true"></i> <?= $hasMinutes ? 'Continuer le compte rendu' : 'Rédiger le compte rendu' ?></a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($isOrganizer && $published && !$cancelled): ?>
            <form method="post" action="<?= e(url("/meetings/$id/reopen")) ?>" data-confirm="Rouvrir le compte rendu pour le modifier ? Il repassera en brouillon ; la rediffusion préviendra à nouveau les participants." data-confirm-action="Rouvrir">
                <?= csrf_field() ?><button class="btn btn-outline-secondary" type="submit">Rouvrir le compte rendu</button>
            </form>
        <?php endif; ?>
        <button class="btn btn-light" type="button" data-print><i data-lucide="printer" aria-hidden="true"></i> Imprimer</button>
    </div>
</div>
<?php foreach (['convene', 'secretary', 'version'] as $k): ?>
    <?php if (isset($errors[$k])): ?><div class="alert alert-danger" role="alert"><?= e($errors[$k]) ?></div><?php endif; ?>
<?php endforeach; ?>
<?php if ($cancelled): ?><div class="alert alert-warning" role="status">Cette réunion est annulée : elle reste consultable mais n'est plus modifiable.</div><?php endif; ?>

<p class="kb-meeting-state">
    <?php if ($published): ?>
        <span class="kb-badge kb-badge-ok">Compte rendu diffusé</span> le <?= e(format_date((string) $meeting['published_at'])) ?>
    <?php elseif ($meeting['convened_at']): ?>
        <span class="kb-badge kb-badge-info">Convocation envoyée</span> le <?= e(format_date((string) $meeting['convened_at'])) ?>
    <?php else: ?>
        <span class="kb-badge kb-badge-muted">En préparation</span>
    <?php endif; ?>
    · Organisateur : <?= e($event['organizer_name'] ?? '—') ?>
    · Secrétaire : <?= e($meeting['secretary_name'] ?? 'aucun') ?>
</p>

<div class="row g-4">
    <div class="col-lg-8">
        <section class="card mb-4" aria-labelledby="agenda-title">
            <h2 class="card-header h6 m-0" id="agenda-title"><?= $showMinutes && $hasMinutes ? ($published ? 'Compte rendu' : 'Compte rendu (brouillon, visible des rédacteurs seulement)') : 'Ordre du jour' ?></h2>
            <?php if ($items === []): ?>
                <div class="card-body text-secondary">L'ordre du jour n'est pas encore préparé.</div>
            <?php else: ?>
                <ol class="kb-agenda">
                    <?php foreach ($items as $item): ?>
                        <li>
                            <div class="kb-agenda-head">
                                <span class="fw-semibold"><?= e($item['title']) ?></span>
                                <span class="text-secondary small"><?= $item['duration_minutes'] ? (int) $item['duration_minutes'] . ' min' : '' ?><?= $item['presenter_name'] ? ($item['duration_minutes'] ? ' · ' : '') . e($item['presenter_name']) : '' ?></span>
                            </div>
                            <?php if ($showMinutes): ?>
                                <?php if (!empty($item['notes'])): ?><div class="kb-minutes-notes"><?= nl2br(e($item['notes'])) ?></div><?php endif; ?>
                                <?= $block((int) $item['id']) ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
            <?php if ($showMinutes && (($decisionsBy[0] ?? []) !== [] || ($actionsBy[0] ?? []) !== [])): ?>
                <div class="card-body border-top">
                    <h3 class="h6">Hors ordre du jour</h3>
                    <?= $block(0) ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($previousActions !== []): ?>
            <section class="card mb-4" aria-labelledby="prev-title">
                <h2 class="card-header h6 m-0" id="prev-title">Actions encore ouvertes des réunions précédentes</h2>
                <ul class="kb-actions kb-actions-compact px-3">
                    <?php foreach ($previousActions as $a): ?>
                        <li class="kb-action"><div class="kb-action-text"><span class="kb-action-title"><?= e($a['title']) ?></span>
                            <span class="kb-action-meta"><?= e($a['assignee_name']) ?><?= $a['due_date'] ? ' · pour le ' . e(date('d/m/Y', strtotime((string) $a['due_date']))) : '' ?> · décidée <?= e($calendar->when($a)) ?></span></div>
                            <?php if ((int) $a['assignee_id'] === $me || $isOrganizer): ?><?= $this->partial('meetings/_action_toggle', ['a' => $a, 'back' => 'meeting', 'from' => $id]) ?><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    </div>
    <div class="col-lg-4">
        <section class="card mb-4" aria-labelledby="people-title">
            <h2 class="card-header h6 m-0" id="people-title">Participants (<?= count($participants) ?>)</h2>
            <ul class="kb-cal-people">
                <?php foreach ($participants as $p): ?>
                    <li><?= avatar($p) ?> <span><?= e($p['first_name'] . ' ' . $p['last_name']) ?></span>
                        <?php if ($showMinutes && $p['attendance'] !== null): ?><span class="kb-cal-resp"><?= e($attendance[$p['attendance']]) ?></span><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php if ($isOrganizer && !$cancelled): ?>
            <form class="card kb-no-print" method="post" action="<?= e(url("/meetings/$id/secretary")) ?>">
                <?= csrf_field() ?>
                <div class="card-body">
                    <label class="form-label" for="secretary">Secrétaire de séance</label>
                    <select class="form-select mb-2" id="secretary" name="secretary">
                        <option value="">Aucun (vous rédigez seul)</option>
                        <?php foreach ($participants as $p): if ((int) $p['user_id'] === $me) { continue; } ?>
                            <option value="<?= (int) $p['user_id'] ?>"<?= (int) $meeting['secretary_id'] === (int) $p['user_id'] ? ' selected' : '' ?>><?= e($p['first_name'] . ' ' . $p['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="small text-secondary">Le secrétaire peut préparer l'ordre du jour, convoquer, rédiger et diffuser le compte rendu avec vous.</p>
                    <button class="btn btn-outline-primary" type="submit">Enregistrer</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
