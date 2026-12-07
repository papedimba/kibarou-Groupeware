<?php
/** @var string $q @var array<string,list<array<string,mixed>>> $groups */
$this->layout('layouts/app', ['title' => 'Recherche', 'breadcrumbs' => [['Recherche', null]]]);
$total = array_sum(array_map('count', $groups));
$heads = [
    'people' => ['Personnes', 'contact', '/directory?q='],
    'messages' => ['Messages', 'message-square', '/chat/search?q='],
    'documents' => ['Documents', 'folder-open', '/documents/search?q='],
    'tasks' => ['Tâches', 'list-checks', null],
    'announcements' => ['Annonces', 'megaphone', '/announcements?q='],
];
?>
<div class="kb-page-title"><h1>Recherche<?= $q !== '' ? ' : « ' . e($q) . ' »' : '' ?></h1></div>
<form class="kb-search-page mb-4" method="get" action="<?= e(url('/search')) ?>" role="search">
    <label class="visually-hidden" for="search-page-q">Rechercher</label>
    <input class="form-control" type="search" id="search-page-q" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Une personne, un message, un document, une tâche…" <?= $q === '' ? 'autofocus' : '' ?>>
    <button class="btn btn-primary" type="submit"><i data-lucide="search" aria-hidden="true"></i> Rechercher</button>
</form>
<?php if (mb_strlen($q) < 2): ?>
    <div class="kb-empty"><p class="m-0">Tapez au moins 2 caractères. La recherche couvre ce que vous avez le droit de voir : personnes, messages, documents, tâches et annonces.</p></div>
<?php elseif ($total === 0): ?>
    <div class="kb-empty"><p class="m-0">Aucun résultat pour « <?= e($q) ?> ».</p></div>
<?php else: ?>
    <p class="visually-hidden" role="status"><?= (int) $total ?> résultat(s)</p>
    <div class="kb-search-groups">
        <?php foreach ($groups as $type => $rows): ?>
            <?php if ($rows === []) { continue; } [$label, $icon, $more] = $heads[$type]; ?>
            <section class="card kb-home-card" aria-labelledby="sr-<?= e($type) ?>">
                <h2 class="kb-home-card-title" id="sr-<?= e($type) ?>"><i data-lucide="<?= e($icon) ?>" aria-hidden="true"></i> <?= e($label) ?>
                    <?php if ($more !== null && count($rows) >= 5): ?><a href="<?= e(url($more . rawurlencode($q))) ?>">Tout voir</a><?php endif; ?></h2>
                <ul class="kb-search-list">
                    <?php foreach ($rows as $r): ?>
                        <li>
                            <?php if ($type === 'people'): ?>
                                <a href="<?= e(url('/directory/' . (int) $r['id'])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a>
                                <span class="small text-secondary"><?= e(implode(' · ', array_filter([$r['position_title'] ?? null, $r['department_name'] ?? null]))) ?></span>
                            <?php elseif ($type === 'messages'): ?>
                                <a href="<?= e(url('/chat/' . (int) $r['conversation_id'] . '?around=' . (int) $r['message_id'] . '#m' . (int) $r['message_id'])) ?>"><?= e($r['conversation_title'] ?: 'Conversation') ?></a>
                                <span class="small text-secondary"><?= e($r['sender_name']) ?>, <?= e(relative_time($r['created_at'])) ?> : <?= $r['excerpt_html'] /* échappé puis surligné par ChatRepository */ ?></span>
                            <?php elseif ($type === 'documents'): ?>
                                <a href="<?= e(url('/documents/files/' . (int) $r['id'])) ?>"><?= e($r['name']) ?></a>
                                <span class="small text-secondary"><?= e($r['space_name'] . ($r['folder_name'] ? ' › ' . $r['folder_name'] : '')) ?> · <?= e(format_date($r['updated_at'], 'd/m/Y')) ?></span>
                            <?php elseif ($type === 'tasks'): ?>
                                <a href="<?= e(url('/tasks/' . (int) $r['id'])) ?>"><?= e($r['title']) ?></a>
                                <span class="small text-secondary"><?= e(\App\Modules\Tasks\TaskService::STATUSES[$r['status']] ?? '') ?> · <?= e($r['assignee_name']) ?></span>
                            <?php else: ?>
                                <a href="<?= e(url('/announcements/' . (int) $r['id'])) ?>"><?= e($r['title']) ?></a>
                                <span class="small text-secondary"><?= e(format_date($r['published_at'], 'd/m/Y')) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
