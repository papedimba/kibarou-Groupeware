<?php
/**
 * Accueil (lot 11) : bandeau et compteurs, accès rapides, agenda du jour, annonces, tâches, activité, équipe présente.
 * @var array<string,mixed> $currentUser @var array<string,mixed>|null $alerts @var list<array<string,mixed>> $contacts
 * @var array<string,mixed>|null $myStatus @var array<string,string> $errors @var array<string,mixed> $old @var list<array<string,mixed>> $team
 * @var array{pending:list<array<string,mixed>>,latest:list<array<string,mixed>>} $announcements
 * @var list<array{n:int,label:string,short:string,url:string,icon:string,tone:string}> $counters @var list<array<string,mixed>> $today
 * @var list<array<string,mixed>> $activity @var list<array<string,mixed>> $colleagues @var list<array<string,mixed>> $myTasks
 */
use App\Modules\Tasks\TaskService;

$this->layout('layouts/app', ['title' => 'Accueil']);
$tz = new DateTimeZone((string) \App\Core\App::instance()->config('app.timezone', 'UTC'));
$now = new DateTimeImmutable('now', $tz);
$days = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$months = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$todayLabel = ucfirst($days[(int) $now->format('w')]) . ' ' . $now->format('j') . ' ' . $months[(int) $now->format('n')];
$tiles = array_filter([
    ['/chat', 'message-square', 'Messagerie', 'blue', can('chat.use')],
    ['/calendar', 'calendar-days', 'Calendrier', 'green', can('calendar.use')],
    ['/tasks', 'list-checks', 'Tâches', 'red', can('tasks.use')],
    ['/documents', 'folder-open', 'Documents', 'amber', can('documents.use')],
    ['/meetings', 'clipboard-list', 'Réunions', 'sky', can('calendar.use')],
    ['/workflows', 'clipboard-check', 'Demandes', 'violet', can('workflows.use')],
    ['/projects', 'folder-kanban', 'Projets', 'teal', can('tasks.use')],
    ['/directory', 'contact', 'Annuaire', 'slate', can('directory.view')],
    ['/announcements', 'megaphone', 'Annonces', 'orange', can('announcements.view')],
], static fn ($t) => $t[4]);
$activityIcon = static fn (string $type): array => match (strstr($type, '.', true) ?: $type) {
    'chat' => ['message-square', 'blue'], 'calendar', 'meeting' => ['calendar-days', 'green'], 'task' => ['list-checks', 'red'],
    'document' => ['file-text', 'amber'], 'workflow' => ['clipboard-check', 'violet'], 'announcement' => ['megaphone', 'orange'],
    'project' => ['folder-kanban', 'teal'], 'security' => ['shield-check', 'slate'], default => ['bell', 'slate'],
};
$hasPhoto = is_file(dirname(__DIR__, 3) . '/public/assets/img/home-hero.webp');
?>
<section class="kb-hero<?= $hasPhoto ? ' kb-hero-photo' : '' ?>" aria-labelledby="hello">
    <div class="kb-hero-head">
        <div>
            <h1 id="hello">Bonjour, <?= e($currentUser['first_name']) ?></h1>
            <p class="m-0"><?= e($todayLabel) ?><span class="kb-long"> · votre espace de travail, en un seul endroit.</span></p>
        </div>
        <?php if (can('directory.view')): ?>
            <details class="kb-hero-status"<?= $errors !== [] ? ' open' : '' ?>>
                <summary><i data-lucide="map-pin" aria-hidden="true"></i> <?= $myStatus !== null ? e($myStatus['label'] . ($myStatus['site_label'] ? ' · ' . $myStatus['site_label'] : '')) : 'Où êtes-vous aujourd\'hui ?' ?></summary>
                <div class="kb-hero-status-panel">
                    <?= $this->partial('partials/presence_form', ['targetId' => null, 'status' => $myStatus, 'returnTo' => '/', 'errors' => $errors, 'old' => $old, 'idPrefix' => 'home']) ?>
                </div>
            </details>
        <?php endif; ?>
    </div>
    <?php if ($counters !== []): ?>
        <ul class="kb-counters">
            <?php foreach ($counters as $c): ?>
                <li>
                    <a class="kb-counter" href="<?= e(url($c['url'])) ?>">
                        <span class="kb-tone kb-tone-<?= e($c['tone']) ?>" aria-hidden="true"><i data-lucide="<?= e($c['icon']) ?>"></i></span>
                        <span><strong class="kb-tone-text-<?= e($c['tone']) ?>"><span aria-hidden="true"><?= str_pad((string) min(99, $c['n']), 2, '0', STR_PAD_LEFT) ?><?= $c['n'] > 99 ? '+' : '' ?></span><span class="visually-hidden"><?= (int) $c['n'] ?> </span></strong><span class="kb-counter-label"><span class="kb-long"><?= e($c['label']) ?></span><span class="kb-short" aria-hidden="true"><?= e($c['short']) ?></span></span></span>
                        <i class="kb-counter-go" data-lucide="chevron-right" aria-hidden="true"></i>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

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

