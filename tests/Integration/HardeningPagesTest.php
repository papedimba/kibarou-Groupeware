<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Services\SystemMonitor;

final class HardeningPagesTest extends IntegrationTestCase
{
    public function testBackupsPageIsSuperAdminOnlyWithPasswordForDownloads(): void
    {
        $this->createUser('adm@kibarou.test', ['admin']);
        $this->createUser('super@kibarou.test', ['super_admin']);

        $this->login('adm@kibarou.test', 'Motdepasse123');
        $this->assertSame(403, $this->get('/admin/backups')->status);
        $this->assertSame(403, $this->post('/admin/backups/download', ['what' => 'key', 'password' => 'Motdepasse123'])->status);
        $home = $this->get('/admin')->body;
        $this->assertStringContainsString('État du système', $home);
        $this->assertStringContainsString('Recommandée, pas encore activée par', $home);
        $this->post('/logout');

        $this->login('super@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->post('/admin/backups'), '/admin/backups');
        $page = $this->get('/admin/backups')->body;
        $this->assertMatchesRegularExpression('/kibarou-\d{8}-\d{6}\.sql\.gz\.kb/', $page);
        preg_match('/value="(kibarou-\d{8}-\d{6}\.sql\.gz\.kb)"/', $page, $m);
        $this->assertRedirect($this->post('/admin/backups/download', ['what' => 'backup', 'name' => $m[1], 'password' => 'mauvais']), '/admin/backups');
        $ok = $this->post('/admin/backups/download', ['what' => 'backup', 'name' => $m[1], 'password' => 'Motdepasse123']);
        $this->assertSame(200, $ok->status);
        $this->assertNotNull($ok->file);
        $this->assertSame(404, $this->post('/admin/backups/download', ['what' => 'backup', 'name' => '../../.env', 'password' => 'Motdepasse123'])->status);
        $key = $this->post('/admin/backups/download', ['what' => 'key', 'password' => 'Motdepasse123']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}\n$/', $key->body);
        $this->assertSame(2, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action IN ('backup.downloaded', 'backup.key_downloaded')"));
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'backup.download_refused'"));
    }

    public function testReviewFixes(): void
    {
        $db = $this->app->db();
        // backups.manage donné à un autre rôle : toujours refusé, réservé au super administrateur.
        $this->createUser('adm@kibarou.test', ['admin']);
        $db->run("INSERT INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'admin' AND p.slug = 'backups.manage'");
        $this->app->rbac()->flush();
        $this->login('adm@kibarou.test', 'Motdepasse123');
        $this->assertSame(403, $this->get('/admin/backups')->status);
        $this->assertSame(403, $this->post('/admin/backups/download', ['what' => 'key', 'password' => 'Motdepasse123'])->status);
        $this->post('/logout');

        // Mot de passe redemandé : mêmes limites que la connexion ; code exigé si la 2FA est active.
        $uid = $this->createUser('super@kibarou.test', ['super_admin']);
        $this->login('super@kibarou.test', 'Motdepasse123');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/backups/download', ['what' => 'key', 'password' => 'faux' . $i]);
        }
        $this->assertSame(429, $this->post('/admin/backups/download', ['what' => 'key', 'password' => 'Motdepasse123'])->status);
        $db->run("DELETE FROM login_attempts WHERE email = 'super@kibarou.test'");
        $secret = \App\Modules\Auth\TwoFactorService::newSecret();
        $this->app->twoFactor()->enable($db->fetch('SELECT * FROM users WHERE id = ?', [$uid]), $secret, \App\Modules\Auth\TwoFactorService::code($secret, intdiv(time(), 30)));
        $this->assertRedirect($this->post('/admin/backups/download', ['what' => 'key', 'password' => 'Motdepasse123']), '/admin/backups');
        $ok = $this->post('/admin/backups/download', ['what' => 'key', 'password' => 'Motdepasse123', 'code' => \App\Modules\Auth\TwoFactorService::code($secret, intdiv(time(), 30) + 1)]);
        $this->assertSame(200, $ok->status);
        $this->assertStringContainsString('id="bk-code"', $this->get('/admin/backups')->body);
    }

    public function testAlertsOncePerDay(): void
    {
        $db = $this->app->db();
        $this->createUser('super@kibarou.test', ['super_admin']);
        $monitor = new SystemMonitor($this->app);
        $db->run("REPLACE INTO settings (`key`, `value`, updated_at) VALUES ('cron_last_run', ?, UTC_TIMESTAMP())", [gmdate('Y-m-d H:i:s', time() - 300)]);
        $this->assertFalse($monitor->alertIfCronLate(), 'tâche planifiée à l\'heure');
        $db->run("UPDATE settings SET `value` = ? WHERE `key` = 'cron_last_run'", [gmdate('Y-m-d H:i:s', time() - 7200)]);
        $this->assertTrue($monitor->alertIfCronLate());
        $this->assertFalse($monitor->alertIfCronLate(), 'une alerte par jour');

        $monitor->alertBackupFailed('disque plein');
        $monitor->alertBackupFailed('disque plein');
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM mail_queue WHERE subject LIKE '%sauvegarde de la nuit%'"));
        $statuses = array_column($monitor->checks(), 'status', 'label');
        $this->assertSame('danger', $statuses['Tâche planifiée (CRON)']);
    }
}
