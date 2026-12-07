<?php

declare(strict_types=1);

namespace Tests\Integration;

final class DashboardTest extends IntegrationTestCase
{
    public function testHomeCountersFollowRights(): void
    {
        $db = $this->app->db();
        $dept = $db->insert('departments', ['name' => 'Travaux', 'is_active' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $me = $this->createUser('chef@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $dept, 'first_name' => 'Moussa']);
        $mate = $this->createUser('collegue@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $dept, 'first_name' => 'Fanta', 'last_name' => 'Keita']);
        $this->createUser('autre@kibarou.test', ['collaborateur'], 'Motdepasse123', ['first_name' => 'Hors', 'last_name' => 'Service']);
        $this->app->tasks()->create($db->fetch('SELECT * FROM users WHERE id = ?', [$mate]), ['title' => 'Couler la dalle', 'assignee' => (string) $me, 'priority' => 'normal']);
        $this->app->notifier()->notify($me, 'task.assigned', 'Nouvelle tâche : Couler la dalle', '/tasks');
        // Collègue du service au bureau aujourd'hui : visible avec un bouton « Écrire ».
        $db->insert('user_presence', ['user_id' => $mate, 'status' => 'office', 'start_date' => $this->app->presence()->today(), 'set_by' => $mate, 'updated_at' => now_utc()]);
        // Invitations du jour : celle refusée (« no ») disparaît de « Mon agenda ».
        $today = $this->app->presence()->today();
        $mateRow = $db->fetch('SELECT * FROM users WHERE id = ?', [$mate]);
        foreach (['Visite chantier', 'Réunion refusée'] as $title) {
            $this->app->events()->create($mateRow, ['title' => $title, 'all_day' => '1', 'start' => $today, 'end' => $today, 'participants' => [(string) $me]]);
        }
        $db->run("UPDATE event_participants p JOIN events e ON e.id = p.event_id SET p.response = 'no' WHERE p.user_id = ? AND e.title = 'Réunion refusée'", [$me]);
        $this->login('chef@kibarou.test', 'Motdepasse123');
        $body = $this->get('/')->body;
        $this->assertStringContainsString('>Visite chantier</a>', $body);
        $this->assertStringNotContainsString('>Réunion refusée</a>', $body, 'invitation refusée absente de l\'agenda');
        $this->assertStringContainsString('Bonjour, Moussa', $body);
        $this->assertMatchesRegularExpression('#<strong class="kb-tone-text-orange"><span aria-hidden="true">01</span><span class="visually-hidden">1 </span></strong>.*Tâches en cours#s', $body);
        $this->assertStringContainsString('Mes demandes en cours', $body);
        $this->assertStringContainsString('Couler la dalle', $body);
        $this->assertStringContainsString('Nouvelle tâche : Couler la dalle', $body, 'activité récente');
        $this->assertStringContainsString('Fanta Keita', $body);
        $this->assertStringContainsString('/chat/with/' . $mate, $body);
        $this->assertStringNotContainsString('Hors Service', $body, 'un autre service n\'apparaît pas');
        $this->assertStringContainsString('class="kb-tabbar"', $body);
        $this->assertStringContainsString('class="kb-tabbar"', $this->get('/chat')->body, 'onglets sur la liste des conversations (lot 13)');
    }

    public function testDashboardShowsAdminContact(): void
    {
        $this->createUser('rh@kibarou.test', ['admin']);
        $this->createUser('collab@kibarou.test');
        $this->login('collab@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('rh@kibarou.test', $this->get('/')->body);
    }

    public function testNavHasNoComingSoonLinks(): void
    {
        $this->createUser('collab@kibarou.test');
        $this->login('collab@kibarou.test', 'Motdepasse123');
        $body = $this->get('/')->body;
        $this->assertStringNotContainsString('aria-disabled="true"', $body);
        $this->assertSame(0, substr_count($body, 'Bientôt'));
    }

    public function testForbiddenStaysInsideApp(): void
    {
        $this->createUser('rh@kibarou.test', ['admin']);
        $this->createUser('dir@kibarou.test', ['directeur']);
        $this->login('dir@kibarou.test', 'Motdepasse123');
        $r = $this->get('/admin');
        $this->assertSame(403, $r->status);
        $this->assertStringContainsString('class="kb-sidebar"', $r->body);
        $this->assertStringContainsString('rh@kibarou.test', $r->body);
    }

    public function testAdminDashboardShortcuts(): void
    {
        $this->createUser('rh@kibarou.test', ['admin']);
        $this->login('rh@kibarou.test', 'Motdepasse123');
        $body = $this->get('/')->body;
        $this->assertStringContainsString('Nouvel utilisateur', $body);
        $this->assertStringContainsString('Journal d\'audit', $body);
    }

    public function testUnknownRouteStaysInsideAppWhenLoggedIn(): void
    {
        $this->createUser('collab@kibarou.test');
        $this->login('collab@kibarou.test', 'Motdepasse123');
        $r = $this->get('/nexiste-pas');
        $this->assertSame(404, $r->status);
        $this->assertStringContainsString('class="kb-sidebar"', $r->body);
    }
}
