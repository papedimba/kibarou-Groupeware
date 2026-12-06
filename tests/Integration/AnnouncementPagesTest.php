<?php

declare(strict_types=1);

namespace Tests\Integration;

final class AnnouncementPagesTest extends IntegrationTestCase
{
    public function testAnnouncementFlowThroughPages(): void
    {
        $db = $this->app->db();
        $dep = $db->insert('departments', ['name' => 'Travaux', 'is_active' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $chef = $this->createUser('chef@kibarou.test', ['chef_service'], 'Motdepasse123', ['department_id' => $dep]);
        $db->update('departments', ['manager_user_id' => $chef], ['id' => $dep]);
        $this->createUser('ann@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $dep]);
        $this->createUser('out@kibarou.test');

        // Collaborateur : lit seulement.
        $this->login('ann@kibarou.test', 'Motdepasse123');
        $this->assertStringNotContainsString('Nouvelle annonce', $this->get('/announcements')->body);
        $this->assertSame(403, $this->get('/announcements/new')->status);
        $this->post('/logout');

        // Chef de service : formulaire limité à son service ; erreur puis publication importante.
        $this->login('chef@kibarou.test', 'Motdepasse123');
        $form = $this->get('/announcements/new')->body;
        $this->assertStringNotContainsString('Toute l\'entreprise', $form);
        $this->assertStringContainsString('Travaux', $form);
        $this->assertRedirect($this->post('/announcements', ['title' => '', 'body' => '', 'audience' => 'departments', 'action' => 'publish']), '/announcements/new');
        $r = $this->post('/announcements', ['title' => 'Casque obligatoire', 'body' => "Sur tous les chantiers.\nhttps://exemple.test/consigne", 'audience' => 'departments',
            'departments' => [(string) $dep], 'important' => '1', 'when' => 'now', 'action' => 'publish']);
        $id = (int) $db->value('SELECT MAX(id) FROM announcements');
        $this->assertRedirect($r, "/announcements/$id");
        $page = $this->get("/announcements/$id")->body;
        $this->assertStringContainsString('ont confirmé', $page);
        $this->assertStringContainsString('href="https://exemple.test/consigne"', $page, 'liens actifs');
        $this->post('/logout');

        // Destinataire : bandeau à l'accueil, pastille du menu, confirmation depuis l'accueil.
        $this->login('ann@kibarou.test', 'Motdepasse123');
        $home = $this->get('/')->body;
        $this->assertStringContainsString('Annonce importante', $home);
        $this->assertStringContainsString('Lire et confirmer', $home);
        $this->assertStringContainsString('1 non lue', $home);
        $this->assertStringContainsString('J\'ai pris connaissance', $this->get("/announcements/$id")->body);
        $this->assertRedirect($this->post("/announcements/$id/acknowledge", ['back' => '/']), '/');
        $this->assertStringNotContainsString('Annonce importante :', $this->get('/')->body);
        $this->assertStringContainsString('Vous avez confirmé', $this->get("/announcements/$id")->body);
        $this->assertSame(403, $this->get("/announcements/$id/edit")->status);
        $this->post('/logout');

        // Hors public : 404.
        $this->login('out@kibarou.test', 'Motdepasse123');
        $this->assertSame(404, $this->get("/announcements/$id")->status);
        $this->assertStringNotContainsString('Casque obligatoire', $this->get('/announcements')->body);
        $this->assertSame(404, $this->post("/announcements/$id/acknowledge")->status);
        $this->post('/logout');

        // Auteur : modification (public figé), retrait.
        $this->login('chef@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('ne change plus', $this->get("/announcements/$id/edit")->body);
        $this->assertRedirect($this->post("/announcements/$id", ['title' => 'Casque et gilet', 'body' => 'Sur tous les chantiers.', 'important' => '1', 'action' => 'publish']), "/announcements/$id");
        $this->assertStringContainsString('modifiée le', $this->get("/announcements/$id")->body);
        $this->assertRedirect($this->post("/announcements/$id/withdraw"), '/announcements');
        $this->assertSame('withdrawn', $db->value('SELECT status FROM announcements WHERE id = ?', [$id]));
    }
}
