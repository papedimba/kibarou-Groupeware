<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\HttpException;
use App\Core\ValidationException;
use App\Modules\Documents\DocumentService;

final class DocumentServiceTest extends IntegrationTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    private DocumentService $docs;
    private string $tmp;
    private int $company;
    private int $dept;
    private int $chef;
    private int $ann;
    private int $bob;
    private int $out;
    private int $dir;
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->app->db();
        $this->docs = $this->app->documents();
        $this->tmp = sys_get_temp_dir() . '/kb-doc-' . bin2hex(random_bytes(4));
        mkdir($this->tmp, 0777, true);
        $this->dept = $db->insert('departments', ['name' => 'Travaux', 'is_active' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $this->chef = $this->createUser('chef@kibarou.test', ['chef_service'], 'Motdepasse123', ['department_id' => $this->dept]);
        $db->update('departments', ['manager_user_id' => $this->chef], ['id' => $this->dept]);
        $this->ann = $this->createUser('ann@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $this->dept]);
        $this->bob = $this->createUser('bob@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $this->dept]);
        $this->out = $this->createUser('out@kibarou.test');
        $this->dir = $this->createUser('dir@kibarou.test', ['directeur']);
        $this->admin = $this->createUser('adm@kibarou.test', ['admin']);
        $this->company = (int) $db->value("SELECT id FROM doc_spaces WHERE kind = 'company'");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
        parent::tearDown();
    }

    private function u(int $id): array
    {
        return $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    private function tmpFile(string $content): string
    {
        $path = $this->tmp . '/' . bin2hex(random_bytes(6));
        file_put_contents($path, $content);
        return $path;
    }

    private function put(int $user, int $space, ?int $folder, string $name, string $content = self::PDF, ?int $file = null): int
    {
        return $this->docs->store($this->u($user), $space, $folder, $this->tmpFile($content), $name, $file);
    }

    private function deptSpace(): int
    {
        $this->docs->spaces($this->u($this->ann));
        return (int) $this->app->db()->value('SELECT id FROM doc_spaces WHERE department_id = ?', [$this->dept]);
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

    private function rejected(string $name, string $content): string
    {
        try {
            $this->put($this->dir, $this->company, null, $name, $content);
        } catch (ValidationException $e) {
            return $e->errors['file'];
        }
        $this->fail('Fichier accepté à tort : ' . $name);
    }

    private function zip(array $entries): string
    {
        $path = $this->tmp . '/z' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        foreach ($entries as $n => $c) {
            $zip->addFromString($n, $c);
        }
        $zip->close();
        return (string) file_get_contents($path);
    }

    private function docx(bool $macros = false): string
    {
        return $this->zip(['[Content_Types].xml' => '<Types><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
            'word/document.xml' => '<w:document/>'] + ($macros ? ['word/vbaProject.bin' => 'VBA'] : []));
    }

    public function testRightsPerSpaceKind(): void
    {
        $dept = $this->deptSpace();
        $roles = fn (int $user) => array_column($this->docs->spaces($this->u($user)), 'role', 'id');
        // Entreprise : tout le monde lit, la direction gère. Service : membres contribuent, responsable gère, autres rien.
        $this->assertSame([$this->company => 'read', $dept => 'write'], $roles($this->ann));
        $this->assertSame([$this->company => 'read', $dept => 'manage'], $roles($this->chef));
        $this->assertSame([$this->company => 'manage'], $roles($this->dir));
        $this->assertSame([$this->company => 'manage'], $roles($this->admin), 'pas d\'accès implicite des administrateurs');
        $this->assertStatus(404, fn () => $this->docs->browse($this->u($this->out), $dept, null));
        $this->assertStatus(403, fn () => $this->docs->createFolder($this->u($this->ann), $this->company, null, 'Procédures'));

        // Projet : membres contribuent, chef gère, view_all lit ; créé à la demande par le chef seulement.
        $chef = $this->u($this->chef);
        $pid = $this->app->projects()->create($chef, ['name' => 'Pont', 'status' => 'active', 'lead' => (string) $this->chef, 'members' => [(string) $this->bob]]);
        $this->assertStatus(403, fn () => $this->docs->createProjectSpace($this->u($this->bob), $pid));
        $ps = $this->docs->createProjectSpace($chef, $pid);
        $this->assertSame($ps, $this->docs->createProjectSpace($chef, $pid), 'idempotent');
        $this->assertSame('write', $roles($this->bob)[$ps]);
        $this->assertSame('read', $roles($this->dir)[$ps]);
        $this->assertArrayNotHasKey($ps, $roles($this->ann));
        $this->assertNull($this->docs->projectSpaceId($this->u($this->ann), $pid));
        // Projet supprimé : archivé, lecture seule pour tous.
        $this->put($this->bob, $ps, null, 'devis.pdf');
        $this->app->db()->update('projects', ['deleted_at' => now_utc()], ['id' => $pid]);
        $this->assertSame('read', $roles($this->chef)[$ps]);
        $this->assertStatus(403, fn () => $this->put($this->chef, $ps, null, 'autre.pdf'));

        // Espace libre : créé par un administrateur (gestionnaire), membres par rôle ; toujours un gestionnaire.
        $this->assertStatus(403, fn () => $this->docs->createSpace($this->u($this->dir), 'Direction'));
        $cs = $this->docs->createSpace($this->u($this->admin), 'Comité');
        $this->assertSame('manage', $roles($this->admin)[$cs]);
        $this->docs->saveSpace($this->u($this->admin), $cs, 'Comité de direction', [$this->admin => 'manage', $this->ann => 'read', $this->out => '']);
        $this->assertSame('read', $roles($this->ann)[$cs]);
        $this->assertArrayNotHasKey($cs, $roles($this->out));
        $this->assertStatus(403, fn () => $this->docs->spaceMembers($this->u($this->ann), $cs));
        try {
            $this->docs->saveSpace($this->u($this->admin), $cs, 'X', [$this->ann => 'write']);
            $this->fail('un gestionnaire est obligatoire');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('members', $e->errors);
        }

        // Service désactivé : archivé.
        $this->app->db()->update('departments', ['is_active' => 0], ['id' => $this->dept]);
        $this->assertSame('read', $roles($this->chef)[$dept]);
    }

    public function testFoldersFilesVersionsAndChecks(): void
    {
        $dept = $this->deptSpace();
        $ann = $this->u($this->ann);
        $plans = $this->docs->createFolder($ann, $dept, null, 'Plans');
        $sub = $this->docs->createFolder($ann, $dept, $plans, 'Niveau 1');
        try {
            $this->docs->createFolder($ann, $dept, null, 'plans');
            $this->fail('doublon');
        } catch (ValidationException) {
        }
        // Profondeur limitée à 8.
        $parent = $sub;
        for ($i = 3; $i <= 8; $i++) {
            $parent = $this->docs->createFolder($ann, $dept, $parent, "N$i");
        }
        $this->expectValidation(fn () => $this->docs->createFolder($ann, $dept, $parent, 'N9'));
        $this->expectValidation(fn () => $this->docs->moveFolder($ann, $plans, $sub), 'pas dans son propre sous-dossier');

        // Nom hostile neutralisé ; même nom dans le même dossier → nouvelle version.
        $f = $this->put($this->ann, $dept, $plans, '../../<script>Plan "A".pdf');
        $this->assertSame('scriptPlan A.pdf', $this->app->db()->value('SELECT name FROM doc_files WHERE id = ?', [$f]));
        $v2 = self::PDF . "% v2\n";
        $this->assertSame($f, $this->put($this->bob, $dept, $plans, 'scriptPlan A.pdf', $v2));
        $show = $this->docs->file($ann, $f);
        $this->assertSame([2, 1], array_map('intval', array_column($show['versions'], 'number')));
        $this->assertSame(hash('sha256', $v2), $show['versions'][0]['sha256']);
        $this->assertSame($v2, file_get_contents($this->docs->download($ann, $f)['path']));
        $old = (int) $show['versions'][1]['id'];
        $this->assertSame(self::PDF, file_get_contents($this->docs->download($ann, null, $old)['path']));
        $this->expectValidation(fn () => $this->put($this->ann, $dept, null, 'x.docx', $this->docx(), $f), 'même type');
        // Rétablir la version 1 : version 3, même fichier sur le disque.
        $this->docs->restoreVersion($ann, $old);
        $this->assertSame(self::PDF, file_get_contents($this->docs->download($ann, $f)['path']));
        $this->assertSame(3, (int) $this->docs->file($ann, $f)['versions'][0]['number']);
        // Renommer garde l'extension ; déplacer à la racine ; journal.
        $this->docs->updateFile($ann, $f, 'Plan masse', 'Version validée');
        $this->docs->moveFile($ann, $f, null);
        $this->assertSame(['moved', 'renamed', 'restored_version', 'version', 'created'], array_column($this->docs->file($ann, $f)['history'], 'action'));
        $this->assertSame('Plan masse.pdf', $this->docs->file($ann, $f)['file']['name']);

        // Recherche limitée aux espaces visibles.
        $this->assertCount(1, $this->docs->search($ann, 'masse')['files']);
        $this->assertCount(1, $this->docs->search($ann, 'validée')['files']);
        $this->assertSame([], $this->docs->search($this->u($this->out), 'masse')['files']);
        $this->assertStatus(404, fn () => $this->docs->download($this->u($this->out), $f));
        $this->assertStatus(404, fn () => $this->docs->download($this->u($this->out), null, $old));
        $this->assertSame([$f], array_map('intval', array_column($this->docs->recent($ann), 'id')));

        // Types : contenu vérifié, cohérent avec l'extension.
        $type = $this->rejected('page.html', '<html><script>alert(1)</script></html>');
        $this->assertStringContainsString('pas accepté', $type);
        $this->assertSame($type, $this->rejected('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'));
        $this->assertSame($type, $this->rejected('outil.pdf', "MZ\x90\x00" . str_repeat("\x00", 200)));
        $this->assertSame($type, $this->rejected('note.txt', '<!DOCTYPE html><html><body>x</body></html>'));
        $this->assertSame($type, $this->rejected('rapport.docx', $this->docx(true)));
        $this->assertSame($type, $this->rejected('plan.pdf', $this->docx()));
        $this->assertGreaterThan(0, $this->put($this->dir, $this->company, null, 'contrat.docx', $this->docx()));
        $this->assertGreaterThan(0, $this->put($this->dir, $this->company, null, 'plan.dwg', 'AC1032' . str_repeat("\x00", 100)));
        $this->assertGreaterThan(0, $this->put($this->dir, $this->company, null, 'liste.csv', "nom;prix\nciment;10\n"));
        // Photo : vignette.
        $img = imagecreatetruecolor(800, 400);
        ob_start();
        imagejpeg($img);
        $jpg = $this->put($this->dir, $this->company, null, 'chantier.jpg', (string) ob_get_clean());
        $this->assertNotNull($this->docs->download($this->u($this->ann), $jpg)['thumb']);
    }

    public function testTrashRestoreAndPurge(): void
    {
        $dept = $this->deptSpace();
        $ann = $this->u($this->ann);
        $chef = $this->u($this->chef);
        $plans = $this->docs->createFolder($ann, $dept, null, 'Plans');
        $sub = $this->docs->createFolder($ann, $dept, $plans, 'Niveau 1');
        $a = $this->put($this->ann, $dept, $sub, 'a.pdf');
        $b = $this->put($this->bob, $dept, $plans, 'b.pdf');
        $path = $this->docs->download($ann, $a)['path'];

        // Contributeur : seulement ses fichiers ; un dossier non vide : gestionnaire seulement.
        $this->assertStatus(403, fn () => $this->docs->deleteFile($ann, $b));
        $this->assertStatus(403, fn () => $this->docs->deleteFolder($ann, $plans));
        $this->assertStatus(403, fn () => $this->docs->trash($ann, $dept));
        $this->docs->deleteFile($this->u($this->bob), $b);
        $this->docs->deleteFolder($chef, $plans);
        $this->assertStatus(404, fn () => $this->docs->file($ann, $a));
        $this->assertSame([], $this->docs->search($ann, 'a.pdf')['files']);
        $trash = $this->docs->trash($chef, $dept);
        $this->assertSame([$plans], array_map('intval', array_column($trash['folders'], 'id')), 'seul le dossier racine de la suppression');
        $this->assertSame([$b], array_map('intval', array_column($trash['files'], 'id')));

        // Restaurer le dossier : son contenu revient ; le fichier supprimé à part reste à la corbeille, puis revient à la racine (dossier parti).
        $this->docs->restore($chef, 'folder', $plans);
        $this->assertSame('a.pdf', $this->docs->file($ann, $a)['file']['name']);
        $this->assertStatus(404, fn () => $this->docs->file($ann, $b));
        $this->docs->deleteFolder($chef, $plans);
        $this->docs->restore($chef, 'file', $b);
        $this->assertNull($this->docs->file($ann, $b)['file']['folder_id']);

        // Purge manuelle (audit) puis automatique après 30 jours : fichiers effacés du disque.
        $this->docs->purge($chef, 'folder', $plans);
        $this->assertFileDoesNotExist($path);
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'document.purged'"));
        $bPath = $this->docs->download($ann, $b)['path'];
        $this->docs->deleteFile($chef, $b);
        $this->assertSame(['trash' => 0, 'uploads' => 0], $this->docs->purgeExpired());
        $this->app->db()->run('UPDATE doc_files SET deleted_at = UTC_TIMESTAMP() - INTERVAL 31 DAY WHERE id = ?', [$b]);
        $this->assertSame(['trash' => 1, 'uploads' => 0], $this->docs->purgeExpired());
        $this->assertFileDoesNotExist($bPath);
        $this->assertNull($this->app->db()->value('SELECT id FROM doc_files WHERE id = ?', [$b]));
    }

    public function testChunkedUploadAndFollowers(): void
    {
        $dept = $this->deptSpace();
        $ann = $this->u($this->ann);
        $plans = $this->docs->createFolder($ann, $dept, null, 'Plans');
        $this->docs->follow($this->u($this->chef), $dept, null, true);
        $this->docs->follow($ann, $dept, $plans, true);
        $this->docs->follow($this->u($this->bob), $dept, $plans, true);
        // Bob quitte le service : il ne reçoit plus rien de cet espace.
        $this->app->db()->update('users', ['department_id' => null], ['id' => $this->bob]);

        $content = self::PDF . str_repeat('%' . random_bytes(1000) . "\n", 9000); // ~9 Mo : 3 morceaux
        $chunks = str_split($content, DocumentService::CHUNK);
        $this->expectValidation(fn () => $this->docs->startUpload($ann, ['space' => $dept, 'name' => 'gros.pdf', 'size' => DocumentService::MAX_BYTES + 1]));
        $this->expectValidation(fn () => $this->docs->startUpload($ann, ['space' => $dept, 'name' => 'gros.exe', 'size' => 10]));
        $this->assertStatus(404, fn () => $this->docs->startUpload($this->u($this->out), ['space' => $dept, 'name' => 'gros.pdf', 'size' => 10]));
        $id = $this->docs->startUpload($ann, ['space' => $dept, 'folder' => $plans, 'name' => 'gros.pdf', 'size' => strlen($content)]);
        $this->assertStatus(404, fn () => $this->docs->chunk($this->u($this->bob), $id, 0, $chunks[0]));
        $this->assertSame(strlen($chunks[0]), $this->docs->chunk($ann, $id, 0, $chunks[0]));
        $this->expectValidation(fn () => $this->docs->chunk($ann, $id, strlen($chunks[0]) + 5, $chunks[1]), 'trou');
        $this->expectValidation(fn () => $this->docs->finishUpload($ann, $id, []), 'incomplet');
        // Reprise : le morceau 2 renvoyé après un échec.
        $this->docs->chunk($ann, $id, strlen($chunks[0]), 'garbage');
        $off = strlen($chunks[0]);
        foreach (array_slice($chunks, 1) as $c) {
            $off = $this->docs->chunk($ann, $id, $off, $c);
        }
        $this->assertCount(3, $chunks);
        $this->expectValidation(fn () => $this->docs->chunk($ann, $id, $off, 'x'), 'dépasse la taille annoncée');
        $file = $this->docs->finishUpload($ann, $id, ['description' => 'Plan général']);
        $this->assertSame(hash('sha256', $content), $this->docs->file($ann, $file)['versions'][0]['sha256']);
        $this->assertNull($this->app->db()->value('SELECT id FROM doc_uploads WHERE id = ?', [$id]));

        // Notifications : abonnés du dossier et de la racine, jamais soi-même ni qui a perdu l'accès.
        $notified = array_map('intval', array_column($this->app->db()->fetchAll("SELECT user_id FROM notifications WHERE type = 'document.added'"), 'user_id'));
        $this->assertSame([$this->chef], $notified);

        // Envoi abandonné nettoyé après 24 h.
        $stale = $this->docs->startUpload($ann, ['file' => $file, 'name' => 'gros.pdf', 'size' => 100]);
        $this->app->db()->run('UPDATE doc_uploads SET created_at = UTC_TIMESTAMP() - INTERVAL 25 HOUR WHERE id = ?', [$stale]);
        $this->assertSame(['trash' => 0, 'uploads' => 1], $this->docs->purgeExpired());
    }

    public function testReviewFixes(): void
    {
        $dept = $this->deptSpace();
        $ann = $this->u($this->ann);
        $chef = $this->u($this->chef);
        $db = $this->app->db();

        // Morceau en retard : la taille réelle du fichier fait foi, aucun trou rempli de zéros.
        $id = $this->docs->startUpload($ann, ['space' => $dept, 'name' => 'a.pdf', 'size' => 30]);
        $this->docs->chunk($ann, $id, 0, str_repeat('a', 20));
        $this->docs->chunk($ann, $id, 0, str_repeat('b', 10)); // ancien envoi qui arrive tard : le fichier revient à 10 octets
        $this->expectValidation(fn () => $this->docs->chunk($ann, $id, 20, str_repeat('c', 10)), 'trou après un morceau en retard');
        // Pas plus de 10 envois ouverts par personne.
        for ($i = 0; $i < 9; $i++) {
            $this->docs->startUpload($ann, ['space' => $dept, 'name' => "f$i.pdf", 'size' => 10]);
        }
        $this->expectValidation(fn () => $this->docs->startUpload($ann, ['space' => $dept, 'name' => 'g.pdf', 'size' => 10]), 'limite d\'envois ouverts');
        $this->assertGreaterThanOrEqual(256 * 1024, DocumentService::chunkSize());

        // Sous-dossier et parent mis à la corbeille au même instant : restaurer le parent ne ressort pas le contenu du sous-dossier.
        $x = $this->docs->createFolder($ann, $dept, null, 'X');
        $sub = $this->docs->createFolder($ann, $dept, $x, 'S');
        $inSub = $this->put($this->ann, $dept, $sub, 'dans-s.pdf');
        $this->docs->deleteFolder($chef, $sub);
        $this->docs->deleteFolder($chef, $x);
        $at = (string) $db->value('SELECT deleted_at FROM doc_folders WHERE id = ?', [$x]);
        $db->run('UPDATE doc_folders SET deleted_at = ? WHERE id = ?', [$at, $sub]);
        $db->run('UPDATE doc_files SET deleted_at = ? WHERE id = ?', [$at, $inSub]);
        $this->docs->restore($chef, 'folder', $x);
        $this->assertStatus(404, fn () => $this->docs->file($ann, $inSub));
        $this->assertSame([$sub], array_map('intval', array_column($this->docs->trash($chef, $dept)['folders'], 'id')));

        // Purge automatique de corbeilles imbriquées : une seule entrée d'audit par élément réellement supprimé.
        $this->docs->deleteFolder($chef, $x);
        $db->run('UPDATE doc_folders SET deleted_at = UTC_TIMESTAMP() - INTERVAL 31 DAY WHERE id IN (?, ?)', [$x, $sub]);
        $db->run('UPDATE doc_folders SET trash_root = 1 WHERE id = ?', [$sub]);
        $before = (int) $db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'document.purged'");
        $purged = $this->docs->purgeExpired()['trash'];
        $this->assertSame($purged, (int) $db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'document.purged'") - $before);
        $this->assertSame(1, $purged, 'le sous-dossier part avec son parent (purgé d\'abord) : pas de seconde entrée');
        $this->assertNull($db->value('SELECT id FROM doc_folders WHERE id IN (?, ?)', [$x, $sub]));
    }

    private function expectValidation(callable $fn, string $why = ''): void
    {
        try {
            $fn();
            $this->fail('ValidationException attendue ' . $why);
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