<div class="kb-home-grid">
    <section class="card kb-home-card" aria-labelledby="quick-title">
        <h2 class="kb-home-card-title" id="quick-title"><i data-lucide="layout-grid" aria-hidden="true"></i> Accès rapides</h2>
        <ul class="kb-tiles">
            <?php foreach ($tiles as [$path, $icon, $label, $tone]): ?>
                <li><a class="kb-tile" href="<?= e(url($path)) ?>"><span class="kb-tone kb-tone-<?= e($tone) ?>" aria-hidden="true"><i data-lucide="<?= e($icon) ?>"></i></span><?= e($label) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </section>

    <?php if (can('calendar.use')): ?>
        <section class="card kb-home-card" aria-labelledby="agenda-title">
            <h2 class="kb-home-card-title" id="agenda-title"><i data-lucide="calendar-days" aria-hidden="true"></i> Mon agenda du jour <a href="<?= e(url('/calendar')) ?>">Voir l'agenda</a></h2>
            <?php if ($today === []): ?>
                <p class="text-secondary m-0">Aucun rendez-vous aujourd'hui.</p>
            <?php else: ?>
                <ul class="kb-agenda">
                    <?php foreach (array_slice($today, 0, 5) as $ev): ?>
                        <li>
                            <span class="kb-agenda-time"><?= e($ev['time']) ?></span>
                            <a href="<?= e(url('/calendar/events/' . (int) $ev['id'])) ?>"><?= e($ev['title']) ?></a>
                            <?php if ($ev['location']): ?><span class="kb-agenda-place"><?= e($ev['location']) ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($today) > 5): ?><p class="small m-0 mt-2"><a href="<?= e(url('/calendar')) ?>">+ <?= count($today) - 5 ?> autre(s)</a></p><?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($announcements['latest'] !== []): ?>
        <section class="card kb-home-card" aria-labelledby="news-title" aria-roledescription="carrousel" data-carousel>
            <h2 class="kb-home-card-title" id="news-title"><i data-lucide="megaphone" aria-hidden="true"></i> Actualités et annonces <a href="<?= e(url('/announcements')) ?>">Tout voir</a></h2>
            <ul class="kb-news" data-carousel-track>
                <?php foreach ($announcements['latest'] as $i => $an): ?>
                    <li class="kb-news-item" aria-roledescription="diapositive" aria-label="<?= $i + 1 ?> sur <?= count($announcements['latest']) ?>">
                        <span class="kb-news-tag"><?= (int) $an['important'] ? 'Important' : ((int) $an['pinned'] ? 'Épinglée' : 'Information') ?><?= $an['read_at'] === null ? ' · Nouveau' : '' ?></span>
                        <h3 class="h6 mt-2 mb-1"><a href="<?= e(url('/announcements/' . (int) $an['id'])) ?>"><?= e($an['title']) ?></a></h3>
                        <p class="kb-news-text"><?= e(mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', (string) $an['body'])), 0, 160, '…')) ?></p>
                        <p class="small text-secondary m-0"><i data-lucide="calendar" aria-hidden="true"></i> Publiée le <?= e(format_date($an['published_at'], 'd/m/Y')) ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($announcements['latest']) > 1): ?>
                <div class="kb-news-nav">
                    <button class="btn btn-light" type="button" data-carousel-prev aria-label="Annonce précédente"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
                    <span class="small text-secondary" data-carousel-pos aria-live="polite">1 / <?= count($announcements['latest']) ?></span>
                    <button class="btn btn-light" type="button" data-carousel-next aria-label="Annonce suivante"><i data-lucide="chevron-right" aria-hidden="true"></i></button>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (can('tasks.use')): ?>
        <section class="card kb-home-card" aria-labelledby="tasks-title">
            <h2 class="kb-home-card-title" id="tasks-title"><i data-lucide="list-checks" aria-hidden="true"></i> Mes tâches <a href="<?= e(url('/tasks')) ?>">Voir tout</a></h2>
            <?php if ($myTasks === []): ?>
                <p class="text-secondary m-0">Rien à faire pour le moment.</p>
            <?php else: ?>
                <ul class="kb-home-tasks">
                    <?php foreach ($myTasks as $t): ?>
                        <?php
                        $due = $t['due_date'] === null ? null : ((int) $t['overdue'] ? ['En retard', 'late'] : ($t['due_date'] === $now->format('Y-m-d') ? ['Aujourd\'hui', 'today'] : [date('d/m', (int) strtotime((string) $t['due_date'])), '']));
                        ?>
                        <li>
                            <form method="post" action="<?= e(url('/tasks/' . (int) $t['id'] . '/status')) ?>">
                                <?= csrf_field() ?><input type="hidden" name="status" value="done"><input type="hidden" name="back" value="/">
                                <button class="kb-task-check" type="submit" aria-label="Terminer : <?= e($t['title']) ?>"><i data-lucide="circle" aria-hidden="true"></i></button>
                            </form>
                            <span class="kb-home-task-main">
                                <a href="<?= e(url('/tasks/' . (int) $t['id'])) ?>"><?= e($t['title']) ?></a>
                                <span class="kb-home-task-meta">
                                    <?php if ($due !== null): ?><span class="kb-due <?= $due[1] !== '' ? 'kb-due-' . e($due[1]) : '' ?>"><i data-lucide="calendar" aria-hidden="true"></i> <?= e($due[0]) ?></span><?php endif; ?>
                                    <span class="kb-badge kb-badge-muted"><?= e(TaskService::STATUSES[$t['status']] ?? $t['status']) ?></span>
                                </span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="card kb-home-card" aria-labelledby="activity-title">
        <h2 class="kb-home-card-title" id="activity-title"><i data-lucide="activity" aria-hidden="true"></i> Activité récente <a href="<?= e(url('/notifications')) ?>">Voir tout</a></h2>
        <?php if ($activity === []): ?>
            <p class="text-secondary m-0">Rien de nouveau pour le moment.</p>
        <?php else: ?>
            <ul class="kb-activity">
                <?php foreach ($activity as $n): ?>
                    <?php [$icon, $tone] = $activityIcon((string) $n['type']); ?>
                    <li>
                        <form method="post" action="<?= e(url('/notifications/' . (int) $n['id'] . '/open')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="kb-activity-item<?= $n['read_at'] === null ? ' kb-unread' : '' ?>">
                                <span class="kb-tone kb-tone-<?= e($tone) ?>" aria-hidden="true"><i data-lucide="<?= e($icon) ?>"></i></span>
                                <span class="kb-activity-text"><?= e($n['title']) ?><?= $n['read_at'] === null ? '<span class="visually-hidden"> (non lue)</span>' : '' ?></span>
                                <span class="kb-activity-time"><?= e(relative_time((string) $n['created_at'])) ?></span>
                            </button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <?php if (can('directory.view') && $currentUser['department_id'] !== null): ?>
        <section class="card kb-home-card" aria-labelledby="team-title">
            <h2 class="kb-home-card-title" id="team-title"><i data-lucide="users" aria-hidden="true"></i> Mon service aujourd'hui (<?= count($colleagues) ?>) <a href="<?= e(url('/directory')) ?>">Annuaire</a></h2>
            <?php if ($colleagues === []): ?>
                <p class="text-secondary m-0">Personne d'autre de votre service n'est connecté ou au bureau pour l'instant.</p>
            <?php else: ?>
                <ul class="kb-people">
                    <?php foreach (array_slice($colleagues, 0, 6) as $c): ?>
                        <li>
                            <span class="kb-people-avatar"><?= avatar($c) ?><?php if ($c['online']): ?><span class="kb-online-dot" title="Connecté"></span><?php endif; ?></span>
                            <span class="kb-people-main">
                                <a href="<?= e(url('/directory/' . (int) $c['id'])) ?>"><?= e($c['first_name'] . ' ' . $c['last_name']) ?></a>
                                <span class="small text-secondary"><?= e($c['status_label'] ?? ($c['position'] ?? '')) ?><?= $c['online'] ? '<span class="visually-hidden"> · connecté</span>' : '' ?></span>
                            </span>
                            <?php if (can('chat.use')): ?>
                                <a class="btn btn-light kb-people-msg" href="<?= e(url('/chat/with/' . (int) $c['id'])) ?>" aria-label="Écrire à <?= e($c['first_name'] . ' ' . $c['last_name']) ?>"><i data-lucide="message-circle" aria-hidden="true"></i></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($colleagues) > 6): ?><p class="small m-0 mt-2"><a href="<?= e(url('/directory')) ?>">+ <?= count($colleagues) - 6 ?> autre(s)</a></p><?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<?php if ($team !== []): ?>
    <details class="card mt-4 kb-team"<?= $errors !== [] ? ' open' : '' ?>>
        <summary class="card-header h6 m-0">Statut du jour de mon équipe (<?= count($team) ?>)</summary>
        <div class="card-body">
            <p class="small text-secondary">Les personnes qui ont déjà un statut valable aujourd'hui sont décochées : cochez-les seulement pour le remplacer.</p>
            <?= $this->partial('partials/presence_form', ['targetId' => null, 'status' => null, 'returnTo' => '/', 'errors' => $errors, 'old' => $old, 'idPrefix' => 'team', 'team' => $team]) ?>
        </div>
    </details>
<?php endif; ?>

<?php if ($alerts !== null): ?>
    <section class="card mt-4" aria-labelledby="admin-title">
        <h2 class="card-header h6 m-0" id="admin-title">Administration</h2>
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

<section class="kb-home-help mt-4" aria-labelledby="help-title">
    <h2 class="h6" id="help-title">Besoin d'aide ? Pour un accès, un mot de passe ou un problème de compte :</h2>
    <?= $this->partial('partials/admin_contacts', ['contacts' => $contacts]) ?>
</section>
