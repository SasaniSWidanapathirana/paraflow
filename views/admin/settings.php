<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/AdminModel.php';
require_once __DIR__ . '/../../includes/form_fields.php';

$user = require_login([ROLE_HEAD]);
$am = new AdminModel(db());
$categories = $am->categories();
$rules = $am->benefitRules();
$ruleKey = $am->benefitRuleKey();
$types = $am->requestTypes();

$pageTitle = 'Categories & Rules';
$currentPage = 'settings';
$breadcrumb = ['Operations', 'Categories & Rules'];
$extraJs = ['admin.js'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Categories &amp; Rules</h1>
        <p>Purchase categories and their annual limits, the medical benefit policy used for eligibility checks, and which fields each request form requires. These values are prototype assumptions to be confirmed with Paraqum Technologies.</p>
    </div>
</div>

<style>
/* Categories & Rules: tables side by side, filling the screen height */
.st-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;align-items:stretch;height:calc(100vh - 230px);min-height:340px}
.st-row>.panel{display:flex;flex-direction:column;min-width:0;min-height:0;margin:0;overflow:hidden}
.st-row .dt-wrap{flex:1 1 0;min-height:0;overflow:auto}
.st-row .dt th{white-space:normal;line-height:1.35}
#cAnnual[readonly],#rHospital[readonly],#rOpd[readonly],#rFrom[readonly]{background:#dfe1ea;color:#4b4f66;cursor:not-allowed}
@media(max-width:1200px){.st-row{grid-template-columns:1fr;height:auto}.st-row .dt-wrap{max-height:360px}}
</style>
<div class="st-row">
<div class="panel">
    <div class="panel-head">Purchase Categories
        <button type="button" class="btn btn--outline btn--sm" data-drawer-open="catDrawer"
                data-fill='<?= e(json_encode(['catDrawerTitle' => 'Add category', 'cId' => '', 'cName' => '', 'cAnnual' => '', 'cQuote' => '', 'cActive' => 1, 'cLocked' => 0])) ?>'>+ Add category</button>
    </div>
    <div class="dt-wrap">
        <table class="dt">
            <thead><tr><th>Category</th><th class="num">Annual limit</th><th class="num">Quotation required above</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
                <tr>
                    <td><b><?= e($c['category_name']) ?></b></td>
                    <td class="num"><?= ($c['annual_limit'] ?? null) !== null ? e(money($c['annual_limit'])) : '<span class="muted">Not set</span>' ?><?= (int)$c['budget_locked'] ? '<br><small class="muted">Fixed for ' . date('Y') . '</small>' : '' ?></td>
                    <td class="num"><?= ($c['quotation_required_above'] ?? null) !== null ? e(money($c['quotation_required_above'])) : '<span class="muted">Optional</span>' ?></td>
                    <td><button type="button" class="btn btn--outline btn--sm" data-drawer-open="catDrawer"
                            data-fill='<?= e(json_encode(['catDrawerTitle' => 'Edit ' . $c['category_name'], 'cName' => $c['category_name'], 'cId' => $c['category_id'], 'cAnnual' => $c['annual_limit'] ?? '', 'cQuote' => $c['quotation_required_above'] ?? '', 'cActive' => (int)$c['is_active'], 'cLocked' => (int)$c['budget_locked']])) ?>'>Edit</button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-head">Medical Benefit Rules
        <!-- <button type="button" class="btn btn--outline btn--sm" data-drawer-open="ruleDrawer"
                data-fill='<?= e(json_encode(['ruleDrawerTitle' => 'New benefit rule', 'rAnnual' => '', 'rAge' => 60, 'rFrom' => date('Y') + 1 . '-01-01'])) ?>'>+ New rule version</button> -->
    </div>
    <div class="dt-wrap">
        <table class="dt">
            <thead><tr><th>Effective from</th><th class="num">Hospital charges (annual)</th><th class="num">OPD (annual)</th><th class="num">Submit within</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rules as $r): ?>
                <tr>
                    <td><?= e(fmt_date($r['effective_from'])) ?><?= (int)$r['limits_locked'] ? '<br><small class="muted">Fixed for ' . date('Y') . '</small>' : '' ?></td>
                    <td class="num"><?= e(money(subtype_annual_limit($r, 'Hospital'))) ?></td>
                    <td class="num"><?= e(money(subtype_annual_limit($r, 'OPD'))) ?></td>
                    <td class="num"><?= (int)$r['max_claim_age_days'] ?> days</td>
                    <td><button type="button" class="btn btn--outline btn--sm" data-drawer-open="ruleDrawer"
                            data-fill='<?= e(json_encode(['ruleDrawerTitle' => 'Edit rule from ' . fmt_date($r['effective_from']), 'rHospital' => subtype_annual_limit($r, 'Hospital'), 'rOpd' => subtype_annual_limit($r, 'OPD'), 'rAge' => (int)$r['max_claim_age_days'], 'rFrom' => $r['effective_from'], 'rId' => (int)$r[$ruleKey], 'rLocked' => (int)$r['limits_locked']])) ?>'>Edit</button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="dt-foot"><span>HR sees these limits as eligibility checks on every claim; employees see them on the claim form.</span><span></span></div>
