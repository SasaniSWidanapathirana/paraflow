<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';
require_once __DIR__ . '/../../models/Workflow.php';

$user = require_login([ROLE_EMPLOYEE]);
$rm = new RequestModel(db());
$year = (int)date('Y');

$counts  = $rm->statusCounts($user['user_id']);
$total   = array_sum($counts);
$rule    = $rm->activeBenefitRule();
$benefit = $rm->benefitSummary($user['user_id'], $year, $rule);
$limit   = array_sum(array_column($benefit, 'limit'));
$usage   = ['approved' => array_sum(array_column($benefit, 'approved')), 'pending' => array_sum(array_column($benefit, 'pending'))];
$remaining = array_sum(array_column($benefit, 'remaining'));
$monthly = $rm->monthlyTotals($year, $user['user_id']);
$recent  = $rm->listForUser($user['user_id'], null, 6);
$notes   = $rm->notifications($user['user_id'], 5);

// Latest medical claim progress tracker
$latestClaim = $rm->listForUser($user['user_id'], TYPE_MEDICAL, 1)[0] ?? null;
$progress = [];
$lastComment = null;
if ($latestClaim) {
    $approvals = $rm->approvals((int)$latestClaim['request_id']);
    $route = (new Workflow(db()))->routeFor((int)$latestClaim['workflow_id'], (float)$latestClaim['total_amount']);
    $progress = Workflow::progress($latestClaim, $approvals, $route);
    foreach (array_reverse($approvals) as $a) {
        if ($a['comment']) { $lastComment = $a; break; }
    }
}

// Latest purchase request progress tracker
$latestPurchase = $rm->listForUser($user['user_id'], TYPE_PURCHASE, 1)[0] ?? null;
$purchaseProgress = [];
$purchaseComment = null;
if ($latestPurchase) {
    $pApprovals = $rm->approvals((int)$latestPurchase['request_id']);
    $pRoute = (new Workflow(db()))->routeFor((int)$latestPurchase['workflow_id'], (float)$latestPurchase['total_amount']);
    $purchaseProgress = Workflow::progress($latestPurchase, $pApprovals, $pRoute);
    foreach (array_reverse($pApprovals) as $a) {
        if ($a['comment']) { $purchaseComment = $a; break; }
    }
}

