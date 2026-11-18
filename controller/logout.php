<?php
// functions.php starts the session with the secure cookie settings
require_once __DIR__ . '/../includes/functions.php';

no_cache_headers();

// Record the sign-out while we still know who it is
if (!empty($_SESSION['user_id'])) {
    log_auth_event((int)$_SESSION['user_id'], 'LOGOUT', 'Signed out');
}

// Clear the session data, delete the cookie and the server-side session file
end_user_session();

// Back to the login page; replace() in app.js keeps this out of the Back history
redirect('views/login.php?logged_out=1');
