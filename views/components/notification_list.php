<?php
/** Compact notification list for dashboards. Expects $notes (RequestModel::notifications). */
$noteIcon = [
    'Correction Requested' => ['warn', '!'],
    'Approved'             => ['ok', '✓'],
    'Rejected'             => ['bad', '✕'],
    'Pending Approval'     => ['info-ic', '→'],
    'New Request'          => ['info-ic', '+'],
    'Info'                 => ['info-ic', 'i'],
];
?>
<ul class="notifications">
    <?php foreach ($notes as $n): [$cls, $sym] = $noteIcon[$n['notif_type']] ?? ['info-ic', 'i']; ?>
        <li>
            <span class="n-icon <?= e($cls) ?>"><?= e($sym) ?></span>
            <div>
                <b><?= e($n['notif_type']) ?></b>
                <p>
                    <?php if ($n['request_id']): ?><a href="<?= e(url('views/common/request.php?id=' . (int)$n['request_id'])) ?>"><?= e($n['message']) ?></a>
                    <?php else: ?><?= e($n['message']) ?><?php endif; ?>
                </p>
                <small><?= e(fmt_datetime($n['created_at'])) ?></small>
            </div>
        </li>
    <?php endforeach; ?>
    <?php if (!$notes): ?><li><p class="muted">No notifications yet.</p></li><?php endif; ?>
</ul>
