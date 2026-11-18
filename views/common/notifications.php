<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/RequestModel.php';

$user = require_login();
$notes = (new RequestModel(db()))->notifications($user['user_id'], 300);
$types = array_count_values(array_column($notes, 'notif_type'));
$unread = count(array_filter($notes, fn($n) => !(int)$n['is_read']));
$svg = fn(string $d) => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
$icon = [
    'Correction Requested' => ['tone-warn', $svg('<path d="M12 3 2.5 20h19L12 3Z"/><path d="M12 10v4M12 17.5v.01"/>')],
    'Approved'             => ['tone-ok',   $svg('<circle cx="12" cy="12" r="9"/><path d="m8 12.5 3 3 5-6"/>')],
    'Rejected'             => ['tone-bad',  $svg('<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>')],
    'Pending Approval'     => ['tone-info', $svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>')],
    'New Request'          => ['tone-info', $svg('<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5M12 11v6M9 14h6"/>')],
    'Info'                 => ['tone-info', $svg('<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.01"/>')],
];

$pageTitle = 'Notifications';
$currentPage = 'notification';
$breadcrumb = ['Notifications', 'All'];
require __DIR__ . '/../components/layout_start.php';
?>
<link rel="stylesheet" href="/paraflow/public/css/medicalClaim.css">
<style>
.nt-actions{display:inline-flex;align-items:center;gap:8px;background:#fff;border-radius:26px;padding:4px;box-shadow:0 1px 3px #b0aaf12b}
.nt-btn{display:inline-flex;align-items:center;gap:8px;border:0;border-radius:22px;height:36px;padding:0 18px;font:600 12px Poppins,Arial,sans-serif;cursor:pointer;white-space:nowrap}
.nt-btn svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.nt-btn--primary{background:#2912e9;color:#fff}.nt-btn--primary:hover{background:#1e0bb9}
.nt-btn--soft{background:#F1F2F7;color:#000000}.nt-btn--soft:hover{background:#e6e8f1}
.nt-btn:disabled{opacity:.5;cursor:not-allowed}
/* notification cards */
.panel .dt[data-table=notes]{display:block;border:0;background:none}
.panel .dt[data-table=notes] tbody{display:flex;flex-direction:column;gap:12px;padding:6px 4px 14px}
.nt-card{--c:#2912e9;--bg:#f3f3ff;--bd:#dcdcfa;display:flex;align-items:center;gap:16px;position:relative;padding:16px 44px 16px 16px;background:#fbfbfd;border:1px solid #ececf3;border-radius:14px;transition:box-shadow .15s,transform .15s}
.nt-card[hidden]{display:none!important}
.nt-card.row-link{cursor:pointer}.nt-card.row-link:hover{box-shadow:0 6px 16px #2912e91a;transform:translateY(-1px)}
.nt-card.tone-warn{--c:#e8590c;--bg:#fff8ee;--bd:#fbe3c4}
.nt-card.tone-ok{--c:#16a34a;--bg:#f1fbf3;--bd:#cdeed6}
.nt-card.tone-bad{--c:#dc2626;--bg:#fff3f3;--bd:#f8d3d3}
.nt-card.unread{background:var(--bg);border-color:var(--bd)}
.nt-card.read{--c:#4b4f66}
.nt-card>td{padding:0!important;border:0!important;background:none!important;width:auto!important;height:auto!important;text-align:left!important}
.nt-card>td.nt-ic{flex:none;width:52px!important;height:52px!important;background:#fff!important;border-radius:50%;display:grid;place-items:center;color:var(--c);box-shadow:0 1px 3px #0e0e3a14}
.nt-ic svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.nt-body{min-width:0;flex:1;display:flex;flex-direction:column;gap:3px}
.nt-tag{align-self:flex-start;font:600 10px Poppins,Arial,sans-serif;letter-spacing:.04em;text-transform:uppercase;color:var(--c);background:#fff;border:1px solid var(--bd);border-radius:6px;padding:2px 8px}
.nt-card.read .nt-tag{background:#f1f2f8;border-color:#e6e8f1}
.nt-title{font:600 15px Poppins,Arial,sans-serif;color:var(--navy,#13135e)}
.nt-msg{font-size:12.5px;color:#4b4f66;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.nt-time{font-size:11.5px;color:#2912e9}.nt-card.read .nt-time{color:#8a8ea5}
.nt-card>td.nt-dot{position:absolute;right:16px;top:50%;margin-top:-6px;width:12px!important;height:12px!important;border-radius:50%;background:#2912e9!important;box-shadow:0 0 0 4px #2912e91f}
</style>
<div class="page-head">
    <div>
        <h1>Notifications</h1>
        <p>Alerts about new requests, pending approvals, corrections, approvals and rejections. You have <?= (int)$unread ?> unread.</p>
    </div>
</div>

<div class="claim-toolbar">
    <div class="nt-actions">
        <button type="button" class="nt-btn nt-btn--primary" id="refreshBtn" onclick="location.reload()"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>Refresh</button>
        <button type="button" class="nt-btn nt-btn--soft" id="markAllRead" data-api="<?= e(url('controller/notificationController.php')) ?>" <?= $unread ? '' : 'disabled' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 12 5 5L20 6"/></svg>Mark as read</button>
    </div>
    <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="notes" placeholder="Search notifications..." aria-label="Search notifications"></label>
</div>

<div class="panel">
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by type</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="notes" data-field="type" role="group" aria-label="Filter by type">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($notes) ?></em></button>
                <?php foreach ($types as $type => $n): ?>
                    <button type="button" class="chip" data-value="<?= e($type) ?>" aria-pressed="false"><?= e($type) ?><em><?= (int)$n ?></em></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="notes" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="notes">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
    <table class="dt" data-table="notes">
        <tbody>
        <?php foreach ($notes as $n): [$cls, $ico] = $icon[$n['notif_type']] ?? ['tone-info', $icon['Info'][1]]; $isNew = !(int)$n['is_read']; ?>
            <tr class="nt-card <?= e($cls) ?> <?= $isNew ? 'unread' : 'read' ?> <?= $n['request_id'] ? 'row-link' : '' ?>" data-type="<?= e($n['notif_type']) ?>" data-note-id="<?= (int)$n['notification_id'] ?>" tabindex="0"
                <?= $n['request_id'] ? 'data-href="' . e(url('views/common/request.php?id=' . (int)$n['request_id'])) . '"' : '' ?>>
                <td class="nt-ic"><?= $ico ?></td>
                <td class="nt-body">
                    <span class="nt-tag"><?= e($n['reference_no'] ?: $n['notif_type']) ?></span>
                    <span class="nt-title"><?= e($n['notif_type']) ?></span>
                    <span class="nt-msg"><?= e($n['message']) ?></span>
                    <span class="nt-time"><?= e(fmt_datetime($n['created_at'])) ?></span>
                </td>
                <?php if ($isNew): ?><td class="nt-dot" aria-label="Unread"></td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="empty" data-empty="notes" hidden><?= $notes ? 'No notifications match.' : 'You have no notifications yet.' ?></div>
    <div class="dt-foot"><span data-count="notes"></span><span>Click a notification to open its request</span></div>
</div>
<script>
(() => {
  const btn = document.getElementById('markAllRead');
  if (!btn) return;
  const api = btn.dataset.api;
  const post = (fields, beacon = false) => {
    const body = new FormData();
    Object.entries(fields).forEach(([k, v]) => body.append(k, v));
    body.append('csrf_token', window.pfCsrf ? window.pfCsrf() : (document.querySelector('meta[name="csrf-token"]')?.content || ''));
    if (beacon && navigator.sendBeacon) return navigator.sendBeacon(api, body);
    return fetch(api, { method: 'POST', body, credentials: 'same-origin' }).then(r => r.json());
  };
  const setRead = row => { row.classList.remove('unread'); row.classList.add('read'); row.querySelector('.nt-dot')?.remove(); };

  btn.addEventListener('click', async () => {
    btn.disabled = true;
    try {
      const out = await post({ op: 'all' });
      if (!out.success) throw new Error(out.message);
      document.querySelectorAll('.nt-card.unread').forEach(setRead);
      window.pfToast(out.message);
    } catch (err) {
      btn.disabled = false;
      window.pfToast(err.message || 'Could not mark notifications as read.', true);
    }
  });

  // Opening or clicking a notification marks it read
  document.addEventListener('click', e => {
    const row = e.target.closest('.nt-card.unread[data-note-id]');
    if (!row) return;
    post({ op: 'one', notification_id: row.dataset.noteId }, true);
    setRead(row);
    if (!document.querySelector('.nt-card.unread')) btn.disabled = true;
  }, true);
})();
</script>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
