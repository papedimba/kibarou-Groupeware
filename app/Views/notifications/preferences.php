<?php
/** @var array<string,array{label:string,email:string,browser:bool,mandatory:bool}> $prefs */
$this->layout('layouts/app', ['title' => 'Préférences de notification', 'breadcrumbs' => [['Mon profil', '/profile'], ['Notifications', null]]]);
$modes = ['immediate' => 'Email immédiat', 'digest' => 'Récapitulatif quotidien (7 h)', 'off' => 'Pas d\'email'];
?>
<div class="kb-page-title">
    <h1>Préférences de notification</h1>
    <a class="btn btn-outline-secondary" href="<?= e(url('/notifications')) ?>"><i data-lucide="bell" aria-hidden="true"></i> Mes notifications</a>
</div>
<div class="row g-4">
    <div class="col-lg-8">
        <form method="post" action="<?= e(url('/profile/notifications')) ?>" class="card">
            <?= csrf_field() ?>
            <h2 class="card-header h6 m-0">Par type de notification</h2>
            <ul class="list-unstyled m-0 kb-prefs">
                <?php foreach ($prefs as $type => $p): ?>
                    <?php $id = 'pref-' . str_replace('.', '-', $type); ?>
                    <li class="kb-pref">
                        <span class="kb-pref-label" id="<?= e($id) ?>-label"><?= e($p['label']) ?></span>
                        <?php if ($p['mandatory']): ?>
                            <span class="text-secondary small">Alerte de sécurité, toujours envoyée par email</span>
                        <?php else: ?>
                            <div class="kb-pref-controls">
                                <label class="visually-hidden" for="<?= e($id) ?>-email">Email pour « <?= e($p['label']) ?> »</label>
                                <select class="form-select" id="<?= e($id) ?>-email" name="email[<?= e($type) ?>]">
                                    <?php foreach ($modes as $value => $text): ?>
                                        <option value="<?= e($value) ?>"<?= $p['email'] === $value ? ' selected' : '' ?>><?= e($text) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label class="kb-check-row" for="<?= e($id) ?>-browser">
                                    <input class="form-check-input" type="checkbox" id="<?= e($id) ?>-browser" name="browser[<?= e($type) ?>]" value="1"<?= $p['browser'] ? ' checked' : '' ?>>
                                    <span>Alerte sur mes appareils</span>
                                </label>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="card-body border-top"><button class="btn btn-primary" type="submit">Enregistrer</button></div>
        </form>
    </div>
    <div class="col-lg-4 order-first order-lg-last">
        <section class="card" aria-labelledby="alerts-title" data-push data-vapid-key="<?= e($vapidKey) ?>">
            <h2 class="card-header h6 m-0" id="alerts-title">Alertes sur cet appareil</h2>
            <div class="card-body">
                <p class="small">Soyez alerté même quand l'intranet est fermé ou le téléphone verrouillé. L'alerte dit qui vous écrit ; le texte des messages ne s'affiche jamais.</p>
                <button class="btn btn-primary" type="button" data-push-enable><i data-lucide="bell-ring" aria-hidden="true"></i> Activer les alertes sur cet appareil</button>
                <button class="btn btn-outline-secondary" type="button" data-push-disable hidden><i data-lucide="bell-off" aria-hidden="true"></i> Désactiver sur cet appareil</button>
                <p class="small text-secondary mt-2 mb-0" data-alerts-status role="status"></p>
            </div>
            <?php if ($devices !== []): ?>
                <h3 class="h6 px-3 pt-3 border-top mb-2">Appareils qui reçoivent vos alertes</h3>
                <form class="px-3 mb-2" method="post" action="<?= e(url('/profile/notifications/test')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline-primary" type="submit"><i data-lucide="send" aria-hidden="true"></i> Envoyer une alerte de test</button>
                </form>
                <ul class="list-unstyled m-0 px-3 pb-3 kb-devices">
                    <?php foreach ($devices as $d): ?>
                        <li class="kb-device">
                            <div>
                                <div class="fw-semibold"><?= e($d['device_label']) ?></div>
                                <div class="small text-secondary">
                                    Ajouté le <?= e(format_date((string) $d['created_at'], 'd/m/Y')) ?>
                                    · <?= $d['last_success_at'] !== null ? 'dernière alerte ' . e(relative_time((string) $d['last_success_at'])) : 'aucune alerte reçue' ?>
                                </div>
                            </div>
                            <form method="post" action="<?= e(url('/profile/notifications/devices/' . (int) $d['id'] . '/delete')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Retirer <?= e($d['device_label']) ?>">Retirer</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>
