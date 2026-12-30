<?php
declare(strict_types=1);

/**
 * Administrator: add or edit a user, and activate / deactivate accounts.
 * POST action=save (user_id empty = new user) or action=toggle (user_id).
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/AdminModel.php';

$user = current_user();
if (!$user) {
    json_out(['success' => false, 'message' => 'Please sign in first.'], 401);
}
if ($user['role_id'] !== ROLE_ADMIN) {
    json_out(['success' => false, 'message' => 'Only the Administrator can manage users.'], 403);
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
    $action = (string)($_POST['op'] ?? $_POST['action'] ?? '');
    $targetId = (int)($_POST['user_id'] ?? 0) ?: null;

    if ($action === 'toggle') {
        $target = $targetId ? $am->findUser($targetId) : null;
        if (!$target) fail('User not found.', 404);
        if ($targetId === $user['user_id']) fail('You cannot deactivate your own account.');
        $activate = (int)$target['is_active'] !== 1;
        if ($activate && !$am->canAssignRole((int)$target['role_id'], true, $targetId)) {
            fail((int)$target['role_id'] === ROLE_ADMIN
                ? 'Another Administrator is already active. Only one is allowed.'
                : 'Another Head of Operations is already active. Only one is allowed.');
        }
        if (!$activate && ($reason = $am->reviewerStillNeeded($targetId, (int)$target['role_id']))) fail($reason);
        if ($activate && ($ref = $am->ownRequestStuckInRole($targetId, (int)$target['role_id']))) fail("$ref is this user's own request and nobody else could review it. It must be decided or cancelled first.");
        $am->setUserActive($targetId, $activate);
        log_auth_event($user['user_id'], $activate ? 'USER_ACTIVATED' : 'USER_DEACTIVATED', sprintf('%s (%s)', $target['full_name'], $target['employee_code']));
        json_out(['success' => true, 'message' => $activate ? 'User reactivated.' : 'User deactivated.']);
    }

    if ($action !== 'save') fail('Unknown action.');

    $d = [
        'employee_code' => '', // generated on create, never changed on edit
        'full_name'     => trim((string)($_POST['full_name'] ?? '')),
        'email'         => strtolower(trim((string)($_POST['email'] ?? ''))),
        'role_id'       => (int)($_POST['role_id'] ?? 0),
        'department_id' => (int)($_POST['department_id'] ?? 0),
        'position'      => trim((string)($_POST['position'] ?? '')),
        'is_active'     => isset($_POST['is_active']) ? 1 : 0,
        'password'      => (string)($_POST['password'] ?? ''),
    ];

    $existing = $targetId !== null ? $am->findUser($targetId) : null;
    if ($targetId !== null && !$existing) fail('User not found.', 404);
    $d['employee_code'] = $existing ? (string)$existing['employee_code'] : $am->nextEmployeeCode();
    if ($d['full_name'] === '' || mb_strlen($d['full_name']) > 120) fail('Enter the full name (up to 120 characters).');
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['email']) > 150) fail('Enter a valid email address.');
    if (mb_strlen($d['position']) > 100) fail('Position must be 100 characters or fewer.');
    if (!$am->roleExists($d['role_id'])) fail('Choose a valid role.');
    if (!$am->departmentExists($d['department_id'])) fail('Choose a valid department.');
    if (($targetId === null || $d['password'] !== '') && (strlen($d['password']) < 8 || strlen($d['password']) > 72)) {
        fail('The temporary password must be 8 to 72 characters.');
    }
    if ($am->userValueTaken('email', $d['email'], $targetId)) fail('That email address is already used.');
    if (!$am->canAssignRole($d['role_id'], (bool)$d['is_active'], $targetId)) {
        fail($d['role_id'] === ROLE_ADMIN
            ? 'There is already an Administrator. Only one is allowed.'
            : 'There is already a Head of Operations. Only one is allowed.');
    }
    if ($targetId === $user['user_id'] && ($d['role_id'] !== ROLE_ADMIN || !$d['is_active'])) {
        fail('You cannot change your own role or deactivate yourself.');
    }

    if ($existing && (int)$existing['is_active'] === 1 && ((int)$existing['role_id'] !== $d['role_id'] || !$d['is_active'])
        && ($reason = $am->reviewerStillNeeded($targetId, (int)$existing['role_id']))) {
        fail($reason);
    }

    if ($existing && $d['is_active'] && ((int)$existing['role_id'] !== $d['role_id'] || (int)$existing['is_active'] !== 1)
        && ($ref = $am->ownRequestStuckInRole($targetId, $d['role_id']))) {
        fail("$ref is this user's own request and is waiting for that role. It must be decided or cancelled first.");
    }

    $am->saveUser($targetId, $d);

    // Audit: who was added, or exactly what changed
    $label = sprintf('%s (%s)', $d['full_name'], $d['employee_code']);
    if (!$existing) {
        log_auth_event($user['user_id'], 'USER_CREATED', $label . ', role ' . ROLE_NAMES[$d['role_id']]);
    } else {
        $departments = array_column($am->departments(), 'department_name', 'department_id');
        $changes = [];
        foreach (['full_name' => 'name', 'email' => 'email', 'position' => 'position'] as $field => $title) {
            if ((string)$existing[$field] !== $d[$field]) $changes[] = sprintf('%s "%s" to "%s"', $title, $existing[$field], $d[$field]);
        }
        if ((int)$existing['role_id'] !== $d['role_id']) $changes[] = sprintf('role %s to %s', ROLE_NAMES[(int)$existing['role_id']] ?? '?', ROLE_NAMES[$d['role_id']] ?? '?');
        if ((int)$existing['department_id'] !== $d['department_id']) $changes[] = sprintf('department %s to %s', $departments[(int)$existing['department_id']] ?? '?', $departments[$d['department_id']] ?? '?');
        if ((int)$existing['is_active'] !== $d['is_active']) $changes[] = $d['is_active'] ? 'activated' : 'deactivated';
        if ($changes) log_auth_event($user['user_id'], 'USER_UPDATED', $label . ': ' . implode('; ', $changes));
    }
    $passwordReset = $targetId !== null && $d['password'] !== '';
    if ($passwordReset) {
        $am->setPassword($targetId, $d['password']);
        log_auth_event($user['user_id'], 'PASSWORD_RESET', sprintf('Set a temporary password for %s (%s)', $d['full_name'], $d['employee_code']));
        log_auth_event($user['user_id'], 'LOGIN_UNLOCKED', 'Sign-in unlocked for ' . $d['email']);
    }
    json_out(['success' => true, 'message' => $targetId === null ? 'User created.' : ($passwordReset ? 'User updated and temporary password set.' : 'User updated.')], $targetId === null ? 201 : 200);
} catch (Throwable $e) {
    error_log('User controller error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Unable to save the user: ' . $e->getMessage()], 500);
}
