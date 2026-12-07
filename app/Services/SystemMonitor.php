<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;

/**
 * État du système (page d'administration) et alertes email aux super administrateurs :
 * tâche planifiée arrêtée depuis plus d'une heure, sauvegarde de la nuit en échec. Au plus une alerte par jour et par problème.
 */
final class SystemMonitor
{
    public const CRON_LATE_MINUTES = 60;

    public function __construct(private readonly App $app)
    {
    }

    /**
     * Contrôles affichés sur la page d'administration.
     * @return list<array{label:string,status:string,detail:string}> status : ok | warn | danger | info
     */
    public function checks(): array
    {
        $db = $this->app->db();
        $backups = $this->app->backups();
        $out = [];

        $cron = $backups->setting('cron_last_run');
        $age = $cron === null ? null : (int) ((time() - strtotime($cron . ' UTC')) / 60);
        $out[] = ['label' => 'Tâche planifiée (CRON)', 'status' => $age !== null && $age <= 15 ? 'ok' : ($age !== null && $age <= self::CRON_LATE_MINUTES ? 'warn' : 'danger'),
            'detail' => $cron === null ? 'Jamais exécutée : les emails, rappels et sauvegardes ne partent pas.' : 'Dernier passage il y a ' . $age . ' min (' . format_date($cron) . ').'];

        $ok = $backups->setting('backup_last_ok');
        $err = $backups->setting('backup_last_error');
        $okAt = $ok !== null ? substr($ok, 0, 19) : null;
        $fresh = $okAt !== null && strtotime($okAt . ' UTC') > time() - 30 * 3600;
        $out[] = ['label' => 'Sauvegarde de la base', 'status' => $err !== null ? 'danger' : ($fresh ? 'ok' : 'warn'),
            'detail' => ($okAt !== null ? 'Dernière réussie le ' . format_date($okAt) . '. ' : 'Aucune sauvegarde réussie. ')
                . ($err !== null ? 'Dernier échec : ' . substr($err, 20) : '') . ' ' . count($backups->list()) . ' fichier(s) conservé(s).'];
        $out[] = ['label' => 'Clé de chiffrement', 'status' => 'info',
            'detail' => \App\Core\Env::get('APP_KEY', '') !== '' ? 'APP_KEY définie dans .env : gardez-en une copie hors du serveur.'
                : 'Clé dans storage/private/app.key : copiez ce fichier hors du serveur, sans lui les sauvegardes sont illisibles.'];

        $mail = $db->fetch("SELECT SUM(status = 'pending') AS pending, SUM(status = 'failed' AND created_at > UTC_TIMESTAMP() - INTERVAL 1 DAY) AS failed FROM mail_queue");
        $out[] = ['label' => 'Emails', 'status' => (int) $mail['failed'] > 0 ? 'warn' : 'ok',
            'detail' => (int) $mail['pending'] . ' en attente, ' . (int) $mail['failed'] . ' en échec sur 24 h.'];

        $files = array_map('basename', glob((string) $this->app->config('paths.migrations') . '/*.sql') ?: []);
        $done = array_column($db->fetchAll('SELECT name FROM migrations'), 'name');
        $missing = array_diff(array_map(static fn ($f) => substr($f, 0, -4), $files), $done);
        $out[] = ['label' => 'Base de données', 'status' => $missing === [] ? 'ok' : 'danger',
            'detail' => $missing === [] ? 'À jour (' . end($done) . ').' : 'Mise à jour SQL manquante : ' . implode(', ', $missing) . '.'];

        // Webmail (lot 14) : noms des variables manquantes seulement, jamais leurs valeurs.
        $w = (array) $this->app->config('webmail');
        $missing = array_keys(array_filter(['WEBMAIL_URL' => 'url', 'WEBMAIL_DOMAIN' => 'domain', 'CPANEL_URL' => 'cpanel_url', 'CPANEL_USER' => 'cpanel_user', 'CPANEL_TOKEN' => 'cpanel_token'],
            static fn ($k) => trim((string) ($w[$k] ?? '')) === ''));
        $base = array_intersect($missing, ['WEBMAIL_URL', 'WEBMAIL_DOMAIN']);
        $out[] = ['label' => 'Webmail', 'status' => $missing === [] ? 'ok' : ($base === [] ? 'warn' : 'info'),
            'detail' => match (true) {
                $missing === [] => 'Connexion directe configurée (' . $this->app->webmail()->url() . ', boîtes @' . $this->app->webmail()->domain() . '). '
                    . ($this->app->webmail()->counterReady() ? 'Compteur de mails non lus actif.' : 'Compteur de mails non lus indisponible : dossier mail illisible (WEBMAIL_MAILDIR).'),
                $base !== [] => 'Tuile masquée : ' . implode(', ', $base) . ' absent(s) du fichier .env.',
                default => 'Lien simple (mot de passe demandé) : ' . implode(', ', $missing) . ' absent(s) ou vide(s) dans le fichier .env.',
            }];

        $https = str_starts_with((string) $this->app->config('app.url'), 'https://');
        $debug = (bool) $this->app->config('app.debug');
        $out[] = ['label' => 'Réglages de sécurité', 'status' => $https && !$debug ? 'ok' : 'danger',
            'detail' => ($debug ? 'APP_DEBUG est activé : à désactiver en production. ' : 'Mode debug désactivé. ') . ($https ? 'Adresse en HTTPS.' : 'APP_URL n\'est pas en HTTPS.')];

        $exts = array_filter(['openssl', 'zlib', 'gd', 'pdo_mysql', 'mbstring', 'fileinfo', 'curl'], static fn ($e) => !extension_loaded($e));
        $out[] = ['label' => 'PHP', 'status' => $exts === [] ? 'ok' : 'warn', 'detail' => 'Version ' . PHP_VERSION . ($exts === [] ? '.' : ' ; extensions manquantes : ' . implode(', ', $exts) . '.')];

        $storage = (string) $this->app->config('paths.storage') . '/private';
        $sizes = [];
        foreach (glob($storage . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $sizes[] = basename($dir) . ' ' . format_bytes($this->size($dir));
        }
        $free = @disk_free_space($storage);
        $out[] = ['label' => 'Espace disque', 'status' => $free !== false && $free < 500 * 1024 * 1024 ? 'warn' : 'info',
            'detail' => 'Fichiers : ' . implode(', ', $sizes) . ($free !== false ? ' ; libre sur le serveur : ' . format_bytes((int) $free) . ' (le quota de l\'hébergement peut être plus bas).' : '.')];

        $no2fa = $db->fetchAll(
            "SELECT DISTINCT CONCAT(u.first_name, ' ', u.last_name) AS name FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
             WHERE r.slug IN ('super_admin', 'admin') AND u.status = 'active' AND u.deleted_at IS NULL AND u.totp_enabled_at IS NULL ORDER BY name",
        );
        $out[] = ['label' => 'Double authentification des administrateurs', 'status' => $no2fa === [] ? 'ok' : 'info',
            'detail' => $no2fa === [] ? 'Activée pour tous les administrateurs.' : 'Recommandée, pas encore activée par : ' . implode(', ', array_column($no2fa, 'name')) . '.'];
        return $out;
    }

    /** Appelé à l'affichage de l'accueil : la tâche planifiée ne peut pas signaler son propre arrêt. Envoi direct (la file d'emails dépend du CRON). */
    public function alertIfCronLate(): bool
    {
        $last = $this->app->backups()->setting('cron_last_run');
        if ($last === null || strtotime($last . ' UTC') > time() - self::CRON_LATE_MINUTES * 60 || !$this->claim('alert_cron_late')) {
            return false;
        }
        $mailer = new Mailer((array) $this->app->config('mail'), (string) $this->app->config('paths.storage') . '/logs');
        foreach ($this->superAdmins() as $email) {
            try {
                $mailer->send($email, 'Kibarou Groupware : la tâche planifiée est arrêtée',
                    "La tâche planifiée (CRON) ne s'est pas exécutée depuis le " . format_date($last) . ".\n"
                    . "Tant qu'elle est arrêtée : pas d'emails, de rappels, de relances ni de sauvegarde.\n\n"
                    . "Vérifiez la tâche CRON dans cPanel (voir docs/DEPLOYMENT.md) puis la page Administration : " . rtrim((string) $this->app->config('app.url'), '/') . "/admin\n");
            } catch (\Throwable $e) {
                $this->app->logger()->error('Alerte CRON non envoyée : ' . $e->getMessage());
            }
        }
        return true;
    }

    /** Sauvegarde de la nuit en échec : email aux super administrateurs (par la file, le CRON tourne). */
    public function alertBackupFailed(string $error): void
    {
        if (!$this->claim('alert_backup_failed')) {
            return;
        }
        foreach ($this->superAdmins() as $email) {
            $this->app->mailQueue()->push($email, 'Kibarou Groupware : la sauvegarde de la nuit a échoué',
                "La sauvegarde automatique de la base a échoué : " . $error . "\n\nVérifiez l'espace disque de l'hébergement, puis lancez une sauvegarde depuis Administration › Sauvegardes : "
                . rtrim((string) $this->app->config('app.url'), '/') . "/admin/backups\n");
        }
    }

    /** Une alerte par jour (UTC) et par problème, même si plusieurs requêtes arrivent en même temps. */
    private function claim(string $key): bool
    {
        $today = gmdate('Y-m-d');
        $db = $this->app->db();
        $db->run("INSERT IGNORE INTO settings (`key`, `value`, updated_at) VALUES (?, '', UTC_TIMESTAMP())", [$key]);
        return $db->run('UPDATE settings SET `value` = ?, updated_at = UTC_TIMESTAMP() WHERE `key` = ? AND `value` <> ?', [$today, $key, $today])->rowCount() === 1;
    }

    /** @return list<string> */
    private function superAdmins(): array
    {
        return array_column($this->app->db()->fetchAll(
            "SELECT u.email FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
             WHERE r.slug = 'super_admin' AND u.status = 'active' AND u.deleted_at IS NULL",
        ), 'email');
    }

    private function size(string $dir): int
    {
        $total = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $total += $f->getSize();
        }
        return $total;
    }
}
