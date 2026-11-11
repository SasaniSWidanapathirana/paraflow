<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';

$user = require_login();
$notes = (new RequestModel(db()))->notifications($user['user_id'], 300);
$types = array_count_values(array_column($notes, 'notif_type'));
$unread = count(array_filter($notes, fn($n) => !(int)$n['is_read']));
$icon = [
    'Correction Requested' => ['warn', '!'], 'Approved' => ['ok', '✓'], 'Rejected' => ['bad', '✕'],
    'Pending Approval' => ['info-ic', '→'], 'New Request' => ['info-ic', '+'], 'Info' => ['info-ic', 'i'],
];

$pageTitle = 'Notifications';
$currentPage = 'notification';
$breadcrumb = ['Notifications', 'All'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Notifications</h1>
        <p>Alerts about new requests, pending approvals, corrections, approvals and rejections. You have <?= (int)$unread ?> unread.</p>
    </div>
    <div class="actions">
        <button type="button" class="btn btn--outline" data-pending="Marking all notifications as read" <?= $unread ? '' : 'disabled' ?>>Mark all as read</button>
    </div>
</div>

<div class="panel">
    <div class="toolbar filter-search-toolbar">
        <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="notes" placeholder="Search notifications..." aria-label="Search notifications"></label>
    </div>
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by type</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="notes" data-field="type" role="group" aria-label="Filter by type">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($notes) ?></em></button>
                <?php foreach ($types as $type => $n): ?>
                    <button type="button" class="chip" data-value="<?= e($type) ?>" aria-pressed="false"><?= e($type) ?><em><?= (int)$n ?></em></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="notes" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="notes">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
    <table class="dt" data-table="notes">
        <tbody>
        <?php foreach ($notes as $n): [$cls, $sym] = $icon[$n['notif_type']] ?? ['info-ic', 'i']; ?>
            <tr class="<?= $n['request_id'] ? 'row-link' : '' ?>" data-type="<?= e($n['notif_type']) ?>" tabindex="0"
                <?= $n['request_id'] ? 'data-href="' . e(url('views/common/request.php?id=' . (int)$n['request_id'])) . '"' : '' ?>>
                <td style="width:56px"><span class="n-icon <?= e($cls) ?>"><?= e($sym) ?></span></td>
                <td>
                    <b style="color:var(--navy)"><?= e($n['notif_type']) ?></b>
                    <?php if (!(int)$n['is_read']): ?><span class="pill" style="margin-left:6px">New</span><?php endif; ?>
                    <span class="sub" style="font-size:12.5px;color:#4b4f66"><?= e($n['message']) ?></span>
                </td>
                <td class="nowrap muted"><?= e($n['reference_no'] ?? '') ?></td>
                <td class="nowrap muted text-right"><?= e(fmt_datetime($n['created_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="empty" data-empty="notes" hidden><?= $notes ? 'No notifications match.' : 'You have no notifications yet.' ?></div>
    <div class="dt-foot"><span data-count="notes"></span><span>Click a notification to open its request</span></div>
</div>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
