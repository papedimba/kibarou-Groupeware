<?php

declare(strict_types=1);

namespace App\Modules\Documents;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Notifications\Notifier;
use App\Services\AuditLogger;
use App\Services\Rbac;

/**
 * Documents : espaces (Entreprise, services, projets, libres) qui portent les droits — lecture, contribution, gestion —
 * hérités par tous leurs dossiers ; fichiers versionnés, corbeille de 30 jours, envoi découpé jusqu'à 100 Mo.
 * Toute lecture passe par spaceRole() : sans droit sur l'espace, l'élément n'existe pas (404).
 */
final class DocumentService
{
    public const MAX_BYTES = 100 * 1024 * 1024;
    /** Morceau de l'envoi découpé : sous la limite courante de 8 Mo des requêtes (post_max_size). */
    public const CHUNK = 4 * 1024 * 1024;
    private const MAX_OPEN_UPLOADS = 10;
    public const TRASH_DAYS = 30;
    public const KINDS = ['company' => 'Entreprise', 'department' => 'Service', 'project' => 'Projet', 'custom' => 'Espace libre'];
    public const ROLES = ['read' => 'Lecture', 'write' => 'Contribution', 'manage' => 'Gestion'];
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'dwg', 'dxf', 'zip', 'txt', 'csv'];
    /** Ouverts dans le navigateur (type vérifié sur le contenu) ; tout le reste est toujours téléchargé. */
    public const INLINE = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    private const LEVEL = ['read' => 1, 'write' => 2, 'manage' => 3];
    private const MAX_DEPTH = 8;
    /** Vignette : au-delà, décodage et rotation risqueraient de dépasser la mémoire de l'hébergement. */
    private const MAX_PIXELS = 12_000_000;
    private const THUMB = 320;
    private const OOXML = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml',
    ];
    private const ODF = [
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
    ];
    private const OLE = ['application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2'];
    private const MSG_TYPE = 'Ce type de fichier n\'est pas accepté. Formats possibles : PDF, Word, Excel, PowerPoint, OpenDocument, photos (JPG, PNG, WebP, HEIC), plans DWG/DXF, ZIP, texte et CSV.';

    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
        private readonly Rbac $rbac,
        private readonly string $privateDir,
    ) {
    }

    // --- Espaces et droits ---

    /**
     * Espaces accessibles avec le rôle effectif (crée au passage l'espace des services actifs qui n'en ont pas).
     * @param array<string,mixed> $user @return list<array<string,mixed>>
     */
    public function spaces(array $user): array
    {
        $this->db->run("INSERT IGNORE INTO doc_spaces (kind, name, department_id, created_at)
                        SELECT 'department', d.name, d.id, UTC_TIMESTAMP() FROM departments d
                        WHERE d.is_active = 1 AND NOT EXISTS (SELECT 1 FROM doc_spaces s WHERE s.department_id = d.id)");
        return array_values(array_filter($this->spaceRows($user, null), static fn ($s) => $s['role'] !== null));
    }

    /**
     * Espace avec le rôle exigé : 404 sans aucun droit, 403 si le rôle est insuffisant ou l'espace archivé.
     * @param array<string,mixed> $user @return array<string,mixed>
     */
    public function space(array $user, int $spaceId, string $min = 'read'): array
    {
        $space = $this->spaceRows($user, $spaceId)[0] ?? null;
        if ($space === null || $space['role'] === null) {
            throw new HttpException(404);
        }
        if (self::LEVEL[$space['role']] < self::LEVEL[$min]) {
            throw new HttpException(403, $space['archived'] ? 'Cet espace est archivé : il n\'est plus consultable qu\'en lecture.' : 'Vos droits sur cet espace ne permettent pas cette action.');
        }
        return $space;
    }

    /** @param array<string,mixed> $user @return list<array<string,mixed>> */
    private function spaceRows(array $user, ?int $spaceId): array
    {
        $uid = (int) $user['id'];
        $rows = $this->db->fetchAll(
            "SELECT s.id, s.kind, s.department_id, s.project_id, COALESCE(d.name, p.name, s.name) AS name, p.code AS project_code,
                    d.manager_user_id, d.is_active AS department_active, p.lead_id, p.deleted_at AS project_deleted,
                    (SELECT m.role FROM doc_space_members m WHERE m.space_id = s.id AND m.user_id = ?) AS member_role,
                    EXISTS (SELECT 1 FROM project_members pm WHERE pm.project_id = s.project_id AND pm.user_id = ?) AS project_member
             FROM doc_spaces s LEFT JOIN departments d ON d.id = s.department_id LEFT JOIN projects p ON p.id = s.project_id
             WHERE " . ($spaceId === null ? '1 = 1' : 's.id = ?') . "
             ORDER BY FIELD(s.kind, 'company', 'department', 'project', 'custom'), name",
            $spaceId === null ? [$uid, $uid] : [$uid, $uid, $spaceId],
        );
        $department = (int) $this->db->value('SELECT department_id FROM users WHERE id = ?', [$uid]);
        $viewAll = null;
        foreach ($rows as &$s) {
            $role = null;
            $archived = false;
            switch ($s['kind']) {
                case 'company':
                    $role = $this->rbac->can($user, 'documents.manage_company') ? 'manage' : 'read';
                    break;
                case 'department':
                    $role = (int) $s['manager_user_id'] === $uid ? 'manage' : ((int) $s['department_id'] === $department ? 'write' : null);
                    $archived = (int) $s['department_active'] !== 1;
                    break;
                case 'project':
                    $viewAll ??= $this->rbac->can($user, 'projects.view_all');
                    $role = (int) $s['lead_id'] === $uid ? 'manage' : ((int) $s['project_member'] === 1 ? 'write' : ($viewAll ? 'read' : null));
                    $archived = $s['project_deleted'] !== null;
                    break;
                default:
                    $role = $s['member_role'];
            }
            $s['archived'] = $archived;
            $s['role'] = $role !== null && $archived ? 'read' : $role;
        }
        return $rows;
    }

    /** @param array<string,mixed> $space */
    public static function allows(array $space, string $min): bool
    {
        return $space['role'] !== null && self::LEVEL[$space['role']] >= self::LEVEL[$min];
    }

    /** @param array<string,mixed> $user @return list<int> */
    private function visibleSpaceIds(array $user): array
    {
        return array_map('intval', array_column($this->spaces($user), 'id'));
    }

    // --- Espaces libres (créés par un administrateur) et espaces de projet ---

    /** @param array<string,mixed> $user */
    public function createSpace(array $user, string $name): int
    {
        if (!$this->rbac->can($user, 'admin.access')) {
            throw new HttpException(403, 'Seul un administrateur crée un espace libre.');
        }
        $name = $this->cleanLabel($name, 150, 'name', 'Donnez un nom à l\'espace.');
        return $this->db->transaction(function () use ($user, $name) {
            $id = $this->db->insert('doc_spaces', ['kind' => 'custom', 'name' => $name, 'created_by' => $user['id'], 'created_at' => now_utc()]);
            // Pas d'accès implicite des administrateurs : le créateur devient gestionnaire.
            $this->db->insert('doc_space_members', ['space_id' => $id, 'user_id' => $user['id'], 'role' => 'manage']);
            return $id;
        });
    }

    /** @param array<string,mixed> $user @return list<array<string,mixed>> */
    public function spaceMembers(array $user, int $spaceId): array
    {
        $space = $this->space($user, $spaceId, 'manage');
        if ($space['kind'] !== 'custom') {
            throw new HttpException(404);
        }
        return $this->db->fetchAll(
            "SELECT m.user_id, m.role, u.first_name, u.last_name FROM doc_space_members m JOIN users u ON u.id = m.user_id
             WHERE m.space_id = ? ORDER BY u.last_name, u.first_name",
            [$spaceId],
        );
    }

    /**
     * Nom et membres d'un espace libre ; il garde toujours au moins un gestionnaire.
     * @param array<string,mixed> $user @param array<int|string,string> $roles user_id => read|write|manage|'' (retiré)
     */
    public function saveSpace(array $user, int $spaceId, string $name, array $roles): void
    {
        $this->spaceMembers($user, $spaceId);
        $name = $this->cleanLabel($name, 150, 'name', 'Donnez un nom à l\'espace.');
        $clean = [];
        foreach ($roles as $uid => $role) {
            if (isset(self::ROLES[$role]) && (int) $uid > 0
                && $this->db->value("SELECT 1 FROM users WHERE id = ? AND status = 'active' AND deleted_at IS NULL", [(int) $uid]) !== null) {
                $clean[(int) $uid] = $role;
            }
        }
        if (!in_array('manage', $clean, true)) {
            throw new ValidationException(['members' => 'Gardez au moins un gestionnaire dans l\'espace.']);
        }
        $this->db->transaction(function () use ($spaceId, $name, $clean) {
            $this->db->update('doc_spaces', ['name' => $name], ['id' => $spaceId]);
            $this->db->run('DELETE FROM doc_space_members WHERE space_id = ?', [$spaceId]);
            foreach ($clean as $uid => $role) {
                $this->db->insert('doc_space_members', ['space_id' => $spaceId, 'user_id' => $uid, 'role' => $role]);
            }
        });
    }

    /** Espace documentaire d'un projet s'il existe et qu'on y a accès. @param array<string,mixed> $user */
    public function projectSpaceId(array $user, int $projectId): ?int
    {
        $id = $this->db->value('SELECT id FROM doc_spaces WHERE project_id = ?', [$projectId]);
        if ($id === null) {
            return null;
        }
        $space = $this->spaceRows($user, (int) $id)[0] ?? null;
        return $space !== null && $space['role'] !== null ? (int) $id : null;
    }

    /** Création à la demande par le chef de projet (idempotente). @param array<string,mixed> $user */
    public function createProjectSpace(array $user, int $projectId): int
    {
        $project = $this->db->fetch('SELECT id, name, lead_id FROM projects WHERE id = ? AND deleted_at IS NULL', [$projectId]) ?? throw new HttpException(404);
        if ((int) $project['lead_id'] !== (int) $user['id']) {
            throw new HttpException(403, 'Seul le chef de projet crée l\'espace documentaire du projet.');
        }
        $this->db->run("INSERT IGNORE INTO doc_spaces (kind, name, project_id, created_by, created_at) VALUES ('project', ?, ?, ?, UTC_TIMESTAMP())",
            [mb_substr((string) $project['name'], 0, 150), $projectId, $user['id']]);
        return (int) $this->db->value('SELECT id FROM doc_spaces WHERE project_id = ?', [$projectId]);
    }

    // --- Parcours ---

    /**
     * Contenu d'un dossier (ou de la racine) : sous-dossiers, fichiers, fil d'Ariane, suivi.
     * @param array<string,mixed> $user @return array<string,mixed>
     */
    public function browse(array $user, int $spaceId, ?int $folderId): array
    {
        $space = $this->space($user, $spaceId);
        $folder = $folderId !== null ? $this->folderIn($spaceId, $folderId) : null;
        $uid = (int) $user['id'];
        return [
            'space' => $space,
            'folder' => $folder,
            'trail' => $folder !== null ? $this->ancestors($folder) : [],
            'folders' => $this->db->fetchAll(
                'SELECT f.*, (SELECT COUNT(*) FROM doc_files x WHERE x.folder_id = f.id AND x.deleted_at IS NULL) + (SELECT COUNT(*) FROM doc_folders y WHERE y.parent_id = f.id AND y.deleted_at IS NULL) AS item_count
                 FROM doc_folders f WHERE f.space_id = ? AND f.parent_id <=> ? AND f.deleted_at IS NULL ORDER BY f.name',
                [$spaceId, $folderId],
            ),
            'files' => $this->db->fetchAll(
                $this->fileSelect() . ' WHERE f.space_id = ? AND f.folder_id <=> ? AND f.deleted_at IS NULL ORDER BY f.name',
                [$spaceId, $folderId],
            ),
            'following' => $this->db->value('SELECT 1 FROM doc_follows WHERE space_id = ? AND folder_id = ? AND user_id = ?', [$spaceId, $folderId ?? 0, $uid]) !== null,
            'moveTargets' => self::allows($space, 'write') && !$space['archived'] ? $this->folderTree($spaceId) : [],
        ];
    }

    /** Tous les dossiers d'un espace, indentés (choix « Déplacer vers »). @return list<array{id:int,label:string,depth:int}> */
    public function folderTree(int $spaceId): array
    {
        $byParent = [];
        foreach ($this->db->fetchAll('SELECT id, parent_id, name FROM doc_folders WHERE space_id = ? AND deleted_at IS NULL ORDER BY name', [$spaceId]) as $f) {
            $byParent[(int) $f['parent_id']][] = $f;
        }
        $out = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$out, $byParent) {
            foreach ($byParent[$parent] ?? [] as $f) {
                $out[] = ['id' => (int) $f['id'], 'label' => $f['name'], 'depth' => $depth];
                $walk((int) $f['id'], $depth + 1);
            }
        };
        $walk(0, 0);
        return $out;
    }

    /**
     * Fiche d'un fichier : versions, journal, droits.
     * @param array<string,mixed> $user @return array<string,mixed>
     */
    public function file(array $user, int $fileId): array
    {
        $file = $this->db->fetch($this->fileSelect() . ' WHERE f.id = ? AND f.deleted_at IS NULL', [$fileId]) ?? throw new HttpException(404);
        $space = $this->space($user, (int) $file['space_id']);
        $folder = $file['folder_id'] !== null ? $this->db->fetch('SELECT * FROM doc_folders WHERE id = ?', [$file['folder_id']]) : null;
        $canWrite = self::allows($space, 'write');
        return [
            'file' => $file,
            'space' => $space,
            'trail' => $folder !== null ? $this->ancestors($folder) : [],
            'versions' => $this->db->fetchAll(
                "SELECT v.*, CONCAT(u.first_name, ' ', u.last_name) AS uploader FROM doc_versions v LEFT JOIN users u ON u.id = v.uploaded_by
                 WHERE v.file_id = ? ORDER BY v.number DESC",
                [$fileId],
            ),
            'history' => $this->db->fetchAll(
                "SELECT h.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name FROM doc_history h LEFT JOIN users u ON u.id = h.user_id
                 WHERE h.file_id = ? ORDER BY h.id DESC LIMIT 100",
                [$fileId],
            ),
            'canWrite' => $canWrite,
            'canDelete' => self::allows($space, 'manage') || ($canWrite && (int) $file['created_by'] === (int) $user['id']),
            'moveTargets' => $canWrite ? $this->folderTree((int) $file['space_id']) : [],
        ];
    }

    /**
     * Version à télécharger (la courante si $versionId est null) avec son chemin sur le disque.
     * @param array<string,mixed> $user @return array<string,mixed>
     */
    public function download(array $user, ?int $fileId, ?int $versionId = null): array
    {
        $row = $this->db->fetch(
            'SELECT v.*, f.name, f.space_id FROM doc_versions v JOIN doc_files f ON f.id = v.file_id
             WHERE ' . ($versionId !== null ? 'v.id = ?' : 'v.id = f.current_version_id AND f.id = ?') . ' AND f.deleted_at IS NULL',
            [$versionId ?? $fileId],
        ) ?? throw new HttpException(404);
        $this->space($user, (int) $row['space_id']);
        $row['path'] = $this->absolutePath((string) $row['stored_path']) ?? throw new HttpException(404);
        $row['thumb'] = $this->absolutePath($row['thumb_path'] !== null ? (string) $row['thumb_path'] : null);
        return $row;
    }

    /**
     * Recherche dans les noms et descriptions des espaces visibles.
     * @param array<string,mixed> $user @return array{files:list<array<string,mixed>>,folders:list<array<string,mixed>>}
     */
    public function search(array $user, string $q): array
    {
        $q = trim($q);
        $ids = $this->visibleSpaceIds($user);
        if (mb_strlen($q) < 2 || $ids === []) {
            return ['files' => [], 'folders' => []];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $in = implode(',', $ids);
        return [
            'files' => $this->db->fetchAll(
                $this->fileSelect() . " WHERE f.space_id IN ($in) AND f.deleted_at IS NULL AND (f.name LIKE ? OR f.description LIKE ?) ORDER BY f.updated_at DESC LIMIT 50",
                [$like, $like],
            ),
            'folders' => $this->db->fetchAll(
                "SELECT f.* FROM doc_folders f WHERE f.space_id IN ($in) AND f.deleted_at IS NULL AND f.name LIKE ? ORDER BY f.name LIMIT 30",
                [$like],
            ),
        ];
    }

    /** Derniers fichiers ajoutés ou modifiés dans mes espaces. @param array<string,mixed> $user @return list<array<string,mixed>> */
    public function recent(array $user, int $limit = 30): array
    {
        $ids = $this->visibleSpaceIds($user);
        if ($ids === []) {
            return [];
        }
        return $this->db->fetchAll($this->fileSelect() . ' WHERE f.space_id IN (' . implode(',', $ids) . ') AND f.deleted_at IS NULL ORDER BY f.updated_at DESC, f.id DESC LIMIT ' . $limit);
    }

    // --- Dossiers ---

    /** @param array<string,mixed> $user */
    public function createFolder(array $user, int $spaceId, ?int $parentId, string $name): int
    {
        $this->space($user, $spaceId, 'write');
        $parent = $parentId !== null ? $this->folderIn($spaceId, $parentId) : null;
        if ($parent !== null && count($this->ancestors($parent)) >= self::MAX_DEPTH) {
            throw new ValidationException(['name' => 'Pas plus de ' . self::MAX_DEPTH . ' niveaux de dossiers.']);
        }
        $name = $this->folderName($spaceId, $parentId, $name, null);
        return $this->db->insert('doc_folders', ['space_id' => $spaceId, 'parent_id' => $parentId, 'name' => $name, 'created_by' => $user['id'], 'created_at' => now_utc()]);
    }

    /** @param array<string,mixed> $user @return array<string,mixed> le dossier */
    public function renameFolder(array $user, int $folderId, string $name): array
    {
        $folder = $this->folderFor($user, $folderId, 'write');
        $name = $this->folderName((int) $folder['space_id'], $this->nullableId($folder['parent_id']), $name, $folderId);
        $this->db->update('doc_folders', ['name' => $name], ['id' => $folderId]);
        return $folder;
    }

    /** @param array<string,mixed> $user @return array<string,mixed> le dossier */
    public function moveFolder(array $user, int $folderId, ?int $targetId): array
    {
        $folder = $this->folderFor($user, $folderId, 'write');
        $spaceId = (int) $folder['space_id'];
        $depth = 0;
        if ($targetId !== null) {
            $target = $this->folderIn($spaceId, $targetId);
            $chain = $this->ancestors($target);
            if (in_array($folderId, array_map('intval', array_column($chain, 'id')), true)) {
                throw new ValidationException(['target' => 'Un dossier ne peut pas être déplacé dans lui-même ni dans un de ses sous-dossiers.']);
            }
            $depth = count($chain);
        }
        if ($depth + $this->height($folderId) > self::MAX_DEPTH) {
            throw new ValidationException(['target' => 'Pas plus de ' . self::MAX_DEPTH . ' niveaux de dossiers.']);
        }
        $this->folderName($spaceId, $targetId, (string) $folder['name'], $folderId);
        $this->db->update('doc_folders', ['parent_id' => $targetId], ['id' => $folderId]);
        return $folder;
    }

    /** Corbeille : le dossier et tout son contenu. Gestionnaire, ou contributeur qui l'a créé s'il est vide. @param array<string,mixed> $user @return array<string,mixed> */
    public function deleteFolder(array $user, int $folderId): array
    {
        $folder = $this->folderFor($user, $folderId, 'write');
        $space = $this->space($user, (int) $folder['space_id']);
        $ids = $this->subtree($folderId);
        $in = implode(',', $ids);
        $empty = (int) $this->db->value("SELECT COUNT(*) FROM doc_files WHERE folder_id IN ($in) AND deleted_at IS NULL") === 0 && count($ids) === 1;
        if (!self::allows($space, 'manage') && !($empty && (int) $folder['created_by'] === (int) $user['id'])) {
            throw new HttpException(403, 'Seul un gestionnaire de l\'espace met un dossier non vide à la corbeille.');
        }
        $this->db->transaction(function () use ($user, $folderId, $in) {
            $now = now_utc();
            $this->db->run("UPDATE doc_folders SET deleted_at = ?, deleted_by = ?, trash_root = (id = ?) WHERE id IN ($in) AND deleted_at IS NULL", [$now, $user['id'], $folderId]);
            $this->db->run("UPDATE doc_files SET deleted_at = ?, deleted_by = ?, trash_root = 0 WHERE folder_id IN ($in) AND deleted_at IS NULL", [$now, $user['id']]);
        });
        return $folder;
    }

    // --- Fichiers ---

    /**
     * Range un fichier reçu (envoi direct ou assemblé) : contrôle du type, stockage, version 1 — ou nouvelle version
     * si $fileId est donné ou si un fichier du même nom existe déjà dans le dossier.
     * @param array<string,mixed> $user @param bool $move le fichier temporaire nous appartient (déplacé plutôt que copié)
     * @return int identifiant du fichier
     */
    public function store(array $user, int $spaceId, ?int $folderId, string $tmp, string $name, ?int $fileId = null, string $description = '', string $note = '', bool $move = false): int
    {
        $existing = null;
        if ($fileId !== null) {
            $existing = $this->fileFor($user, $fileId, 'write');
            [$spaceId, $folderId] = [(int) $existing['space_id'], $this->nullableId($existing['folder_id'])];
        } else {
            $this->space($user, $spaceId, 'write');
            if ($folderId !== null) {
                $this->folderIn($spaceId, $folderId);
            }
        }
        $name = $this->cleanName($name);
        $ext = $this->extension($name);
        $size = is_file($tmp) ? (int) filesize($tmp) : 0;
        if ($size < 1) {
            throw $this->fail('Ce fichier est vide.');
        }
        if ($size > self::MAX_BYTES) {
            throw $this->fail('Ce fichier est trop lourd (100 Mo au maximum).');
        }
        $mime = $this->detect($tmp, $ext);
        $existing ??= $this->db->fetch('SELECT * FROM doc_files WHERE space_id = ? AND folder_id <=> ? AND name = ? AND deleted_at IS NULL', [$spaceId, $folderId, $name]);
        if ($existing !== null && $this->extension((string) $existing['name']) !== $ext) {
            throw $this->fail('La nouvelle version doit être du même type que le fichier (.' . $this->extension((string) $existing['name']) . ').');
        }
        $note = mb_substr(trim($note), 0, 255);
        $description = mb_substr(trim($description), 0, 500);

        $base = 'documents/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(16));
        $stored = $base . '.bin';
        $this->write($stored, fn (string $p) => $move ? rename($tmp, $p) : copy($tmp, $p));
        $thumb = null;
        try {
            try {
                $thumb = $this->thumbnail($this->privateDir . '/' . $stored, $ext, $base . '-t.webp');
            } catch (\Throwable) {
                $thumb = null; // une vignette ratée n'empêche pas de ranger le fichier
            }
            $row = ['stored_path' => $stored, 'thumb_path' => $thumb, 'ext' => $ext, 'mime' => $mime, 'size' => $size,
                'sha256' => hash_file('sha256', $this->privateDir . '/' . $stored), 'note' => $note !== '' ? $note : null];
            [$id, $number] = $this->db->transaction(function () use ($user, $spaceId, $folderId, $name, $description, $existing, $row) {
                $id = $existing !== null ? (int) $existing['id'] : $this->db->insert('doc_files', ['space_id' => $spaceId, 'folder_id' => $folderId, 'name' => $name,
                    'description' => $description !== '' ? $description : null, 'created_by' => $user['id'], 'created_at' => now_utc(), 'updated_at' => now_utc()]);
                $number = $this->addVersion($id, (int) $user['id'], $row);
                $this->history($id, (int) $user['id'], $number === 1 ? 'created' : 'version', $number === 1 ? null : 'Version ' . $number . ($row['note'] !== null ? ' : ' . $row['note'] : ''));
                return [$id, $number];
            });
        } catch (\Throwable $e) {
            $this->unlinkIfUnused([$stored, $thumb]);
            throw $e;
        }
        $this->notifyFollowers($user, $spaceId, $folderId, $id, $name, $number > 1);
        return $id;
    }

    /** Rétablir une ancienne version : elle redevient la plus récente (nouvelle ligne, même contenu). @param array<string,mixed> $user @return int fichier */
    public function restoreVersion(array $user, int $versionId): int
    {
        $v = $this->db->fetch('SELECT * FROM doc_versions WHERE id = ?', [$versionId]) ?? throw new HttpException(404);
        $this->fileFor($user, (int) $v['file_id'], 'write');
        $this->db->transaction(function () use ($user, $v) {
            $number = $this->addVersion((int) $v['file_id'], (int) $user['id'], ['stored_path' => $v['stored_path'], 'thumb_path' => $v['thumb_path'], 'ext' => $v['ext'],
                'mime' => $v['mime'], 'size' => $v['size'], 'sha256' => $v['sha256'], 'note' => 'Rétablissement de la version ' . $v['number']]);
            $this->history((int) $v['file_id'], (int) $user['id'], 'restored_version', 'Version ' . $v['number'] . ' rétablie (devient la version ' . $number . ')');
        });
        return (int) $v['file_id'];
    }

    /** Nom (l'extension est conservée) et description. @param array<string,mixed> $user */
    public function updateFile(array $user, int $fileId, string $name, string $description): void
    {
        $file = $this->fileFor($user, $fileId, 'write');
        $ext = $this->extension((string) $file['name']);
        $name = $this->cleanName($name);
        if (!str_ends_with(mb_strtolower($name), '.' . $ext)) {
            $name = $this->cleanName(mb_substr($name, 0, 150) . '.' . $ext);
        }
        $this->uniqueFileName((int) $file['space_id'], $this->nullableId($file['folder_id']), $name, $fileId);
        $description = mb_substr(trim($description), 0, 500);
        $this->db->update('doc_files', ['name' => $name, 'description' => $description !== '' ? $description : null, 'updated_at' => now_utc()], ['id' => $fileId]);
        if ($name !== $file['name']) {
            $this->history($fileId, (int) $user['id'], 'renamed', $file['name'] . ' → ' . $name);
        }
    }

    /** @param array<string,mixed> $user */
    public function moveFile(array $user, int $fileId, ?int $folderId): void
    {
        $file = $this->fileFor($user, $fileId, 'write');
        $spaceId = (int) $file['space_id'];
        $target = $folderId !== null ? $this->folderIn($spaceId, $folderId) : null;
        $this->uniqueFileName($spaceId, $folderId, (string) $file['name'], $fileId);
        $this->db->update('doc_files', ['folder_id' => $folderId], ['id' => $fileId]);
        $this->history($fileId, (int) $user['id'], 'moved', 'Vers ' . ($target['name'] ?? 'la racine de l\'espace'));
    }

    /** Corbeille : gestionnaire, ou contributeur pour ses propres fichiers. @param array<string,mixed> $user @return array<string,mixed> */
    public function deleteFile(array $user, int $fileId): array
    {
        $file = $this->fileFor($user, $fileId, 'write');
        if (!self::allows($this->space($user, (int) $file['space_id']), 'manage') && (int) $file['created_by'] !== (int) $user['id']) {
            throw new HttpException(403, 'Vous ne pouvez mettre à la corbeille que vos propres fichiers.');
        }
        $this->db->update('doc_files', ['deleted_at' => now_utc(), 'deleted_by' => $user['id'], 'trash_root' => 1], ['id' => $fileId]);
        $this->history($fileId, (int) $user['id'], 'deleted', null);
        return $file;
    }

    // --- Corbeille (gestionnaires) ---

    /** @param array<string,mixed> $user @return array<string,mixed> */
    public function trash(array $user, int $spaceId): array
    {
        $space = $this->space($user, $spaceId, 'manage');
        $by = "CONCAT(u.first_name, ' ', u.last_name) AS deleted_by_name";
        return [
            'space' => $space,
            'folders' => $this->db->fetchAll("SELECT f.*, $by FROM doc_folders f LEFT JOIN users u ON u.id = f.deleted_by WHERE f.space_id = ? AND f.trash_root = 1 AND f.deleted_at IS NOT NULL ORDER BY f.deleted_at DESC", [$spaceId]),
            'files' => $this->db->fetchAll("SELECT f.*, v.size, $by FROM doc_files f LEFT JOIN doc_versions v ON v.id = f.current_version_id LEFT JOIN users u ON u.id = f.deleted_by
                                            WHERE f.space_id = ? AND f.trash_root = 1 AND f.deleted_at IS NOT NULL ORDER BY f.deleted_at DESC", [$spaceId]),
        ];
    }

    /** Restauration à l'emplacement d'origine (racine si le dossier n'existe plus), renommée en cas de doublon. @param array<string,mixed> $user @return int espace */
    public function restore(array $user, string $type, int $id): int
    {
        $row = $this->trashRoot($user, $type, $id);
        $spaceId = (int) $row['space_id'];
        $this->db->transaction(function () use ($user, $type, $id, $row, $spaceId) {
            if ($type === 'file') {
                $folderId = $this->liveFolder($this->nullableId($row['folder_id']));
                $name = $this->freeName((string) $row['name'], fn (string $n) => $this->db->value(
                    'SELECT 1 FROM doc_files WHERE space_id = ? AND folder_id <=> ? AND name = ? AND deleted_at IS NULL AND id <> ?', [$spaceId, $folderId, $n, $id]) !== null);
                $this->db->update('doc_files', ['deleted_at' => null, 'deleted_by' => null, 'trash_root' => 0, 'folder_id' => $folderId, 'name' => $name], ['id' => $id]);
                $this->history($id, (int) $user['id'], 'restored', null);
                return;
            }
            $parentId = $this->liveFolder($this->nullableId($row['parent_id']));
            if ($parentId !== null && count($this->ancestors($this->db->fetch('SELECT * FROM doc_folders WHERE id = ?', [$parentId]) ?? [])) + $this->height($id, true) > self::MAX_DEPTH) {
                $parentId = null; // le dossier parent a été déplacé plus bas : retour à la racine plutôt que 9 niveaux
            }
            $name = $this->freeName((string) $row['name'], fn (string $n) => $this->db->value(
                'SELECT 1 FROM doc_folders WHERE space_id = ? AND parent_id <=> ? AND name = ? AND deleted_at IS NULL', [$spaceId, $parentId, $n]) !== null);
            // Le contenu supprimé avec le dossier (même instant, pas supprimé séparément) revient avec lui.
            $restored = $this->deletedWith($id, (string) $row['deleted_at']);
            $in = implode(',', $restored);
            $this->db->run("UPDATE doc_folders SET deleted_at = NULL, deleted_by = NULL, trash_root = 0 WHERE id IN ($in)");
            $this->db->run("UPDATE doc_files SET deleted_at = NULL, deleted_by = NULL WHERE folder_id IN ($in) AND deleted_at = ? AND trash_root = 0", [$row['deleted_at']]);
            $this->db->update('doc_folders', ['parent_id' => $parentId, 'name' => $name], ['id' => $id]);
        });
        return $spaceId;
    }

    /** Suppression définitive (journal d'audit). @param array<string,mixed> $user @return int espace */
    public function purge(array $user, string $type, int $id): int
    {
        $row = $this->trashRoot($user, $type, $id);
        $this->destroy($type, $id);
        $this->audit->log((int) $user['id'], 'document.purged', $type === 'file' ? 'doc_file' : 'doc_folder', $id, ['name' => $row['name'], 'space' => (int) $row['space_id']]);
        return (int) $row['space_id'];
    }

    /** cron:run — corbeille de plus de 30 jours et envois découpés abandonnés depuis 24 h. @return array{trash:int,uploads:int} */
    public function purgeExpired(): array
    {
        $count = ['trash' => 0, 'uploads' => 0];
        $limit = 'UTC_TIMESTAMP() - INTERVAL ' . self::TRASH_DAYS . ' DAY';
        foreach (['folder' => 'doc_folders', 'file' => 'doc_files'] as $type => $table) {
            foreach ($this->db->fetchAll("SELECT id, name, space_id FROM $table WHERE trash_root = 1 AND deleted_at IS NOT NULL AND deleted_at < $limit ORDER BY id") as $row) {
                if ($this->db->value("SELECT 1 FROM $table WHERE id = ?", [$row['id']]) === null) {
                    continue; // déjà emporté avec son dossier parent, purgé juste avant
                }
                $this->destroy($type, (int) $row['id']);
                $this->audit->log(null, 'document.purged', $type === 'file' ? 'doc_file' : 'doc_folder', (int) $row['id'], ['name' => $row['name'], 'space' => (int) $row['space_id'], 'auto' => true]);
                $count['trash']++;
            }
        }
        foreach ($this->db->fetchAll('SELECT id FROM doc_uploads WHERE created_at < UTC_TIMESTAMP() - INTERVAL 24 HOUR') as $u) {
            $this->db->run('DELETE FROM doc_uploads WHERE id = ?', [$u['id']]);
            @unlink($this->partPath((int) $u['id']));
            $count['uploads']++;
        }
        return $count;
    }

    // --- Envoi découpé ---

    /**
     * Ouvre un envoi : droits, nom et taille annoncée vérifiés avant le premier morceau.
     * @param array<string,mixed> $user @param array<string,mixed> $input space, folder, file (nouvelle version), name, size
     */
    public function startUpload(array $user, array $input): int
    {
        $fileId = (int) ($input['file'] ?? 0) ?: null;
        if ($fileId !== null) {
            $file = $this->fileFor($user, $fileId, 'write');
            [$spaceId, $folderId] = [(int) $file['space_id'], $this->nullableId($file['folder_id'])];
        } else {
            $spaceId = (int) ($input['space'] ?? 0);
            $folderId = (int) ($input['folder'] ?? 0) ?: null;
            $this->space($user, $spaceId, 'write');
            if ($folderId !== null) {
                $this->folderIn($spaceId, $folderId);
            }
        }
        $name = $this->cleanName((string) ($input['name'] ?? ''));
        $this->extension($name);
        $size = (int) ($input['size'] ?? 0);
        if ($size < 1) {
            throw $this->fail('Ce fichier est vide.');
        }
        if ($size > self::MAX_BYTES) {
            throw $this->fail('Ce fichier est trop lourd (100 Mo au maximum).');
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM doc_uploads WHERE user_id = ?', [$user['id']]) >= self::MAX_OPEN_UPLOADS) {
            throw $this->fail('Trop d\'envois en cours : attendez la fin des précédents.');
        }
        $id = $this->db->insert('doc_uploads', ['user_id' => $user['id'], 'space_id' => $spaceId, 'folder_id' => $folderId, 'file_id' => $fileId,
            'name' => $name, 'size' => $size, 'created_at' => now_utc()]);
        $this->write($this->relativePart($id), static fn (string $p) => touch($p));
        return $id;
    }

    /**
     * Écrit un morceau à sa position. Reprise : un morceau renvoyé (position déjà reçue) remplace la suite.
     * @param array<string,mixed> $user @return int octets reçus
     */
    public function chunk(array $user, int $uploadId, int $offset, string $data): int
    {
        $u = $this->upload($user, $uploadId);
        $len = strlen($data);
        if ($len < 1 || $len > self::CHUNK || $offset < 0 || $offset + $len > (int) $u['size']) {
            throw $this->fail('Morceau de fichier invalide : l\'envoi doit être repris.');
        }
        $fh = fopen($this->partPath($uploadId), 'c');
        if ($fh === false || !flock($fh, LOCK_EX)) {
            throw new \RuntimeException('Fichier d\'envoi inaccessible.');
        }
        try {
            // Sous le verrou, la taille réelle fait foi : un morceau en retard ne peut ni laisser de trou ni allonger le fichier.
            if ($offset > (int) fstat($fh)['size']) {
                throw $this->fail('Morceau de fichier invalide : l\'envoi doit être repris.');
            }
            ftruncate($fh, $offset);
            fseek($fh, $offset);
            if (fwrite($fh, $data) !== $len) {
                throw new \RuntimeException('Écriture du morceau impossible.');
            }
            fflush($fh);
            $this->db->update('doc_uploads', ['received' => $offset + $len], ['id' => $uploadId]);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
        return $offset + $len;
    }

    /** Assemble et range l'envoi comme un envoi normal. @param array<string,mixed> $user @param array<string,mixed> $input description, note @return int fichier */
    public function finishUpload(array $user, int $uploadId, array $input): int
    {
        $u = $this->upload($user, $uploadId);
        $part = $this->partPath($uploadId);
        clearstatcache(true, $part);
        if ((int) $u['received'] !== (int) $u['size'] || !is_file($part) || (int) filesize($part) !== (int) $u['size']) {
            throw $this->fail('Le fichier n\'est pas arrivé en entier : renvoyez-le.');
        }
        try {
            $id = $this->store($user, (int) $u['space_id'], $this->nullableId($u['folder_id']), $part, (string) $u['name'], $this->nullableId($u['file_id']),
                (string) ($input['description'] ?? ''), (string) ($input['note'] ?? ''), true);
        } finally {
            $this->db->run('DELETE FROM doc_uploads WHERE id = ?', [$uploadId]);
            @unlink($part);
        }
        return $id;
    }

    /** Taille des morceaux : 4 Mo, ou moins si l'hébergement limite les requêtes en dessous (marge pour les en-têtes). */
    public static function chunkSize(): int
    {
        $limit = self::iniBytes((string) ini_get('post_max_size'));
        return $limit > 0 ? max(256 * 1024, min(self::CHUNK, $limit - 256 * 1024)) : self::CHUNK;
    }

    private static function iniBytes(string $ini): int
    {
        $n = (int) $ini;
        return match (strtolower(substr(trim($ini), -1))) { 'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n };
    }

    // --- Suivi ---

    /** @param array<string,mixed> $user */
    public function follow(array $user, int $spaceId, ?int $folderId, bool $on): void
    {
        $this->space($user, $spaceId);
        if ($folderId !== null) {
            $this->folderIn($spaceId, $folderId);
        }
        $on
            ? $this->db->run('INSERT IGNORE INTO doc_follows (space_id, folder_id, user_id) VALUES (?, ?, ?)', [$spaceId, $folderId ?? 0, $user['id']])
            : $this->db->run('DELETE FROM doc_follows WHERE space_id = ? AND folder_id = ? AND user_id = ?', [$spaceId, $folderId ?? 0, $user['id']]);
    }

    // --- Administration ---

    /** Espace disque par espace (une version rétablie partage le fichier de l'ancienne : comptée une fois). @return list<array<string,mixed>> */
    public function usage(): array
    {
        return $this->db->fetchAll(
            "SELECT s.id, s.kind, COALESCE(d.name, p.name, s.name) AS name,
                    (SELECT COUNT(*) FROM doc_files f WHERE f.space_id = s.id) AS files,
                    COALESCE((SELECT SUM(x.size) FROM (SELECT f.space_id, v.stored_path, MAX(v.size) AS size FROM doc_versions v JOIN doc_files f ON f.id = v.file_id
                                                      GROUP BY f.space_id, v.stored_path) x WHERE x.space_id = s.id), 0) AS bytes
             FROM doc_spaces s LEFT JOIN departments d ON d.id = s.department_id LEFT JOIN projects p ON p.id = s.project_id
             ORDER BY bytes DESC, name",
        );
    }

    // --- Interne ---

    private function fileSelect(): string
    {
        return "SELECT f.*, v.size, v.ext, v.number AS version, v.thumb_path, v.created_at AS version_at, CONCAT(u.first_name, ' ', u.last_name) AS author,
                       s.kind AS space_kind, COALESCE(d.name, p.name, s.name) AS space_name, fo.name AS folder_name
                FROM doc_files f LEFT JOIN doc_versions v ON v.id = f.current_version_id LEFT JOIN users u ON u.id = v.uploaded_by
                JOIN doc_spaces s ON s.id = f.space_id LEFT JOIN departments d ON d.id = s.department_id LEFT JOIN projects p ON p.id = s.project_id
                LEFT JOIN doc_folders fo ON fo.id = f.folder_id";
    }

    /** @param array<string,mixed> $row */
    private function addVersion(int $fileId, int $userId, array $row): int
    {
        $number = (int) $this->db->value('SELECT COALESCE(MAX(number), 0) + 1 FROM doc_versions WHERE file_id = ? FOR UPDATE', [$fileId]);
        $vid = $this->db->insert('doc_versions', $row + ['file_id' => $fileId, 'number' => $number, 'uploaded_by' => $userId, 'created_at' => now_utc()]);
        $this->db->update('doc_files', ['current_version_id' => $vid, 'updated_at' => now_utc()], ['id' => $fileId]);
        return $number;
    }

    /** @return array<string,mixed> dossier non supprimé de l'espace */
    private function folderIn(int $spaceId, int $folderId): array
    {
        return $this->db->fetch('SELECT * FROM doc_folders WHERE id = ? AND space_id = ? AND deleted_at IS NULL', [$folderId, $spaceId])
            ?? throw new HttpException(404);
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function folderFor(array $user, int $folderId, string $min): array
    {
        $folder = $this->db->fetch('SELECT * FROM doc_folders WHERE id = ? AND deleted_at IS NULL', [$folderId]) ?? throw new HttpException(404);
        $this->space($user, (int) $folder['space_id'], $min);
        return $folder;
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function fileFor(array $user, int $fileId, string $min): array
    {
        $file = $this->db->fetch('SELECT * FROM doc_files WHERE id = ? AND deleted_at IS NULL', [$fileId]) ?? throw new HttpException(404);
        $this->space($user, (int) $file['space_id'], $min);
        return $file;
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function upload(array $user, int $uploadId): array
    {
        return $this->db->fetch('SELECT * FROM doc_uploads WHERE id = ? AND user_id = ?', [$uploadId, $user['id']]) ?? throw new HttpException(404);
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function trashRoot(array $user, string $type, int $id): array
    {
        $table = $type === 'file' ? 'doc_files' : 'doc_folders';
        $row = $this->db->fetch("SELECT * FROM $table WHERE id = ? AND trash_root = 1 AND deleted_at IS NOT NULL", [$id]) ?? throw new HttpException(404);
        $this->space($user, (int) $row['space_id'], 'manage');
        return $row;
    }

    /** Supprime définitivement un élément (et le contenu d'un dossier) puis les fichiers du disque devenus inutiles. */
    private function destroy(string $type, int $id): void
    {
        $where = $type === 'file' ? 'f.id = ?' : 'f.folder_id IN (' . implode(',', $this->subtree($id, true)) . ')';
        $paths = [];
        foreach ($this->db->fetchAll("SELECT v.stored_path, v.thumb_path FROM doc_versions v JOIN doc_files f ON f.id = v.file_id WHERE $where", $type === 'file' ? [$id] : []) as $v) {
            $paths[] = $v['stored_path'];
            $paths[] = $v['thumb_path'];
        }
        // Les fichiers d'un dossier sont supprimés d'abord : la cascade des dossiers ne passe pas par les versions courantes.
        $this->db->transaction(function () use ($type, $id, $where) {
            if ($type === 'file') {
                $this->db->run('DELETE FROM doc_files WHERE id = ?', [$id]);
                return;
            }
            $this->db->run('DELETE f FROM doc_files f WHERE ' . $where);
            $this->db->run('DELETE FROM doc_folders WHERE id = ?', [$id]);
        });
        $this->unlinkIfUnused($paths);
    }

    /** @param list<?string> $paths */
    private function unlinkIfUnused(array $paths): void
    {
        foreach (array_unique(array_filter($paths)) as $rel) {
            $used = $this->db->value('SELECT 1 FROM doc_versions WHERE stored_path = ? OR thumb_path = ? LIMIT 1', [$rel, $rel]) !== null;
            $path = $this->absolutePath($rel);
            if (!$used && $path !== null) {
                @unlink($path);
            }
        }
    }

    /** @param array<string,mixed> $folder @return list<array<string,mixed>> de la racine jusqu'au dossier inclus */
    private function ancestors(array $folder): array
    {
        $chain = [$folder];
        while ($folder['parent_id'] !== null && count($chain) <= self::MAX_DEPTH + 1) {
            $folder = $this->db->fetch('SELECT * FROM doc_folders WHERE id = ?', [$folder['parent_id']]);
            if ($folder === null) {
                break;
            }
            array_unshift($chain, $folder);
        }
        return $chain;
    }

    /** @return list<int> le dossier et tous ses sous-dossiers (non supprimés, sauf $withDeleted) */
    private function subtree(int $folderId, bool $withDeleted = false): array
    {
        $ids = [$folderId];
        $level = [$folderId];
        while ($level !== []) {
            $level = array_map('intval', array_column($this->db->fetchAll(
                'SELECT id FROM doc_folders WHERE parent_id IN (' . implode(',', $level) . ')' . ($withDeleted ? '' : ' AND deleted_at IS NULL')), 'id'));
            $ids = [...$ids, ...$level];
        }
        return $ids;
    }

    /** Le dossier et ceux supprimés avec lui (même instant, sans passer par un sous-dossier supprimé à part). @return list<int> */
    private function deletedWith(int $folderId, string $deletedAt): array
    {
        $ids = [$folderId];
        $level = [$folderId];
        while ($level !== []) {
            $level = array_map('intval', array_column($this->db->fetchAll(
                'SELECT id FROM doc_folders WHERE trash_root = 0 AND deleted_at = ? AND parent_id IN (' . implode(',', $level) . ')', [$deletedAt]), 'id'));
            $ids = [...$ids, ...$level];
        }
        return $ids;
    }

    /** Nombre de niveaux du dossier et de ses sous-dossiers (1 pour un dossier sans sous-dossier). */
    private function height(int $folderId, bool $withDeleted = false): int
    {
        $height = 0;
        $level = [$folderId];
        while ($level !== []) {
            $height++;
            $level = array_column($this->db->fetchAll('SELECT id FROM doc_folders WHERE ' . ($withDeleted ? '1 = 1' : 'deleted_at IS NULL') . ' AND parent_id IN (' . implode(',', array_map('intval', $level)) . ')'), 'id');
        }
        return $height;
    }

    private function liveFolder(?int $folderId): ?int
    {
        return $folderId !== null && $this->db->value('SELECT 1 FROM doc_folders WHERE id = ? AND deleted_at IS NULL', [$folderId]) !== null ? $folderId : null;
    }

    private function folderName(int $spaceId, ?int $parentId, string $name, ?int $exceptId): string
    {
        $name = $this->cleanLabel($name, 150, 'name', 'Donnez un nom au dossier.');
        if ($this->db->value('SELECT 1 FROM doc_folders WHERE space_id = ? AND parent_id <=> ? AND name = ? AND deleted_at IS NULL AND id <> ?',
            [$spaceId, $parentId, $name, $exceptId ?? 0]) !== null) {
            throw new ValidationException(['name' => 'Un dossier porte déjà ce nom à cet endroit.']);
        }
        return $name;
    }

    private function uniqueFileName(int $spaceId, ?int $folderId, string $name, int $exceptId): void
    {
        if ($this->db->value('SELECT 1 FROM doc_files WHERE space_id = ? AND folder_id <=> ? AND name = ? AND deleted_at IS NULL AND id <> ?',
            [$spaceId, $folderId, $name, $exceptId]) !== null) {
            throw new ValidationException(['name' => 'Un fichier porte déjà ce nom dans ce dossier.']);
        }
    }

    /** « Plan.pdf » déjà pris → « Plan (2).pdf ». */
    private function freeName(string $name, callable $taken): string
    {
        $dot = strrpos($name, '.');
        [$stem, $ext] = $dot !== false && $dot > 0 ? [substr($name, 0, $dot), substr($name, $dot)] : [$name, ''];
        for ($i = 1, $candidate = $name; $taken($candidate); $i++) {
            $candidate = mb_substr($stem, 0, 140) . ' (' . ($i + 1) . ')' . $ext;
        }
        return $candidate;
    }

    /** @param array<string,mixed> $actor */
    private function notifyFollowers(array $actor, int $spaceId, ?int $folderId, int $fileId, string $name, bool $version): void
    {
        $folders = [0];
        $where = 'la racine de l\'espace';
        if ($folderId !== null) {
            $chain = $this->ancestors($this->db->fetch('SELECT * FROM doc_folders WHERE id = ?', [$folderId]) ?? ['parent_id' => null]);
            $folders = [0, ...array_map('intval', array_column($chain, 'id'))];
            $where = 'le dossier ' . end($chain)['name'];
        }
        $users = $this->db->fetchAll('SELECT DISTINCT user_id FROM doc_follows WHERE space_id = ? AND folder_id IN (' . implode(',', $folders) . ') AND user_id <> ?', [$spaceId, $actor['id']]);
        $who = trim($actor['first_name'] . ' ' . $actor['last_name']);
        foreach ($users as $u) {
            $follower = ['id' => (int) $u['user_id']];
            $space = $this->spaceRows($follower, $spaceId)[0] ?? null;
            if ($space === null || $space['role'] === null) {
                continue; // a perdu l'accès depuis : plus rien sur cet espace
            }
            $this->notifier->notify($follower['id'], 'document.added',
                mb_strimwidth($who . ($version ? ' a déposé une nouvelle version de « ' : ' a ajouté « ') . $name . ' » dans ' . $where, 0, 200, '…'),
                '/documents/files/' . $fileId, null, (int) $actor['id']);
        }
    }

    private function history(int $fileId, ?int $userId, string $action, ?string $detail): void
    {
        $this->db->insert('doc_history', ['file_id' => $fileId, 'user_id' => $userId, 'action' => $action,
            'detail' => $detail !== null ? mb_substr($detail, 0, 255) : null, 'created_at' => now_utc()]);
    }

    /** Type vérifié sur le contenu, cohérent avec l'extension. @return string type MIME enregistré */
    private function detect(string $path, string $ext): string
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $ok = match (true) {
            $ext === 'pdf' => $mime === 'application/pdf',
            in_array($ext, ['jpg', 'jpeg'], true) => $mime === 'image/jpeg',
            $ext === 'png', $ext === 'webp' => $mime === 'image/' . $ext,
            $ext === 'heic' => in_array($mime, ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'], true),
            in_array($ext, ['doc', 'xls', 'ppt'], true) => in_array($mime, self::OLE, true),
            isset(self::OOXML[$ext]) => in_array($mime, ['application/zip', 'application/octet-stream'], true) || str_starts_with($mime, 'application/vnd.openxmlformats-officedocument.')
                ? $this->zipCheck($path, '[Content_Types].xml', self::OOXML[$ext]) : false,
            isset(self::ODF[$ext]) => in_array($mime, ['application/zip', self::ODF[$ext]], true) && $this->zipCheck($path, 'mimetype', self::ODF[$ext]),
            // DWG : signature « AC10xx » de tous les formats AutoCAD.
            $ext === 'dwg' => str_starts_with((string) file_get_contents($path, false, null, 0, 6), 'AC10'),
            $ext === 'dxf' => in_array($mime, ['text/plain', 'image/vnd.dxf', 'application/dxf', 'image/x-dxf'], true),
            $ext === 'zip' => $mime === 'application/zip',
            $ext === 'txt', $ext === 'csv' => in_array($mime, ['text/plain', 'text/csv', 'application/csv'], true),
            default => false,
        };
        if (!$ok) {
            throw $this->fail(self::MSG_TYPE);
        }
        return self::INLINE[$ext] ?? ($mime !== '' ? mb_substr($mime, 0, 100) : 'application/octet-stream');
    }

    /** Paquet zip (Office, OpenDocument) : entrée attendue présente, sans macros. Lecture bornée (pas de « bombe »). */
    private function zipCheck(string $path, string $entry, string $needle): bool
    {
        if (!class_exists(\ZipArchive::class)) {
            return false; // impossible de vérifier : refus plutôt qu'acceptation aveugle
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        $content = (string) $zip->getFromName($entry, 65536);
        $macros = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $macros = $macros || str_ends_with(strtolower((string) $zip->getNameIndex($i)), 'vbaproject.bin');
        }
        $zip->close();
        return !$macros && str_contains($content, $needle);
    }

    /** Vignette WebP des photos JPG/PNG/WebP ; une photo trop grande ou illisible n'en a simplement pas. */
    private function thumbnail(string $path, string $ext, string $relative): ?string
    {
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || !function_exists('imagewebp')) {
            return null;
        }
        $size = @getimagesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if ($image === false) {
            return null;
        }
        if ((int) $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = match ((int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            $image = $angle !== 0 ? (imagerotate($image, $angle, 0) ?: $image) : $image;
        }
        [$w, $h] = [imagesx($image), imagesy($image)];
        $ratio = min(1, self::THUMB / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) round($w * $ratio)), max(1, (int) round($h * $ratio)));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        $this->write($relative, fn (string $p) => imagewebp($out, $p, 78));
        return $relative;
    }

    public function absolutePath(?string $relative): ?string
    {
        if ($relative === null || !preg_match('#^documents/\d{4}/\d{2}/[a-f0-9]{32}(\.bin|-t\.webp)$#', $relative)) {
            return null;
        }
        $path = $this->privateDir . '/' . $relative;
        return is_file($path) ? $path : null;
    }

    private function relativePart(int $uploadId): string
    {
        return 'documents/tmp/' . $uploadId . '.part';
    }

    private function partPath(int $uploadId): string
    {
        return $this->privateDir . '/' . $this->relativePart($uploadId);
    }

    private function write(string $relative, callable $writer): void
    {
        $path = $this->privateDir . '/' . $relative;
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Dossier des documents impossible à créer.');
        }
        if (!$writer($path)) {
            throw new \RuntimeException('Écriture du document impossible.');
        }
    }

    private function extension(string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, self::EXTENSIONS, true)) {
            throw $this->fail(self::MSG_TYPE);
        }
        return $ext;
    }

    private function cleanName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]/u', '', basename(str_replace('\\', '/', $name))) ?? '';
        $name = trim($name, " .\t");
        if ($name === '') {
            $name = 'fichier';
        }
        if (mb_strlen($name) > 160) {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr($name, 0, 159 - strlen($ext)) . '.' . $ext;
        }
        return $name;
    }

    private function cleanLabel(string $value, int $max, string $field, string $empty): string
    {
        $value = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $value) ?? '');
        if ($value === '') {
            throw new ValidationException([$field => $empty]);
        }
        return mb_substr($value, 0, $max);
    }

    private function nullableId(mixed $value): ?int
    {
        return $value !== null && (int) $value > 0 ? (int) $value : null;
    }

    private function fail(string $message): ValidationException
    {
        return new ValidationException(['file' => $message]);
    }
}
