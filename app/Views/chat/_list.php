<?php
/** @var list<array<string,mixed>> $conversations @var array<string,mixed>|null $conversation @var string $filter @var int $unreadConversations @var array<int,true> $online */
$currentId = $conversation !== null ? (int) $conversation['id'] : 0;
$query = $filter !== '' ? '?f=' . $filter : '';
?>
<div class="kb-chat-list-head">
    <h1 class="h5 m-0 fw-bold">Messagerie</h1>
    <div class="kb-chat-list-actions">
        <a class="btn btn-light btn-sm kb-chat-new" href="<?= e(url('/chat/channels')) ?>"><i data-lucide="hash" aria-hidden="true"></i> Salons</a>
        <a class="btn btn-primary btn-sm kb-chat-new" href="<?= e(url('/chat/new')) ?>"><i data-lucide="square-pen" aria-hidden="true"></i> <span class="kb-chat-new-label">Nouvelle conversation</span><span class="kb-chat-new-short">Nouveau</span></a>
    </div>
</div>
<nav class="kb-tabs kb-tabs-scroll kb-chat-filters" aria-label="Filtrer les conversations">
    <?php foreach (\App\Modules\Chat\ChatController::FILTERS as $key => $label): ?>
        <a href="<?= e(url('/chat' . ($key !== '' ? '?f=' . $key : ''))) ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if ($key === 'unread' && $unreadConversations > 0): ?><span class="kb-tab-n">(<?= $unreadConversations ?>)</span><?php endif; ?></a>
    <?php endforeach; ?>
</nav>
<form class="kb-chat-search" method="get" action="<?= e(url('/chat/search')) ?>" role="search">
    <label class="visually-hidden" for="chat-search">Rechercher dans mes messages</label>
    <input class="form-control" type="search" id="chat-search" name="q" placeholder="Rechercher dans mes messages" minlength="2" maxlength="100" value="<?= e($q ?? '') ?>">
</form>
<?php if ($conversations === []): ?>
    <p class="kb-chat-empty"><?= match ($filter) {
        'unread' => 'Aucune conversation non lue.', 'groups' => 'Aucun groupe ni salon.',
        'favorites' => 'Aucun favori. Touchez l\'étoile en haut d\'une conversation pour l\'ajouter ici.',
        default => 'Aucune conversation pour l\'instant.<br>Écrivez à un collègue depuis l\'annuaire ou créez un groupe.',
    } ?></p>
<?php endif; ?>
    <ul class="kb-chat-list" data-chat-list data-filter="<?= e($filter) ?>"<?= $conversations === [] ? ' hidden' : '' ?>>
        <?php foreach ($conversations as $c): ?>
            <?php $unread = (int) $c['unread']; $active = (int) $c['id'] === $currentId; ?>
            <li>
                <a class="kb-chat-item<?= $unread > 0 ? ' is-unread' : '' ?><?= $active ? ' is-active' : '' ?>" href="<?= e(url('/chat/' . (int) $c['id']) . $query) ?>"<?= $active ? ' aria-current="page"' : '' ?> data-conversation-id="<?= (int) $c['id'] ?>">
                    <?php if ($c['type'] !== 'direct'): ?>
                        <span class="kb-avatar kb-avatar-group" aria-hidden="true"><i data-lucide="<?= $c['type'] === 'channel' ? 'hash' : ($c['type'] === 'department' ? 'building-2' : 'users') ?>"></i></span>
                    <?php else: ?>
                        <span class="kb-people-avatar"><?= avatar(['id' => $c['other_id'], 'first_name' => $c['other_first_name'], 'last_name' => $c['other_last_name'], 'avatar_path' => $c['other_avatar_path']]) ?><?php if (isset($online[(int) $c['other_id']])): ?><span class="kb-online-dot"></span><span class="visually-hidden">, en ligne</span><?php endif; ?></span>
                    <?php endif; ?>
                    <span class="kb-chat-item-text">
                        <span class="kb-chat-item-title"><?= e($c['title']) ?><?php if ((int) $c['favorite'] === 1): ?> <i data-lucide="star" class="kb-chat-fav" aria-hidden="true"></i><span class="visually-hidden"> (favori)</span><?php endif; ?></span>
                        <span class="kb-chat-item-last"><?= $c['last_body'] !== null ? e($c['last_body']) : 'Pas encore de message' ?></span>
                    </span>
                    <span class="kb-chat-item-side">
                        <span class="kb-chat-item-time"><?= e(relative_time((string) $c['last_event_at'])) ?></span>
                        <?php if ($unread > 0): ?><span class="kb-chat-count"><?= $unread > 99 ? '99+' : $unread ?><span class="visually-hidden"> non lu<?= $unread > 1 ? 's' : '' ?></span></span><?php endif; ?>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
