<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Notifications\PushService;
use App\Modules\Notifications\WebPush;

final class PushTest extends IntegrationTestCase
{
    /** @var list<array<string,mixed>> */
    private array $sent = [];
    private int $reply = 201;

    private function service(): PushService
    {
        return new PushService($this->app->db(), $this->app->audit(), $this->app->logger(), 'mailto:test@kibarou.test', function (array $messages) {
            array_push($this->sent, ...$messages);
            return array_fill(0, count($messages), $this->reply);
        });
    }

    /** @return array<string,mixed> */
    private function subscription(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $ec = openssl_pkey_get_details($key)['ec'];
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => WebPush::b64u("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)), 'auth' => WebPush::b64u(random_bytes(16))]];
    }

    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public function testOnlyKnownPushServicesAreAccepted(): void
    {
        foreach (['https://fcm.googleapis.com/fcm/send/x', 'https://updates.push.services.mozilla.com/wpush/v2/x', 'https://web.push.apple.com/QF', 'https://wns2-par02p.notify.windows.com/w/?token=x'] as $ok) {
            $this->assertTrue(PushService::isAllowedEndpoint($ok), $ok);
        }
        foreach (['http://fcm.googleapis.com/x', 'https://fcm.googleapis.com.evil.com/x', 'https://evil.com/?fcm.googleapis.com', 'https://127.0.0.1/x', 'https://fcm.googleapis.com:8443/x',
            'https://user@fcm.googleapis.com/x', "https://fcm.googleapis.com/x\0y", "https://fcm.googleapis.com/x\r\nHost: evil", 'https://fcm.googleapis.com/a b', 'https://push.apple.com/x', 'file:///etc/passwd', 'https://evil.com#.push.apple.com'] as $bad) {
            $this->assertFalse(PushService::isAllowedEndpoint($bad), $bad);
        }
    }

    public function testSubscribeThroughApiAndInvalidInputRefused(): void
    {
        $this->createUser('a@kibarou.test');
        $this->login('a@kibarou.test', 'Motdepasse123');
        $r = $this->post('/api/push/subscribe', $this->subscription());
        $this->assertSame(200, $r->status, $r->body);
        $r = $this->post('/api/push/subscribe', $this->subscription('https://evil.com/collect'));
        $this->assertSame(422, $r->status);
        $page = $this->get('/profile/notifications');
        $this->assertStringContainsString('Appareil inconnu', $page->body, 'appareil listé (navigateur de test sans libellé connu)');
        $this->assertSame(1, (int) $this->app->db()->value('SELECT COUNT(*) FROM push_subscriptions'));
    }

    public function testChatMessageIsPushedOnceWithoutItsText(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $b = $this->createUser('b@kibarou.test', ['collaborateur'], 'Motdepasse123', ['first_name' => 'Awa', 'last_name' => 'Koné']);
        $this->service()->subscribe($a, $this->subscription(), 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile Safari/537.36');
        $cid = $this->app->chat()->directWith($this->u($b), $a);
        $this->app->chat()->send($this->u($b), $cid, 'Le béton arrive demain à 7 h');
        $this->assertTrue($this->app->notifier()->pushQueued());

        $this->assertSame(1, $this->service()->flush());
        $this->assertCount(1, $this->sent);
        $payload = json_decode($this->sent[0]['payload'], true);
        $this->assertSame('Nouveau message de Awa Koné', $payload['body']);
        $this->assertSame("/chat/$cid", $payload['url']);
        $this->assertStringNotContainsString('béton', $this->sent[0]['payload']);
        $this->assertSame(0, $this->service()->flush(), 'envoyée une seule fois');
        $this->assertNotNull($this->app->db()->value('SELECT last_success_at FROM push_subscriptions'));
        $this->assertSame('Android · Chrome', $this->app->db()->value('SELECT device_label FROM push_subscriptions'));
    }

    public function testResubscribingSameDeviceKeepsItsHistory(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $sub = $this->subscription();
        $this->service()->subscribe($a, $sub, '');
        $this->app->db()->run("UPDATE push_subscriptions SET created_at = '2026-01-01 08:00:00', last_success_at = '2026-01-02 08:00:00'");
        $this->service()->subscribe($a, $sub, '');
        $row = $this->app->db()->fetch('SELECT created_at, last_success_at FROM push_subscriptions');
        $this->assertSame(['2026-01-01 08:00:00', '2026-01-02 08:00:00'], [$row['created_at'], $row['last_success_at']]);
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'push.device_added'"));
    }

    public function testTestAlertReportsEachDevice(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $this->service()->subscribe($a, $this->subscription(), 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0');
        $this->assertSame([['device' => 'Android · Chrome', 'status' => 201, 'error' => '']], $this->service()->sendTest($a));
        $this->assertStringContainsString('Alerte de test', $this->sent[0]['payload']);
        $this->assertNotNull($this->app->db()->value('SELECT last_success_at FROM push_subscriptions'));
        $this->reply = 410;
        $this->assertSame(410, $this->service()->sendTest($a)[0]['status']);
        $this->assertSame([], $this->service()->sendTest($a), 'appareil expiré retiré');
    }

    /** Comme WhatsApp : une alerte à chaque message, mais une seule ligne dans la cloche par conversation. */
    public function testEveryMessageIsPushedButBellKeepsOneEntry(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $b = $this->createUser('b@kibarou.test', ['collaborateur'], 'Motdepasse123', ['first_name' => 'Awa', 'last_name' => 'Koné']);
        $c = $this->createUser('c@kibarou.test', ['collaborateur'], 'Motdepasse123', ['first_name' => 'Moussa', 'last_name' => 'Traoré']);
        $this->service()->subscribe($a, $this->subscription(), '');
        $cid = $this->app->chat()->createGroup($this->u($b), 'Chantier Pont', [$a, $c]);
        foreach ([[$b, 'un'], [$c, 'deux'], [$b, 'trois']] as [$from, $text]) {
            $this->app->chat()->send($this->u($from), $cid, $text);
            $this->service()->flush();
        }
        $this->assertCount(3, $this->sent, 'une alerte par message');
        $tags = array_map(static fn ($m) => json_decode($m['payload'], true)['tag'], $this->sent);
        $this->assertCount(1, array_unique($tags), 'même étiquette : le téléphone garde une seule entrée par conversation');
        $this->assertSame('Nouveau message de Moussa Traoré dans Chantier Pont', json_decode($this->sent[1]['payload'], true)['body']);
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'chat.message'", [$a]));
        $this->assertSame('Nouveau message de Awa Koné dans Chantier Pont', $this->app->db()->value("SELECT title FROM notifications WHERE user_id = ?", [$a]));
        foreach ($this->sent as $m) {
            $this->assertStringNotContainsString('trois', $m['payload']);
        }
    }

    public function testNoAlertWhileViewingButAlertAsSoonAsHidden(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $b = $this->createUser('b@kibarou.test');
        $this->service()->subscribe($a, $this->subscription(), '');
        $cid = $this->app->chat()->directWith($this->u($b), $a);
        $this->app->chat()->setViewing($a, $cid, true);
        $this->app->chat()->send($this->u($b), $cid, 'pendant la lecture');
        $this->service()->flush();
        $this->assertSame([], $this->sent, 'conversation affichée : pas d\'alerte');
        // Lu à l'instant puis écran verrouillé : l'alerte repart tout de suite (échange rapide au téléphone).
        $this->app->chat()->markRead($this->u($a), $cid, PHP_INT_MAX);
        $this->app->chat()->setViewing($a, $cid, false);
        $this->app->chat()->send($this->u($b), $cid, 'juste après');
        $this->service()->flush();
        $this->assertCount(1, $this->sent);
        // Page restée « affichée » mais plus d'interrogation depuis 30 s (onglet tué) : alerte.
        $this->app->db()->run('UPDATE conversation_members SET viewing_at = UTC_TIMESTAMP() - INTERVAL 30 SECOND WHERE user_id = ?', [$a]);
        $this->app->chat()->send($this->u($b), $cid, 'plus tard');
        $this->service()->flush();
        $this->assertCount(2, $this->sent);
    }

    public function testViewingSignalFromPagesAndBeacon(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $b = $this->createUser('b@kibarou.test');
        $cid = $this->app->chat()->directWith($this->u($b), $a);
        $viewing = fn () => $this->app->db()->value('SELECT viewing_at FROM conversation_members WHERE conversation_id = ? AND user_id = ?', [$cid, $a]);
        $this->login('a@kibarou.test', 'Motdepasse123');
        $this->get("/chat/$cid");
        $this->assertNotNull($viewing(), 'ouverture de la conversation');
        $this->post("/api/chat/conversations/$cid/viewing", ['on' => '0']);
        $this->assertNull($viewing(), 'masquée');
        $this->get('/api/chat/updates', ['since' => '0', 'open' => (string) $cid]);
        $this->assertNull($viewing(), 'interrogation d\'un onglet masqué');
        $this->get('/api/chat/updates', ['since' => '0', 'open' => (string) $cid, 'visible' => '1']);
        $this->assertNotNull($viewing(), 'interrogation de la page affichée');
    }

    public function testNoPushWhenAlertDisabledOrNoDevice(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $b = $this->createUser('b@kibarou.test');
        $this->app->notifier()->notify($a, 'chat.message', 'Sans appareil', '/chat/1');
        $this->service()->subscribe($a, $this->subscription(), '');
        $this->app->notifier()->savePreferences($a, ['email' => [], 'browser' => []]); // toutes les alertes décochées
        $this->app->notifier()->notify($a, 'chat.message', 'Alerte décochée', '/chat/1');
        $this->assertSame(0, (int) $this->app->db()->value("SELECT COUNT(*) FROM notifications WHERE push_status <> 'none'"));
        $this->assertSame(0, $this->service()->flush());
        $this->assertSame([], $this->sent);
        unset($b);
    }

    public function testGoneSubscriptionDeletedAndStaleNotificationSkipped(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $this->service()->subscribe($a, $this->subscription(), '');
        $old = $this->app->notifier()->notify($a, 'chat.message', 'Ancienne', '/chat/1');
        $this->app->db()->run('UPDATE notifications SET created_at = UTC_TIMESTAMP() - INTERVAL 20 MINUTE WHERE id = ?', [$old]);
        $this->app->notifier()->notify($a, 'chat.message', 'Récente', '/chat/2');
        $this->reply = 410;
        $this->assertSame(0, $this->service()->flush());
        $this->assertCount(1, $this->sent, 'la notification de plus de 15 minutes n\'est pas envoyée');
        $this->assertStringContainsString('Récente', $this->sent[0]['payload']);
        $this->assertSame(0, (int) $this->app->db()->value('SELECT COUNT(*) FROM push_subscriptions'), '410 : abonnement supprimé');
    }

    public function testSharedDeviceMovesToNewUserAndLogoutRemovesIt(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $b = $this->createUser('b@kibarou.test');
        $sub = $this->subscription();
        $this->service()->subscribe($a, $sub, '');
        $this->service()->subscribe($b, $sub, '');
        $this->assertSame([$b], array_map('intval', array_column($this->app->db()->fetchAll('SELECT user_id FROM push_subscriptions'), 'user_id')));

        $this->login('b@kibarou.test', 'Motdepasse123');
        $this->post('/logout', ['push_endpoint' => $sub['endpoint']]);
        $this->assertSame(0, (int) $this->app->db()->value('SELECT COUNT(*) FROM push_subscriptions'));
    }

    public function testAtMostTenDevicesAndRemovalLimitedToOwner(): void
    {
        $a = $this->createUser('a@kibarou.test');
        $b = $this->createUser('b@kibarou.test');
        for ($i = 0; $i < 12; $i++) {
            $this->service()->subscribe($a, $this->subscription("https://fcm.googleapis.com/fcm/send/$i"), '');
        }
        $this->assertSame(PushService::MAX_DEVICES, (int) $this->app->db()->value('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?', [$a]));
        $id = (int) $this->app->db()->value('SELECT MAX(id) FROM push_subscriptions');
        $this->service()->remove($b, $id);
        $this->assertSame(PushService::MAX_DEVICES, (int) $this->app->db()->value('SELECT COUNT(*) FROM push_subscriptions'), 'pas l\'appareil d\'un autre');
        $this->service()->remove($a, $id);
        $this->assertSame(PushService::MAX_DEVICES - 1, (int) $this->app->db()->value('SELECT COUNT(*) FROM push_subscriptions'));
    }
}
