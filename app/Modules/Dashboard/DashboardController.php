<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Users\UserRepository;

final class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user();
        $db = $this->app->db();
        // L'accueil est la page la plus vue : c'est ici qu'on remarque une tâche planifiée arrêtée (elle ne peut pas le signaler elle-même).
        try {
            (new \App\Services\SystemMonitor($this->app))->alertIfCronLate();
        } catch (\Throwable $e) {
            $this->app->logger()->error('Alerte CRON : ' . $e->getMessage());
        }
        $me = $db->fetch(
            "SELECT d.name AS department, p.title AS position, CONCAT(m.first_name, ' ', m.last_name) AS manager
             FROM users u
             LEFT JOIN departments d ON d.id = u.department_id
             LEFT JOIN positions p ON p.id = u.position_id
             LEFT JOIN users m ON m.id = u.manager_id AND m.deleted_at IS NULL
             WHERE u.id = ?",
            [$user['id']],
        );
        $alerts = can('admin.access') ? $db->fetch(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE status = 'active' AND deleted_at IS NULL AND last_login_at IS NULL) AS never_logged,
                (SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND created_at > UTC_TIMESTAMP() - INTERVAL 24 HOUR) AS failed_logins,
                (SELECT COUNT(*) FROM mail_queue WHERE status = 'failed') AS failed_mails",
        ) : null;
        return $this->view('dashboard/index', [
            'currentPath' => '/',
            'me' => $me,
            'alerts' => $alerts,
            'myTasks' => can('tasks.use') ? $this->app->tasks()->myOpen((int) $user['id'], 5) : [],
            'announcements' => can('announcements.view') ? $this->app->announcements()->forDashboard($user) : ['pending' => [], 'latest' => []],
            'contacts' => (new UserRepository($db))->adminContacts(),
            'team' => can('directory.view') ? $this->app->presence()->team($user) : [],
            'myStatus' => can('directory.view') ? ($this->app->presence()->current([(int) $user['id']])[(int) $user['id']] ?? null) : null,
        ]);
    }
}
