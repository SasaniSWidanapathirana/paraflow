<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';
require_once __DIR__ . '/../../models/Workflow.php';

$user = require_login();
if ($user['role_id'] === ROLE_ADMIN) {
    redirect('views/admin/requests.php'); // administrators only view the All Requests table
}
$rm = new RequestModel(db());
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$request = $id ? $rm->find($id) : null;

if (!$request || !$rm->canView($user, $request)) {
    http_response_code($request ? 403 : 404);
    $pageTitle = 'Request not available';
    $currentPage = '';
    $breadcrumb = ['Requests', 'Not available'];
    require __DIR__ . '/../components/layout_start.php';
    echo '<div class="panel"><div class="empty">' . ($request ? 'You do not have permission to view this request.' : 'This request does not exist.') .
         '<br><br><a class="btn btn--outline btn--sm" href="' . e(home_url($user['role_id'])) . '">Back to dashboard</a></div></div>';
    require __DIR__ . '/../components/layout_end.php';
    exit;
}

$isMedical  = (int)$request['request_type_id'] === TYPE_MEDICAL;
$isOwner    = (int)$request['submitted_by'] === $user['user_id'];
$medical    = $isMedical ? $rm->medicalDetails($id) : null;
$purchase   = $isMedical ? null : $rm->purchaseDetails($id);
$items      = $isMedical ? [] : $rm->items($id);
$files      = $rm->attachments($id);
$approvals  = $rm->approvals($id);
$timeline   = $rm->timeline($id);
$workflow   = new Workflow(db());
$route      = $workflow->routeFor((int)$request['workflow_id'], (float)$request['total_amount']);
$progress   = Workflow::progress($request, $approvals, $route);
$pending    = $rm->pendingApprovalFor($user, $request);
$canCancel  = $rm->canCancel($user, $request);
$lastReturn = null;
foreach ($approvals as $a) {
    if ($a['status'] === 'Returned') $lastReturn = $a;
}

// Eligibility / rule checks shown to reviewers (and the owner)
$checks = [];
if ($isMedical) {
    $rule = $rm->activeBenefitRule() ?? ['annual_limit' => 0, 'per_claim_limit' => 0, 'max_claim_age_days' => 0];
    $year = (int)date('Y', strtotime($medical['treatment_date']));
    $subtype = $medical['claim_subtype'] ?? 'OPD';
    $annualLimit = subtype_annual_limit($rule, $subtype);
    $usage = $rm->benefitUsage((int)$request['submitted_by'], $year, $subtype);
    $others = $usage['approved'] + $usage['pending'] - (in_array($request['status'], ['In Review', 'Returned'], true) ? (float)$medical['claim_amount'] : 0);
    $remaining = $annualLimit - $others;
    // Per sub type limits for the correction form; the claim being corrected does not count against itself
    $subLimits = [];
    foreach ($rm->benefitSummary((int)$request['submitted_by'], $year, $rule) as $subKey => $s) {
        $subLimits[$subKey] = ['label' => medical_subtype_label($subKey), 'annual' => $s['limit'], 'remaining' => $subKey === $subtype ? max(0, $remaining) : $s['remaining']];
    }
    $ageDays = (int)floor((strtotime(substr($request['created_at'], 0, 10)) - strtotime($medical['treatment_date'])) / 86400);
    $hasReceipt = (bool)array_filter($files, fn($f) => $f['attachment_type'] === 'Medical Receipt');
    $checks = [
        [$hasReceipt ? 'ok' : 'bad', $hasReceipt ? 'Bill / receipt attached' : 'No receipt attached'],
        [(float)$medical['claim_amount'] <= (float)$rule['per_claim_limit'] ? 'ok' : 'warn', 'Per-claim limit ' . money($rule['per_claim_limit']) . ' — claimed ' . money($medical['claim_amount'])],
        [(float)$medical['claim_amount'] <= $remaining ? 'ok' : 'warn', medical_subtype_label($subtype) . ' yearly benefit remaining before this claim: ' . money(max(0, $remaining)) . ' of ' . money($annualLimit)],
        [$ageDays <= (int)$rule['max_claim_age_days'] ? 'ok' : 'bad', "Submitted {$ageDays} day(s) after treatment (limit {$rule['max_claim_age_days']} days)"],
    ];
} else {
    $threshold = $purchase['quotation_required_above'];
    $hasQuote = (bool)array_filter($files, fn($f) => $f['attachment_type'] === 'Quotation');
    $needsQuote = $threshold !== null && (float)$request['total_amount'] > (float)$threshold;
    $checks[] = $needsQuote
        ? [$hasQuote ? 'ok' : 'bad', 'Quotation required above ' . money($threshold) . ($hasQuote ? ' — attached' : ' — missing')]
        : ['ok', 'Quotation ' . ($threshold === null ? 'not required for this category' : 'not required below ' . money($threshold)) . ($hasQuote ? ' (one attached)' : '')];
    $financeStep = array_filter($route, fn($s) => (int)$s['approver_role_id'] === ROLE_FINANCE);
    $checks[] = ['ok', $financeStep ? 'Above the finance threshold — Finance approval required after Head of Operations' : 'Below the finance threshold — Head of Operations decision is final'];
    $checks[] = ['ok', 'Needed by ' . fmt_date($purchase['needed_by_date'])];
}

