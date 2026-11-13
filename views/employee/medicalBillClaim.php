<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';

// Every staff member can claim medical benefits; the Administrator only manages the system
$user = require_login([ROLE_EMPLOYEE, ROLE_HR, ROLE_HEAD, ROLE_FINANCE]);
$rm = new RequestModel(db());

$claims = $rm->medicalListForUser($user['user_id']);
$rule   = $rm->activeBenefitRule();
$summary = $rm->benefitSummary($user['user_id'], (int)date('Y'), $rule);
$subLimits = [];
foreach ($summary as $subKey => $s) {
    $subLimits[$subKey] = ['label' => medical_subtype_label($subKey), 'annual' => $s['limit'], 'remaining' => $s['remaining']];
}
$maxAge = (int)($rule['max_claim_age_days'] ?? 60);

$statuses = ['In Review', 'Returned', 'Approved', 'Rejected', 'Cancelled'];
$statusCount = array_count_values(array_column($claims, 'status'));
$cancellable = [];
foreach ($claims as $c) {
    $full = $rm->find((int)$c['request_id']);
    $cancellable[(int)$c['request_id']] = $full && $rm->canCancel($user, $full);
}

$pageTitle = 'Medical Bill Claims';
$currentPage = 'medical';
$breadcrumb = ['My Requests', 'Medical Bill Claims'];
$extraJs = ['medicalClaim.js'];
require __DIR__ . '/../components/layout_start.php';
?>
<link rel="stylesheet" href="/paraflow/public/css/medicalClaim.css">
<div class="page-head">
    <div>
        <h1>Medical Bill Claims</h1>
        <p>Submit treatment bills for reimbursement. Receipts are visible only to you, HR and Finance.</p>
    </div>
    
