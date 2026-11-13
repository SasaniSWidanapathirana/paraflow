<?php
declare(strict_types=1);

/**
 * Employee corrects a Returned medical claim or purchase request and sends it
 * back through approval as a new cycle (multipart form from the request page).
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/RequestModel.php';
require_once __DIR__ . '/../models/medicalBillClaim.php';
require_once __DIR__ . '/../models/purchaseRequestModels.php';

$user = current_user();
if (!$user) {
    json_out(['success' => false, 'message' => 'Please sign in again.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
if (!csrf_valid($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_out(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
}

try {
    $id = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $requests = new RequestModel(db());
    $request = $id ? $requests->find($id) : null;
    if (!$request || (int)$request['submitted_by'] !== $user['user_id'] || $request['status'] !== 'Returned') {
        throw new ValidationError('This request is not waiting for your correction.');
    }
    $note = trim((string)($_POST['resubmit_note'] ?? ''));
    if ($note === '' || mb_strlen($note) > 1000) {
        throw new ValidationError('Describe what you changed (up to 1000 characters).');
    }

    if ((int)$request['request_type_id'] === TYPE_MEDICAL) {
        $data = [
            'claim_subtype'  => trim((string)($_POST['claim_subtype'] ?? '')),
            'title'          => trim((string)($_POST['title'] ?? '')),
            'treatment_date' => trim((string)($_POST['treatment_date'] ?? '')),
            'amount'         => trim((string)($_POST['amount'] ?? '')),
            'description'    => trim((string)($_POST['description'] ?? '')),
        ];
        $model = new MedicalBillClaim(db());
        // The 'submit within N days' rule applies only if the treatment date was changed
        $unchangedDate = $data['treatment_date'] === ($requests->medicalDetails((int)$id)['treatment_date'] ?? null);
        $rule = $requests->activeBenefitRule();
        $model->validate($data, $rule, !$unchangedDate);
        // This claim is already counted as pending in its current type and year: don't count it twice
        $stored = $requests->medicalDetails((int)$id);
        $sameBucket = ($stored['claim_subtype'] ?? null) === $data['claim_subtype']
            && substr((string)($stored['treatment_date'] ?? ''), 0, 4) === substr($data['treatment_date'], 0, 4);
        $model->checkBenefit($user['user_id'], $data, $rule, $sameBucket ? (float)$stored['claim_amount'] : 0.0);
        $receipt = inspect_upload($_FILES['receipt'] ?? null);
        $cycle = $model->resubmit($user['user_id'], $request, $data, $receipt, $note);
    } else {
        $data = [
            'category_id'   => (int)($_POST['category_id'] ?? 0),
            'title'         => trim((string)($_POST['title'] ?? '')),
            'justification' => trim((string)($_POST['justification'] ?? '')),
            'needed_by'     => trim((string)($_POST['needed_by'] ?? '')),
        ];
        $rawItems = is_array($_POST['items'] ?? null) ? array_values($_POST['items']) : [];
        $model = new PurchaseRequest(db());
        $quotation = inspect_upload($_FILES['quotation'] ?? null);
        $hasQuote = $quotation !== null || (bool)array_filter($requests->attachments((int)$id), fn($f) => $f['document_group'] === 'quotation');
        $clean = $model->validate($data, $rawItems, $model->category($data['category_id']), $hasQuote);
        $cycle = $model->resubmit($user['user_id'], $request, $data, $clean['items'], $clean['total'], $quotation, $note);
    }

    json_out(['success' => true, 'message' => $request['reference_no'] . ' resubmitted (cycle ' . $cycle . '). The reviewer has been notified.', 'request_id' => (int)$id, 'cycle' => $cycle]);
} catch (ValidationError $e) {
    json_out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Resubmit error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Could not resubmit. Please try again later.'], 500);
}
