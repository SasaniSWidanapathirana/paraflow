<?php
declare(strict_types=1);
/**
 * Dashboard for HR Officer, Head of Operations and Finance Officer.
 * Opened through views/hr, views/head_of_operations and views/finance.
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
$notes = $rm->notifications($user['user_id'], 5);

// Donut: what is waiting for this reviewer.
// Head of Operations sees purchase requests by category; HR and Finance see medical claims by sub type.
$palette = ['var(--navy)', 'var(--orange)', 'var(--green)', 'var(--red)', 'var(--grey)'];
$slices = [];
if ($user['role_id'] === ROLE_HEAD) {
    $donutLabel = 'Purchase requests';
    foreach (db()->query('SELECT category_id, category_name FROM purchase_categories WHERE is_active = 1 ORDER BY category_id')->fetchAll() as $cat) {
        $slices[(int)$cat['category_id']] = ['label' => $cat['category_name'], 'n' => 0];
    }
    $purchaseIds = array_map(fn($q) => (int)$q['request_id'], array_filter($queue, fn($q) => (int)$q['request_type_id'] === TYPE_PURCHASE));
    if ($purchaseIds) {
        $in = implode(',', array_fill(0, count($purchaseIds), '?'));
        $st = db()->prepare("SELECT category_id, COUNT(*) AS n FROM purchase_requests WHERE request_id IN ($in) GROUP BY category_id");
        $st->execute(array_values($purchaseIds));
        foreach ($st->fetchAll() as $row) {
            if (isset($slices[(int)$row['category_id']])) {
                $slices[(int)$row['category_id']]['n'] = (int)$row['n'];
            }
        }
    }
} else {
    $donutLabel = 'Medical claims';
    foreach (MEDICAL_SUBTYPES as $key => $label) {
        $slices[$key] = ['label' => $label, 'n' => 0];
    }
    $medicalIds = array_map(fn($q) => (int)$q['request_id'], array_filter($queue, fn($q) => (int)$q['request_type_id'] === TYPE_MEDICAL));
    if ($medicalIds) {
        $in = implode(',', array_fill(0, count($medicalIds), '?'));
        $st = db()->prepare("SELECT claim_subtype, COUNT(*) AS n FROM medical_claims WHERE request_id IN ($in) GROUP BY claim_subtype");
        $st->execute(array_values($medicalIds));
        foreach ($st->fetchAll() as $row) {
            if (isset($slices[$row['claim_subtype']])) {
                $slices[$row['claim_subtype']]['n'] = (int)$row['n'];
            }
        }
    }
}
$slices = array_values($slices);
$waitingTotal = array_sum(array_column($slices, 'n'));
$stops = [];
$from = 0.0;
foreach ($slices as $i => $sl) {
    $to = $waitingTotal ? $from + $sl['n'] / $waitingTotal * 360 : $from;
    $stops[] = $palette[$i % count($palette)] . ' ' . round($from, 2) . 'deg ' . round($to, 2) . 'deg';
    $from = $to;
}
$donutBg = $waitingTotal ? 'conic-gradient(' . implode(', ', $stops) . ')' : 'var(--grey)';

$intro = match ($user['role_id']) {
    ROLE_HR      => 'Check medical claims for completeness, eligibility and benefit limits, then forward them to Finance or return them for correction.',
    ROLE_HEAD    => 'Review the purpose and necessity of purchase requests from every department.',
    ROLE_FINANCE => 'Review medical reimbursement amounts and purchase requests approved by the Head of Operations.',
};

$pageTitle = 'Dashboard';
$currentPage = 'dashboard';
$breadcrumb = ['Dashboard', $user['role_name']];
require __DIR__ . '/../components/layout_start.php';
?>
<style>
/* Compact reviewer dashboard: everything fits on one screen */
.rv-dash{display:flex;flex-direction:column;height:calc(100vh - 120px);min-height:620px}
.rv-dash .page-head{margin-bottom:12px}
.rv-row{display:grid;gap:14px;margin-bottom:14px;align-items:stretch}
.rv-row--top{grid-template-columns:repeat(3,minmax(0,1fr))}
.rv-row--main{grid-template-columns:repeat(2,minmax(0,1fr));align-items:stretch;flex:1 1 auto;min-height:200px;margin-bottom:0}
.rv-row>.card,.rv-row>.panel{margin:0;min-width:0;display:flex;flex-direction:column}
.rv-dash .donut-wrap{padding:22px 24px;gap:22px;flex:1}
.rv-dash .donut{width:170px;height:170px}
.rv-dash .donut-center strong{font-size:24px}
.rv-dash .donut-center small{font-size:11.5px}
.rv-dash .panel-body.bars{padding:22px 24px;gap:6px;flex:1;display:flex;flex-direction:column;justify-content:center}
.rv-dash .notifications{max-height:215px;overflow-y:auto}
.rv-dash .dt-wrap{flex:1 1 0;min-height:0;overflow-y:auto}
.rv-dash .rv-row--main>.panel{min-height:0;overflow:hidden}
.rv-dash .dt td,.rv-dash .dt th{padding-top:8px;padding-bottom:8px}
@media(max-width:1200px){.rv-row--top,.rv-row--main{grid-template-columns:1fr}.rv-dash{height:auto}.rv-row--main{margin-bottom:14px}}
</style>
<div class="rv-dash">
<div class="page-head">
    <div>
        <h1>Welcome back, <?= e($user['first_name'] ?: $user['full_name']) ?>!</h1>
        <p><?= e($intro) ?></p>
    </div>
    <div class="actions">
        <a class="btn btn--primary" href="<?= e(url('views/reviewer/queue.php')) ?>">Open approval queue (<?= count($queue) ?>)</a>
    </div>
</div>

<div class="rv-row rv-row--top">
<div class="card">
    <div class="card-head">Waiting for your decision</div>
    <div class="donut-wrap">
        <div class="donut" style="border-radius:50%;background:<?= $donutBg ?>">
            <div style="position:absolute;inset:26px;border-radius:50%;background:#fff"></div>
            <div class="donut-center"><strong><?= (int)$waitingTotal ?></strong><small><?= e($donutLabel) ?></small></div>
        </div>
        <ul class="legend compact">
            <?php foreach ($slices as $i => $sl): ?>
                <li><span class="dot" style="background:<?= $palette[$i % count($palette)] ?>"></span><?= e($sl['label']) ?><b><?= (int)$sl['n'] ?></b></li>
            <?php endforeach; ?>
            <?php if (!$waitingTotal): ?><li class="note">Nothing of this kind is waiting for you.</li><?php endif; ?>
        </ul>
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
    <div class="card">
        <div class="card-head">Notifications</div>
        <?php require __DIR__ . '/../components/notification_list.php'; ?>
    </div>
</div>

<div class="rv-row rv-row--main">
    <div class="panel">
        <div class="panel-head">Approval Queue<a href="<?= e(url('views/reviewer/queue.php')) ?>">View all →</a></div>
        <div class="dt-wrap">
            <table class="dt">
                <thead><tr><th>Request</th><th>Type</th><th>Submitted by</th><th class="num">Amount (LKR)</th><th>Step</th><th>Waiting</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($queue, 0, 4) as $q): ?>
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
    <div class="panel">
        <div class="panel-head">Recent Decisions<a href="<?= e(url('views/reviewer/history.php')) ?>">View all →</a></div>
        <div class="dt-wrap">
            <table class="dt">
                <thead><tr><th>Request</th><th>Decision</th><th>Comment</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($decisions, 0, 4) as $d): ?>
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
</div>
</div>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
