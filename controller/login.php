<?php
// functions.php starts the session with the secure cookie settings
// __DIR__ makes these paths work no matter where the script is called from
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/user.php';

// Only accept form submissions; anything else goes back to the login page
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['login'])) {
    header("Location: ../views/login.php");
    exit;
}

// Get login details
$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

// Handle login errors
function loginFailed($message, $email) {
    $_SESSION['login_error'] = $message;
    $_SESSION['old_email']   = $email;
    header("Location: ../views/login.php");
    exit;
}

// Validate empty fields
if ($email === '' || $password === '') {
    loginFailed("Please enter your email and password.", $email);
}

try{

$db      = new Database();
$conn    = $db->connect();
$userObj = new User($conn);

$user = $userObj->findByEmail($email);

$loginEmail = mb_substr(strtolower($email), 0, 150);
$loginId    = $user ? (int)$user['user_id'] : null;
if (login_locked($loginId, $loginEmail)) {
    loginFailed('Too many failed attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes, or contact the Administrator.', $email);
}

$valid = false;
if ($user) {
    $stored = $user['password'];

    if (password_get_info($stored)['algo'] !== null) {
        // Stored as a proper hash (password_hash)
        $valid = password_verify($password, $stored);
    } elseif (hash_equals($stored, $password)) {
        // Legacy plain-text password: accept once, then upgrade it to a hash
        $valid = true;
        $userObj->updatePassword($user['user_id'], password_hash($password, PASSWORD_DEFAULT));
    }
}

if (!$valid) {
    record_failed_login($loginId, $loginEmail);
    loginFailed("Invalid email or password.", $email);
}

if ((int)$user['status'] !== 1) {
    loginFailed("Your account is inactive. Contact admin.", $email);
}

 // Get user role ID
    $roleId = (int)$user['role_id'];

    // Allow only registered system roles
    if (!in_array($roleId, [1, 2, 3, 4, 5], true)) {
        loginFailed("Invalid user role. Contact admin.", $email);
    }


    // New session id + fresh session data (stops session fixation, starts the idle timer)
    start_user_session(['user_id' => $user['user_id'], 'email' => $user['email'], 'role_id' => $roleId]);

    log_auth_event((int)$user['user_id'], 'LOGIN', 'Signed in');


    // Redirect according to user role (Employee, HR Officer, Head of Operations, Finance Officer, Administrator)
    header("Location: " . home_url($roleId));
    exit;

} catch (PDOException $e) {

    // Log database error without exposing technical details
    error_log("Login database error: " . $e->getMessage());

    loginFailed(
        "Something went wrong. Please try again later.",
        $email
    );
}