// Correct & Resubmit drawer (owner of a returned request): pre-fill the shared form fields
$canCorrect = $isOwner && $request['status'] === 'Returned';
$extraJs = [];
if ($canCorrect) {
    $correcting = true;
    if ($isMedical) {
        $mf = ['claim_subtype' => $subtype, 'title' => $request['title'], 'treatment_date' => $medical['treatment_date'], 'amount' => $medical['claim_amount'], 'description' => $medical['description']];
        $currentFiles = array_filter($files, fn($f) => $f['document_group'] === 'receipt');
        $extraJs[] = 'medicalClaim.js';
    } else {
        require_once __DIR__ . '/../../models/purchaseRequestModels.php';
        $categories = (new PurchaseRequest(db()))->activeCategories();
        $pf = ['category_id' => $purchase['category_id'], 'title' => $request['title'], 'needed_by' => $purchase['needed_by_date'], 'justification' => $purchase['business_justification']];
        $prItems = array_map(fn($it) => ['description' => $it['item_description'], 'quantity' => (int)$it['quantity'], 'unit_price' => $it['estimated_unit_price']], $items);
        $prSteps = array_map(fn($s) => ['name' => $s['step_name'], 'role' => $s['role_name'], 'field' => $s['condition_field'], 'op' => $s['condition_operator'], 'value' => $s['condition_value']], $workflow->steps((int)$request['workflow_id']));
        $currentFiles = array_filter($files, fn($f) => $f['document_group'] === 'quotation');
        $extraJs[] = 'purchaseRequests.js';
    }
}

$pageTitle = $request['reference_no'];
$currentPage = $isOwner ? ($isMedical ? 'medical' : 'purchase') : ($user['role_id'] === ROLE_ADMIN ? 'requests' : 'queue');
$breadcrumb = [$isOwner ? 'My Requests' : ($user['role_id'] === ROLE_ADMIN ? 'All Requests' : 'Approval Queue'), $request['reference_no']];
require __DIR__ . '/../components/layout_start.php';
?>
<link rel="stylesheet" href="/paraflow/public/css/requestDetail.css">

