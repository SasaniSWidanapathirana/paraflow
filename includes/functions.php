<?php
/**
 * Shared functions for every ParaFlow page and controller:
 * session, database, roles, access checks and small view helpers.
 */
declare(strict_types=1);

/** Sign out automatically after this many seconds without any activity. */
const SESSION_IDLE_LIMIT = 30 * 60;

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');   // refuse session ids the server did not create
    ini_set('session.use_only_cookies', '1');  // never accept a session id from the URL
    ini_set('session.cache_limiter', 'nocache');
    session_name('PARAFLOWSESSID');
    session_set_cookie_params([
        'lifetime' => 0,                       // cookie ends when the browser closes
        'path'     => '/paraflow/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,                    // JavaScript cannot read it
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/db.php';

const BASE_URL = '/paraflow';

const ROLE_EMPLOYEE = 1;
const ROLE_HR       = 2;
const ROLE_HEAD     = 3;
const ROLE_FINANCE  = 4;
const ROLE_ADMIN    = 5;

const ROLE_NAMES = [
    ROLE_EMPLOYEE => 'Employee',
    ROLE_HR       => 'HR Officer',
    ROLE_HEAD     => 'Head of Operations',
    ROLE_FINANCE  => 'Finance Officer',
    ROLE_ADMIN    => 'Administrator',
];

const TYPE_MEDICAL  = 1;
const TYPE_PURCHASE = 2;

/** Sub types of a medical claim: stored value => label shown to users. */
const MEDICAL_SUBTYPES = ['OPD' => 'OPD', 'Hospital' => 'Hospital charges'];

function medical_subtype_label(?string $subtype): string
{
    return MEDICAL_SUBTYPES[$subtype ?? ''] ?? '—';
}

/** Yearly limit for one medical sub type from a benefit rule (falls back to the single annual limit). */
function subtype_annual_limit(?array $rule, string $subtype): float
{
    if (!$rule) {
        return 0.0;
    }
    $column = $subtype === 'OPD' ? 'opd_annual_limit' : 'hospital_annual_limit';
    return (float)($rule[$column] ?? $rule['annual_limit'] ?? 0);
}

/** One shared PDO connection per request. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = (new Database())->connect();
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }
    return $pdo;
}

/**
 * Record a sign-in or sign-out in the audit log (not tied to any request).
 * Never throws: a logging problem must not stop someone from logging in or out.
 */
function log_auth_event(int $userId, string $action, string $details): void
{
    try {
        db()->prepare(
            'INSERT INTO audit_log (request_id, user_id, action, old_status, new_status, details, ip_address)
             VALUES (NULL, ?, ?, NULL, NULL, ?, ?)'
        )->execute([$userId, $action, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {
        error_log('Audit ' . $action . ' not recorded: ' . $e->getMessage());
    }
}

/** Wrong passwords allowed for one email before sign-in is paused, and for how long. */
const LOGIN_MAX_FAILURES = 5;
const LOGIN_LOCK_MINUTES = 15;

/** Record a failed sign-in. Unknown emails are recorded too, so the reply never shows which accounts exist. */
function record_failed_login(?int $userId, string $email): void
{
    try {
        db()->prepare(
            "INSERT INTO audit_log (request_id, user_id, action, old_status, new_status, details, ip_address)
             VALUES (NULL, ?, 'LOGIN_FAILED', NULL, NULL, ?, ?)"
        )->execute([$userId, 'Failed sign-in for ' . $email, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {
        error_log('Audit LOGIN_FAILED not recorded: ' . $e->getMessage());
    }
}

/** True after too many wrong passwords in a row for this email. A successful sign-in or a password reset starts the count again. */
function login_locked(?int $userId, string $email): bool
{
    $st = db()->prepare(
        "SELECT COUNT(*) FROM audit_log
         WHERE action = 'LOGIN_FAILED' AND details = ? AND created_at > NOW() - INTERVAL " . LOGIN_LOCK_MINUTES . " MINUTE
           AND audit_id > (SELECT COALESCE(MAX(ok.audit_id), 0) FROM audit_log ok
                           WHERE (ok.action = 'LOGIN' AND ok.user_id = ?) OR (ok.action = 'LOGIN_UNLOCKED' AND ok.details = ?))"
    );
    $st->execute(['Failed sign-in for ' . $email, $userId, 'Sign-in unlocked for ' . $email]);
    return (int)$st->fetchColumn() >= LOGIN_MAX_FAILURES;
}

/** Changes whenever the password changes; kept in the session so a password change ends older sessions. */
function password_mark(string $passwordHash): string
{
    return hash('sha256', $passwordHash);
}

/** After changing your own password: keep this session signed in while every other one ends. */
function refresh_password_mark(int $userId): void
{
    $st = db()->prepare('SELECT password_hash FROM users WHERE user_id = ?');
    $st->execute([$userId]);
    $_SESSION['password_mark'] = password_mark((string)$st->fetchColumn());
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function e(mixed $value): string
{
    // The role was renamed: show "Head of Operations" even where the database still says "Department Head".
    $text = str_ireplace(['Department Head', 'Dept Head'], 'Head of Operations', (string)($value ?? ''));
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, '/') ? $path : url($path)));
    exit;
}

/** Dashboard for each role. */
function home_url(int $roleId): string
{
    return match ($roleId) {
        ROLE_HR      => url('views/hr/dashboard.php'),
        ROLE_HEAD    => url('views/head_of_operations/dashboard.php'),
        ROLE_FINANCE => url('views/finance/dashboard.php'),
        ROLE_ADMIN   => url('views/admin/dashboard.php'),
        default      => url('views/employee/dashboard.php'),
    };
}

/** Start a fresh signed-in session (called after the password is checked). */
function start_user_session(array $account): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'user_id'       => (int)$account['user_id'],
        'email'         => $account['email'],
        'role_id'       => (int)$account['role_id'],
        'signed_in_at'  => time(),
        'last_activity' => time(),
        'user_agent'    => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ];
    refresh_password_mark((int)$account['user_id']);
}

/**
 * Remove everything about the current session: data, cookie and server file.
 * $loginMessage is shown on the login page afterwards (e.g. "session expired").
 */
function end_user_session(?string $loginMessage = null): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'domain' => $p['domain'],
                                       'secure' => $p['secure'], 'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?: 'Lax']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    if ($loginMessage !== null) {
        // New, empty session just to carry the message to the login page
        session_start();
        session_regenerate_id(true);
        $_SESSION['login_error'] = $loginMessage;
    }
}

/** Pages for signed-in users must never be kept by the browser (Back button after logout). */
function no_cache_headers(): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Pragma: no-cache');
        header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');
    }
}

