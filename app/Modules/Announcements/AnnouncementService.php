<?php

declare(strict_types=1);

namespace App\Modules\Announcements;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Chat\ChatAttachmentService;
use App\Modules\Notifications\Notifier;
use App\Services\AuditLogger;
use App\Services\Rbac;

/**
 * Annonces : publiées par la direction (toute l'entreprise, tout service) ou un chef de service (son service et ses sous-services).
 * Le public est figé à la publication (sous-services inclus) ; lecture notée à l'ouverture ; confirmation pour une annonce importante.
 */
final class AnnouncementService
{
    public const MAX_FILES = 5;
    private const MAX_BODY = 10000;

    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
        private readonly ChatAttachmentService $files,
        private readonly Rbac $rbac,
        private readonly string $timezone,
    ) {
    }

    // --- Droits ---

    /** @param array<string,mixed> $user */
    public function canPublish(array $user): bool
    {
        return $this->publishAll($user) || ($this->rbac->can($user, 'announcements.publish') && $this->targetable($user) !== []);
    }

    /** @param array<string,mixed> $user */
    private function publishAll(array $user): bool
    {
        return $this->rbac->can($user, 'announcements.publish_all');
    }

    /**
     * Services que la personne peut viser : tous (direction), ou ceux qu'elle dirige (à défaut le sien), sous-services compris.
     * @param array<string,mixed> $user @return array<int,string> id => nom
     */
    public function targetable(array $user): array
    {
        $all = $this->db->fetchAll('SELECT id, name, parent_id FROM departments WHERE is_active = 1 ORDER BY name');
        $names = array_column($all, 'name', 'id');
        if ($this->publishAll($user)) {
            return $names;
        }
        if (!$this->rbac->can($user, 'announcements.publish')) {
            return [];
        }
        $roots = array_map('intval', array_column($this->db->fetchAll('SELECT id FROM departments WHERE manager_user_id = ?', [$user['id']]), 'id'));
        if ($roots === []) {
            $own = (int) $this->db->value('SELECT department_id FROM users WHERE id = ?', [$user['id']]);
            $roots = $own > 0 ? [$own] : [];
        }
        return array_intersect_key($names, array_flip($this->subtree($roots)));
    }

    /** Les services et tous leurs sous-services. @param list<int> $roots @return list<int> */
    private function subtree(array $roots): array
    {
        $children = [];
        foreach ($this->db->fetchAll('SELECT id, parent_id FROM departments') as $d) {
            $children[(int) $d['parent_id']][] = (int) $d['id'];
        }
        $seen = [];
        $stack = $roots;
        while ($stack !== []) {
            $id = array_pop($stack);
            if (!isset($seen[$id])) {
                $seen[$id] = true;
                array_push($stack, ...($children[$id] ?? []));
            }
        }
        return array_keys($seen);
    }

    // --- Lecture ---

    /**
     * Annonce visible : destinataire d'une annonce publiée, auteur, ou direction (hors brouillons des autres) ; 404 sinon.
     * @param array<string,mixed> $user @return array<string,mixed>
     */
    public function show(array $user, int $id): array
    {
        $a = $this->visible($user, $id) ?? throw new HttpException(404);
        $uid = (int) $user['id'];
        if ($a['status'] === 'published' && $a['read_at'] === null && $a['is_recipient']) {
            $this->db->run('UPDATE announcement_recipients SET read_at = UTC_TIMESTAMP() WHERE announcement_id = ? AND user_id = ? AND read_at IS NULL', [$id, $uid]);
            $a['read_at'] = now_utc();
        }
        $canManage = $this->canManage($user, $a);
        return [
            'announcement' => $a,
            'departments' => $this->db->fetchAll('SELECT d.id, d.name FROM announcement_departments ad JOIN departments d ON d.id = ad.department_id WHERE ad.announcement_id = ? ORDER BY d.name', [$id]),
            'attachments' => $this->db->fetchAll('SELECT * FROM announcement_attachments WHERE announcement_id = ? ORDER BY id', [$id]),
            'canManage' => $canManage,
            'tracking' => $canManage && $a['status'] !== 'draft' && $a['status'] !== 'scheduled' ? $this->tracking($a) : null,
        ];
    }

    /**
     * Onglets : current (en cours), archives (expirées), mine (brouillons, programmées, retirées de l'auteur).
     * @param array<string,mixed> $user @return list<array<string,mixed>>
     */
    public function list(array $user, string $tab, string $q = ''): array
    {
        $uid = (int) $user['id'];
        $params = [$uid];
        if ($tab === 'mine') {
            $where = "a.author_id = ? AND a.status IN ('draft', 'scheduled', 'withdrawn')";
            $params[] = $uid;
        } else {
            $where = "a.status = 'published' AND " . ($tab === 'archives' ? 'a.expires_at <= UTC_TIMESTAMP()' : '(a.expires_at IS NULL OR a.expires_at > UTC_TIMESTAMP())')
                . ($this->publishAll($user) ? '' : ' AND (r.user_id IS NOT NULL OR a.author_id = ?)');
            if (!$this->publishAll($user)) {
                $params[] = $uid;
            }
        }
        if (mb_strlen(trim($q)) >= 2) {
            $like = '%' . addcslashes(trim($q), '%_\\') . '%';
            $where .= ' AND (a.title LIKE ? OR a.body LIKE ?)';
            array_push($params, $like, $like);
        }
        return $this->db->fetchAll(
            "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name, r.read_at, r.acknowledged_at, r.user_id IS NOT NULL AS is_recipient
             FROM announcements a LEFT JOIN users u ON u.id = a.author_id
             LEFT JOIN announcement_recipients r ON r.announcement_id = a.id AND r.user_id = ?
             WHERE $where
             ORDER BY " . ($tab === 'current' ? 'a.pinned DESC, ' : '') . 'COALESCE(a.published_at, a.publish_at, a.updated_at) DESC, a.id DESC LIMIT 200',
            $params,
        );
    }

    /** Accueil : annonces importantes à confirmer, et les plus récentes en cours. @param array<string,mixed> $user @return array{pending:list<array<string,mixed>>,latest:list<array<string,mixed>>} */
    public function forDashboard(array $user): array
    {
        $current = $this->db->fetchAll(
            "SELECT a.id, a.title, a.body, a.important, a.pinned, a.published_at, r.read_at, r.acknowledged_at
             FROM announcements a JOIN announcement_recipients r ON r.announcement_id = a.id AND r.user_id = ?
             WHERE a.status = 'published' AND (a.expires_at IS NULL OR a.expires_at > UTC_TIMESTAMP())
             ORDER BY a.pinned DESC, a.published_at DESC, a.id DESC LIMIT 50",
            [$user['id']],
        );
        return [
            'pending' => array_values(array_filter($current, static fn ($a) => (int) $a['important'] === 1 && $a['acknowledged_at'] === null)),
            'latest' => array_slice($current, 0, 3),
        ];
    }

    public function unreadCount(int $userId): int
    {
        return (int) $this->db->value(
            "SELECT COUNT(*) FROM announcement_recipients r JOIN announcements a ON a.id = r.announcement_id
             WHERE r.user_id = ? AND r.read_at IS NULL AND a.status = 'published' AND (a.expires_at IS NULL OR a.expires_at > UTC_TIMESTAMP())",
            [$userId],
        );
    }

    /** @param array<string,mixed> $user */
    public function acknowledge(array $user, int $id): void
    {
        $a = $this->visible($user, $id) ?? throw new HttpException(404);
        if ($a['status'] !== 'published' || !(int) $a['important'] || !$a['is_recipient']) {
            throw new HttpException(400, 'Cette annonce ne demande pas de confirmation.');
        }
        $this->db->run('UPDATE announcement_recipients SET read_at = COALESCE(read_at, UTC_TIMESTAMP()), acknowledged_at = COALESCE(acknowledged_at, UTC_TIMESTAMP())
                        WHERE announcement_id = ? AND user_id = ?', [$id, $user['id']]);
    }

    /** Pièce jointe d'une annonce visible. @param array<string,mixed> $user @return array<string,mixed> */
    public function attachment(array $user, int $attachmentId): array
    {
        $f = $this->db->fetch('SELECT * FROM announcement_attachments WHERE id = ?', [$attachmentId]) ?? throw new HttpException(404);
        $this->visible($user, (int) $f['announcement_id']) ?? throw new HttpException(404);
        return $f;
    }

    public function filePath(?string $relative): ?string
    {
        return $this->files->absolutePath($relative);
    }

    // --- Rédaction ---

    /**
     * @param array<string,mixed> $user @param array<string,mixed> $input @param list<array<string,mixed>> $uploads
     * @return int annonce
     */
    public function save(array $user, ?int $id, array $input, array $uploads): int
    {
        $existing = null;
        if ($id !== null) {
            $existing = $this->visible($user, $id) ?? throw new HttpException(404);
            if (!$this->canManage($user, $existing) || $existing['status'] === 'withdrawn') {
                throw new HttpException(403, 'Vous ne pouvez pas modifier cette annonce.');
            }
        } elseif (!$this->canPublish($user)) {
            throw new HttpException(403, 'Votre rôle ne permet pas de publier des annonces.');
        }
        $published = $existing !== null && $existing['status'] === 'published';
        $data = $this->validate($user, $input, $published);
        $current = $id !== null ? array_map('intval', array_column($this->db->fetchAll('SELECT id FROM announcement_attachments WHERE announcement_id = ?', [$id]), 'id')) : [];
        $remove = array_values(array_intersect($current, array_map('intval', (array) ($input['remove_files'] ?? []))));
        $keep = count($current) - count($remove);
        $uploads = array_values(array_filter($uploads, static fn ($f) => ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
        if ($keep + count($uploads) > self::MAX_FILES) {
            throw new ValidationException(['files' => 'Au plus ' . self::MAX_FILES . ' pièces jointes par annonce.']);
        }
        $stored = [];
        try {
            foreach ($uploads as $f) {
                $stored[] = $this->files->process($f, 'announcements');
            }
        } catch (\Throwable $e) {
            $this->files->deleteFiles($stored);
            throw $e instanceof ValidationException ? new ValidationException(['files' => implode(' ', $e->errors)]) : $e;
        }

        $removed = [];
        try {
            $id = $this->db->transaction(function () use ($user, $id, $existing, $data, $published, $stored, $remove, &$removed) {
                $row = ['title' => $data['title'], 'body' => $data['body'], 'important' => $data['important'], 'pinned' => $data['pinned'],
                    'expires_at' => $data['expires_at'], 'updated_at' => now_utc()];
                if (!$published) {
                    $row += ['audience' => $data['audience'], 'status' => $data['status'], 'publish_at' => $data['publish_at']];
                } else {
                    $row['edited_at'] = now_utc();
                }
                if ($id === null) {
                    $id = $this->db->insert('announcements', $row + ['author_id' => $user['id'], 'created_at' => now_utc()]);
                } else {
                    $this->db->update('announcements', $row, ['id' => $id]);
                }
                if (!$published) {
                    $this->db->run('DELETE FROM announcement_departments WHERE announcement_id = ?', [$id]);
                    foreach ($data['departments'] as $d) {
                        $this->db->insert('announcement_departments', ['announcement_id' => $id, 'department_id' => $d]);
                    }
                }
                foreach ($stored as $s) {
                    $this->db->insert('announcement_attachments', $s + ['announcement_id' => $id]);
                }
                if ($remove !== []) {
                    $in = implode(',', $remove);
                    $removed = $this->db->fetchAll("SELECT * FROM announcement_attachments WHERE announcement_id = ? AND id IN ($in)", [$id]);
                    $this->db->run("DELETE FROM announcement_attachments WHERE announcement_id = ? AND id IN ($in)", [$id]);
                }
                return $id;
            });
        } catch (\Throwable $e) {
            $this->files->deleteFiles($stored);
            throw $e;
        }
        $this->files->deleteFiles($removed);

        if ($data['status'] === 'published' && !$published) {
            $this->publish($id);
        } elseif ($published && $data['important'] && !(int) $existing['important']) {
            // Devenue importante : tout le public doit maintenant confirmer.
            $this->notifyRecipients($id, 'announcement.important', 'Annonce importante à confirmer : ' . $this->short($data['title']), (int) $user['id'], (int) $existing['author_id']);
        }
        return $id;
    }

    /** @param array<string,mixed> $user */
    public function withdraw(array $user, int $id): void
    {
        $a = $this->managed($user, $id);
        if ($a['status'] === 'draft' || $a['status'] === 'scheduled') {
            $files = $this->db->fetchAll('SELECT * FROM announcement_attachments WHERE announcement_id = ?', [$id]);
            // Condition sur le statut : si cron:run l'a publiée entre-temps, on la retire au lieu de la supprimer.
            if ($this->db->run("DELETE FROM announcements WHERE id = ? AND status IN ('draft', 'scheduled') AND published_at IS NULL", [$id])->rowCount() === 1) {
                $this->files->deleteFiles($files);
                return;
            }
        }
        $this->db->update('announcements', ['status' => 'withdrawn', 'pinned' => 0, 'updated_at' => now_utc()], ['id' => $id]);
        $this->audit->log((int) $user['id'], 'announcement.withdrawn', 'announcement', $id, ['title' => $a['title']]);
    }

    /** Relance des personnes qui n'ont pas lu (ou pas confirmé une annonce importante), au plus une fois par 24 h. @param array<string,mixed> $user @return int personnes relancées */
    public function remind(array $user, int $id): int
    {
        $a = $this->managed($user, $id);
        if ($a['status'] !== 'published' || ($a['expires_at'] !== null && $a['expires_at'] <= now_utc())) {
            throw new ValidationException(['remind' => 'Seule une annonce en cours peut être relancée.']);
        }
        // Verrou en une requête : deux clics rapprochés n'envoient qu'une relance.
        if ($this->db->run('UPDATE announcements SET reminded_at = UTC_TIMESTAMP() WHERE id = ? AND (reminded_at IS NULL OR reminded_at <= UTC_TIMESTAMP() - INTERVAL 1 DAY)', [$id])->rowCount() !== 1) {
            throw new ValidationException(['remind' => 'Une relance a déjà été envoyée il y a moins de 24 heures.']);
        }
        $late = array_map('intval', array_column($this->db->fetchAll(
            "SELECT r.user_id FROM announcement_recipients r JOIN users u ON u.id = r.user_id
             WHERE r.announcement_id = ? AND u.status = 'active' AND u.deleted_at IS NULL AND r.user_id <> ? AND r." . ((int) $a['important'] ? 'acknowledged_at IS NULL' : 'read_at IS NULL'),
            [$id, $user['id']]), 'user_id'));
        foreach ($late as $uid) {
            $this->notifier->notify($uid, 'announcement.reminder', 'Rappel : ' . ((int) $a['important'] ? 'annonce à confirmer' : 'annonce à lire') . ' — ' . $this->short($a['title']),
                '/announcements/' . $id, null, (int) $user['id']);
        }
        return count($late);
    }

    // --- Tâche planifiée ---

    /** cron:run — publie les annonces programmées arrivées à l'heure (une seule fois) et ajoute les nouveaux arrivants au public. @return array{published:int,added:int} */
    public function runScheduled(): array
    {
        $count = ['published' => 0, 'added' => 0];
        foreach ($this->db->fetchAll("SELECT id FROM announcements
                                      WHERE (status = 'scheduled' AND publish_at <= UTC_TIMESTAMP()) OR (status = 'published' AND published_at IS NULL)") as $row) {
            if ($this->publish((int) $row['id'])) {
                $count['published']++;
            }
        }
        foreach ($this->db->fetchAll("SELECT id, title, important, author_id, published_at FROM announcements
                                      WHERE status = 'published' AND published_at IS NOT NULL AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())") as $a) {
            $new = array_diff($this->audienceIds((int) $a['id']), $this->recipientIds((int) $a['id']));
            foreach ($new as $uid) {
                if ($this->db->run('INSERT IGNORE INTO announcement_recipients (announcement_id, user_id) VALUES (?, ?)', [$a['id'], $uid])->rowCount() !== 1) {
                    continue;
                }
                if ($uid !== (int) $a['author_id'] && strtotime($a['published_at'] . ' UTC') > time() - 7 * 86400) {
                    $this->notifyOne($uid, (int) $a['id'], (string) $a['title'], (bool) (int) $a['important'], $a['author_id'] !== null ? (int) $a['author_id'] : null);
                }
                $count['added']++;
            }
        }
        return $count;
    }

    // --- Interne ---

    /** Publication (immédiate ou programmée) : statut changé une seule fois sous verrou, public figé, puis notifications. */
    private function publish(int $id): bool
    {
        $a = $this->db->transaction(function () use ($id) {
            $a = $this->db->fetch("SELECT * FROM announcements WHERE id = ? AND status IN ('scheduled', 'published') AND published_at IS NULL FOR UPDATE", [$id]);
            if ($a === null) {
                return null; // déjà publiée par un autre passage
            }
            $this->db->update('announcements', ['status' => 'published', 'published_at' => now_utc(), 'publish_at' => $a['publish_at'] ?? now_utc()], ['id' => $id]);
            foreach ($this->audienceIds($id) as $uid) {
                $this->db->run('INSERT IGNORE INTO announcement_recipients (announcement_id, user_id) VALUES (?, ?)', [$id, $uid]);
            }
            return $a;
        });
        if ($a === null) {
            return false;
        }
        $author = $a['author_id'] !== null ? (int) $a['author_id'] : null;
        // L'auteur n'est pas notifié de sa propre annonce : elle compte comme lue et confirmée.
        if ($author !== null) {
            $this->db->run('UPDATE announcement_recipients SET read_at = UTC_TIMESTAMP(), acknowledged_at = UTC_TIMESTAMP() WHERE announcement_id = ? AND user_id = ?', [$id, $author]);
        }
        foreach ($this->recipientIds($id) as $uid) {
            if ($uid !== $author) {
                $this->notifyOne($uid, $id, (string) $a['title'], (bool) (int) $a['important'], $author);
            }
        }
        return true;
    }

    private function notifyOne(int $uid, int $id, string $title, bool $important, ?int $author): void
    {
        $this->notifier->notify($uid, $important ? 'announcement.important' : 'announcement.published',
            ($important ? 'Annonce importante à confirmer : ' : 'Nouvelle annonce : ') . $this->short($title), '/announcements/' . $id, null, $author);
    }

    private function notifyRecipients(int $id, string $type, string $title, int $actor, int $author): void
    {
        foreach ($this->recipientIds($id) as $uid) {
            if ($uid !== $actor && $uid !== $author) {
                $this->notifier->notify($uid, $type, $title, '/announcements/' . $id, null, $actor);
            }
        }
    }

    /** Public d'après le ciblage : comptes actifs de l'entreprise ou des services choisis (sous-services compris). @return list<int> */
    private function audienceIds(int $id): array
    {
        $a = $this->db->fetch('SELECT audience FROM announcements WHERE id = ?', [$id]);
        $sql = "SELECT u.id FROM users u WHERE u.status = 'active' AND u.deleted_at IS NULL";
        if ($a !== null && $a['audience'] === 'departments') {
            $deps = $this->subtree(array_map('intval', array_column($this->db->fetchAll('SELECT department_id FROM announcement_departments WHERE announcement_id = ?', [$id]), 'department_id')));
            if ($deps === []) {
                return [];
            }
            $sql .= ' AND u.department_id IN (' . implode(',', $deps) . ')';
        }
        return array_map('intval', array_column($this->db->fetchAll($sql), 'id'));
    }

    /** @return list<int> */
    private function recipientIds(int $id): array
    {
        return array_map('intval', array_column($this->db->fetchAll('SELECT user_id FROM announcement_recipients WHERE announcement_id = ?', [$id]), 'user_id'));
    }

    /** @param array<string,mixed> $a @return array<string,mixed> */
    private function tracking(array $a): array
    {
        $rows = $this->db->fetchAll(
            "SELECT r.read_at, r.acknowledged_at, u.id, u.first_name, u.last_name, d.name AS department
             FROM announcement_recipients r JOIN users u ON u.id = r.user_id LEFT JOIN departments d ON d.id = u.department_id
             WHERE r.announcement_id = ? AND u.status = 'active' AND u.deleted_at IS NULL ORDER BY u.last_name, u.first_name",
            [$a['id']],
        );
        $read = array_filter($rows, static fn ($r) => $r['read_at'] !== null);
        $ack = array_filter($rows, static fn ($r) => $r['acknowledged_at'] !== null);
        return [
            'total' => count($rows),
            'read' => count($read),
            'acknowledged' => count($ack),
            'unread' => array_values(array_filter($rows, static fn ($r) => $r['read_at'] === null)),
            'unacknowledged' => (int) $a['important'] ? array_values(array_filter($rows, static fn ($r) => $r['acknowledged_at'] === null)) : [],
            'canRemind' => $a['status'] === 'published' && ($a['expires_at'] === null || $a['expires_at'] > now_utc())
                && ($a['reminded_at'] === null || strtotime($a['reminded_at'] . ' UTC') <= time() - 86400),
        ];
    }

    /** @param array<string,mixed> $user @return array<string,mixed>|null */
    private function visible(array $user, int $id): ?array
    {
        $a = $this->db->fetch(
            "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name, r.read_at, r.acknowledged_at, r.user_id IS NOT NULL AS is_recipient
             FROM announcements a LEFT JOIN users u ON u.id = a.author_id
             LEFT JOIN announcement_recipients r ON r.announcement_id = a.id AND r.user_id = ?
             WHERE a.id = ?",
            [$user['id'], $id],
        );
        if ($a === null) {
            return null;
        }
        $a['is_recipient'] = (int) $a['is_recipient'] === 1;
        $author = (int) $a['author_id'] === (int) $user['id'];
        $ok = $author
            || ($a['status'] === 'published' && $a['is_recipient'])
            || ($a['status'] !== 'draft' && $this->publishAll($user));
        return $ok ? $a : null;
    }

    /** @param array<string,mixed> $user @param array<string,mixed> $a */
    private function canManage(array $user, array $a): bool
    {
        return (int) $a['author_id'] === (int) $user['id'] || ($a['status'] !== 'draft' && $this->publishAll($user));
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function managed(array $user, int $id): array
    {
        $a = $this->visible($user, $id) ?? throw new HttpException(404);
        if (!$this->canManage($user, $a)) {
            throw new HttpException(403, 'Seuls l\'auteur et la direction gèrent cette annonce.');
        }
        return $a;
    }

    /**
     * @param array<string,mixed> $user @param array<string,mixed> $input
     * @return array{title:string,body:string,important:int,pinned:int,audience:string,departments:list<int>,status:string,publish_at:?string,expires_at:?string}
     */
    private function validate(array $user, array $input, bool $published): array
    {
        $errors = [];
        $title = trim((string) ($input['title'] ?? ''));
        $body = trim(str_replace("\r\n", "\n", (string) ($input['body'] ?? '')));
        if ($title === '' || mb_strlen($title) > 150) {
            $errors['title'] = 'Donnez un titre (150 caractères au plus).';
        }
        if ($body === '' || mb_strlen($body) > self::MAX_BODY) {
            $errors['body'] = 'Écrivez le texte de l\'annonce (' . self::MAX_BODY . ' caractères au plus).';
        }
        $tz = new \DateTimeZone($this->timezone);
        $expires = null;
        if (trim((string) ($input['expires'] ?? '')) !== '') {
            $date = $this->strictDate('!Y-m-d', 'Y-m-d', (string) $input['expires'], $tz);
            if ($date === null) {
                $errors['expires'] = 'Date d\'expiration invalide.';
            } else {
                // Expire à la fin du jour choisi, heure locale.
                $expires = $date->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                if ($expires <= now_utc()) {
                    $errors['expires'] = 'La date d\'expiration est déjà passée.';
                }
            }
        }
        $audience = ($input['audience'] ?? 'all') === 'departments' ? 'departments' : 'all';
        $departments = array_values(array_unique(array_map('intval', (array) ($input['departments'] ?? []))));
        $status = 'draft';
        $publishAt = null;
        if (!$published) {
            if ($audience === 'all' && !$this->publishAll($user)) {
                $errors['audience'] = 'Vous ne pouvez publier que pour votre service.';
            }
            if ($audience === 'departments') {
                $allowed = $this->targetable($user);
                $departments = array_values(array_filter($departments, static fn ($d) => isset($allowed[$d])));
                if ($departments === []) {
                    $errors['departments'] = 'Choisissez au moins un service.';
                }
            } else {
                $departments = [];
            }
            if (($input['action'] ?? 'draft') === 'publish') {
                $status = 'published';
                if (($input['when'] ?? 'now') === 'later') {
                    $at = $this->strictDate('Y-m-d\TH:i', 'Y-m-d\TH:i', (string) ($input['publish_at'] ?? ''), $tz);
                    if ($at === null) {
                        $errors['publish_at'] = 'Indiquez la date et l\'heure de publication.';
                    } else {
                        $publishAt = $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                        if ($publishAt > now_utc()) {
                            $status = 'scheduled';
                        }
                        if ($expires !== null && $expires <= $publishAt) {
                            $errors['expires'] = 'L\'annonce expirerait avant d\'être publiée.';
                        }
                    }
                }
            }
        } else {
            $status = 'published';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return ['title' => $title, 'body' => $body, 'important' => !empty($input['important']) ? 1 : 0, 'pinned' => !empty($input['pinned']) ? 1 : 0,
            'audience' => $audience, 'departments' => $departments, 'status' => $status, 'publish_at' => $publishAt, 'expires_at' => $expires];
    }

    /** Refuse les dates que PHP « corrige » (30 février → 2 mars). */
    private function strictDate(string $format, string $check, string $value, \DateTimeZone $tz): ?\DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat($format, $value, $tz);
        return $d !== false && $d->format($check) === $value ? $d : null;
    }

    private function short(string $text): string
    {
        return mb_strimwidth($text, 0, 120, '…');
    }
}
