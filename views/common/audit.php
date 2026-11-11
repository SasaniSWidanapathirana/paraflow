<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';

$user = require_login();
$isAdmin = $user['role_id'] === ROLE_ADMIN;
$rows = (new RequestModel(db()))->auditFor($user, 1000);
$actions = array_count_values(array_column($rows, 'action'));

$pageTitle = 'Audit History';
$currentPage = 'audit';
$breadcrumb = ['Audit History', $isAdmin ? 'System log' : 'My activity'];
$extraCss = ['audit.css'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1><?= $isAdmin ? 'System Audit Log' : 'Audit History' ?></h1>
        <p><?= $isAdmin
            ? 'Every recorded action, decision, user and status change. The log is append-only: entries cannot be edited or deleted, even by an administrator.'
            : 'Timestamped history of your requests and of the requests you have reviewed.' ?></p>
    </div>
</div>
<div class="claim-toolbar">
        <button type="button" class="claim-add" data-pending="Exporting the audit log to CSV"><span class="claim-add-icon"><svg viewBox="0 0 24 24" aria-hidden="true" style="width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 17v4h14v-4"/></svg></span><span>Export CSV</span></button>
        <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="audit" placeholder="Search reference, user, details..." aria-label="Search audit log"></label>
    </div>
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by action</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="audit" data-field="action" role="group" aria-label="Filter by action">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($rows) ?></em></button>
                <?php foreach ($actions as $a => $n): ?>
                    <button type="button" class="chip" data-value="<?= e($a) ?>" aria-pressed="false"><?= e(ucwords(strtolower($a))) ?><em><?= (int)$n ?></em></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="audit" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="audit">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
    <div class="dt-wrap">
        <table class="dt" data-table="audit">
            <thead><tr>
                <th data-sort="time">Date &amp; time</th><th data-sort="ref">Request</th><th data-sort="action">Action</th>
                <th>Status change</th><th data-sort="user">User</th><th>Details</th><?php if ($isAdmin): ?><th>IP</th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr class="<?= $r['request_id'] ? 'row-link' : '' ?>" tabindex="0" data-action="<?= e($r['action']) ?>"
                    data-time="<?= e($r['created_at']) ?>" data-ref="<?= e($r['reference_no'] ?? '') ?>" data-user="<?= e($r['full_name'] ?? '') ?>"
                    <?= $r['request_id'] ? 'data-href="' . e(url('views/common/request.php?id=' . (int)$r['request_id'])) . '"' : '' ?>>
                    <td class="nowrap"><?= e(date('d M Y, H:i:s', strtotime($r['created_at']))) ?></td>
                    <td class="ref"><?= e($r['reference_no'] ?? '—') ?></td>
                    <td><span class="pill <?= match ($r['action']) { 'APPROVED' => 'pill--green', 'REJECTED', 'CANCELLED' => 'pill--red', 'RETURNED' => 'pill--orange', default => '' } ?>"><?= e($r['action']) ?></span></td>
                    <td class="nowrap"><?= e($r['old_status'] ?? '—') ?> → <?= e($r['new_status'] ?? '—') ?></td>
                    <td><?= e($r['full_name'] ?? 'System') ?><span class="sub"><?= e($r['role_name'] ?? '') ?></span></td>
                    <td><?= e($r['details'] ?? '') ?></td>
                    <?php if ($isAdmin): ?><td class="muted nowrap"><?= e($r['ip_address'] ?? '—') ?></td><?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty="audit" hidden><?= $rows ? 'No entries match.' : 'No activity recorded yet.' ?></div>
    <div class="dt-foot"><span data-count="audit"></span><span>Newest first · append-only</span></div>
</div>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
