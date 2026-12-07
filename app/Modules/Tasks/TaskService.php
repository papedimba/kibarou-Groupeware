<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Chat\ChatAttachmentService;
use App\Modules\Notifications\Notifier;
use App\Modules\Projects\ProjectService;
use App\Services\AuditLogger;

/**
 * Tâches. Lecture : créateur, responsable, observateurs, responsable hiérarchique du responsable, membres du projet
 * de la tâche et permission `projects.view_all` (404 sinon). Modification : créateur, responsable et chef du projet ;
 * changement de responsable : créateur et chef du projet ; suppression : créateur seul.
 * Les notifications ne contiennent jamais la description ni le texte d'un commentaire.
 */
final class TaskService
{
    public const STATUSES = ['todo' => 'À faire', 'doing' => 'En cours', 'waiting' => 'En attente', 'done' => 'Terminée'];
    public const PRIORITIES = ['normal' => 'Normale', 'high' => 'Haute', 'urgent' => 'Urgente'];
    private const MAX_WATCHERS = 20;
    public const MAX_FILES = 5;
    public const DONE_VISIBLE_DAYS = 30;

    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
        private readonly ChatAttachmentService $files,
        private readonly ProjectService $projects,
        private readonly string $timezone,
    ) {
    }

    /** @param array<string,mixed> $actor @param array<string,mixed> $input */
    public function create(array $actor, array $input): int
    {
        $data = $this->validate($input, true);
        $me = (int) $actor['id'];
        [$projectId, $milestoneId] = $this->projects->checkAttachment($me, (int) ($input['project'] ?? 0), (int) ($input['milestone'] ?? 0), null);
        $id = $this->db->transaction(function () use ($data, $me, $actor, $projectId, $milestoneId) {
            $id = $this->db->insert('tasks', [
                'title' => $data['title'], 'description' => $data['description'], 'assignee_id' => $data['assignee_id'], 'due_date' => $data['due_date'],
                'priority' => $data['priority'], 'project_id' => $projectId, 'milestone_id' => $milestoneId, 'created_by' => $me, 'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            $this->setWatchers($id, $data['watchers'], $data['assignee_id'], $me);
            $this->history($id, $me, 'created', null, null);
            if ($projectId !== null) {
                $this->projects->ensureMember($actor, $projectId, (int) $data['assignee_id']);
            }
            return $id;
        });
        $this->notifyAssigned($actor, $id, $data['assignee_id'], $data['title']);
        return $id;
    }

    /**
     * Tâche avec ses observateurs, commentaires (et pièces), historique et droits de la personne.
     * @param array<string,mixed> $actor @return array<string,mixed>
     */
    public function show(array $actor, int $id): array
    {
        $me = (int) $actor['id'];
        $task = $this->visible($me, $id) ?? throw new HttpException(404);
        $comments = $this->db->fetchAll(
            "SELECT c.*, u.first_name, u.last_name, u.avatar_path FROM task_comments c LEFT JOIN users u ON u.id = c.user_id WHERE c.task_id = ? ORDER BY c.id",
            [$id],
        );
        $attachments = [];
        foreach ($this->db->fetchAll('SELECT * FROM task_attachments WHERE task_id = ? ORDER BY id', [$id]) as $a) {
            $attachments[(int) $a['comment_id']][] = $a;
        }
        foreach ($comments as &$c) {
            $c['attachments'] = $attachments[(int) $c['id']] ?? [];
        }
        unset($c);
        return [
            'task' => $task,
            'watchers' => $this->db->fetchAll(
                'SELECT u.id, u.first_name, u.last_name, u.avatar_path FROM task_watchers w JOIN users u ON u.id = w.user_id WHERE w.task_id = ? ORDER BY u.last_name, u.first_name',
                [$id],
            ),
            'comments' => $comments,
            'history' => $this->db->fetchAll(
                "SELECT h.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name FROM task_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.task_id = ? ORDER BY h.id DESC",
                [$id],
            ),
            'canEdit' => $this->canEdit($task, $me),
            'isCreator' => (int) $task['created_by'] === $me,
            'canReassign' => $this->canReassign($task, $me),
            'canComment' => (int) $task['can_comment'] === 1,
        ];
    }

    /** @param array<string,mixed> $actor @param array<string,mixed> $input */
    public function update(array $actor, int $id, array $input): void
    {
        $me = (int) $actor['id'];
        $task = $this->requireEditable($me, $id);
        $data = $this->validate($input, false);
        if ($data['assignee_id'] !== null && $data['assignee_id'] !== (int) $task['assignee_id'] && !$this->canReassign($task, $me)) {
            throw new HttpException(403, 'Seuls le créateur de la tâche et le chef de projet changent de responsable.');
        }
        $assignee = $data['assignee_id'] ?? (int) $task['assignee_id'];
        $current = $task['project_id'] !== null ? (int) $task['project_id'] : null;
        if (array_key_exists('project', $input) && (int) $input['project'] !== (int) $current && !$this->canReassign($task, $me)) {
            throw new HttpException(403, 'Seuls le créateur de la tâche et le chef de projet la rattachent à un projet.');
        }
        [$projectId, $milestoneId] = array_key_exists('project', $input)
            ? $this->projects->checkAttachment($me, (int) $input['project'], (int) ($input['milestone'] ?? 0), $current)
            : [$current, $task['milestone_id'] !== null ? (int) $task['milestone_id'] : null];
        $this->db->transaction(function () use ($id, $me, $actor, $task, $data, $assignee, $projectId, $milestoneId) {
            $this->db->update('tasks', ['title' => $data['title'], 'description' => $data['description'], 'due_date' => $data['due_date'],
                'priority' => $data['priority'], 'assignee_id' => $assignee, 'project_id' => $projectId, 'milestone_id' => $milestoneId, 'updated_at' => now_utc()], ['id' => $id]);
            $this->recordChanges($id, $me, $task, ['title' => $data['title'], 'due_date' => $data['due_date'], 'priority' => $data['priority'], 'assignee_id' => $assignee]);
            if ((string) $task['project_id'] !== (string) $projectId) {
                $this->history($id, $me, 'project', $task['project_name'], $projectId !== null ? (string) $this->db->value('SELECT name FROM projects WHERE id = ?', [$projectId]) : null);
            }
            if ($projectId !== null) {
                $this->projects->ensureMember($actor, $projectId, $assignee);
            }
            $this->setWatchers($id, $data['watchers'], $assignee, (int) $task['created_by']);
            $this->mirrorAction($task, ($data['title'] !== $task['title'] ? ['title' => $data['title']] : []) + ['due_date' => $data['due_date'], 'assignee_id' => $assignee]); // titre recopié seulement s'il change (l'action peut en avoir un plus long)
        });
        if ($assignee !== (int) $task['assignee_id']) {
            $this->notifyAssigned($actor, $id, $assignee, $data['title']);
        }
    }

    /** @param array<string,mixed> $actor */
    public function setStatus(array $actor, int $id, string $status): void
    {
        $this->requireEditable((int) $actor['id'], $id);
        if (!isset(self::STATUSES[$status])) {
            throw new HttpException(400, 'État inconnu.');
        }
        $this->applyStatus($id, $status, $actor);
    }

    /**
     * Change l'état sans contrôle de droits (appelant responsable : setStatus, ou la réunion pour « Fait »),
     * avec historique, recopie sur l'action de réunion et notification du créateur.
     * @param array<string,mixed> $actor
     */
    public function applyStatus(int $id, string $status, array $actor): void
    {
        $me = (int) $actor['id'];
        $task = $this->db->fetch('SELECT * FROM tasks WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($task === null || $task['status'] === $status) {
            return;
        }
        $this->db->transaction(function () use ($id, $status, $me, $task) {
            $this->db->update('tasks', ['status' => $status, 'done_at' => $status === 'done' ? now_utc() : null, 'updated_at' => now_utc()], ['id' => $id]);
            $this->history($id, $me, 'status', $task['status'], $status);
            $this->mirrorAction($task, $status === 'done'
                ? ['status' => 'done', 'done_at' => now_utc(), 'done_by' => $me]
                : ['status' => 'open', 'done_at' => null, 'done_by' => null]);
        });
        if ($status === 'done' && $task['created_by'] !== null && (int) $task['created_by'] !== $me) {
            $this->notifier->notify((int) $task['created_by'], 'task.done', 'Tâche terminée par ' . $this->name($actor) . ' : ' . $this->short($task['title']), '/tasks/' . $id, null, $me);
        }
    }

    /** @param array<string,mixed> $actor */
    public function delete(array $actor, int $id): void
    {
        $me = (int) $actor['id'];
        $task = $this->visible($me, $id) ?? throw new HttpException(404);
        if ((int) $task['created_by'] !== $me) {
            throw new HttpException(403, 'Seul le créateur de la tâche peut la supprimer.');
        }
        $this->db->update('tasks', ['deleted_at' => now_utc()], ['id' => $id]);
        $this->audit->log($me, 'task.deleted', 'task', $id, ['title' => $task['title']]);
    }

    /**
     * Commentaire (texte et/ou jusqu'à 5 pièces) ; toute personne qui voit la tâche peut commenter.
     * @param array<string,mixed> $actor @param list<array<string,mixed>> $files entrées de $_FILES
     */
    public function comment(array $actor, int $id, string $body, array $files): void
    {
        $me = (int) $actor['id'];
        $task = $this->visible($me, $id) ?? throw new HttpException(404);
        if ((int) $task['can_comment'] !== 1) {
            throw new HttpException(403, 'Vous consultez ce projet en lecture seule.');
        }
        $body = trim($body);
        $files = array_values(array_filter($files, static fn ($f) => ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
        if ($body === '' && $files === []) {
            throw new ValidationException(['body' => 'Écrivez un commentaire ou joignez un fichier.']);
        }
        if (mb_strlen($body) > 5000) {
            throw new ValidationException(['body' => 'Commentaire trop long (5000 caractères au plus).']);
        }
        if (count($files) > self::MAX_FILES) {
            throw new ValidationException(['files' => 'Au plus ' . self::MAX_FILES . ' fichiers par commentaire.']);
        }
        $stored = [];
        try {
            foreach ($files as $f) {
                $stored[] = $this->files->process($f, 'tasks');
            }
        } catch (\Throwable $e) {
            $this->files->deleteFiles($stored); // pas de fichier orphelin si le 2e est refusé
            throw $e instanceof ValidationException ? new ValidationException(['files' => implode(' ', $e->errors)]) : $e;
        }
        try {
            $this->db->transaction(function () use ($id, $me, $body, $stored) {
                $cid = $this->db->insert('task_comments', ['task_id' => $id, 'user_id' => $me, 'body' => $body, 'created_at' => now_utc()]);
                foreach ($stored as $s) {
                    $this->db->insert('task_attachments', $s + ['task_id' => $id, 'comment_id' => $cid, 'uploader_id' => $me]);
                }
                $this->db->update('tasks', ['updated_at' => now_utc()], ['id' => $id]);
            });
        } catch (\Throwable $e) {
            $this->files->deleteFiles($stored);
            throw $e;
        }
        foreach ($this->followers($task) as $uid) {
            if ($uid !== $me) {
                $this->notifier->notify($uid, 'task.comment', 'Commentaire de ' . $this->name($actor) . ' sur : ' . $this->short($task['title']), '/tasks/' . $id, null, $me);
            }
        }
    }

    /** Pièce jointe d'une tâche visible par la personne. @return array<string,mixed> */
    public function attachment(int $userId, int $attachmentId): array
    {
        $a = $this->db->fetch('SELECT * FROM task_attachments WHERE id = ?', [$attachmentId]);
        if ($a === null || $this->visible($userId, (int) $a['task_id']) === null) {
            throw new HttpException(404);
        }
        return $a;
    }

    public function filePath(?string $relative): ?string
    {
        return $this->files->absolutePath($relative);
    }

    /**
     * Onglets : mine (confiées à moi), delegated (créées par moi pour d'autres), team (mon équipe), done (terminées visibles).
     * Les tâches terminées depuis plus de 30 jours ne restent que dans « done ».
     * @return list<array<string,mixed>>
     */
    public function list(int $userId, string $tab, bool $meetingOnly = false, ?int $projectId = null): array
    {
        [$visible, $visibleParams] = $this->visibility($userId, false); // « Terminées » : mes tâches, pas celles de tous mes projets
        [$where, $params] = match ($tab) {
            'delegated' => ['t.created_by = ? AND t.assignee_id <> ?', [$userId, $userId]],
            'team' => ['t.assignee_id <> ? AND (a.manager_id = ? OR d.manager_user_id = ?)', [$userId, $userId, $userId]],
            'done' => ["t.status = 'done' AND " . $visible, $visibleParams],
            default => ['t.assignee_id = ?', [$userId]],
        };
        if ($tab !== 'done') {
            $where .= " AND (t.status <> 'done' OR t.done_at > UTC_TIMESTAMP() - INTERVAL " . self::DONE_VISIBLE_DAYS . ' DAY)';
        }
        if ($meetingOnly) {
            $where .= " AND t.source = 'meeting'";
        }
        if ($projectId !== null) {
            $where .= ' AND t.project_id = ?';
            $params[] = $projectId;
        }
        return $this->query($where, $params, $tab === 'done' ? 't.done_at DESC' : null);
    }

    /**
     * Tâches d'un projet (l'appelant a vérifié que la personne voit le projet), filtrables par responsable et jalon.
     * @return list<array<string,mixed>>
     */
    public function forProject(int $projectId, ?int $assignee = null, ?int $milestone = null): array
    {
        $where = 't.project_id = ?';
        $params = [$projectId];
        foreach (['t.assignee_id' => $assignee, 't.milestone_id' => $milestone] as $col => $value) {
            if ($value !== null) {
                $where .= " AND $col = ?";
                $params[] = $value;
            }
        }
        return $this->query($where, $params, null);
    }

    /** @param list<mixed> $params @return list<array<string,mixed>> */
    private function query(string $where, array $params, ?string $order): array
    {
        $order ??= "t.status = 'done', t.due_date IS NULL, t.due_date, FIELD(t.priority, 'urgent', 'high', 'normal'), t.id";
        return $this->db->fetchAll(
            "SELECT t.*, a.first_name, a.last_name, a.avatar_path, CONCAT(a.first_name, ' ', a.last_name) AS assignee_name,
                    (t.status <> 'done' AND t.due_date < ?) AS overdue,
                    (SELECT COUNT(*) FROM task_comments c WHERE c.task_id = t.id) AS comment_count,
                    pr.name AS project_name, pr.code AS project_code, pr.lead_id AS project_lead_id
             FROM tasks t JOIN users a ON a.id = t.assignee_id LEFT JOIN departments d ON d.id = a.department_id
             LEFT JOIN projects pr ON pr.id = t.project_id
             WHERE t.deleted_at IS NULL AND $where
             ORDER BY $order LIMIT 300",
            [$this->today(), ...$params],
        );
    }

    /** Recherche globale : tâches visibles dont le titre contient le texte. @return list<array<string,mixed>> */
    public function search(int $userId, string $q, int $limit = 5): array
    {
        [$visible, $params] = $this->visibility($userId);
        $params[] = '%' . addcslashes(mb_substr(trim($q), 0, 100), '%_\\') . '%';
        return array_slice($this->query($visible . ' AND t.title LIKE ?', $params, "t.status = 'done', t.updated_at DESC"), 0, $limit);
    }

    /** Pour l'accueil : mes tâches ouvertes, en retard et du jour d'abord. @return list<array<string,mixed>> */
    public function myOpen(int $userId, int $limit = 5): array
    {
        return array_slice(array_values(array_filter($this->list($userId, 'mine'), static fn ($t) => $t['status'] !== 'done')), 0, $limit);
    }

    /** Encadre-t-on au moins une personne active (onglet « Mon équipe ») ? */
    public function hasTeam(int $userId): bool
    {
        return $this->db->value(
            "SELECT 1 FROM users u LEFT JOIN departments d ON d.id = u.department_id
             WHERE u.status = 'active' AND u.deleted_at IS NULL AND u.id <> ? AND (u.manager_id = ? OR d.manager_user_id = ?) LIMIT 1",
            [$userId, $userId, $userId],
        ) !== null;
    }

    /** Rappel du jour de l'échéance, à partir de 7 h locales, une fois par tâche (cron:run). */
    public function sendDueReminders(\DateTimeImmutable $nowUtc): int
    {
        $local = $nowUtc->setTimezone(new \DateTimeZone($this->timezone));
        if ((int) $local->format('G') < 7) {
            return 0;
        }
        $today = $local->format('Y-m-d');
        $rows = $this->db->fetchAll(
            "SELECT id, title, assignee_id FROM tasks WHERE deleted_at IS NULL AND status <> 'done' AND due_date = ?
               AND (due_notified_on IS NULL OR due_notified_on <> ?) LIMIT 500",
            [$today, $today],
        );
        $sent = 0;
        foreach ($rows as $t) {
            // Réservation avant l'envoi : deux CRON simultanés n'envoient pas deux fois.
            if ($this->db->run('UPDATE tasks SET due_notified_on = ? WHERE id = ? AND (due_notified_on IS NULL OR due_notified_on <> ?)', [$today, $t['id'], $today])->rowCount() === 1) {
                $this->notifier->notify((int) $t['assignee_id'], 'task.due', 'À rendre aujourd\'hui : ' . $this->short($t['title']), '/tasks/' . $t['id']);
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * Action d'un compte rendu diffusé → sa tâche (créée, ou mise à jour après une rediffusion).
     * @param array<string,mixed> $actor @param array<string,mixed> $action ligne meeting_actions @param array<string,mixed> $event
     */
    public function fromMeetingAction(array $actor, array $action, array $event): void
    {
        $me = (int) $actor['id'];
        $task = $this->db->fetch('SELECT * FROM tasks WHERE meeting_action_id = ?', [$action['id']]);
        if ($task !== null && $task['deleted_at'] !== null) {
            return; // supprimée par son créateur : la rediffusion ne la recrée pas (et l'action reste seule)
        }
        $assignee = (int) $action['assignee_id'];
        if ($task === null) {
            $id = $this->db->insert('tasks', [
                'title' => mb_substr((string) $action['title'], 0, 200), 'description' => 'Action décidée en réunion : ' . $event['title'],
                'assignee_id' => $assignee, 'due_date' => $action['due_date'], 'created_by' => $me, 'source' => 'meeting',
                'event_id' => $event['id'], 'meeting_action_id' => $action['id'],
                'status' => $action['status'] === 'done' ? 'done' : 'todo', 'done_at' => $action['done_at'], 'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            $this->setWatchers($id, [(int) $event['organizer_id']], $assignee, $me);
            $this->history($id, $me, 'created', null, null);
            $this->notifyAssigned($actor, $id, $assignee, (string) $action['title']);
            return;
        }
        $changes = ['title' => mb_substr((string) $action['title'], 0, 200), 'due_date' => $action['due_date'], 'assignee_id' => $assignee];
        $this->db->update('tasks', $changes + ['updated_at' => now_utc()], ['id' => $task['id']]);
        $this->recordChanges((int) $task['id'], $me, $task, $changes);
        if ($assignee !== (int) $task['assignee_id']) {
            $this->notifyAssigned($actor, (int) $task['id'], $assignee, (string) $action['title']);
        }
    }

    /** Action retirée d'un compte rendu rouvert : sa tâche disparaît si personne n'y a encore touché. */
    public function forgetMeetingAction(int $actionId): void
    {
        $task = $this->db->fetch('SELECT id FROM tasks WHERE meeting_action_id = ?', [$actionId]);
        if ($task === null) {
            return;
        }
        $untouched = (int) $this->db->value('SELECT COUNT(*) FROM task_comments WHERE task_id = ?', [$task['id']]) === 0
            && (int) $this->db->value("SELECT COUNT(*) FROM task_history WHERE task_id = ? AND field <> 'created'", [$task['id']]) === 0;
        if ($untouched) {
            $this->db->run('DELETE FROM tasks WHERE id = ?', [$task['id']]);
        } else {
            $this->history((int) $task['id'], null, 'meeting', 'Action retirée du compte rendu', null);
        }
    }

    /** Id de la tâche d'une action de réunion, s'il y en a une. */
    public function taskForAction(int $actionId): ?int
    {
        $id = $this->db->value('SELECT id FROM tasks WHERE meeting_action_id = ? AND deleted_at IS NULL', [$actionId]);
        return $id !== null ? (int) $id : null;
    }

    /** Tâche visible par la personne, avec noms et origine ; null sinon. @return array<string,mixed>|null */
    private function visible(int $userId, int $id): ?array
    {
        [$sql, $params] = $this->visibility($userId);
        [$related, $relatedParams] = $this->visibility($userId, true, false);
        return $this->db->fetch(
            "SELECT t.*, $related AS can_comment, CONCAT(a.first_name, ' ', a.last_name) AS assignee_name, CONCAT(c.first_name, ' ', c.last_name) AS creator_name,
                    e.title AS event_title, (SELECT 1 FROM event_participants p WHERE p.event_id = t.event_id AND p.user_id = ?) AS can_open_event,
                    pr.name AS project_name, pr.code AS project_code, pr.lead_id AS project_lead_id, ms.title AS milestone_title
             FROM tasks t JOIN users a ON a.id = t.assignee_id LEFT JOIN departments d ON d.id = a.department_id
             LEFT JOIN users c ON c.id = t.created_by LEFT JOIN events e ON e.id = t.event_id
             LEFT JOIN projects pr ON pr.id = t.project_id LEFT JOIN project_milestones ms ON ms.id = t.milestone_id
             WHERE t.id = ? AND t.deleted_at IS NULL AND " . $sql,
            [...$relatedParams, $userId, $id, ...$params],
        );
    }

    /** Condition de lecture et ses paramètres. Suppose `t`, `a` (responsable) et `d` (son service). @return array{0:string,1:list<int>} */
    private function visibility(int $userId, bool $projects = true, bool $viewAll = true): array
    {
        $sql = '(t.created_by = ? OR t.assignee_id = ? OR EXISTS (SELECT 1 FROM task_watchers w WHERE w.task_id = t.id AND w.user_id = ?)
                 OR a.manager_id = ? OR d.manager_user_id = ?';
        $params = array_fill(0, 5, $userId);
        if ($projects) { // membres du projet de la tâche
            $sql .= ' OR EXISTS (SELECT 1 FROM project_members pm WHERE pm.project_id = t.project_id AND pm.user_id = ?)';
            $params[] = $userId;
            if ($viewAll && $this->projects->viewsAll($userId)) { // lecture seule, ne permet pas de commenter
                $sql .= ' OR t.project_id IS NOT NULL';
            }
        }
        return [$sql . ')', $params];
    }

    /** @return array<string,mixed> */
    private function requireEditable(int $userId, int $id): array
    {
        $task = $this->visible($userId, $id) ?? throw new HttpException(404);
        if (!$this->canEdit($task, $userId)) {
            throw new HttpException(403, 'Seuls le créateur, le responsable et le chef de projet peuvent modifier la tâche.');
        }
        return $task;
    }

    private function canEdit(array $task, int $userId): bool
    {
        return (int) $task['created_by'] === $userId || (int) $task['assignee_id'] === $userId || (int) ($task['project_lead_id'] ?? 0) === $userId;
    }

    private function canReassign(array $task, int $userId): bool
    {
        return (int) $task['created_by'] === $userId || (int) ($task['project_lead_id'] ?? 0) === $userId;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{title:string,description:?string,assignee_id:?int,due_date:?string,priority:string,watchers:list<int>}
     */
    private function validate(array $input, bool $creating): array
    {
        $errors = [];
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $due = trim((string) ($input['due'] ?? ''));
        $priority = (string) ($input['priority'] ?? 'normal');
        $assignee = (int) ($input['assignee'] ?? 0);
        $watchers = array_values(array_unique(array_filter(array_map('intval', (array) ($input['watchers'] ?? [])))));
        if ($title === '' || mb_strlen($title) > 200) {
            $errors['title'] = 'Titre obligatoire, 200 caractères au plus.';
        }
        if (mb_strlen($description) > 10000) {
            $errors['description'] = 'Description trop longue.';
        }
        if ($due !== '' && \DateTimeImmutable::createFromFormat('!Y-m-d', $due)?->format('Y-m-d') !== $due) {
            $errors['due'] = 'Date d\'échéance invalide.';
        }
        if (!isset(self::PRIORITIES[$priority])) {
            $errors['priority'] = 'Priorité inconnue.';
        }
        if (($creating || $assignee !== 0) && !$this->isActiveUser($assignee)) {
            $errors['assignee'] = 'Choisissez un responsable parmi les collaborateurs actifs.';
        }
        if (count($watchers) > self::MAX_WATCHERS || array_filter($watchers, fn ($w) => !$this->isActiveUser($w)) !== []) {
            $errors['watchers'] = 'Observateurs : ' . self::MAX_WATCHERS . ' collaborateurs actifs au plus.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return ['title' => $title, 'description' => $description === '' ? null : $description, 'assignee_id' => $assignee ?: null,
            'due_date' => $due === '' ? null : $due, 'priority' => $priority, 'watchers' => $watchers];
    }

    private function isActiveUser(int $id): bool
    {
        return $id > 0 && $this->db->value("SELECT 1 FROM users WHERE id = ? AND status = 'active' AND deleted_at IS NULL", [$id]) !== null;
    }

    /** Observateurs = liste donnée, sans le responsable ni le créateur (déjà concernés). @param list<int> $ids */
    private function setWatchers(int $taskId, array $ids, int $assignee, int $creator): void
    {
        $this->db->run('DELETE FROM task_watchers WHERE task_id = ?', [$taskId]);
        foreach ($ids as $uid) {
            if ($uid !== $assignee && $uid !== $creator) {
                $this->db->insert('task_watchers', ['task_id' => $taskId, 'user_id' => $uid]);
            }
        }
    }

    /** @param array<string,mixed> $before @param array<string,mixed> $after */
    private function recordChanges(int $taskId, int $userId, array $before, array $after): void
    {
        $fields = ['title' => 'title', 'due_date' => 'due', 'priority' => 'priority', 'assignee_id' => 'assignee'];
        foreach ($after as $col => $value) {
            if ((string) ($before[$col] ?? '') === (string) ($value ?? '')) {
                continue;
            }
            [$old, $new] = $col === 'assignee_id'
                ? [$this->userName((int) $before[$col]), $this->userName((int) $value)]
                : [$before[$col] ?? null, $value];
            $this->history($taskId, $userId, $fields[$col], $old !== null ? mb_substr((string) $old, 0, 255) : null, $new !== null ? mb_substr((string) $new, 0, 255) : null);
        }
    }

    private function history(int $taskId, ?int $userId, string $field, ?string $old, ?string $new): void
    {
        $this->db->insert('task_history', ['task_id' => $taskId, 'user_id' => $userId, 'field' => $field, 'old_value' => $old, 'new_value' => $new, 'created_at' => now_utc()]);
    }

    /** Recopie sur l'action de réunion d'origine (même transaction que la tâche). @param array<string,mixed> $task */
    private function mirrorAction(array $task, array $data): void
    {
        if ($task['meeting_action_id'] !== null) {
            $this->db->update('meeting_actions', $data + ['updated_at' => now_utc()], ['id' => $task['meeting_action_id']]);
        }
    }

    /** @param array<string,mixed> $task @return list<int> */
    private function followers(array $task): array
    {
        $ids = array_map('intval', array_column($this->db->fetchAll('SELECT user_id FROM task_watchers WHERE task_id = ?', [$task['id']]), 'user_id'));
        return array_values(array_unique(array_filter([(int) $task['assignee_id'], (int) $task['created_by'], ...$ids])));
    }

    /** @param array<string,mixed> $actor */
    private function notifyAssigned(array $actor, int $taskId, int $assignee, string $title): void
    {
        if ($assignee !== (int) $actor['id']) {
            $this->notifier->notify($assignee, 'task.assigned', 'Tâche confiée par ' . $this->name($actor) . ' : ' . $this->short($title), '/tasks/' . $taskId, null, (int) $actor['id']);
        }
    }

    private function name(array $user): string
    {
        return trim($user['first_name'] . ' ' . $user['last_name']);
    }

    private function userName(int $id): ?string
    {
        $v = $this->db->value("SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ?", [$id]);
        return $v !== null ? (string) $v : null;
    }

    private function short(string $title): string
    {
        return mb_strimwidth($title, 0, 120, '…');
    }

    private function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone($this->timezone)))->format('Y-m-d');
    }
}
