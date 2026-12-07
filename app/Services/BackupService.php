<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Sauvegarde de la base en PHP pur (sans mysqldump, souvent indisponible sur un hébergement mutualisé) :
 * export SQL compressé puis chiffré (AES-256-GCM, clé de l'application), gardé dans storage/private/backups/.
 * Conservation : les 14 plus récentes, puis la plus récente de chaque semaine sur 8 semaines.
 */
final class BackupService
{
    public const KEEP_DAILY = 14;
    public const KEEP_WEEKS = 8;
    private const NAME = '/^kibarou-\d{8}-\d{6}\.sql\.gz\.kb$/';
    /** Tables dont seule la structure est sauvegardée : restaurer des sessions rouvrirait d'anciennes connexions. */
    private const STRUCTURE_ONLY = ['sessions'];

    public function __construct(
        private readonly Database $db,
        private readonly AppKey $key,
        private readonly string $dir,
        private readonly string $timezone,
    ) {
    }

    /** Sauvegarde complète ; renvoie le nom du fichier. */
    public function run(): string
    {
        if (!is_dir($this->dir) && !mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Dossier des sauvegardes impossible à créer.');
        }
        $name = 'kibarou-' . gmdate('Ymd-His') . '.sql.gz.kb';
        $tmp = $this->dir . '/.tmp-' . bin2hex(random_bytes(6)) . '.sql.gz';
        try {
            $gz = gzopen($tmp, 'wb6');
            if ($gz === false) {
                throw new \RuntimeException('Écriture de la sauvegarde impossible.');
            }
            $this->dump(static fn (string $sql) => gzwrite($gz, $sql));
            gzclose($gz);
            // shortcut: chiffrement en mémoire (base de quelques dizaines de Mo au plus) ; passer à un chiffrement par blocs si la base dépasse ~200 Mo.
            $data = $this->key->encrypt((string) file_get_contents($tmp), 'backup');
            if (file_put_contents($this->dir . '/' . $name, $data, LOCK_EX) !== strlen($data)) {
                @unlink($this->dir . '/' . $name);
                throw new \RuntimeException('Écriture de la sauvegarde incomplète (espace disque ?).');
            }
            @chmod($this->dir . '/' . $name, 0600);
        } finally {
            @unlink($tmp);
        }
        $this->rotate();
        return $name;
    }

    /** Écrit l'export SQL (une instruction se termine toujours par « ; » en fin de ligne). @param callable(string):mixed $write */
    public function dump(callable $write): void
    {
        $pdo = $this->db->pdo();
        $write("-- Kibarou Groupware : sauvegarde du " . gmdate('Y-m-d H:i:s') . " UTC\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n");
        foreach ($this->db->fetchAll("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values($row)[0];
            $create = $this->db->fetch("SHOW CREATE TABLE `$table`");
            $write("\nDROP TABLE IF EXISTS `$table`;\n" . $create['Create Table'] . ";\n");
            if (in_array($table, self::STRUCTURE_ONLY, true)) {
                continue;
            }
            for ($offset = 0; ; $offset += 500) {
                $rows = $this->db->fetchAll("SELECT * FROM `$table` ORDER BY 1 LIMIT 500 OFFSET $offset");
                if ($rows === []) {
                    break;
                }
                $cols = '`' . implode('`, `', array_keys($rows[0])) . '`';
                foreach (array_chunk($rows, 100) as $chunk) {
                    // PDO::quote échappe les retours à la ligne : chaque ligne de valeurs reste sur une seule ligne.
                    $values = array_map(static fn (array $r) => '(' . implode(', ', array_map(static fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $r)) . ')', $chunk);
                    $write("INSERT INTO `$table` ($cols) VALUES\n" . implode(",\n", $values) . ";\n");
                }
                if (count($rows) < 500) {
                    break;
                }
            }
        }
        $write("\nSET FOREIGN_KEY_CHECKS = 1;\n");
    }

    /** Contenu SQL en clair d'une sauvegarde. */
    public function decrypt(string $file): string
    {
        $sql = gzdecode($this->key->decrypt((string) file_get_contents($file), 'backup'));
        if ($sql === false) {
            throw new \RuntimeException('Sauvegarde illisible après déchiffrement.');
        }
        return $sql;
    }

    /** Restauration : remplace toutes les tables présentes dans la sauvegarde. @return int instructions exécutées */
    public function restore(string $file): int
    {
        $pdo = $this->db->pdo();
        $n = 0;
        $statement = '';
        foreach (preg_split('/\R/', $this->decrypt($file)) ?: [] as $line) {
            if ($statement === '' && (trim($line) === '' || str_starts_with($line, '--'))) {
                continue;
            }
            $statement .= $line . "\n";
            if (str_ends_with(rtrim($line), ';')) {
                $pdo->exec($statement);
                $statement = '';
                $n++;
            }
        }
        return $n;
    }

    /** @return list<array{name:string,size:int,created_at:string}> plus récentes d'abord */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->dir . '/kibarou-*.sql.gz.kb') ?: [] as $path) {
            $name = basename($path);
            if (preg_match(self::NAME, $name)) {
                $out[] = ['name' => $name, 'size' => (int) filesize($path), 'created_at' => gmdate('Y-m-d H:i:s', (int) filemtime($path))];
            }
        }
        usort($out, static fn ($a, $b) => strcmp($b['name'], $a['name']));
        return $out;
    }

    /** Chemin d'une sauvegarde par son nom (jamais un chemin fourni tel quel). */
    public function path(string $name): ?string
    {
        $path = $this->dir . '/' . $name;
        return preg_match(self::NAME, $name) && is_file($path) ? $path : null;
    }

    /** Garde les 14 plus récentes, puis une par semaine sur 8 semaines. @return int fichiers supprimés */
    public function rotate(): int
    {
        $weeks = [];
        $deleted = 0;
        $limit = gmdate('Ymd', time() - self::KEEP_WEEKS * 7 * 86400);
        foreach ($this->list() as $i => $b) {
            $day = substr($b['name'], 8, 8);
            $week = (new \DateTimeImmutable($day))->format('o-W');
            $keep = $i < self::KEEP_DAILY || ($day >= $limit && !isset($weeks[$week]));
            $weeks[$week] = true;
            if (!$keep && @unlink($this->dir . '/' . $b['name'])) {
                $deleted++;
            }
        }
        return $deleted;
    }

    /**
     * cron:run — une sauvegarde par nuit, après 2 h (heure locale), une seule tentative par jour.
     * @return string|null 'ok', 'failed' ou null (rien à faire)
     */
    public function nightly(): ?string
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone($this->timezone));
        if ((int) $now->format('G') < 2 || $this->setting('backup_last_attempt') === $now->format('Y-m-d')) {
            return null;
        }
        $this->saveSetting('backup_last_attempt', $now->format('Y-m-d'));
        try {
            $this->saveSetting('backup_last_ok', now_utc() . ' ' . $this->run());
            $this->saveSetting('backup_last_error', null);
            return 'ok';
        } catch (\Throwable $e) {
            $this->saveSetting('backup_last_error', now_utc() . ' ' . mb_substr($e->getMessage(), 0, 300));
            return 'failed';
        }
    }

    public function setting(string $key): ?string
    {
        $v = $this->db->value('SELECT `value` FROM settings WHERE `key` = ?', [$key]);
        return $v === null ? null : (string) $v;
    }

    public function saveSetting(string $key, ?string $value): void
    {
        $this->db->run(
            'INSERT INTO settings (`key`, `value`, updated_at) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_at = VALUES(updated_at)',
            [$key, $value],
        );
    }
}
