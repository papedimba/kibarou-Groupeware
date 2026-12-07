<?php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;

final class AdminController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $db = $this->app->db();
        $stats = $db->fetch(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'active') AS active_users,
                (SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND status = 'disabled') AS disabled_users,
                (SELECT COUNT(*) FROM departments WHERE is_active = 1) AS departments,
                (SELECT COUNT(DISTINCT user_id) FROM sessions WHERE user_id IS NOT NULL AND last_activity_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE) AS online_users,
                (SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND created_at > UTC_TIMESTAMP() - INTERVAL 24 HOUR) AS failed_logins_24h,
                (SELECT COUNT(*) FROM mail_queue WHERE status = 'failed') AS failed_mails,
                (SELECT COUNT(*) FROM mail_queue WHERE status = 'pending') AS pending_mails,
                (SELECT COALESCE(SUM(size), 0) FROM chat_attachments) AS chat_storage",
        );
        $cronLast = $db->value("SELECT `value` FROM settings WHERE `key` = 'cron_last_run'");
        return $this->view('admin/dashboard', [
            'currentPath' => '/admin',
            'stats' => $stats,
            'cronLast' => $cronLast,
            'chatStorageWarn' => (int) $stats['chat_storage'] > (int) $this->app->config('chat.storage_warn_mb', 2000) * 1024 * 1024,
            'docUsage' => array_values(array_filter($this->app->documents()->usage(), static fn ($s) => (int) $s['files'] > 0)),
            'recent' => can('audit.view') ? $this->auditRows(1, 10, [])->items : [],
            'checks' => (new \App\Services\SystemMonitor($this->app))->checks(),
        ]);
    }

    public function audit(Request $request): Response
    {
        $filters = ['action' => mb_substr($request->str('action'), 0, 100), 'user_id' => $request->int('user_id')];
        return $this->view('admin/audit', [
            'currentPath' => '/admin/audit',
            'logs' => $this->auditRows($request->int('page', 1), 50, $filters),
            'filters' => $filters,
        ]);
    }

    public function backups(Request $request): Response
    {
        $this->superAdminOnly();
        return $this->view('admin/backups', ['currentPath' => '/admin/backups', 'backups' => $this->app->backups()->list(),
            'lastError' => $this->app->backups()->setting('backup_last_error')]);
    }

    public function runBackup(Request $request): Response
    {
        $this->superAdminOnly();
        try {
            $name = $this->app->backups()->run();
        } catch (\Throwable $e) {
            $this->app->logger()->error('Sauvegarde manuelle : ' . $e->getMessage());
            return $this->redirect('/admin/backups', 'La sauvegarde a échoué : ' . $e->getMessage(), 'danger');
        }
        $this->app->audit()->log((int) $this->user()['id'], 'backup.created', null, null, ['file' => $name]);
        return $this->redirect('/admin/backups', 'Sauvegarde créée.');
    }

    /** Téléchargement d'une sauvegarde ou de la clé : mot de passe (et code si 2FA) redemandés, noté au journal d'audit. */
    public function downloadBackup(Request $request): Response
    {
        $this->superAdminOnly();
        $user = $this->user();
        $error = $this->app->auth()->reauth($user, (string) $request->input('password', ''), $request->ip(), true, $request->str('code'));
        if ($error !== null) {
            $this->app->audit()->log((int) $user['id'], 'backup.download_refused', null, null, []);
            return $this->redirect('/admin/backups', $error, 'danger');
        }
        $response = new Response();
        $response->headers['Content-Type'] = 'application/octet-stream';
        $response->headers['Cache-Control'] = 'no-store';
        if ($request->str('what') === 'key') {
            $this->app->audit()->log((int) $user['id'], 'backup.key_downloaded', null, null, []);
            $response->body = bin2hex($this->app->appKey()->master()) . "\n";
            $response->headers['Content-Disposition'] = 'attachment; filename="kibarou-app.key"';
            return $response;
        }
        $name = $request->str('name');
        $path = $this->app->backups()->path($name) ?? throw new HttpException(404);
        $this->app->audit()->log((int) $user['id'], 'backup.downloaded', null, null, ['file' => $name]);
        $response->file = $path;
        $response->headers['Content-Disposition'] = 'attachment; filename="' . $name . '"';
        return $response;
    }

    /** La permission backups.manage pourrait être donnée à un autre rôle : les sauvegardes restent au super administrateur. */
    private function superAdminOnly(): void
    {
        if (!$this->app->rbac()->hasRole($this->user(), 'super_admin')) {
            throw new HttpException(403);
        }
    }

    /** @param array{action?:string,user_id?:int} $filters */
    private function auditRows(int $page, int $perPage, array $filters): Paginator
    {
        $where = ['1 = 1'];
        $params = [];
        if (($filters['action'] ?? '') !== '') {
            $where[] = 'a.action = ?';
            $params[] = $filters['action'];
        }
        if (($filters['user_id'] ?? 0) > 0) {
            $where[] = 'a.user_id = ?';
            $params[] = $filters['user_id'];
        }
        $sql = implode(' AND ', $where);
        $db = $this->app->db();
        $total = (int) $db->value("SELECT COUNT(*) FROM audit_logs a WHERE $sql", $params);
        $items = $db->fetchAll(
            "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                    COALESCE(CONCAT(t.first_name, ' ', t.last_name), r.name, d.name, p.title) AS target_name
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             LEFT JOIN users t ON a.entity_type = 'user' AND t.id = a.entity_id
             LEFT JOIN roles r ON a.entity_type = 'role' AND r.id = a.entity_id
             LEFT JOIN departments d ON a.entity_type = 'department' AND d.id = a.entity_id
             LEFT JOIN positions p ON a.entity_type = 'position' AND p.id = a.entity_id
             WHERE $sql ORDER BY a.id DESC LIMIT $perPage OFFSET " . Paginator::offset($page, $perPage),
            $params,
        );
        return new Paginator($items, $total, max(1, $page), $perPage);
    }
}
