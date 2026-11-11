<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';

$user = require_login([ROLE_HR, ROLE_HEAD, ROLE_FINANCE]);
$queue = (new RequestModel(db()))->queueFor($user);
$types = array_count_values(array_column($queue, 'type_name'));

$pageTitle = 'Approval Queue';
$currentPage = 'queue';
$breadcrumb = ['Approvals', 'Approval Queue'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Approval Queue</h1>
        <p>Requests waiting at a step assigned to the <b><?= e($user['role_name']) ?></b> role<?= $user['role_id'] === ROLE_HEAD ? ' for the ' . e($user['department_name']) . ' department' : '' ?>. Oldest first. Open a request to review its details and record a decision.</p>
    </div>
</div>

<div class="panel">
    <div class="toolbar filter-search-toolbar">
        <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="queue" placeholder="Search reference, title, employee..." aria-label="Search queue"></label>
    </div>
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by type</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="queue" data-field="type" role="group" aria-label="Filter by type">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($queue) ?></em></button>
                <?php foreach ($types as $t => $n): ?>
                    <button type="button" class="chip" data-value="<?= e($t) ?>" aria-pressed="false"><?= e($t) ?><em><?= (int)$n ?></em></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="queue" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="queue">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
    <div class="dt-wrap">
        <table class="dt" data-table="queue">
            <thead><tr>
                <th data-sort="ref">Request</th><th data-sort="type">Type</th><th data-sort="who">Submitted by</th>
                <th data-sort="amount" data-type="num" class="num">Amount (LKR)</th><th data-sort="step">Step</th>
                <th data-sort="cycle" data-type="num">Cycle</th><th data-sort="wait" data-type="num">Waiting</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($queue as $q): ?>
                <tr class="row-link" tabindex="0" data-href="<?= e(url('views/common/request.php?id=' . (int)$q['request_id'])) ?>"
                    data-ref="<?= e($q['reference_no']) ?>" data-type="<?= e($q['type_name']) ?>" data-who="<?= e($q['submitted_by']) ?>"
                    data-amount="<?= e($q['total_amount']) ?>" data-step="<?= e($q['step_name']) ?>" data-cycle="<?= (int)$q['submission_cycle'] ?>" data-wait="<?= (int)$q['waiting_days'] ?>">
                    <td class="ref"><?= e($q['reference_no']) ?><span class="sub" style="font-weight:400"><?= e($q['title']) ?></span></td>
                    <td><span class="tag <?= (int)$q['request_type_id'] === TYPE_MEDICAL ? 'tag--medical' : 'tag--purchase' ?>"><?= e($q['type_name']) ?></span></td>
                    <td><?= e($q['submitted_by']) ?></td>
                    <td class="num"><?= e(money($q['total_amount'], false)) ?></td>
                    <td><?= e($q['step_name']) ?></td>
                    <td><?= (int)$q['submission_cycle'] > 1 ? '<span class="pill pill--orange">Resubmitted · ' . (int)$q['submission_cycle'] . '</span>' : '1' ?></td>
                    <td><span class="pill <?= (int)$q['waiting_days'] >= 3 ? 'pill--orange' : 'pill--grey' ?>"><?= (int)$q['waiting_days'] ?> day(s)</span></td>
                    <td><a class="btn btn--navy btn--sm" href="<?= e(url('views/common/request.php?id=' . (int)$q['request_id'])) ?>">Review</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty="queue" hidden><?= $queue ? 'No requests match your search.' : 'Nothing is waiting for you right now.' ?></div>
    <div class="dt-foot"><span data-count="queue"></span><span>You never see your own requests here</span></div>
</div>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
