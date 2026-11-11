<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';
require_once __DIR__ . '/../../models/Workflow.php';

$user = require_login();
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
<div class="req-head">
    <div>
        <span class="ref"><?= e($request['reference_no']) ?> · <span class="tag <?= $isMedical ? 'tag--medical' : 'tag--purchase' ?>"><?= e($isMedical ? 'Medical Bill Claim' : 'Purchase · ' . $purchase['category_name']) ?></span></span>
        <h1><?= e($request['title']) ?></h1>
        <div class="meta">
            <span>By <b><?= e($request['submitter_name']) ?></b> (<?= e($request['employee_code']) ?>, <?= e($request['department_name']) ?>)</span>
            <span>Submitted <?= e(fmt_datetime($request['created_at'])) ?></span>
            <span>Submission cycle <?= (int)$request['submission_cycle'] ?></span>
            <span class="badge <?= e(status_class($request['status'])) ?>"><?= e($request['status']) ?></span>
        </div>
    </div>
    <div class="req-amount">
        <strong><?= e(money($request['total_amount'])) ?></strong>
        <span><?= $isMedical ? 'Claimed amount' : 'Estimated total' ?></span>
        <?php if ($isMedical && $medical['eligible_amount'] !== null): ?><span class="pill pill--green" style="margin-top:6px">Eligible <?= e(money($medical['eligible_amount'])) ?></span><?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="panel-head">Approval Progress<?= $request['current_step_name'] ? ' · now with ' . e($request['current_approver_role']) : '' ?></div>
    <div class="panel-body"><?php require __DIR__ . '/../components/stepper.php'; ?></div>
</div>

<?php if ($request['status'] === 'Returned' && $lastReturn): ?>
    <div class="notice notice--warn"><b>Returned for correction by <?= e($lastReturn['acted_by_name'] ?? $lastReturn['role_name']) ?>:</b> "<?= e($lastReturn['comment']) ?>"</div>
<?php elseif ($request['final_reason']): ?>
    <div class="notice notice--<?= $request['status'] === 'Approved' ? 'ok' : 'err' ?>"><b>Decision reason:</b> <?= e($request['final_reason']) ?></div>
<?php endif; ?>

