<?php
declare(strict_types=1);

/**
 * Head of Operations: edit a purchase category (name, yearly limit, availability).
 * POST category_id, category_name, annual_limit (optional), is_active.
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

    if (!$id || !$am->categoryExists($id)) fail('Category not found.', 404);
    if ($name === '' || mb_strlen($name) > 80) fail('Enter a category name of up to 80 characters.');
    if ($am->categoryNameTaken($name, $id)) fail('That category name is already used.');
    $limit = null;
    if ($rawLimit !== '') {
        if (!is_numeric($rawLimit) || (float)$rawLimit < 0 || (float)$rawLimit > 9999999999.99) fail('Annual limit must be a number of 0 or more.');
        $limit = round((float)$rawLimit, 2);
    }

    $quote = null;
    if ($rawQuote !== '') {
        if (!is_numeric($rawQuote) || (float)$rawQuote < 0 || (float)$rawQuote > 9999999999.99) fail('Quotation amount must be a number of 0 or more.');
        $quote = round((float)$rawQuote, 2);
    }

    $am->saveCategory($id, $name, $limit, $active, $quote);
    json_out(['success' => true, 'message' => 'Category saved.']);
} catch (Throwable $e) {
    error_log('Category controller error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Unable to save the category: ' . $e->getMessage()], 500);
}
