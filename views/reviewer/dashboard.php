<?php
declare(strict_types=1);
/**
 * Dashboard for HR Officer, Head of Operations and Finance Officer.
 * Opened through views/hr, views/department_head and views/finance.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';

$user = require_login([ROLE_HR, ROLE_HEAD, ROLE_FINANCE]);
$rm = new RequestModel(db());

$queue     = $rm->queueFor($user);
$decisions = $rm->decisionsBy($user['user_id'], 200);
$thisMonth = array_filter($decisions, fn($d) => substr($d['acted_at'], 0, 7) === date('Y-m'));
$byDecision = array_count_values(array_column($thisMonth, 'status'));
$oldest = $queue ? max(array_map(fn($q) => (int)$q['waiting_days'], $queue)) : 0;
$queueValue = array_sum(array_column($queue, 'total_amount'));
$byType = array_count_values(array_column($queue, 'type_name'));
$byStep = array_count_values(array_column($queue, 'step_name'));
$notes = $rm->notifications($user['user_id'], 5);

$intro = match ($user['role_id']) {
    ROLE_HR      => 'Check medical claims for completeness, eligibility and benefit limits, then forward them to Finance or return them for correction.',
    ROLE_HEAD    => 'Review the purpose and necessity of purchase requests from the ' . $user['department_name'] . ' department.',
    ROLE_FINANCE => 'Review medical reimbursement amounts and purchase requests that are above the configured finance threshold.',
};

$pageTitle = 'Dashboard';
$currentPage = 'dashboard';
$breadcrumb = ['Dashboard', $user['role_name']];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Welcome back, <?= e($user['first_name'] ?: $user['full_name']) ?>!</h1>
        <p><?= e($intro) ?></p>
    </div>
    <div class="actions">
        <a class="btn btn--primary" href="<?= e(url('views/reviewer/queue.php')) ?>">Open approval queue (<?= count($queue) ?>)</a>
    </div>
</div>

<div class="kpis">
    <a class="kpi kpi--blue" href="<?= e(url('views/reviewer/queue.php')) ?>"><div class="kpi-icon">⧗</div><div><strong><?= count($queue) ?></strong><span>Waiting for your decision</span></div></a>
    <div class="kpi kpi--orange"><div class="kpi-icon">⏱</div><div><strong><?= (int)$oldest ?> day(s)</strong><span>Oldest item waiting</span></div></div>
    <div class="kpi"><div class="kpi-icon">LKR</div><div><strong><?= e(number_format($queueValue, 0)) ?></strong><span>Value in your queue</span></div></div>
    <div class="kpi kpi--green"><div class="kpi-icon">✓</div><div><strong><?= count($thisMonth) ?></strong><span>Decisions in <?= date('F') ?></span></div></div>
</div>

<div class="cols-main">
    <div class="panel">
        <div class="panel-head">Approval Queue<a href="<?= e(url('views/reviewer/queue.php')) ?>">View all →</a></div>
        <div class="dt-wrap">
            <table class="dt">
                <thead><tr><th>Request</th><th>Type</th><th>Submitted by</th><th class="num">Amount (LKR)</th><th>Step</th><th>Waiting</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($queue, 0, 8) as $q): ?>
                    <tr class="row-link" tabindex="0" data-href="<?= e(url('views/common/request.php?id=' . (int)$q['request_id'])) ?>">
                        <td class="ref"><?= e($q['reference_no']) ?><span class="sub" style="font-weight:400"><?= e($q['title']) ?></span></td>
                        <td><span class="tag <?= (int)$q['request_type_id'] === TYPE_MEDICAL ? 'tag--medical' : 'tag--purchase' ?>"><?= e($q['type_name']) ?></span></td>
                        <td><?= e($q['submitted_by']) ?></td>
                        <td class="num"><?= e(money($q['total_amount'], false)) ?></td>
                        <td><?= e($q['step_name']) ?></td>
                        <td><span class="pill <?= (int)$q['waiting_days'] >= 3 ? 'pill--orange' : 'pill--grey' ?>"><?= (int)$q['waiting_days'] ?> day(s)</span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$queue): ?><tr><td colspan="6" class="empty">Nothing is waiting for you. 🎉</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="stack">
        <div class="panel">
            <div class="panel-head">Queue Breakdown</div>
            <div class="panel-body bars">
                <?php $max = max([1, ...array_values($byStep), ...array_values($byType)]); ?>
                <?php foreach ($byType + $byStep as $label => $n): ?>
                    <div class="bar-row"><span><?= e($label) ?></span><div class="bar-track"><div class="bar-fill" style="width:<?= round($n / $max * 100) ?>%"></div></div><b><?= (int)$n ?></b></div>
                <?php endforeach; ?>
                <?php if (!$queue): ?><p class="muted">Your queue is empty.</p><?php endif; ?>
            </div>
        </div>
        <div class="panel">
            <div class="panel-head">My Decisions · <?= date('F Y') ?></div>
            <div class="panel-body bars">
                <?php $maxD = max(1, ...array_values($byDecision ?: [0])); ?>
                <?php foreach (['Approved' => 'var(--green)', 'Returned' => 'var(--orange)', 'Rejected' => 'var(--red)'] as $label => $color): ?>
                    <div class="bar-row"><span><?= e($label) ?></span><div class="bar-track"><div class="bar-fill" style="width:<?= round(($byDecision[$label] ?? 0) / $maxD * 100) ?>%;background:<?= $color ?>"></div></div><b><?= (int)($byDecision[$label] ?? 0) ?></b></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="cols">
    <div class="panel">
        <div class="panel-head">Recent Decisions<a href="<?= e(url('views/reviewer/history.php')) ?>">View all →</a></div>
        <div class="dt-wrap">
            <table class="dt">
                <thead><tr><th>Request</th><th>Decision</th><th>Comment</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($decisions, 0, 5) as $d): ?>
                    <tr class="row-link" tabindex="0" data-href="<?= e(url('views/common/request.php?id=' . (int)$d['request_id'])) ?>">
                        <td class="ref"><?= e($d['reference_no']) ?></td>
                        <td><span class="badge <?= e(status_class($d['status'])) ?>"><?= e($d['status']) ?></span></td>
                        <td><?= e($d['comment'] ?? '—') ?></td>
                        <td class="nowrap"><?= e(fmt_date($d['acted_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$decisions): ?><tr><td colspan="4" class="empty">You have not recorded any decisions yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-head">Notifications</div>
        <?php require __DIR__ . '/../components/notification_list.php'; ?>
    </div>
</div>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
