<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Modules\Organization\OrganizationService;
use App\Modules\Roles\RoleService;

final class UsersController extends Controller
{
    private const HANDOVER_TTL = 600;

    public function index(Request $request): Response
    {
        $filters = [
            'q' => mb_substr($request->str('q'), 0, 100),
            'status' => $request->str('status'),
            'department_id' => $request->int('department_id'),
        ];
        return $this->view('admin/users/index', [
            'currentPath' => '/admin/users',
            'users' => $this->repo()->paginate($filters, $request->int('page', 1)),
            'filters' => $filters,
            'departments' => $this->org()->departmentOptions(),
            'canImport' => $this->app->rbac()->hasRole($this->user(), 'super_admin') && trim((string) $this->app->config('webmail.cpanel_token')) !== '',
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null);
    }

    public function store(Request $request): Response
    {
        try {
            $id = $this->service()->create($request->post, $request->intList('roles'), (string) $request->input('temp_password', ''), $this->user());
        } catch (ValidationException $e) {
            return $this->back('/admin/users/create', $e->errors, $request->post);
        }
        $temp = (string) $request->input('temp_password', '');
        if ($temp !== '') {
            // Chiffré en session 10 minutes : survit à une actualisation, effacé par « Terminé ».
            $this->app->session()->seal('handover', ['user_id' => $id, 'password' => $temp], self::HANDOVER_TTL);
            return $this->redirect("/admin/users/$id/handover");
        }
        return $this->redirect('/admin/users/' . $id, 'Compte créé. Un lien d\'activation a été mis en file d\'envoi par email.');
    }

    public function handover(Request $request): Response
    {
        $id = $this->id($request);
        $data = $this->app->session()->unseal('handover');
        if ($data === null || (int) $data['user_id'] !== $id) {
            return $this->redirect("/admin/users/$id", 'Le récapitulatif n\'est plus disponible. Si besoin, envoyez un « Lien de réinitialisation ».', 'danger');
        }
        return $this->view('admin/users/handover', [
            'currentPath' => '/admin/users',
            'target' => $this->repo()->find($id) ?? throw new HttpException(404),
            'tempPassword' => (string) $data['password'],
            'loginUrl' => rtrim((string) $this->app->config('app.url'), '/') . '/login',
            'ttlMinutes' => intdiv(self::HANDOVER_TTL, 60),
            'isReset' => !empty($data['reset']),
        ]);
    }

    public function handoverDone(Request $request): Response
    {
        $this->app->session()->forget('handover');
        return $this->redirect('/admin/users/' . $this->id($request), 'Récapitulatif fermé.');
    }

    public function show(Request $request): Response
    {
        $id = $this->id($request);
        $target = $this->repo()->find($id) ?? throw new HttpException(404);
        return $this->view('admin/users/show', [
            'currentPath' => '/admin/users',
            'target' => $target,
            'roles' => $this->repo()->roleSlugs($id),
            'sessions' => can('sessions.manage') ? $this->repo()->sessions($id) : [],
            'canResetTwoFactor' => $target['totp_enabled_at'] !== null && $this->app->rbac()->hasRole($this->user(), 'super_admin'),
            'department' => $target['department_id'] ? $this->org()->department((int) $target['department_id']) : null,
            'position' => $target['position_id'] ? $this->org()->position((int) $target['position_id']) : null,
            'manager' => $target['manager_id'] ? $this->repo()->find((int) $target['manager_id']) : null,
            'audit' => can('audit.view') ? $this->app->db()->fetchAll(
                "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name, CONCAT(t.first_name, ' ', t.last_name) AS target_name
                 FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN users t ON t.id = a.entity_id
                 WHERE a.entity_type = ? AND a.entity_id = ? ORDER BY a.id DESC LIMIT 20",
                ['user', $id],
            ) : [],
        ]);
    }

    public function edit(Request $request): Response
    {
        $target = $this->repo()->find($this->id($request)) ?? throw new HttpException(404);
        return $this->form($target);
    }

    public function update(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->service()->update($id, $request->post, $request->intList('roles'), $this->user());
        } catch (ValidationException $e) {
            return $this->back("/admin/users/$id/edit", $e->errors, $request->post);
        }
        return $this->redirect("/admin/users/$id", 'Utilisateur mis à jour.');
    }

    public function toggleStatus(Request $request): Response
    {
        $id = $this->id($request);
        $activate = $request->str('status') === 'active';
        try {
            $this->service()->setStatus($id, $activate, $this->user());
        } catch (ValidationException $e) {
            return $this->redirect("/admin/users/$id", implode(' ', $e->errors), 'danger');
        }
        return $this->redirect("/admin/users/$id", $activate ? 'Compte activé.' : 'Compte désactivé et sessions fermées.');
    }

