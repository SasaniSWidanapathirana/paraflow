<?php
declare(strict_types=1);

/**
 * Submit a purchase request (multipart form: items[] rows + optional quotation).
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/purchaseRequestModels.php';

$user = current_user();
if (!$user) {
    json_out(['success' => false, 'message' => 'Please sign in again.'], 401);
}
if ($user['role_id'] === ROLE_HEAD) {
    json_out(['success' => false, 'message' => 'The Head of Operations reviews purchase requests and cannot submit them.'], 403);
}
if ($user['role_id'] === ROLE_ADMIN) {
    json_out(['success' => false, 'message' => 'The Administrator manages the system and cannot submit purchase requests.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
if (!csrf_valid($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_out(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
}

$data = [
    'category_id'   => (int)($_POST['category_id'] ?? 0),
    'title'         => trim((string)($_POST['title'] ?? '')),
    'justification' => trim((string)($_POST['justification'] ?? '')),
    'needed_by'     => trim((string)($_POST['needed_by'] ?? '')),
];
$rawItems = is_array($_POST['items'] ?? null) ? array_values($_POST['items']) : [];

try {
    $model     = new PurchaseRequest(db());
    $quotation = inspect_upload($_FILES['quotation'] ?? null);
    $clean     = $model->validate($data, $rawItems, $model->category($data['category_id']), $quotation !== null);
    $created   = $model->create($user['user_id'], $data, $clean['items'], $clean['total'], $quotation);
    json_out(['success' => true, 'message' => 'Purchase request ' . $created['reference_no'] . ' submitted for Head of Operations review.'] + $created, 201);
} catch (ValidationError $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Purchase request create error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Could not save the request. Please try again later.'], 500);
}
