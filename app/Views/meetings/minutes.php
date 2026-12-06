<?php
/**
 * @var array<string,mixed> $event @var array<string,mixed> $meeting @var list<array<string,mixed>> $items @var list<array<string,mixed>> $decisions
 * @var list<array<string,mixed>> $actions @var list<array<string,mixed>> $participants @var bool $canEdit @var bool $canWriteMinutes
 * @var array<string,string> $errors @var array<string,mixed> $old
 */
$id = (int) $event['id'];
$this->layout('layouts/app', ['title' => 'Compte rendu', 'breadcrumbs' => [['Réunions', '/meetings'], [$event['title'], "/meetings/$id"], ['Compte rendu', null]]]);
$locked = !$canEdit || $event['status'] !== 'confirmed' || $meeting['minutes_status'] === 'published' || !$canWriteMinutes;
$o = $old !== [];
$notes = $o ? (array) ($old['notes'] ?? []) : array_column($items, 'notes', 'id');
$att = $o ? (array) ($old['attendance'] ?? []) : array_column($participants, 'attendance', 'user_id');
$decRows = $o ? array_values(array_filter((array) ($old['decisions'] ?? []), 'is_array')) : array_map(static fn ($d) => ['item_id' => $d['item_id'], 'text' => $d['text']], $decisions);
$actRows = $o ? array_values(array_filter((array) ($old['actions'] ?? []), 'is_array'))
    : array_map(static fn ($a) => ['id' => $a['id'], 'item_id' => $a['item_id'], 'title' => $a['title'], 'assignee' => $a['assignee_id'], 'due' => $a['due_date']], $actions);
$decRows = array_merge($decRows, array_fill(0, 2, ['item_id' => '', 'text' => '']));
$participantIds = array_map('intval', array_column($participants, 'user_id'));
$assigneeNames = array_column($actions, 'assignee_name', 'assignee_id'); // responsable d'une tâche confiée hors des participants
$actRows = array_merge($actRows, array_fill(0, 2, ['item_id' => '', 'title' => '', 'assignee' => '', 'due' => '']));
$itemSelect = static function (string $name, string $fieldId, $value) use ($items): string {
    $html = '<select class="form-select" id="' . e($fieldId) . '" name="' . e($name) . '"><option value="">Hors ordre du jour</option>';
    foreach ($items as $n => $item) {
        $html .= '<option value="' . (int) $item['id'] . '"' . ((int) $value === (int) $item['id'] ? ' selected' : '') . '>' . ($n + 1) . '. ' . e(mb_strimwidth((string) $item['title'], 0, 50, '…')) . '</option>';
    }
    return $html . '</select>';
};
?>
<div class="kb-page-title"><h1>Compte rendu — <?= e($event['title']) ?></h1></div>
<?php foreach (['version', 'minutes'] as $k): ?>
    <?php if (isset($errors[$k])): ?><div class="alert alert-danger" role="alert"><?= e($errors[$k]) ?></div><?php endif; ?>
<?php endforeach; ?>
<?php if ($locked): ?>
    <div class="alert alert-info" role="status">
        <?= match (true) {
            $event['status'] !== 'confirmed' => 'Cette réunion est annulée : le compte rendu n\'est plus modifiable.',
            $meeting['minutes_status'] === 'published' => 'Le compte rendu est diffusé. L\'organisateur peut le rouvrir depuis la page de la réunion.',
            !$canEdit => 'Seuls l\'organisateur et le secrétaire de séance rédigent le compte rendu.',
            default => 'Le compte rendu se rédige à partir d\'une heure avant le début de la réunion.',
        } ?>
        <a href="<?= e(url("/meetings/$id")) ?>">Retour à la réunion</a>
    </div>
