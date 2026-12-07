<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Auth\TwoFactorService;

final class TwoFactorTest extends IntegrationTestCase
{
    public function testRfc6238Vectors(): void
    {
        // RFC 6238 annexe B (SHA-1, secret ASCII « 12345678901234567890 »), 8 derniers chiffres tronqués à 6.
        $secret = TwoFactorService::base32('12345678901234567890');
        $this->assertSame('12345678901234567890', TwoFactorService::unbase32($secret));
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $t => $code) {
            $this->assertSame($code, TwoFactorService::code($secret, intdiv($t, 30)), "t=$t");
        }
        $this->assertSame(intdiv(1111111109, 30) - 1, TwoFactorService::matchStep($secret, TwoFactorService::code($secret, intdiv(1111111109, 30) - 1), 1111111109), 'un pas de retard toléré');
        $this->assertNull(TwoFactorService::matchStep($secret, TwoFactorService::code($secret, intdiv(1111111109, 30) - 2), 1111111109), 'deux pas : refusé');
        $this->assertNull(TwoFactorService::matchStep($secret, 'abcdef'));
    }

    public function testLoginWithCodeRecoveryAndTrustedDevice(): void
    {
        $uid = $this->createUser('deuxfa@kibarou.test');
        $tf = $this->app->twoFactor();
        $this->login('deuxfa@kibarou.test', 'Motdepasse123');
        $page = $this->get('/profile/security')->body;
        preg_match('/data-totp-secret>([A-Z2-7 ]+)</', $page, $m);
        $secret = str_replace(' ', '', $m[1]);
        $this->assertStringContainsString('otpauth://totp/', $page);
        $this->assertRedirect($this->post('/profile/security/enable', ['code' => '000000', 'password' => 'Motdepasse123']), '/profile/security');
        $this->assertNull($this->app->db()->value('SELECT totp_enabled_at FROM users WHERE id = ?', [$uid]));
        $this->post('/profile/security/enable', ['code' => TwoFactorService::code($secret, intdiv(time(), 30)), 'password' => 'faux']);
        $this->assertNull($this->app->db()->value('SELECT totp_enabled_at FROM users WHERE id = ?', [$uid]), 'mot de passe exigé (revue)');
        $this->assertRedirect($this->post('/profile/security/enable', ['code' => TwoFactorService::code($secret, intdiv(time(), 30)), 'password' => 'Motdepasse123']), '/profile/security');
        $page = $this->get('/profile/security')->body;
        preg_match_all('/<li><code>([a-z2-7]{5}-[a-z2-7]{5})<\/code><\/li>/', $page, $codes);
        $this->assertCount(10, $codes[1], 'codes affichés une fois');
        $this->assertStringNotContainsString('<li><code>', $this->get('/profile/security')->body, 'puis plus jamais');
        $this->assertNotSame($secret, $this->app->db()->value('SELECT totp_secret FROM users WHERE id = ?', [$uid]), 'secret chiffré en base');
        $this->post('/logout');

        // Mot de passe juste : pas encore connecté, code demandé.
        $this->assertRedirect($this->login('deuxfa@kibarou.test', 'Motdepasse123'), '/login/code');
        $this->assertRedirect($this->get('/'), '/login');
        $this->assertRedirect($this->post('/login/code', ['code' => '000000']), '/login/code');
        // Le code déjà utilisé à l'activation est refusé (anti-rejeu) ; le pas suivant passe.
        $this->assertRedirect($this->post('/login/code', ['code' => TwoFactorService::code($secret, intdiv(time(), 30))]), '/login/code');
        $res = $this->post('/login/code', ['code' => TwoFactorService::code($secret, intdiv(time(), 30) + 1), 'remember' => '1']);
        $this->assertRedirect($res, '/');
        $cookie = array_values(array_filter($res->cookies, static fn ($c) => $c['name'] === TwoFactorService::DEVICE_COOKIE))[0]['value'] ?? null;
        $this->assertNotNull($cookie);
        $this->assertSame(200, $this->get('/')->status);
        $this->post('/logout');

        // Appareil de confiance : pas de code.
        $this->assertSame($cookie, $this->cookies[TwoFactorService::DEVICE_COOKIE]);
        $this->assertRedirect($this->login('deuxfa@kibarou.test', 'Motdepasse123'), '/');
        $this->post('/logout');
        unset($this->cookies[TwoFactorService::DEVICE_COOKIE]);

        // Code de secours : une seule fois.
        $this->login('deuxfa@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->post('/login/code', ['code' => strtoupper($codes[1][0])]), '/');
        $this->assertSame(9, $tf->remainingCodes($uid));
        $this->post('/logout');
        $this->login('deuxfa@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->post('/login/code', ['code' => $codes[1][0]]), '/login/code');

        // 5 erreurs : retour au mot de passe.
        for ($i = 0; $i < 4; $i++) {
            $this->post('/login/code', ['code' => '111111']);
        }
        $this->assertRedirect($this->get('/login/code'), '/login');
        $this->assertGreaterThanOrEqual(5, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.2fa_failed' AND user_id = ?", [$uid]));
    }

    public function testDisableAndAdminReset(): void
    {
        $uid = $this->createUser('perdu@kibarou.test');
        $this->createUser('chef@kibarou.test', ['admin']);
        $this->createUser('super@kibarou.test', ['super_admin']);
        $tf = $this->app->twoFactor();
        $user = $this->app->db()->fetch('SELECT * FROM users WHERE id = ?', [$uid]);
        $secret = TwoFactorService::newSecret();
        $codes = $tf->enable($user, $secret, TwoFactorService::code($secret, intdiv(time(), 30)));
        $this->assertCount(10, $codes);
        $tf->trustDevice($uid, 'Téléphone');

        // Désactivation : mot de passe et code exigés.
        $this->login('perdu@kibarou.test', 'Motdepasse123');
        $this->assertRedirect($this->post('/login/code', ['code' => $codes[0]]), '/');
        $this->assertRedirect($this->post('/profile/security/disable', ['password' => 'faux', 'code' => $codes[1]]), '/profile/security');
        $this->assertNotNull($this->app->db()->value('SELECT totp_enabled_at FROM users WHERE id = ?', [$uid]));
        $this->post('/logout');

        // Réinitialisation : super administrateur seulement.
        $this->login('chef@kibarou.test', 'Motdepasse123');
        $this->assertStringNotContainsString('2fa/reset', $this->get("/admin/users/$uid")->body);
        $this->assertSame(403, $this->post("/admin/users/$uid/2fa/reset")->status);
        $this->post('/logout');
        $this->login('super@kibarou.test', 'Motdepasse123');
        $this->assertStringContainsString('2fa/reset', $this->get("/admin/users/$uid")->body);
        $this->assertRedirect($this->post("/admin/users/$uid/2fa/reset"), "/admin/users/$uid");
        $this->assertNull($this->app->db()->value('SELECT totp_enabled_at FROM users WHERE id = ?', [$uid]));
        $this->assertSame(0, $tf->trustedCount($uid));
        $this->assertSame(0, (int) $this->app->db()->value('SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ?', [$uid]));
        $this->assertSame(1, (int) $this->app->db()->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.2fa_reset'"));
        $this->assertSame(2, (int) $this->app->db()->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'security.2fa_changed'", [$uid]), 'code de secours utilisé, puis réinitialisation');
    }
}
