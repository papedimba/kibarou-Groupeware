<?php

declare(strict_types=1);

namespace Tests\Integration;

final class ProjectPagesTest extends IntegrationTestCase
{
    public function testProjectFlowThroughPages(): void
    {
        $this->createUser('chef@kibarou.test', ['chef_service']);
        $ann = $this->createUser('ann@kibarou.test');
        $this->createUser('out@kibarou.test');

        // Un collaborateur ne crée pas de projet.
        $this->login('ann@kibarou.test', 'Motdepasse123');
        $this->assertStringNotContainsString('Nouveau projet', $this->get('/projects')->body);
        $this->assertSame(403, $this->get('/projects/new')->status);
        $this->post('/logout');

        $this->login('chef@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('name="members[]"', $this->get('/projects/new')->body);
        $this->assertRedirect($this->post('/projects', ['name' => '', 'lead' => '0']), '/projects/new');
        $r = $this->post('/projects', ['name' => 'Pont de Sotuba', 'code' => 'CH-24', 'status' => 'active', 'lead' => (string) $this->app->db()->value("SELECT id FROM users WHERE email = 'chef@kibarou.test'"),
            'start' => '2027-01-04', 'end' => '2027-06-30', 'client' => 'Ville', 'location' => 'Bamako', 'description' => '', 'members' => [(string) $ann]]);
        $id = (int) $this->app->db()->value('SELECT MAX(id) FROM projects');
        $this->assertRedirect($r, "/projects/$id");
        $this->assertStringContainsString('Pas encore de tâche', $this->get("/projects/$id")->body);
        $this->assertRedirect($this->post("/projects/$id/milestones", ['title' => 'Fondations', 'due' => '2027-02-15']), "/projects/$id?tab=milestones");
        $ms = (int) $this->app->db()->value('SELECT id FROM project_milestones WHERE project_id = ?', [$id]);
        $this->assertStringContainsString('Fondations', $this->get("/projects/$id", ['tab' => 'milestones'])->body);

        // Projet confié à un autre chef : le créateur n'a que le changement de chef.
        $this->post('/projects', ['name' => 'Délégué', 'status' => 'active', 'lead' => (string) $ann, 'members' => []]);
        $delegated = (int) $this->app->db()->value('SELECT MAX(id) FROM projects');
        $this->assertStringContainsString('Changer de chef de projet', $this->get("/projects/$delegated")->body);
        $form = $this->get("/projects/$delegated/edit")->body;
        $this->assertStringContainsString('vous pouvez en changer le chef', $form);
        $this->assertStringNotContainsString('name="members[]"', $form);

        // Tâche créée depuis le projet : retour sur l'onglet Tâches ; elle apparaît avec l'avancement.
        $this->assertStringContainsString('name="milestone"', $this->get('/tasks/new', ['project' => (string) $id, 'return' => 'project'])->body);
        $r = $this->post('/tasks', ['title' => 'Couler les semelles', 'assignee' => (string) $ann, 'due' => '', 'priority' => 'normal', 'project' => (string) $id,
            'milestone' => (string) $ms, 'return' => 'project']);
        $this->assertRedirect($r, "/projects/$id?tab=tasks");
        $this->assertStringContainsString('Couler les semelles', $this->get("/projects/$id", ['tab' => 'tasks', 'milestone' => (string) $ms])->body);
        $this->assertStringContainsString('0 %', $this->get("/projects/$id")->body);
        $this->assertRedirect($this->post("/projects/milestones/$ms/reached", ['reached' => '1']), "/projects/$id?tab=milestones");
        $this->post('/logout');

        // Membre : voit et termine sa tâche, ne gère pas le projet ; un tiers reçoit 404.
        $this->login('ann@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('Pont de Sotuba', $this->get('/projects')->body);
        $task = (int) $this->app->db()->value('SELECT id FROM tasks WHERE project_id = ?', [$id]);
        $this->assertStringContainsString('CH-24', $this->get('/tasks')->body, 'projet affiché sur la carte');
        $this->assertStringContainsString('Couler les semelles', $this->get('/tasks', ['project' => (string) $id])->body);
        $this->assertRedirect($this->post("/tasks/$task/status", ['status' => 'done', 'back' => "/projects/$id?tab=tasks"]), "/projects/$id?tab=tasks");
        $this->assertStringContainsString('100 %', $this->get("/projects/$id")->body);
        $this->assertSame(403, $this->get("/projects/$id/edit")->status);
        $this->assertSame(403, $this->post("/projects/milestones/$ms/delete")->status);
        $this->post('/logout');
        $this->login('out@kibarou.test', 'Motdepasse123');
        foreach (["/projects/$id", "/projects/$id?tab=tasks", "/tasks/$task"] as $path) {
            [$p, $q] = array_pad(explode('?', $path, 2), 2, '');
            parse_str($q, $query);
            $this->assertSame(404, $this->get($p, $query)->status, $path);
        }
        $this->assertSame(404, $this->post("/projects/milestones/$ms/reached", ['reached' => '0'])->status);
    }
}
