<?php

declare(strict_types=1);

namespace Tests\Integration;

final class TaskPagesTest extends IntegrationTestCase
{
    public function testCreateCommentWithPhotoMoveAndDelete(): void
    {
        $ann = $this->createUser('ann@kibarou.test');
        $bob = $this->createUser('bob@kibarou.test');
        $this->createUser('out@kibarou.test');
        $this->login('ann@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('Nouvelle tâche', $this->get('/tasks')->body);
        $this->assertStringContainsString('name="watchers[]"', $this->get('/tasks/new')->body);

        $bad = $this->post('/tasks', ['title' => '', 'assignee' => (string) $bob, 'due' => '', 'priority' => 'normal']);
        $this->assertRedirect($bad, '/tasks/new');
        $r = $this->post('/tasks', ['title' => 'Commander le ciment', 'description' => 'Pour la dalle', 'assignee' => (string) $bob, 'due' => '', 'priority' => 'urgent']);
        $id = (int) $this->app->db()->value('SELECT MAX(id) FROM tasks');
        $this->assertRedirect($r, "/tasks/$id");
        $this->assertStringContainsString('Commander le ciment', $this->get('/tasks', ['tab' => 'delegated'])->body);
        $board = $this->get('/tasks', ['tab' => 'delegated', 'view' => 'board'])->body;
        $this->assertStringContainsString('data-task-board', $board);
        $this->assertStringContainsString('data-task-board', $this->get('/tasks', ['tab' => 'delegated'])->body, 'affichage mémorisé');

        // Commentaire avec photo.
        $img = imagecreatetruecolor(800, 600);
        $path = tempnam(sys_get_temp_dir(), 'kbp');
        imagejpeg($img, $path);
        $r = $this->postFiles("/tasks/$id/comments", ['body' => 'Photo du stock'], ['files' => ['name' => ['stock.jpg'], 'type' => ['image/jpeg'],
            'tmp_name' => [$path], 'error' => [UPLOAD_ERR_OK], 'size' => [filesize($path)]]]);
        $this->assertRedirect($r, "/tasks/$id#comments");
        $att = (int) $this->app->db()->value('SELECT id FROM task_attachments WHERE task_id = ?', [$id]);
        $this->assertSame('image/webp', $this->get("/tasks/attachments/$att/thumb")->headers['Content-Type'] ?? null);
        $this->assertStringContainsString('Photo du stock', $this->get("/tasks/$id")->body);

        // Le responsable déplace (menu et JSON) ; un tiers reçoit 404 partout.
        $this->post('/logout');
        $this->login('bob@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('Commander le ciment', $this->get('/')->body, 'encart Mes tâches');
        $this->assertRedirect($this->post("/tasks/$id/status", ['status' => 'doing', 'back' => '/tasks?tab=mine']), '/tasks?tab=mine');
        $this->assertRedirect($this->post("/tasks/$id/status", ['status' => 'waiting', 'back' => 'https://evil.example']), "/tasks/$id");
        $this->assertSame('waiting', $this->app->db()->value('SELECT status FROM tasks WHERE id = ?', [$id]));
        $this->assertSame(403, $this->post("/tasks/$id/delete")->status);
        $this->post('/logout');
        $this->login('out@kibarou.test', 'Motdepasse123');
        foreach (["/tasks/$id", "/tasks/$id/edit", "/tasks/attachments/$att"] as $path) {
            $this->assertSame(404, $this->get($path)->status, $path);
        }
        $this->assertSame(404, $this->post("/tasks/$id/status", ['status' => 'done'])->status);
        $this->assertSame(404, $this->post("/tasks/$id/comments", ['body' => 'x'])->status);

        $this->post('/logout');
        $this->login('ann@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->post("/tasks/$id/delete"), '/tasks?tab=delegated');
        $this->assertSame(404, $this->get("/tasks/$id")->status);
        $this->assertSame($ann, (int) $this->app->db()->value("SELECT user_id FROM audit_logs WHERE action = 'task.deleted'"));
    }
}
