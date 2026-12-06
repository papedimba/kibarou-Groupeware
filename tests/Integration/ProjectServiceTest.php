<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\HttpException;
use App\Core\ValidationException;

final class ProjectServiceTest extends IntegrationTestCase
{
    private int $chef;
    private int $ann;
    private int $bob;
    private int $out;
    private int $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chef = $this->createUser('chef@kibarou.test', ['chef_service']);
        $this->ann = $this->createUser('ann@kibarou.test');
        $this->bob = $this->createUser('bob@kibarou.test');
        $this->out = $this->createUser('out@kibarou.test');
        $this->dir = $this->createUser('dir@kibarou.test', ['directeur']);
    }

    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    private function project(array $extra = []): int
    {
        return $this->app->projects()->create($this->u($this->chef), $extra + ['name' => 'Pont de Sotuba', 'code' => 'CH-24', 'status' => 'active',
            'lead' => (string) $this->chef, 'start' => '', 'end' => '', 'members' => [(string) $this->ann]]);
    }

    private function task(int $creator, int $assignee, int $project, array $extra = []): int
    {
        return $this->app->tasks()->create($this->u($creator), $extra + ['title' => 'Couler la dalle', 'description' => 'Secret', 'assignee' => (string) $assignee,
            'due' => '', 'priority' => 'normal', 'watchers' => [], 'project' => (string) $project, 'milestone' => '']);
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

    private function notifs(int $user, string $type): array
    {
        return $this->app->db()->fetchAll('SELECT title FROM notifications WHERE user_id = ? AND type = ?', [$user, $type]);
    }

    public function testCreationRightsVisibilityAndMembers(): void
    {
        $this->assertStatus(403, fn () => $this->app->projects()->create($this->u($this->ann), ['name' => 'X', 'lead' => (string) $this->ann]));
        $id = $this->project();
        $this->assertSame([['title' => 'Test Chef vous a ajouté au projet : Pont de Sotuba']], $this->notifs($this->ann, 'project.added'));
        $this->assertSame([], $this->notifs($this->chef, 'project.added'), 'pas à soi-même');
        foreach ([$this->chef, $this->ann, $this->dir] as $who) {
            $this->assertSame($id, (int) $this->app->projects()->show($this->u($who), $id)['project']['id']);
        }
        $this->assertStatus(404, fn () => $this->app->projects()->show($this->u($this->out), $id));
        $this->assertSame([], $this->app->projects()->list($this->out, false));
        $this->assertCount(1, $this->app->projects()->list($this->dir, false), 'direction : tous les projets');
        $this->assertFalse($this->app->projects()->show($this->u($this->dir), $id)['canManage'], 'lecture seule');
        $this->assertStatus(403, fn () => $this->app->projects()->addMilestone($this->u($this->ann), $id, ['title' => 'J', 'due' => '2027-01-10']));
        try {
            $this->project(['name' => 'Autre']);
            $this->fail('Code en double');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('code', $e->errors);
        }
    }

    public function testTasksOfAProject(): void
    {
        $id = $this->project();
        // Responsable non membre : il le devient (et le journal le note).
        $t1 = $this->task($this->ann, $this->bob, $id);
        $this->assertNotNull($this->app->db()->value('SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?', [$id, $this->bob]));
        $this->assertContains('member_added', array_column($this->app->projects()->show($this->u($this->chef), $id)['history'], 'field'));
        $this->assertCount(1, $this->notifs($this->bob, 'project.added'));
        // Un non-membre ne rattache pas de tâche au projet.
        $this->expectValidation('project', fn () => $this->task($this->out, $this->out, $id));
        // Membres et direction voient les tâches du projet ; un membre ne modifie pas celles des autres ; le chef de projet, si.
        $chefTask = $this->app->tasks()->show($this->u($this->chef), $t1);
        $this->assertTrue($chefTask['canEdit'] && $chefTask['canReassign']);
        $this->assertSame($t1, (int) $this->app->tasks()->show($this->u($this->dir), $t1)['task']['id']);
        $this->assertStatus(404, fn () => $this->app->tasks()->show($this->u($this->out), $t1));
        $t2 = $this->task($this->chef, $this->chef, $id, ['title' => 'Commander l\'acier']);
        $this->assertFalse($this->app->tasks()->show($this->u($this->bob), $t2)['canEdit']);
        $this->assertStatus(403, fn () => $this->app->tasks()->setStatus($this->u($this->bob), $t2, 'done'));
        $this->app->tasks()->update($this->u($this->chef), $t1, ['title' => 'Couler la dalle', 'description' => '', 'assignee' => (string) $this->ann,
            'due' => '', 'priority' => 'high', 'watchers' => [], 'project' => (string) $id, 'milestone' => '']);
        $this->assertSame($this->ann, (int) $this->app->db()->value('SELECT assignee_id FROM tasks WHERE id = ?', [$t1]));
        // Liste des tâches du projet et filtre du menu Tâches.
        $this->assertCount(2, $this->app->tasks()->forProject($id));
        $this->assertCount(1, $this->app->tasks()->forProject($id, $this->chef));
        $this->assertSame(['Couler la dalle'], array_column($this->app->tasks()->list($this->ann, 'mine', false, $id), 'title'));
    }

    public function testProgressMilestonesAndMembersRemoval(): void
    {
        $id = $this->project();
        $this->assertNull($this->app->projects()->show($this->u($this->chef), $id)['progress']['percent'], 'pas encore de tâche');
        $this->app->projects()->addMilestone($this->u($this->chef), $id, ['title' => 'Fondations', 'due' => '2027-01-10']);
        $ms = (int) $this->app->db()->value('SELECT id FROM project_milestones WHERE project_id = ?', [$id]);
        $this->expectValidation('milestone', fn () => $this->task($this->ann, $this->ann, $id, ['milestone' => '999999']));
        $a = $this->task($this->ann, $this->ann, $id, ['milestone' => (string) $ms]);
        $this->task($this->ann, $this->ann, $id, ['milestone' => (string) $ms]);
        $this->task($this->ann, $this->bob, $id);
        $this->app->tasks()->setStatus($this->u($this->ann), $a, 'done');
        $show = $this->app->projects()->show($this->u($this->chef), $id);
        $this->assertSame(['total' => 3, 'done' => 1, 'percent' => 33], $show['progress']);
        $this->assertSame([2, 1, 50], [(int) $show['milestones'][0]['total'], (int) $show['milestones'][0]['done'], $show['milestones'][0]['percent']]);

        // Retirer un membre qui a des tâches ouvertes : refusé.
        $this->expectValidation('members', fn () => $this->app->projects()->update($this->u($this->chef), $id, ['name' => 'Pont de Sotuba', 'code' => 'CH-24',
            'status' => 'active', 'lead' => (string) $this->chef, 'members' => [(string) $this->bob]]));

        // Jalon atteint : membres prévenus (sauf soi).
        $this->app->projects()->setMilestoneReached($this->u($this->chef), $ms, true);
        $this->assertCount(1, $this->notifs($this->ann, 'project.milestone'));
        $this->assertSame([], $this->notifs($this->chef, 'project.milestone'));

        // Projet terminé : plus de nouvelle tâche ; suppression refusée tant qu'il reste des tâches ouvertes.
        $this->app->projects()->update($this->u($this->chef), $id, ['name' => 'Pont de Sotuba', 'code' => 'CH-24', 'status' => 'done',
            'lead' => (string) $this->chef, 'members' => [(string) $this->ann, (string) $this->bob]]);
        $this->expectValidation('project', fn () => $this->task($this->ann, $this->ann, $id));
        $this->assertCount(1, $this->app->projects()->list($this->ann, true));
        $this->expectValidation('project', fn () => $this->app->projects()->delete($this->u($this->chef), $id));
        $this->assertStatus(403, fn () => $this->app->projects()->delete($this->u($this->ann), $id));
        $this->app->db()->run("UPDATE tasks SET status = 'done' WHERE project_id = ?", [$id]);
        $this->app->projects()->delete($this->u($this->chef), $id);
        $this->assertStatus(404, fn () => $this->app->projects()->show($this->u($this->chef), $id));
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'project.deleted' AND entity_id = ?", [$id]));
    }

    public function testMilestoneReminderOnceTheDayBeforeFromSeven(): void
    {
        $id = $this->project();
        $tz = new \DateTimeZone((string) $this->app->config('app.timezone'));
        $today = new \DateTimeImmutable('today', $tz);
        $this->app->projects()->addMilestone($this->u($this->chef), $id, ['title' => 'Réception', 'due' => $today->modify('+1 day')->format('Y-m-d')]);
        $this->app->projects()->addMilestone($this->u($this->chef), $id, ['title' => 'Plus tard', 'due' => $today->modify('+5 days')->format('Y-m-d')]);
        $svc = $this->app->projects();
        $utc = new \DateTimeZone('UTC');
        $this->assertSame(0, $svc->sendMilestoneReminders($today->setTime(6, 50)->setTimezone($utc)));
        $this->assertSame(1, $svc->sendMilestoneReminders($today->setTime(7, 5)->setTimezone($utc)));
        $this->assertSame(0, $svc->sendMilestoneReminders($today->setTime(9, 0)->setTimezone($utc)));
        $this->assertSame([['title' => 'Jalon demain : Réception (Pont de Sotuba)']], $this->notifs($this->chef, 'project.milestone_due'));
    }

    public function testReviewFixes(): void
    {
        // Créateur qui n'est pas chef : il reste membre et peut changer de chef (seulement cela).
        $id = $this->app->projects()->create($this->u($this->chef), ['name' => 'Délégué', 'status' => 'active', 'lead' => (string) $this->ann, 'members' => []]);
        $show = $this->app->projects()->show($this->u($this->chef), $id);
        $this->assertTrue($show['canChangeLead']);
        $this->assertFalse($show['canManage']);
        $this->app->projects()->update($this->u($this->chef), $id, ['name' => 'Renommé', 'status' => 'done', 'lead' => (string) $this->bob]);
        $p = $this->app->db()->fetch('SELECT name, status, lead_id FROM projects WHERE id = ?', [$id]);
        $this->assertSame(['Délégué', 'active', $this->bob], [$p['name'], $p['status'], (int) $p['lead_id']], 'seul le chef change');
        $this->assertStatus(403, fn () => $this->app->projects()->addMilestone($this->u($this->chef), $id, ['title' => 'J', 'due' => '2027-01-10']));

        // Direction (lecture seule) : voit la tâche d'un projet mais ne la commente pas ; « Terminées » reste personnel.
        $t = $this->task($this->bob, $this->bob, $id);
        $this->assertFalse($this->app->tasks()->show($this->u($this->dir), $t)['canComment']);
        $this->assertStatus(403, fn () => $this->app->tasks()->comment($this->u($this->dir), $t, 'Vu', []));
        $this->app->tasks()->setStatus($this->u($this->bob), $t, 'done');
        $this->assertSame([], $this->app->tasks()->list($this->dir, 'done'));
        $this->assertSame([], $this->app->tasks()->list($this->ann, 'done'), 'membre : pas les tâches terminées des autres');

        // Le responsable (non créateur) ne rattache pas la tâche d'un autre à un projet.
        $private = $this->app->tasks()->create($this->u($this->out), ['title' => 'Privée', 'description' => 'Confidentiel', 'assignee' => (string) $this->bob,
            'due' => '', 'priority' => 'normal', 'watchers' => []]);
        $this->assertStatus(403, fn () => $this->app->tasks()->update($this->u($this->bob), $private, ['title' => 'Privée', 'description' => 'Confidentiel',
            'due' => '', 'priority' => 'normal', 'watchers' => [], 'project' => (string) $id, 'milestone' => '']));

        // Projet supprimé : ses tâches (terminées) quittent le projet et ne sont plus visibles par ses membres.
        $this->app->projects()->delete($this->u($this->bob), $id);
        $this->assertNull($this->app->db()->value('SELECT project_id FROM tasks WHERE id = ?', [$t]));
        $this->assertStatus(404, fn () => $this->app->tasks()->show($this->u($this->ann), $t));
        $this->assertSame($t, (int) $this->app->tasks()->show($this->u($this->bob), $t)['task']['id']);
    }

    private function expectValidation(string $key, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Validation attendue sur $key");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors);
        }
    }
}
