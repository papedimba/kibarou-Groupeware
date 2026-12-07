<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Core\Validator;

/** Espace personnel : coordonnées, mot de passe, sessions ouvertes. */
final class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $this->user();
        return $this->view('profile/show', [
            'currentPath' => '/profile',
            'sessions' => (new UserRepository($this->app->db()))->sessions((int) $user['id']),
            'currentSessionId' => $this->app->session()->id(),
            'myStatus' => $this->app->presence()->current([(int) $user['id']])[(int) $user['id']] ?? null,
        ]);
    }

    public function update(Request $request): Response
    {
        $user = $this->user();
        try {
            $data = Validator::validate(
                $request->post,
                ['phone' => 'phone|max:30', 'phone_personal' => 'phone|max:30'],
                ['phone' => 'Téléphone professionnel', 'phone_personal' => 'Téléphone personnel'],
            );
        } catch (ValidationException $e) {
            return $this->back('/profile', $e->errors, $request->post);
        }
        $this->app->db()->update('users', ['phone' => $data['phone'], 'phone_personal' => $data['phone_personal'], 'updated_at' => now_utc()], ['id' => $user['id']]);
        $this->app->audit()->log((int) $user['id'], 'profile.updated', 'user', (int) $user['id']);
        return $this->redirect('/profile', 'Profil mis à jour.');
    }

    public function uploadPhoto(Request $request): Response
    {
        $user = $this->user();
        try {
            $this->app->avatars()->store((int) $user['id'], (array) ($request->files['photo'] ?? []));
        } catch (ValidationException $e) {
            return $this->back('/profile', $e->errors);
        }
        $this->app->audit()->log((int) $user['id'], 'profile.photo_updated', 'user', (int) $user['id']);
        return $this->redirect('/profile', 'Photo enregistrée.');
    }

    public function deletePhoto(Request $request): Response
    {
        $user = $this->user();
        $this->app->avatars()->remove((int) $user['id']);
        $this->app->audit()->log((int) $user['id'], 'profile.photo_updated', 'user', (int) $user['id'], ['name' => 'photo retirée']);
        return $this->redirect('/profile', 'Photo retirée.');
    }

    public function passwordForm(Request $request): Response
    {
        return $this->view('profile/password', ['currentPath' => '/profile']);
    }

    public function changePassword(Request $request): Response
    {
        try {
            $this->app->auth()->changePassword(
                $this->user(),
                (string) $request->input('current_password', ''),
                (string) $request->input('password', ''),
                (string) $request->input('password_confirmation', ''),
            );
        } catch (ValidationException $e) {
            return $this->back('/profile/password', $e->errors);
        }
        return $this->redirect('/profile', 'Mot de passe modifié. Vos autres sessions ont été fermées.');
    }

    public function revokeSession(Request $request): Response
    {
        $user = $this->user();
        $sessionId = $request->str('session_id');
        if ($sessionId !== $this->app->session()->id()) {
            $this->app->db()->run('DELETE FROM sessions WHERE user_id = ? AND id = ?', [$user['id'], $sessionId]);
            $this->app->audit()->log((int) $user['id'], 'profile.session_revoked', 'user', (int) $user['id']);
        }
        return $this->redirect('/profile', 'Session fermée.');
    }

    /** Double authentification (facultative) : activation, codes de secours, appareils de confiance. */
    public function security(Request $request): Response
    {
        $user = $this->user();
        $session = $this->app->session();
        $tf = $this->app->twoFactor();
        $enabled = $user['totp_enabled_at'] !== null;
        $secret = null;
        if (!$enabled) {
            // Même clé pendant 15 minutes : recharger la page ne casse pas un réglage en cours sur le téléphone.
            $secret = (string) ($session->unseal('2fa_setup')['secret'] ?? '');
            if ($secret === '') {
                $secret = $tf::newSecret();
                $session->seal('2fa_setup', ['secret' => $secret], 900);
            }
        }
        $codes = $session->unseal('2fa_codes')['codes'] ?? null;
        $session->forget('2fa_codes');
        return $this->view('profile/security', [
            'currentPath' => '/profile',
            'enabled' => $enabled,
            'secret' => $secret,
            'uri' => $secret !== null ? $tf::otpauthUri($secret, (string) $user['email']) : null,
            'newCodes' => is_array($codes) ? $codes : null,
            'remaining' => $enabled ? $tf->remainingCodes((int) $user['id']) : 0,
            'devices' => $tf->trustedCount((int) $user['id']),
        ]);
    }

    public function enableTwoFactor(Request $request): Response
    {
        $user = $this->user();
        if (($error = $this->app->auth()->reauth($user, (string) $request->input('password', ''), $request->ip())) !== null) {
            return $this->back('/profile/security', ['enable_password' => $error]);
        }
        $secret = (string) ($this->app->session()->unseal('2fa_setup')['secret'] ?? '');
        $codes = $secret === '' ? null : $this->app->twoFactor()->enable($user, $secret, $request->str('code'));
        if ($codes === null) {
            return $this->back('/profile/security', ['code' => $secret === '' ? 'Délai dépassé : scannez le nouveau QR code.' : 'Code incorrect : vérifiez l\'heure du téléphone et réessayez.']);
        }
        $this->app->session()->forget('2fa_setup');
        $this->showCodesOnce($codes);
        $this->app->audit()->log((int) $user['id'], 'auth.2fa_enabled', 'user', (int) $user['id']);
        $this->app->notifier()->notify((int) $user['id'], 'security.2fa_changed', 'Double authentification activée', '/profile/security',
            'Un code de votre application vous sera demandé à chaque connexion. Si ce n\'était pas vous, prévenez un administrateur.');
        return $this->redirect('/profile/security', 'Double authentification activée. Gardez vos codes de secours en lieu sûr.');
    }

    public function disableTwoFactor(Request $request): Response
    {
        $user = $this->user();
        if (($error = $this->app->auth()->reauth($user, (string) $request->input('password', ''), $request->ip(), true, $request->str('code'))) !== null) {
            return $this->back('/profile/security', [str_starts_with($error, 'Mot de passe') ? 'disable_password' : 'disable_code' => $error]);
        }
        $this->app->twoFactor()->disable((int) $user['id']);
        $this->app->audit()->log((int) $user['id'], 'auth.2fa_disabled', 'user', (int) $user['id']);
        $this->app->notifier()->notify((int) $user['id'], 'security.2fa_changed', 'Double authentification désactivée', '/profile/security',
            'Seul votre mot de passe est désormais demandé. Si ce n\'était pas vous, changez votre mot de passe et prévenez un administrateur.');
        return $this->redirect('/profile/security', 'Double authentification désactivée.');
    }

    public function regenerateCodes(Request $request): Response
    {
        $user = $this->user();
        if ($user['totp_enabled_at'] === null) {
            return $this->redirect('/profile/security');
        }
        if (($error = $this->app->auth()->reauth($user, (string) $request->input('password', ''), $request->ip())) !== null) {
            return $this->back('/profile/security', ['codes_password' => $error]);
        }
        $this->showCodesOnce($this->app->twoFactor()->regenerateCodes((int) $user['id']));
        $this->app->audit()->log((int) $user['id'], 'auth.2fa_codes_regenerated', 'user', (int) $user['id']);
        return $this->redirect('/profile/security', 'Nouveaux codes de secours créés : les anciens ne fonctionnent plus.');
    }

    public function forgetDevices(Request $request): Response
    {
        $user = $this->user();
        $count = $this->app->twoFactor()->forgetDevices((int) $user['id']);
        $this->app->audit()->log((int) $user['id'], 'auth.2fa_devices_forgotten', 'user', (int) $user['id'], ['count' => $count]);
        return $this->redirect('/profile/security', 'Le code sera de nouveau demandé sur tous vos appareils.');
    }

    /** @param list<string> $codes */
    private function showCodesOnce(array $codes): void
    {
        $this->app->session()->seal('2fa_codes', ['codes' => $codes], 600);
    }
}
