<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Services\AppKey;
use App\Services\BackupService;

final class BackupServiceTest extends IntegrationTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/kibarou-test-backups-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function service(?Database $db = null, string $key = ''): BackupService
    {
        return new BackupService($db ?? $this->app->db(), new AppKey($this->dir . '-key', $key ?: str_repeat('ab', 32)), $this->dir, 'Africa/Abidjan');
    }

    public function testEncryptedDumpRestoresSameDataElsewhere(): void
    {
        $db = $this->app->db();
        $uid = $this->createUser('sauvegarde@kibarou.test');
        $db->update('users', ['first_name' => "L'été ; \"spécial\"\nligne 2", 'last_name' => "ok 😅 a;\x0cDROP ą х ;\x0b fin"], ['id' => $uid]);
        $db->run("INSERT INTO sessions (id, user_id, data, ip_address, user_agent, last_activity_at, created_at) VALUES (?, ?, '', '', '', UTC_TIMESTAMP(), UTC_TIMESTAMP())", [str_repeat('f', 64), $uid]);

        $name = $this->service()->run();
        $raw = (string) file_get_contents($this->dir . '/' . $name);
        $this->assertStringStartsWith('KB1', $raw);
        $this->assertStringNotContainsString('sauvegarde@kibarou.test', $raw, 'chiffrée');
        $this->assertStringNotContainsString('sauvegarde@kibarou.test', (string) @gzdecode(substr($raw, 31)), 'pas seulement compressée');
        try {
            $this->service(null, str_repeat('cd', 32))->decrypt($this->dir . '/' . $name);
            $this->fail('mauvaise clé acceptée');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $sql = $this->service()->decrypt($this->dir . '/' . $name);
        $this->assertStringContainsString('sauvegarde@kibarou.test', $sql);
        $this->assertStringNotContainsString(str_repeat('f', 64), $sql, 'sessions : structure seulement');

        // Restauration dans une autre base : mêmes données, y compris les caractères spéciaux.
        $target = new Database(['host' => getenv('TEST_DB_HOST') ?: '127.0.0.1', 'port' => 3306, 'name' => 'kibarou_test_restore',
            'user' => getenv('TEST_DB_USERNAME') ?: 'kibarou', 'pass' => getenv('TEST_DB_PASSWORD') ?: 'kibarou']);
        try {
            $target->pdo();
        } catch (\PDOException) {
            $this->markTestSkipped('Base kibarou_test_restore indisponible.');
        }
        $this->assertGreaterThan(50, $this->service($target)->restore($this->dir . '/' . $name));
        $this->assertSame("L'été ; \"spécial\"\nligne 2", $target->value('SELECT first_name FROM users WHERE email = ?', ['sauvegarde@kibarou.test']));
        $this->assertSame("ok 😅 a;\x0cDROP ą х ;\x0b fin", $target->value('SELECT last_name FROM users WHERE email = ?', ['sauvegarde@kibarou.test']), 'emoji et caractères de contrôle (revue)');
        $this->assertSame((int) $db->value('SELECT COUNT(*) FROM permissions'), (int) $target->value('SELECT COUNT(*) FROM permissions'));
        $this->assertSame(0, (int) $target->value('SELECT COUNT(*) FROM sessions'));
    }

    public function testRotationNamesAndNightly(): void
    {
        mkdir($this->dir, 0750, true);
        // 40 sauvegardes quotidiennes : on garde les 14 dernières, puis une par semaine jusqu'à 8 semaines.
        for ($i = 0; $i < 40; $i++) {
            touch($this->dir . '/kibarou-' . gmdate('Ymd', time() - $i * 86400) . '-020000.sql.gz.kb');
        }
        touch($this->dir . '/autre-fichier.txt');
        $s = $this->service();
        $s->rotate();
        $left = array_column($s->list(), 'name');
        $this->assertSame('kibarou-' . gmdate('Ymd') . '-020000.sql.gz.kb', $left[0]);
        $this->assertGreaterThanOrEqual(16, count($left));
        $this->assertLessThanOrEqual(14 + 5, count($left), 'une par semaine au-delà des 14 jours');
        $this->assertFileExists($this->dir . '/autre-fichier.txt', 'seuls les fichiers de sauvegarde sont touchés');
        $this->assertNull($s->path('../.env'));
        $this->assertNull($s->path('autre-fichier.txt'));
        $this->assertNotNull($s->path($left[0]));

        // Nuit : une seule tentative par jour, après 2 h.
        $hour = (int) (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Abidjan')))->format('G');
        $first = $s->nightly();
        $this->assertSame($hour >= 2 ? 'ok' : null, $first);
        $this->assertNull($s->nightly(), 'une fois par jour');
    }
}
