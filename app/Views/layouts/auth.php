<?php
/** @var string $content @var string|null $title */
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title ?? 'Connexion') ?> · Kibarou Groupware</title>
    <link rel="icon" href="<?= e(url('favicon.png')) ?>" type="image/png">
    <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset('img/apple-touch-icon.png')) ?>">
    <meta name="theme-color" content="#2563eb">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<main class="kb-auth">
    <div class="kb-auth-card">
        <div class="kb-auth-brand">
            <img class="kb-auth-logo" src="<?= e(asset('img/logo.webp')) ?>" alt="Kibarou Construction" width="640" height="519">
            <p class="kb-auth-app">Kibarou Groupware</p>
        </div>
        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= e(($flashType ?? '') === 'danger' ? 'danger' : 'success') ?> small" role="alert"><?= e($flash) ?></div>
        <?php endif; ?>
        <?= $content ?>
    </div>
</main>
<script src="<?= e(asset('vendor/lucide/lucide.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
