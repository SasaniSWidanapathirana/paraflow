<?php
declare(strict_types=1);

/**
 * Head of Operations: add or edit a purchase category (name, yearly limit, quotation rule, availability).
 * POST category_id (empty when adding), category_name, annual_limit (optional), is_active.
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/AdminModel.php';

$user = current_user();
if (!$user) {
    json_out(['success' => false, 'message' => 'Please sign in first.'], 401);
}
if ($user['role_id'] !== ROLE_HEAD) {
    json_out(['success' => false, 'message' => 'Only the Head of Operations can change purchase categories.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
if (!csrf_valid($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_out(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
}

function fail(string $message, int $code = 422): never
{
    json_out(['success' => false, 'message' => $message], $code);
}

try {
    $am = new AdminModel(db());
    $id = (int)($_POST['category_id'] ?? 0);
    $name = trim((string)($_POST['category_name'] ?? ''));
    $rawLimit = trim((string)($_POST['annual_limit'] ?? ''));
    $rawQuote = trim((string)($_POST['quotation_required_above'] ?? ''));
    $active = isset($_POST['is_active']);

    $before = $id ? $am->findCategory($id) : null;
    if ($id && !$before) fail('Category not found.', 404);
    if ($name === '' || mb_strlen($name) > 80) fail('Enter a category name of up to 80 characters.');
    if ($am->categoryNameTaken($name, $id)) fail('That category name is already used.');
    $limit = null;
    if ($rawLimit !== '') {
        if (!is_numeric($rawLimit) || (float)$rawLimit < 0 || (float)$rawLimit > 9999999999.99) fail('Annual limit must be a number of 0 or more.');
        $limit = round((float)$rawLimit, 2);
    }
    // Checked here as well as on the form, because a form can be edited in the browser
    if ($before && (int)$before['budget_locked'] === 1 && $limit !== round((float)$before['annual_limit'], 2)) {
        fail('The ' . date('Y') . ' budget for this category is fixed and cannot be changed. You can set a new one next year.');
    }

    $quote = null;
    if ($rawQuote !== '') {
        if (!is_numeric($rawQuote) || (float)$rawQuote < 0 || (float)$rawQuote > 9999999999.99) fail('Quotation amount must be a number of 0 or more.');
        $quote = round((float)$rawQuote, 2);
    }

    if (!$before) {
        $am->addCategory($name, $limit, $active, $quote);
    } else {
        $am->saveCategory($id, $name, $limit, $active, $quote);
    }

    // Audit: the new values, and the old ones when editing
    $describe = static fn(string $n, ?float $l, ?float $q, bool $a): string => sprintf('%s: yearly limit %s, quotation above %s, %s',
        $n, $l === null ? 'none' : number_format($l, 2), $q === null ? 'none' : number_format($q, 2), $a ? 'available' : 'not available');
    $now = $describe($name, $limit, $quote, $active);
    if (!$before) {
        log_auth_event($user['user_id'], 'CATEGORY_CREATED', $now);
    } else {
        $old = $describe($before['category_name'],
            $before['annual_limit'] === null ? null : (float)$before['annual_limit'],
            $before['quotation_required_above'] === null ? null : (float)$before['quotation_required_above'], (int)$before['is_active'] === 1);
        if ($old !== $now) log_auth_event($user['user_id'], 'CATEGORY_UPDATED', $now . ' (was ' . $old . ')');
    }
    json_out(['success' => true, 'message' => $before ? 'Category saved.' : 'Category added.'], $before ? 200 : 201);
} catch (Throwable $e) {
    error_log('Category controller error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Unable to save the category: ' . $e->getMessage()], 500);
}
