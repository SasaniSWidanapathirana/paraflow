<?php
declare(strict_types=1);

/**
 * Submit a medical bill claim (multipart form with receipt).
 * Lists and details are rendered by the views from RequestModel.
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/medicalBillClaim.php';
require_once __DIR__ . '/../models/RequestModel.php';

$user = current_user();
if (!$user) {
    json_out(['success' => false, 'message' => 'Please sign in first.'], 401);
}
if ($user['role_id'] === ROLE_ADMIN) {
    json_out(['success' => false, 'message' => 'The Administrator manages the system and cannot submit claims.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
if (!csrf_valid($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_out(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
}

$data = [
    'claim_subtype'  => trim((string)($_POST['claim_subtype'] ?? '')),
    'title'          => trim((string)($_POST['title'] ?? '')),
    'treatment_date' => trim((string)($_POST['treatment_date'] ?? '')),
    'amount'         => trim((string)($_POST['amount'] ?? '')),
    'description'    => trim((string)($_POST['description'] ?? '')),
];

try {
    $model = new MedicalBillClaim(db());
    $rule = (new RequestModel(db()))->activeBenefitRule();
    $model->validate($data, $rule);

    $receipt = inspect_upload($_FILES['receipt'] ?? null);
    if (!$receipt) {
        throw new ValidationError('Please attach the bill or receipt.');
    }

    $created = $model->create($user['user_id'], $data, $receipt, $rule);
    json_out(['success' => true, 'message' => 'Medical claim ' . $created['reference_no'] . ' submitted for HR verification.'] + $created, 201);
} catch (ValidationError $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Medical claim error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Unable to submit the claim. Please try again later.'], 500);
}
