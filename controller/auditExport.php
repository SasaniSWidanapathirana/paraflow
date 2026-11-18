<?php
declare(strict_types=1);

/**
 * Download the audit log as CSV. Same scope as the Audit History page:
 * the Administrator gets the whole log, everyone else their own activity.
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/RequestModel.php';

$user = require_login();
$isAdmin = $user['role_id'] === ROLE_ADMIN;
$rows = (new RequestModel(db()))->auditFor($user, 10000);

// Stop spreadsheet apps from running cell text as a formula
$cell = static function (mixed $v): string {
    $v = (string)($v ?? '');
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
};

$name = 'paraflow-audit-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows names correctly
$head = ['Date & time', 'Request', 'Action', 'Old status', 'New status', 'User', 'Role', 'Details'];
if ($isAdmin) $head[] = 'IP address';
fputcsv($out, $head);
foreach ($rows as $r) {
    $line = [
        date('Y-m-d H:i:s', strtotime((string)$r['created_at'])),
        $r['reference_no'] ?? '',
        $r['action'],
        $r['old_status'] ?? '',
        $r['new_status'] ?? '',
        $r['full_name'] ?? 'System',
        str_ireplace('Department Head', 'Head of Operations', (string)($r['role_name'] ?? '')),
        $r['details'] ?? '',
    ];
    if ($isAdmin) $line[] = $r['ip_address'] ?? '';
    fputcsv($out, array_map($cell, $line));
}
fclose($out);

log_auth_event($user['user_id'], 'AUDIT_EXPORTED', sprintf('Exported %d audit entries to CSV', count($rows)));
