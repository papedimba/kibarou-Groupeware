<?php
/** @var array<string,mixed>|null $myStatus @var array<string,mixed> $currentUser @var list<array<string,mixed>> $sessions @var string|null $currentSessionId @var array<string,string> $errors @var array<string,mixed> $old */
$this->layout('layouts/app', ['title' => 'Mon profil', 'breadcrumbs' => [['Mon profil', null]]]);
?>
<div class="kb-page-title kb-band">
    <div><h1>Mon profil</h1><p class="kb-band-lead">Vos informations, vos notifications et la sécurité de votre compte.</p></div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="<?= e(url('/profile/notifications')) ?>"><i data-lucide="bell" aria-hidden="true"></i> Notifications</a>
        <?php if (can('calendar.use')): ?><a class="btn btn-outline-secondary" href="<?= e(url('/profile/calendar')) ?>"><i data-lucide="calendar-plus" aria-hidden="true"></i> Agenda sur mon téléphone</a><?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= e(url('/profile/security')) ?>"><i data-lucide="shield-check" aria-hidden="true"></i> Double authentification<?= $currentUser['totp_enabled_at'] !== null ? ' (activée)' : '' ?></a>
        <a class="btn btn-outline-primary" href="<?= e(url('/profile/password')) ?>"><i data-lucide="lock" aria-hidden="true"></i> Changer mon mot de passe</a>
    </div>
</div>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">Coordonnées</div>
            <div class="card-body">
                <dl class="row mb-3">
                    <dt class="col-4">Nom</dt><dd class="col-8"><?= e($currentUser['first_name'] . ' ' . $currentUser['last_name']) ?></dd>
                    <dt class="col-4">Email</dt><dd class="col-8"><?= e($currentUser['email']) ?></dd>
                    <dt class="col-4">Dernière connexion</dt><dd class="col-8"><?= e(format_date($currentUser['last_login_at'])) ?></dd>
                </dl>
                <form method="post" action="<?= e(url('/profile')) ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="phone">Téléphone professionnel</label>
                        <input class="form-control<?= invalid($errors, 'phone') ?>" id="phone" name="phone" value="<?= e($old['phone'] ?? $currentUser['phone']) ?>" autocomplete="tel" aria-describedby="phone-help">
                        <div id="phone-help" class="form-text">Visible de tous les collaborateurs dans l'annuaire.</div>
                        <?= field_error($errors, 'phone') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="phone_personal">Téléphone personnel</label>
                        <input class="form-control<?= invalid($errors, 'phone_personal') ?>" id="phone_personal" name="phone_personal" value="<?= e($old['phone_personal'] ?? $currentUser['phone_personal']) ?>" autocomplete="tel" aria-describedby="phone-personal-help">
                        <div id="phone-personal-help" class="form-text">Visible seulement de vos responsables et des administrateurs, pour vous joindre en urgence.</div>
                        <?= field_error($errors, 'phone_personal') ?>
                    </div>
                    <button class="btn btn-primary" type="submit">Enregistrer</button>
                    <p class="form-text">Nom, email, service et fonction sont gérés par l'administration.</p>
                </form>
            </div>
        </div>
        <section class="card mt-4" aria-labelledby="my-photo-title">
            <h2 class="card-header h6 m-0" id="my-photo-title">Photo</h2>
            <div class="card-body d-flex flex-wrap align-items-center gap-3">
                <?= avatar($currentUser, 'kb-avatar-lg') ?>
                <form method="post" action="<?= e(url('/profile/photo')) ?>" enctype="multipart/form-data" class="flex-grow-1">
                    <?= csrf_field() ?>
                    <label class="form-label" for="photo">Choisir une photo (JPEG, PNG ou WebP, 5 Mo au maximum)</label>
                    <div class="input-group">
                        <input class="form-control<?= invalid($errors, 'photo') ?>" type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" required>
                        <button class="btn btn-primary" type="submit">Envoyer</button>
                    </div>
                    <?= field_error($errors, 'photo') ?>
                </form>
                <?php if (!empty($currentUser['avatar_path'])): ?>
                    <form method="post" action="<?= e(url('/profile/photo/delete')) ?>" data-confirm="Retirer cette photo ?" data-confirm-action="Retirer">
                        <?= csrf_field() ?>
                        <button class="btn btn-link px-0" type="submit">Retirer la photo</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
        <?php if (can('directory.view')): ?>
        <section class="card mt-4" aria-labelledby="my-status-title">
            <h2 class="card-header h6 m-0" id="my-status-title">Mon statut du jour</h2>
            <div class="card-body">
                <?= $this->partial('partials/presence_form', ['targetId' => null, 'status' => $myStatus, 'returnTo' => '/profile', 'errors' => $errors, 'old' => $old, 'idPrefix' => 'profil']) ?>
            </div>
        </section>
        <?php endif; ?>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">Sessions ouvertes</div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle kb-table-stack">
                    <thead><tr><th>Appareil</th><th>Adresse IP</th><th>Dernière activité</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td class="kb-cell-title" title="<?= e($s['user_agent']) ?>"><?= e(device_label((string) $s['user_agent'])) ?></td>
                            <td data-label="Adresse IP"><?= e($s['ip_address']) ?></td>
                            <td data-label="Dernière activité"><?= e(format_date($s['last_activity_at'])) ?></td>
                            <td class="text-end kb-cell-action">
                                <?php if ($s['id'] === $currentSessionId): ?>
                                    <span class="badge text-bg-primary">Cette session</span>
                                <?php else: ?>
                                    <form method="post" action="<?= e(url('/profile/sessions/revoke')) ?>" data-confirm="Fermer la session ouverte sur <?= e(device_label((string) $s['user_agent'])) ?> ?" data-confirm-action="Fermer la session">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="session_id" value="<?= e($s['id']) ?>">
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Fermer</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
