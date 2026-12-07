<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\ValidationException;
use App\Modules\Notifications\Notifier;
use App\Services\AuditLogger;

final class AuthService
{
    private const GENERIC_ERROR = 'Email ou mot de passe incorrect.';

    /** @var array<string,mixed>|null|false false = pas encore chargé */
    private array|null|false $user = false;

    /** @param array{max_attempts_per_email:int,max_attempts_per_ip:int,lockout_minutes:int,reset_token_minutes:int,password_min_length:int} $config */
    public function __construct(
        private readonly Database $db,
        private readonly Session $session,
        private readonly AuditLogger $audit,
        private readonly array $config,
        private readonly Notifier $notifier,
        private readonly TwoFactorService $twoFactor,
    ) {
    }

    /** Utilisateur connecté, actif et non supprimé ; sinon null (et la session est fermée). */
    public function user(): ?array
    {
        if ($this->user !== false) {
            return $this->user;
        }
        $id = $this->session->userId();
        $this->user = $id === null ? null : $this->db->fetch(
            "SELECT * FROM users WHERE id = ? AND status = 'active' AND deleted_at IS NULL",
            [$id],
        );
        if ($id !== null && $this->user === null) {
            $this->session->destroy();
        }
        return $this->user;
    }

    public const PENDING_MINUTES = 5;
    public const PENDING_TRIES = 5;

