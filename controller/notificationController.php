<?php
declare(strict_types=1);

/**
 * Mark the signed-in user's notifications as read.
 * POST op=all, or op=one with notification_id.
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../models/RequestModel.php';

$user = current_user();
if (!$user) {
    json_out(['success' => false, 'message' => 'Please sign in first.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['success' => false, 'message' => 'Method not allowed.'], 405);
}
if (!csrf_valid($_POST['csrf_token'] ?? null)) {
    json_out(['success' => false, 'message' => 'Your session expired. Reload the page and try again.'], 403);
}

try {
    $rm = new RequestModel(db());
    $op = (string)($_POST['op'] ?? '');
    if ($op === 'all') {
        $n = $rm->markNotificationsRead($user['user_id']);
        json_out(['success' => true, 'message' => $n === 1 ? '1 notification marked as read.' : "$n notifications marked as read."]);
    }
    if ($op === 'one') {
        $id = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) json_out(['success' => false, 'message' => 'Notification not found.'], 404);
        $rm->markNotificationsRead($user['user_id'], $id);
        json_out(['success' => true, 'message' => 'Marked as read.']);
    }
    json_out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('Notification controller error: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Unable to update notifications.'], 500);
}