</div>
</div>

<!-- <form class="panel" id="fieldsForm" data-pending="Saving form field settings">
    <div class="panel-head">Request Form Fields
        <span style="display:flex;gap:8px">
            <button type="button" class="btn btn--outline btn--sm" data-drawer-open="fieldDrawer">+ Add custom field</button>
            <button type="submit" class="btn btn--primary btn--sm">Save changes</button>
        </span>
    </div>
    <div class="panel-body stack">
        <p class="hint mt-0">Choose which fields employees must fill in. Fields marked 🔒 are used by eligibility rules or approval routing, so they are always required.</p>
        <?php foreach ($types as $t): $tid = (int)$t['request_type_id']; ?>
            <div>
                <h3 style="font-size:14px;color:var(--navy);margin-bottom:8px"><?= e($t['type_name']) ?> <span class="pill pill--grey"><?= e($t['type_code']) ?></span></h3>
                <div class="dt-wrap">
                    <table class="dt">
                        <thead><tr><th>Field</th><th>Input</th><th>Required</th><th>Notes</th></tr></thead>
                        <tbody>
                        <?php foreach (FORM_FIELDS[$tid] ?? [] as $f): $fid = 'req_' . $tid . '_' . $f['key']; ?>
                            <tr>
                                <td><b><?= e($f['label']) ?></b><?= $f['locked'] ? ' <span title="Required by the workflow">🔒</span>' : '' ?></td>
                                <td class="muted"><?= e($f['input']) ?></td>
                                <td>
                                    <label class="switch" for="<?= e($fid) ?>">
                                        <input type="checkbox" id="<?= e($fid) ?>" name="required[<?= $tid ?>][<?= e($f['key']) ?>]" <?= $f['required'] ? 'checked' : '' ?> <?= $f['locked'] ? 'disabled' : '' ?>>
                                        <span class="switch-track" aria-hidden="true"></span>
                                        <span class="switch-text"><?= $f['key'] === 'quotation' ? 'Always' : 'Required' ?></span>
                                    </label>
                                </td>
                                <td class="muted"><?= e($f['note']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</form> -->

<!-- Custom field drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="fieldDrawer" hidden></div>
<aside class="mc-drawer" id="fieldDrawer" role="dialog" aria-modal="true" aria-labelledby="fieldDrawerTitle" hidden>
    <div class="mc-drawer__header"><h2 id="fieldDrawerTitle">Add custom field</h2><button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button></div>
    <form id="fieldForm" class="mc-drawer__body" data-pending="Adding the custom field">
        <div class="mc-drawer__field"><label for="fType">Request type</label>
            <select class="mc-drawer__input" id="fType" required>
                <?php foreach ($types as $t): ?><option value="<?= (int)$t['request_type_id'] ?>"><?= e($t['type_name']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="mc-drawer__field"><label for="fLabel">Field label</label><input class="mc-drawer__input" id="fLabel" maxlength="80" placeholder="e.g. Hospital / clinic name" required></div>
        <div class="mc-drawer__field"><label for="fInput">Input type</label>
            <select class="mc-drawer__input" id="fInput" required>
                <option>Text</option><option>Long text</option><option>Number</option><option>Date</option><option>Choice</option><option>File (PDF or image)</option>
            </select></div>
        <div class="mc-drawer__field"><label for="fHelp">Help text</label><input class="mc-drawer__input" id="fHelp" maxlength="150" placeholder="Shown under the field on the form"></div>
        <div class="mc-drawer__field"><label><input type="checkbox" id="fRequired"> Required</label></div>
    </form>
    <div class="mc-drawer__footer"><button class="mc-drawer__submit" type="submit" form="fieldForm">Add field</button><button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button></div>
</aside>

<!-- Category drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="catDrawer" hidden></div>
<aside class="mc-drawer" id="catDrawer" role="dialog" aria-modal="true" aria-labelledby="catDrawerTitle" hidden>
    <div class="mc-drawer__header"><h2 id="catDrawerTitle">Edit category</h2><button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button></div>
    <form id="catForm" class="mc-drawer__body" action="<?= e(url('controller/categoryController.php')) ?>" method="post" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="category_id" id="cId" value="">
        <div class="mc-drawer__field"><label for="cName">Category name</label><input class="mc-drawer__input" id="cName" name="category_name" maxlength="80" required></div>
        <div class="mc-drawer__field"><label for="cAnnual">Annual limit (LKR)</label><input class="mc-drawer__input" id="cAnnual" name="annual_limit" type="number" min="0" step="0.01" placeholder="Leave empty for no limit">
            <p class="mc-drawer__hint">Yearly budget for this purchase category. Only approved requests use it, and it is checked at final approval. It is fixed for the year once the category has a request.</p>
            <p class="mc-drawer__hint" id="cLockedNote" hidden><b>Fixed for <?= date('Y') ?>.</b> This category already has requests this year, so its budget cannot be changed until next year.</p></div>
        <div class="mc-drawer__field"><label for="cQuote">Quotation required above (LKR)</label><input class="mc-drawer__input" id="cQuote" name="quotation_required_above" type="number" min="0" step="0.01" placeholder="Leave empty to keep the quotation optional">
            <p class="mc-drawer__hint">Requests with an estimated total above this amount must attach a supplier quotation. Use 0 to always require one.</p></div>
        <div class="mc-drawer__field"><label><input type="checkbox" id="cActive" name="is_active" value="1"> Category available on the request form</label></div>
        <p class="mc-drawer__error" id="catError" role="alert"></p>
    </form>
    <div class="mc-drawer__footer"><button class="mc-drawer__submit" type="submit" form="catForm">Save category</button><button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button></div>
</aside>

<!-- Benefit rule drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="ruleDrawer" hidden></div>
<aside class="mc-drawer" id="ruleDrawer" role="dialog" aria-modal="true" aria-labelledby="ruleDrawerTitle" hidden>
    <div class="mc-drawer__header"><h2 id="ruleDrawerTitle">Benefit rule</h2><button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button></div>
    <form id="ruleForm" class="mc-drawer__body" action="<?= e(url('controller/benefitRuleController.php')) ?>" method="post" novalidate>
        <input type="hidden" id="rId" name="rule_id">
        <div class="mc-drawer__field"><label for="rHospital">Hospital charges: annual limit per employee (LKR)</label><input class="mc-drawer__input" id="rHospital" name="hospital_annual_limit" type="number" min="0" step="0.01" required></div>
        <div class="mc-drawer__field"><label for="rOpd">OPD: annual limit per employee (LKR)</label><input class="mc-drawer__input" id="rOpd" name="opd_annual_limit" type="number" min="0" step="0.01" required></div>
        <div class="mc-drawer__field"><label for="rAge">Claims must be submitted within (days)</label><input class="mc-drawer__input" id="rAge" name="max_claim_age_days" type="number" min="1" max="365" required></div>
        <div class="mc-drawer__field"><label for="rFrom">Effective from</label><input class="mc-drawer__input" id="rFrom" name="effective_from" type="date" required>
            <p class="mc-drawer__hint">A new version replaces the previous rule from this date; earlier claims keep the rule they were checked against.</p>
            <p class="mc-drawer__hint" id="rLockedNote" hidden><b>Fixed for <?= date('Y') ?>.</b> Employees have already claimed this year, so the limits and start date cannot be changed until next year.</p></div>
        <p class="mc-drawer__error" id="ruleError" role="alert"></p>
    </form>
    <div class="mc-drawer__footer"><button class="mc-drawer__submit" type="submit" form="ruleForm">Save rule</button><button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button></div>
</aside>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
