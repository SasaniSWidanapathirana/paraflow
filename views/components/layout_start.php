<?php
/**
 * Opens every signed-in page. Set before including:
 *   $user, $pageTitle, $currentPage, $breadcrumb, optional $extraCss (array of paths under public/css)
 */
require_once __DIR__ . '/../../models/RequestModel.php';

$unreadCount = (new RequestModel(db()))->unreadCount($user['user_id']);
$extraCss = $extraCss ?? [];

$flashMessages = [
    'cancelled'       => ['ok',  'Request cancelled. Its history is kept in the audit log.'],
    'not_cancellable' => ['err', 'This request can no longer be cancelled.'],
    'expired'         => ['err', 'Your session expired. Please try again.'],
    'decided_approve' => ['ok',  'Approved. The request has moved on and the employee has been notified where needed.'],
    'decided_return'  => ['ok',  'Returned to the employee for correction. They have been notified.'],
    'decided_reject'  => ['ok',  'Request rejected. The employee has been notified.'],
    'comment_required'=> ['err', 'Please enter a comment (up to 1000 characters) before deciding.'],
    'eligible_invalid'=> ['err', 'The eligible amount must be more than 0 and not above the claimed amount. If nothing is eligible, reject the claim.'],
    'decision_invalid'=> ['err', 'Choose Approve, Return or Reject.'],
    'over_benefit'    => ['err', 'Not approved: the eligible amount is above the yearly benefit this employee has left. Lower it, or reject the claim.'],
    'over_budget'     => ['err', 'Not approved: there is not enough yearly budget left in this category. Return the request so the amount can be lowered, or reject it.'],
    'not_decidable'   => ['err', 'This request is not waiting for your decision any more.'],
];
$flash = $flashMessages[$_GET['msg'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($pageTitle ?? 'ParaFlow') ?> · ParaFlow</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('public/css/employeedashboard.css')) ?>">
<link rel="stylesheet" href="<?= e(url('public/css/medicalClaim.css')) ?>">
<link rel="stylesheet" href="<?= e(url('public/css/medicalClaimDrawer.css')) ?>">
<link rel="stylesheet" href="<?= e(url('public/css/app.css')) ?>">
<?php foreach ($extraCss as $css): ?>
<link rel="stylesheet" href="<?= e(url('public/css/' . $css)) ?>">
<?php endforeach; ?>
</head>
<body>
<div class="app">
<?php require __DIR__ . '/sidebar.php'; ?>
<main class="main">
<?php require __DIR__ . '/header.php'; ?>
<div class="page">
<?php if ($flash): ?>
    <div class="notice notice--<?= e($flash[0]) ?>" role="status"><?= e($flash[1]) ?></div>
<?php endif; ?>
