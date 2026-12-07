<?php
/**
 * @var array<string,mixed>|null $target @var list<int> $userRoleIds @var list<array<string,mixed>> $roles
 * @var list<array<string,mixed>> $departments @var list<array<string,mixed>> $positions @var list<array<string,mixed>> $managers
 * @var bool $actorIsSuper @var array<string,string> $errors @var array<string,mixed> $old
 */
$isNew = $target === null;
$title = $isNew ? 'Nouvel utilisateur' : 'Modifier ' . $target['first_name'] . ' ' . $target['last_name'];
$this->layout('layouts/app', ['title' => $title, 'breadcrumbs' => [['Administration', '/admin'], ['Utilisateurs', '/admin/users'], [$isNew ? 'Nouveau' : 'Modifier', null]]]);
$val = static fn (string $k) => $old[$k] ?? ($target[$k] ?? '');
$defaultRoles = $isNew ? array_map(static fn ($r) => (int) $r['id'], array_filter($roles, static fn ($r) => $r['slug'] === 'collaborateur')) : $userRoleIds;
$selectedRoles = isset($old['roles']) ? array_map('intval', (array) $old['roles']) : $defaultRoles;
$select = static function (string $name, string $label, array $options, string $labelKey) use ($val, $errors): string {
    $html = '<label class="form-label" for="' . $name . '">' . e($label) . '</label><select class="form-select' . invalid($errors, $name) . '" id="' . $name . '" name="' . $name . '"><option value="">—</option>';
    foreach ($options as $o) {
        $html .= '<option value="' . (int) $o['id'] . '"' . ((string) $val($name) === (string) $o['id'] ? ' selected' : '') . '>' . e($o[$labelKey]) . '</option>';
    }
    return $html . '</select>' . field_error($errors, $name);
};
?>
<div class="kb-page-title"><h1><?= e($title) ?></h1></div>
<form method="post" action="<?= e(url($isNew ? '/admin/users' : '/admin/users/' . $target['id'])) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card"><div class="card-header">Identité et rattachement</div><div class="card-body row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="first_name">Prénom *</label>
                    <input class="form-control<?= invalid($errors, 'first_name') ?>" id="first_name" name="first_name" value="<?= e($val('first_name')) ?>" required maxlength="100">
                    <?= field_error($errors, 'first_name') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="last_name">Nom *</label>
                    <input class="form-control<?= invalid($errors, 'last_name') ?>" id="last_name" name="last_name" value="<?= e($val('last_name')) ?>" required maxlength="100">
                    <?= field_error($errors, 'last_name') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email">Email *</label>
                    <input class="form-control<?= invalid($errors, 'email') ?>" type="email" id="email" name="email" value="<?= e($val('email')) ?>" required maxlength="190">
                    <?= field_error($errors, 'email') ?>
                </div>
                <?php $mailDomain = \App\Core\App::instance()->webmail()->domain(); ?>
                <?php if ($mailDomain !== ''): ?>
                    <div class="col-md-6">
                        <label class="form-label" for="mailbox">Boîte mail du webmail</label>
                        <input class="form-control<?= invalid($errors, 'mailbox') ?>" type="email" id="mailbox" name="mailbox" value="<?= e($val('mailbox')) ?>" maxlength="190" aria-describedby="mailbox-help"<?= $actorIsSuper ? '' : ' readonly' ?>>
                        <div id="mailbox-help" class="form-text">Vide : l'email du compte s'il est en @<?= e($mailDomain) ?>. Sinon, aucune tuile Webmail.<?= $actorIsSuper ? '' : ' Réglage réservé au super administrateur.' ?></div>
                        <?= field_error($errors, 'mailbox') ?>
                    </div>
                <?php endif; ?>
                <div class="col-md-6">
                    <label class="form-label" for="phone">Téléphone professionnel</label>
                    <input class="form-control<?= invalid($errors, 'phone') ?>" id="phone" name="phone" value="<?= e($val('phone')) ?>" maxlength="30">
                    <?= field_error($errors, 'phone') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="phone_personal">Téléphone personnel</label>
                    <input class="form-control<?= invalid($errors, 'phone_personal') ?>" id="phone_personal" name="phone_personal" value="<?= e($val('phone_personal')) ?>" maxlength="30" aria-describedby="phone-personal-help">
                    <div id="phone-personal-help" class="form-text">Visible seulement des responsables et des administrateurs.</div>
                    <?= field_error($errors, 'phone_personal') ?>
                </div>
                <div class="col-md-4"><?= $select('department_id', 'Service', $departments, 'name') ?></div>
                <div class="col-md-4"><?= $select('position_id', 'Fonction', $positions, 'title') ?></div>
                <div class="col-md-4"><?= $select('manager_id', 'Responsable hiérarchique', $managers, 'name') ?></div>
            </div></div>
            <?php if ($isNew): ?>
                <div class="card mt-4"><div class="card-header">Activation du compte</div><div class="card-body">
                    <p class="small text-secondary">Par défaut, un lien d'activation valable 72 heures est envoyé par email. Si l'email n'est pas encore opérationnel, vous pouvez définir un mot de passe temporaire : l'utilisateur devra le changer à sa première connexion.</p>
                    <label class="form-label" for="temp_password">Mot de passe temporaire (facultatif)</label>
                    <div class="input-group">
                        <input class="form-control<?= invalid($errors, 'temp_password') ?>" type="text" id="temp_password" name="temp_password" autocomplete="off" spellcheck="false">
                        <button class="btn btn-outline-primary" type="button" data-generate-password="temp_password"><i data-lucide="wand-2" aria-hidden="true"></i> Générer</button>
                    </div>
                    <?= field_error($errors, 'temp_password') ?>
                </div></div>
            <?php endif; ?>
        </div>
        <div class="col-lg-4">
            <div class="card"><div class="card-header">Rôles *</div><div class="card-body">
                <?php foreach ($roles as $r): ?>
                    <?php $locked = $r['slug'] === 'super_admin' && !$actorIsSuper; ?>
                    <label class="kb-check-row" for="role<?= (int) $r['id'] ?>">
                        <input class="form-check-input" type="checkbox" name="roles[]" value="<?= (int) $r['id'] ?>" id="role<?= (int) $r['id'] ?>"
                            <?= in_array((int) $r['id'], $selectedRoles, true) ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
                        <span>
                            <?= e($r['name']) ?>
                            <?php if ($r['description']): ?><span class="d-block small text-secondary"><?= e($r['description']) ?></span><?php endif; ?>
                            <?php if ($r['slug'] === 'super_admin'): ?><span class="d-block small text-alert">Accès complet à toute l'application.</span><?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
                <?= field_error($errors, 'roles') ?>
            </div></div>
            <div class="d-grid gap-2 mt-4">
                <button class="btn btn-primary" type="submit"><i data-lucide="save" aria-hidden="true"></i> Enregistrer</button>
                <a class="btn btn-outline-secondary" href="<?= e(url($isNew ? '/admin/users' : '/admin/users/' . $target['id'])) ?>">Annuler</a>
            </div>
        </div>
    </div>
</form>
