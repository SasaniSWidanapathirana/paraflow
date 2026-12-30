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

try {
    $rm->markRequestNotificationsRead($user['user_id'], (int)$id);
} catch (Throwable $e) {
    error_log('Notifications not marked read: ' . $e->getMessage());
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

$budget = null; // yearly budget panel (purchase requests, reviewers only)

// Eligibility / rule checks shown to reviewers (and the owner)
$checks = [];
if ($isMedical) {
    $rule = $rm->activeBenefitRule() ?? ['annual_limit' => 0, 'max_claim_age_days' => 0];
    $year = (int)date('Y', strtotime($medical['treatment_date']));
    $subtype = $medical['claim_subtype'] ?? 'OPD';
    $annualLimit = subtype_annual_limit($rule, $subtype);
    $usage = $rm->benefitUsage((int)$request['submitted_by'], $year, $subtype);
    $others = $usage['approved'] + $usage['pending'] - (in_array($request['status'], ['In Review', 'Returned'], true) ? (float)$medical['claim_amount'] : 0);
    $remaining = $annualLimit - $others;
    $approvable = $rm->approvableBenefit((int)$request['submitted_by'], $medical); // approved claims only: what reviewers may still approve
    // Per sub type limits for the correction form; the claim being corrected does not count against itself
    $subLimits = [];
    foreach ($rm->benefitSummary((int)$request['submitted_by'], $year, $rule) as $subKey => $s) {
        $subLimits[$subKey] = ['label' => medical_subtype_label($subKey), 'annual' => $s['limit'], 'remaining' => $subKey === $subtype ? max(0, $remaining) : $s['remaining']];
    }
    $ageDays = (int)floor((strtotime(substr($request['created_at'], 0, 10)) - strtotime($medical['treatment_date'])) / 86400);
    $hasReceipt = (bool)array_filter($files, fn($f) => $f['attachment_type'] === 'Medical Receipt');
    $similar = $isOwner ? [] : $rm->similarClaims((int)$id, (int)$request['submitted_by'], $medical['treatment_date'], $medical['claim_amount']);
    $checks = [
        [$hasReceipt ? 'ok' : 'bad', $hasReceipt ? 'Bill / receipt attached' : 'No receipt attached'],
        [(float)$medical['claim_amount'] <= $approvable ? 'ok' : 'warn', medical_subtype_label($subtype) . ' yearly benefit left after approved claims: ' . money($approvable) . ' of ' . money($annualLimit)],
        [$ageDays <= (int)$rule['max_claim_age_days'] ? 'ok' : 'bad', "Submitted {$ageDays} day(s) after treatment (limit {$rule['max_claim_age_days']} days)"],
    ];
} else {
    $financeStep = array_filter($route, fn($s) => (int)$s['approver_role_id'] === ROLE_FINANCE);
    $checks[] = ['ok', $financeStep ? 'Finance approval required after Head of Operations' : 'No Finance step on this request — Head of Operations decision is final'];
    // Budget is for reviewers only; employees do not see it
    $budget = !$isOwner && $request['status'] === 'In Review' ? $workflow->categoryBudget($request) : null;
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
        $currentFiles = array_filter($files, fn($f) => $f['document_group'] === 'quotation');
        $prItems = array_map(fn($it) => ['description' => $it['item_description'], 'quantity' => (int)$it['quantity'], 'unit_price' => $it['estimated_unit_price']], $items);
        $prSteps = array_map(fn($s) => ['name' => $s['step_name'], 'role' => $s['role_name'], 'field' => $s['condition_field'], 'op' => $s['condition_operator'], 'value' => $s['condition_value']], $workflow->steps((int)$request['workflow_id']));
        $extraJs[] = 'purchaseRequests.js';
    }
}