<section class="rq-card">
    <div class="rq-top">
        <div class="rq-top__main">
            <span class="rq-ref"><?= e($request['reference_no']) ?> · <span class="tag <?= $isMedical ? 'tag--medical' : 'tag--purchase' ?>"><?= e($isMedical ? 'Medical Bill Claim' : 'Purchase · ' . $purchase['category_name']) ?></span></span>
            <h1><?= e($request['title']) ?></h1>
            <p class="rq-meta">
                <b><?= e($request['submitter_name']) ?></b> · <?= e($request['department_name']) ?> · Submitted <?= e(fmt_datetime($request['created_at'])) ?><?= (int)$request['submission_cycle'] > 1 ? ' · Cycle ' . (int)$request['submission_cycle'] : '' ?>
                <span class="badge <?= e(status_class($request['status'])) ?>"><?= e($request['status']) ?></span>
            </p>
        </div>
        <div class="req-amount">
            <strong><?= e(money($request['total_amount'])) ?></strong>
            <span><?= $isMedical ? 'Claimed amount' : 'Estimated total' ?></span>
            <?php if ($isMedical && $medical['eligible_amount'] !== null): ?><span class="pill pill--green" style="margin-top:6px">Eligible <?= e(money($medical['eligible_amount'])) ?></span><?php endif; ?>
        </div>
    </div>
    <div class="rq-progress">
        <?php if ($request['current_step_name']): ?><p class="rq-progress__note">Now with <b><?= e($request['current_approver_role']) ?></b></p><?php endif; ?>
        <?php require __DIR__ . '/../components/stepper.php'; ?>
    </div>
</section>

<?php if ($request['status'] === 'Returned' && $lastReturn): ?>
    <div class="notice notice--warn"><b>Returned for correction by <?= e($lastReturn['acted_by_name'] ?? $lastReturn['role_name']) ?>:</b> "<?= e($lastReturn['comment']) ?>"</div>
<?php elseif ($request['final_reason']): ?>
    <div class="notice notice--<?= $request['status'] === 'Approved' ? 'ok' : 'err' ?>"><b>Decision reason:</b> <?= e($request['final_reason']) ?></div>
<?php endif; ?>

