<?php
/**
 * Mise en page principale (utilisateur connecté).
 * @var string $content
 * @var array<string,mixed> $currentUser
 * @var string $currentPath
 * @var string|null $title
 * @var list<array{0:string,1:?string}> $breadcrumbs
 */
$title ??= 'Kibarou Groupware';
$breadcrumbs ??= [];
$nav = static function (string $path, string $icon, string $label) use ($currentPath): string {
    $active = $currentPath === $path || ($path !== '/' && $path !== '/admin' && str_starts_with($currentPath, $path));
    return '<a href="' . e(url($path)) . '" class="' . ($active ? 'active' : '') . '"' . ($active ? ' aria-current="page"' : '') . '>'
        . '<i data-lucide="' . e($icon) . '" aria-hidden="true"></i>' . e($label) . '</a>';
};
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · Kibarou Groupware</title>
    <link rel="icon" href="<?= e(url('favicon.png')) ?>" type="image/png">
    <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset('img/apple-touch-icon.png')) ?>">
    <meta name="theme-color" content="#0f1f3d">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body data-base="<?= e(url('/')) ?>" data-last-id="<?= (int) ($lastNotificationId ?? 0) ?>">
<a class="skip-link" href="#contenu">Aller au contenu</a>
<div class="kb-shell">
    <aside class="kb-sidebar" id="kb-sidebar" aria-label="Navigation principale">
        <a class="kb-brand" href="<?= e(url('/')) ?>">
            <img class="kb-brand-logo" src="<?= e(asset('img/logo-mark.webp')) ?>" alt="" width="40" height="40">
            <span>Kibarou<small>Groupware</small></span>
        </a>
        <nav class="kb-nav">
            <?= $nav('/', 'house', 'Accueil') ?>
            <?php if (can('chat.use')): ?>
                <a href="<?= e(url('/chat')) ?>"<?= str_starts_with($currentPath, '/chat') ? ' class="active" aria-current="page"' : '' ?>><i data-lucide="message-square" aria-hidden="true"></i>Messagerie<?php $chatUnread ??= 0; ?><span class="kb-nav-badge" data-chat-badge<?= $chatUnread > 0 ? '' : ' hidden' ?>><?= $chatUnread > 99 ? '99+' : (int) $chatUnread ?></span><span class="visually-hidden" data-chat-badge-label><?= $chatUnread > 0 ? ', ' . (int) $chatUnread . ' non lu' . ($chatUnread > 1 ? 's' : '') : '' ?></span></a>
            <?php endif; ?>
            <?php if (can('calendar.use')): ?><?= $nav('/calendar', 'calendar-days', 'Calendrier') ?><?= $nav('/meetings', 'clipboard-list', 'Réunions') ?><?php endif; ?>
            <?php if (can('tasks.use')): ?><?= $nav('/tasks', 'list-checks', 'Tâches') ?><?= $nav('/projects', 'folder-kanban', 'Projets') ?><?php endif; ?>
            <?php if (can('announcements.view')): ?>
                <a href="<?= e(url('/announcements')) ?>"<?= str_starts_with($currentPath, '/announcements') ? ' class="active" aria-current="page"' : '' ?>><i data-lucide="megaphone" aria-hidden="true"></i>Annonces<?php $announcementsUnread ??= 0; ?><?php if ($announcementsUnread > 0): ?><span class="kb-nav-badge"><?= $announcementsUnread > 99 ? '99+' : (int) $announcementsUnread ?></span><span class="visually-hidden">, <?= (int) $announcementsUnread ?> non lue<?= $announcementsUnread > 1 ? 's' : '' ?></span><?php endif; ?></a>
            <?php endif; ?>
            <?php if (can('workflows.use')): ?>
                <a href="<?= e(url('/workflows')) ?>"<?= str_starts_with($currentPath, '/workflows') ? ' class="active" aria-current="page"' : '' ?>><i data-lucide="clipboard-check" aria-hidden="true"></i>Demandes<?php $workflowsTodo ??= 0; ?><?php if ($workflowsTodo > 0): ?><span class="kb-nav-badge"><?= $workflowsTodo > 99 ? '99+' : (int) $workflowsTodo ?></span><span class="visually-hidden">, <?= (int) $workflowsTodo ?> à valider</span><?php endif; ?></a>
            <?php endif; ?>
            <?php if (can('documents.use')): ?><?= $nav('/documents', 'folder-open', 'Documents') ?><?php endif; ?>
            <?php if (can('directory.view')): ?><?= $nav('/directory', 'contact', 'Annuaire') ?><?php endif; ?>
            <?php if (!empty($webmailOn)): ?><a href="<?= e(url('/courriel')) ?>" target="_blank" rel="noopener"><i data-lucide="mail" aria-hidden="true"></i>Webmail<?= mail_badge($mailUnread ?? 0) ?><span class="visually-hidden"> (nouvel onglet)</span></a><?php endif; ?>
            <?= $nav('/profile', 'user', 'Mon profil') ?>
            <?php if (can('admin.access')): ?>
                <div class="kb-nav-title">Administration</div>
                <?= $nav('/admin', 'shield', 'Vue d\'ensemble') ?>
                <?php if (can('users.view')): ?><?= $nav('/admin/users', 'users', 'Utilisateurs') ?><?php endif; ?>
                <?php if (can('organization.manage')): ?>
                    <?= $nav('/admin/departments', 'building-2', 'Services') ?>
                    <?= $nav('/admin/positions', 'briefcase', 'Fonctions') ?>
                <?php endif; ?>
                <?php if (can('roles.manage')): ?><?= $nav('/admin/roles', 'key-round', 'Rôles et permissions') ?><?php endif; ?>
                <?php if (can('workflows.manage')): ?><?= $nav('/admin/workflow-types', 'clipboard-check', 'Types de demande') ?><?php endif; ?>
                <?php if (can('backups.manage')): ?><?= $nav('/admin/backups', 'database-backup', 'Sauvegardes') ?><?php endif; ?>
                <?php if (can('audit.view')): ?><?= $nav('/admin/audit', 'scroll-text', 'Journal d\'audit') ?><?php endif; ?>
            <?php endif; ?>
        </nav>
    </aside>

    <div class="kb-main">
        <header class="kb-header">
            <button type="button" class="btn btn-light kb-menu-btn" data-kb-toggle="sidebar" aria-controls="kb-sidebar" aria-expanded="false" aria-label="Ouvrir le menu">
                <i data-lucide="menu" aria-hidden="true"></i>
            </button>
            <a class="kb-header-brand" href="<?= e(url('/')) ?>" aria-label="Accueil Kibarou Groupware"><img src="<?= e(asset('img/logo-mark.webp')) ?>" alt="" width="32" height="32"><span>Kibarou<small>Groupware</small></span></a>
            <p class="kb-header-title" aria-hidden="true"><?= e($title) ?></p>
            <nav aria-label="Fil d'Ariane">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?= e(url('/')) ?>">Accueil</a></li>
                    <?php foreach ($breadcrumbs as [$label, $link]): ?>
                        <?php if ($link !== null): ?>
                            <li class="breadcrumb-item"><a href="<?= e(url($link)) ?>"><?= e($label) ?></a></li>
                        <?php else: ?>
                            <li class="breadcrumb-item active" aria-current="page"><?= e($label) ?></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ol>
            </nav>
            <form class="kb-search" method="get" action="<?= e(url('/search')) ?>" role="search">
                <label class="visually-hidden" for="kb-search-q">Rechercher</label>
                <i data-lucide="search" aria-hidden="true"></i>
                <input class="form-control" type="search" id="kb-search-q" name="q" placeholder="Rechercher une personne, un message, un document…" value="<?= e($searchQuery ?? '') ?>" maxlength="100" autocomplete="off">
            </form>
            <div class="ms-auto d-flex align-items-center gap-2">
                <a class="btn btn-light kb-search-btn" href="<?= e(url('/search')) ?>" aria-label="Rechercher"><i data-lucide="search" aria-hidden="true"></i></a>
                <?php $unreadCount ??= 0; ?>
                <a class="btn btn-light kb-bell" href="<?= e(url('/notifications')) ?>" aria-label="Notifications, <?= (int) $unreadCount ?> non lue<?= $unreadCount > 1 ? 's' : '' ?>" data-bell>
                    <i data-lucide="bell" aria-hidden="true"></i>
                    <span class="kb-bell-badge" data-unread-badge<?= $unreadCount > 0 ? '' : ' hidden' ?>><?= $unreadCount > 99 ? '99+' : (int) $unreadCount ?></span>
                </a>
                <div class="dropdown">
                    <button class="btn btn-link text-decoration-none text-body d-flex align-items-center gap-2 p-1" data-bs-toggle="dropdown" aria-expanded="false">
                        <?= avatar($currentUser) ?>
                        <span class="d-none d-md-inline fw-medium"><?= e($currentUser['first_name'] . ' ' . $currentUser['last_name']) ?></span>
                        <i data-lucide="chevron-down" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="<?= e(url('/profile')) ?>"><i data-lucide="user" aria-hidden="true"></i> Mon profil</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('/profile/password')) ?>"><i data-lucide="lock" aria-hidden="true"></i> Mot de passe</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="post" action="<?= e(url('/logout')) ?>">
                                <?= csrf_field() ?>
                                <button class="dropdown-item text-danger" type="submit"><i data-lucide="log-out" aria-hidden="true"></i> Se déconnecter</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="kb-content" id="contenu">
            <?php if (!empty($flash)): ?>
                <div class="alert alert-<?= e($flashType === 'danger' ? 'danger' : 'success') ?> d-flex align-items-center gap-2" role="alert">
                    <i data-lucide="<?= $flashType === 'danger' ? 'alert-triangle' : 'check-circle-2' ?>" aria-hidden="true"></i>
                    <span><?= e($flash) ?></span>
                </div>
            <?php endif; ?>
            <?php if (!empty($errors) && empty($hideErrorSummary)): ?>
                <div class="alert alert-danger" role="alert">Le formulaire contient des erreurs. Corrigez les champs signalés.</div>
            <?php endif; ?>
            <?php
            // Lot 12 : le premier titre de page (.kb-page-title) reçoit l'icône colorée de son module, sauf s'il a déjà la sienne (kb-no-icon).
            $module = module_meta($currentPath);
            if ($module !== null) {
                $content = preg_replace('/<div class="kb-page-title(?![^"]*kb-no-icon)(?: [^"]*)?">/', '$0<span class="kb-tone kb-tone-' . $module['tone'] . ' kb-page-icon" aria-hidden="true"><i data-lucide="' . $module['icon'] . '"></i></span>', $content, 1) ?? $content;
            }
            ?>
            <?= $content ?>
        </main>
        <?php if (empty($hideTabbar)): ?>
            <?php $tab = static fn (string $path, string $icon, string $label, string $badge = '') => '<a href="' . e(url($path)) . '"'
                . (($path === '/' ? $currentPath === '/' : str_starts_with($currentPath, $path)) ? ' class="active" aria-current="page"' : '') . '><i data-lucide="' . e($icon) . '" aria-hidden="true"></i>' . e($label) . $badge . '</a>';
            // « Plus » : tous les autres modules (lot 13) ; actif hors des quatre onglets.
            $more = array_filter([
                ['/meetings', 'Réunions', can('calendar.use')], ['/projects', 'Projets', can('tasks.use')], ['/workflows', 'Demandes', can('workflows.use')],
                ['/announcements', 'Annonces', can('announcements.view')], ['/documents', 'Documents', can('documents.use')], ['/directory', 'Annuaire', can('directory.view')],
                ['/courriel', 'Webmail', !empty($webmailOn)],
                ['/notifications', 'Notifications', true], ['/profile', 'Mon profil', true], ['/admin', 'Administration', can('admin.access')],
            ], static fn ($t) => $t[2]);
            $moreActive = $currentPath !== '/' && !preg_match('#^/(chat|calendar|tasks)(/|$)#', $currentPath); ?>
            <nav class="kb-tabbar" aria-label="Navigation rapide">
                <?= $tab('/', 'house', 'Accueil') ?>
                <?php if (can('chat.use')): ?><?= $tab('/chat', 'message-square', 'Messages', ($chatUnread ?? 0) > 0 ? '<span class="kb-tab-badge">' . ((int) $chatUnread > 99 ? '99+' : (int) $chatUnread) . '</span><span class="visually-hidden">, ' . (int) $chatUnread . ' non lu(s)</span>' : '') ?><?php endif; ?>
                <?php if (can('calendar.use')): ?><?= $tab('/calendar', 'calendar-days', 'Agenda') ?><?php endif; ?>
                <?php if (can('tasks.use')): ?><?= $tab('/tasks', 'list-checks', 'Tâches') ?><?php endif; ?>
                <button type="button" class="<?= $moreActive ? 'active' : '' ?>" data-bs-toggle="offcanvas" data-bs-target="#kb-more" aria-controls="kb-more" aria-haspopup="dialog"<?= $moreActive ? ' aria-current="page"' : '' ?>><i data-lucide="layout-grid" aria-hidden="true"></i>Plus</button>
            </nav>
            <div class="offcanvas offcanvas-bottom kb-more" tabindex="-1" id="kb-more" aria-labelledby="kb-more-title">
                <div class="offcanvas-header">
                    <h2 class="offcanvas-title h5" id="kb-more-title">Tous les modules</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fermer"></button>
                </div>
                <div class="offcanvas-body">
                    <ul class="kb-tiles">
                        <?php foreach ($more as [$path, $label]): ['icon' => $icon, 'tone' => $tone] = module_meta($path); ?>
                            <li><a class="kb-tile" href="<?= e(url($path)) ?>"<?= $path === '/courriel' ? ' target="_blank" rel="noopener"' : '' ?><?= $currentPath === $path || str_starts_with($currentPath, $path . '/') ? ' aria-current="page"' : '' ?>><span class="kb-tone kb-tone-<?= e($tone) ?>" aria-hidden="true"><i data-lucide="<?= e($icon) ?>"></i></span><?= e($label) ?><?= $path === '/courriel' ? mail_badge($mailUnread ?? 0) . '<span class="visually-hidden"> (nouvel onglet)</span>' : '' ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                    <form method="post" action="<?= e(url('/logout')) ?>" class="mt-3">
                        <?= csrf_field() ?>
                        <button class="btn btn-outline-danger w-100" type="submit"><i data-lucide="log-out" aria-hidden="true"></i> Se déconnecter</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<div class="modal fade" id="kb-confirm" tabindex="-1" aria-labelledby="kb-confirm-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h2 class="modal-title h5" id="kb-confirm-title">Confirmation</h2></div>
            <div class="modal-body"><p class="mb-0" data-kb-confirm-text></p></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-primary" data-kb-confirm-ok>Confirmer</button>
            </div>
        </div>
    </div>
</div>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/lucide/lucide.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php if (str_starts_with($currentPath, '/chat')): ?><script src="<?= e(asset('js/chat-attachments.js')) ?>"></script><script src="<?= e(asset('js/chat.js')) ?>"></script><?php endif; ?>
<?php if ($currentPath === '/documents'): ?><script src="<?= e(asset('js/documents.js')) ?>"></script><?php endif; ?>
<?php if ($currentPath === '/'): ?><script src="<?= e(asset('js/home.js')) ?>"></script><?php endif; ?>
<?php if ($currentPath === '/tasks' || $currentPath === '/projects'): ?><script src="<?= e(asset('js/tasks.js')) ?>"></script><?php endif; ?>
</body>
</html>