$pageTitle = $request['reference_no'];
$currentPage = $isOwner ? ($isMedical ? 'medical' : 'purchase') : ($user['role_id'] === ROLE_ADMIN ? 'requests' : 'queue');
$breadcrumb = [$isOwner ? 'My Requests' : ($user['role_id'] === ROLE_ADMIN ? 'All Requests' : 'Approval Queue'), $request['reference_no']];
require __DIR__ . '/../components/layout_start.php';
?>
<link rel="stylesheet" href="/paraflow/public/css/requestDetail.css?v=<?= filemtime(__DIR__ . '/../../public/css/requestDetail.css') ?>">
<?php
// small line icons used on this page
$ic = fn(string $d) => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
$I = [
    'doc'      => $ic('<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h4"/>'),
    'docplus'  => $ic('<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M12 11v6M9 14h6"/>'),
    'user'     => $ic('<circle cx="12" cy="8" r="3.5"/><path d="M5 20c0-3.5 3.2-5.5 7-5.5s7 2 7 5.5"/>'),
    'calendar' => $ic('<rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>'),
    'tag'      => $ic('<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.2"/>'),
    'check'    => $ic('<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>'),
    'clip'     => $ic('<path d="m20 11-8.5 8.5a5 5 0 0 1-7-7L13 4a3.5 3.5 0 0 1 5 5l-8.5 8.5a2 2 0 0 1-3-3L14 7"/>'),
    'layers'   => $ic('<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>'),
    'pulse'    => $ic('<path d="M3 12h4l3-8 4 16 3-8h4"/>'),
    'info'     => $ic('<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'),
    'ext'      => $ic('<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>'),
    'shield'   => $ic('<path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6z"/><path d="m9 12 2 2 4-4"/>'),
    'gavel'    => $ic('<path d="m14 5 5 5M9 10l5-5M4 20l8-8M11 13l-3-3"/><path d="M13 21h8"/>'),
];
?>

<?php if ($request['status'] === 'Returned' && $lastReturn): ?>
    <div class="notice notice--warn"><b>Returned for correction by <?= e($lastReturn['acted_by_name'] ?? $lastReturn['role_name']) ?>:</b> "<?= e($lastReturn['comment']) ?>"</div>
<?php elseif ($request['final_reason']): ?>
    <div class="notice notice--<?= $request['status'] === 'Approved' ? 'ok' : 'err' ?>"><b>Decision reason:</b> <?= e($request['final_reason']) ?></div>
<?php endif; ?>

<?php if (!empty($similar) && $request['status'] === 'In Review'): ?>
    <div class="notice notice--warn"><b>Possible duplicate:</b> <?= e(implode(', ', $similar)) ?> <?= count($similar) === 1 ? 'has' : 'have' ?> the same employee, treatment date and amount. Compare the receipts before you decide.</div>
<?php endif; ?>

<section class="rq-hero">
    <div class="rq-hero__main">
        <div class="rq-ref">
            <span class="rq-ref__id"><?= e($request['reference_no']) ?></span>
            <span class="tag <?= $isMedical ? 'tag--medical' : 'tag--purchase' ?>"><?= e($isMedical ? 'Medical Bill Claim' : 'Purchase · ' . $purchase['category_name']) ?></span>
        </div>
        <h1><?= e($request['title']) ?></h1>
        <div class="rq-by">
            <b><?= e($request['submitter_name']) ?></b>
            <span>· <?= e($request['department_name']) ?></span>
            <span>· Submitted <?= e(fmt_datetime($request['created_at'])) ?><?= (int)$request['submission_cycle'] > 1 ? ' · Cycle ' . (int)$request['submission_cycle'] : '' ?></span>
            <span class="badge <?= e(status_class($request['status'])) ?>"><?= e($request['status']) ?></span>
        </div>
    </div>
    <div class="rq-hero__amount">
        <span class="rq-hero__icon"><?= $I['docplus'] ?></span>
        <div>
            <span><?= $isMedical ? 'Claimed amount' : 'Estimated total' ?></span>
            <strong><?= e(money($request['total_amount'])) ?></strong>
            <?php if ($isMedical && $medical['eligible_amount'] !== null): ?><em>Eligible <?= e(money($medical['eligible_amount'])) ?></em><?php endif; ?>
        </div>
    </div>
</section>

