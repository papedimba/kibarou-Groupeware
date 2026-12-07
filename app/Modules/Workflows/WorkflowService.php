<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Chat\ChatAttachmentService;
use App\Modules\Notifications\Notifier;
use App\Services\AuditLogger;
use App\Services\Rbac;

/**
 * Demandes avec circuit de validation : étapes successives, chacune décidée par une personne (responsable, responsable
 * du service parent, direction ou personne nommée). Le type (formulaire et étapes) est copié dans la demande au dépôt.
 */
final class WorkflowService
{
    public const MAX_FILES = 5;
    public const MAX_FIELDS = 10;
    public const MAX_STEPS = 4;
    public const FIELD_TYPES = ['text' => 'Texte court', 'textarea' => 'Texte long', 'number' => 'Nombre', 'date' => 'Date', 'period' => 'Période (du… au…)',
        'choice' => 'Liste de choix', 'checkbox' => 'Case à cocher', 'file' => 'Pièce jointe'];
    public const APPROVERS = ['manager' => 'Responsable du service du demandeur', 'parent_manager' => 'Responsable du service parent',
        'direction' => 'Direction', 'user' => 'Personne nommée'];
    public const ICONS = ['plane', 'package', 'car', 'monitor', 'clipboard-list', 'wrench', 'file-text', 'hard-hat', 'credit-card', 'graduation-cap'];
    /** Jours ouvrés sans décision avant la première relance. */
    private const REMIND_AFTER = 2;

    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
        private readonly ChatAttachmentService $files,
        private readonly Rbac $rbac,
        private readonly string $timezone,
    ) {
    }

    // --- Types de demande ---

    /** @return list<array<string,mixed>> */
    public function types(bool $withInactive = false): array
    {
        $rows = $this->db->fetchAll('SELECT * FROM wf_types' . ($withInactive ? '' : ' WHERE is_active = 1') . ' ORDER BY sort, name');
        return array_map($this->decodeType(...), $rows);
    }

    /** @return array<string,mixed> */
    public function type(int $id, bool $activeOnly = true): array
    {
        $row = $this->db->fetch('SELECT * FROM wf_types WHERE id = ?' . ($activeOnly ? ' AND is_active = 1' : ''), [$id]) ?? throw new HttpException(404);
        return $this->decodeType($row);
    }

    /** @param array<string,mixed> $user @param array<string,mixed> $input */
    public function saveType(array $user, ?int $id, array $input): int
    {
        if (!$this->rbac->can($user, 'workflows.manage')) {
            throw new HttpException(403);
        }
        $old = $id !== null ? $this->type($id, false) : null;
        $errors = [];
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = 'Donnez un nom (80 caractères au plus).';
        }
        $icon = in_array($input['icon'] ?? '', self::ICONS, true) ? (string) $input['icon'] : 'clipboard-list';
        $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 255);
        $notify = (int) ($input['notify_user_id'] ?? 0);
        if ($notify > 0 && !$this->activeUser($notify)) {
            $errors['notify_user_id'] = 'Choisissez une personne active.';
        }

        $usedKeys = [];
        $fields = [];
        foreach (array_values((array) ($input['fields'] ?? [])) as $f) {
            $label = trim((string) ($f['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $type = isset(self::FIELD_TYPES[$f['type'] ?? '']) ? (string) $f['type'] : 'text';
            $options = $type === 'choice' ? array_values(array_unique(array_filter(array_map(static fn ($o) => mb_substr(trim($o), 0, 80), is_array($f['options'] ?? null) ? $f['options'] : explode(';', (string) ($f['options'] ?? '')))))) : [];
            if ($type === 'choice' && count($options) < 2) {
                $errors['fields'] = 'Une liste de choix demande au moins deux choix, séparés par « ; » (champ « ' . $label . ' »).';
            }
            $key = (string) ($f['key'] ?? '');
            $fields[] = ['key' => preg_match('/^f\d{1,2}$/', $key) ? $key : '', 'label' => mb_substr($label, 0, 80), 'type' => $type, 'required' => !empty($f['required']), 'options' => $options];
        }
        // Clés stables : un champ existant garde la sienne, un nouveau en reçoit une libre.
        foreach ($fields as $i => $f) {
            if ($f['key'] === '' || isset($usedKeys[$f['key']])) {
                $n = 1;
                while (isset($usedKeys["f$n"]) || in_array("f$n", array_column($fields, 'key'), true)) {
                    $n++;
                }
                $fields[$i]['key'] = "f$n";
            }
            $usedKeys[$fields[$i]['key']] = true;
        }
        if ($fields === [] || count($fields) > self::MAX_FIELDS) {
            $errors['fields'] ??= 'Prévoyez de 1 à ' . self::MAX_FIELDS . ' champs.';
        }
        $isLeave = !empty($input['is_leave']) ? 1 : 0;
        if ($isLeave && !in_array('period', array_column($fields, 'type'), true)) {
            $errors['is_leave'] = 'Un type « congé » doit avoir un champ « Période ».';
        }

        $steps = [];
        foreach (array_values((array) ($input['steps'] ?? [])) as $s) {
            $label = trim((string) ($s['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $approver = isset(self::APPROVERS[$s['approver'] ?? '']) ? (string) $s['approver'] : 'manager';
            $uid = $approver === 'user' ? (int) ($s['user_id'] ?? 0) : null;
            if ($approver === 'user' && !$this->eligible((int) $uid)) {
                $errors['steps'] = 'Choisissez la personne qui valide l\'étape « ' . $label . ' ».';
            }
            $steps[] = ['label' => mb_substr($label, 0, 80), 'approver' => $approver, 'user_id' => $uid, 'min_days' => max(0, min(60, (int) ($s['min_days'] ?? 0)))];
        }
        if ($steps === [] || count($steps) > self::MAX_STEPS) {
            $errors['steps'] ??= 'Prévoyez de 1 à ' . self::MAX_STEPS . ' étapes.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $row = ['name' => $name, 'icon' => $icon, 'description' => $description !== '' ? $description : null, 'is_leave' => $isLeave,
            'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE), 'steps' => json_encode($steps, JSON_UNESCAPED_UNICODE),
            'notify_user_id' => $notify > 0 ? $notify : null, 'is_active' => !empty($input['is_active']) ? 1 : 0, 'updated_at' => now_utc()];
        if ($old === null) {
            $id = $this->db->insert('wf_types', $row + ['sort' => (int) $this->db->value('SELECT COALESCE(MAX(sort), 0) + 1 FROM wf_types'), 'created_at' => now_utc()]);
        } else {
            $this->db->update('wf_types', $row, ['id' => $id]);
        }
        $this->audit->log((int) $user['id'], 'workflow.type_saved', 'wf_type', $id, ['name' => $name]);
        return $id;
    }

    // --- Demandes ---

    /**
     * Dépôt d'une demande : formulaire contrôlé d'après le type, copie du type, première étape.
     * @param array<string,mixed> $user @param array<string,mixed> $input @param array<string,list<array<string,mixed>>> $uploads par champ
     */
    public function submit(array $user, int $typeId, array $input, array $uploads): int
    {
        $type = $this->type($typeId);
        $snapshot = ['name' => $type['name'], 'icon' => $type['icon'], 'is_leave' => (int) $type['is_leave'], 'fields' => $type['fields'],
            'steps' => $type['steps'], 'notify_user_id' => $type['notify_user_id'] !== null ? (int) $type['notify_user_id'] : null];
        [$data, $stored] = $this->validateAndStore($snapshot, $input, $uploads, []);
        try {
            return $this->db->transaction(function () use ($user, $type, $snapshot, $data, $stored) {
                [$from, $to] = $this->leavePeriod($snapshot, $data);
                $id = $this->db->insert('wf_requests', ['type_id' => $type['id'], 'type_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                    'requester_id' => $user['id'], 'title' => $this->title($snapshot, $data), 'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                    'status' => 'pending', 'leave_from' => $from, 'leave_to' => $to, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
                $this->insertFiles($id, $stored);
                $this->event($id, (int) $user['id'], 'submitted', null);
                $this->startStep($id, 0);
                return $id;
            });
        } catch (\Throwable $e) {
            $this->files->deleteFiles(array_merge(...array_values($stored ?: [[]])));
            throw $e;
        }
    }

    /** Demande renvoyée pour complément : corrigée par le demandeur, le circuit reprend à l'étape qui l'a renvoyée. @param array<string,mixed> $user @param array<string,mixed> $input @param array<string,list<array<string,mixed>>> $uploads */
    public function resubmit(array $user, int $id, array $input, array $uploads): void
    {
        $r = $this->visible($user, $id) ?? throw new HttpException(404);
        if ((int) $r['requester_id'] !== (int) $user['id'] || $r['status'] !== 'returned') {
            throw new HttpException(403, 'Cette demande ne peut pas être modifiée.');
        }
        $snapshot = $this->snapshot($r);
        $existing = $this->db->fetchAll('SELECT * FROM wf_attachments WHERE request_id = ?', [$id]);
        $remove = array_values(array_intersect(array_map('intval', array_column($existing, 'id')), array_map('intval', (array) ($input['remove_files'] ?? []))));
        $kept = array_values(array_filter($existing, static fn ($f) => !in_array((int) $f['id'], $remove, true)));
        [$data, $stored] = $this->validateAndStore($snapshot, $input, $uploads, $kept);
        try {
            $gone = $this->db->transaction(function () use ($user, $id, $snapshot, $data, $stored, $remove) {
                $r = $this->db->fetch('SELECT * FROM wf_requests WHERE id = ? FOR UPDATE', [$id]);
                if ($r === null || $r['status'] !== 'returned') {
                    throw new ValidationException(['request' => 'Cette demande a déjà été traitée.']);
                }
                [$from, $to] = $this->leavePeriod($snapshot, $data);
                $this->db->update('wf_requests', ['title' => $this->title($snapshot, $data), 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'status' => 'pending',
                    'leave_from' => $from, 'leave_to' => $to, 'updated_at' => now_utc()], ['id' => $id]);
                $this->insertFiles($id, $stored);
                if ($remove !== []) {
                    $in = implode(',', $remove);
                    $gone = $this->db->fetchAll("SELECT * FROM wf_attachments WHERE request_id = ? AND id IN ($in)", [$id]);
                    $this->db->run("DELETE FROM wf_attachments WHERE request_id = ? AND id IN ($in)", [$id]);
                }
                $this->event($id, (int) $user['id'], 'resubmitted', (int) $r['current_step']);
                $this->startStep($id, (int) $r['current_step']);
                return $gone ?? [];
            });
        } catch (\Throwable $e) {
            $this->files->deleteFiles(array_merge(...array_values($stored ?: [[]])));
            throw $e;
        }
        $this->files->deleteFiles($gone);
    }

    /**
     * Décision du validateur de l'étape en cours, sous verrou (une seule décision par étape).
     * @param array<string,mixed> $user
     */
    public function decide(array $user, int $id, string $decision, string $comment, int $step): void
    {
        $this->visible($user, $id) ?? throw new HttpException(404);
        if (!in_array($decision, ['approve', 'reject', 'return'], true)) {
            throw new HttpException(400);
        }
        $comment = trim(mb_substr($comment, 0, 2000));
        if ($decision !== 'approve' && $comment === '') {
            throw new ValidationException(['comment' => $decision === 'reject' ? 'Indiquez la raison du refus.' : 'Indiquez ce qu\'il faut compléter.']);
        }
        $uid = (int) $user['id'];
        $this->db->transaction(function () use ($user, $uid, $id, $decision, $comment, $step) {
            $r = $this->db->fetch('SELECT * FROM wf_requests WHERE id = ? FOR UPDATE', [$id]);
            if ($r === null || $r['status'] !== 'pending' || (int) $r['current_step'] !== $step) {
                throw new ValidationException(['decision' => 'Cette demande a déjà été traitée ou a changé d\'étape.']);
            }
            if (!$this->canDecide($user, $r)) {
                throw new HttpException(403, 'Vous n\'êtes pas le validateur de cette étape.');
            }
            $this->participant($id, $uid);
            $title = (string) $r['title'];
            $requester = (int) $r['requester_id'];
            if ($decision === 'approve') {
                $this->event($id, $uid, 'approved', $step, $comment !== '' ? $comment : null);
                $this->audit->log($uid, 'workflow.approved', 'wf_request', $id, ['step' => $step + 1]);
                $this->startStep($id, $step + 1);
                if ($this->db->value('SELECT status FROM wf_requests WHERE id = ?', [$id]) === 'pending') {
                    $this->notifier->notify($requester, 'workflow.decided', 'Étape validée, demande transmise à l\'étape suivante : ' . $this->short($title), '/workflows/' . $id, null, $uid);
                }
                return;
            }
            $status = $decision === 'reject' ? 'rejected' : 'returned';
            $this->db->update('wf_requests', ['status' => $status, 'decided_at' => $status === 'rejected' ? now_utc() : null, 'updated_at' => now_utc()], ['id' => $id]);
            $this->event($id, $uid, $status, $step, $comment);
            $this->audit->log($uid, 'workflow.' . $status, 'wf_request', $id, ['step' => $step + 1]);
            $this->notifier->notify($requester, 'workflow.decided', ($status === 'rejected' ? 'Demande refusée : ' : 'Demande à compléter : ') . $this->short($title),
                '/workflows/' . $id, null, $uid);
        });
    }

    /** Annulation par le demandeur : demande en cours, ou congé approuvé qui n'a pas commencé. @param array<string,mixed> $user */
    public function cancel(array $user, int $id): void
    {
        $this->visible($user, $id) ?? throw new HttpException(404);
        $uid = (int) $user['id'];
        $this->db->transaction(function () use ($uid, $id) {
            $r = $this->db->fetch('SELECT * FROM wf_requests WHERE id = ? FOR UPDATE', [$id]);
            if ($r === null || (int) $r['requester_id'] !== $uid || !$this->cancellable($r)) {
                throw new HttpException(403, 'Cette demande ne peut plus être annulée.');
            }
            $this->db->update('wf_requests', ['status' => 'cancelled', 'decided_at' => now_utc(), 'updated_at' => now_utc()], ['id' => $id]);
            $this->event($id, $uid, 'cancelled', $r['current_step'] !== null ? (int) $r['current_step'] : null);
            $this->audit->log($uid, 'workflow.cancelled', 'wf_request', $id, []);
            // Validateur en attente et personnes déjà intervenues : prévenus de l'annulation.
            $notify = array_map('intval', array_column($this->db->fetchAll('SELECT user_id FROM wf_participants WHERE request_id = ?', [$id]), 'user_id'));
            if ($r['status'] === 'pending' && $r['current_approver_id'] === null) {
                $notify = array_merge($notify, $this->directionIds($uid));
            }
            foreach (array_unique($notify) as $p) {
                if ($p !== $uid) {
                    $this->notifier->notify($p, 'workflow.decided', 'Demande annulée : ' . $this->short((string) $r['title']), '/workflows/' . $id, null, $uid);
                }
            }
        });
    }

    /** La direction confie l'étape en cours à une autre personne. @param array<string,mixed> $user */
    public function reassign(array $user, int $id, int $to, string $comment): void
    {
        if (!$this->rbac->can($user, 'workflows.oversee')) {
            throw new HttpException(403);
        }
        $this->db->transaction(function () use ($user, $id, $to, $comment) {
            $r = $this->db->fetch('SELECT * FROM wf_requests WHERE id = ? FOR UPDATE', [$id]) ?? throw new HttpException(404);
            if ($r['status'] !== 'pending') {
                throw new ValidationException(['reassign' => 'Seule une demande en attente peut être réattribuée.']);
            }
            if ((int) $r['requester_id'] === (int) $user['id']) {
                throw new HttpException(403, 'Vous ne pouvez pas choisir le validateur de votre propre demande.');
            }
            if ($to === (int) $r['requester_id'] || !$this->eligible($to)) {
                throw new ValidationException(['reassign' => 'Choisissez une personne active qui a accès aux demandes, autre que le demandeur.']);
            }
            $this->db->update('wf_requests', ['current_approver_id' => $to, 'step_since' => now_utc(), 'reminded_at' => null, 'updated_at' => now_utc()], ['id' => $id]);
            $this->participant($id, $to);
            $name = (string) $this->db->value("SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ?", [$to]);
            $this->event($id, (int) $user['id'], 'reassigned', (int) $r['current_step'], trim('Confiée à ' . $name . '. ' . mb_substr(trim($comment), 0, 1000)));
            $this->audit->log((int) $user['id'], 'workflow.reassigned', 'wf_request', $id, ['to' => $to]);
            $this->notifier->notify($to, 'workflow.to_approve', 'Demande à valider : ' . $this->short((string) $r['title']), '/workflows/' . $id, null, (int) $user['id']);
        });
    }

    // --- Lecture ---

    /** @param array<string,mixed> $user @return array<string,mixed> */
    public function show(array $user, int $id): array
    {
        $r = $this->visible($user, $id) ?? throw new HttpException(404);
        $snapshot = $this->snapshot($r);
        $events = $this->db->fetchAll(
            "SELECT e.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name FROM wf_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.request_id = ? ORDER BY e.id",
            [$id],
        );
        return [
            'request' => $r,
            'snapshot' => $snapshot,
            'answers' => json_decode((string) $r['data'], true) ?: [],
            'attachments' => $this->db->fetchAll('SELECT * FROM wf_attachments WHERE request_id = ? ORDER BY id', [$id]),
            'events' => $events,
            'timeline' => $this->timeline($r, $snapshot, $events),
            'canDecide' => $r['status'] === 'pending' && $this->canDecide($user, $r),
            'canCancel' => (int) $r['requester_id'] === (int) $user['id'] && $this->cancellable($r),
            'canEdit' => (int) $r['requester_id'] === (int) $user['id'] && $r['status'] === 'returned',
            'canReassign' => $r['status'] === 'pending' && $this->rbac->can($user, 'workflows.oversee') && (int) $r['requester_id'] !== (int) $user['id'],
        ];
    }

    /**
     * Onglets : mine (mes demandes), todo (à valider), all (direction). @param array<string,mixed> $user
     * @return list<array<string,mixed>>
     */
    public function list(array $user, string $tab, string $status = ''): array
    {
        $uid = (int) $user['id'];
        [$where, $params] = match ($tab) {
            'todo' => $this->todoWhere($user),
            'all' => $this->rbac->can($user, 'workflows.oversee') ? ['1 = 1', []] : throw new HttpException(403),
            default => ['r.requester_id = ?', [$uid]],
        };
        if (in_array($status, ['pending', 'returned', 'approved', 'rejected', 'cancelled'], true)) {
            $where .= ' AND r.status = ?';
            $params[] = $status;
        }
        return $this->db->fetchAll(
            "SELECT r.id, r.title, r.status, r.current_step, r.step_since, r.created_at, r.updated_at, r.type_snapshot,
                    CONCAT(q.first_name, ' ', q.last_name) AS requester_name, CONCAT(a.first_name, ' ', a.last_name) AS approver_name
             FROM wf_requests r JOIN users q ON q.id = r.requester_id LEFT JOIN users a ON a.id = r.current_approver_id
             WHERE $where ORDER BY " . ($tab === 'todo' ? 'r.step_since' : 'r.updated_at DESC') . ', r.id DESC LIMIT 200',
            $params,
        );
    }

    /** Nombre de mes demandes par statut (bandeau de la page). @return array<string,int> */
    public function myCounts(int $userId): array
    {
        return array_map('intval', array_column($this->db->fetchAll('SELECT status, COUNT(*) AS n FROM wf_requests WHERE requester_id = ? GROUP BY status', [$userId]), 'n', 'status'));
    }

    /** @param array<string,mixed> $user */
    public function todoCount(array $user): int
    {
        [$where, $params] = $this->todoWhere($user);
        return (int) $this->db->value("SELECT COUNT(*) FROM wf_requests r WHERE $where", $params);
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    public function attachment(array $user, int $attachmentId): array
    {
        $f = $this->db->fetch('SELECT * FROM wf_attachments WHERE id = ?', [$attachmentId]) ?? throw new HttpException(404);
        $this->visible($user, (int) $f['request_id']) ?? throw new HttpException(404);
        return $f;
    }

    public function filePath(?string $relative): ?string
    {
        return $this->files->absolutePath($relative);
    }

    /** Personnes actives (choix d'un validateur nommé ou d'une réattribution). @return array<int,string> */
    public function people(): array
    {
        return array_column($this->db->fetchAll(
            "SELECT id, CONCAT(first_name, ' ', last_name) AS name FROM users WHERE status = 'active' AND deleted_at IS NULL ORDER BY last_name, first_name",
        ), 'name', 'id');
    }

    // --- Tâche planifiée ---

    /** cron:run — relances après 2 jours ouvrés sans décision (une par jour ouvré) ; statut « Congé » le premier jour d'un congé approuvé. @return array{reminded:int,leaves:int} */
    public function runScheduled(): array
    {
        $count = ['reminded' => 0, 'leaves' => 0];
        $today = $this->today();
        if ((int) (new \DateTimeImmutable($today))->format('N') <= 5) {
            foreach ($this->db->fetchAll("SELECT * FROM wf_requests WHERE status = 'pending' AND step_since IS NOT NULL") as $r) {
                if ($this->workdays($this->localDate((string) $r['step_since']), $today) < self::REMIND_AFTER
                    || ($r['reminded_at'] !== null && $this->localDate((string) $r['reminded_at']) >= $today)) {
                    continue;
                }
                if ($this->db->run('UPDATE wf_requests SET reminded_at = UTC_TIMESTAMP() WHERE id = ? AND status = ? AND (reminded_at IS NULL OR reminded_at = ?)',
                    [$r['id'], 'pending', $r['reminded_at']])->rowCount() !== 1) {
                    continue;
                }
                $this->event((int) $r['id'], null, 'reminded', (int) $r['current_step']);
                foreach ($this->approvers($r) as $uid) {
                    $this->notifier->notify($uid, 'workflow.reminder', 'Rappel : demande à valider — ' . $this->short((string) $r['title']), '/workflows/' . $r['id']);
                }
                $count['reminded']++;
            }
        }
        foreach ($this->db->fetchAll("SELECT * FROM wf_requests WHERE status = 'approved' AND leave_applied = 0 AND leave_from <= ? AND leave_to >= ?", [$today, $today]) as $r) {
            if (!(int) ($this->snapshot($r)['is_leave'] ?? 0)) {
                continue;
            }
            $this->applyLeave($r);
            $count['leaves']++;
        }
        return $count;
    }

    // --- Circuit ---

    /** Démarre la première étape applicable à partir de $from ; sans étape restante, la demande est approuvée. */
    private function startStep(int $id, int $from): void
    {
        $r = $this->db->fetch('SELECT * FROM wf_requests WHERE id = ?', [$id]);
        $snapshot = $this->snapshot($r);
        $requester = $this->db->fetch('SELECT id, department_id FROM users WHERE id = ?', [$r['requester_id']]) ?? ['id' => $r['requester_id'], 'department_id' => null];
        $steps = $snapshot['steps'];
        for ($i = $from; $i < count($steps); $i++) {
            $step = $steps[$i];
            if ((int) $step['min_days'] > 0 && $r['leave_from'] !== null && $this->workdays(null, (string) $r['leave_to'], (string) $r['leave_from']) < (int) $step['min_days']) {
                $this->event($id, null, 'skipped', $i, 'Étape non requise pour cette durée.');
                continue;
            }
            $approver = $this->resolve($step, $requester);
            if ($approver === false) {
                $this->event($id, null, 'skipped', $i, 'Aucun validateur disponible.');
                continue;
            }
            // Personne ne valide deux fois la même demande : l'étape est réputée faite par sa validation précédente.
            $done = array_map('intval', array_column($this->db->fetchAll("SELECT user_id FROM wf_events WHERE request_id = ? AND action = 'approved' AND user_id IS NOT NULL", [$id]), 'user_id'));
            if ($done !== [] && ($approver !== null ? in_array($approver, $done, true) : array_intersect($this->directionIds((int) $r['requester_id']), $done) !== [])) {
                $this->event($id, null, 'skipped', $i, 'Déjà validée par la même personne à l\'étape précédente.');
                continue;
            }
            $this->db->update('wf_requests', ['current_step' => $i, 'current_approver_id' => $approver, 'step_since' => now_utc(), 'reminded_at' => null, 'updated_at' => now_utc()], ['id' => $id]);
            $r['current_approver_id'] = $approver;
            foreach ($this->approvers($r) as $uid) {
                if ($approver !== null) {
                    $this->participant($id, $uid);
                }
                $this->notifier->notify($uid, 'workflow.to_approve', 'Demande à valider : ' . $this->short((string) $r['title']), '/workflows/' . $id, null, (int) $r['requester_id']);
            }
            return;
        }
        // Toutes les étapes franchies : approuvée.
        $this->db->update('wf_requests', ['status' => 'approved', 'current_approver_id' => null, 'decided_at' => now_utc(), 'updated_at' => now_utc()], ['id' => $id]);
        $this->notifier->notify((int) $r['requester_id'], 'workflow.decided', 'Demande approuvée : ' . $this->short((string) $r['title']), '/workflows/' . $id);
        $notify = $snapshot['notify_user_id'];
        if ($notify !== null && $notify !== (int) $r['requester_id'] && $this->activeUser($notify)) {
            $this->participant($id, $notify);
            $name = (string) $this->db->value("SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ?", [$r['requester_id']]);
            $this->notifier->notify($notify, 'workflow.decided', 'Demande approuvée à traiter : ' . $this->short((string) $r['title']) . ' (' . $name . ')', '/workflows/' . $id);
        }
        $r = $this->db->fetch('SELECT * FROM wf_requests WHERE id = ?', [$id]);
        if ((int) $snapshot['is_leave'] && $r['leave_from'] !== null && $r['leave_from'] <= $this->today() && $r['leave_to'] >= $this->today()) {
            $this->applyLeave($r);
        }
    }

    /**
     * Validateur d'une étape : id d'une personne, null = la direction (toute personne de la direction autre que le demandeur),
     * false = personne (étape sautée). Le demandeur n'est jamais son propre validateur.
     * @param array<string,mixed> $step @param array<string,mixed> $requester
     */
    private function resolve(array $step, array $requester): int|null|false
    {
        $rid = (int) $requester['id'];
        $deps = array_column($this->db->fetchAll('SELECT id, parent_id, manager_user_id FROM departments WHERE is_active = 1'), null, 'id');
        $dept = $requester['department_id'] !== null ? (int) $requester['department_id'] : null;
        if ($step['approver'] === 'user') {
            $uid = (int) $step['user_id'];
            if ($uid !== $rid && $this->eligible($uid)) {
                return $uid;
            }
        } elseif ($step['approver'] === 'manager' || $step['approver'] === 'parent_manager') {
            if ($step['approver'] === 'parent_manager') {
                $dept = $dept !== null && isset($deps[$dept]) && $deps[$dept]['parent_id'] !== null ? (int) $deps[$dept]['parent_id'] : null;
            }
            $seen = [];
            while ($dept !== null && isset($deps[$dept]) && !isset($seen[$dept])) {
                $seen[$dept] = true;
                $m = $deps[$dept]['manager_user_id'] !== null ? (int) $deps[$dept]['manager_user_id'] : 0;
                if ($m > 0 && $m !== $rid && $this->eligible($m)) {
                    return $m;
                }
                $dept = $deps[$dept]['parent_id'] !== null ? (int) $deps[$dept]['parent_id'] : null;
            }
        }
        return $this->directionIds($rid) !== [] ? null : false;
    }

    /** Personnes de la direction (workflows.oversee), sans le demandeur. @return list<int> */
    private function directionIds(int $exclude): array
    {
        $ids = array_map('intval', array_column($this->db->fetchAll(
            "SELECT DISTINCT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
             LEFT JOIN role_permissions rp ON rp.role_id = r.id LEFT JOIN permissions p ON p.id = rp.permission_id
             WHERE u.status = 'active' AND u.deleted_at IS NULL AND (r.slug = 'super_admin' OR p.slug = 'workflows.oversee') ORDER BY u.id",
        ), 'id'));
        return array_values(array_diff($ids, [$exclude]));
    }

    /** Personnes qui peuvent décider de l'étape en cours. @param array<string,mixed> $r @return list<int> */
    private function approvers(array $r): array
    {
        // Validateur désactivé depuis : la direction prend le relais (sinon la demande resterait bloquée sans alerte).
        return $r['current_approver_id'] !== null && $this->eligible((int) $r['current_approver_id'])
            ? [(int) $r['current_approver_id']] : $this->directionIds((int) $r['requester_id']);
    }

    /** @param array<string,mixed> $user @param array<string,mixed> $r */
    private function canDecide(array $user, array $r): bool
    {
        return $r['status'] === 'pending' && in_array((int) $user['id'], $this->approvers($r), true);
    }

    /** @param array<string,mixed> $r */
    private function cancellable(array $r): bool
    {
        return in_array($r['status'], ['pending', 'returned'], true)
            || ($r['status'] === 'approved' && $r['leave_from'] !== null && (int) ($this->snapshot($r)['is_leave'] ?? 0) && $r['leave_from'] > $this->today());
    }

    /** @param array<string,mixed> $user @return array{0:string,1:list<mixed>} */
    private function todoWhere(array $user): array
    {
        $uid = (int) $user['id'];
        if ($this->rbac->can($user, 'workflows.oversee') || $this->rbac->hasRole($user, 'super_admin')) {
            return ["r.status = 'pending' AND (r.current_approver_id = ? OR (r.requester_id <> ? AND (r.current_approver_id IS NULL
                     OR NOT EXISTS (SELECT 1 FROM users v WHERE v.id = r.current_approver_id AND v.status = 'active' AND v.deleted_at IS NULL))))", [$uid, $uid]];
        }
        return ["r.status = 'pending' AND r.current_approver_id = ?", [$uid]];
    }

    /** @param array<string,mixed> $user @return array<string,mixed>|null */
    private function visible(array $user, int $id): ?array
    {
        $r = $this->db->fetch(
            "SELECT r.*, CONCAT(q.first_name, ' ', q.last_name) AS requester_name, d.name AS requester_department, CONCAT(a.first_name, ' ', a.last_name) AS approver_name
             FROM wf_requests r JOIN users q ON q.id = r.requester_id LEFT JOIN departments d ON d.id = q.department_id LEFT JOIN users a ON a.id = r.current_approver_id
             WHERE r.id = ?",
            [$id],
        );
        if ($r === null) {
            return null;
        }
        $uid = (int) $user['id'];
        $ok = (int) $r['requester_id'] === $uid || $this->rbac->can($user, 'workflows.oversee')
            || (int) $r['current_approver_id'] === $uid
            || $this->db->value('SELECT 1 FROM wf_participants WHERE request_id = ? AND user_id = ?', [$id, $uid]) !== null;
        return $ok ? $r : null;
    }

    /** Frise des étapes : faite, en cours, à venir, sautée. @return list<array<string,mixed>> */
    private function timeline(array $r, array $snapshot, array $events): array
    {
        $out = [];
        foreach ($snapshot['steps'] as $i => $step) {
            $last = null;
            foreach ($events as $e) {
                if ($e['step'] !== null && (int) $e['step'] === $i && in_array($e['action'], ['approved', 'rejected', 'returned', 'skipped'], true)) {
                    $last = $e;
                }
            }
            $state = 'todo';
            if ($r['status'] === 'pending' && (int) $r['current_step'] === $i) {
                $state = 'current';
            } elseif ($last !== null && ($r['current_step'] === null || $i <= (int) $r['current_step'] || $r['status'] === 'approved')) {
                $state = $last['action'];
            } elseif ($r['status'] === 'returned' && (int) $r['current_step'] === $i) {
                $state = 'returned';
            }
            $out[] = ['label' => $step['label'], 'state' => $state, 'event' => $last,
                'who' => $state === 'current' ? ($r['approver_name'] ?? 'La direction') : null];
        }
        return $out;
    }

    // --- Formulaire ---

    /**
     * @param array<string,mixed> $snapshot @param array<string,mixed> $input @param array<string,list<array<string,mixed>>> $uploads
     * @param list<array<string,mixed>> $kept pièces jointes conservées
     * @return array{0:array<string,mixed>,1:array<string,list<array<string,mixed>>>}
     */
    private function validateAndStore(array $snapshot, array $input, array $uploads, array $kept): array
    {
        $errors = [];
        $data = [];
        $values = (array) ($input['f'] ?? []);
        $newCount = 0;
        foreach ($snapshot['fields'] as $f) {
            $key = $f['key'];
            $label = $f['label'];
            $raw = $values[$key] ?? null;
            // Champ falsifié (tableau au lieu d'une valeur, ou l'inverse) : traité comme vide.
            if ($f['type'] === 'period' ? !is_array($raw) || !is_string($raw['from'] ?? '') || !is_string($raw['to'] ?? '') : is_array($raw)) {
                $raw = null;
            }
            $required = (bool) $f['required'];
            switch ($f['type']) {
                case 'period':
                    $from = $this->strictDate((string) ($raw['from'] ?? ''));
                    $to = $this->strictDate((string) ($raw['to'] ?? ''));
                    if ($from === null && $to === null && !$required && trim((string) ($raw['from'] ?? '') . ($raw['to'] ?? '')) === '') {
                        break;
                    }
                    if ($from === null || $to === null) {
                        $errors[$key] = "Indiquez les dates de début et de fin ($label).";
                    } elseif ($to < $from) {
                        $errors[$key] = 'La date de fin est avant la date de début.';
                    } elseif ((new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days > 366) {
                        $errors[$key] = 'Une période ne peut pas dépasser un an.';
                    } else {
                        $data[$key] = ['from' => $from, 'to' => $to];
                    }
                    break;
                case 'date':
                    $v = trim((string) $raw);
                    if ($v !== '') {
                        $d = $this->strictDate($v);
                        $d === null ? $errors[$key] = "Date invalide ($label)." : $data[$key] = $d;
                    } elseif ($required) {
                        $errors[$key] = "Indiquez une date ($label).";
                    }
                    break;
                case 'number':
                    $v = str_replace(',', '.', trim((string) $raw));
                    if ($v !== '') {
                        is_numeric($v) && abs((float) $v) < 1e9 ? $data[$key] = $v : $errors[$key] = "Nombre invalide ($label).";
                    } elseif ($required) {
                        $errors[$key] = "Indiquez un nombre ($label).";
                    }
                    break;
                case 'choice':
                    $v = (string) $raw;
                    if ($v !== '') {
                        in_array($v, $f['options'], true) ? $data[$key] = $v : $errors[$key] = "Choix invalide ($label).";
                    } elseif ($required) {
                        $errors[$key] = "Faites un choix ($label).";
                    }
                    break;
                case 'checkbox':
                    if (!empty($raw)) {
                        $data[$key] = true;
                    } elseif ($required) {
                        $errors[$key] = "Cochez la case ($label).";
                    }
                    break;
                case 'file':
                    $n = count(array_filter($uploads[$key] ?? [], static fn ($u) => ($u['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
                    $newCount += $n;
                    if ($required && $n === 0 && !in_array($key, array_column($kept, 'field_key'), true)) {
                        $errors[$key] = "Ajoutez une pièce jointe ($label).";
                    }
                    break;
                default:
                    $v = trim(str_replace("\r\n", "\n", (string) $raw));
                    $max = $f['type'] === 'textarea' ? 5000 : 200;
                    if (mb_strlen($v) > $max) {
                        $errors[$key] = "$max caractères au plus ($label).";
                    } elseif ($v !== '') {
                        $data[$key] = $v;
                    } elseif ($required) {
                        $errors[$key] = "Champ obligatoire ($label).";
                    }
            }
        }
        if (count($kept) + $newCount > self::MAX_FILES) {
            $errors['files'] = 'Au plus ' . self::MAX_FILES . ' pièces jointes par demande.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $stored = [];
        try {
            foreach ($snapshot['fields'] as $f) {
                if ($f['type'] !== 'file') {
                    continue;
                }
                foreach ($uploads[$f['key']] ?? [] as $u) {
                    if (($u['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $stored[$f['key']][] = $this->files->process($u, 'workflows');
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->files->deleteFiles(array_merge(...array_values($stored ?: [[]])));
            if ($e instanceof ValidationException) {
                throw new ValidationException([$f['key'] => implode(' ', $e->errors)]);
            }
            throw $e;
        }
        return [$data, $stored];
    }

    /** @param array<string,list<array<string,mixed>>> $stored */
    private function insertFiles(int $id, array $stored): void
    {
        foreach ($stored as $key => $rows) {
            foreach ($rows as $s) {
                $this->db->insert('wf_attachments', $s + ['request_id' => $id, 'field_key' => $key]);
            }
        }
    }

    /** Titre affiché : type et première période ou première réponse. @param array<string,mixed> $snapshot @param array<string,mixed> $data */
    private function title(array $snapshot, array $data): string
    {
        $fmt = static fn (string $d): string => (new \DateTimeImmutable($d))->format('d/m/Y');
        foreach ($snapshot['fields'] as $f) {
            if ($f['type'] === 'period' && isset($data[$f['key']])) {
                $p = $data[$f['key']];
                return $snapshot['name'] . ' — ' . ($p['from'] === $p['to'] ? 'le ' . $fmt($p['from']) : 'du ' . $fmt($p['from']) . ' au ' . $fmt($p['to']));
            }
        }
        foreach ($snapshot['fields'] as $f) {
            if (in_array($f['type'], ['text', 'choice'], true) && isset($data[$f['key']])) {
                return mb_strimwidth($snapshot['name'] . ' — ' . $data[$f['key']], 0, 200, '…');
            }
        }
        return $snapshot['name'];
    }

    /** @param array<string,mixed> $snapshot @param array<string,mixed> $data @return array{0:?string,1:?string} */
    private function leavePeriod(array $snapshot, array $data): array
    {
        foreach ($snapshot['fields'] as $f) {
            if ($f['type'] === 'period' && isset($data[$f['key']])) {
                return [$data[$f['key']]['from'], $data[$f['key']]['to']];
            }
        }
        return [null, null];
    }

    // --- Congés et annuaire ---

    /** Statut « Congé » dans l'annuaire jusqu'à la fin du congé (une seule fois par demande). @param array<string,mixed> $r */
    private function applyLeave(array $r): void
    {
        if ($this->db->run('UPDATE wf_requests SET leave_applied = 1 WHERE id = ? AND leave_applied = 0', [$r['id']])->rowCount() !== 1) {
            return;
        }
        $current = $this->db->fetch('SELECT status, until_date FROM user_presence WHERE user_id = ?', [$r['requester_id']]);
        if ($current !== null && $current['status'] === 'leave' && $current['until_date'] !== null && $current['until_date'] >= $r['leave_to']) {
            return; // congé déjà posé jusqu'à une date plus lointaine
        }
        $this->db->run(
            "REPLACE INTO user_presence (user_id, status, site_label, note, start_date, until_date, set_by, updated_at)
             VALUES (?, 'leave', NULL, ?, ?, ?, NULL, UTC_TIMESTAMP())",
            [$r['requester_id'], 'Demande de congé approuvée', $this->today(), $r['leave_to']],
        );
    }

    // --- Outils ---

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function decodeType(array $row): array
    {
        $row['fields'] = json_decode((string) $row['fields'], true) ?: [];
        $row['steps'] = json_decode((string) $row['steps'], true) ?: [];
        return $row;
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private function snapshot(array $r): array
    {
        return json_decode((string) $r['type_snapshot'], true) ?: ['name' => 'Demande', 'icon' => 'clipboard-list', 'is_leave' => 0, 'fields' => [], 'steps' => [], 'notify_user_id' => null];
    }

    private function event(int $id, ?int $uid, string $action, ?int $step, ?string $comment = null): void
    {
        $this->db->insert('wf_events', ['request_id' => $id, 'user_id' => $uid, 'action' => $action, 'step' => $step, 'comment' => $comment, 'created_at' => now_utc()]);
    }

    private function participant(int $id, int $uid): void
    {
        $this->db->run('INSERT IGNORE INTO wf_participants (request_id, user_id) VALUES (?, ?)', [$id, $uid]);
    }

    /** Personne active qui a accès aux demandes (sinon l'alerte « à valider » mènerait à une page refusée). */
    private function eligible(int $id): bool
    {
        $u = $id > 0 ? $this->db->fetch("SELECT * FROM users WHERE id = ? AND status = 'active' AND deleted_at IS NULL", [$id]) : null;
        return $u !== null && $this->rbac->can($u, 'workflows.use');
    }

    private function activeUser(int $id): bool
    {
        return $id > 0 && $this->db->value("SELECT 1 FROM users WHERE id = ? AND status = 'active' AND deleted_at IS NULL", [$id]) !== null;
    }

    /**
     * Jours ouvrés (lundi-vendredi). Avec $after : jours ouvrés après $after jusqu'à $to inclus ;
     * avec $from : de $from à $to inclus.
     */
    private function workdays(?string $after, string $to, ?string $from = null): int
    {
        $d = $from !== null ? new \DateTimeImmutable($from) : (new \DateTimeImmutable((string) $after))->modify('+1 day');
        $end = new \DateTimeImmutable($to);
        $n = 0;
        for ($i = 0; $d <= $end && $i < 400; $d = $d->modify('+1 day'), $i++) {
            if ((int) $d->format('N') <= 5) {
                $n++;
            }
        }
        return $n;
    }

    private function strictDate(string $v): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v ? $v : null;
    }

    private function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone($this->timezone)))->format('Y-m-d');
    }

    private function localDate(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($this->timezone))->format('Y-m-d');
    }

    private function short(string $text): string
    {
        return mb_strimwidth($text, 0, 120, '…');
    }
}
