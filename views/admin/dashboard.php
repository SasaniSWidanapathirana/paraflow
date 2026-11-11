<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';
require_once __DIR__ . '/../../models/AdminModel.php';

$user = require_login([ROLE_ADMIN]);
$rm = new RequestModel(db());
$am = new AdminModel(db());
$year = (int)date('Y');

$c        = $am->counts();
$status   = $rm->statusCounts();
$monthly  = $rm->monthlyTotals($year);
$all      = $rm->allRequests();
$byType   = array_count_values(array_map(fn($r) => (int)$r['request_type_id'], $all));
$audit    = array_slice($rm->auditFor($user, 6), 0, 6);
$workflows = $am->workflows();

$pageTitle = 'Admin Dashboard';
$currentPage = 'dashboard';
$breadcrumb = ['Dashboard', 'Administrator'];
$extraJs = ['https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js', 'dashboard.js'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>System Overview</h1>
        <p>Manage accounts, roles, request categories and workflow thresholds. Recorded decisions and the audit log are read-only for everyone, including administrators.</p>
    </div>
    <div class="actions">
        <a class="btn btn--outline" href="<?= e(url('views/admin/workflows.php')) ?>">Workflows</a>
        <a class="btn btn--primary" href="<?= e(url('views/admin/users.php')) ?>">Manage users</a>
    </div>
</div>

<div class="kpis">
    <a class="kpi" href="<?= e(url('views/admin/users.php')) ?>"><div class="kpi-icon">👤</div><div><strong><?= $c['active_users'] ?> / <?= $c['users'] ?></strong><span>Active users</span></div></a>
    <a class="kpi kpi--blue" href="<?= e(url('views/admin/requests.php')) ?>"><div class="kpi-icon">▤</div><div><strong><?= $c['requests'] ?></strong><span>Requests in the system</span></div></a>
    <div class="kpi kpi--orange"><div class="kpi-icon">⧗</div><div><strong><?= $c['pending'] ?></strong><span>Pending approval steps</span></div></div>
    <a class="kpi kpi--green" href="<?= e(url('views/common/audit.php')) ?>"><div class="kpi-icon">✎</div><div><strong><?= $c['audit'] ?></strong><span>Audit log entries</span></div></a>
</div>

<section class="grid" style="padding:0">
    <div class="card">
        <div class="card-head">Requests by Status</div>
        <div class="donut-wrap">
            <div class="donut"><canvas id="statusChart"></canvas><div class="donut-center"><strong><?= array_sum($status) ?></strong><small>Requests</small></div></div>
            <ul class="legend compact">
                <li><span class="dot navy"></span>Approved<b><?= $status['Approved'] ?></b></li>
                <li><span class="dot blue"></span>In review<b><?= $status['In Review'] ?></b></li>
                <li><span class="dot orange"></span>Returned<b><?= $status['Returned'] ?></b></li>
                <li><span class="dot red"></span>Rejected<b><?= $status['Rejected'] ?></b></li>
                <li><span class="dot grey"></span>Cancelled<b><?= $status['Cancelled'] ?></b></li>
            </ul>
        </div>
    </div>
    <div class="card span-2">
        <div class="card-head">Monthly Request Value (LKR, <?= $year ?>) · all employees</div>
        <div class="line-wrap"><canvas id="monthlyChart"></canvas></div>
        <div class="line-legend"><span><i class="bar navy"></i>Purchase requests</span><span><i class="bar red"></i>Medical claims</span></div>
    </div>
</section>

<div class="cols">
    <div class="panel">
        <div class="panel-head">Active Workflow Routes<a href="<?= e(url('views/admin/workflows.php')) ?>">Configure →</a></div>
        <div class="panel-body stack">
            <?php foreach ($workflows as $wf): ?>
                <div>
                    <b style="color:var(--navy)"><?= e($wf['workflow_name']) ?></b>
                    <span class="pill <?= (int)$wf['is_active'] ? 'pill--green' : 'pill--grey' ?>" style="margin-left:6px"><?= (int)$wf['is_active'] ? 'Active' : 'Inactive' ?></span>
                    <p class="muted" style="margin-top:4px">
                        Submit → <?php foreach ($wf['steps'] as $s): ?><?= e($s['step_name']) ?> (<?= e($s['role_name']) ?><?= $s['condition_field'] ? ', if amount ' . e($s['condition_operator']) . ' ' . e(number_format((float)$s['condition_value'])) : '' ?>) → <?php endforeach; ?>Decision
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="panel">
        <div class="panel-head">Latest Audit Entries<a href="<?= e(url('views/common/audit.php')) ?>">Full log →</a></div>
        <div class="dt-wrap">
            <table class="dt">
                <thead><tr><th>When</th><th>Request</th><th>Action</th><th>User</th></tr></thead>
                <tbody>
                <?php foreach ($audit as $a): ?>
                    <tr><td class="nowrap"><?= e(fmt_datetime($a['created_at'])) ?></td><td class="ref"><?= e($a['reference_no'] ?? '—') ?></td>
                        <td><span class="pill"><?= e($a['action']) ?></span></td><td><?= e($a['full_name'] ?? 'System') ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script type="application/json" id="dashData"><?= json_encode([
    'status'  => [$status['Approved'], $status['In Review'], $status['Returned'], $status['Rejected'], $status['Cancelled']],
    'monthly' => ['purchase' => $monthly[TYPE_PURCHASE], 'medical' => $monthly[TYPE_MEDICAL]],
], JSON_HEX_TAG) ?></script>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
