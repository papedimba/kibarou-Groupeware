<?php
/** @var array<string,mixed> $stats @var string|null $cronLast @var bool $chatStorageWarn @var list<array<string,mixed>> $recent @var list<array<string,mixed>> $docUsage @var list<array{label:string,status:string,detail:string}> $checks */
$this->layout('layouts/app', ['title' => 'Administration', 'breadcrumbs' => [['Administration', null]]]);
$cronLate = $cronLast === null || strtotime($cronLast . ' UTC') < time() - 1800;
$cards = [
    ['users', 'Utilisateurs actifs', $stats['active_users'], false],
    ['user-x', 'Comptes désactivés', $stats['disabled_users'], false],
    ['activity', 'Connectés (15 min)', $stats['online_users'], false],
    ['building-2', 'Services', $stats['departments'], false],
    ['shield-alert', 'Échecs de connexion (24 h)', $stats['failed_logins_24h'], (int) $stats['failed_logins_24h'] > 20],
    ['mail-warning', 'Emails en échec', $stats['failed_mails'], (int) $stats['failed_mails'] > 0],
    ['paperclip', 'Pièces jointes de la messagerie', format_bytes((int) $stats['chat_storage']), $chatStorageWarn],
];
?>
<div class="kb-page-title kb-band"><div><h1>Administration</h1><p class="kb-band-lead">Comptes, organisation, droits, sauvegardes et état du système.</p></div></div>
<?php if ($cronLate): ?>
    <div class="alert alert-warning d-flex gap-2 align-items-center" role="alert">
        <i data-lucide="clock-alert" class="text-alert" aria-hidden="true"></i>
        <span>La tâche planifiée (CRON) ne s'est pas exécutée depuis plus de 30 minutes<?= $cronLast ? ' (dernière : ' . e(format_date($cronLast)) . ')' : '' ?>. Les emails ne partent pas. Voir docs/DEPLOYMENT.md.</span>
    </div>
<?php endif; ?>
<?php if ($chatStorageWarn): ?>
    <div class="alert alert-warning d-flex gap-2 align-items-center" role="alert">
        <i data-lucide="hard-drive" class="text-alert" aria-hidden="true"></i>
        <span>Les pièces jointes de la messagerie occupent <?= e(format_bytes((int) $stats['chat_storage'])) ?> : l'espace disque de l'hébergement approche de la limite fixée. Vérifiez la place disponible chez l'hébergeur.</span>
    </div>
<?php endif; ?>
<div class="row g-3 mb-4">
    <?php foreach ($cards as [$icon, $label, $value, $alert]): ?>
        <div class="col-6 col-lg-4 col-xl-2">
            <div class="card h-100"><div class="card-body kb-stat">
                <div class="kb-stat-icon<?= $alert ? ' alert' : '' ?>"><i data-lucide="<?= e($icon) ?>" aria-hidden="true"></i></div>
                <div><div class="kb-stat-value"><?= e(is_string($value) && !ctype_digit($value) ? $value : (string) (int) $value) ?></div><div class="kb-stat-label"><?= e($label) ?></div></div>
            </div></div>
        </div>
    <?php endforeach; ?>
</div>
<section class="card mb-4" aria-labelledby="status-title">
    <h2 class="card-header h6 m-0" id="status-title">État du système</h2>
    <ul class="list-group list-group-flush">
        <?php foreach ($checks as $c): [$icon, $word] = ['ok' => ['check-circle', 'OK'], 'warn' => ['alert-triangle', 'À surveiller'], 'danger' => ['x-circle', 'Problème'], 'info' => ['info', 'Information']][$c['status']]; ?>
            <li class="list-group-item kb-check kb-check-<?= e($c['status']) ?>">
                <i data-lucide="<?= $icon ?>" aria-hidden="true"></i>
                <div><strong><?= e($c['label']) ?></strong> <span class="visually-hidden">(<?= $word ?>)</span><br><span class="small"><?= e($c['detail']) ?></span></div>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php if ($docUsage !== []): ?>
    <div class="card mb-4">
        <h2 class="card-header h6 m-0">Documents : espace disque par espace</h2>
        <table class="table m-0 align-middle">
            <thead><tr><th scope="col">Espace</th><th scope="col" class="text-end">Fichiers</th><th scope="col" class="text-end">Taille (toutes versions)</th></tr></thead>
            <tbody>
                <?php foreach ($docUsage as $u): ?>
                    <tr><td><?= e($u['name']) ?> <span class="text-secondary small">(<?= e(\App\Modules\Documents\DocumentService::KINDS[$u['kind']]) ?>)</span></td>
                        <td class="text-end"><?= (int) $u['files'] ?></td><td class="text-end"><?= e(format_bytes((int) $u['bytes'])) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th scope="row">Total</th><td></td><th class="text-end"><?= e(format_bytes(array_sum(array_map('intval', array_column($docUsage, 'bytes'))))) ?></th></tr></tfoot>
        </table>
    </div>
<?php endif; ?>
<?php if ($recent !== []): ?>
    <div class="card">
        <div class="card-header d-flex justify-content-between">Activité récente <a class="small" href="<?= e(url('/admin/audit')) ?>">Tout voir</a></div>
        <?= $this->partial('admin/_audit_table', ['rows' => $recent]) ?>
    </div>
<?php endif; ?>
