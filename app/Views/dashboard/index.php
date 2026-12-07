<?php
/**
 * @var array<string,mixed> $currentUser @var array<string,mixed> $me
 * @var array<string,mixed>|null $alerts @var list<array<string,mixed>> $contacts @var array<string,mixed>|null $myStatus
 * @var array<string,string> $errors @var array<string,mixed> $old @var list<array<string,mixed>> $team
 * @var array{pending:list<array<string,mixed>>,latest:list<array<string,mixed>>} $announcements
 */
$this->layout('layouts/app', ['title' => 'Accueil']);
$value = static fn (?string $v): string => $v !== null && $v !== '' ? e($v) : '<span class="text-secondary">Non renseigné</span>';
?>
<div class="kb-page-title">
    <h1>Bonjour <?= e($currentUser['first_name']) ?></h1>
</div>

<?php foreach ($announcements['pending'] as $p): ?>
    <section class="kb-ann-banner" aria-label="Annonce importante à confirmer">
        <i data-lucide="megaphone" aria-hidden="true"></i>
        <p class="m-0"><strong>Annonce importante :</strong> <a href="<?= e(url('/announcements/' . (int) $p['id'])) ?>"><?= e($p['title']) ?></a></p>
        <?php if ($p['read_at'] !== null): ?>
            <form method="post" action="<?= e(url('/announcements/' . (int) $p['id'] . '/acknowledge')) ?>">
                <?= csrf_field() ?><input type="hidden" name="back" value="/"><button class="btn btn-primary" type="submit">J'ai pris connaissance</button>
            </form>
        <?php else: ?>
            <a class="btn btn-primary" href="<?= e(url('/announcements/' . (int) $p['id'])) ?>">Lire et confirmer</a>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<?php if (($workflowsTodo ?? 0) > 0): ?>
    <section class="kb-wf-todo" aria-label="Demandes à valider">
        <i data-lucide="clipboard-check" aria-hidden="true"></i>
        <p class="m-0"><strong><?= (int) $workflowsTodo ?> demande<?= $workflowsTodo > 1 ? 's' : '' ?></strong> attend<?= $workflowsTodo > 1 ? 'ent' : '' ?> votre validation.</p>
        <a class="btn btn-primary" href="<?= e(url('/workflows?tab=todo')) ?>">Voir</a>
    </section>
<?php endif; ?>

<?php if (can('directory.view')): ?>
    <section class="card mb-4" aria-labelledby="today-title">
        <h2 class="card-header h6 m-0" id="today-title">Où êtes-vous aujourd'hui ?</h2>
        <div class="card-body">
            <?= $this->partial('partials/presence_form', ['targetId' => null, 'status' => $myStatus, 'returnTo' => '/', 'errors' => $errors, 'old' => $old, 'idPrefix' => 'home']) ?>
        </div>
    </section>
