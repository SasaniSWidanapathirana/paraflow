<?php
declare(strict_types=1);

/**
 * Head of Operations: edit a medical benefit rule version.
 * POST rule_id, hospital_annual_limit, opd_annual_limit, max_claim_age_days, effective_from (Y-m-d).
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/AdminModel.php';
require_once __DIR__ . '/../models/Workflow.php';

$user = current_user();
if (!$user) {
    json_out(['success' => false, 'message' => 'Please sign in first.'], 401);
}
if ($user['role_id'] !== ROLE_HEAD) {
    json_out(['success' => false, 'message' => 'Only the Head of Operations can change benefit rules.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
if (!csrf_valid($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_out(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
}

$fail = static fn(string $message, int $code = 422) => json_out(['success' => false, 'message' => $message], $code);
$money = static function (string $field, string $label) use ($fail): float {
    $raw = trim((string)($_POST[$field] ?? ''));
    if ($raw === '' || !is_numeric($raw) || (float)$raw < 0 || (float)$raw > 9999999999.99) $fail("$label must be a number of 0 or more.");
    return round((float)$raw, 2);
};

try {
    $am = new AdminModel(db());
    $ruleId = (int)($_POST['rule_id'] ?? 0);
    $before = $ruleId ? $am->findBenefitRule($ruleId) : null;
    if (!$before) $fail('Benefit rule not found.', 404);

    $hospital = $money('hospital_annual_limit', 'Hospital charges limit');
    $opd = $money('opd_annual_limit', 'OPD limit');
    $age = filter_var($_POST['max_claim_age_days'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
    if ($age === false || $age === null) $fail('Submission window must be 1 to 365 days.');
    $from = (string)($_POST['effective_from'] ?? '');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
    if (!$date || $date->format('Y-m-d') !== $from) $fail('Enter a valid effective-from date.');
    if ($am->ruleDateTaken($from, $ruleId)) $fail('Another rule version already starts on that date.');

    // Limits are fixed once employees have claimed against them this year
    if ((int)$before['limits_locked'] === 1
        && ($hospital !== round(subtype_annual_limit($before, 'Hospital'), 2) || $opd !== round(subtype_annual_limit($before, 'OPD'), 2) || $from !== $before['effective_from'])) {
        $fail('The ' . date('Y') . ' medical limits are fixed and cannot be changed. You can set new ones next year.');
    }

    $am->saveBenefitRule($ruleId, $hospital, $opd, $age, $from);
    try {
        (new Workflow(db()))->audit(null, $user['user_id'], 'BENEFIT_RULE_UPDATED', null, null,
            sprintf('Benefit rule from %s: Hospital %s, OPD %s, submit within %d days', $from, number_format($hospital, 2), number_format($opd, 2), $age));
    } catch (Throwable $e) {
        error_log('Benefit rule audit not recorded: ' . $e->getMessage());
    }
    json_out(['success' => true, 'message' => 'Benefit rule saved.']);
} catch (Throwable $e) {
    error_log('Benefit rule controller error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Unable to save the benefit rule.'], 500);
}