    /**
     * Mot de passe vérifié : connexion, ou étape « code de vérification » si la double authentification est active
     * et que l'appareil n'est pas reconnu (la clé '2fa_pending' de l'utilisateur renvoyé vaut alors true).
     * @return array<string,mixed> l'utilisateur authentifié
     * @throws ValidationException|HttpException
     */
    public function attempt(string $email, string $password, string $ip, ?string $deviceToken = null): array
    {
        $email = mb_strtolower(trim($email));
        $this->guardThrottle($email, $ip);

        $user = $this->db->fetch('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);
        // Hash factice pour un temps de réponse comparable si le compte n'existe pas.
        $hash = $user['password_hash'] ?? '$2y$10$UGXm2RypfYg2qITYTEqVQOztKctNhXdosjPmY13ot7raEuxIxwz4S';
        $valid = password_verify($password, (string) $hash) && $user !== null;

        if (!$valid) {
            $this->recordAttempt($email, $ip, false);
            $this->audit->log($user !== null ? (int) $user['id'] : null, 'auth.login_failed', 'user', $user !== null ? (int) $user['id'] : null, ['email' => $email]);
            throw new ValidationException(['email' => self::GENERIC_ERROR]);
        }
        if ($user['status'] !== 'active') {
            $this->recordAttempt($email, $ip, false);
            $this->audit->log((int) $user['id'], 'auth.login_disabled', 'user', (int) $user['id']);
            throw new ValidationException(['email' => 'Ce compte est désactivé. Contactez un administrateur.']);
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $this->db->update('users', ['password_hash' => PasswordPolicy::hash($password)], ['id' => $user['id']]);
        }
        if ($user['totp_enabled_at'] !== null && !$this->twoFactor->isTrusted((int) $user['id'], $deviceToken)) {
            // Pas encore connecté : nouvelle session (anti-fixation) qui ne retient que l'étape en attente.
            $this->session->regenerate();
            $this->session->set('2fa_pending', ['id' => (int) $user['id'], 'at' => time(), 'tries' => 0]);
            return $user + ['2fa_pending' => true];
        }
        $this->complete($user, $ip, 'password');
        return $user;
    }

    /** Utilisateur dont le mot de passe a été vérifié et qui doit saisir son code, ou null. @return array<string,mixed>|null */
    public function pendingUser(): ?array
    {
        $p = $this->session->get('2fa_pending');
        if (!is_array($p) || (int) ($p['at'] ?? 0) < time() - self::PENDING_MINUTES * 60) {
            $this->session->forget('2fa_pending');
            return null;
        }
        $user = $this->db->fetch("SELECT * FROM users WHERE id = ? AND status = 'active' AND deleted_at IS NULL AND totp_enabled_at IS NOT NULL", [(int) $p['id']]);
        if ($user === null) {
            $this->session->forget('2fa_pending');
        }
        return $user;
    }

    /**
     * Deuxième étape : code de l'application ou code de secours. Chaque erreur compte comme une tentative de connexion
     * échouée (même blocage que le mot de passe) ; au bout de 5 erreurs, il faut retaper le mot de passe.
     * @return array<string,mixed> l'utilisateur connecté
     * @throws ValidationException|HttpException
     */
    public function completeSecondFactor(string $code, string $ip): array
    {
        $user = $this->pendingUser() ?? throw new ValidationException(['code' => 'Délai dépassé : reconnectez-vous.']);
        $email = (string) $user['email'];
        $this->guardThrottle($email, $ip);
        $how = $this->twoFactor->verify($user, $code);
        if ($how === null) {
            $this->recordAttempt($email, $ip, false);
            $this->audit->log((int) $user['id'], 'auth.2fa_failed', 'user', (int) $user['id']);
            $p = (array) $this->session->get('2fa_pending');
            if (++$p['tries'] >= self::PENDING_TRIES) {
                $this->session->forget('2fa_pending');
                throw new ValidationException(['code' => 'Trop de codes incorrects : reconnectez-vous.']);
            }
            $this->session->set('2fa_pending', $p);
            throw new ValidationException(['code' => 'Code incorrect ou déjà utilisé.']);
        }
        $this->session->forget('2fa_pending');
        $this->complete($user, $ip, $how);
        if ($how === 'recovery') {
            $left = $this->twoFactor->remainingCodes((int) $user['id']);
            $this->notifier->notify((int) $user['id'], 'security.2fa_changed', 'Code de secours utilisé pour vous connecter', '/profile/security',
                "Il vous reste $left code(s) de secours. Si ce n'était pas vous, changez votre mot de passe et prévenez un administrateur.");
        }
        return $user;
    }

    /**
     * Mot de passe redemandé avant une action sensible (et code de vérification si $withCode et la 2FA est active).
     * Mêmes limites que la connexion : une session volée ne permet pas de deviner le mot de passe.
     * @param array<string,mixed> $user
     * @return string|null message d'erreur, null si tout est bon
     * @throws HttpException 429 après trop d'échecs
     */
    public function reauth(array $user, string $password, string $ip, bool $withCode = false, string $code = ''): ?string
    {
        $email = (string) $user['email'];
        $this->guardThrottle($email, $ip);
        $error = null;
        if (!password_verify($password, (string) $user['password_hash'])) {
            $error = 'Mot de passe incorrect.';
        } elseif ($withCode && $user['totp_enabled_at'] !== null && $this->twoFactor->verify($user, $code) === null) {
            $error = 'Code de vérification incorrect ou déjà utilisé.';
        }
        if ($error !== null) {
            $this->recordAttempt($email, $ip, false);
        }
        return $error;
    }

    /** @param array<string,mixed> $user */
    private function complete(array $user, string $ip, string $how): void
    {
        $this->recordAttempt((string) $user['email'], $ip, true);
        $this->db->update('users', ['last_login_at' => now_utc()], ['id' => $user['id']]);
        $this->session->login((int) $user['id']);
        $this->audit->log((int) $user['id'], 'auth.login', 'user', (int) $user['id'], $how === 'password' ? [] : ['method' => $how === 'totp' ? 'code de l\'application' : 'code de secours']);
        $this->user = false;
    }

    public function logout(): void
    {
        $user = $this->user();
        if ($user !== null) {
            $this->audit->log((int) $user['id'], 'auth.logout', 'user', (int) $user['id']);
        }
        $this->session->destroy();
        $this->user = null;
    }

    /**
     * Changement de mot de passe par l'utilisateur lui-même. Les autres sessions sont révoquées.
     * @param array<string,mixed> $user
     */
    public function changePassword(array $user, string $current, string $new, string $confirm): void
    {
        $errors = [];
        if (!password_verify($current, (string) $user['password_hash'])) {
            $errors['current_password'] = 'Le mot de passe actuel est incorrect.';
        } elseif ($new !== $confirm) {
            $errors['password_confirmation'] = 'Les deux mots de passe ne correspondent pas.';
        } elseif ($current === $new) {
            $errors['password'] = 'Le nouveau mot de passe doit être différent de l\'actuel.';
        } elseif (($policy = PasswordPolicy::check($new, $this->config['password_min_length'], (string) $user['email'])) !== null) {
            $errors['password'] = $policy;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->db->transaction(function () use ($user, $new) {
            $this->db->update('users', [
                'password_hash' => PasswordPolicy::hash($new),
                'must_change_password' => 0,
                'password_changed_at' => now_utc(),
                'updated_at' => now_utc(),
            ], ['id' => $user['id']]);
            $this->db->run('DELETE FROM sessions WHERE user_id = ? AND id <> ?', [$user['id'], (string) $this->session->id()]);
        });
        $this->audit->log((int) $user['id'], 'auth.password_changed', 'user', (int) $user['id']);
        // Premier changement imposé (mot de passe temporaire) : fin d'activation, pas une alerte de sécurité.
        if ((int) $user['must_change_password'] !== 1) {
            $this->notifier->notify((int) $user['id'], 'security.password_changed', 'Votre mot de passe a été modifié', '/profile', 'Si vous n\'êtes pas à l\'origine de ce changement, contactez immédiatement un administrateur.');
        }
        $this->user = false;
    }

    private function guardThrottle(string $email, string $ip): void
    {
        $minutes = $this->config['lockout_minutes'];
        $row = $this->db->fetch(
            'SELECT
                (SELECT COUNT(*) FROM login_attempts WHERE email = ? AND success = 0 AND created_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE) AS by_email,
                (SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND success = 0 AND created_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE) AS by_ip',
            [$email, $minutes, $ip, $minutes],
        );
        if ((int) $row['by_email'] >= $this->config['max_attempts_per_email'] || (int) $row['by_ip'] >= $this->config['max_attempts_per_ip']) {
            $this->audit->log(null, 'auth.throttled', null, null, ['email' => $email]);
            throw new HttpException(429, "Trop de tentatives de connexion. Réessayez dans $minutes minutes.");
        }
    }

    private function recordAttempt(string $email, string $ip, bool $success): void
    {
        $this->db->insert('login_attempts', [
            'email' => mb_substr($email, 0, 190),
            'ip_address' => $ip,
            'success' => $success ? 1 : 0,
            'created_at' => now_utc(),
        ]);
        if ($success) {
            // Une connexion réussie remet à zéro le compteur de cet email.
            $this->db->run('DELETE FROM login_attempts WHERE email = ? AND success = 0', [$email]);
        }
    }
}
