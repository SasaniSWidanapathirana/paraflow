<?php
/**
 * Top bar. Expects $user, $breadcrumb (array of labels) and $unreadCount.
 */
$breadcrumb = $breadcrumb ?? ['Dashboard', 'Home'];
?>
<header class="topbar">
    <div class="breadcrumb">
        <svg viewBox="0 0 24 24" class="star"><polygon points="12 3 14.8 9 21 9.5 16.2 13.6 17.8 20 12 16.5 6.2 20 7.8 13.6 3 9.5 9.2 9"/></svg>
        <?php foreach ($breadcrumb as $i => $crumb): ?>
            <?php if ($i > 0): ?><span class="crumb-sep">/</span><?php endif; ?>
            <span class="<?= $i === array_key_last($breadcrumb) ? 'crumb-active' : 'crumb-muted' ?>"><?= e($crumb) ?></span>
        <?php endforeach; ?>
    </div>
    <div class="top-actions">
        <a class="icon-btn bell" href="<?= e(url('views/common/notifications.php')) ?>" aria-label="Notifications (<?= (int)$unreadCount ?> unread)">
            <svg viewBox="0 0 24 24"><path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>
            <?php if ($unreadCount): ?><span class="bell-dot"><?= $unreadCount > 9 ? '9+' : (int)$unreadCount ?></span><?php endif; ?>
        </a>
        <a class="user" href="<?= e(url('views/common/profile.php')) ?>">
            <?= avatar_html($user) ?>
            <span class="user-meta">
                <span class="user-name"><?= e($user['full_name']) ?></span>
                <span class="user-role"><?= e($user['role_name']) ?></span>
            </span>
        </a>
    </div>
</header>
