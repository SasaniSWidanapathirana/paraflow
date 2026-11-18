<?php
declare(strict_types=1);

/**
 * Forgot password: there is no email in this prototype, so a reset request
 * alerts the Administrator, who sets a temporary password from Users & Roles.
 * The reply is the same whether or not the email exists, so the form cannot
 * be used to find out which addresses have accounts.
 */
require_once __DIR__ . '/../includes/functions.php';

$back = static function (bool $ok, string $message): never {
    $_SESSION['reset_flash'] = ['ok' => $ok, 'message' => $message];
    redirect('views/forgotpassword.php');
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid($_POST['csrf_token'] ?? null)) {
    $back(false, 'Your session expired. Please try again.');
}

$email = strtolower(trim((string)($_POST['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
    $back(false, 'Enter a valid email address.');
}

// At most 3 requests per browser session every 15 minutes
$now = time();
$recent = array_filter($_SESSION['reset_requests'] ?? [], fn($t) => $t > $now - 900);
if (count($recent) >= 3) {
    $back(false, 'Too many reset requests. Please wait 15 minutes and try again.');
}
$recent[] = $now;
$_SESSION['reset_requests'] = array_values($recent);

$done = 'If that email belongs to an active account, the Administrator has been asked to reset its password. Contact them to collect your temporary password.';

try {
    $st = db()->prepare('SELECT user_id, employee_code, full_name FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
    $st->execute([$email]);
    $account = $st->fetch();
    if ($account) {
        $admins = db()->prepare('SELECT user_id FROM users WHERE role_id = ? AND is_active = 1');
        $admins->execute([ROLE_ADMIN]);
        $notify = db()->prepare("INSERT INTO notifications (user_id, request_id, notif_type, message) VALUES (?, NULL, 'Info', ?)");
        $message = sprintf('Password reset requested for %s (%s, %s). Set a temporary password in Users & Roles.',
            $account['full_name'], $account['employee_code'], $email);
        foreach ($admins->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
            $notify->execute([$adminId, $message]);
        }
        log_auth_event((int)$account['user_id'], 'PASSWORD_RESET_REQUESTED', 'Reset requested from the forgot password page');
    }
} catch (Throwable $e) {
    error_log('Forgot password error: ' . $e->getMessage());
}

$back(true, $done);