</div>
<style>
.bal-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:16px}
.bal-card{background:#f4f4fb;border:1px solid #e3e5f5;border-radius:16px;padding:16px 20px;display:flex;flex-direction:column;gap:8px}
.bal-top{display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:12px;font-weight:600;color:#202052}
.bal-top small{font-weight:500;color:#62677b;font-size:11px}
.bal-amt{font-size:22px;font-weight:700;color:#13135e;line-height:1.1}
.bal-amt span{font-size:12px;font-weight:600;color:#62677b;margin-right:4px}
.bal-bar{height:8px;border-radius:99px;background:#dfe1f2;overflow:hidden;display:flex}
.bal-bar i{display:block;height:100%}
.bal-bar .ap{background:#13135e}.bal-bar .pe{background:#f26b1d}
.bal-meta{display:flex;flex-wrap:wrap;gap:6px 16px;font-size:11px;color:#62677b}
.bal-meta b{color:#202052;font-weight:600}
.bal-dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:5px}
@media (max-width:700px){.bal-grid{grid-template-columns:1fr}}
</style>
<div class="bal-grid">
    <?php foreach ($summary as $subKey => $b):
        $lim = (float)$b['limit']; $apPct = $lim > 0 ? min(100, $b['approved'] / $lim * 100) : 0; $pePct = $lim > 0 ? min(100 - $apPct, $b['pending'] / $lim * 100) : 0; ?>
        <div class="bal-card">
            <div class="bal-top"><span><?= e(medical_subtype_label($subKey)) ?> · remaining</span><small>Policy year <?= (int)date('Y') ?></small></div>
            <div class="bal-amt"><span>LKR</span><?= e(number_format((float)$b['remaining'], 2)) ?></div>
            <div class="bal-bar" role="img" aria-label="<?= e(medical_subtype_label($subKey)) ?> benefit used"><i class="ap" style="width:<?= round($apPct, 1) ?>%"></i><i class="pe" style="width:<?= round($pePct, 1) ?>%"></i></div>
            <div class="bal-meta">
                <span>Annual limit <b>LKR <?= e(number_format($lim, 0)) ?></b></span>
                <span><i class="bal-dot" style="background:#13135e"></i>Approved <b><?= e(number_format((float)$b['approved'], 0)) ?></b></span>
                <span><i class="bal-dot" style="background:#f26b1d"></i>In review <b><?= e(number_format((float)$b['pending'], 0)) ?></b></span>
            </div>
        </div>
    <?php endforeach; ?>
</div>
    <div class="claim-toolbar">
        <button type="button" class="claim-add" data-drawer-open="claimDrawer" id="addBtn"><span class="claim-add-icon">＋</span><span>Add Medical Claim</span></button>
        <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="claims" placeholder="Search claims..." aria-label="Search claims"></label>
    </div>

<div class="panel">
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by status</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="claims" data-field="status" role="group" aria-label="Filter by status">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($claims) ?></em></button>
                <?php foreach ($statuses as $s): ?>
                    <button type="button" class="chip" data-value="<?= e($s) ?>" aria-pressed="false"><?= e($s) ?><em><?= (int)($statusCount[$s] ?? 0) ?></em></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="claims" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="claims">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
    <div class="dt-wrap">
        <table class="dt" data-table="claims">
            <thead><tr>
                <th data-sort="ref">Request ID</th>
                <th data-sort="title">Title</th>
                <th data-sort="subtype">Claim type</th>
                <th data-sort="treated">Treatment date</th>
                <th data-sort="created">Submitted</th>
                <th data-sort="amount" data-type="num" class="num">Amount (LKR)</th>
                <th>Current stage</th>
                <th data-sort="status">Status</th>
                <th>Action</th>
            </tr></thead>
            <tbody>
            <?php foreach ($claims as $c): $id = (int)$c['request_id']; ?>
                <tr class="row-link" tabindex="0" data-href="<?= e(url('views/common/request.php?id=' . $id)) ?>"
                    data-ref="<?= e($c['reference_no']) ?>" data-title="<?= e($c['title']) ?>" data-subtype="<?= e(medical_subtype_label($c['claim_subtype'] ?? null)) ?>" data-treated="<?= e($c['treatment_date']) ?>"
                    data-created="<?= e($c['created_at']) ?>" data-amount="<?= e($c['total_amount']) ?>" data-status="<?= e($c['status']) ?>">
                    <td class="ref"><?= e($c['reference_no']) ?></td>
                    <td><?= e($c['title']) ?></td>
                    <td><?= e(medical_subtype_label($c['claim_subtype'] ?? null)) ?></td>
                    <td><?= e(fmt_date($c['treatment_date'])) ?></td>
                    <td><?= e(fmt_date($c['created_at'])) ?></td>
                    <td class="num"><?= e(money($c['total_amount'], false)) ?>
                        <?php if ($c['eligible_amount'] !== null && (float)$c['eligible_amount'] !== (float)$c['total_amount']): ?><span class="sub">Eligible <?= e(money($c['eligible_amount'], false)) ?></span><?php endif; ?></td>
                    <td><?= e($c['current_step_name'] ?? ($c['status'] === 'Returned' ? 'Awaiting your correction' : '—')) ?></td>
                    <td><span class="badge <?= e(status_class($c['status'])) ?>"><?= e($c['status']) ?></span></td>
                    <td>
                        <?php if ($cancellable[$id]): ?>
                            <form method="POST" action="<?= e(url('controller/cancel_request.php')) ?>" data-confirm="Cancel claim <?= e($c['reference_no']) ?>? Its history stays in the audit log.">
                                <input type="hidden" name="request_id" value="<?= $id ?>">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="back" value="medical">
                                <button type="submit" class="btn btn--ghost btn--sm">Cancel</button>
                            </form>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty="claims" hidden><?= $claims ? 'No claims match your search.' : 'You have no medical claims yet.' ?></div>
    <div class="dt-foot"><span data-count="claims"></span><span>Click a row to view details and progress</span></div>
</div>

<!-- New claim drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="claimDrawer" hidden></div>
<aside class="mc-drawer" id="claimDrawer" role="dialog" aria-modal="true" aria-labelledby="claimDrawerTitle" hidden
       data-auto-open="<?= isset($_GET['new']) ? '1' : '' ?>">
    <div class="mc-drawer__header">
        <h2 id="claimDrawerTitle">New Medical Claim</h2>
        <button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button>
    </div>
    <form id="claimForm" class="mc-drawer__body" action="<?= e(url('controller/medicalBillClaim.php')) ?>" enctype="multipart/form-data" novalidate
          data-limits="<?= e(json_encode($subLimits)) ?>">
        <?php require __DIR__ . '/../components/medical_form_fields.php'; ?>
        <p class="mc-drawer__error" id="claimError" role="alert"></p>
    </form>
    <div class="mc-drawer__footer">
        <button class="mc-drawer__submit" type="submit" form="claimForm">Submit claim</button>
        <button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button>
    </div>
</aside>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
