<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Announcements\AnnouncementService;

final class AnnouncementServiceTest extends IntegrationTestCase
{
    private AnnouncementService $ann;
    private int $travaux;
    private int $chantier;
    private int $etudes;
    private int $chef;
    private int $ouvrier;
    private int $etude;
    private int $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->app->db();
        $this->ann = $this->app->announcements();
        $dep = fn (string $n, ?int $parent = null) => $db->insert('departments', ['name' => $n, 'parent_id' => $parent, 'is_active' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $this->travaux = $dep('Travaux');
        $this->chantier = $dep('Chantier Sotuba', $this->travaux);
        $this->etudes = $dep('Études');
        $this->chef = $this->createUser('chef@kibarou.test', ['chef_service'], 'Motdepasse123', ['department_id' => $this->travaux]);
        $db->update('departments', ['manager_user_id' => $this->chef], ['id' => $this->travaux]);
        $this->ouvrier = $this->createUser('ouvrier@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $this->chantier]);
        $this->etude = $this->createUser('etude@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $this->etudes]);
        $this->dir = $this->createUser('dir@kibarou.test', ['directeur']);
    }

    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    private function save(int $user, array $input, ?int $id = null): int
    {
        return $this->ann->save($this->u($user), $id, $input + ['title' => 'Port du casque', 'body' => "Casque obligatoire.\nMerci.", 'action' => 'publish', 'when' => 'now'], []);
    }

    private function assertStatus(int $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail("HTTP $code attendu");
        } catch (HttpException $e) {
            $this->assertSame($code, $e->status);
        }
    }

    private function recipients(int $id): array
    {
        $ids = array_map('intval', array_column($this->app->db()->fetchAll('SELECT user_id FROM announcement_recipients WHERE announcement_id = ? ORDER BY user_id', [$id]), 'user_id'));
        sort($ids);
        return $ids;
    }

    private function notified(string $type): array
    {
        return array_map('intval', array_column($this->app->db()->fetchAll('SELECT user_id FROM notifications WHERE type = ? ORDER BY user_id', [$type]), 'user_id'));
    }

    public function testPublishRightsAudienceAndReading(): void
    {
        // Chef de service : son service et ses sous-services, pas l'entreprise ni un autre service ; collaborateur : rien.
        $targets = array_keys($this->ann->targetable($this->u($this->chef)));
        sort($targets);
        $this->assertSame([$this->travaux, $this->chantier], $targets);
        $this->assertFalse($this->ann->canPublish($this->u($this->ouvrier)));
        $this->assertStatus(403, fn () => $this->save($this->ouvrier, ['audience' => 'all']));
        try {
            $this->save($this->chef, ['audience' => 'all']);
            $this->fail('entreprise interdite au chef de service');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('audience', $e->errors);
        }
        try {
            $this->save($this->chef, ['audience' => 'departments', 'departments' => [$this->etudes]]);
            $this->fail('autre service');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('departments', $e->errors);
        }

        // Publication pour Travaux : sous-service inclus, auteur compté comme lu, notifié une fois chacun, sans le texte.
        $id = $this->save($this->chef, ['audience' => 'departments', 'departments' => [$this->travaux], 'important' => '1']);
        $this->assertSame([$this->chef, $this->ouvrier], $this->recipients($id));
        $this->assertSame([$this->ouvrier], $this->notified('announcement.important'));
        $this->assertNull($this->app->db()->value("SELECT body FROM notifications WHERE type = 'announcement.important'"));
        $this->assertStatus(404, fn () => $this->ann->show($this->u($this->etude), $id));
        $this->assertSame('Port du casque', $this->ann->show($this->u($this->dir), $id)['announcement']['title'], 'la direction suit toutes les annonces');

        // Lecture à l'ouverture, bandeau tant que non confirmée, confirmation.
        $ouvrier = $this->u($this->ouvrier);
        $this->assertSame(1, $this->ann->unreadCount($this->ouvrier));
        $this->assertCount(1, $this->ann->forDashboard($ouvrier)['pending']);
        $this->ann->show($ouvrier, $id);
        $this->assertSame(0, $this->ann->unreadCount($this->ouvrier));
        $this->assertCount(1, $this->ann->forDashboard($ouvrier)['pending']);
        $this->ann->acknowledge($ouvrier, $id);
        $this->assertSame([], $this->ann->forDashboard($ouvrier)['pending']);
        $tracking = $this->ann->show($this->u($this->chef), $id)['tracking'];
        $this->assertSame([2, 2, 2], [$tracking['total'], $tracking['read'], $tracking['acknowledged']]);
        $this->assertStatus(403, fn () => $this->ann->withdraw($ouvrier, $id));

        // Relance : au plus une fois par 24 h ; personne à relancer ici.
        $this->assertSame(0, $this->ann->remind($this->u($this->chef), $id));
        $this->expectValidation(fn () => $this->ann->remind($this->u($this->chef), $id));

        // Retrait : disparaît pour le public, audit.
        $this->ann->withdraw($this->u($this->chef), $id);
        $this->assertStatus(404, fn () => $this->ann->show($ouvrier, $id));
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'announcement.withdrawn'"));
    }

    public function testScheduleExpiryNewcomersAndAttachments(): void
    {
        $db = $this->app->db();
        $tomorrow = (new \DateTimeImmutable('+1 day', new \DateTimeZone('Africa/Bamako')))->format('Y-m-d\TH:i');
        $id = $this->save($this->dir, ['audience' => 'all', 'when' => 'later', 'publish_at' => $tomorrow, 'title' => 'Fermeture annuelle']);
        $this->assertSame('scheduled', $db->value('SELECT status FROM announcements WHERE id = ?', [$id]));
        $this->assertStatus(404, fn () => $this->ann->show($this->u($this->etude), $id));
        $this->assertSame(['published' => 0, 'added' => 0], $this->ann->runScheduled(), 'jamais avant l\'heure');
        $db->run('UPDATE announcements SET publish_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ?', [$id]);
        $this->assertSame(1, $this->ann->runScheduled()['published']);
        $this->assertSame(0, $this->ann->runScheduled()['published'], 'une seule fois');
        $this->assertCount(3, $this->notified('announcement.published'), 'tout le monde sauf l\'auteur');
        $this->assertSame('Fermeture annuelle', $this->ann->show($this->u($this->etude), $id)['announcement']['title']);

        // Nouvel arrivant : ajouté au public et prévenu (annonce de moins de 7 jours).
        $new = $this->createUser('new@kibarou.test');
        $this->assertSame(['published' => 0, 'added' => 1], $this->ann->runScheduled());
        $this->assertContains($new, $this->notified('announcement.published'));

        // Expiration : passe en archives, sort de l'accueil.
        $db->run('UPDATE announcements SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ?', [$id]);
        $this->assertSame([], $this->ann->forDashboard($this->u($this->etude))['latest']);
        $this->assertSame([$id], array_map('intval', array_column($this->ann->list($this->u($this->etude), 'archives'), 'id')));
        $this->assertSame([], $this->ann->list($this->u($this->etude), 'current'));

        // Brouillon : invisible des autres, même de la direction ; pièces jointes contrôlées et protégées.
        $tmp = tempnam(sys_get_temp_dir(), 'kba');
        file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $draft = $this->ann->save($this->u($this->chef), null, ['title' => 'Note', 'body' => 'Texte', 'action' => 'draft', 'audience' => 'departments', 'departments' => [$this->travaux]],
            [['name' => 'note.pdf', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 40]]);
        $this->assertStatus(404, fn () => $this->ann->show($this->u($this->dir), $draft));
        $file = (int) $db->value('SELECT id FROM announcement_attachments WHERE announcement_id = ?', [$draft]);
        $this->assertStatus(404, fn () => $this->ann->attachment($this->u($this->ouvrier), $file));
        $this->save($this->chef, ['audience' => 'departments', 'departments' => [$this->travaux], 'title' => 'Note'], $draft);
        $this->assertSame('note.pdf', $this->ann->attachment($this->u($this->ouvrier), $file)['original_name']);
        $this->assertStatus(404, fn () => $this->ann->attachment($this->u($this->etude), $file));
        $this->assertSame([$draft], array_map('intval', array_column($this->ann->list($this->u($this->ouvrier), 'current', 'note'), 'id')), 'recherche');
    }

    public function testReviewFixes(): void
    {
        $db = $this->app->db();
        // Chef rattaché au service parent mais qui ne dirige que le sous-service : seulement ce sous-service.
        $sub = $this->createUser('sub@kibarou.test', ['chef_service'], 'Motdepasse123', ['department_id' => $this->travaux]);
        $db->update('departments', ['manager_user_id' => $sub], ['id' => $this->chantier]);
        $this->assertSame([$this->chantier], array_keys($this->ann->targetable($this->u($sub))));

        // Dates impossibles refusées.
        try {
            $this->save($this->dir, ['audience' => 'all', 'expires' => '2099-02-30']);
            $this->fail('date impossible');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('expires', $e->errors);
        }

        // Publication restée sans public (échec après enregistrement) : reprise par cron:run, notifiée une seule fois.
        $id = $this->save($this->dir, ['audience' => 'departments', 'departments' => [$this->travaux], 'action' => 'draft']);
        $db->update('announcements', ['status' => 'published'], ['id' => $id]);
        $this->assertSame(['published' => 1, 'added' => 0], $this->ann->runScheduled());
        $this->assertSame([$this->chef, $this->ouvrier, $sub], $this->notified('announcement.published'));

        // Faux identifiants de pièces jointes à retirer : la limite de 5 tient.
        $tmp = [];
        for ($i = 0; $i < 6; $i++) {
            $tmp[$i] = tempnam(sys_get_temp_dir(), 'kba');
            file_put_contents($tmp[$i], "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        }
        try {
            $this->ann->save($this->u($this->dir), $id, ['title' => 'T', 'body' => 'B', 'remove_files' => [999991, 999992, 999993]],
                array_map(static fn ($t) => ['name' => 'a.pdf', 'tmp_name' => $t, 'error' => UPLOAD_ERR_OK, 'size' => 40], $tmp));
            $this->fail('limite de pièces jointes');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('files', $e->errors);
        }

        // Passage en importante par la direction : ni l'auteur ni l'acteur ne sont notifiés.
        $chefAnn = $this->save($this->chef, ['audience' => 'departments', 'departments' => [$this->chantier]]);
        $this->save($this->dir, ['important' => '1', 'title' => 'Casque'], $chefAnn);
        $this->assertSame([$this->ouvrier], $this->notified('announcement.important'));

        // Compte désactivé : sort du suivi et des relances ; relance unique même en double clic.
        $db->update('users', ['status' => 'disabled'], ['id' => $this->ouvrier]);
        $this->assertSame(0, $this->ann->show($this->u($this->chef), $chefAnn)['tracking']['total']);
        $this->assertSame(0, $this->ann->remind($this->u($this->chef), $chefAnn));
        $this->expectValidation(fn () => $this->ann->remind($this->u($this->chef), $chefAnn));

    }

    private function expectValidation(callable $fn): void
    {
        try {
            $fn();
            $this->fail('ValidationException attendue');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