<div class="cols-main">
    <section class="rq-card">
        <h2 class="rq-h">Details</h2>
        <dl class="facts">
            <?php if ($isMedical): ?>
                <dt>Claim type</dt><dd><?= e(medical_subtype_label($subtype)) ?></dd>
                <dt>Treatment date</dt><dd><?= e(fmt_date($medical['treatment_date'])) ?></dd>
                <dt>Description</dt><dd class="long"><?= e($medical['description']) ?></dd>
            <?php else: ?>
                <dt>Category</dt><dd><?= e($purchase['category_name']) ?></dd>
                <dt>Needed by</dt><dd><?= e(fmt_date($purchase['needed_by_date'])) ?></dd>
                <dt>Justification</dt><dd class="long"><?= e($purchase['business_justification']) ?></dd>
            <?php endif; ?>
        </dl>

        <?php if (!$isMedical): ?>
            <h2 class="rq-h">Items</h2>
            <table class="rq-table">
                <thead><tr><th>#</th><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Total</th></tr></thead>
                <tbody>
                <?php foreach ($items as $i => $it): ?>
                    <tr><td><?= $i + 1 ?></td><td><?= e($it['item_description']) ?></td><td class="num"><?= (int)$it['quantity'] ?></td>
                        <td class="num"><?= e(money($it['estimated_unit_price'], false)) ?></td><td class="num"><?= e(money($it['line_total'], false)) ?></td></tr>
                <?php endforeach; ?>
                <tr class="rq-table__total"><td colspan="4">Estimated total (LKR)</td><td class="num"><?= e(money($request['total_amount'], false)) ?></td></tr>
                </tbody>
            </table>
        <?php endif; ?>

        <h2 class="rq-h">Attachments</h2>
        <?php if (!$files): ?><p class="muted">No files attached.</p><?php endif; ?>
        <ul class="rq-files">
            <?php foreach ($files as $f): $open = RequestModel::canOpenAttachment($user, $request, $f); ?>
                <li>
                    <span class="file-ic"><?= e(strtoupper(pathinfo($f['stored_name'], PATHINFO_EXTENSION) ?: 'FILE')) ?></span>
                    <div class="grow">
                        <b><?= e($f['original_name']) ?></b>
                        <small><?= e($f['attachment_type']) ?> · <?= e(number_format($f['file_size'] / 1024, 0)) ?> KB · <?= e(fmt_date($f['uploaded_at'])) ?></small>
                    </div>
                    <?php if ($open): ?>
                        <a class="btn btn--ghost btn--sm" href="<?= e(url('controller/attachment.php?id=' . (int)$f['attachment_id'])) ?>" target="_blank" rel="noopener">Open</a>
                    <?php else: ?>
                        <span class="lock">🔒 HR &amp; Finance only</span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($approvals): ?>
            <h2 class="rq-h">Reviews</h2>
            <ul class="rq-reviews">
                <?php foreach ($approvals as $a): ?>
                    <li>
                        <div class="rq-reviews__step">
                            <b><?= e($a['step_name']) ?></b>
                            <small><?= e($a['role_name']) ?><?= $a['acted_by_name'] ? ' · ' . e($a['acted_by_name']) : '' ?><?= $a['acted_at'] ? ' · ' . e(fmt_datetime($a['acted_at'])) : '' ?></small>
                            <?php if ($a['comment']): ?><p>"<?= e($a['comment']) ?>"</p><?php endif; ?>
                        </div>
                        <span class="badge <?= e(strtolower($a['status']) === 'skipped' ? 'skipped' : status_class($a['status'])) ?>"><?= e($a['status']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <div class="stack">
        <?php if ($pending): ?>
        <section class="rq-card">
            <h2 class="rq-h">Your decision · <?= e($pending['step_name']) ?></h2>
            <form class="form-grid" data-pending="Recording your decision">
                <?php if ($isMedical): ?>
                <div class="field">
                    <label for="eligible">Eligible amount (LKR)</label>
                    <input class="input" id="eligible" name="eligible_amount" type="number" min="0" step="0.01"
                           value="<?= e(number_format((float)min($medical['claim_amount'], max(0, $remaining)), 2, '.', '')) ?>">
                    <p class="hint">Pre-filled from the configured limits. Adjust if only part of the claim is eligible.</p>
                </div>
                <?php endif; ?>
                <div class="field">
                    <label for="comment">Comment / reason <b>*</b></label>
                    <textarea class="textarea" id="comment" name="comment" maxlength="1000" required placeholder="Recorded in the audit trail and shown to the employee"></textarea>
                </div>
                <div class="decision-actions">
                    <button type="submit" class="btn btn--success" name="decision" value="approve">Approve</button>
                    <button type="submit" class="btn btn--warn" name="decision" value="return">Return</button>
                    <button type="submit" class="btn btn--danger" name="decision" value="reject">Reject</button>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <?php if ($canCorrect): ?>
        <section class="rq-card">
            <h2 class="rq-h">Correct &amp; resubmit</h2>
            <?php if ($lastReturn): ?>
                <p class="rq-note"><b><?= e($lastReturn['acted_by_name'] ?? $lastReturn['role_name']) ?></b> asked for changes:</p>
                <div class="comment">"<?= e($lastReturn['comment']) ?>"</div>
            <?php endif; ?>
            <p class="hint">Edit any detail, upload a corrected file and send it back. Your previous version stays on record.</p>
            <button type="button" class="btn btn--primary" data-drawer-open="<?= $isMedical ? 'claimDrawer' : 'prDrawer' ?>">Correct &amp; resubmit</button>
        </section>
        <?php endif; ?>

        <?php if ($canCancel): ?>
        <form method="POST" action="<?= e(url('controller/cancel_request.php')) ?>" class="rq-card rq-cancel" data-confirm="Cancel <?= e($request['reference_no']) ?>? Its history stays in the audit log.">
            <input type="hidden" name="request_id" value="<?= (int)$id ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="back" value="detail">
            <p class="rq-note">No reviewer has decided yet, so you can withdraw this request.</p>
            <button type="submit" class="btn btn--outline">Cancel request</button>
        </form>
        <?php endif; ?>

        <section class="rq-card">
            <?php if (!$isOwner || $user['role_id'] !== ROLE_EMPLOYEE): ?>
                <h2 class="rq-h"><?= $isMedical ? 'Eligibility' : 'Rule checks' ?></h2>
                <ul class="checks">
                    <?php foreach ($checks as [$state, $text]): ?>
                        <li><span class="<?= e($state) ?>"><?= $state === 'ok' ? '✓' : ($state === 'warn' ? '!' : '✕') ?></span><span><?= e($text) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <h2 class="rq-h">Activity</h2>
            <ul class="timeline">
                <?php foreach ($timeline as $t): ?>
                    <li class="t-<?= e($t['new_status'] === 'Cancelled' ? 'cancelled' : strtolower((string)$t['action'])) ?>">
                        <b><?= e(ucwords(strtolower(str_replace('_', ' ', $t['action'])))) ?></b>
                        <?php if ($t['old_status'] || $t['new_status']): ?><span class="muted"> · <?= e($t['old_status'] ?? '—') ?> → <?= e($t['new_status'] ?? '—') ?></span><?php endif; ?>
                        <?php if ($t['details']): ?><p><?= e($t['details']) ?></p><?php endif; ?>
                        <small><?= e($t['full_name'] ?? 'System') ?> · <?= e(fmt_datetime($t['created_at'])) ?></small>
                    </li>
                <?php endforeach; ?>
                <?php if (!$timeline): ?><li><p class="muted">No activity recorded.</p></li><?php endif; ?>
            </ul>
        </section>
    </div>
</div>

<?php if ($canCorrect): $drawerId = $isMedical ? 'claimDrawer' : 'prDrawer'; ?>
<!-- Correct & Resubmit drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="<?= $drawerId ?>" hidden></div>
<aside class="mc-drawer" id="<?= $drawerId ?>" role="dialog" aria-modal="true" aria-labelledby="correctTitle" hidden <?= $isMedical ? '' : 'style="width:min(680px,100vw)"' ?>>
    <div class="mc-drawer__header">
        <h2 id="correctTitle">Correct <?= e($request['reference_no']) ?></h2>
        <button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button>
    </div>
    <?php if ($isMedical): ?>
    <form id="claimForm" class="mc-drawer__body" data-pending="Resubmitting the corrected claim" novalidate
          data-per-claim="<?= e($rule['per_claim_limit']) ?>" data-limits="<?= e(json_encode($subLimits)) ?>">
        <?php if ($lastReturn): ?><div class="notice notice--warn"><b>Reviewer feedback:</b> <?= e($lastReturn['comment']) ?></div><?php endif; ?>
        <?php require __DIR__ . '/../components/medical_form_fields.php'; ?>
    <?php else: ?>
    <form id="prForm" class="mc-drawer__body" data-pending="Resubmitting the corrected request" novalidate
          data-steps="<?= e(json_encode($prSteps)) ?>" data-items="<?= e(json_encode($prItems)) ?>" data-has-quote="<?= $currentFiles ? '1' : '' ?>">
        <?php if ($lastReturn): ?><div class="notice notice--warn"><b>Reviewer feedback:</b> <?= e($lastReturn['comment']) ?></div><?php endif; ?>
        <?php require __DIR__ . '/../components/purchase_form_fields.php'; ?>
    <?php endif; ?>
        <div class="mc-drawer__field">
            <label for="resubmitNote">What did you change?</label>
            <textarea class="mc-drawer__textarea" id="resubmitNote" name="resubmit_note" maxlength="1000" required placeholder="Shown to the reviewer and kept in the audit trail"></textarea>
        </div>
        <p class="mc-drawer__error" id="<?= $isMedical ? 'claimError' : 'prError' ?>" role="alert"></p>
    </form>
    <div class="mc-drawer__footer">
        <button class="mc-drawer__submit" type="submit" form="<?= $isMedical ? 'claimForm' : 'prForm' ?>">Resubmit (cycle <?= (int)$request['submission_cycle'] + 1 ?>)</button>
        <button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button>
    </div>
</aside>
<?php endif; ?>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
