<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\HttpException;
use App\Core\ValidationException;

final class TaskServiceTest extends IntegrationTestCase
{
    private int $boss;
    private int $ann;
    private int $bob;
    private int $out;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boss = $this->createUser('boss@kibarou.test');
        $this->ann = $this->createUser('ann@kibarou.test', ['collaborateur'], 'Motdepasse123', ['manager_id' => null]);
        $this->bob = $this->createUser('bob@kibarou.test');
        $this->out = $this->createUser('out@kibarou.test');
        $this->app->db()->run('UPDATE users SET manager_id = ? WHERE id = ?', [$this->boss, $this->bob]); // bob est dans l'équipe de boss
    }

    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    private function task(int $creator, int $assignee, array $extra = []): int
    {
        return $this->app->tasks()->create($this->u($creator), $extra + ['title' => 'Commander le ciment', 'description' => 'Détails confidentiels',
            'assignee' => (string) $assignee, 'due' => '', 'priority' => 'normal', 'watchers' => []]);
    }

    private function notifs(int $user, string $type): array
    {
        return $this->app->db()->fetchAll('SELECT title FROM notifications WHERE user_id = ? AND type = ? ORDER BY id', [$user, $type]);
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

    public function testVisibilityAndRoles(): void
    {
        $id = $this->task($this->ann, $this->bob);
        foreach ([$this->ann, $this->bob, $this->boss] as $who) {
            $this->assertSame($id, (int) $this->app->tasks()->show($this->u($who), $id)['task']['id']);
        }
        $this->assertStatus(404, fn () => $this->app->tasks()->show($this->u($this->out), $id));
        $this->assertFalse($this->app->tasks()->show($this->u($this->boss), $id)['canEdit'], 'responsable hiérarchique : lecture');
        $this->assertStatus(403, fn () => $this->app->tasks()->setStatus($this->u($this->boss), $id, 'done'));
        $this->assertStatus(404, fn () => $this->app->tasks()->setStatus($this->u($this->out), $id, 'done'));
        // Le responsable modifie mais ne change pas de responsable ni ne supprime.
        $this->app->tasks()->setStatus($this->u($this->bob), $id, 'doing');
        $this->assertStatus(403, fn () => $this->app->tasks()->update($this->u($this->bob), $id, ['title' => 'X', 'description' => '', 'assignee' => (string) $this->ann, 'due' => '', 'priority' => 'normal', 'watchers' => []]));
        $this->assertStatus(403, fn () => $this->app->tasks()->delete($this->u($this->bob), $id));
        // Observateur : voit.
        $this->app->tasks()->update($this->u($this->ann), $id, ['title' => 'Commander le ciment', 'description' => '', 'assignee' => (string) $this->bob, 'due' => '', 'priority' => 'normal', 'watchers' => [(string) $this->out]]);
        $this->assertSame($id, (int) $this->app->tasks()->show($this->u($this->out), $id)['task']['id']);
        $this->app->tasks()->delete($this->u($this->ann), $id);
        $this->assertStatus(404, fn () => $this->app->tasks()->show($this->u($this->ann), $id));
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'task.deleted' AND entity_id = ?", [$id]));
    }

    public function testValidation(): void
    {
        foreach ([['title' => ''], ['title' => str_repeat('x', 201)], ['assignee' => '999999'], ['due' => '2026-02-30'], ['priority' => 'max'], ['watchers' => ['999999']]] as $bad) {
            try {
                $this->task($this->ann, $this->bob, $bad);
                $this->fail('Validation attendue : ' . json_encode($bad));
            } catch (ValidationException) {
                $this->assertSame(0, (int) $this->app->db()->value('SELECT COUNT(*) FROM tasks'));
            }
        }
    }

    public function testNotificationsAndHistory(): void
    {
        $id = $this->task($this->ann, $this->bob);
        $this->assertSame([['title' => 'Tâche confiée par Test Ann : Commander le ciment']], $this->notifs($this->bob, 'task.assigned'));
        $this->task($this->ann, $this->ann);
        $this->assertSame([], $this->notifs($this->ann, 'task.assigned'), 'pas à soi-même');

        $this->app->tasks()->update($this->u($this->ann), $id, ['title' => 'Commander le ciment', 'description' => 'x', 'assignee' => (string) $this->boss,
            'due' => '2027-01-15', 'priority' => 'urgent', 'watchers' => [(string) $this->bob]]);
        $this->assertCount(1, $this->notifs($this->boss, 'task.assigned'), 'nouveau responsable prévenu');
        $this->app->tasks()->setStatus($this->u($this->boss), $id, 'done');
        $this->assertCount(1, $this->notifs($this->ann, 'task.done'), 'créateur prévenu');
        $fields = array_column($this->app->tasks()->show($this->u($this->ann), $id)['history'], 'field');
        foreach (['created', 'assignee', 'due', 'priority', 'status'] as $f) {
            $this->assertContains($f, $fields);
        }
        $this->assertNotNull($this->app->db()->value('SELECT done_at FROM tasks WHERE id = ?', [$id]));
        $this->app->tasks()->setStatus($this->u($this->ann), $id, 'todo');
        $this->assertNull($this->app->db()->value('SELECT done_at FROM tasks WHERE id = ?', [$id]));
    }

    public function testCommentsNotifyWithoutContentAndAttachmentsAreGuarded(): void
    {
        $id = $this->task($this->ann, $this->bob, ['watchers' => [(string) $this->out]]);
        $tmp = tempnam(sys_get_temp_dir(), 'kb');
        file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->app->tasks()->comment($this->u($this->bob), $id, 'Le fournisseur est en rupture', [['name' => 'devis.pdf', 'type' => 'application/pdf', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp)]]);
        foreach ([$this->ann, $this->out] as $who) {
            $n = $this->notifs($who, 'task.comment');
            $this->assertCount(1, $n);
            $this->assertStringNotContainsString('rupture', $n[0]['title']);
        }
        $this->assertSame([], $this->notifs($this->bob, 'task.comment'));
        $comments = $this->app->tasks()->show($this->u($this->boss), $id)['comments'];
        $this->assertSame('devis.pdf', $comments[0]['attachments'][0]['original_name']);
        $att = (int) $comments[0]['attachments'][0]['id'];
        $this->assertSame('devis.pdf', $this->app->tasks()->attachment($this->boss, $att)['original_name']);
        $this->assertStatus(404, fn () => $this->app->tasks()->attachment($this->createUser('z@kibarou.test'), $att));
        // Fichier refusé : le motif est rattaché au champ des pièces jointes, rien ne reste sur le disque.
        $bad = tempnam(sys_get_temp_dir(), 'kb');
        file_put_contents($bad, 'MZ pas un document');
        try {
            $this->app->tasks()->comment($this->u($this->bob), $id, 'x', [['name' => 'virus.exe', 'type' => 'application/octet-stream', 'tmp_name' => $bad, 'error' => 0, 'size' => filesize($bad)]]);
            $this->fail('Fichier refusé attendu');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('files', $e->errors);
        }
        $this->assertStatus(400, fn () => $this->app->tasks()->setStatus($this->u($this->bob), $id, 'archived'));
        $this->expectException(ValidationException::class);
        $this->app->tasks()->comment($this->u($this->bob), $id, '   ', []);
    }

    public function testListsAndTeam(): void
    {
        $tz = new \DateTimeZone((string) $this->app->config('app.timezone'));
        $late = $this->task($this->ann, $this->bob, ['title' => 'En retard', 'due' => (new \DateTimeImmutable('-2 days', $tz))->format('Y-m-d')]);
        $this->task($this->ann, $this->bob, ['title' => 'Sans date']);
        $this->task($this->ann, $this->bob, ['title' => 'Bientôt', 'due' => (new \DateTimeImmutable('+2 days', $tz))->format('Y-m-d'), 'priority' => 'urgent']);
        $this->task($this->ann, $this->out, ['title' => 'Autre équipe']);
        $this->assertSame(['En retard', 'Bientôt', 'Sans date'], array_column($this->app->tasks()->list($this->bob, 'mine'), 'title'));
        $this->assertTrue((bool) $this->app->tasks()->list($this->bob, 'mine')[0]['overdue']);
        $this->assertCount(4, $this->app->tasks()->list($this->ann, 'delegated'));
        $this->assertTrue($this->app->tasks()->hasTeam($this->boss));
        $this->assertFalse($this->app->tasks()->hasTeam($this->bob));
        $this->assertSame(['En retard', 'Bientôt', 'Sans date'], array_column($this->app->tasks()->list($this->boss, 'team'), 'title'));
        $this->app->tasks()->setStatus($this->u($this->bob), $late, 'done');
        $this->assertSame(['En retard'], array_column($this->app->tasks()->list($this->bob, 'done'), 'title'));
        $this->assertSame([], $this->app->tasks()->list($this->out, 'team'));
    }

    public function testDueReminderOnceFromSevenLocal(): void
    {
        $tz = new \DateTimeZone((string) $this->app->config('app.timezone'));
        $today = new \DateTimeImmutable('today', $tz);
        $id = $this->task($this->ann, $this->bob, ['due' => $today->format('Y-m-d')]);
        $this->task($this->ann, $this->bob, ['due' => $today->modify('+1 day')->format('Y-m-d')]);
        $svc = $this->app->tasks();
        $this->assertSame(0, $svc->sendDueReminders($today->setTime(6, 30)->setTimezone(new \DateTimeZone('UTC'))));
        $this->assertSame(1, $svc->sendDueReminders($today->setTime(7, 5)->setTimezone(new \DateTimeZone('UTC'))));
        $this->assertSame(0, $svc->sendDueReminders($today->setTime(7, 10)->setTimezone(new \DateTimeZone('UTC'))));
        $this->assertCount(1, $this->notifs($this->bob, 'task.due'));
        $this->app->db()->run('UPDATE tasks SET due_notified_on = NULL WHERE id = ?', [$id]);
        $this->app->tasks()->setStatus($this->u($this->bob), $id, 'done');
        $this->assertSame(0, $svc->sendDueReminders($today->setTime(8, 0)->setTimezone(new \DateTimeZone('UTC'))), 'pas pour une tâche terminée');
    }
}
