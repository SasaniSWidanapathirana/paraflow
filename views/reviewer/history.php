<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';

$user = require_login([ROLE_HR, ROLE_HEAD, ROLE_FINANCE]);
$rows = (new RequestModel(db()))->decisionsBy($user['user_id'], 500);
$counts = array_count_values(array_column($rows, 'status'));

$pageTitle = 'Decision History';
$currentPage = 'history';
$breadcrumb = ['Approvals', 'Decision History'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Decision History</h1>
        <p>Every decision you have recorded. Decisions are permanent: they cannot be edited or deleted once saved.</p>
    </div>
</div>

<div class="claim-toolbar" style="justify-content:flex-end">
    <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="hist" placeholder="Search..." aria-label="Search decisions"></label>
</div>

<div class="panel">
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by decision</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="hist" data-field="decision" role="group" aria-label="Filter by decision">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($rows) ?></em></button>
                <?php foreach (['Approved', 'Returned', 'Rejected'] as $s): ?>
                    <button type="button" class="chip" data-value="<?= e($s) ?>" aria-pressed="false"><?= e($s) ?><em><?= (int)($counts[$s] ?? 0) ?></em></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="hist" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="hist">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
    <div class="dt-wrap">
        <table class="dt" data-table="hist">
            <thead><tr>
                <th data-sort="when">Decided</th><th data-sort="ref">Request</th><th>Employee</th><th>Step</th>
                <th data-sort="amount" data-type="num" class="num">Amount (LKR)</th><th>My decision</th><th>Comment</th><th>Request now</th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $d): ?>
                <tr class="row-link" tabindex="0" data-href="<?= e(url('views/common/request.php?id=' . (int)$d['request_id'])) ?>"
                    data-decision="<?= e($d['status']) ?>" data-when="<?= e($d['acted_at']) ?>" data-ref="<?= e($d['reference_no']) ?>" data-amount="<?= e($d['total_amount']) ?>">
                    <td class="nowrap"><?= e(fmt_datetime($d['acted_at'])) ?></td>
                    <td class="ref"><?= e($d['reference_no']) ?><span class="sub" style="font-weight:400"><?= e($d['title']) ?></span></td>
                    <td><?= e($d['submitter_name']) ?></td>
                    <td><?= e($d['step_name']) ?></td>
                    <td class="num"><?= e(money($d['total_amount'], false)) ?></td>
                    <td><span class="badge <?= e(status_class($d['status'])) ?>"><?= e($d['status']) ?></span></td>
                    <td><?= e($d['comment'] ?? '—') ?></td>
                    <td><span class="badge <?= e(status_class($d['request_status'])) ?>"><?= e($d['request_status']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty="hist" hidden><?= $rows ? 'No decisions match.' : 'You have not recorded any decisions yet.' ?></div>
    <div class="dt-foot"><span data-count="hist"></span><span>Newest first</span></div>
</div>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
