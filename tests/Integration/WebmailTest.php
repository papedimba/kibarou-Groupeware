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
        $this->assertStringContainsString('href="/webmail" target="_blank" rel="noopener"', $home, 'tuile et menu Webmail');
        $r = $this->get('/webmail', [], '10.1.2.3');
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('action="https://webmail.kibarou.test/cpsess0123456789/login/"', $r->body);
        $this->assertStringContainsString('name="session" value="abc:SESSION"', $r->body);
        $this->assertStringContainsString("form-action 'self' https://webmail.kibarou.test;", $r->headers['Content-Security-Policy']);
        $this->assertStringNotContainsString('JETON-SECRET-123', $r->body, 'jeton jamais dans une page');
        $this->assertStringNotContainsString('JETON-SECRET-123', $home);
        $this->assertSame('https://kibarou.test:2083/execute/Session/create_webmail_session_for_mail_user?login=awa.diarra&domain=kibarou.test&remote_address=10.1.2.3', $this->calls[0][0]);
        $this->assertSame('cpanel kibarou:JETON-SECRET-123', $this->calls[0][1]);
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'webmail.opened'"));
    }

    public function testCpanelErrorFallsBackToPlainLink(): void
    {
        $this->withCpanel('{"status":0,"errors":["Access denied"],"data":null}');
        $this->createUser('a@kibarou.test');
        $this->login('a@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->get('/webmail'), 'https://webmail.kibarou.test');
    }

    public function testWithoutTokenPlainLinkAndNoMailboxNoTile(): void
    {
        $this->createUser('a@kibarou.test');
        $this->createUser('ext@gmail.com');
        $this->login('a@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->get('/webmail'), 'https://webmail.kibarou.test');

        $this->cookies = [];
        $this->login('ext@gmail.com', 'Motdepasse123');
        $this->assertStringNotContainsString('href="/webmail"', $this->get('/')->body, 'pas de boîte sur le domaine : pas de tuile');
        $this->assertSame(404, $this->get('/webmail')->status);
    }

    public function testAdminSetsAnotherMailboxOnTheDomainOnly(): void
    {
        $this->createUser('admin@kibarou.test', ['admin']);
        $id = $this->createUser('ext@gmail.com');
        $this->login('admin@kibarou.test', 'Motdepasse123');
        $role = (string) $this->app->db()->value("SELECT id FROM roles WHERE slug = 'collaborateur'");
        $form = ['first_name' => 'Ext', 'last_name' => 'Erne', 'email' => 'ext@gmail.com', 'roles' => [$role]];
        $this->post("/admin/users/$id", $form + ['mailbox' => 'ext@autre.com']);
        $this->assertNull($this->app->db()->value('SELECT mailbox FROM users WHERE id = ?', [$id]), 'autre domaine refusé');
        $this->post("/admin/users/$id", $form + ['mailbox' => 'Ext.Erne@Kibarou.test']);
        $this->assertSame('ext.erne@kibarou.test', $this->app->db()->value('SELECT mailbox FROM users WHERE id = ?', [$id]));
        $this->cookies = [];
        $this->login('ext@gmail.com', 'Motdepasse123');
        $this->assertStringContainsString('href="/webmail"', $this->get('/')->body);
    }
}
