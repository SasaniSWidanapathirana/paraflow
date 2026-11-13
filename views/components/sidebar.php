<?php
/**
 * Role-aware sidebar. Expects $user (current_user()) and $currentPage.
 */
$currentPage = $currentPage ?? 'dashboard';
$roleId = $user['role_id'];

$common = [
    ['id' => 'notification', 'label' => 'Notifications', 'icon' => 'notification', 'url' => url('views/common/notifications.php')],
    ['id' => 'audit',        'label' => 'Audit History', 'icon' => 'audit',        'url' => url('views/common/audit.php')],
    ['id' => 'profile',      'label' => 'My Profile',    'icon' => 'profile',      'url' => url('views/common/profile.php')],
];
$myRequests = [
    ['id' => 'medical',  'label' => 'Medical Bill Claim', 'icon' => 'medical',  'url' => url('views/employee/medicalBillClaim.php')],
    ['id' => 'purchase', 'label' => 'Purchase Request',   'icon' => 'purchase', 'url' => url('views/employee/purchase_request.php')],
];

if ($roleId === ROLE_ADMIN) {
    $menuItems = array_merge([
        ['id' => 'dashboard', 'label' => 'Dashboard',          'icon' => 'dashboard', 'url' => home_url($roleId)],
        ['id' => 'users',     'label' => 'Users & Roles',      'icon' => 'users',     'url' => url('views/admin/users.php')],
        ['id' => 'requests',  'label' => 'All Requests',       'icon' => 'requests',  'url' => url('views/admin/requests.php')],
    ], $common);
    $favorites = [['All Requests', url('views/admin/requests.php')], ['Users & Roles', url('views/admin/users.php')]];
} elseif (in_array($roleId, [ROLE_HR, ROLE_HEAD, ROLE_FINANCE], true)) {
    $menuItems = array_merge([
        ['id' => 'dashboard', 'label' => 'Dashboard',        'icon' => 'dashboard', 'url' => home_url($roleId)],
        ['id' => 'queue',     'label' => 'Approval Queue',   'icon' => 'queue',     'url' => url('views/reviewer/queue.php')],
        ['id' => 'history',   'label' => 'Decision History', 'icon' => 'history',   'url' => url('views/reviewer/history.php')],
    ], $roleId === ROLE_HEAD ? [
        // Workflows tab hidden for now:
        // ['id' => 'workflows', 'label' => 'Workflows',          'icon' => 'workflow',  'url' => url('views/admin/workflows.php')],
        ['id' => 'settings',  'label' => 'Categories & Rules', 'icon' => 'settings',  'url' => url('views/admin/settings.php')],
    ] : [], $roleId === ROLE_HEAD ? [$myRequests[0]] : $myRequests, $common);
    $favorites = [['Approval Queue', url('views/reviewer/queue.php')], $roleId === ROLE_HEAD ? ['Categories & Rules', url('views/admin/settings.php')] /* ['Workflows', url('views/admin/workflows.php')] hidden for now */ : ['My Medical Claims', url('views/employee/medicalBillClaim.php')]];
} else {
    $menuItems = array_merge([
        ['id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'url' => home_url($roleId)],
    ], $myRequests, $common);
    $favorites = [['New Medical Claim', url('views/employee/medicalBillClaim.php?new=1')], ['New Purchase Request', url('views/employee/purchase_request.php?new=1')]];
}

$icons = [
    'dashboard'    => '<rect x="3" y="3" width="8" height="8" rx="2"/><rect x="13" y="3" width="8" height="8" rx="2"/><rect x="3" y="13" width="8" height="8" rx="2"/><rect x="13" y="13" width="8" height="8" rx="2"/>',
    'medical'      => '<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/>',
    'purchase'     => '<path d="M3 4h2l2.4 11h11l2-8H6.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
    'audit'        => '<path d="M3 12a9 9 0 1 0 3-6.7"/><polyline points="3 4 3 9 8 9"/><polyline points="12 7 12 12 15 14"/>',
    'notification' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
    'profile'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    'queue'        => '<path d="M3 13h5l2 3h4l2-3h5"/><path d="M5 5h14l2 8v6H3v-6z"/>',
    'history'      => '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>',
    'users'        => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5s6.5 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14.7c2 .6 3.5 2.3 3.5 5.3"/>',
    'workflow'     => '<rect x="3" y="3" width="6" height="6" rx="1.5"/><rect x="15" y="15" width="6" height="6" rx="1.5"/><path d="M9 6h4a3 3 0 0 1 3 3v6"/>',
    'settings'     => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
    'requests'     => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
];
?>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <span class="logo">PARA<span class="logo-red">FLOW</span></span>
        <button class="icon-btn sidebar-toggle" id="sidebarToggle" aria-label="Toggle sidebar" type="button">
            <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="3"/><line x1="10" y1="4" x2="10" y2="20"/></svg>
        </button>
    </div>

    <div class="search">
        <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><line x1="16.5" y1="16.5" x2="21" y2="21"/></svg>
        <input type="text" id="menuSearch" placeholder="Search menu..." aria-label="Search menu">
        <kbd>/</kbd>
    </div>

    <div class="favorites">
        <p class="fav-title">Favorites</p>
        <?php foreach ($favorites as [$label, $href]): ?>
            <a href="<?= e($href) ?>" class="fav-link"><span>›</span> <?= e($label) ?></a>
        <?php endforeach; ?>
    </div>

    <p class="menu-label">MAIN MENU</p>
    <nav class="menu" aria-label="Main menu">
        <?php foreach ($menuItems as $item): $active = $currentPage === $item['id']; ?>
            <a href="<?= e($item['url']) ?>" class="menu-item <?= $active ? 'active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" <?= $item['icon'] === 'dashboard' ? 'class="fill"' : '' ?>><?= $icons[$item['icon']] ?></svg>
                <span><?= e($item['label']) ?></span>
                <?php if ($item['id'] === 'notification' && !empty($unreadCount)): ?><em class="menu-count"><?= (int)$unreadCount ?></em><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-bottom">
        <div class="logoutbox">
            <a href="<?= e(url('controller/logout.php')) ?>" class="logout-link">
                <svg viewBox="0 0 24 24"><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg>
                <span>Logout</span>
            </a>
        </div>
    </div>
</aside>
