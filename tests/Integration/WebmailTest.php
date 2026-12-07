<?php

declare(strict_types=1);

namespace Tests\Integration;

/** Lot 14 : webmail de cPanel ouvert depuis l'intranet (connexion directe par l'API cPanel, sinon lien simple). */
final class WebmailTest extends IntegrationTestCase
{
    /** @var list<array{0:string,1:string}> appels faits à cPanel */
    private array $calls = [];

    private function withCpanel(string $reply): void
    {
        $this->app->db()->pdo()->rollBack();
        $this->app = test_app([], ['webmail' => ['url' => 'https://webmail.kibarou.test', 'domain' => 'kibarou.test',
            'cpanel_url' => 'https://kibarou.test:2083', 'cpanel_user' => 'kibarou', 'cpanel_token' => 'JETON-SECRET-123']]);
        $this->app->db()->pdo()->beginTransaction();
        $this->app->webmail()->useHttp(function (string $url, string $auth) use ($reply) {
            $this->calls[] = [$url, $auth];
            return $reply;
        });
    }

    public function testDirectLoginToOwnMailboxOnly(): void
    {
        $this->withCpanel('{"status":1,"errors":null,"data":{"session":"abc:SESSION","token":"/cpsess0123456789"}}');
        $this->createUser('awa.diarra@kibarou.test', ['collaborateur'], 'Motdepasse123');
        $this->login('awa.diarra@kibarou.test', 'Motdepasse123');

        $home = $this->get('/')->body;
        $this->assertStringContainsString('href="/courriel" target="_blank" rel="noopener"', $home, 'tuile et menu Webmail');
        $r = $this->get('/courriel', [], '10.1.2.3');
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('action="https://webmail.kibarou.test/cpsess0123456789/login/"', $r->body);
        $this->assertStringContainsString('name="session" value="abc:SESSION"', $r->body);
        $this->assertStringContainsString('name="goto_uri" value="/3rdparty/roundcube/"', $r->body);
        $this->assertStringContainsString("form-action 'self' https://webmail.kibarou.test;", $r->headers['Content-Security-Policy']);
        $this->assertStringNotContainsString('JETON-SECRET-123', $r->body, 'jeton jamais dans une page');
        $this->assertStringNotContainsString('JETON-SECRET-123', $home);
        $this->assertSame('https://kibarou.test:2083/execute/Session/create_webmail_session_for_mail_user?login=awa.diarra&domain=kibarou.test&remote_address=10.1.2.3', $this->calls[0][0]);
        $this->assertSame('cpanel kibarou:JETON-SECRET-123', $this->calls[0][1]);
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'webmail.opened'"));
        $this->assertSame([['Boîte mail', 'awa.diarra@kibarou.test'], ['Connexion directe', 'oui']],
            \App\Modules\Admin\AuditLabels::details((string) $this->app->db()->value("SELECT details FROM audit_logs WHERE action = 'webmail.opened'")));
    }

