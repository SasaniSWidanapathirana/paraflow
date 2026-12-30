<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/AdminModel.php';

$user = require_login([ROLE_HEAD]);
$am = new AdminModel(db());
$workflows = $am->workflows();
$roles = $am->roles();

$pageTitle = 'Workflows';
$currentPage = 'workflows';
$breadcrumb = ['Operations', 'Workflows'];
$extraJs = ['admin.js'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Workflow Configuration</h1>
        <p>Each request type follows a sequence of approval steps. A step can have an amount condition, so changing a threshold or approver role here changes the route for new requests without changing any source code.</p>
    </div>
</div>

<div class="notice notice--info">
    Changes apply to <b>new submissions</b>. Requests already in review keep the route they started with, and recorded decisions are never rewritten.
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
                <thead><tr><th>Order</th><th>Step</th><th>Approver role</th><th>Condition</th><th class="num">Pending now</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($wf['steps'] as $s): ?>
                    <tr>
                        <td><?= (int)$s['step_order'] ?></td>
                        <td><b><?= e($s['step_name']) ?></b></td>
                        <td><?= e($s['role_name']) ?></td>
                        <td><?= $s['condition_field'] ? 'Total amount ' . e($s['condition_operator']) . ' ' . e(money($s['condition_value'])) : '<span class="muted">None (always applies)</span>' ?></td>
                        <td class="num"><?= (int)$s['pending_count'] ?></td>
                        <td><span class="badge <?= (int)$s['is_active'] ? 'approved' : 'neutral' ?>"><?= (int)$s['is_active'] ? 'Active' : 'Disabled' ?></span></td>
                        <td><button type="button" class="btn btn--outline btn--sm" data-drawer-open="stepDrawer"
                                data-fill='<?= e(json_encode(['stepDrawerTitle' => 'Edit step · ' . $wf['workflow_name'], 'sName' => $s['step_name'], 'sOrder' => (int)$s['step_order'], 'sRole' => (int)$s['approver_role_id'], 'sCondition' => $s['condition_field'] ?? '', 'sOperator' => $s['condition_operator'] ?? '>', 'sValue' => $s['condition_value'], 'sActive' => (int)$s['is_active'], 'sId' => (int)$s['step_id'], 'sWorkflow' => (int)$wf['workflow_id']])) ?>'>Edit</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div>
            <button type="button" class="btn btn--outline btn--sm" data-drawer-open="stepDrawer"
                    data-fill='<?= e(json_encode(['stepDrawerTitle' => 'Add step · ' . $wf['workflow_name'], 'sName' => '', 'sOrder' => count($wf['steps']) + 1, 'sRole' => ROLE_FINANCE, 'sCondition' => '', 'sOperator' => '>', 'sValue' => '', 'sActive' => 1, 'sId' => '', 'sWorkflow' => (int)$wf['workflow_id']])) ?>'>+ Add step</button>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Step editor drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="stepDrawer" hidden></div>
<aside class="mc-drawer" id="stepDrawer" role="dialog" aria-modal="true" aria-labelledby="stepDrawerTitle" hidden>
    <div class="mc-drawer__header">
        <h2 id="stepDrawerTitle">Edit step</h2>
        <button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button>
    </div>
    <form id="stepForm" class="mc-drawer__body" action="<?= e(url('controller/workflowStepController.php')) ?>" method="post" novalidate>
        <input type="hidden" id="sId" name="step_id">
        <input type="hidden" id="sWorkflow" name="workflow_id">
        <div class="mc-drawer__field"><label for="sName">Step name</label><input class="mc-drawer__input" id="sName" name="step_name" maxlength="100" required></div>
        <div class="mc-drawer__field"><label for="sOrder">Order</label><input class="mc-drawer__input" id="sOrder" name="step_order" type="number" min="1" max="20" required></div>
        <div class="mc-drawer__field"><label for="sRole">Approver role</label>
            <select class="mc-drawer__input" id="sRole" name="approver_role_id" required>
                <?php foreach ($roles as $r): if (!in_array((int)$r['role_id'], [ROLE_HR, ROLE_HEAD, ROLE_FINANCE], true)) continue; ?>
                    <option value="<?= (int)$r['role_id'] ?>"><?= e($r['role_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mc-drawer__field"><label for="sCondition">Condition</label>
            <select class="mc-drawer__input" id="sCondition" name="condition_field">
                <option value="">Always applies</option>
                <option value="total_amount">Only when the total amount…</option>
            </select>
            <div id="sConditionFields" style="display:grid;grid-template-columns:90px 1fr;gap:8px;margin-top:8px" hidden>
                <select class="mc-drawer__input" id="sOperator" name="condition_operator" aria-label="Operator">
                    <?php foreach (['>', '>=', '<', '<=', '='] as $op): ?><option><?= e($op) ?></option><?php endforeach; ?>
                </select>
                <input class="mc-drawer__input" id="sValue" name="condition_value" type="number" min="0" step="0.01" placeholder="Amount in LKR" aria-label="Threshold amount">
            </div>
            <p class="mc-drawer__hint">Use a condition only for extra steps. One Finance Officer step must stay active and always apply.</p>
        </div>
        <div class="mc-drawer__field"><label><input type="checkbox" id="sActive" name="is_active" value="1"> Step active</label></div>
        <p class="mc-drawer__error" id="stepError" role="alert"></p>
    </form>
    <div class="mc-drawer__footer">
        <button class="mc-drawer__submit" type="submit" form="stepForm">Save step</button>
        <button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button>
    </div>
</aside>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
