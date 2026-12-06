<?php

declare(strict_types=1);

namespace App\Modules\Projects;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Notifications\Notifier;
use App\Services\AuditLogger;
use App\Services\Rbac;

/**
 * Projets : un classeur de tâches avec des jalons. Lecture : membres (le chef de projet en est toujours un)
 * et permission `projects.view_all` ; gestion : chef de projet. L'avancement est calculé depuis les tâches.
 */
final class ProjectService
{
    public const STATUSES = ['preparing' => 'En préparation', 'active' => 'En cours', 'paused' => 'En pause', 'done' => 'Terminé'];
    private const MAX_MEMBERS = 100;

    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
        private readonly Rbac $rbac,
        private readonly string $timezone,
    ) {
    }

    /** @param array<string,mixed> $user */
    public function canCreate(array $user): bool
    {
        return $this->rbac->can($user, 'projects.create');
    }

    public function viewsAll(int $userId): bool
    {
        return $this->rbac->can(['id' => $userId], 'projects.view_all');
    }

    /** @param array<string,mixed> $actor @param array<string,mixed> $input */
    public function create(array $actor, array $input): int
    {
        if (!$this->canCreate($actor)) {
            throw new HttpException(403, 'Votre rôle ne permet pas de créer un projet.');
        }
        $me = (int) $actor['id'];
        $data = $this->validate($input, null);
        $id = $this->db->transaction(function () use ($data, $me) {
            $id = $this->db->insert('projects', $this->columns($data) + ['created_by' => $me, 'done_at' => $data['status'] === 'done' ? now_utc() : null,
                'created_at' => now_utc(), 'updated_at' => now_utc()]);
            $this->history($id, $me, 'created', null, null);
            foreach (array_unique([$data['lead_id'], $me, ...$data['members']]) as $uid) { // le créateur reste membre (il peut changer de chef)
                $this->db->insert('project_members', ['project_id' => $id, 'user_id' => $uid, 'added_by' => $me, 'added_at' => now_utc()]);
            }
            return $id;
        });
        $this->notifyAdded($actor, $id, $data['name'], array_unique([$data['lead_id'], ...$data['members']]));
        return $id;
    }

    /**
     * Le chef de projet modifie tout ; changer de chef : créateur, chef actuel ou administrateur.
     * @param array<string,mixed> $actor @param array<string,mixed> $input
     */
    public function update(array $actor, int $id, array $input): void
    {
        $me = (int) $actor['id'];
        $project = $this->visible($me, $id) ?? throw new HttpException(404);
        if (!$this->canChangeLead($actor, $project)) {
            throw new HttpException(403, 'Seul le chef de projet gère le projet.');
        }
        if (!$this->canManage($actor, $project)) { // créateur : seulement changer de chef de projet
            $input = ['name' => $project['name'], 'code' => $project['code'], 'description' => $project['description'], 'client' => $project['client'],
                'location' => $project['location'], 'status' => $project['status'], 'start' => $project['start_date'], 'end' => $project['end_date'],
                'members' => $this->memberIds($id), 'lead' => $input['lead'] ?? $project['lead_id']];
        }
        $data = $this->validate($input, $id);
        if ($data['lead_id'] !== (int) $project['lead_id'] && !$this->canChangeLead($actor, $project)) {
            throw new HttpException(403, 'Seuls le créateur du projet, son chef et un administrateur changent de chef de projet.');
        }
        $before = $this->memberIds($id);
        $wanted = array_values(array_unique([$data['lead_id'], ...$data['members']]));
        $removed = array_values(array_diff($before, $wanted));
        $busy = $removed === [] ? [] : $this->db->fetchAll(
            "SELECT DISTINCT CONCAT(u.first_name, ' ', u.last_name) AS name FROM tasks t JOIN users u ON u.id = t.assignee_id
             WHERE t.project_id = ? AND t.deleted_at IS NULL AND t.status <> 'done' AND t.assignee_id IN (" . implode(',', array_map('intval', $removed)) . ')',
            [$id],
        );
        if ($busy !== []) {
            throw new ValidationException(['members' => 'Impossible de retirer ' . implode(', ', array_column($busy, 'name')) . ' : des tâches ouvertes du projet leur sont confiées.']);
        }
        $added = array_values(array_diff($wanted, $before));
        $this->db->transaction(function () use ($id, $me, $project, $data, $added, $removed) {
            $this->db->update('projects', $this->columns($data) + ['updated_at' => now_utc(),
                'done_at' => $data['status'] === 'done' ? ($project['done_at'] ?? now_utc()) : null], ['id' => $id]);
            foreach (['name' => 'name', 'status' => 'status', 'start_date' => 'start', 'end_date' => 'end'] as $col => $field) {
                if ((string) $project[$col] !== (string) $data[$col]) {
                    $this->history($id, $me, $field, $project[$col], $data[$col]);
                }
            }
            if ($data['lead_id'] !== (int) $project['lead_id']) {
                $this->history($id, $me, 'lead', $this->userName((int) $project['lead_id']), $this->userName($data['lead_id']));
            }
            foreach ($added as $uid) {
                $this->db->insert('project_members', ['project_id' => $id, 'user_id' => $uid, 'added_by' => $me, 'added_at' => now_utc()]);
                $this->history($id, $me, 'member_added', null, $this->userName($uid));
            }
            foreach ($removed as $uid) {
                $this->db->run('DELETE FROM project_members WHERE project_id = ? AND user_id = ?', [$id, $uid]);
                $this->history($id, $me, 'member_removed', $this->userName($uid), null);
            }
        });
        $this->notifyAdded($actor, $id, $data['name'], $added);
    }

    /** Suppression (logique) : chef de projet ou administrateur, et plus aucune tâche ouverte. @param array<string,mixed> $actor */
    public function delete(array $actor, int $id): void
    {
        $project = $this->requireManageable($actor, $id);
        $open = (int) $this->db->value("SELECT COUNT(*) FROM tasks WHERE project_id = ? AND deleted_at IS NULL AND status <> 'done'", [$id]);
        if ($open > 0) {
            throw new ValidationException(['project' => "Ce projet a encore $open tâche(s) ouverte(s) : terminez-les ou supprimez-les d'abord."]);
        }
        $this->db->transaction(function () use ($id) {
            // Les tâches (toutes terminées) quittent le projet : elles restent visibles de leurs seuls intéressés.
            $this->db->run('UPDATE tasks SET project_id = NULL, milestone_id = NULL WHERE project_id = ?', [$id]);
            $this->db->update('projects', ['deleted_at' => now_utc()], ['id' => $id]);
        });
        $this->audit->log((int) $actor['id'], 'project.deleted', 'project', $id, ['name' => $project['name']]);
    }

    /**
     * Projet avec membres, jalons (et leur avancement), avancement global, retards, journal et droits.
     * @param array<string,mixed> $actor @return array<string,mixed>
     */
    public function show(array $actor, int $id): array
    {
        $project = $this->visible((int) $actor['id'], $id) ?? throw new HttpException(404);
        $today = $this->today();
        return [
            'project' => $project,
            'progress' => $this->progress($id),
            'members' => $this->db->fetchAll(
                "SELECT u.id, u.first_name, u.last_name, u.avatar_path, f.title AS position,
                        (SELECT COUNT(*) FROM tasks t WHERE t.project_id = m.project_id AND t.assignee_id = u.id AND t.deleted_at IS NULL AND t.status <> 'done') AS open_tasks
                 FROM project_members m JOIN users u ON u.id = m.user_id LEFT JOIN positions f ON f.id = u.position_id
                 WHERE m.project_id = ? ORDER BY u.id = ? DESC, u.last_name, u.first_name",
                [$id, $project['lead_id']],
            ),
            'milestones' => $this->milestones($id),
            'overdueTasks' => (int) $this->db->value(
                "SELECT COUNT(*) FROM tasks WHERE project_id = ? AND deleted_at IS NULL AND status <> 'done' AND due_date < ?", [$id, $today]),
            'history' => $this->db->fetchAll(
                "SELECT h.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name FROM project_history h LEFT JOIN users u ON u.id = h.user_id
                 WHERE h.project_id = ? ORDER BY h.id DESC LIMIT 100",
                [$id],
            ),
            'canManage' => $this->canManage($actor, $project),
            'canChangeLead' => $this->canChangeLead($actor, $project),
            'isMember' => (int) $project['is_member'] === 1,
            'today' => $today,
        ];
    }

    /**
     * Projets visibles : en cours (tous sauf terminés) ou terminés, avec avancement, prochain jalon et retards.
     * @return list<array<string,mixed>>
     */
    public function list(int $userId, bool $done): array
    {
        [$sql, $params] = $this->visibility($userId);
        return $this->db->fetchAll(
            "SELECT p.*, CONCAT(l.first_name, ' ', l.last_name) AS lead_name,
                    (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.deleted_at IS NULL) AS task_count,
                    (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.deleted_at IS NULL AND t.status = 'done') AS done_count,
                    (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.deleted_at IS NULL AND t.status <> 'done' AND t.due_date < ?) AS overdue_count,
                    (SELECT CONCAT(ms.due_date, '|', ms.title) FROM project_milestones ms WHERE ms.project_id = p.id AND ms.reached_at IS NULL ORDER BY ms.due_date, ms.id LIMIT 1) AS next_milestone,
                    EXISTS (SELECT 1 FROM project_members m WHERE m.project_id = p.id AND m.user_id = ?) AS is_member
             FROM projects p JOIN users l ON l.id = p.lead_id
             WHERE p.deleted_at IS NULL AND p.status " . ($done ? "= 'done'" : "<> 'done'") . " AND $sql
             ORDER BY " . ($done ? 'p.done_at DESC' : "is_member DESC, FIELD(p.status, 'active', 'preparing', 'paused'), p.end_date IS NULL, p.end_date, p.name") . ' LIMIT 300',
            [$this->today(), $userId, ...$params],
        );
    }

    /** Projets ouverts dont on est membre, avec leurs jalons non atteints : choix « Projet » et « Jalon » d'une tâche. @return list<array<string,mixed>> */
    public function choicesFor(int $userId): array
    {
        $projects = $this->db->fetchAll(
            "SELECT p.id, p.name, p.code FROM projects p JOIN project_members m ON m.project_id = p.id AND m.user_id = ?
             WHERE p.deleted_at IS NULL AND p.status <> 'done' ORDER BY p.name",
            [$userId],
        );
        foreach ($projects as &$p) {
            $p['milestones'] = $this->db->fetchAll('SELECT id, title, due_date FROM project_milestones WHERE project_id = ? ORDER BY due_date, id', [$p['id']]);
        }
        return $projects;
    }

    /**
     * Rattachement d'une tâche (appelé par les tâches) : projet ouvert dont on est membre, jalon du même projet.
     * @return array{0:?int,1:?int} [project_id, milestone_id]
     */
    public function checkAttachment(int $userId, int $projectId, int $milestoneId, ?int $currentProjectId): array
    {
        if ($projectId === 0) {
            return [null, null];
        }
        $ok = $projectId === $currentProjectId // une tâche garde son projet, même si on n'en est pas membre (chef de projet, responsable)
            || $this->db->value(
                "SELECT 1 FROM projects p JOIN project_members m ON m.project_id = p.id AND m.user_id = ? WHERE p.id = ? AND p.deleted_at IS NULL AND p.status <> 'done'",
                [$userId, $projectId],
            ) !== null;
        if (!$ok) {
            throw new ValidationException(['project' => 'Choisissez un projet en cours dont vous êtes membre.']);
        }
        if ($milestoneId !== 0 && $this->db->value('SELECT 1 FROM project_milestones WHERE id = ? AND project_id = ?', [$milestoneId, $projectId]) === null) {
            throw new ValidationException(['milestone' => 'Ce jalon n\'appartient pas au projet choisi.']);
        }
        return [$projectId, $milestoneId ?: null];
    }

    /** Responsable d'une tâche du projet qui n'en est pas membre : il le devient (choix 4 de la conception). @param array<string,mixed> $actor */
    public function ensureMember(array $actor, int $projectId, int $userId): void
    {
        if ($this->db->value('SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?', [$projectId, $userId]) !== null) {
            return;
        }
        $this->db->insert('project_members', ['project_id' => $projectId, 'user_id' => $userId, 'added_by' => $actor['id'], 'added_at' => now_utc()]);
        $this->history($projectId, (int) $actor['id'], 'member_added', null, $this->userName($userId) . ' (tâche confiée)');
        $this->notifyAdded($actor, $projectId, (string) $this->db->value('SELECT name FROM projects WHERE id = ?', [$projectId]), [$userId]);
    }

    public function isLead(int $userId, ?int $projectId): bool
    {
        return $projectId !== null && (int) $this->db->value('SELECT lead_id FROM projects WHERE id = ?', [$projectId]) === $userId;
    }

    /** Condition de lecture d'un projet `p` (avec ses paramètres). @return array{0:string,1:list<int>} */
    public function visibility(int $userId): array
    {
        return $this->viewsAll($userId)
            ? ['1 = 1', []]
            : ['EXISTS (SELECT 1 FROM project_members vm WHERE vm.project_id = p.id AND vm.user_id = ?)', [$userId]];
    }

    // --- Jalons (chef de projet) ---

    /** @param array<string,mixed> $actor @param array<string,mixed> $input */
    public function addMilestone(array $actor, int $projectId, array $input): void
    {
        $project = $this->requireManageable($actor, $projectId);
        $this->requireOpen($project);
        [$title, $due] = $this->validateMilestone($input);
        $this->db->insert('project_milestones', ['project_id' => $projectId, 'title' => $title, 'due_date' => $due, 'created_at' => now_utc()]);
        $this->history($projectId, (int) $actor['id'], 'milestone', null, 'Jalon ajouté : ' . $title);
    }

    /** @param array<string,mixed> $actor @param array<string,mixed> $input */
    public function updateMilestone(array $actor, int $milestoneId, array $input): int
    {
        $m = $this->milestone($actor, $milestoneId);
        [$title, $due] = $this->validateMilestone($input);
        $this->db->update('project_milestones', ['title' => $title, 'due_date' => $due, 'reminded_on' => $due !== $m['due_date'] ? null : $m['reminded_on']], ['id' => $milestoneId]);
        if ($due !== $m['due_date']) {
            $this->history((int) $m['project_id'], (int) $actor['id'], 'milestone_due', $m['title'] . ' : ' . $m['due_date'], $due);
        }
        return (int) $m['project_id'];
    }

    /** @param array<string,mixed> $actor */
    public function setMilestoneReached(array $actor, int $milestoneId, bool $reached): int
    {
        $m = $this->milestone($actor, $milestoneId);
        if (($m['reached_at'] !== null) === $reached) {
            return (int) $m['project_id'];
        }
        $this->db->update('project_milestones', ['reached_at' => $reached ? now_utc() : null], ['id' => $milestoneId]);
        $this->history((int) $m['project_id'], (int) $actor['id'], 'milestone', null, ($reached ? 'Jalon atteint : ' : 'Jalon rouvert : ') . $m['title']);
        if ($reached) {
            $name = (string) $this->db->value('SELECT name FROM projects WHERE id = ?', [$m['project_id']]);
            foreach ($this->memberIds((int) $m['project_id']) as $uid) {
                if ($uid !== (int) $actor['id']) {
                    $this->notifier->notify($uid, 'project.milestone', 'Jalon atteint : ' . $this->short($m['title']) . ' (' . $this->short($name) . ')', '/projects/' . $m['project_id'], null, (int) $actor['id']);
                }
            }
        }
        return (int) $m['project_id'];
    }

    /** Supprime un jalon ; ses tâches restent dans le projet, sans jalon. @param array<string,mixed> $actor */
    public function deleteMilestone(array $actor, int $milestoneId): int
    {
        $m = $this->milestone($actor, $milestoneId);
        $this->db->run('DELETE FROM project_milestones WHERE id = ?', [$milestoneId]);
        $this->history((int) $m['project_id'], (int) $actor['id'], 'milestone', null, 'Jalon supprimé : ' . $m['title']);
        return (int) $m['project_id'];
    }

    /** Rappel au chef de projet la veille d'un jalon non atteint, à partir de 7 h locales, une fois (cron:run). */
    public function sendMilestoneReminders(\DateTimeImmutable $nowUtc): int
    {
        $local = $nowUtc->setTimezone(new \DateTimeZone($this->timezone));
        if ((int) $local->format('G') < 7) {
            return 0;
        }
        $today = $local->format('Y-m-d');
        $tomorrow = $local->modify('+1 day')->format('Y-m-d');
        $sent = 0;
        $rows = $this->db->fetchAll(
            "SELECT ms.id, ms.title, ms.project_id, p.name, p.lead_id FROM project_milestones ms JOIN projects p ON p.id = ms.project_id
             WHERE ms.reached_at IS NULL AND ms.due_date = ? AND (ms.reminded_on IS NULL OR ms.reminded_on <> ?) AND p.deleted_at IS NULL AND p.status <> 'done'",
            [$tomorrow, $today],
        );
        foreach ($rows as $r) {
            // Réservation avant l'envoi : deux cron:run simultanés n'envoient pas deux fois.
            if ($this->db->run('UPDATE project_milestones SET reminded_on = ? WHERE id = ? AND (reminded_on IS NULL OR reminded_on <> ?)', [$today, $r['id'], $today])->rowCount() === 1) {
                $this->notifier->notify((int) $r['lead_id'], 'project.milestone_due', 'Jalon demain : ' . $this->short($r['title']) . ' (' . $this->short($r['name']) . ')', '/projects/' . $r['project_id'], null, null);
                $sent++;
            }
        }
        return $sent;
    }

    // --- Interne ---

    /** @return array{total:int,done:int,percent:?int} */
    private function progress(int $projectId): array
    {
        $row = $this->db->fetch("SELECT COUNT(*) AS total, COALESCE(SUM(status = 'done'), 0) AS done FROM tasks WHERE project_id = ? AND deleted_at IS NULL", [$projectId]);
        return self::percent((int) $row['total'], (int) $row['done']);
    }

    /** @return array{total:int,done:int,percent:?int} */
    public static function percent(int $total, int $done): array
    {
        return ['total' => $total, 'done' => $done, 'percent' => $total === 0 ? null : (int) floor($done * 100 / $total)];
    }

    /** @return list<array<string,mixed>> */
    private function milestones(int $projectId): array
    {
        $rows = $this->db->fetchAll(
            "SELECT ms.*, COUNT(t.id) AS total, COALESCE(SUM(t.status = 'done'), 0) AS done
             FROM project_milestones ms LEFT JOIN tasks t ON t.milestone_id = ms.id AND t.deleted_at IS NULL
             WHERE ms.project_id = ? GROUP BY ms.id ORDER BY ms.due_date, ms.id",
            [$projectId],
        );
        $today = $this->today();
        foreach ($rows as &$r) {
            $r += self::percent((int) $r['total'], (int) $r['done']);
            $r['overdue'] = $r['reached_at'] === null && $r['due_date'] < $today;
        }
        return $rows;
    }

    /** @return array<string,mixed>|null */
    private function visible(int $userId, int $id): ?array
    {
        [$sql, $params] = $this->visibility($userId);
        return $this->db->fetch(
            "SELECT p.*, CONCAT(l.first_name, ' ', l.last_name) AS lead_name, CONCAT(c.first_name, ' ', c.last_name) AS creator_name,
                    EXISTS (SELECT 1 FROM project_members m WHERE m.project_id = p.id AND m.user_id = ?) AS is_member
             FROM projects p JOIN users l ON l.id = p.lead_id LEFT JOIN users c ON c.id = p.created_by
             WHERE p.id = ? AND p.deleted_at IS NULL AND $sql",
            [$userId, $id, ...$params],
        );
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    private function requireManageable(array $actor, int $id): array
    {
        $project = $this->visible((int) $actor['id'], $id) ?? throw new HttpException(404);
        if (!$this->canManage($actor, $project)) {
            throw new HttpException(403, 'Seul le chef de projet gère le projet.');
        }
        return $project;
    }

    /** @param array<string,mixed> $project */
    private function requireOpen(array $project): void
    {
        if ($project['status'] === 'done') {
            throw new ValidationException(['project' => 'Ce projet est terminé : rouvrez-le pour le modifier.']);
        }
    }

    /** @param array<string,mixed> $actor @return array<string,mixed> */
    private function milestone(array $actor, int $milestoneId): array
    {
        $m = $this->db->fetch('SELECT * FROM project_milestones WHERE id = ?', [$milestoneId]) ?? throw new HttpException(404);
        $this->requireOpen($this->requireManageable($actor, (int) $m['project_id']));
        return $m;
    }

    /** @param array<string,mixed> $actor @param array<string,mixed> $project */
    private function canManage(array $actor, array $project): bool
    {
        return (int) $project['lead_id'] === (int) $actor['id'] || $this->rbac->can($actor, 'admin.access');
    }

    /** @param array<string,mixed> $actor @param array<string,mixed> $project */
    private function canChangeLead(array $actor, array $project): bool
    {
        return $this->canManage($actor, $project) || (int) $project['created_by'] === (int) $actor['id'];
    }

    /** @return list<int> */
    private function memberIds(int $projectId): array
    {
        return array_map('intval', array_column($this->db->fetchAll('SELECT user_id FROM project_members WHERE project_id = ?', [$projectId]), 'user_id'));
    }

    /**
     * @param array<string,mixed> $input
     * @return array{name:string,code:?string,description:?string,client:?string,location:?string,status:string,lead_id:int,start_date:?string,end_date:?string,members:list<int>}
     */
    private function validate(array $input, ?int $id): array
    {
        $errors = [];
        $text = static fn (string $k): string => trim((string) ($input[$k] ?? ''));
        $name = $text('name');
        $code = $text('code');
        $status = (string) ($input['status'] ?? 'preparing');
        $lead = (int) ($input['lead'] ?? 0);
        $start = $text('start');
        $end = $text('end');
        $members = array_values(array_unique(array_filter(array_map('intval', (array) ($input['members'] ?? [])))));
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Nom obligatoire, 150 caractères au plus.';
        }
        if (mb_strlen($code) > 30) {
            $errors['code'] = 'Code : 30 caractères au plus.';
        } elseif ($code !== '' && $this->db->value('SELECT 1 FROM projects WHERE code = ? AND id <> ?', [$code, $id ?? 0]) !== null) {
            $errors['code'] = 'Ce code est déjà utilisé par un autre projet.';
        }
        foreach (['client', 'location'] as $k) {
            if (mb_strlen($text($k)) > 150) {
                $errors[$k] = '150 caractères au plus.';
            }
        }
        if (mb_strlen($text('description')) > 10000) {
            $errors['description'] = 'Description trop longue.';
        }
        if (!isset(self::STATUSES[$status])) {
            $errors['status'] = 'État inconnu.';
        }
        foreach (['start' => $start, 'end' => $end] as $k => $d) {
            if ($d !== '' && \DateTimeImmutable::createFromFormat('!Y-m-d', $d)?->format('Y-m-d') !== $d) {
                $errors[$k] = 'Date invalide.';
            }
        }
        if (!isset($errors['start'], $errors['end']) && $start !== '' && $end !== '' && $end < $start) {
            $errors['end'] = 'La fin prévue précède le début.';
        }
        if (!$this->isActiveUser($lead)) {
            $errors['lead'] = 'Choisissez un chef de projet parmi les collaborateurs actifs.';
        }
        if (count($members) > self::MAX_MEMBERS || array_filter($members, fn ($m) => !$this->isActiveUser($m) && !$this->isMember($id, $m)) !== []) {
            $errors['members'] = 'Membres : ' . self::MAX_MEMBERS . ' collaborateurs actifs au plus.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $nullable = static fn (string $v): ?string => $v === '' ? null : $v;
        return ['name' => $name, 'code' => $nullable($code), 'description' => $nullable($text('description')), 'client' => $nullable($text('client')),
            'location' => $nullable($text('location')), 'status' => $status, 'lead_id' => $lead, 'start_date' => $nullable($start), 'end_date' => $nullable($end), 'members' => $members];
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function columns(array $data): array
    {
        return array_diff_key($data, ['members' => true]);
    }

    /** @param array<string,mixed> $input @return array{0:string,1:string} */
    private function validateMilestone(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));
        $due = trim((string) ($input['due'] ?? ''));
        $errors = [];
        if ($title === '' || mb_strlen($title) > 150) {
            $errors['milestone_title'] = 'Intitulé du jalon obligatoire, 150 caractères au plus.';
        }
        if (\DateTimeImmutable::createFromFormat('!Y-m-d', $due)?->format('Y-m-d') !== $due) {
            $errors['milestone_due'] = 'Date du jalon obligatoire.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return [$title, $due];
    }

    private function isActiveUser(int $id): bool
    {
        return $id > 0 && $this->db->value("SELECT 1 FROM users WHERE id = ? AND status = 'active' AND deleted_at IS NULL", [$id]) !== null;
    }

    /** Un membre déjà présent mais désactivé depuis peut rester coché sans bloquer l'enregistrement. */
    private function isMember(?int $projectId, int $userId): bool
    {
        return $projectId !== null && $this->db->value('SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?', [$projectId, $userId]) !== null;
    }

    /** @param array<string,mixed> $actor @param list<int> $userIds */
    private function notifyAdded(array $actor, int $projectId, string $name, array $userIds): void
    {
        foreach ($userIds as $uid) {
            if ((int) $uid !== (int) $actor['id']) {
                $this->notifier->notify((int) $uid, 'project.added', trim($actor['first_name'] . ' ' . $actor['last_name']) . ' vous a ajouté au projet : ' . $this->short($name), '/projects/' . $projectId, null, (int) $actor['id']);
            }
        }
    }

    private function history(int $projectId, ?int $userId, string $field, mixed $old, mixed $new): void
    {
        $cut = static fn (mixed $v): ?string => $v === null ? null : mb_substr((string) $v, 0, 255);
        $this->db->insert('project_history', ['project_id' => $projectId, 'user_id' => $userId, 'field' => $field, 'old_value' => $cut($old), 'new_value' => $cut($new), 'created_at' => now_utc()]);
    }

    private function userName(int $id): ?string
    {
        $v = $this->db->value("SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ?", [$id]);
        return $v !== null ? (string) $v : null;
    }

    private function short(string $text): string
    {
        return mb_strimwidth($text, 0, 120, '…');
    }

    private function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone($this->timezone)))->format('Y-m-d');
    }
}
