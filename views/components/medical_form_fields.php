<?php
/**
 * Medical claim fields, shared by the New Claim drawer and the Correct & Resubmit drawer.
 * Expects: $user, $rule, $remaining. Optional: $mf (current values), $correcting (bool), $currentFiles (attachments).
 */
$mf = $mf ?? ['claim_subtype' => '', 'title' => '', 'treatment_date' => '', 'amount' => '', 'description' => ''];
$correcting = $correcting ?? false;
$maxAge = (int)($rule['max_claim_age_days'] ?? 60);
?>
<div class="mc-drawer__field">
    <label>Employee</label>
    <input class="mc-drawer__input" value="<?= e($user['full_name'] . ' · ' . $user['employee_code'] . ' · ' . $user['department_name']) ?>" disabled>
</div>
<div class="mc-drawer__field">
    <label for="mcSubtype">Claim type</label>
    <select class="mc-drawer__input" id="mcSubtype" name="claim_subtype" required>
        <option value="">Select claim type</option>
        <?php foreach (MEDICAL_SUBTYPES as $subKey => $subLabel): ?>
            <option value="<?= e($subKey) ?>" <?= ($mf['claim_subtype'] ?? '') === $subKey ? 'selected' : '' ?>><?= e($subLabel) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="mc-drawer__field">
    <label for="mcTitle">Claim title</label>
    <input class="mc-drawer__input" id="mcTitle" name="title" maxlength="200" placeholder="e.g. OPD consultation – Asiri Hospital" required value="<?= e($mf['title']) ?>">
</div>
<div class="mc-drawer__field">
    <label for="mcTreatmentDate">Treatment date</label>
    <input class="mc-drawer__input" type="date" id="mcTreatmentDate" name="treatment_date" required value="<?= e($mf['treatment_date']) ?>"
           max="<?= date('Y-m-d') ?>" <?= $correcting ? '' : 'min="' . date('Y-m-d', strtotime('-' . $maxAge . ' days')) . '"' ?>>
    <p class="mc-drawer__hint">Claims must be submitted within <?= $maxAge ?> days of treatment.</p>
</div>
<div class="mc-drawer__field">
    <label for="mcAmount">Claim amount (LKR)</label>
    <input class="mc-drawer__input" type="number" id="mcAmount" name="amount" min="0.01" step="0.01" placeholder="0.00" required value="<?= e($mf['amount']) ?>">
    <p class="mc-drawer__hint" id="mcLimitHint">Select a claim type to see its yearly limit and your remaining balance.</p>
</div>
<div class="mc-drawer__field">
    <label for="mcDescription">Brief description</label>
    <textarea class="mc-drawer__textarea" id="mcDescription" name="description" maxlength="500" placeholder="Describe the treatment or medical expense" required><?= e($mf['description']) ?></textarea>
</div>
<div class="mc-drawer__field">
    <label for="mcReceipt"><?= $correcting ? 'Upload a corrected bill or receipt' : 'Bill or receipt (PDF or image)' ?></label>
    <?php if ($correcting && !empty($currentFiles)): ?>
        <p class="mc-drawer__hint" style="margin:0 5px 8px">Current: <?= e(implode(', ', array_map(fn($f) => $f['original_name'] . ' (rev ' . $f['revision_no'] . ')', $currentFiles))) ?></p>
    <?php endif; ?>
    <div class="mc-drawer__file-picker" data-file-picker>
        <button type="button" class="mc-drawer__pick">Choose file</button>
        <span class="mc-drawer__file-name" data-file-name>No file selected</span>
        <input id="mcReceipt" name="receipt" type="file" accept="application/pdf,image/jpeg,image/png,image/webp" hidden>
    </div>
    <p class="mc-drawer__hint"><?= $correcting
        ? 'Optional · saved as a new revision; earlier files stay on record · Max 5 MB'
        : 'Required · PDF, JPG, PNG or WebP · Maximum 5 MB · Visible only to HR and Finance' ?></p>
</div>
