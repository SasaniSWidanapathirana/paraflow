<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';

$user = require_login([ROLE_ADMIN]);
$rows = (new RequestModel(db()))->allRequests();
$statusCount = array_count_values(array_column($rows, 'status'));
$typeCount = array_count_values(array_column($rows, 'type_name'));

$pageTitle = 'All Requests';
$currentPage = 'requests';
$breadcrumb = ['Administration', 'All Requests'];
require __DIR__ . '/../components/layout_start.php';
?>
<link rel="stylesheet" href="/paraflow/public/css/medicalClaim.css">
<div class="page-head">
    <div>
        <h1>All Requests</h1>
        <p>Status of every medical claim and purchase request. Administrators can view progress and history.</p>
    </div>
</div>

<div class="claim-toolbar">
    <button type="button" class="claim-add" id="refreshBtn" onclick="location.reload()"><span class="claim-add-icon"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg></span><span>Refresh</span></button>
    <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="all" placeholder="Search requests..." aria-label="Search requests"></label>
</div>

<div class="panel">
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by status</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="all" data-field="status" role="group" aria-label="Filter by status">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($rows) ?></em></button>
                <?php foreach (['In Review', 'Returned', 'Approved', 'Rejected', 'Cancelled'] as $s): ?>
                    <button type="button" class="chip" data-value="<?= e($s) ?>" aria-pressed="false"><?= e($s) ?><em><?= (int)($statusCount[$s] ?? 0) ?></em></button>
                <?php endforeach; ?>
            </div>
            <span class="filter-divider" aria-hidden="true"></span>
            <span class="filter-group-label">Type</span>
            <div class="chips" data-filter="all" data-field="type" role="group" aria-label="Filter by type">
                <button type="button" class="chip" data-value="" aria-pressed="true">Both types<em><?= count($rows) ?></em></button>
                <button type="button" class="chip" data-value="Medical Bill Claim" aria-pressed="false">Medical<em><?= (int)($typeCount['Medical Bill Claim'] ?? 0) ?></em></button>
                <button type="button" class="chip" data-value="Purchase Request" aria-pressed="false">Purchase<em><?= (int)($typeCount['Purchase Request'] ?? 0) ?></em></button>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="all" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="all">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
    <div class="dt-wrap">
        <table class="dt" data-table="all">
            <thead><tr>
                <th data-sort="ref">Request</th><th data-sort="type">Type</th><th data-sort="who">Employee</th><th data-sort="dept">Department</th>
                <th data-sort="amount" data-type="num" class="num">Amount (LKR)</th><th>Current step</th><th data-sort="status">Status</th><th data-sort="created">Submitted</th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr class="row-link" tabindex="0" data-href="<?= e(url('views/common/request.php?id=' . (int)$r['request_id'])) ?>"
                    data-ref="<?= e($r['reference_no']) ?>" data-type="<?= e($r['type_name']) ?>" data-who="<?= e($r['submitter_name']) ?>" data-dept="<?= e($r['department_name']) ?>"
                    data-amount="<?= e($r['total_amount']) ?>" data-status="<?= e($r['status']) ?>" data-created="<?= e($r['created_at']) ?>">
                    <td class="ref"><?= e($r['reference_no']) ?><span class="sub" style="font-weight:400"><?= e($r['title']) ?></span></td>
                    <td><span class="tag <?= (int)$r['request_type_id'] === TYPE_MEDICAL ? 'tag--medical' : 'tag--purchase' ?>"><?= e($r['type_name']) ?></span></td>
                    <td><?= e($r['submitter_name']) ?></td>
                    <td><?= e($r['department_name']) ?></td>
                    <td class="num"><?= e(money($r['total_amount'], false)) ?></td>
                    <td><?= e($r['current_step_name'] ? $r['current_step_name'] . ' (' . $r['current_approver_role'] . ')' : '—') ?></td>
                    <td><span class="badge <?= e(status_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                    <td class="nowrap"><?= e(fmt_date($r['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty="all" hidden>No requests match.</div>
    <div class="dt-foot"><span data-count="all"></span><span>Click a row for full progress and audit history</span></div>
</div>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
