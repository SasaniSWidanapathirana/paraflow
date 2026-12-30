<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/AdminModel.php';

$user = require_login([ROLE_HEAD]);
$am = new AdminModel(db());
$workflows = $am->workflows();

$pageTitle = 'Workflows';
$currentPage = 'workflows';
$breadcrumb = ['Operations', 'Workflows'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Approval Workflows</h1>
        <p>The approval steps for each request type, in order. The steps are fixed, and the Finance Officer always makes the final decision.</p>
    </div>
</div>

<?php foreach ($workflows as $wf): ?>
<div class="panel">
    <div class="panel-head">
        <span><?= e($wf['workflow_name']) ?> · <?= e($wf['type_name']) ?></span>
        <span class="pill <?= (int)$wf['is_active'] ? 'pill--green' : 'pill--grey' ?>"><?= (int)$wf['is_active'] ? 'Active' : 'Inactive' ?></span>
    </div>
    <div class="panel-body stack">
        <div class="flow" aria-label="Route diagram">
            <div class="flow-node start">Employee<br>submits</div>
            <?php foreach ($wf['steps'] as $s): ?>
                <div class="flow-arrow">→</div>
                <div class="flow-node">
                    <span class="order">STEP <?= (int)$s['step_order'] ?></span>
                    <b><?= e($s['step_name']) ?></b>
                    <span>Approver: <?= e($s['role_name']) ?></span>
                    <?php if ($s['condition_field']): ?>
                        <span class="pill pill--orange">Only if amount <?= e($s['condition_operator']) ?> LKR <?= e(number_format((float)$s['condition_value'], 2)) ?></span>
                    <?php else: ?>
                        <span class="pill pill--grey">Always</span>
                    <?php endif; ?>
                    <?php if (!(int)$s['is_active']): ?><span class="pill pill--red">Disabled</span><?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="flow-arrow">→</div>
            <div class="flow-node end">Approved /<br>Rejected</div>
        </div>

        <div class="dt-wrap">
            <table class="dt">
                <thead><tr><th>Order</th><th>Step</th><th>Approver role</th><th>Condition</th><th class="num">Pending now</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($wf['steps'] as $s): ?>
                    <tr>
                        <td><?= (int)$s['step_order'] ?></td>
                        <td><b><?= e($s['step_name']) ?></b></td>
                        <td><?= e($s['role_name']) ?></td>
                        <td><?= $s['condition_field'] ? 'Total amount ' . e($s['condition_operator']) . ' ' . e(money($s['condition_value'])) : '<span class="muted">None (always applies)</span>' ?></td>
                        <td class="num"><?= (int)$s['pending_count'] ?></td>
                        <td><span class="badge <?= (int)$s['is_active'] ? 'approved' : 'neutral' ?>"><?= (int)$s['is_active'] ? 'Active' : 'Disabled' ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php require __DIR__ . '/../components/layout_end.php'; ?>
