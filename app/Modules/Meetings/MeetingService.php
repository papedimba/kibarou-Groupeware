<?php

declare(strict_types=1);

namespace App\Modules\Meetings;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Calendar\EventRepository;
use App\Modules\Calendar\EventService;
use App\Modules\Notifications\Notifier;
use App\Modules\Tasks\TaskService;
use App\Services\AuditLogger;

/**
 * Réunions : contenu rattaché 1:1 à un évènement du calendrier.
 * Lecture : participants de l'évènement seulement (404 sinon). Écriture : organisateur et secrétaire de séance.
 */
final class MeetingService
{
    public const MAX_ITEMS = 30;
    private const ATTENDANCE = ['present', 'absent', 'excused'];

    public function __construct(
        private readonly Database $db,
        private readonly EventRepository $events,
        private readonly EventService $calendar,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
        private readonly TaskService $tasks,
    ) {
    }

    /** @param array<string,mixed> $actor */
    public function prepare(array $actor, int $eventId): void
    {
        $event = $this->calendar->requireOrganizer($actor, $eventId);
        if ($event['status'] !== 'confirmed') {
            throw new HttpException(409, 'Cet évènement est annulé.');
        }
        $n = $this->db->run('INSERT IGNORE INTO meetings (event_id, created_at, updated_at, updated_by) VALUES (?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?)', [$eventId, $actor['id']])->rowCount();
        if ($n > 0) {
            $this->audit->log((int) $actor['id'], 'meeting.prepared', 'event', $eventId);
        }
    }

    /**
     * Tout ce qu'affiche la page d'une réunion.
     * @param array<string,mixed> $actor @return array<string,mixed>
     */
    public function show(array $actor, int $eventId): array
    {
        [$event, $meeting] = $this->load($actor, $eventId);
        $me = (int) $actor['id'];
        $previous = [];
        if ($event['series_id'] !== null) {
            $previous = $this->db->fetchAll(
                "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS assignee_name, e.start_at, e.start_date, e.all_day
                 FROM meeting_actions a JOIN events e ON e.id = a.event_id JOIN users u ON u.id = a.assignee_id
                 JOIN meetings m ON m.event_id = a.event_id AND (m.minutes_status = 'published' OR a.notified_at IS NOT NULL)
                 JOIN event_participants p ON p.event_id = a.event_id AND p.user_id = ?
                 WHERE e.series_id = ? AND a.status = 'open' AND COALESCE(e.start_at, e.start_date) < COALESCE(?, ?)
                 ORDER BY COALESCE(e.start_at, e.start_date), a.id",
                [$me, $event['series_id'], $event['start_at'], $event['start_date']],
            );
        }
        return [
            'event' => $event,
            'meeting' => $meeting,
            'items' => $this->db->fetchAll(
                "SELECT i.*, CONCAT(u.first_name, ' ', u.last_name) AS presenter_name FROM meeting_items i LEFT JOIN users u ON u.id = i.presenter_id
                 WHERE i.event_id = ? ORDER BY i.position",
                [$eventId],
            ),
            'decisions' => $this->db->fetchAll('SELECT * FROM meeting_decisions WHERE event_id = ? ORDER BY id', [$eventId]),
            'actions' => $this->db->fetchAll(
                "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS assignee_name,
                        (SELECT t.id FROM tasks t WHERE t.meeting_action_id = a.id AND t.deleted_at IS NULL) AS linked_task_id
                 FROM meeting_actions a JOIN users u ON u.id = a.assignee_id
                 WHERE a.event_id = ? ORDER BY a.id",
                [$eventId],
            ),
            'participants' => $this->events->participants($eventId),
            'previousActions' => $previous,
            'isOrganizer' => (int) $event['organizer_id'] === $me,
            'canEdit' => $this->isEditor($event, $meeting, $me),
            'canWriteMinutes' => $this->minutesOpen($event),
        ];
    }

