<?php
/** @var array<string,string> $errors @var int $days */
$this->layout('layouts/auth', ['title' => 'Code de vérification']);
?>
<h1 class="h4 fw-bold mb-1">Code de vérification</h1>
<p class="text-secondary small mb-4">Ouvrez votre application d'authentification et saisissez le code à 6 chiffres affiché pour Kibarou.</p>
<form method="post" action="<?= e(url('/login/code')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label" for="code">Code</label>
        <input class="form-control kb-code-input<?= invalid($errors, 'code') ?>" type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus aria-describedby="code-help">
        <?= field_error($errors, 'code') ?>
        <div class="form-text" id="code-help">Téléphone perdu ? Saisissez un de vos codes de secours (ex. abcde-12345).</div>
    </div>
    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1">
        <label class="form-check-label" for="remember">Se souvenir de cet appareil <?= (int) $days ?> jours</label>
        <div class="form-text">Seulement sur votre téléphone ou ordinateur personnel, jamais sur un appareil partagé.</div>
    </div>
    <button class="btn btn-primary w-100" type="submit">Valider</button>
</form>
<p class="text-center mt-3 mb-0 small"><a href="<?= e(url('/login')) ?>">Recommencer la connexion</a></p>
