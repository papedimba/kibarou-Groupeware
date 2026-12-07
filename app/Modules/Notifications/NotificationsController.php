<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;

final class NotificationsController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): Response
    {
        $userId = (int) $this->user()['id'];
        $page = max(1, $request->int('page', 1));
        $db = $this->app->db();
        $items = $db->fetchAll(
            'SELECT id, title, body, url, created_at, read_at FROM notifications WHERE user_id = ?
             ORDER BY id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . Paginator::offset($page, self::PER_PAGE),
            [$userId],
        );
        $total = (int) $db->value('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$userId]);
        return $this->view('notifications/index', [
            'currentPath' => '/notifications',
            'items' => new Paginator($items, $total, $page, self::PER_PAGE),
        ]);
    }

    /** Interrogation légère : non-lues plus récentes que ?since=, au plus 10. */
    public function poll(Request $request): Response
    {
        $userId = (int) $this->user()['id'];
        $prefs = $this->app->notifier()->preferences($userId);
        $rows = $this->app->db()->fetchAll(
            'SELECT id, type, title, url FROM notifications WHERE user_id = ? AND read_at IS NULL AND id > ? ORDER BY id LIMIT 10',
            [$userId, max(0, $request->int('since'))],
        );
        return Response::json([
            'unread' => $this->app->notifier()->unreadCount($userId),
            'chat_unread' => $this->app->rbac()->can($this->user(), 'chat.use') ? (new \App\Modules\Chat\ChatRepository($this->app->db()))->unreadTotal($userId) : 0,
            'mail_unread' => (int) $this->app->webmail()->unread($this->user()),
            'items' => array_map(static fn ($r) => [
                'id' => (int) $r['id'],
                'title' => (string) $r['title'],
                'url' => $r['url'] !== null ? url((string) $r['url']) : null,
                'alert' => (bool) ($prefs[$r['type']]['browser'] ?? false),
            ], $rows),
        ]);
    }

    public function preferences(Request $request): Response
    {
        return $this->view('notifications/preferences', [
            'currentPath' => '/profile/notifications',
            'prefs' => $this->app->notifier()->preferences((int) $this->user()['id']),
            'devices' => $this->app->push()->devices((int) $this->user()['id']),
            'vapidKey' => $this->app->push()->publicKey(),
        ]);
    }

    public function savePreferences(Request $request): Response
    {
        $this->app->notifier()->savePreferences((int) $this->user()['id'], $request->post);
        return $this->redirect('/profile/notifications', 'Préférences enregistrées.');
    }

    /** Abonnement push de l'appareil courant (PushSubscription.toJSON() envoyé en formulaire). */
    public function pushSubscribe(Request $request): Response
    {
        $this->app->push()->subscribe((int) $this->user()['id'], $request->post, $request->userAgent());
        return Response::json(['ok' => true]);
    }

    public function pushUnsubscribe(Request $request): Response
    {
        $this->app->push()->unsubscribe((int) $this->user()['id'], $request->str('endpoint'));
        return Response::json(['ok' => true]);
    }

    /** Diagnostic : envoie une alerte de test à mes appareils et affiche la réponse de chaque service push. */
    public function pushTest(Request $request): Response
    {
        $results = $this->app->push()->sendTest((int) $this->user()['id']);
        if ($results === []) {
            return $this->redirect('/profile/notifications', 'Aucun appareil n\'est enregistré : activez d\'abord les alertes sur cet appareil.', 'danger');
        }
        $lines = [];
        $allOk = true;
        foreach ($results as $r) {
            $ok = $r['status'] >= 200 && $r['status'] < 300;
            $allOk = $allOk && $ok;
            $lines[] = $r['device'] . ' : ' . match (true) {
                $ok => 'acceptée par le service push, elle doit s\'afficher dans quelques secondes (sinon, autorisez les notifications de Chrome dans les réglages du téléphone)',
                $r['status'] === 0 => 'le serveur n\'a pas pu joindre le service push' . ($r['error'] !== '' ? ' (' . $r['error'] . ')' : '') . ' ; l\'hébergeur bloque peut-être les connexions sortantes',
                $r['status'] === 404 || $r['status'] === 410 => 'abonnement expiré, appareil retiré : réactivez les alertes sur cet appareil',
                default => 'refusée par le service push (code ' . $r['status'] . ($r['error'] !== '' ? ' : ' . $r['error'] : '') . ')',
            };
        }
        return $this->redirect('/profile/notifications', 'Alerte de test — ' . implode(' ; ', $lines) . '.', $allOk ? 'success' : 'danger');
    }

    public function removeDevice(Request $request): Response
    {
        $this->app->push()->remove((int) $this->user()['id'], $this->id($request));
        return $this->redirect('/profile/notifications', 'Appareil retiré : il ne recevra plus d\'alertes.');
    }

    /** Marque lue puis ouvre la page concernée. Seul le destinataire y a accès. */
    public function open(Request $request): Response
    {
        $row = $this->app->db()->fetch(
            'SELECT id, url FROM notifications WHERE id = ? AND user_id = ?',
            [$this->id($request), $this->user()['id']],
        ) ?? throw new HttpException(404);
        $this->app->db()->run('UPDATE notifications SET read_at = COALESCE(read_at, UTC_TIMESTAMP()) WHERE id = ?', [$row['id']]);
        return $this->redirect($row['url'] !== null ? (string) $row['url'] : '/notifications');
    }

    public function readAll(Request $request): Response
    {
        $this->app->db()->run('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE user_id = ? AND read_at IS NULL', [$this->user()['id']]);
        return $this->redirect('/notifications', 'Toutes vos notifications sont marquées comme lues.');
    }
}