/** The signed-in user (with role and department names), or null. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = (int)($_SESSION['user_id'] ?? 0);
    if ($id < 1) {
        return $user = null;
    }
    // Idle too long, or the session cookie is being used from a different browser
    $idle = time() - (int)($_SESSION['last_activity'] ?? 0);
    $agent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    if ($idle > SESSION_IDLE_LIMIT) {
        log_auth_event($id, 'SESSION_EXPIRED', 'Signed out automatically after ' . intdiv(SESSION_IDLE_LIMIT, 60) . ' minutes without activity');
        end_user_session('Your session expired after ' . intdiv(SESSION_IDLE_LIMIT, 60) . ' minutes without activity. Please sign in again.');
        return $user = null;
    }
    if (isset($_SESSION['user_agent']) && !hash_equals($_SESSION['user_agent'], $agent)) {
        end_user_session('Please sign in again.');
        return $user = null;
    }
    $_SESSION['last_activity'] = time();
    $st = db()->prepare(
        'SELECT u.user_id, u.employee_code, u.full_name, u.first_name, u.last_name, u.email,
                u.role_id, r.role_name, u.department_id, d.department_name, u.position, u.photo, u.is_active, u.password_hash
         FROM users u
         JOIN roles r ON r.role_id = u.role_id
         JOIN departments d ON d.department_id = u.department_id
         WHERE u.user_id = ? LIMIT 1'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row || (int)$row['is_active'] !== 1) {
        // Account deleted or deactivated by the Administrator while signed in
        end_user_session($row ? 'Your account is inactive. Contact the Administrator.' : null);
        return $user = null;
    }
    // Password changed or reset since this session signed in
    $mark = password_mark((string)$row['password_hash']);
    unset($row['password_hash']);
    if (!hash_equals($_SESSION['password_mark'] ?? $mark, $mark)) {
        end_user_session('Your password was changed. Please sign in again.');
        return $user = null;
    }
    $_SESSION['password_mark'] = $mark;
    // Role changed by the Administrator: keep the session in step with the database
    $_SESSION['role_id'] = (int)$row['role_id'];
    $row['role_id'] = (int)$row['role_id'];
    $row['department_id'] = (int)$row['department_id'];
    return $user = $row;
}

/**
 * Pages call this first. Sends guests to login and users without
 * one of the allowed roles back to their own dashboard.
 */
function require_login(array $roles = []): array
{
    no_cache_headers();
    $user = current_user();
    if (!$user) {
        if (!empty($_SESSION['user_id'])) {
            end_user_session();
        }
        redirect('views/login.php');
    }
    if ($roles && !in_array($user['role_id'], $roles, true)) {
        redirect(home_url($user['role_id']));
    }
    return $user;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_valid(mixed $token): bool
{
    $expected = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
}

function json_out(array $body, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- formatting ---------- */

function money(mixed $amount, bool $prefix = true): string
{
    return ($prefix ? 'LKR ' : '') . number_format((float)$amount, 2);
}

function fmt_date(?string $value, string $format = 'd M Y'): string
{
    return $value ? date($format, strtotime($value)) : '—';
}

function fmt_datetime(?string $value): string
{
    return $value ? date('d M Y, h:i A', strtotime($value)) : '—';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last  = count($parts) > 1 ? mb_substr((string)end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last) ?: 'U';
}

/** CSS class used by status badges. */
function status_class(?string $status): string
{
    return match (strtolower(trim((string)$status))) {
        'approved'               => 'approved',
        'rejected'               => 'rejected',
        'returned'               => 'returned',
        'in review', 'pending'   => 'pending',
        default                  => 'neutral',
    };
}

function type_label(int $typeId): string
{
    return $typeId === TYPE_MEDICAL ? 'Medical Claim' : 'Purchase Request';
}

function avatar_html(array $user, string $class = 'avatar'): string
{
    if (!empty($user['photo'])) {
        return '<img class="' . e($class) . ' avatar-img" src="' . e(url('public/uploads/avatars/' . basename($user['photo']))) . '" alt="">';
    }
    return '<span class="' . e($class) . '">' . e(initials($user['full_name'] ?? '')) . '</span>';
}
