<?php
/** @var list<array{name:string,size:int,created_at:string}> $backups @var string|null $lastError */
$this->layout('layouts/app', ['title' => 'Sauvegardes', 'breadcrumbs' => [['Administration', '/admin'], ['Sauvegardes', null]]]);
?>
<div class="kb-page-title kb-band">
    <div><h1>Sauvegardes</h1><p class="kb-band-lead">Sauvegardes chiffrées de la base, chaque nuit.</p></div>
    <form method="post" action="<?= e(url('/admin/backups')) ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit"><i data-lucide="database-backup" aria-hidden="true"></i> Sauvegarder maintenant</button></form>
</div>
<p class="text-secondary">La base de données est sauvegardée chaque nuit (après 2 h), chiffrée. Sont gardées les <?= \App\Services\BackupService::KEEP_DAILY ?> plus récentes, puis une par semaine pendant <?= \App\Services\BackupService::KEEP_WEEKS ?> semaines. Les fichiers (documents, pièces jointes, photos) sont sauvegardés par l'hébergeur : voir docs/DEPLOYMENT.md.</p>
<?php if ($lastError !== null): ?>
    <div class="alert alert-danger" role="alert">Dernier échec de la sauvegarde automatique : <?= e($lastError) ?></div>
<?php endif; ?>

<form class="card mb-4" method="post" action="<?= e(url('/admin/backups/download')) ?>">
    <?= csrf_field() ?>
    <div class="card-body">
        <h2 class="h6">Télécharger</h2>
        <p class="small text-secondary">Une sauvegarde ne se relit qu'avec la <strong>clé de chiffrement</strong> de l'application : téléchargez-la une fois et rangez-la hors du serveur, séparément des sauvegardes (coffre-fort de mots de passe, clé USB au bureau).</p>
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label" for="bk-name">Fichier</label>
                <select class="form-select" id="bk-name" name="name">
                    <?php foreach ($backups as $b): ?><option value="<?= e($b['name']) ?>"><?= e(format_date($b['created_at'])) ?> — <?= e(format_bytes($b['size'])) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-<?= $currentUser['totp_enabled_at'] !== null ? '2' : '4' ?>">
                <label class="form-label" for="bk-password">Votre mot de passe</label>
                <input class="form-control" type="password" id="bk-password" name="password" autocomplete="current-password" required>
            </div>
            <?php if ($currentUser['totp_enabled_at'] !== null): ?>
                <div class="col-md-2">
                    <label class="form-label" for="bk-code">Code</label>
                    <input class="form-control" type="text" id="bk-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required>
                </div>
            <?php endif; ?>
            <div class="col-md-3 d-flex flex-wrap gap-2">
                <button class="btn btn-outline-primary" type="submit" name="what" value="backup"<?= $backups === [] ? ' disabled' : '' ?>><i data-lucide="download" aria-hidden="true"></i> Sauvegarde</button>
                <button class="btn btn-outline-secondary" type="submit" name="what" value="key"><i data-lucide="key-round" aria-hidden="true"></i> Clé</button>
            </div>
        </div>
    </div>
</form>

<div class="card">
    <h2 class="card-header h6 m-0">Sauvegardes conservées (<?= count($backups) ?>)</h2>
    <?php if ($backups === []): ?>
        <div class="card-body"><p class="m-0">Aucune sauvegarde pour le moment.</p></div>
    <?php else: ?>
        <table class="table m-0 align-middle">
            <thead><tr><th scope="col">Date</th><th scope="col">Fichier</th><th scope="col" class="text-end">Taille</th></tr></thead>
            <tbody>
                <?php foreach ($backups as $b): ?>
                    <tr><td><?= e(format_date($b['created_at'])) ?></td><td class="small text-break"><?= e($b['name']) ?></td><td class="text-end"><?= e(format_bytes($b['size'])) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