    public function testCpanelErrorFallsBackToPlainLink(): void
    {
        $this->withCpanel('{"status":0,"errors":["Access denied"],"data":null}');
        $this->createUser('a@kibarou.test');
        $this->login('a@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->get('/courriel'), 'https://webmail.kibarou.test');
    }

    public function testWithoutTokenPlainLinkAndNoMailboxNoTile(): void
    {
        $this->createUser('a@kibarou.test');
        $this->createUser('ext@gmail.com');
        $this->login('a@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->get('/courriel'), 'https://webmail.kibarou.test');

        $this->cookies = [];
        $this->login('ext@gmail.com', 'Motdepasse123');
        $this->assertStringNotContainsString('href="/courriel"', $this->get('/')->body, 'pas de boîte sur le domaine : pas de tuile');
        $this->assertSame(404, $this->get('/courriel')->status);
    }

    public function testOnlySuperAdminSetsAnotherMailboxOnTheDomain(): void
    {
        $db = $this->app->db();
        $this->createUser('admin@kibarou.test', ['admin']);
        $this->createUser('super@kibarou.test', ['super_admin']);
        $this->createUser('directeur@kibarou.test', ['directeur']);
        $id = $this->createUser('ext@gmail.com');
        $role = (string) $db->value("SELECT id FROM roles WHERE slug = 'collaborateur'");
        $form = ['first_name' => 'Ext', 'last_name' => 'Erne', 'email' => 'ext@gmail.com', 'roles' => [$role]];

        // Un administrateur (non super) ne rattache pas une boîte : sinon il ouvrirait celle d'un collègue sans mot de passe.
        $this->login('admin@kibarou.test', 'Motdepasse123');
        $this->post("/admin/users/$id", $form + ['mailbox' => 'compta@kibarou.test']);
        $this->assertNull($db->value('SELECT mailbox FROM users WHERE id = ?', [$id]), 'réservé au super administrateur');

        $this->cookies = [];
        $this->login('super@kibarou.test', 'Motdepasse123');
        $this->post("/admin/users/$id", $form + ['mailbox' => 'ext@autre.com']);
        $this->assertNull($db->value('SELECT mailbox FROM users WHERE id = ?', [$id]), 'autre domaine refusé');
        $this->post("/admin/users/$id", $form + ['mailbox' => 'Directeur@Kibarou.test']);
        $this->assertNull($db->value('SELECT mailbox FROM users WHERE id = ?', [$id]), 'boîte d\'un autre compte refusée');
        $this->post("/admin/users/$id", $form + ['mailbox' => ' Compta@Kibarou.test ']);
        $this->assertSame('compta@kibarou.test', $db->value('SELECT mailbox FROM users WHERE id = ?', [$id]));
        $this->assertStringContainsString('"mailbox_before_after":[null,"compta@kibarou.test"]', (string) $db->value("SELECT details FROM audit_logs WHERE action = 'user.updated' ORDER BY id DESC LIMIT 1"));

        // Champ absent (webmail non configuré) : la boîte est conservée.
        $this->post("/admin/users/$id", $form + ['phone' => '0102030405']);
        $this->assertSame('compta@kibarou.test', $db->value('SELECT mailbox FROM users WHERE id = ?', [$id]));

        $this->cookies = [];
        $this->login('ext@gmail.com', 'Motdepasse123');
        $this->assertStringContainsString('href="/courriel"', $this->get('/')->body);
    }

    public function testCrossSiteLinkCreatesNoSession(): void
    {
        $this->withCpanel('{"status":1,"data":{"session":"s","token":"/cpsess1"}}');
        $this->createUser('a@kibarou.test');
        $this->login('a@kibarou.test', 'Motdepasse123');
        $r = $this->send(new \App\Core\Request('GET', '/courriel', [], [], $this->cookies, [], ['HTTP_SEC_FETCH_SITE' => 'cross-site'] + $this->server('10.0.0.1')));
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('href="/courriel"', $r->body);
        $this->assertSame([], $this->calls);
    }

    public function testUnreadCounterReadsOnlyOwnInboxFlags(): void
    {
        $dir = sys_get_temp_dir() . '/kb-maildir-' . bin2hex(random_bytes(4));
        foreach (['a/new/1.host', 'a/cur/2.host:2,S', 'a/cur/3.host:2,', 'a/cur/4.host:2,RS', 'b/new/9.host'] as $f) {
            @mkdir(dirname("$dir/kibarou.test/$f"), 0777, true);
            touch("$dir/kibarou.test/$f");
        }
        $this->app->db()->pdo()->rollBack();
        $this->app = test_app([], ['webmail' => ['url' => 'https://webmail.kibarou.test', 'domain' => 'kibarou.test', 'cpanel_url' => '',
            'cpanel_user' => '', 'cpanel_token' => '', 'maildir' => $dir]]);
        $this->app->db()->pdo()->beginTransaction();
        $this->createUser('a@kibarou.test');
        $this->login('a@kibarou.test', 'Motdepasse123');

        $this->assertStringContainsString('data-mail-badge aria-hidden="true">2</span>', $this->get('/')->body, 'new/1 + cur/3 sans drapeau S');
        $this->assertSame(2, json_decode($this->get('/api/notifications')->body, true)['mail_unread']);
        $w = $this->app->webmail();
        $this->assertNull($w->unread(['email' => '../b@kibarou.test']), 'pas de sortie du dossier');
        $this->assertNull($w->unread(['email' => 'zz@kibarou.test']), 'boîte absente');
        $this->assertTrue($w->counterReady());
    }

    public function testSuperAdminImportsFreeMailboxesWithInvitations(): void
    {
        $this->withCpanel('{"status":1,"data":[{"email":"moussa.traore@kibarou.test"},{"email":"contact@kibarou.test"},{"email":"a@kibarou.test"},'
            . '{"email":"boite@kibarou.test"},{"email":"x@autre.test"},{"email":"kibarouc"},{"email":"jean-marc.kouame@kibarou.test"}]}');
        $db = $this->app->db();
        $this->createUser('super@kibarou.test', ['super_admin']);
        $this->createUser('a@kibarou.test', ['administrateur']);
        $db->update('users', ['mailbox' => 'boite@kibarou.test'], ['email' => 'a@kibarou.test']);

        $this->login('a@kibarou.test', 'Motdepasse123');
        $this->assertSame(403, $this->get('/admin/users/import')->status, 'réservé au super administrateur');

        $this->cookies = [];
        $this->login('super@kibarou.test', 'Motdepasse123');
        $page = $this->get('/admin/users/import')->body;
        $this->assertStringContainsString('value="moussa.traore@kibarou.test"', $page);
        $this->assertStringContainsString('value="Traore"', $page, 'nom deviné');
        $this->assertStringContainsString('value="Jean-Marc"', $page, 'prénom composé gardé');
        $this->assertStringContainsString('value="contact@kibarou.test"', $page);
        $this->assertMatchesRegularExpression('#name="rows\[\d\]\[pick\]" value="1" id="pick\d">#', $page, 'boîte générique décochée');
        foreach (['a@kibarou.test', 'boite@kibarou.test', 'x@autre.test', '>kibarouc'] as $taken) {
            $this->assertStringNotContainsString('value="' . ltrim($taken, '>') . '"', $page, "$taken : déjà pris ou hors domaine");
        }
        $role = (int) $db->value("SELECT id FROM roles WHERE slug = 'collaborateur'");
        $r = $this->post('/admin/users/import', ['role_id' => $role, 'rows' => [
            ['email' => 'moussa.traore@kibarou.test', 'pick' => '1', 'first_name' => 'Moussa', 'last_name' => 'Traoré'],
            ['email' => 'contact@kibarou.test', 'first_name' => 'Contact', 'last_name' => ''],
            ['email' => 'pirate@ailleurs.test', 'pick' => '1', 'first_name' => 'P', 'last_name' => 'P'],
            ['email' => 'moussa.traore@kibarou.test', 'pick' => '1', 'first_name' => 'Moussa', 'last_name' => 'Doublon'],
        ]]);
        $this->assertSame(302, $r->status);
        $this->assertSame('Traoré', $db->value("SELECT last_name FROM users WHERE email = 'moussa.traore@kibarou.test'"));
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM users WHERE email IN ('contact@kibarou.test', 'pirate@ailleurs.test')"), 'décochée / non listée');
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE u.email = 'moussa.traore@kibarou.test'"), 'invitation envoyée');
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.created'"));
        $this->assertStringEndsWith('/list_pops', $this->calls[0][0]);
        $flash = $this->get('/admin/users/import')->body;
        $this->assertStringContainsString('1 compte créé', $flash);
        $this->assertStringContainsString('pirate@ailleurs.test (boîte inconnue', $flash);
        $this->assertStringNotContainsString('moussa.traore@kibarou.test (', $flash, 'doublon ignoré sans erreur');

        $super = (int) $db->value("SELECT id FROM roles WHERE slug = 'super_admin'");
        $this->assertStringNotContainsString('<option value="' . $super . '"', $this->get('/admin/users/import')->body, 'super administrateur jamais proposé');
        $this->post('/admin/users/import', ['role_id' => $super, 'rows' => [['email' => 'contact@kibarou.test', 'pick' => '1', 'first_name' => 'C', 'last_name' => 'C']]]);
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM users WHERE email = 'contact@kibarou.test'"));
    }

    public function testImportShowsCpanelRefusal(): void
    {
        $this->withCpanel('{"status":0,"errors":["Permission denied"],"data":null}');
        $this->createUser('super@kibarou.test', ['super_admin']);
        $this->login('super@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('cPanel refuse la liste des boîtes : Permission denied', $this->get('/admin/users/import')->body);
    }

    public function testConfigToleratesAtSignAndMissingScheme(): void
    {
        $w = new \App\Modules\Webmail\WebmailService(['url' => 'webmail.kibarou.test', 'domain' => ' @Kibarou.test', 'cpanel_url' => '', 'cpanel_user' => '', 'cpanel_token' => ''],
            $this->app->audit(), $this->app->logger());
        $this->assertSame('https://webmail.kibarou.test', $w->url());
        $this->assertSame('a@kibarou.test', $w->mailboxFor(['email' => 'A@kibarou.test']));
    }

    public function testAdminStatusNamesMissingVariablesWithoutValues(): void
    {
        $checks = array_column((new \App\Services\SystemMonitor($this->app))->checks(), null, 'label');
        $this->assertStringContainsString('CPANEL_URL, CPANEL_USER, CPANEL_TOKEN absent(s)', $checks['Webmail']['detail']);
        $this->withCpanel('{}');
        $checks = array_column((new \App\Services\SystemMonitor($this->app))->checks(), null, 'label');
        $this->assertSame('ok', $checks['Webmail']['status']);
        $this->assertStringNotContainsString('JETON-SECRET-123', $checks['Webmail']['detail']);
    }
}
