<?php

declare(strict_types=1);

namespace Tests\Integration;

/** Lot 12 : en-têtes de page communs (icône du module, bandeau, compteurs qui filtrent la liste). */
final class PageDesignTest extends IntegrationTestCase
{
    public function testTaskCountersAndFilters(): void
    {
        $db = $this->app->db();
        $me = $this->createUser('chef@kibarou.test', ['chef_service'], 'Motdepasse123', ['first_name' => 'Moussa']);
        $row = $db->fetch('SELECT * FROM users WHERE id = ?', [$me]);
        $today = $this->app->presence()->today();
        $yesterday = (new \DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
        foreach (['Tâche en retard' => $yesterday, 'Tâche du jour' => $today, 'Tâche sans date' => null] as $title => $due) {
            $id = $this->app->tasks()->create($row, ['title' => $title, 'assignee' => (string) $me, 'priority' => 'normal']);
            $db->update('tasks', ['due_date' => $due], ['id' => $id]);
        }
        $this->login('chef@kibarou.test', 'Motdepasse123');

        $body = $this->get('/tasks')->body;
        $this->assertStringContainsString('kb-page-title kb-band"><span class="kb-tone kb-tone-red kb-page-icon" aria-hidden="true"><i data-lucide="list-checks">', $body, 'icône du module');
        foreach (['En retard' => 1, 'À faire aujourd\'hui' => 1, 'Tâches en cours' => 3] as $label => $n) {
            $this->assertMatchesRegularExpression('#<span class="visually-hidden">' . $n . ' </span></strong><span class="kb-counter-label"><span class="kb-long">' . preg_quote(e($label), '#') . '<#', $body, $label);
        }
        $this->assertStringContainsString('Mes tâches<span class="kb-tab-n">(3)</span>', $body);

        $late = $this->get('/tasks', ['due' => 'late'])->body;
        $this->assertStringContainsString('Tâche en retard', $late);
        $this->assertStringNotContainsString('Tâche du jour', $late);
        $this->assertStringContainsString('Voir toutes mes tâches', $late);
        $this->assertStringContainsString('Tâche du jour', $this->get('/tasks', ['due' => 'today'])->body);
        $this->assertStringNotContainsString('Tâche en retard', $this->get('/tasks', ['due' => 'today'])->body);

        // Formulaire : en-tête blanc simple, avec la même icône.
        $form = $this->get('/tasks/new')->body;
        $this->assertStringContainsString('<div class="kb-page-title"><span class="kb-tone kb-tone-red kb-page-icon"', $form);
        $this->assertStringNotContainsString('kb-band', $form);
    }

    public function testProjectLateFilterAndApproverCounter(): void
    {
        $db = $this->app->db();
        $chef = $this->createUser('chef@kibarou.test', ['chef_service'], 'Motdepasse123');
        $row = $db->fetch('SELECT * FROM users WHERE id = ?', [$chef]);
        $late = $this->app->projects()->create($row, ['name' => 'Pont en retard', 'status' => 'active', 'lead' => (string) $chef, 'start' => '', 'end' => '', 'members' => []]);
        $this->app->projects()->create($row, ['name' => 'Route à l\'heure', 'status' => 'active', 'lead' => (string) $chef, 'start' => '', 'end' => '', 'members' => []]);
        $task = $this->app->tasks()->create($row, ['title' => 'Coffrage', 'assignee' => (string) $chef, 'priority' => 'normal', 'project' => (string) $late]);
        $db->update('tasks', ['due_date' => '2020-01-01'], ['id' => $task]);
        $this->login('chef@kibarou.test', 'Motdepasse123');

        $all = $this->get('/projects')->body;
        $this->assertStringContainsString(e('Route à l\'heure'), $all);
        $filtered = $this->get('/projects', ['late' => '1'])->body;
        $this->assertStringContainsString('Pont en retard', $filtered);
        $this->assertStringNotContainsString(e('Route à l\'heure'), $filtered);

        // Rien à valider : pas de compteur « À valider », seulement mes demandes.
        $wf = $this->get('/workflows')->body;
        $this->assertStringNotContainsString('<span class="kb-long">À valider</span>', $wf);
        $this->assertStringContainsString('<span class="kb-long">Mes demandes en attente</span>', $wf);
    }
}
