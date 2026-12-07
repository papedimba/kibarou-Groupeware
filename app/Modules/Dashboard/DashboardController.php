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
        $alerts = can('admin.access') ? $db->fetch(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE status = 'active' AND deleted_at IS NULL AND last_login_at IS NULL) AS never_logged,
                (SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND created_at > UTC_TIMESTAMP() - INTERVAL 24 HOUR) AS failed_logins,
                (SELECT COUNT(*) FROM mail_queue WHERE status = 'failed') AS failed_mails",
        ) : null;
        $uid = (int) $user['id'];
        $openTasks = can('tasks.use') ? array_values(array_filter($this->app->tasks()->list($uid, 'mine'), static fn ($t) => $t['status'] !== 'done')) : [];
        $today = can('calendar.use') ? $this->todayEvents($uid) : [];
        return $this->view('dashboard/index', [
            'currentPath' => '/',
            'alerts' => $alerts,
            'counters' => $this->counters($user, count($openTasks), count($today)),
            'today' => $today,
            'activity' => $db->fetchAll('SELECT id, type, title, url, created_at, read_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 6', [$uid]),
            'colleagues' => can('directory.view') ? $this->colleagues($user) : [],
            'myTasks' => array_slice($openTasks, 0, 5),
            'announcements' => can('announcements.view') ? $this->app->announcements()->forDashboard($user) : ['pending' => [], 'latest' => []],
            'contacts' => (new UserRepository($db))->adminContacts(),
            'team' => can('directory.view') ? $this->app->presence()->team($user) : [],
            'myStatus' => can('directory.view') ? ($this->app->presence()->current([(int) $user['id']])[(int) $user['id']] ?? null) : null,
        ]);
    }

    /**
     * Les 4 compteurs du bandeau (lien, icône, couleur), seulement pour les modules auxquels la personne a accès.
     * @param array<string,mixed> $user @return list<array{n:int,label:string,short:string,url:string,icon:string,tone:string}>
     */
    private function counters(array $user, int $tasks, int $events): array
    {
        $out = [];
        if (can('chat.use')) {
            $n = (new \App\Modules\Chat\ChatRepository($this->app->db()))->unreadTotal((int) $user['id']);
            $out[] = ['n' => $n, 'label' => $n > 1 ? 'Messages non lus' : 'Message non lu', 'short' => 'Messages', 'url' => '/chat', 'icon' => 'message-square', 'tone' => 'blue'];
        }
        if (can('calendar.use')) {
            $out[] = ['n' => $events, 'label' => 'Rendez-vous aujourd\'hui', 'short' => 'Agenda', 'url' => '/calendar', 'icon' => 'calendar-days', 'tone' => 'green'];
        }
        if (can('tasks.use')) {
            $out[] = ['n' => $tasks, 'label' => 'Tâches en cours', 'short' => 'Tâches', 'url' => '/tasks', 'icon' => 'list-checks', 'tone' => 'orange'];
        }
        if (can('workflows.use')) {
            $todo = $this->app->workflows()->todoCount($user);
            $out[] = $todo > 0
                ? ['n' => $todo, 'label' => 'Demandes à traiter', 'short' => 'À valider', 'url' => '/workflows?tab=todo', 'icon' => 'clipboard-check', 'tone' => 'violet']
                : ['n' => (int) $this->app->db()->value("SELECT COUNT(*) FROM wf_requests WHERE requester_id = ? AND status IN ('pending', 'returned')", [$user['id']]),
                    'label' => 'Mes demandes en cours', 'short' => 'Demandes', 'url' => '/workflows', 'icon' => 'clipboard-check', 'tone' => 'violet'];
        }
        return $out;
    }

    /** Mes rendez-vous du jour (heure locale), sans les annulés ni ceux que j'ai déclinés. @return list<array<string,mixed>> */
    private function todayEvents(int $userId): array
    {
        $events = $this->app->events();
        $day = new \DateTimeImmutable('today', $events->timezone());
        $rows = (new \App\Modules\Calendar\EventRepository($this->app->db()))->forUser(
            $userId,
            $events->toUtc($day->format('Y-m-d 00:00')),
            $events->toUtc($day->modify('+1 day')->format('Y-m-d 00:00')),
            $day->format('Y-m-d'),
            $day->format('Y-m-d'),
        );
        $out = [];
        foreach ($rows as $e) {
            if ($e['status'] === 'cancelled' || $e['response'] === 'declined') {
                continue;
            }
            $e['time'] = (int) $e['all_day'] ? 'Journée' : $events->toLocal((string) $e['start_at'])->format('H:i') . ' – ' . $events->toLocal((string) $e['end_at'])->format('H:i');
            $out[] = $e;
        }
        return $out;
    }

    /**
     * Collègues de mon service présents aujourd'hui : connectés, ou déclarés au bureau ou sur chantier.
     * @param array<string,mixed> $user @return list<array<string,mixed>>
     */
    private function colleagues(array $user): array
    {
        if ($user['department_id'] === null) {
            return [];
        }
        $rows = $this->app->db()->fetchAll(
            "SELECT u.id, u.first_name, u.last_name, u.avatar_path, p.title AS position FROM users u LEFT JOIN positions p ON p.id = u.position_id
             WHERE u.department_id = ? AND u.id <> ? AND u.status = 'active' AND u.deleted_at IS NULL ORDER BY u.first_name, u.last_name",
            [$user['department_id'], $user['id']],
        );
        $presence = $this->app->presence();
        $online = $presence->onlineIds();
        $status = $presence->current(array_map(static fn ($r) => (int) $r['id'], $rows));
        $out = [];
        foreach ($rows as $r) {
            $st = $status[(int) $r['id']] ?? null;
            $here = isset($online[(int) $r['id']]) || in_array($st['status'] ?? '', ['office', 'site'], true);
            if ($here) {
                $out[] = $r + ['online' => isset($online[(int) $r['id']]), 'status_label' => $st === null ? null : $st['label'] . ($st['site_label'] ? ' · ' . $st['site_label'] : '')];
            }
        }
        usort($out, static fn ($a, $b) => $b['online'] <=> $a['online']);
        return $out;
    }
}
