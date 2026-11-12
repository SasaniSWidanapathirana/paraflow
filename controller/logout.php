<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

// Record the sign-out while we still know who it is
if (!empty($_SESSION['user_id'])) {
    log_auth_event((int)$_SESSION['user_id'], 'LOGOUT', 'Signed out');
}

// Clear all session variables
$_SESSION = [];

// Remove session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy session
session_destroy();

// Return to login page
header("Location: /paraflow/views/login.php");
exit;