$attention = $counts['Returned'];
$pageTitle = 'Dashboard';
$currentPage = 'dashboard';
$breadcrumb = ['Dashboard', 'Home'];
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js', 'dashboard.js'];
require __DIR__ . '/../components/layout_start.php';
?>
<section class="grid">

    <div class="card welcome">
        <h1>Welcome back, <?= e($user['first_name'] ?: $user['full_name']) ?>!</h1>
        <p class="status-line"><span class="dot green"></span>
            You have <?= (int)$counts['In Review'] ?> request(s) in progress<?= $attention ? ' and ' . (int)$attention . ' need(s) your correction' : '' ?>.
        </p>
        <div class="summary">
            <div class="summary-head">Request Summary · <?= $year ?></div>
            <div class="summary-row"><span>Total requests submitted</span><b><?= (int)$total ?></b></div>
            <div class="summary-row"><span>Pending approval</span><b><?= (int)$counts['In Review'] ?></b></div>
            <div class="summary-row"><span>Approved</span><b><?= (int)$counts['Approved'] ?></b></div>
            <div class="summary-row"><span>Returned for correction</span><b><?= (int)$counts['Returned'] ?></b></div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">Medical Benefit Balance</div>
        <div class="donut-wrap">
            <div class="donut">
                <canvas id="benefitChart" aria-label="Medical benefit balance chart"></canvas>
                <div class="donut-center">
                    <strong>LKR <?= e(number_format($remaining / 1000, 1)) ?>K</strong>
                    <small>Remaining</small>
                </div>
            </div>
            <ul class="legend">
                <li><span class="dot navy"></span>Remaining<b><?= number_format($remaining, 0) ?></b></li>
                <li><span class="dot red"></span>Approved<b><?= number_format($usage['approved'], 0) ?></b></li>
                <li><span class="dot orange"></span>In review<b><?= number_format($usage['pending'], 0) ?></b></li>
                <li class="mt"><span class="dot grey"></span>Annual limit<b><?= number_format($limit, 0) ?></b></li>
                <?php foreach ($benefit as $subKey => $b): ?>
                    <li class="note"><?= e(medical_subtype_label($subKey)) ?>: LKR <?= number_format($b['remaining'], 0) ?> left of <?= number_format($b['limit'], 0) ?></li>
                <?php endforeach; ?>
                <li class="note">Policy year <?= $year ?></li>
            </ul>
        </div>
    </div>

    <div class="card">
        <div class="card-head">Latest Purchase Request Progress<?= $latestPurchase ? ' · ' . e($latestPurchase['reference_no']) : '' ?></div>
        <div class="progress-body">
            <?php if ($latestPurchase): ?>
                <h3><a href="<?= e(url('views/common/request.php?id=' . (int)$latestPurchase['request_id'])) ?>"><?= e($latestPurchase['title']) ?></a></h3>
                <p class="muted">Submitted <?= e(fmt_date($latestPurchase['created_at'])) ?> · <?= e(money($latestPurchase['total_amount'])) ?></p>
                <?php $claimProgress = $progress; $progress = $purchaseProgress; require __DIR__ . '/../components/stepper.php'; $progress = $claimProgress; ?>
                <?php if ($purchaseComment): ?>
                    <div class="comment"><b><?= e($purchaseComment['role_name']) ?>:</b> "<?= e($purchaseComment['comment']) ?>"</div>
                <?php endif; ?>
            <?php else: ?>
                <p class="empty">You have not submitted a purchase request yet.<br><a class="btn btn--primary btn--sm" style="margin-top:12px" href="<?= e(url('views/employee/purchase_request.php?new=1')) ?>">New purchase request</a></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card span-2">
        <div class="card-head">Monthly Claim &amp; Request Amounts (LKR, <?= $year ?>)</div>
        <div class="line-wrap"><canvas id="monthlyChart" aria-label="Monthly amounts chart"></canvas></div>
        <div class="line-legend">
            <span><i class="bar navy"></i>Purchase requests</span>
            <span><i class="bar red"></i>Medical claims</span>
        </div>
    </div>

    <div class="card">
        <div class="card-head">Latest Claim Progress<?= $latestClaim ? ' · ' . e($latestClaim['reference_no']) : '' ?></div>
        <div class="progress-body">
            <?php if ($latestClaim): ?>
                <h3><a href="<?= e(url('views/common/request.php?id=' . (int)$latestClaim['request_id'])) ?>"><?= e($latestClaim['title']) ?></a></h3>
                <p class="muted">Submitted <?= e(fmt_date($latestClaim['created_at'])) ?> · <?= e(money($latestClaim['total_amount'])) ?></p>
                <?php require __DIR__ . '/../components/stepper.php'; ?>
                <?php if ($lastComment): ?>
                    <div class="comment"><b><?= e($lastComment['role_name']) ?>:</b> "<?= e($lastComment['comment']) ?>"</div>
                <?php endif; ?>
            <?php else: ?>
                <p class="empty">You have not submitted a medical claim yet.<br><a class="btn btn--primary btn--sm" style="margin-top:12px" href="<?= e(url('views/employee/medicalBillClaim.php?new=1')) ?>">New medical claim</a></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card span-2">
        <div class="card-head">My Recent Requests</div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Request ID</th><th>Type</th><th>Title</th><th>Submitted</th><th class="num">Amount (LKR)</th><th>Current Stage</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr class="row-link" tabindex="0" data-href="<?= e(url('views/common/request.php?id=' . (int)$r['request_id'])) ?>">
                        <td class="id"><?= e($r['reference_no']) ?></td>
                        <td><span class="tag <?= (int)$r['request_type_id'] === TYPE_MEDICAL ? 'tag--medical' : 'tag--purchase' ?>"><?= e(type_label((int)$r['request_type_id'])) ?></span></td>
                        <td><?= e($r['title']) ?></td>
                        <td><?= e(fmt_date($r['created_at'])) ?></td>
                        <td class="num"><?= e(money($r['total_amount'], false)) ?></td>
                        <td><?= e($r['current_step_name'] ?? ($r['status'] === 'Returned' ? 'With you' : 'Completed')) ?></td>
                        <td><span class="badge <?= e(status_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$recent): ?><tr><td colspan="7" class="empty">No requests yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head">Notifications</div>
        <?php require __DIR__ . '/../components/notification_list.php'; ?>
    </div>
</section>

<script type="application/json" id="dashData"><?= json_encode([
    'benefit' => [$remaining, $usage['approved'], $usage['pending']],
    'status'  => [$counts['Approved'], $counts['In Review'], $counts['Returned'], $counts['Rejected'], $counts['Cancelled']],
    'monthly' => ['purchase' => $monthly[TYPE_PURCHASE], 'medical' => $monthly[TYPE_MEDICAL]],
], JSON_HEX_TAG) ?></script>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
