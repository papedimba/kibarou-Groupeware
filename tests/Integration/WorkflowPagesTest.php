<?php

declare(strict_types=1);

namespace Tests\Integration;

final class WorkflowPagesTest extends IntegrationTestCase
{
    public function testRequestFlowThroughPages(): void
    {
        $db = $this->app->db();
        $dep = $db->insert('departments', ['name' => 'Travaux', 'is_active' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $chef = $this->createUser('chef@kibarou.test', ['chef_service'], 'Motdepasse123', ['department_id' => $dep]);
        $db->update('departments', ['manager_user_id' => $chef], ['id' => $dep]);
        $this->createUser('ouv@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $dep]);
        $this->createUser('out@kibarou.test');
        $this->createUser('adm@kibarou.test', ['admin']);
        $leaveType = (int) $db->value("SELECT id FROM wf_types WHERE name = 'Congé / absence'");
        $from = (new \DateTimeImmutable('next monday'))->format('Y-m-d');

        // Demandeur : choix du type, formulaire, erreur puis envoi.
        $this->login('ouv@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('Véhicule', $this->get('/workflows/new')->body);
        $form = $this->get("/workflows/new/$leaveType")->body;
        $this->assertStringContainsString('name="f[f1][from]"', $form);
        $this->assertStringContainsString('name="file_f4[]"', $form);
        $this->assertRedirect($this->post("/workflows/new/$leaveType", ['f' => ['f2' => 'Congé annuel']]), "/workflows/new/$leaveType");
        $r = $this->post("/workflows/new/$leaveType", ['f' => ['f1' => ['from' => $from, 'to' => $from], 'f2' => 'Congé annuel']]);
        $id = (int) $db->value('SELECT MAX(id) FROM wf_requests');
        $this->assertRedirect($r, "/workflows/$id");
        $page = $this->get("/workflows/$id")->body;
        $this->assertStringContainsString('Annuler la demande', $page);
        $this->assertStringNotContainsString('Votre décision', $page);
        $this->assertSame(403, $this->get('/admin/workflow-types')->status);
        $this->post('/logout');

        // Hors circuit : 404.
        $this->login('out@kibarou.test', 'Motdepasse123');
        $this->assertSame(404, $this->get("/workflows/$id")->status);
        $this->assertSame(404, $this->post("/workflows/$id/decide", ['decision' => 'approve', 'step' => '0'])->status);
        $this->post('/logout');

        // Validateur : pastille, carte d'accueil, refus sans commentaire puis approbation.
        $this->login('chef@kibarou.test', 'Motdepasse123');
        $home = $this->get('/')->body;
        $this->assertStringContainsString('attend votre validation', $home);
        $this->assertStringContainsString('1 à valider', $home);
        $this->assertStringContainsString('Votre décision', $this->get("/workflows/$id")->body);
        $this->assertStringContainsString('Congé annuel', $this->get("/workflows/$id")->body, 'réponses affichées');
        $this->assertRedirect($this->post("/workflows/$id/decide", ['decision' => 'reject', 'step' => '0', 'comment' => '']), "/workflows/$id");
        $this->assertSame('pending', $db->value('SELECT status FROM wf_requests WHERE id = ?', [$id]));
        $this->assertRedirect($this->post("/workflows/$id/decide", ['decision' => 'approve', 'step' => '0']), "/workflows/$id");
        $this->assertSame('approved', $db->value('SELECT status FROM wf_requests WHERE id = ?', [$id]));
        $this->assertStringContainsString('Aucune demande à valider', $this->get('/workflows', ['tab' => 'todo'])->body);
        $this->post('/logout');

        // Administrateur : liste et modification d'un type.
        $this->login('adm@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('Informatique', $this->get('/admin/workflow-types')->body);
        $this->assertStringContainsString('Jours ouvrés minimum', $this->get("/admin/workflow-types/$leaveType")->body);
        $this->assertRedirect($this->post('/admin/workflow-types', ['name' => 'Formation', 'icon' => 'graduation-cap', 'is_active' => '1',
            'fields' => [['label' => 'Intitulé', 'type' => 'text', 'required' => '1'], ['label' => 'Organisme', 'type' => 'choice', 'options' => 'Interne ; Externe']],
            'steps' => [['label' => 'Responsable', 'approver' => 'manager', 'min_days' => '0']]]), '/admin/workflow-types');
        $this->assertSame('["Interne","Externe"]', json_encode(json_decode((string) $db->value("SELECT fields FROM wf_types WHERE name = 'Formation'"), true)[1]['options']));
        $this->assertStringContainsString('Toutes', $this->get('/workflows')->body);
    }
}
