<?php
/** Renders a progress tracker. Expects $progress from Workflow::progress(). */
?>
<div class="stepper route" style="grid-template-columns: repeat(<?= count($progress) ?>, 1fr)">
    <?php foreach ($progress as $i => $s):
        $cls = match ($s['state']) { 'done' => 'done', 'current' => 'current', 'returned' => 'current returned', 'rejected' => 'current rejected', 'skipped' => 'skipped', default => '' };
        $icon = match ($s['state']) { 'done' => '✓', 'returned' => '↩', 'rejected' => '✕', 'skipped' => '–', default => (string)($i + 1) };
    ?>
        <div class="step <?= e($cls) ?>">
            <span class="circle"><?= e($icon) ?></span>
            <b><?= e($s['label']) ?></b>
            <small><?= e($s['note']) ?></small>
        </div>
    <?php endforeach; ?>
</div>
