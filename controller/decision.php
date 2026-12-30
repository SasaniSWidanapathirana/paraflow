<?php
declare(strict_types=1);

/**
 * Reviewer decision on a request: approve, return for correction, or reject.
 * Posted from the request details page.
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/RequestModel.php';
require_once __DIR__ . '/../models/Workflow.php';

$user = require_login([ROLE_HR, ROLE_HEAD, ROLE_FINANCE]);

$id = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$back = 'views/common/request.php?id=' . (int)$id;

$fail = static fn(string $msg) => redirect($back . '&msg=' . $msg . '#decision');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid($_POST['csrf_token'] ?? null)) {
    redirect($back . '&msg=expired');
}

$decision = (string)($_POST['decision'] ?? '');
$comment = trim((string)($_POST['comment'] ?? ''));
if (!in_array($decision, ['approve', 'return', 'reject'], true)) {
    $fail('decision_invalid');
}
if ($comment === '' || mb_strlen($comment) > 1000) {
    $fail('comment_required');
}

$requests = new RequestModel(db());
$request = $id ? $requests->find($id) : null;
$approval = $request ? $requests->pendingApprovalFor($user, $request) : null;
if (!$request || !$approval) {
    redirect($back . '&msg=not_decidable');
}

$eligible = null;
$isMedical = (int)$request['request_type_id'] === TYPE_MEDICAL;
if ($decision === 'approve' && $isMedical) {
    $eligible = filter_var($_POST['eligible_amount'] ?? '', FILTER_VALIDATE_FLOAT);
    $claimed = (float)($requests->medicalDetails((int)$id)['claim_amount'] ?? 0);
    if ($eligible === false || $eligible < 0.01 || $eligible > $claimed) {
        $fail('eligible_invalid');
    }
}

try {
    (new Workflow(db()))->decide($request, $approval, $user['user_id'], $decision, $comment, $eligible);
    redirect($back . '&msg=decided_' . $decision);
} catch (ValidationError $e) {
    $fail($isMedical ? 'over_benefit' : 'over_budget'); // nothing was saved: the request is still waiting for this reviewer
} catch (Throwable $e) {
    error_log('Decision error: ' . $e->getMessage());
    redirect($back . '&msg=not_decidable');
}
