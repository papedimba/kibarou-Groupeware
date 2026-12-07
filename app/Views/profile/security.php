<?php
/**
 * @var bool $enabled @var string|null $secret @var string|null $uri @var list<string>|null $newCodes
 * @var int $remaining @var int $devices @var array<string,string> $errors
 */
$this->layout('layouts/app', ['title' => 'Sécurité du compte', 'breadcrumbs' => [['Mon profil', '/profile'], ['Sécurité', null]]]);
?>
<div class="kb-page-title">
    <h1>Double authentification</h1>
</div>
<p class="text-secondary kb-readable">Facultative. Une fois activée, en plus du mot de passe, un code à 6 chiffres affiché par une application de votre téléphone vous est demandé à la connexion : un mot de passe volé ne suffit plus pour entrer dans votre compte.</p>

<?php if ($newCodes !== null): ?>
    <section class="card mb-4 border-warning" aria-labelledby="codes-title">
        <h2 class="card-header h6 m-0" id="codes-title"><i data-lucide="key-round" aria-hidden="true"></i> Vos codes de secours</h2>
        <div class="card-body">
            <p>Si vous perdez votre téléphone, chacun de ces codes remplace une fois le code de l'application. <strong>Notez-les ou imprimez-les maintenant</strong> : ils ne seront plus affichés.</p>
            <ul class="kb-recovery-codes" data-recovery-codes>
                <?php foreach ($newCodes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?>
            </ul>
        </div>
    </section>
<?php endif; ?>

<?php if (!$enabled): ?>
    <section class="card" aria-labelledby="setup-title">
        <h2 class="card-header h6 m-0" id="setup-title">Activer en 3 étapes</h2>
        <div class="card-body">
            <ol class="kb-steps">
                <li>Installez une application d'authentification sur votre téléphone : <strong>Google Authenticator</strong> ou <strong>Microsoft Authenticator</strong> (gratuites).</li>
                <li>Dans l'application, touchez « + » puis scannez ce QR code.
                    <div class="kb-qr my-3"><img alt="QR code à scanner avec l'application d'authentification" data-qr="<?= e((string) $uri) ?>" width="200" height="200"></div>
                    <details class="small">
                        <summary>Impossible de scanner ? Saisir la clé à la main</summary>
                        <p class="mt-2 mb-1">Compte : Kibarou · Type : basé sur l'heure</p>
                        <code class="kb-secret" data-totp-secret><?= e(trim(chunk_split((string) $secret, 4, ' '))) ?></code>
                    </details>
                </li>
                <li>Saisissez le code à 6 chiffres affiché par l'application, puis votre mot de passe.
                    <form method="post" action="<?= e(url('/profile/security/enable')) ?>" class="mt-2" novalidate>
                        <?= csrf_field() ?>
                        <div class="mb-2">
                            <label class="form-label" for="code">Code à 6 chiffres</label>
                            <input class="form-control kb-code-input<?= invalid($errors, 'code') ?>" type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123456" required>
                            <?= field_error($errors, 'code') ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="enable_password">Mot de passe</label>
                            <input class="form-control kb-field-narrow<?= invalid($errors, 'enable_password') ?>" type="password" id="enable_password" name="password" autocomplete="current-password" required>
                            <?= field_error($errors, 'enable_password') ?>
                        </div>
                        <button class="btn btn-primary" type="submit">Activer</button>
                    </form>
                </li>
            </ol>
        </div>
    </section>
    <script src="<?= e(asset('vendor/qrcode/qrcode.js')) ?>"></script>
<?php else: ?>
    <div class="row g-4">
        <div class="col-lg-6">
            <section class="card h-100" aria-labelledby="status-title">
                <h2 class="card-header h6 m-0" id="status-title"><i data-lucide="shield-check" aria-hidden="true"></i> Activée</h2>
                <div class="card-body">
                    <p>Codes de secours restants : <strong><?= (int) $remaining ?></strong> sur 10.</p>
                    <form method="post" action="<?= e(url('/profile/security/codes')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <label class="form-label" for="codes_password">Nouveaux codes de secours (les anciens ne marcheront plus)</label>
                        <div class="kb-inline-form">
                            <input class="form-control<?= invalid($errors, 'codes_password') ?>" type="password" id="codes_password" name="password" autocomplete="current-password" placeholder="Votre mot de passe" required>
                            <button class="btn btn-outline-primary" type="submit">Créer</button>
                            <?= field_error($errors, 'codes_password') ?>
                        </div>
                    </form>
                    <hr>
                    <p class="mb-2">Appareils sur lesquels le code n'est plus demandé : <strong><?= (int) $devices ?></strong></p>
                    <?php if ($devices > 0): ?>
                        <form method="post" action="<?= e(url('/profile/security/devices/forget')) ?>" data-confirm="Redemander le code sur tous vos appareils ?" data-confirm-action="Oublier les appareils">
                            <?= csrf_field() ?>
                            <button class="btn btn-outline-secondary" type="submit">Oublier ces appareils</button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="card h-100" aria-labelledby="disable-title">
                <h2 class="card-header h6 m-0" id="disable-title">Désactiver</h2>
                <div class="card-body">
                    <form method="post" action="<?= e(url('/profile/security/disable')) ?>" novalidate>
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label" for="disable_password">Mot de passe</label>
                            <input class="form-control<?= invalid($errors, 'disable_password') ?>" type="password" id="disable_password" name="password" autocomplete="current-password" required>
                            <?= field_error($errors, 'disable_password') ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="disable_code">Code de l'application ou code de secours</label>
                            <input class="form-control<?= invalid($errors, 'disable_code') ?>" type="text" id="disable_code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required>
                            <?= field_error($errors, 'disable_code') ?>
                        </div>
                        <button class="btn btn-outline-danger" type="submit">Désactiver la double authentification</button>
                    </form>
                </div>
            </section>
        </div>
    </div>
<?php endif; ?>
