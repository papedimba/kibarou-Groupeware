<?php

declare(strict_types=1);

namespace Tests\Integration;

final class MeetingPagesTest extends IntegrationTestCase
{
    public function testFullFlowThroughPages(): void
    {
        $this->createUser('org@kibarou.test');
        $bob = $this->createUser('bob@kibarou.test');
        $this->login('org@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('Nouvelle réunion', $this->get('/calendar/events/new', ['meeting' => '1'])->body);
        $start = new \DateTimeImmutable('-30 minutes', $this->app->events()->timezone());
        $r = $this->post('/calendar/events', ['meeting' => '1', 'title' => 'Comité de chantier', 'all_day' => '0', 'start' => $start->format('Y-m-d H:i'),
            'end' => $start->modify('+1 hour')->format('Y-m-d H:i'), 'location' => 'Base vie', 'description' => '', 'reminder' => '', 'participants' => [$bob]]);
        $id = (int) $this->app->db()->value('SELECT MAX(id) FROM events');
        $this->assertRedirect($r, "/meetings/$id/agenda");
        $this->assertStringContainsString('name="items[0][title]"', $this->get("/meetings/$id/agenda")->body);

        // Ordre du jour, réordonné par le champ N°.
        $this->assertRedirect($this->post("/meetings/$id/agenda", ['version' => '1', 'items' => [
            ['order' => '2', 'title' => 'Sécurité', 'duration' => '15', 'presenter' => ''],
            ['order' => '1', 'title' => 'Planning', 'duration' => '', 'presenter' => (string) $bob],
            ['order' => '3', 'title' => '', 'duration' => '', 'presenter' => ''],
        ]]), "/meetings/$id");
        $this->assertSame(['Planning', 'Sécurité'], array_column($this->app->db()->fetchAll('SELECT title FROM meeting_items WHERE event_id = ? ORDER BY position', [$id]), 'title'));
        $this->assertRedirect($this->post("/meetings/$id/convene"), "/meetings/$id");
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'meeting.convened'", [$bob]));

        // Compte rendu : erreur de validation puis enregistrement et diffusion.
        $items = array_column($this->app->db()->fetchAll('SELECT id FROM meeting_items WHERE event_id = ? ORDER BY position', [$id]), 'id');
        $bad = $this->post("/meetings/$id/minutes", ['version' => '2', 'actions' => [['title' => 'Sans responsable', 'assignee' => '', 'due' => '', 'item_id' => '']]]);
        $this->assertRedirect($bad, "/meetings/$id/minutes");
        $this->assertStringContainsString('Choisissez un responsable', $this->get("/meetings/$id/minutes")->body);
        $version = (int) $this->app->db()->value('SELECT version FROM meetings WHERE event_id = ?', [$id]);
        $this->assertRedirect($this->post("/meetings/$id/minutes", ['version' => (string) $version, 'publish' => '1',
            'notes' => [$items[0] => 'Retard de deux jours sur le coffrage.'],
            'attendance' => [$bob => 'present'],
            'decisions' => [['text' => 'Travailler le samedi matin', 'item_id' => (string) $items[0]]],
            'actions' => [['title' => 'Prévenir les équipes', 'assignee' => (string) $bob, 'due' => (new \DateTimeImmutable('+2 days'))->format('Y-m-d'), 'item_id' => (string) $items[0]]],
        ]), "/meetings/$id");
        $page = $this->get("/meetings/$id")->body;
        foreach (['Compte rendu diffusé', 'Retard de deux jours', 'Travailler le samedi matin', 'Prévenir les équipes', 'Présent'] as $text) {
            $this->assertStringContainsString($text, $page);
        }
        $this->assertStringContainsString('Rouvrir le compte rendu', $page);

        // Côté participant : actions, tableau de bord, registre ; il marque son action faite.
        $this->post('/logout');
        $this->login('bob@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('Prévenir les équipes', $this->get('/')->body);
        $this->assertRedirect($this->get('/meetings/actions'), '/tasks?source=meeting');
        $this->assertStringContainsString('Prévenir les équipes', $this->get('/tasks', ['source' => 'meeting'])->body);
        $this->assertStringContainsString('Travailler le samedi matin', $this->get('/meetings/decisions', ['q' => 'samedi'])->body);
        $this->assertStringContainsString('Comité de chantier', $this->get('/meetings', ['tab' => 'upcoming'])->body);
        $this->assertStringNotContainsString('Rouvrir le compte rendu', $this->get("/meetings/$id")->body);
        $action = (int) $this->app->db()->value('SELECT id FROM meeting_actions WHERE event_id = ?', [$id]);
        $this->assertRedirect($this->post("/meetings/actions/$action", ['done' => '1']), '/tasks?source=meeting');
        $this->assertSame('done', $this->app->db()->value('SELECT status FROM meeting_actions WHERE id = ?', [$action]));
        $this->assertSame(403, $this->post("/meetings/$id/agenda", ['version' => '9', 'items' => []])->status);
    }

    public function testDraftHiddenFromPlainParticipantsAndNonParticipantGets404(): void
    {
        $org = $this->createUser('org@kibarou.test');
        $bob = $this->createUser('bob@kibarou.test');
        $this->createUser('out@kibarou.test');
        $user = $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$org]);
        $start = new \DateTimeImmutable('-10 minutes', $this->app->events()->timezone());
        $id = $this->app->events()->create($user, ['title' => 'Entretien confidentiel', 'all_day' => '0', 'start' => $start->format('Y-m-d H:i'),
            'end' => $start->modify('+1 hour')->format('Y-m-d H:i'), 'location' => '', 'description' => '', 'is_private' => '0', 'reminder' => '',
            'participants' => [$bob], 'departments' => []]);
        $this->app->meetings()->prepare($user, $id);
        $this->app->meetings()->saveAgenda($user, $id, ['version' => 1, 'items' => [['title' => 'Point sensible', 'duration' => '', 'presenter' => '']]]);
        $item = (int) $this->app->db()->value('SELECT id FROM meeting_items WHERE event_id = ?', [$id]);
        $this->app->meetings()->saveMinutes($user, $id, ['version' => 2, 'notes' => [$item => 'Note de brouillon secrète'],
            'decisions' => [['text' => 'Décision en brouillon', 'item_id' => '']]]);

        $this->login('bob@kibarou.test', 'Motdepasse123');
        $page = $this->get("/meetings/$id")->body;
        $this->assertStringContainsString('Point sensible', $page);
        $this->assertStringNotContainsString('Note de brouillon secrète', $page);
        $this->assertStringNotContainsString('Décision en brouillon', $page);
        $this->post('/logout');

        $this->login('out@kibarou.test', 'Motdepasse123');
        foreach (["/meetings/$id", "/meetings/$id/agenda", "/meetings/$id/minutes"] as $path) {
            $this->assertSame(404, $this->get($path)->status, $path);
        }
        foreach (["/meetings/$id/agenda", "/meetings/$id/minutes", "/meetings/$id/convene", "/meetings/$id/reopen", "/meetings/$id/secretary", "/calendar/events/$id/meeting"] as $path) {
            $this->assertSame(404, $this->post($path, ['version' => '3'])->status, $path);
        }
        $this->assertStringNotContainsString('Entretien confidentiel', $this->get('/meetings')->body);
        $this->assertStringNotContainsString('Entretien confidentiel', $this->get('/meetings', ['tab' => 'past'])->body);
    }
}
