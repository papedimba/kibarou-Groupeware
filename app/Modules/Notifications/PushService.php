<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Core\Database;
use App\Core\Logger;
use App\Core\ValidationException;
use App\Services\AuditLogger;

/**
 * Appareils abonnés aux notifications push et envoi de la file (notifications.push_status = 'pending').
 * Le contenu envoyé se limite au titre de la notification et à son lien : jamais le texte d'un message.
 */
final class PushService
{
    public const MAX_DEVICES = 10;
    public const MAX_AGE_MINUTES = 15;
    /** Services push des navigateurs : le serveur n'envoie jamais ailleurs (pas de SSRF). */
    private const EXACT_HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com'];
    private const HOST_SUFFIXES = ['.push.apple.com', '.notify.windows.com'];

    private ?WebPush $webPush = null;

    /** @param (\Closure(list<array<string,mixed>>):list<int>)|null $sender remplace l'envoi réseau (tests) */
    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit,
        private readonly Logger $logger,
        private readonly string $subject,
        private readonly ?\Closure $sender = null,
    ) {
    }

    public static function isAllowedEndpoint(string $endpoint): bool
    {
        // Caractères imprimables seulement : un octet nul ou un saut de ligne ferait échouer curl pour tout le lot.
        if (strlen($endpoint) > 500 || preg_match('~^[\x21-\x7e]+$~', $endpoint) !== 1) {
            return false;
        }
        $p = parse_url($endpoint);
        if (($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass']) || (isset($p['port']) && $p['port'] !== 443)) {
            return false;
        }
        $host = strtolower((string) ($p['host'] ?? ''));
        if (in_array($host, self::EXACT_HOSTS, true)) {
            return true;
        }
        foreach (self::HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix) && preg_match('/^[a-z0-9.-]+$/', $host)) {
                return true;
            }
        }
        return false;
    }

    /** Clé publique VAPID donnée au navigateur pour s'abonner. */
    public function publicKey(): string
    {
        return $this->webPush()->publicKey();
    }

    /** @param array<string,mixed> $input endpoint, keys[p256dh], keys[auth] (format PushSubscription.toJSON()) */
    public function subscribe(int $userId, array $input, string $userAgent): void
    {
        $endpoint = (string) ($input['endpoint'] ?? '');
        $keys = is_array($input['keys'] ?? null) ? $input['keys'] : [];
        $p256dh = (string) ($keys['p256dh'] ?? '');
        $auth = (string) ($keys['auth'] ?? '');
        $rawKey = WebPush::b64uDecode($p256dh);
        if (!self::isAllowedEndpoint($endpoint) || strlen($rawKey) !== 65 || $rawKey[0] !== "\x04" || strlen(WebPush::b64uDecode($auth)) !== 16) {
            throw new ValidationException(['endpoint' => 'Abonnement aux alertes invalide.']);
        }
        $hash = hash('sha256', $endpoint);
        $known = $this->db->fetch('SELECT user_id, p256dh, auth FROM push_subscriptions WHERE endpoint_hash = ?', [$hash]);
        if ($known !== null && (int) $known['user_id'] === $userId && $known['p256dh'] === $p256dh && $known['auth'] === $auth) {
            return; // même appareil, rien de nouveau : on garde sa date d'ajout et sa dernière réception
        }
        $this->db->transaction(function () use ($userId, $endpoint, $hash, $p256dh, $auth, $userAgent) {
            // Appareil déjà connu (éventuellement pour une autre personne) : il passe à la personne connectée.
            $this->db->run('DELETE FROM push_subscriptions WHERE endpoint_hash = ?', [$hash]);
            $this->db->insert('push_subscriptions', [
                'user_id' => $userId,
                'endpoint' => $endpoint,
                'endpoint_hash' => $hash,
                'p256dh' => $p256dh,
                'auth' => $auth,
                'device_label' => mb_substr(device_label($userAgent), 0, 100),
                'created_at' => now_utc(),
            ]);
            $ids = array_map('intval', array_column($this->db->fetchAll(
                'SELECT id FROM push_subscriptions WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1000 OFFSET ' . self::MAX_DEVICES,
                [$userId],
            ), 'id'));
            if ($ids !== []) {
                $this->db->run('DELETE FROM push_subscriptions WHERE id IN (' . implode(',', $ids) . ')');
            }
        });
        if ($known === null || (int) $known['user_id'] !== $userId) {
            $this->audit->log($userId, 'push.device_added', 'user', $userId);
        }
    }

    /** Désabonnement de l'appareil courant (bouton « Désactiver », déconnexion). */
    public function unsubscribe(int $userId, string $endpoint): void
    {
        $n = $this->db->run('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND user_id = ?', [hash('sha256', $endpoint), $userId])->rowCount();
        if ($n > 0) {
            $this->audit->log($userId, 'push.device_removed', 'user', $userId);
        }
    }

    public function remove(int $userId, int $id): void
    {
        $n = $this->db->run('DELETE FROM push_subscriptions WHERE id = ? AND user_id = ?', [$id, $userId])->rowCount();
        if ($n > 0) {
            $this->audit->log($userId, 'push.device_removed', 'user', $userId);
        }
    }

    /** @return list<array<string,mixed>> */
    public function devices(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT id, device_label, created_at, last_success_at FROM push_subscriptions WHERE user_id = ? ORDER BY created_at DESC, id DESC',
            [$userId],
        );
    }

    /**
     * Envoie les notifications en attente. Chaque notification est réservée avant l'envoi (au plus une fois,
     * même si l'envoi après réponse et le CRON tournent en même temps) ; une notification trop ancienne n'est plus envoyée.
     * @return int nombre d'envois acceptés par les services push
     */
    public function flush(int $limit = 200): int
    {
        $this->db->run(
            "UPDATE notifications SET push_status = 'sent' WHERE push_status = 'pending' AND created_at < UTC_TIMESTAMP() - INTERVAL " . self::MAX_AGE_MINUTES . ' MINUTE',
        );
        $pending = $this->db->fetchAll(
            "SELECT id, user_id, type, title, url FROM notifications WHERE push_status = 'pending' ORDER BY id LIMIT " . max(1, $limit),
        );
        $messages = [];
        $targets = [];
        foreach ($pending as $n) {
            if ($this->db->run("UPDATE notifications SET push_status = 'sent' WHERE id = ? AND push_status = 'pending'", [$n['id']])->rowCount() !== 1) {
                continue; // déjà pris par une autre exécution
            }
            $payload = (string) json_encode([
                'title' => 'Kibarou Groupware',
                'body' => (string) $n['title'],
                'url' => $n['url'] !== null ? (string) $n['url'] : '/notifications',
                'tag' => 'kb-' . $n['id'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ($this->db->fetchAll('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE user_id = ?', [$n['user_id']]) as $s) {
                $messages[] = [
                    'endpoint' => (string) $s['endpoint'],
                    'p256dh' => (string) $s['p256dh'],
                    'auth' => (string) $s['auth'],
                    'payload' => $payload,
                    'ttl' => 3600,
                    'urgency' => $n['type'] === 'calendar.reminder' ? 'high' : 'normal',
                ];
                $targets[] = (int) $s['id'];
            }
        }
        if ($messages === []) {
            return 0;
        }
        return count(array_filter($this->deliver($messages, $targets), static fn (int $s) => $s >= 200 && $s < 300));
    }

    /**
     * Alerte de test vers tous les appareils de la personne, envoyée tout de suite (diagnostic).
     * @return list<array{device:string,status:int,error:string}>
     */
    public function sendTest(int $userId): array
    {
        $subs = $this->db->fetchAll('SELECT id, endpoint, p256dh, auth, device_label FROM push_subscriptions WHERE user_id = ? ORDER BY id', [$userId]);
        $payload = (string) json_encode(['title' => 'Kibarou Groupware', 'body' => 'Alerte de test : les notifications fonctionnent sur cet appareil.', 'url' => '/profile/notifications', 'tag' => 'kb-test'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $messages = array_map(static fn ($s) => ['endpoint' => (string) $s['endpoint'], 'p256dh' => (string) $s['p256dh'], 'auth' => (string) $s['auth'], 'payload' => $payload, 'ttl' => 600, 'urgency' => 'high'], $subs);
        $statuses = $messages === [] ? [] : $this->deliver($messages, array_map('intval', array_column($subs, 'id')));
        $out = [];
        foreach ($subs as $i => $s) {
            $out[] = ['device' => (string) $s['device_label'], 'status' => $statuses[$i] ?? 0, 'error' => $this->webPush?->errors[$i] ?? ''];
        }
        return $out;
    }

    /**
     * Envoie et tient la liste des appareils à jour (réussite datée, abonnement expiré supprimé, refus journalisé).
     * @param list<array<string,mixed>> $messages @param list<int> $targets id d'abonnement de chaque message
     * @return list<int>
     */
    private function deliver(array $messages, array $targets): array
    {
        $statuses = $this->sender !== null ? ($this->sender)($messages) : $this->webPush()->send($messages);
        foreach ($statuses as $i => $status) {
            if ($status >= 200 && $status < 300) {
                $this->db->run('UPDATE push_subscriptions SET last_success_at = UTC_TIMESTAMP() WHERE id = ?', [$targets[$i]]);
            } elseif ($status === 404 || $status === 410) {
                $this->db->run('DELETE FROM push_subscriptions WHERE id = ?', [$targets[$i]]); // abonnement expiré ou retiré
            } else {
                $this->logger->error('Envoi push refusé', [
                    'status' => $status,
                    'host' => parse_url($messages[$i]['endpoint'], PHP_URL_HOST),
                    'error' => $this->webPush?->errors[$i] ?? '',
                ]);
            }
        }
        return $statuses;
    }

    /** Clés VAPID créées au premier besoin et conservées dans `settings`. */
    private function webPush(): WebPush
    {
        if ($this->webPush !== null) {
            return $this->webPush;
        }
        $get = fn () => $this->db->fetch("SELECT
            (SELECT `value` FROM settings WHERE `key` = 'push_vapid_public') AS pub,
            (SELECT `value` FROM settings WHERE `key` = 'push_vapid_private') AS priv");
        $row = $get();
        if (empty($row['pub']) || empty($row['priv'])) {
            $keys = WebPush::generateKeys();
            // INSERT IGNORE : si deux requêtes créent des clés en même temps, la première gagne et l'autre la relit.
            $this->db->transaction(function () use ($keys) {
                $this->db->run("INSERT IGNORE INTO settings (`key`, `value`, updated_at) VALUES ('push_vapid_public', ?, UTC_TIMESTAMP())", [$keys['public']]);
                $this->db->run("INSERT IGNORE INTO settings (`key`, `value`, updated_at) VALUES ('push_vapid_private', ?, UTC_TIMESTAMP())", [$keys['private']]);
            });
            $row = $get();
        }
        return $this->webPush = new WebPush((string) $row['pub'], (string) $row['priv'], $this->subject);
    }
}