<?php endif; ?>
<?php if ($team !== []): ?>
    <details class="card mb-4 kb-team" open>
        <summary class="card-header h6 m-0">Mon équipe aujourd'hui (<?= count($team) ?>)</summary>
        <div class="card-body">
            <p class="small text-secondary">Les personnes qui ont déjà un statut valable aujourd'hui sont décochées : cochez-les seulement pour le remplacer.</p>
            <?= $this->partial('partials/presence_form', ['targetId' => null, 'status' => null, 'returnTo' => '/', 'errors' => $errors, 'old' => $old, 'idPrefix' => 'team', 'team' => $team]) ?>
        </div>
    </details>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <?php if ($announcements['latest'] !== []): ?>
            <section class="card mb-4" aria-labelledby="ann-title">
                <h2 class="card-header h6 m-0 d-flex justify-content-between align-items-center" id="ann-title">Annonces <a class="small fw-normal" href="<?= e(url('/announcements')) ?>">Tout voir</a></h2>
                <ul class="list-group list-group-flush">
                    <?php foreach ($announcements['latest'] as $an): ?>
                        <li class="list-group-item kb-ann-home">
                            <a href="<?= e(url('/announcements/' . (int) $an['id'])) ?>"><?= e($an['title']) ?></a>
                            <span class="kb-ann-meta">
                                <?php if ((int) $an['pinned']): ?><i data-lucide="pin" aria-label="Épinglée"></i><?php endif; ?>
                                <?php if ($an['read_at'] === null): ?><span class="kb-badge kb-badge-ok">Nouveau</span><?php endif; ?>
                                <?= e(format_date($an['published_at'], 'd/m/Y')) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
        <?php if (can('tasks.use')): ?>
            <section class="card mb-4" aria-labelledby="tasks-title">
                <h2 class="card-header h6 m-0 d-flex justify-content-between align-items-center" id="tasks-title">Mes tâches <a class="small fw-normal" href="<?= e(url('/tasks')) ?>">Tout voir</a></h2>
                <?php if ($myTasks === []): ?>
                    <p class="card-body text-secondary m-0">Rien à faire pour le moment. Les tâches qu'on vous confie, et les actions décidées en réunion, apparaissent ici.</p>
                <?php else: ?>
                    <ul class="kb-tasks kb-tasks-compact px-3">
                        <?php foreach ($myTasks as $t): ?>
                            <?= $this->partial('tasks/_card', ['t' => $t, 'me' => (int) $currentUser['id'], 'back' => '/', 'board' => false]) ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php if ($alerts !== null): ?>
            <section class="card mb-4" aria-labelledby="admin-title">
                <div class="card-header" id="admin-title">Administration</div>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <?php if (can('users.manage')): ?><a class="btn btn-primary" href="<?= e(url('/admin/users/create')) ?>"><i data-lucide="user-plus" aria-hidden="true"></i> Nouvel utilisateur</a><?php endif; ?>
                        <?php if (can('users.view')): ?><a class="btn btn-outline-primary" href="<?= e(url('/admin/users')) ?>"><i data-lucide="users" aria-hidden="true"></i> Utilisateurs</a><?php endif; ?>
                        <?php if (can('audit.view')): ?><a class="btn btn-outline-primary" href="<?= e(url('/admin/audit')) ?>"><i data-lucide="scroll-text" aria-hidden="true"></i> Journal d'audit</a><?php endif; ?>
                    </div>
                    <ul class="list-unstyled mb-0 kb-alert-list">
                        <li><?= (int) $alerts['never_logged'] ?> compte(s) pas encore connecté(s)</li>
                        <li class="<?= (int) $alerts['failed_logins'] > 20 ? 'text-alert fw-semibold' : '' ?>"><?= (int) $alerts['failed_logins'] ?> échec(s) de connexion ces dernières 24 h</li>
                        <li class="<?= (int) $alerts['failed_mails'] > 0 ? 'text-alert fw-semibold' : '' ?>"><?= (int) $alerts['failed_mails'] ?> email(s) en échec</li>
                    </ul>
                </div>
            </section>
        <?php endif; ?>
        <section class="card" aria-labelledby="me-title">
            <div class="card-header" id="me-title">Mon espace</div>
            <div class="card-body">
                <dl class="row mb-3">
                    <dt class="col-sm-5">Service</dt><dd class="col-sm-7"><?= $value($me['department'] ?? null) ?></dd>
                    <dt class="col-sm-5">Fonction</dt><dd class="col-sm-7"><?= $value($me['position'] ?? null) ?></dd>
                    <dt class="col-sm-5">Responsable</dt><dd class="col-sm-7"><?= $value($me['manager'] ?? null) ?></dd>
                    <dt class="col-sm-5">Dernière connexion</dt><dd class="col-sm-7"><?= e(format_date($currentUser['last_login_at'])) ?></dd>
                </dl>
                <a class="btn btn-outline-primary" href="<?= e(url('/profile')) ?>"><i data-lucide="user" aria-hidden="true"></i> Mon profil et mes sessions</a>
            </div>
        </section>
    </div>
    <div class="col-lg-5">
        <section class="card mb-4" aria-labelledby="help-title">
            <div class="card-header" id="help-title">Besoin d'aide ?</div>
            <div class="card-body">
                <p>Pour un accès, un mot de passe ou un problème de compte, contactez :</p>
                <?= $this->partial('partials/admin_contacts', ['contacts' => $contacts]) ?>
            </div>
        </section>
        <p class="text-secondary">Bientôt : messagerie, calendrier, tâches, projets, documents, annonces, demandes et annuaire.</p>
    </div>
</div>