<section class="rq-card">
    <div class="rq-progress">
        <?php if ($request['current_step_name']): ?><p class="rq-progress__now">Now with <b><?= e($request['current_approver_role']) ?></b></p><?php endif; ?>
        <?php require __DIR__ . '/../components/stepper.php'; ?>
    </div>

    <?php if ($budget): $afterApproval = round($budget['remaining'] - (float)$request['total_amount'], 2); ?>
        <div class="rq-budget <?= $afterApproval < 0 ? 'rq-budget--over' : 'rq-budget--ok' ?>">
            <div class="rq-budget__head">
                <h2><?= e($budget['category']) ?> budget <?= (int)$budget['year'] ?></h2>
                <strong><?= $afterApproval < 0 ? 'Over budget by ' . e(money(-$afterApproval)) : 'Within budget' ?></strong>
            </div>
            <dl>
                <div><dt>Yearly budget</dt><dd><?= e(money($budget['limit'])) ?></dd></div>
                <div><dt>Already approved</dt><dd><?= e(money($budget['approved'])) ?></dd></div>
                <div><dt>Remaining</dt><dd><?= e(money($budget['remaining'])) ?></dd></div>
                <div><dt>This request</dt><dd><?= e(money($request['total_amount'])) ?></dd></div>
            </dl>
            <p><?= $afterApproval < 0
                ? ($user['role_id'] === ROLE_HEAD ? 'For information: this request is over the remaining budget. Finance makes the final budget check.' : 'This request cannot get final approval. Return it so the amount can be lowered, or reject it.')
                : 'If approved, ' . e(money($afterApproval)) . ' will be left for this year.' ?></p>
        </div>
    <?php endif; ?>

    <div class="rq-cols">
        <div class="rq-left">
            <h2 class="rq-sec"><?= $I['doc'] ?>Request Details</h2>
            <ul class="rq-rows">
                <?php if ($isMedical): ?>
                    <li><span class="rq-ic"><?= $I['user'] ?></span><span class="rq-k">Claim type</span><span class="rq-v"><?= e(medical_subtype_label($subtype)) ?></span></li>
                    <li><span class="rq-ic"><?= $I['calendar'] ?></span><span class="rq-k">Treatment date</span><span class="rq-v"><?= e(fmt_date($medical['treatment_date'])) ?></span></li>
                    <?php if ($medical['eligible_amount'] !== null): ?><li><span class="rq-ic"><?= $I['check'] ?></span><span class="rq-k">Eligible amount</span><span class="rq-v"><?= e(money($medical['eligible_amount'])) ?></span></li><?php endif; ?>
                    <li><span class="rq-ic"><?= $I['doc'] ?></span><span class="rq-k">Description</span><span class="rq-v rq-text"><?= e($medical['description']) ?></span></li>
                <?php else: ?>
                    <li><span class="rq-ic"><?= $I['tag'] ?></span><span class="rq-k">Category</span><span class="rq-v"><?= e($purchase['category_name']) ?></span></li>
                    <li><span class="rq-ic"><?= $I['calendar'] ?></span><span class="rq-k">Needed by</span><span class="rq-v"><?= e(fmt_date($purchase['needed_by_date'])) ?></span></li>
                    <li><span class="rq-ic"><?= $I['doc'] ?></span><span class="rq-k">Justification</span><span class="rq-v rq-text"><?= e($purchase['business_justification']) ?></span></li>
                <?php endif; ?>
            </ul>

            <?php if (!$isMedical): ?>
                <h2 class="rq-sec"><?= $I['layers'] ?>Items</h2>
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

            <h2 class="rq-sec"><?= $I['clip'] ?>Attachments</h2>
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
                            <a class="rq-open" href="<?= e(url('controller/attachment.php?id=' . (int)$f['attachment_id'])) ?>" target="_blank" rel="noopener"><?= $I['ext'] ?>Open</a>
                        <?php else: ?>
                            <span class="lock">🔒 HR &amp; Finance only</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($approvals): ?>
                <h2 class="rq-sec"><?= $I['layers'] ?>Reviews</h2>
                <ul class="rq-reviews">
                    <?php foreach ($approvals as $a): ?>
                        <li>
                            <div>
                                <b><?= e($a['step_name']) ?></b>
                                <small><?= e($a['role_name']) ?><?= $a['acted_by_name'] ? ' · ' . e($a['acted_by_name']) : '' ?><?= $a['acted_at'] ? ' · ' . e(fmt_datetime($a['acted_at'])) : '' ?></small>
                                <?php if ($a['comment']): ?><p>"<?= e($a['comment']) ?>"</p><?php endif; ?>
                            </div>
                            <span class="badge <?= e(strtolower($a['status']) === 'skipped' ? 'skipped' : status_class($a['status'])) ?>"><?= e($a['status']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <aside class="rq-right">
            <?php if ($pending): ?>
                <div class="rq-note" id="decision">
                    <?= $I['info'] ?>
                    <span>This request is waiting for your decision at <b><?= e($pending['step_name']) ?></b>.</span>
                </div>
                <form class="rq-decision" method="POST" action="<?= e(url('controller/decision.php')) ?>">
                    <input type="hidden" name="request_id" value="<?= (int)$request['request_id'] ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <?php if ($isMedical): ?>
                    <div class="field">
                        <label for="eligible">Eligible amount (LKR)</label>
                        <input class="input" id="eligible" name="eligible_amount" type="number" min="0" step="0.01"
                               value="<?= e(number_format((float)min($medical['eligible_amount'] ?? $medical['claim_amount'], $medical['claim_amount'], $approvable), 2, '.', '')) ?>">
                        <?php if ($approvable < (float)$medical['claim_amount']): ?>
                            <div class="notice notice--warn"><?= $approvable > 0
                                ? 'Only ' . e(money($approvable)) . ' of the ' . e(medical_subtype_label($subtype)) . ' yearly benefit is left, so you cannot approve more than that.'
                                : 'This employee has no ' . e(medical_subtype_label($subtype)) . ' benefit left this year, so this claim cannot be approved.' ?></div>
                        <?php endif; ?>
                        <p class="hint"><?= $medical['eligible_amount'] !== null ? 'Set by the previous reviewer. Change it only if you disagree.' : 'Pre-filled from the configured limits. Adjust if only part is eligible.' ?></p>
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
            <?php endif; ?>

            <?php if ($canCorrect): ?>
                <div class="rq-note"><?= $I['info'] ?><span>A reviewer asked for changes. Edit the details, upload a corrected file and send it back. Your previous version stays on record.</span></div>
                <button type="button" class="rq-btn rq-btn--primary" data-drawer-open="<?= $isMedical ? 'claimDrawer' : 'prDrawer' ?>">Correct &amp; resubmit</button>
            <?php endif; ?>

            <?php if ($canCancel): ?>
                <div class="rq-note"><?= $I['info'] ?><span>You can withdraw this request until the final decision is made.</span></div>
                <form method="POST" action="<?= e(url('controller/cancel_request.php')) ?>" data-confirm="Cancel <?= e($request['reference_no']) ?>? Its history stays in the audit log.">
                    <input type="hidden" name="request_id" value="<?= (int)$id ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="back" value="detail">
                    <button type="submit" class="rq-btn rq-btn--outline">Cancel request</button>
                </form>
            <?php endif; ?>

            <?php if (!$isOwner || $user['role_id'] !== ROLE_EMPLOYEE): ?>
                <h2 class="rq-sec rq-sec--side"><?= $I['shield'] ?><?= $isMedical ? 'Eligibility checks' : 'Rule checks' ?></h2>
                <ul class="checks">
                    <?php foreach ($checks as [$state, $text]): ?>
                        <li><span class="<?= e($state) ?>"><?= $state === 'ok' ? '✓' : ($state === 'warn' ? '!' : '✕') ?></span><span><?= e($text) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <h2 class="rq-sec rq-sec--side"><?= $I['pulse'] ?>Activity</h2>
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
        </aside>
    </div>
</section>

<?php if ($canCorrect): $drawerId = $isMedical ? 'claimDrawer' : 'prDrawer'; ?>
<!-- Correct & Resubmit drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="<?= $drawerId ?>" hidden></div>
<aside class="mc-drawer" id="<?= $drawerId ?>" role="dialog" aria-modal="true" aria-labelledby="correctTitle" hidden <?= $isMedical ? '' : 'style="width:min(680px,100vw)"' ?>>
    <div class="mc-drawer__header">
        <h2 id="correctTitle">Correct <?= e($request['reference_no']) ?></h2>
        <button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button>
    </div>
    <?php if ($isMedical): ?>
    <form id="claimForm" class="mc-drawer__body" action="<?= e(url('controller/resubmit_request.php')) ?>" enctype="multipart/form-data" novalidate
          data-has-receipt="<?= $currentFiles ? '1' : '' ?>" data-limits="<?= e(json_encode($subLimits)) ?>">
        <?php if ($lastReturn): ?><div class="notice notice--warn"><b>Reviewer feedback:</b> <?= e($lastReturn['comment']) ?></div><?php endif; ?>
        <?php require __DIR__ . '/../components/medical_form_fields.php'; ?>
    <?php else: ?>
    <form id="prForm" class="mc-drawer__body" action="<?= e(url('controller/resubmit_request.php')) ?>" enctype="multipart/form-data" novalidate
          data-steps="<?= e(json_encode($prSteps)) ?>" data-items="<?= e(json_encode($prItems)) ?>" data-has-quote="<?= $currentFiles ? '1' : '' ?>">
        <?php if ($lastReturn): ?><div class="notice notice--warn"><b>Reviewer feedback:</b> <?= e($lastReturn['comment']) ?></div><?php endif; ?>
        <?php require __DIR__ . '/../components/purchase_form_fields.php'; ?>
    <?php endif; ?>
        <input type="hidden" name="request_id" value="<?= (int)$request['request_id'] ?>">
        <div class="mc-drawer__field">
            <label for="resubmitNote">What did you change?</label>
            <textarea class="mc-drawer__textarea" id="resubmitNote" name="resubmit_note" maxlength="1000" required placeholder="Shown to the reviewer and kept in the audit trail"></textarea>
        </div>
        <p class="mc-drawer__error" id="<?= $isMedical ? 'claimError' : 'prError' ?>" role="alert"></p>
    </form>
    <div class="mc-drawer__footer">
        <button class="mc-drawer__submit" type="submit" form="<?= $isMedical ? 'claimForm' : 'prForm' ?>">Resubmit </button>
        <button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button>
    </div>
</aside>
<?php endif; ?>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