<?php else: ?>
<form method="post" action="<?= e(url("/meetings/$id/minutes")) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="version" value="<?= (int) ($old['version'] ?? $meeting['version']) ?>">

    <section class="card mb-4" aria-labelledby="notes-title">
        <h2 class="card-header h6 m-0" id="notes-title">Notes par point</h2>
        <div class="card-body">
            <?php if ($items === []): ?><p class="text-secondary m-0">Pas d'ordre du jour : notez les décisions et actions ci-dessous.</p><?php endif; ?>
            <?php foreach ($items as $n => $item): ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="notes-<?= (int) $item['id'] ?>"><?= $n + 1 ?>. <?= e($item['title']) ?></label>
                    <textarea class="form-control<?= invalid($errors, 'notes.' . $item['id']) ?>" id="notes-<?= (int) $item['id'] ?>" name="notes[<?= (int) $item['id'] ?>]" rows="4"><?= e($notes[$item['id']] ?? '') ?></textarea>
                    <?= field_error($errors, 'notes.' . $item['id']) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="att-title">
        <h2 class="card-header h6 m-0" id="att-title">Présence</h2>
        <ul class="list-unstyled m-0 kb-attendance">
            <?php foreach ($participants as $p): $uid = (int) $p['user_id']; ?>
                <li>
                    <fieldset>
                        <legend class="kb-attendance-name"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></legend>
                        <div class="kb-status-choices">
                            <?php foreach (['present' => 'Présent', 'absent' => 'Absent', 'excused' => 'Excusé'] as $v => $label): ?>
                                <input class="btn-check" type="radio" name="attendance[<?= $uid ?>]" value="<?= $v ?>" id="att-<?= $uid ?>-<?= $v ?>"<?= ($att[$uid] ?? '') === $v ? ' checked' : '' ?>>
                                <label class="btn btn-outline-secondary btn-sm" for="att-<?= $uid ?>-<?= $v ?>"><?= $label ?></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card mb-4" aria-labelledby="dec-title">
        <h2 class="card-header h6 m-0" id="dec-title">Décisions</h2>
        <div class="card-body">
            <p class="small text-secondary">Videz le texte d'une décision pour la retirer.</p>
            <?php foreach ($decRows as $i => $d): ?>
                <fieldset class="kb-minutes-row kb-minutes-row-2">
                    <legend class="visually-hidden">Décision <?= $i + 1 ?></legend>
                    <div class="kb-minutes-wide">
                        <label class="form-label small" for="dec-<?= $i ?>">Décision</label>
                        <textarea class="form-control<?= invalid($errors, "decisions.$i") ?>" id="dec-<?= $i ?>" name="decisions[<?= $i ?>][text]" rows="2" maxlength="1000"><?= e($d['text'] ?? '') ?></textarea>
                        <?= field_error($errors, "decisions.$i") ?>
                    </div>
                    <div>
                        <label class="form-label small" for="dec-item-<?= $i ?>">Point</label>
                        <?= $itemSelect("decisions[$i][item_id]", "dec-item-$i", $d['item_id'] ?? '') ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="act-title">
        <h2 class="card-header h6 m-0" id="act-title">Actions</h2>
        <div class="card-body">
            <p class="small text-secondary">Chaque responsable est prévenu à la diffusion du compte rendu. Videz l'intitulé pour retirer une action.</p>
            <?php foreach ($actRows as $i => $a): ?>
                <fieldset class="kb-minutes-row">
                    <legend class="visually-hidden">Action <?= $i + 1 ?></legend>
                    <?php if (!empty($a['id'])): ?><input type="hidden" name="actions[<?= $i ?>][id]" value="<?= (int) $a['id'] ?>"><?php endif; ?>
                    <div class="kb-minutes-wide">
                        <label class="form-label small" for="act-<?= $i ?>">Action</label>
                        <input class="form-control<?= invalid($errors, "actions.$i.title") ?>" id="act-<?= $i ?>" name="actions[<?= $i ?>][title]" maxlength="255" value="<?= e($a['title'] ?? '') ?>">
                        <?= field_error($errors, "actions.$i.title") ?>
                    </div>
                    <div>
                        <label class="form-label small" for="act-who-<?= $i ?>">Responsable</label>
                        <select class="form-select<?= invalid($errors, "actions.$i.assignee") ?>" id="act-who-<?= $i ?>" name="actions[<?= $i ?>][assignee]">
                            <option value="">—</option>
                            <?php $who = (int) ($a['assignee'] ?? 0); if ($who > 0 && !in_array($who, $participantIds, true) && isset($assigneeNames[$who])): ?>
                                <option value="<?= $who ?>" selected><?= e($assigneeNames[$who]) ?> (tâche confiée)</option>
                            <?php endif; ?>
                            <?php foreach ($participants as $p): ?>
                                <option value="<?= (int) $p['user_id'] ?>"<?= (int) ($a['assignee'] ?? 0) === (int) $p['user_id'] ? ' selected' : '' ?>><?= e($p['first_name'] . ' ' . $p['last_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, "actions.$i.assignee") ?>
                    </div>
                    <div>
                        <label class="form-label small" for="act-due-<?= $i ?>">Échéance</label>
                        <input class="form-control<?= invalid($errors, "actions.$i.due") ?>" type="date" id="act-due-<?= $i ?>" name="actions[<?= $i ?>][due]" value="<?= e((string) ($a['due'] ?? '')) ?>">
                        <?= field_error($errors, "actions.$i.due") ?>
                    </div>
                    <div>
                        <label class="form-label small" for="act-item-<?= $i ?>">Point</label>
                        <?= $itemSelect("actions[$i][item_id]", "act-item-$i", $a['item_id'] ?? '') ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="kb-sticky-actions">
        <button class="btn btn-primary" type="submit">Enregistrer le brouillon</button>
        <button class="btn btn-success" type="submit" name="publish" value="1" data-confirm-submit="Diffuser le compte rendu ? Les participants et les responsables d'actions seront prévenus, et le compte rendu sera verrouillé.">Enregistrer et diffuser</button>
        <a class="btn btn-light" href="<?= e(url("/meetings/$id")) ?>">Retour à la réunion</a>
    </div>
</form>
<?php endif; ?>
