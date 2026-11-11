<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';
require_once __DIR__ . '/../../models/purchaseRequestModels.php';
require_once __DIR__ . '/../../models/Workflow.php';

$user = require_login([ROLE_EMPLOYEE, ROLE_HR, ROLE_HEAD, ROLE_FINANCE]);
$rm = new RequestModel(db());
$requests   = $rm->purchaseListForUser($user['user_id']);
$categories = (new PurchaseRequest(db()))->activeCategories();

// Route preview data (configured steps and amount conditions)
$wf = new Workflow(db());
$steps = $wf->steps($wf->activeWorkflowId(TYPE_PURCHASE));

$statuses = ['In Review', 'Returned', 'Approved', 'Rejected', 'Cancelled'];
$statusCount = array_count_values(array_column($requests, 'status'));
$cancellable = [];
foreach ($requests as $r) {
    $full = $rm->find((int)$r['request_id']);
    $cancellable[(int)$r['request_id']] = $full && $rm->canCancel($user, $full);
}

$pageTitle = 'Purchase Requests';
$currentPage = 'purchase';
$breadcrumb = ['My Requests', 'Purchase Requests'];
$extraJs = ['purchaseRequests.js'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Purchase Requests</h1>
        <p>Request IT equipment, networking equipment or office supplies. </p>
    </div>
</div>
 <div class="claim-toolbar">
        <button type="button" class="claim-add" data-drawer-open="prDrawer" id="addBtn"><span class="claim-add-icon">＋</span><span>New Purchase Request</span></button>
        <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="pr" placeholder="Search requests..." aria-label="Search purchase requests"></label>
    </div>

<div class="panel">
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by status</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="pr" data-field="status" role="group" aria-label="Filter by status">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($requests) ?></em></button>
                <?php foreach ($statuses as $s): ?>
                    <button type="button" class="chip" data-value="<?= e($s) ?>" aria-pressed="false"><?= e($s) ?><em><?= (int)($statusCount[$s] ?? 0) ?></em></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="pr" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="pr">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
        
    </div>
    <div class="dt-wrap">
        <table class="dt" data-table="pr">
            <thead><tr>
                <th data-sort="ref">Request ID</th>
                <th data-sort="category">Category</th>
                <th data-sort="title">Title</th>
                <th data-sort="items" data-type="num" class="num">Items</th>
                <th data-sort="amount" data-type="num" class="num">Total (LKR)</th>
                <th data-sort="needed">Needed by</th>
                <th>Current stage</th>
                <th data-sort="status">Status</th>
                <th>Action</th>
            </tr></thead>
            <tbody>
            <?php foreach ($requests as $r): $id = (int)$r['request_id']; ?>
                <tr class="row-link" tabindex="0" data-href="<?= e(url('views/common/request.php?id=' . $id)) ?>"
                    data-ref="<?= e($r['reference_no']) ?>" data-category="<?= e($r['category_name']) ?>" data-title="<?= e($r['title']) ?>"
                    data-items="<?= (int)$r['total_qty'] ?>" data-amount="<?= e($r['total_amount']) ?>" data-needed="<?= e($r['needed_by_date']) ?>" data-status="<?= e($r['status']) ?>">
                    <td class="ref"><?= e($r['reference_no']) ?></td>
                    <td><span class="tag tag--purchase"><?= e($r['category_name']) ?></span></td>
                    <td><?= e($r['title']) ?><span class="sub">Submitted <?= e(fmt_date($r['created_at'])) ?></span></td>
                    <td class="num"><?= (int)$r['total_qty'] ?><span class="sub"><?= (int)$r['item_count'] ?> line(s)</span></td>
                    <td class="num"><?= e(money($r['total_amount'], false)) ?></td>
                    <td><?= e(fmt_date($r['needed_by_date'])) ?></td>
                    <td><?= e($r['current_step_name'] ?? ($r['status'] === 'Returned' ? 'Awaiting your correction' : '—')) ?></td>
                    <td><span class="badge <?= e(status_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                    <td>
                        <?php if ($cancellable[$id]): ?>
                            <form method="POST" action="<?= e(url('controller/cancel_request.php')) ?>" data-confirm="Cancel request <?= e($r['reference_no']) ?>? Its history stays in the audit log.">
                                <input type="hidden" name="request_id" value="<?= $id ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="back" value="purchase">
                                <button type="submit" class="btn btn--ghost btn--sm">Cancel</button>
                            </form>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty="pr" hidden><?= $requests ? 'No requests match your search.' : 'You have no purchase requests yet.' ?></div>
    <div class="dt-foot"><span data-count="pr"></span><span>Click a row to view items, approvals and history</span></div>
</div>

<!-- New purchase request drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="prDrawer" hidden></div>
<aside class="mc-drawer" id="prDrawer" role="dialog" aria-modal="true" aria-labelledby="prDrawerTitle" hidden
       data-auto-open="<?= isset($_GET['new']) ? '1' : '' ?>" style="width:min(680px,100vw)">
    <div class="mc-drawer__header">
        <h2 id="prDrawerTitle">New Purchase Request</h2>
        <button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button>
    </div>
    <form id="prForm" class="mc-drawer__body" action="<?= e(url('controller/purchaseRequestController.php')) ?>" enctype="multipart/form-data" novalidate
          data-steps="<?= e(json_encode(array_map(fn($s) => ['name' => $s['step_name'], 'role' => $s['role_name'], 'field' => $s['condition_field'], 'op' => $s['condition_operator'], 'value' => $s['condition_value']], $steps))) ?>">
        <?php require __DIR__ . '/../components/purchase_form_fields.php'; ?>
        <p class="mc-drawer__error" id="prError" role="alert"></p>
    </form>
    <div class="mc-drawer__footer">
        <button class="mc-drawer__submit" type="submit" form="prForm">Submit request</button>
        <button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button>
    </div>
</aside>

<?php require __DIR__ . '/../components/layout_end.php'; ?>
