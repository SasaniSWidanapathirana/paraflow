<?php
declare(strict_types=1);

/**
 * Head of Operations: add or edit an approval step of a workflow.
 * POST workflow_id, step_id (empty when adding), step_name, step_order, approver_role_id,
 * condition_field ('' or total_amount), condition_operator, condition_value, is_active.
 * New routing applies to new submissions only. Requests already in review keep their route.
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/AdminModel.php';
require_once __DIR__ . '/../models/Workflow.php';

$user = current_user();
if (!$user) {
    json_out(['success' => false, 'message' => 'Please sign in first.'], 401);
}
if ($user['role_id'] !== ROLE_HEAD) {
    json_out(['success' => false, 'message' => 'Only the Head of Operations can change workflows.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
if (!csrf_valid($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_out(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
}

$fail = static fn(string $message, int $code = 422) => json_out(['success' => false, 'message' => $message], $code);

try {
    $am = new AdminModel(db());
    $workflowId = (int)($_POST['workflow_id'] ?? 0);
    $stepId = (int)($_POST['step_id'] ?? 0) ?: null;
    $name = trim((string)($_POST['step_name'] ?? ''));
    $order = filter_var($_POST['step_order'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
    $roleId = (int)($_POST['approver_role_id'] ?? 0);
    $condition = (string)($_POST['condition_field'] ?? '');
    $operator = (string)($_POST['condition_operator'] ?? '>');
    $rawValue = trim((string)($_POST['condition_value'] ?? ''));
    $active = isset($_POST['is_active']);

    if (!$workflowId || !$am->workflowExists($workflowId)) $fail('This workflow was changed. Reload the page and try again.', 404);
    $existing = null;
    if ($stepId !== null) {
        $existing = $am->findStep($stepId);
        if (!$existing || (int)$existing['workflow_id'] !== $workflowId) $fail('Step not found.', 404);
    }
    if ($name === '' || mb_strlen($name) > 100) $fail('Enter a step name of up to 100 characters.');
    if ($order === false || $order === null) $fail('Order must be a whole number from 1 to 20.');
    if ($am->stepOrderTaken($workflowId, $order, (int)$stepId)) $fail("Another step in this workflow already uses order $order.");
    // Only reviewer roles can decide requests (see controller/decision.php)
    if (!in_array($roleId, [ROLE_HR, ROLE_HEAD, ROLE_FINANCE], true)) $fail('Choose HR Officer, Head of Operations or Finance Officer as the approver.');

    $value = null;
    if ($condition === '') {
        $condition = null;
        $operator = null;
    } elseif ($condition === 'total_amount') {
        if (!in_array($operator, ['>', '>=', '<', '<=', '='], true)) $fail('Choose a valid comparison.');
        if ($rawValue === '' || !is_numeric($rawValue) || (float)$rawValue < 0) $fail('Enter the amount for the condition.');
        $value = round((float)$rawValue, 2);
    } else {
        $fail('Unknown condition.');
    }

    if (!$active && $am->otherActiveSteps($workflowId, (int)$stepId) === 0) $fail('A workflow needs at least one active step.');

    // Finance controls the money: every workflow keeps one Finance step that always applies
    $isFinance = $active && $roleId === ROLE_FINANCE && $condition === null;
    if (!$isFinance && !$am->hasOtherFinanceStep($workflowId, (int)$stepId)) {
        $fail('Every request must go to Finance. Keep one active Finance Officer step that always applies.');
    }

    // Open requests must keep their route: if there are any, change a new version of the workflow instead
    db()->beginTransaction();
    if ($am->openRequests($workflowId) > 0) {
        [$workflowId, $stepMap] = $am->newWorkflowVersion($workflowId);
        $stepId = $stepId !== null ? $stepMap[$stepId] : null;
    }
    $savedId = $am->saveStep($stepId, $workflowId, [
        'step_name' => $name, 'step_order' => $order, 'approver_role_id' => $roleId,
        'condition_field' => $condition, 'condition_operator' => $operator, 'condition_value' => $value,
        'is_active' => $active ? 1 : 0,
    ]);
    db()->commit();

    $what = sprintf('%s step "%s" (order %d, approver %s%s%s)', $existing ? 'Edited' : 'Added', $name, $order,
        ROLE_NAMES[$roleId], $condition ? ", only if amount $operator " . number_format((float)$value, 2) : '', $active ? '' : ', disabled');
    try {
        (new Workflow(db()))->audit(null, $user['user_id'], 'WORKFLOW_UPDATED', null, null, $what);
    } catch (Throwable $e) {
        error_log('Workflow audit not recorded: ' . $e->getMessage());
    }

    json_out(['success' => true, 'message' => $existing ? 'Step saved.' : 'Step added.', 'step_id' => $savedId]);
} catch (Throwable $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    error_log('Workflow step controller error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Unable to save the step.'], 500);
}
