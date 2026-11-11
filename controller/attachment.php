<?php
declare(strict_types=1);

/**
 * Stream an attachment after checking access. Medical receipts are sensitive:
 * only the claimant, HR and Finance can open them.
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/RequestModel.php';
require_once __DIR__ . '/../includes/uploads.php';

$user = require_login();
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$st = db()->prepare('SELECT * FROM attachments WHERE attachment_id = ?');
$st->execute([$id ?: 0]);
$attachment = $st->fetch();

$requests = new RequestModel(db());
$request = $attachment ? $requests->find((int)$attachment['request_id']) : null;

if (!$request || !$requests->canView($user, $request) || !RequestModel::canOpenAttachment($user, $request, $attachment)) {
    http_response_code(403);
    exit('You do not have permission to open this file.');
}

$path = UPLOAD_DIR . basename($attachment['stored_name']);
if (!is_file($path)) {
    http_response_code(404);
    exit('The file is not available. It may be demonstration data without an uploaded file.');
}

header('Content-Type: ' . $attachment['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . str_replace('"', '', $attachment['original_name']) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
