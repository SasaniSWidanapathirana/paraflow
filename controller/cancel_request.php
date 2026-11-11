<?php
declare(strict_types=1);

/**
 * Withdraw (cancel) one of your own requests. Replaces the old delete_claim.php:
 * submitted requests keep their approval and audit records, so they are
 * marked Cancelled rather than deleted.
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/RequestModel.php';
require_once __DIR__ . '/../models/Workflow.php';

$user = require_login();

$back = match ($_POST['back'] ?? '') {
    'purchase' => 'views/employee/purchase_request.php',
    'detail'   => 'views/common/request.php?id=' . (int)($_POST['request_id'] ?? 0),
    default    => 'views/employee/medicalBillClaim.php',
};
$sep = str_contains($back, '?') ? '&' : '?';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid($_POST['csrf_token'] ?? null)) {
    redirect($back . $sep . 'msg=expired');
}

$id = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$requests = new RequestModel(db());
$request = $id ? $requests->find($id) : null;

if (!$request || !$requests->canCancel($user, $request)) {
    redirect($back . $sep . 'msg=not_cancellable');
}

try {
    (new Workflow(db()))->cancel($request, $user['user_id']);
    redirect($back . $sep . 'msg=cancelled');
} catch (Throwable $e) {
    error_log('Cancel request error: ' . $e->getMessage());
    redirect($back . $sep . 'msg=not_cancellable');
}