    public function sendReset(Request $request): Response
    {
        $id = $this->id($request);
        $this->service()->sendResetLink($id, $this->user());
        return $this->redirect("/admin/users/$id", 'Lien de réinitialisation mis en file d\'envoi.');
    }

    public function tempPassword(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $password = $this->service()->setTemporaryPassword($id, $this->user());
        } catch (ValidationException $e) {
            return $this->redirect("/admin/users/$id", implode(' ', $e->errors), 'danger');
        }
        $this->app->session()->seal('handover', ['user_id' => $id, 'password' => $password, 'reset' => true], self::HANDOVER_TTL);
        return $this->redirect("/admin/users/$id/handover");
    }

    public function uploadPhoto(Request $request): Response
    {
        $id = $this->id($request);
        $this->repo()->find($id) ?? throw new HttpException(404);
        try {
            $this->app->avatars()->store($id, (array) ($request->files['photo'] ?? []));
        } catch (ValidationException $e) {
            return $this->redirect("/admin/users/$id", implode(' ', $e->errors), 'danger');
        }
        $this->app->audit()->log((int) $this->user()['id'], 'profile.photo_updated', 'user', $id);
        return $this->redirect("/admin/users/$id", 'Photo enregistrée.');
    }

    public function deletePhoto(Request $request): Response
    {
        $id = $this->id($request);
        $this->repo()->find($id) ?? throw new HttpException(404);
        $this->app->avatars()->remove($id);
        $this->app->audit()->log((int) $this->user()['id'], 'user.photo_removed', 'user', $id);
        return $this->redirect("/admin/users/$id", 'Photo retirée.');
    }

    public function revokeSessions(Request $request): Response
    {
        $id = $this->id($request);
        $count = $this->service()->revokeSessions($id, $this->user());
        return $this->redirect("/admin/users/$id", "$count session(s) fermée(s).");
    }

    /** Téléphone perdu sans code de secours : un super administrateur retire la double authentification du compte. */
    public function resetTwoFactor(Request $request): Response
    {
        $id = $this->id($request);
        $actor = $this->user();
        $target = $this->repo()->find($id) ?? throw new HttpException(404);
        if (!$this->app->rbac()->hasRole($actor, 'super_admin')) {
            throw new HttpException(403);
        }
        $this->app->twoFactor()->disable($id);
        $this->app->audit()->log((int) $actor['id'], 'user.2fa_reset', 'user', $id);
        $this->app->notifier()->notify($id, 'security.2fa_changed', 'Double authentification réinitialisée', '/profile/security',
            'Un administrateur a retiré la double authentification de votre compte. Vous pouvez la réactiver dans Mon profil › Sécurité.');
        return $this->redirect("/admin/users/$id", 'Double authentification retirée pour ' . $target['first_name'] . ' ' . $target['last_name'] . '.');
    }

    /** Lot 16 : boîtes mail du domaine sans compte intranet, à cocher pour créer les comptes (super administrateur). */
    public function import(Request $request): Response
    {
        $this->requireSuper();
        $error = null;
        $candidates = [];
        try {
            foreach ($this->freeMailboxes() as $box) {
                $candidates[] = ['email' => $box] + self::guessName($box);
            }
        } catch (\RuntimeException $e) {
            $error = $e->getMessage();
        }
        $roles = $this->importRoles();
        return $this->view('admin/users/import', [
            'currentPath' => '/admin/users',
            'candidates' => $candidates,
            'domain' => $this->app->webmail()->domain(),
            'error' => $error,
            'roles' => $roles,
            'defaultRole' => (int) (array_values(array_filter($roles, static fn ($r) => $r['slug'] === 'collaborateur'))[0]['id'] ?? 0),
            'departments' => $this->org()->departmentOptions(),
        ]);
    }

    public function importStore(Request $request): Response
    {
        $this->requireSuper();
        try {
            $free = array_flip($this->freeMailboxes());
        } catch (\RuntimeException $e) {
            return $this->redirect('/admin/users/import', 'Liste des boîtes indisponible : ' . $e->getMessage(), 'danger');
        }
        // Rôle et service vérifiés une fois : jamais super administrateur par import (un clic de travers sur des dizaines de boîtes).
        $roleId = $request->int('role_id');
        $departmentId = $request->int('department_id');
        if (!in_array($roleId, array_map(static fn ($r) => (int) $r['id'], $this->importRoles()), true)
            || ($departmentId !== 0 && !in_array($departmentId, array_map(static fn ($d) => (int) $d['id'], $this->org()->departmentOptions()), true))) {
            return $this->redirect('/admin/users/import', 'Rôle ou service invalide : aucun compte créé.', 'danger');
        }
        $rows = is_array($request->post['rows'] ?? null) ? $request->post['rows'] : [];
        $created = 0;
        $failed = [];
        $done = [];
        foreach ($rows as $row) {
            $box = is_array($row) ? mb_strtolower(trim((string) ($row['email'] ?? ''))) : '';
            if (!is_array($row) || empty($row['pick']) || $box === '') {
                continue;
            }
            // Seules les boîtes encore libres listées par cPanel : pas d'adresse ajoutée à la main dans le formulaire.
            if (!isset($free[$box])) {
                if (in_array($box, $done, true)) {
                    continue;
                }
                $failed[] = $box . ' (boîte inconnue ou déjà rattachée à un compte)';
                continue;
            }
            try {
                $this->service()->create(['email' => $box, 'first_name' => (string) ($row['first_name'] ?? ''), 'last_name' => (string) ($row['last_name'] ?? ''),
                    'department_id' => $departmentId ?: ''], [$roleId], null, $this->user());
                $created++;
                $done[] = $box;
                unset($free[$box]); // même boîte envoyée deux fois : ignorée la seconde fois
            } catch (ValidationException $e) {
                $failed[] = $box . ' (' . implode(' ', array_map('strval', array_values($e->errors))) . ')';
            } catch (\Throwable $e) {
                // Une erreur technique n'arrête pas les autres boîtes : les comptes déjà créés restent annoncés.
                $this->app->logger()->error('Import des boîtes : ' . $box . ' : ' . $e->getMessage());
                $failed[] = $box . ' (erreur technique, voir le journal)';
            }
        }
        $message = $created . ' compte' . ($created > 1 ? 's' : '') . ' créé' . ($created > 1 ? 's' : '') . ', invitation' . ($created > 1 ? 's' : '') . ' en file d\'envoi.';
        if ($failed !== []) {
            return $this->redirect('/admin/users/import', $message . ' Non créés : ' . implode(' ; ', $failed) . '.', 'danger');
        }
        return $this->redirect('/admin/users', $message);
    }

    /** @return list<string> boîtes cPanel qui ne sont ni l'email ni la boîte webmail d'un compte */
    private function freeMailboxes(): array
    {
        $taken = [];
        foreach ($this->app->db()->fetchAll('SELECT email, mailbox FROM users') as $u) {
            $taken[mb_strtolower((string) $u['email'])] = true;
            if ($u['mailbox'] !== null) {
                $taken[mb_strtolower((string) $u['mailbox'])] = true;
            }
        }
        return array_values(array_filter($this->app->webmail()->mailboxes(), static fn ($b) => !isset($taken[$b])));
    }

    /** « moussa.traore@… » → Moussa / Traore, « jean-marc.kouame » → Jean-Marc / Kouame ; un seul mot : prénom seul, nom à compléter. @return array{first_name:string,last_name:string} */
    private static function guessName(string $box): array
    {
        $parts = array_map(static fn ($p) => mb_convert_case($p, MB_CASE_TITLE), preg_split('/[._]+/', strstr($box, '@', true) ?: '', -1, PREG_SPLIT_NO_EMPTY) ?: ['']);
        return ['first_name' => $parts[0], 'last_name' => implode(' ', array_slice($parts, 1))];
    }

    /** @return list<array<string,mixed>> rôles proposés à l'import : tous sauf super administrateur */
    private function importRoles(): array
    {
        return array_values(array_filter((new RoleService($this->app->db(), $this->app->audit()))->all(), static fn ($r) => $r['slug'] !== 'super_admin'));
    }

    private function requireSuper(): void
    {
        if (!$this->app->rbac()->hasRole($this->user(), 'super_admin')) {
            throw new HttpException(403);
        }
    }

    /** @param array<string,mixed>|null $target */
    private function form(?array $target): Response
    {
        return $this->view('admin/users/form', [
            'currentPath' => '/admin/users',
            'target' => $target,
            'userRoleIds' => $target !== null ? $this->repo()->roleIds((int) $target['id']) : [],
            'roles' => (new RoleService($this->app->db(), $this->app->audit()))->all(),
            'departments' => $this->org()->departmentOptions(),
            'positions' => $this->org()->positionOptions(),
            'managers' => $this->repo()->options(),
            'actorIsSuper' => $this->app->rbac()->hasRole($this->user(), 'super_admin'),
        ]);
    }

    private function repo(): UserRepository
    {
        return new UserRepository($this->app->db());
    }

    private function org(): OrganizationService
    {
        return new OrganizationService($this->app->db(), $this->app->audit(), $this->app->channels());
    }

    private function service(): UserService
    {
        return new UserService(
            $this->app->db(),
            $this->repo(),
            $this->app->rbac(),
            $this->app->audit(),
            $this->app->passwordResets(),
            (int) $this->app->config('auth.password_min_length'),
            (string) $this->app->config('app.url'),
            $this->app->notifier(),
            $this->app->channels(),
        );
    }
}