    /** @param array<string,mixed> $actor */
    public function setSecretary(array $actor, int $eventId, ?int $userId): void
    {
        [$event] = $this->load($actor, $eventId);
        if ((int) $event['organizer_id'] !== (int) $actor['id']) {
            throw new HttpException(403);
        }
        $this->requireConfirmed($event);
        if ($userId !== null && !$this->isParticipant($eventId, $userId)) {
            throw new ValidationException(['secretary' => 'Le secrétaire doit être un participant.']);
        }
        $this->db->update('meetings', ['secretary_id' => $userId], ['event_id' => $eventId]);
        $this->audit->log((int) $actor['id'], 'meeting.secretary_set', 'event', $eventId, ['secretary_id' => $userId]);
    }

    /**
     * Ordre du jour : points existants conservés par leur id (leurs notes restent), absents supprimés, nouveaux ajoutés.
     * @param array<string,mixed> $actor @param array<string,mixed> $input items[] {id?, title, duration, presenter}, version
     */
    public function saveAgenda(array $actor, int $eventId, array $input): void
    {
        [$event, $meeting] = $this->requireWritable($actor, $eventId);
        $rows = [];
        $errors = [];
        foreach (array_values(array_filter((array) ($input['items'] ?? []), 'is_array')) as $i => $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue; // ligne laissée vide
            }
            $duration = trim((string) ($item['duration'] ?? ''));
            $presenter = (int) ($item['presenter'] ?? 0);
            if (mb_strlen($title) > 200) {
                $errors["items.$i.title"] = 'Intitulé trop long (200 caractères au plus).';
            }
            if ($duration !== '' && (!ctype_digit($duration) || (int) $duration < 1 || (int) $duration > 600)) {
                $errors["items.$i.duration"] = 'Durée en minutes, entre 1 et 600.';
            }
            if ($presenter !== 0 && !$this->isParticipant($eventId, $presenter)) {
                $errors["items.$i.presenter"] = 'L\'intervenant doit être un participant.';
            }
            $rows[] = ['id' => (int) ($item['id'] ?? 0), 'title' => $title, 'duration_minutes' => $duration === '' ? null : (int) $duration, 'presenter_id' => $presenter ?: null];
        }
        if (count($rows) > self::MAX_ITEMS) {
            $errors['items'] = 'Au plus ' . self::MAX_ITEMS . ' points à l\'ordre du jour.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->db->transaction(function () use ($eventId, $rows, $input, $actor, $meeting) {
            $this->bumpVersion($eventId, $input, $actor, $meeting);
            $existing = array_map('intval', array_column($this->db->fetchAll('SELECT id FROM meeting_items WHERE event_id = ?', [$eventId]), 'id'));
            $kept = [];
            foreach ($rows as $pos => $row) {
                $data = ['position' => $pos + 1, 'title' => $row['title'], 'duration_minutes' => $row['duration_minutes'], 'presenter_id' => $row['presenter_id']];
                if (in_array($row['id'], $existing, true)) {
                    $this->db->update('meeting_items', $data, ['id' => $row['id']]);
                    $kept[] = $row['id'];
                } else {
                    $kept[] = $this->db->insert('meeting_items', $data + ['event_id' => $eventId]);
                }
            }
            foreach (array_diff($existing, $kept) as $gone) {
                $this->db->run('DELETE FROM meeting_items WHERE id = ?', [$gone]);
            }
        });
    }

    /** Convocation : titre et date seulement, aux participants qui n'ont pas décliné (sauf soi). @param array<string,mixed> $actor */
    public function convene(array $actor, int $eventId): void
    {
        [$event] = $this->requireWritable($actor, $eventId, false);
        if ((int) $this->db->value('SELECT COUNT(*) FROM meeting_items WHERE event_id = ?', [$eventId]) === 0) {
            throw new ValidationException(['convene' => 'Préparez d\'abord l\'ordre du jour.']);
        }
        $this->db->update('meetings', ['convened_at' => now_utc()], ['event_id' => $eventId]);
        $this->notifyParticipants($actor, $eventId, 'meeting.convened', 'Convocation : ' . $event['title'] . ' — ' . $this->calendar->when($event));
        $this->audit->log((int) $actor['id'], 'meeting.convened', 'event', $eventId);
    }

    /**
     * Compte rendu en brouillon : notes par point, présence, décisions (remplacées), actions (conservées par id).
     * @param array<string,mixed> $actor @param array<string,mixed> $input notes[itemId], attendance[userId], decisions[], actions[], version
     */
    public function saveMinutes(array $actor, int $eventId, array $input): void
    {
        [$event, $meeting] = $this->requireWritable($actor, $eventId);
        if (!$this->minutesOpen($event)) {
            throw new ValidationException(['minutes' => 'Le compte rendu se rédige à partir d\'une heure avant le début de la réunion.']);
        }
        $items = array_map('intval', array_column($this->db->fetchAll('SELECT id FROM meeting_items WHERE event_id = ?', [$eventId]), 'id'));
        $people = array_map('intval', array_column($this->db->fetchAll('SELECT user_id FROM event_participants WHERE event_id = ?', [$eventId]), 'user_id'));
        // Une action dont la tâche a été confiée hors des participants garde ce responsable (la tâche fait foi).
        $current = array_map('intval', array_column($this->db->fetchAll('SELECT id, assignee_id FROM meeting_actions WHERE event_id = ?', [$eventId]), 'assignee_id', 'id'));
        $itemOf = static fn ($v) => in_array((int) $v, $items, true) ? (int) $v : null;
        $errors = [];

        $notes = [];
        foreach ((array) ($input['notes'] ?? []) as $itemId => $text) {
            if (in_array((int) $itemId, $items, true)) {
                $text = trim((string) $text);
                if (mb_strlen($text) > 20000) {
                    $errors["notes.$itemId"] = 'Notes trop longues.';
                }
                $notes[(int) $itemId] = $text === '' ? null : $text;
            }
        }
        $attendance = [];
        foreach ((array) ($input['attendance'] ?? []) as $userId => $value) {
            if (in_array((int) $userId, $people, true)) {
                $attendance[(int) $userId] = in_array($value, self::ATTENDANCE, true) ? $value : null;
            }
        }
        $decisions = [];
        foreach (array_values(array_filter((array) ($input['decisions'] ?? []), 'is_array')) as $i => $d) {
            $text = trim((string) ($d['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            if (mb_strlen($text) > 1000) {
                $errors["decisions.$i"] = 'Décision trop longue (1000 caractères au plus).';
            }
            $decisions[] = ['text' => $text, 'item_id' => $itemOf($d['item_id'] ?? 0)];
        }
        $actions = [];
        foreach (array_values(array_filter((array) ($input['actions'] ?? []), 'is_array')) as $i => $a) {
            $title = trim((string) ($a['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $assignee = (int) ($a['assignee'] ?? 0);
            $due = trim((string) ($a['due'] ?? ''));
            if (mb_strlen($title) > 255) {
                $errors["actions.$i.title"] = 'Intitulé trop long (255 caractères au plus).';
            }
            if (!in_array($assignee, $people, true) && ($assignee === 0 || ($current[(int) ($a['id'] ?? 0)] ?? 0) !== $assignee)) {
                $errors["actions.$i.assignee"] = 'Choisissez un responsable parmi les participants.';
            }
            if ($due !== '' && \DateTimeImmutable::createFromFormat('!Y-m-d', $due)?->format('Y-m-d') !== $due) {
                $errors["actions.$i.due"] = 'Date d\'échéance invalide.';
            }
            $actions[] = ['id' => (int) ($a['id'] ?? 0), 'title' => $title, 'assignee_id' => $assignee, 'due_date' => $due === '' ? null : $due, 'item_id' => $itemOf($a['item_id'] ?? 0)];
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->db->transaction(function () use ($eventId, $input, $actor, $meeting, $notes, $attendance, $decisions, $actions) {
            $this->bumpVersion($eventId, $input, $actor, $meeting);
            foreach ($notes as $itemId => $text) {
                $this->db->update('meeting_items', ['notes' => $text], ['id' => $itemId]);
            }
            foreach ($attendance as $userId => $value) {
                $this->db->run('UPDATE event_participants SET attendance = ? WHERE event_id = ? AND user_id = ?', [$value, $eventId, $userId]);
            }
            if (array_key_exists('decisions', $input)) {
                $this->db->run('DELETE FROM meeting_decisions WHERE event_id = ?', [$eventId]);
                foreach ($decisions as $d) {
                    $this->db->insert('meeting_decisions', $d + ['event_id' => $eventId, 'created_at' => now_utc()]);
                }
            }
            if (array_key_exists('actions', $input)) {
                $existing = array_map('intval', array_column($this->db->fetchAll('SELECT id FROM meeting_actions WHERE event_id = ?', [$eventId]), 'id'));
                $kept = [];
                foreach ($actions as $a) {
                    $data = ['title' => $a['title'], 'assignee_id' => $a['assignee_id'], 'due_date' => $a['due_date'], 'item_id' => $a['item_id'], 'updated_at' => now_utc()];
                    if (in_array($a['id'], $existing, true)) {
                        // Changement de responsable : la nouvelle personne sera prévenue à la diffusion.
                        $this->db->run('UPDATE meeting_actions SET notified_at = NULL WHERE id = ? AND assignee_id <> ?', [$a['id'], $a['assignee_id']]);
                        $this->db->update('meeting_actions', $data, ['id' => $a['id']]);
                        $kept[] = $a['id'];
                    } else {
                        $kept[] = $this->db->insert('meeting_actions', $data + ['event_id' => $eventId, 'created_by' => $actor['id'], 'created_at' => now_utc()]);
                    }
                }
                foreach (array_diff($existing, $kept) as $gone) {
                    $this->tasks->forgetMeetingAction($gone);
                    $this->db->run('DELETE FROM meeting_actions WHERE id = ?', [$gone]);
                }
            }
        });
    }

    /** Diffusion : verrouille, prévient les participants et les responsables d'actions pas encore prévenus. @param array<string,mixed> $actor */
    public function publish(array $actor, int $eventId, int $version): void
    {
        [$event, $meeting] = $this->requireWritable($actor, $eventId);
        if (!$this->minutesOpen($event)) {
            throw new ValidationException(['minutes' => 'La réunion n\'a pas encore commencé.']);
        }
        $republish = $meeting['published_at'] !== null;
        $this->db->transaction(function () use ($eventId, $version, $actor, $meeting, $event) {
            $this->bumpVersion($eventId, ['version' => $version], $actor, $meeting);
            $this->db->update('meetings', ['minutes_status' => 'published', 'published_at' => now_utc(), 'published_by' => $actor['id']], ['event_id' => $eventId]);
            $this->db->run('UPDATE meeting_actions SET notified_at = UTC_TIMESTAMP() WHERE event_id = ? AND notified_at IS NULL', [$eventId]);
            // Chaque action devient une tâche (ou met la sienne à jour) ; le responsable est prévenu par la tâche.
            foreach ($this->db->fetchAll('SELECT * FROM meeting_actions WHERE event_id = ? ORDER BY id', [$eventId]) as $a) {
                $this->tasks->fromMeetingAction($actor, $a, $event);
            }
        });
        $this->notifyParticipants($actor, $eventId, 'meeting.minutes', ($republish ? 'Compte rendu mis à jour : ' : 'Compte rendu : ') . $event['title'] . ' — ' . $this->calendar->when($event));
        $this->audit->log((int) $actor['id'], 'meeting.minutes_published', 'event', $eventId);
    }

    /** @param array<string,mixed> $actor */
    public function reopen(array $actor, int $eventId): void
    {
        [$event, $meeting] = $this->load($actor, $eventId);
        if ((int) $event['organizer_id'] !== (int) $actor['id']) {
            throw new HttpException(403);
        }
        $this->requireConfirmed($event);
        if ($meeting['minutes_status'] !== 'published') {
            return;
        }
        $this->db->run("UPDATE meetings SET minutes_status = 'draft', version = version + 1, updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE event_id = ?", [$actor['id'], $eventId]);
        $this->audit->log((int) $actor['id'], 'meeting.minutes_reopened', 'event', $eventId);
    }

    /** Fait / à refaire : le responsable ou l'organisateur, à tout moment. @param array<string,mixed> $actor */
    public function setActionDone(array $actor, int $actionId, bool $done): int
    {
        $me = (int) $actor['id'];
        $a = $this->db->fetch('SELECT a.id, a.event_id, a.assignee_id, e.organizer_id FROM meeting_actions a JOIN events e ON e.id = a.event_id WHERE a.id = ?', [$actionId]);
        if ($a === null || ((int) $a['assignee_id'] !== $me && (int) $a['organizer_id'] !== $me)) {
            throw new HttpException(404);
        }
        $taskId = $this->tasks->taskForAction($actionId);
        if ($taskId !== null) {
            $this->tasks->applyStatus($taskId, $done ? 'done' : 'todo', $actor); // la tâche fait foi et recopie l'état sur l'action
        } else {
            $this->db->update('meeting_actions', $done
                ? ['status' => 'done', 'done_at' => now_utc(), 'done_by' => $me, 'updated_at' => now_utc()]
                : ['status' => 'open', 'done_at' => null, 'done_by' => null, 'updated_at' => now_utc()], ['id' => $actionId]);
        }
        return (int) $a['event_id'];
    }

    /** Registre : décisions des comptes rendus diffusés des réunions dont je suis participant. @return list<array<string,mixed>> */
    public function decisions(int $userId, string $query): array
    {
        $params = [$userId];
        $where = '';
        if (trim($query) !== '') {
            $where = ' AND d.text LIKE ?';
            $params[] = '%' . addcslashes(trim($query), '%_\\') . '%';
        }
        return $this->db->fetchAll(
            "SELECT d.*, e.title AS meeting_title, e.start_at, e.start_date, e.all_day FROM meeting_decisions d
             JOIN meetings m ON m.event_id = d.event_id AND m.minutes_status = 'published'
             JOIN events e ON e.id = d.event_id
             JOIN event_participants p ON p.event_id = d.event_id AND p.user_id = ?
             WHERE 1 = 1$where ORDER BY COALESCE(e.start_at, e.start_date) DESC, d.id LIMIT 200",
            $params,
        );
    }

    /** Mes réunions à venir (fin non passée) ou passées. @return list<array<string,mixed>> */
    public function list(int $userId, bool $upcoming): array
    {
        $today = (new \DateTimeImmutable('now', $this->calendar->timezone()))->format('Y-m-d');
        $cond = $upcoming ? '(e.end_at >= UTC_TIMESTAMP() OR e.end_date >= ?)' : '(e.end_at < UTC_TIMESTAMP() OR e.end_date < ?)';
        return $this->db->fetchAll(
            "SELECT e.*, m.minutes_status, m.convened_at, m.secretary_id, (SELECT COUNT(*) FROM meeting_items i WHERE i.event_id = e.id) AS item_count
             FROM meetings m JOIN events e ON e.id = m.event_id JOIN event_participants p ON p.event_id = e.id AND p.user_id = ?
             WHERE $cond ORDER BY COALESCE(e.start_at, e.start_date) " . ($upcoming ? 'ASC' : 'DESC') . ' LIMIT 100',
            [$userId, $today],
        );
    }

    /** La réunion existe-t-elle pour cet évènement ? */
    public function exists(int $eventId): bool
    {
        return $this->db->value('SELECT 1 FROM meetings WHERE event_id = ?', [$eventId]) !== null;
    }

    /** @param array<string,mixed> $actor @return array{0:array<string,mixed>,1:array<string,mixed>} */
    private function load(array $actor, int $eventId): array
    {
        $event = $this->events->visibleEvent((int) $actor['id'], $eventId) ?? throw new HttpException(404);
        $meeting = $this->db->fetch(
            "SELECT m.*, CONCAT(s.first_name, ' ', s.last_name) AS secretary_name, CONCAT(w.first_name, ' ', w.last_name) AS updated_by_name
             FROM meetings m LEFT JOIN users s ON s.id = m.secretary_id LEFT JOIN users w ON w.id = m.updated_by WHERE m.event_id = ?",
            [$eventId],
        ) ?? throw new HttpException(404);
        return [$event, $meeting];
    }

    /** Organisateur ou secrétaire, évènement confirmé, compte rendu en brouillon (sauf $draftOnly = false). @param array<string,mixed> $actor */
    private function requireWritable(array $actor, int $eventId, bool $draftOnly = true): array
    {
        [$event, $meeting] = $this->load($actor, $eventId);
        if (!$this->isEditor($event, $meeting, (int) $actor['id'])) {
            throw new HttpException(403);
        }
        $this->requireConfirmed($event);
        if ($draftOnly && $meeting['minutes_status'] === 'published') {
            throw new HttpException(409, 'Le compte rendu est diffusé : l\'organisateur doit le rouvrir pour le modifier.');
        }
        return [$event, $meeting];
    }

    private function requireConfirmed(array $event): void
    {
        if ($event['status'] !== 'confirmed') {
            throw new HttpException(409, 'Cet évènement est annulé : la réunion n\'est plus modifiable.');
        }
    }

    /** Refuse un enregistrement fait sur une version dépassée, puis passe à la version suivante. */
    private function bumpVersion(int $eventId, array $input, array $actor, array $meeting): void
    {
        $n = $this->db->run(
            'UPDATE meetings SET version = version + 1, updated_by = ?, updated_at = UTC_TIMESTAMP() WHERE event_id = ? AND version = ?',
            [$actor['id'], $eventId, (int) ($input['version'] ?? 0)],
        )->rowCount();
        if ($n !== 1) {
            $who = $this->db->value("SELECT CONCAT(u.first_name, ' ', u.last_name) FROM meetings m JOIN users u ON u.id = m.updated_by WHERE m.event_id = ?", [$eventId]);
            throw new ValidationException(['version' => 'La réunion a été modifiée entre-temps' . ($who ? ' par ' . $who : '') . '. Rechargez la page : vos changements n\'ont pas été enregistrés.']);
        }
    }

    private function isEditor(array $event, array $meeting, int $userId): bool
    {
        return (int) $event['organizer_id'] === $userId || (int) ($meeting['secretary_id'] ?? 0) === $userId;
    }

    /** Compte rendu saisissable à partir d'une heure avant le début. */
    private function minutesOpen(array $event): bool
    {
        if ((int) $event['all_day'] === 1) {
            return (string) $event['start_date'] <= (new \DateTimeImmutable('now', $this->calendar->timezone()))->format('Y-m-d');
        }
        return strtotime((string) $event['start_at'] . ' UTC') - 3600 <= time();
    }

    private function isParticipant(int $eventId, int $userId): bool
    {
        return $this->db->value('SELECT 1 FROM event_participants WHERE event_id = ? AND user_id = ?', [$eventId, $userId]) !== null;
    }

    /** @param array<string,mixed> $actor */
    private function notifyParticipants(array $actor, int $eventId, string $type, string $title): void
    {
        $ids = $this->db->fetchAll("SELECT user_id FROM event_participants WHERE event_id = ? AND response <> 'no' AND user_id <> ?", [$eventId, $actor['id']]);
        foreach ($ids as $row) {
            $this->notifier->notify((int) $row['user_id'], $type, $title, '/meetings/' . $eventId, null, (int) $actor['id']);
        }
    }
}