<div class="cols-main">
    <div class="stack">
        <div class="panel">
            <div class="panel-head">Request Details</div>
            <div class="panel-body">
                <dl class="facts">
                    <?php if ($isMedical): ?>
                        <dt>Claim type</dt><dd><?= e(medical_subtype_label($subtype)) ?></dd>
                        <dt>Treatment date</dt><dd><?= e(fmt_date($medical['treatment_date'])) ?></dd>
                        <dt>Claim amount</dt><dd><?= e(money($medical['claim_amount'])) ?></dd>
                        <dt>Eligible amount</dt><dd><?= $medical['eligible_amount'] !== null ? e(money($medical['eligible_amount'])) : '<span class="muted">Set by HR / Finance during review</span>' ?></dd>
                        <dt>Description</dt><dd class="long"><?= e($medical['description']) ?></dd>
                    <?php else: ?>
                        <dt>Category</dt><dd><?= e($purchase['category_name']) ?></dd>
                        <dt>Needed by</dt><dd><?= e(fmt_date($purchase['needed_by_date'])) ?></dd>
                        <dt>Business justification</dt><dd class="long"><?= e($purchase['business_justification']) ?></dd>
                    <?php endif; ?>
                    <dt>Employee</dt><dd><?= e($request['submitter_name']) ?> · <?= e($request['employee_code']) ?></dd>
                    <dt>Department</dt><dd><?= e($request['department_name']) ?></dd>
                    <dt>Last updated</dt><dd><?= e(fmt_datetime($request['updated_at'])) ?></dd>
                    <?php if ($request['completed_at']): ?><dt>Completed</dt><dd><?= e(fmt_datetime($request['completed_at'])) ?></dd><?php endif; ?>
                </dl>
            </div>
        </div>

        <?php if (!$isMedical): ?>
        <div class="panel">
            <div class="panel-head">Items</div>
            <div class="dt-wrap">
                <table class="dt">
                    <thead><tr><th>#</th><th>Description</th><th class="num">Qty</th><th class="num">Unit price (LKR)</th><th class="num">Line total (LKR)</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $i => $it): ?>
                        <tr><td><?= $i + 1 ?></td><td><?= e($it['item_description']) ?></td><td class="num"><?= (int)$it['quantity'] ?></td>
                            <td class="num"><?= e(money($it['estimated_unit_price'], false)) ?></td><td class="num"><?= e(money($it['line_total'], false)) ?></td></tr>
                    <?php endforeach; ?>
                    <tr class="no-filter"><td colspan="4" class="text-right"><b>Estimated total</b></td><td class="num"><b><?= e(money($request['total_amount'], false)) ?></b></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <div class="panel">
            <div class="panel-head">Attachments<span><?= count($files) ?> file(s)</span></div>
            <div class="panel-body">
                <?php if (!$files): ?><p class="muted">No files attached.</p><?php endif; ?>
                <ul class="files">
                    <?php foreach ($files as $f): $open = RequestModel::canOpenAttachment($user, $request, $f); ?>
                        <li>
                            <span class="file-ic"><?= e(strtoupper(pathinfo($f['stored_name'], PATHINFO_EXTENSION) ?: 'FILE')) ?></span>
                            <div class="grow">
                                <b><?= e($f['original_name']) ?></b>
                                <small><?= e($f['attachment_type']) ?> · revision <?= (int)$f['revision_no'] ?> · cycle <?= (int)$f['cycle_no'] ?> · <?= e(number_format($f['file_size'] / 1024, 0)) ?> KB · <?= e($f['uploaded_by_name']) ?>, <?= e(fmt_datetime($f['uploaded_at'])) ?></small>
                            </div>
                            <?php if ($open): ?>
                                <a class="btn btn--outline btn--sm" href="<?= e(url('controller/attachment.php?id=' . (int)$f['attachment_id'])) ?>" target="_blank" rel="noopener">Open</a>
                            <?php else: ?>
                                <span class="lock">🔒 Restricted to HR &amp; Finance</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">Approval Decisions</div>
            <div class="dt-wrap">
                <table class="dt">
                    <thead><tr><th>Cycle</th><th>Step</th><th>Reviewer</th><th>Decision</th><th>Comment</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach ($approvals as $a): ?>
                        <tr>
                            <td><?= (int)$a['cycle_no'] ?></td>
                            <td><?= e($a['step_name']) ?><span class="sub"><?= e($a['role_name']) ?></span></td>
                            <td><?= e($a['acted_by_name'] ?? '—') ?></td>
                            <td><span class="badge <?= e(strtolower($a['status']) === 'skipped' ? 'skipped' : status_class($a['status'])) ?>"><?= e($a['status']) ?></span></td>
                            <td><?= e($a['comment'] ?? '—') ?></td>
                            <td class="nowrap"><?= e(fmt_datetime($a['acted_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$approvals): ?><tr><td colspan="6" class="empty">No approval steps recorded.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="stack">
        <?php if ($pending): ?>
        <div class="panel">
            <div class="panel-head">Your Decision · <?= e($pending['step_name']) ?></div>
            <div class="panel-body">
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
                    <p class="hint">Approve moves the request to the next applicable step. Return sends it back for correction. Reject ends it with your reason. Decisions cannot be edited afterwards.</p>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($canCorrect): ?>
        <div class="panel">
            <div class="panel-head">Correct &amp; Resubmit</div>
            <div class="panel-body stack" style="gap:10px">
                <?php if ($lastReturn): ?>
                    <p style="font-size:12.5px"><b><?= e($lastReturn['acted_by_name'] ?? $lastReturn['role_name']) ?></b> asked for changes:</p>
                    <div class="comment">"<?= e($lastReturn['comment']) ?>"</div>
                <?php endif; ?>
                <p class="hint mt-0">Edit any detail, upload a corrected file and send it back. Your previous version, files and the reviewer's feedback stay on record.</p>
                <button type="button" class="btn btn--primary" data-drawer-open="<?= $isMedical ? 'claimDrawer' : 'prDrawer' ?>">Correct &amp; resubmit</button>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($canCancel): ?>
        <form method="POST" action="<?= e(url('controller/cancel_request.php')) ?>" class="panel panel-body" data-confirm="Cancel <?= e($request['reference_no']) ?>? Its history stays in the audit log.">
            <input type="hidden" name="request_id" value="<?= (int)$id ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="back" value="detail">
            <p class="hint mt-0" style="margin-bottom:10px">You can withdraw this request because no reviewer has decided on it yet.</p>
            <button type="submit" class="btn btn--outline">Cancel request</button>
        </form>
        <?php endif; ?>

        <?php if (!$isOwner || $user['role_id'] !== ROLE_EMPLOYEE): ?>
        <div class="panel">
            <div class="panel-head"><?= $isMedical ? 'Eligibility Checks' : 'Rule Checks' ?></div>
            <div class="panel-body">
                <ul class="checks">
                    <?php foreach ($checks as [$state, $text]): ?>
                        <li><span class="<?= e($state) ?>"><?= $state === 'ok' ? '✓' : ($state === 'warn' ? '!' : '✕') ?></span><span><?= e($text) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php endif; ?>

        <div class="panel">
            <div class="panel-head">Activity Timeline</div>
            <div class="panel-body">
                <ul class="timeline">
                    <?php foreach ($timeline as $t): ?>
                        <li class="t-<?= e($t['new_status'] === 'Cancelled' ? 'cancelled' : strtolower((string)$t['action'])) ?>">
                            <b><?= e(ucwords(strtolower(str_replace('_', ' ', $t['action'])))) ?></b>
                            <?php if ($t['old_status'] || $t['new_status']): ?><span class="muted"> · <?= e($t['old_status'] ?? '—') ?> → <?= e($t['new_status'] ?? '—') ?></span><?php endif; ?>
                            <?php if ($t['details']): ?><p><?= e($t['details']) ?></p><?php endif; ?>
                            <small><?= e($t['full_name'] ?? 'System') ?><?= $t['role_name'] ? ' (' . e($t['role_name']) . ')' : '' ?> · <?= e(fmt_datetime($t['created_at'])) ?></small>
                        </li>
                    <?php endforeach; ?>
                    <?php if (!$timeline): ?><li><p class="muted">No activity recorded.</p></li><?php endif; ?>
                </ul>
            </div>
        </div>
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
