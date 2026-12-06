<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;

final class DocumentPagesTest extends IntegrationTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    /** Requête au corps brut (morceau de l'envoi découpé). */
    private function raw(string $path, array $query, string $body): \App\Core\Response
    {
        $request = new Request('POST', $path, $query, [], $this->cookies, [], ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_USER_AGENT' => 'PHPUnit',
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken(), 'CONTENT_TYPE' => 'application/octet-stream', 'CONTENT_LENGTH' => (string) strlen($body)], $body);
        return $this->app->handle($request, $this->router);
    }

    public function testDocumentFlowThroughPages(): void
    {
        $db = $this->app->db();
        $dept = $db->insert('departments', ['name' => 'Études', 'is_active' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $this->createUser('ann@kibarou.test', ['collaborateur'], 'Motdepasse123', ['department_id' => $dept]);
        $this->createUser('out@kibarou.test');

        $this->login('ann@kibarou.test', 'Motdepasse123');
        $home = $this->get('/documents')->body;
        $this->assertStringContainsString('Études', $home);
        $space = (int) $db->value('SELECT id FROM doc_spaces WHERE department_id = ?', [$dept]);
        $this->assertStringContainsString('Envoyer des fichiers', $this->get("/documents/spaces/$space")->body);
        $company = (int) $db->value("SELECT id FROM doc_spaces WHERE kind = 'company'");
        $this->assertStringNotContainsString('Envoyer des fichiers', $this->get("/documents/spaces/$company")->body, 'lecture seule');

        // Dossier puis envoi direct (sans JavaScript).
        $r = $this->post("/documents/spaces/$space/folders", ['name' => 'Notes de calcul', 'parent' => '0']);
        $folder = (int) $db->value('SELECT id FROM doc_folders WHERE space_id = ?', [$space]);
        $this->assertRedirect($r, "/documents/spaces/$space?folder=$folder");
        $tmp = tempnam(sys_get_temp_dir(), 'kbd');
        file_put_contents($tmp, self::PDF);
        $r = $this->postFiles("/documents/spaces/$space/upload", ['folder' => (string) $folder],
            ['files' => ['name' => ['note.pdf'], 'type' => [''], 'tmp_name' => [$tmp], 'error' => [UPLOAD_ERR_OK], 'size' => [strlen(self::PDF)]]]);
        $this->assertRedirect($r, "/documents/spaces/$space?folder=$folder");
        $file = (int) $db->value('SELECT id FROM doc_files WHERE name = ?', ['note.pdf']);
        $this->assertStringContainsString('note.pdf', $this->get("/documents/spaces/$space", ['folder' => (string) $folder])->body);

        // Téléchargement : en pièce jointe ; « Ouvrir » : PDF dans le navigateur.
        $d = $this->get("/documents/files/$file/download");
        $this->assertSame('application/octet-stream', $d->headers['Content-Type']);
        $this->assertStringStartsWith('attachment;', $d->headers['Content-Disposition']);
        $this->assertSame(self::PDF, file_get_contents((string) $d->file));
        $v = $this->get("/documents/files/$file/view");
        $this->assertSame('application/pdf', $v->headers['Content-Type']);
        $this->assertStringStartsWith('inline;', $v->headers['Content-Disposition']);

        // Envoi découpé par l'API JSON (nouvelle version).
        $init = $this->post('/documents/uploads', ['file' => (string) $file, 'name' => 'note.pdf', 'size' => (string) (strlen(self::PDF) + 3)]);
        $id = (int) json_decode($init->body, true)['id'];
        $this->assertSame(422, $this->raw("/documents/uploads/$id/chunk", ['offset' => '9'], 'x')->status);
        $this->assertSame(strlen(self::PDF) + 3, (int) json_decode($this->raw("/documents/uploads/$id/chunk", ['offset' => '0'], self::PDF . "%v2")->body, true)['received']);
        $done = json_decode($this->post("/documents/uploads/$id/finish", ['note' => 'indice B'])->body, true);
        $this->assertSame($file, (int) $done['file']);
        $sheet = $this->get("/documents/files/$file")->body;
        $this->assertStringContainsString('Version 2', $sheet);
        $this->assertStringContainsString('indice B', $sheet);

        // Recherche, suivi, corbeille de ses propres fichiers.
        $this->assertStringContainsString('note.pdf', $this->get('/documents/search', ['q' => 'note'])->body);
        $this->assertRedirect($this->post("/documents/spaces/$space/follow", ['folder' => (string) $folder, 'on' => '1']), "/documents/spaces/$space?folder=$folder");
        $this->assertRedirect($this->post("/documents/files/$file/delete"), "/documents/spaces/$space?folder=$folder");
        $this->assertSame(404, $this->get("/documents/files/$file")->status);
        $this->assertSame(403, $this->get("/documents/spaces/$space/trash")->status, 'corbeille : gestionnaires');
        $this->post('/logout');

        // Sans droit sur l'espace : 404 partout.
        $this->login('out@kibarou.test', 'Motdepasse123');
        $this->assertStringNotContainsString('Études', $this->get('/documents')->body);
        foreach (["/documents/spaces/$space", "/documents/files/$file/download"] as $path) {
            $this->assertSame(404, $this->get($path)->status, $path);
        }
        $this->assertSame(404, $this->post("/documents/spaces/$space/folders", ['name' => 'X'])->status);
        $this->assertSame(404, $this->post('/documents/uploads', ['space' => (string) $space, 'name' => 'a.pdf', 'size' => '10'])->status);
        $this->assertSame([], $db->fetchAll("SELECT id FROM doc_files WHERE name LIKE 'a.pdf'"));
    }

    public function testProjectSpaceAndAdminUsage(): void
    {
        $chef = $this->createUser('chef@kibarou.test', ['chef_service']);
        $this->createUser('adm@kibarou.test', ['admin']);
        $this->login('chef@kibarou.test', 'Motdepasse123');
        $this->post('/projects', ['name' => 'Pont', 'status' => 'active', 'lead' => (string) $chef, 'members' => []]);
        $pid = (int) $this->app->db()->value('SELECT MAX(id) FROM projects');
        $this->assertStringContainsString('Créer les documents du projet', $this->get("/projects/$pid")->body);
        $r = $this->post("/projects/$pid/documents");
        $space = (int) $this->app->db()->value('SELECT id FROM doc_spaces WHERE project_id = ?', [$pid]);
        $this->assertRedirect($r, "/documents/spaces/$space");
        $this->assertStringContainsString('Documents du projet', $this->get("/projects/$pid")->body);
        $this->post('/logout');

        $this->login('adm@kibarou.test', 'Motdepasse123');
        $this->assertStringNotContainsString('Envoyer des fichiers', $this->get("/documents/spaces/$space")->body, 'administrateur : lecture (projects.view_all), sans plus');
        $this->assertRedirect($this->post('/documents/spaces', ['name' => 'Comité']), '/documents/spaces/' . ((int) $this->app->db()->value("SELECT MAX(id) FROM doc_spaces WHERE kind = 'custom'")) . '/settings');
        $tmp = tempnam(sys_get_temp_dir(), 'kbd');
        file_put_contents($tmp, self::PDF);
        $company = (int) $this->app->db()->value("SELECT id FROM doc_spaces WHERE kind = 'company'");
        $this->app->documents()->store($this->app->db()->fetch("SELECT * FROM users WHERE email = 'adm@kibarou.test'"), $company, null, $tmp, 'charte.pdf');
        $admin = $this->get('/admin')->body;
        $this->assertStringContainsString('Documents : espace disque', $admin);
        $this->assertStringContainsString('Entreprise', $admin);
    }
}
