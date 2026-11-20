<?php
/**
 * Purchase request fields, shared by the New Request drawer and the Correct & Resubmit drawer.
 * Expects: $categories. Optional: $pf (current values), $correcting (bool), $currentFiles (current quotation files).
 * Item rows (description, quantity, estimated unit price) are added by purchaseRequests.js (pre-filled from the form's data-items).
 */
$pf = $pf ?? ['category_id' => '', 'title' => '', 'needed_by' => '', 'justification' => ''];
$correcting = $correcting ?? false;
?>
<div class="mc-drawer__field">
    <label for="prCategory">Category</label>
    <select class="mc-drawer__input" id="prCategory" name="category_id" required>
        <option value="">Select category</option>
        <?php foreach ($categories as $c): ?>
            <option value="<?= (int)$c['category_id'] ?>" data-quote="<?= e($c['quotation_required_above'] ?? '') ?>" <?= (int)$pf['category_id'] === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="mc-drawer__field">
    <label for="prTitle">Request title</label>
    <input class="mc-drawer__input" type="text" id="prTitle" name="title" maxlength="200" placeholder="e.g. Monitors for the QA team" required value="<?= e($pf['title']) ?>">
</div>
<div class="mc-drawer__field">
    <label>Items</label>
    <table class="items-table">
        <thead><tr><th style="width:44%">Item description</th><th style="width:13%">Qty</th><th style="width:20%">Unit price (LKR)</th><th style="width:18%" class="num">Total</th><th></th></tr></thead>
        <tbody id="prItems"></tbody>
        <tfoot><tr><td colspan="3" style="text-align:right;font-weight:600">Estimated total (LKR)</td><td class="num" id="prTotal" style="font-weight:700">0.00</td><td></td></tr></tfoot>
    </table>
    <button type="button" class="btn btn--outline btn--sm" id="prAddItem" style="margin-top:8px">+ Add item</button>
</div>
<div class="mc-drawer__field">
    <label for="prNeeded">Needed by</label>
    <input class="mc-drawer__input" type="date" id="prNeeded" name="needed_by" min="<?= date('Y-m-d') ?>" required value="<?= e($pf['needed_by']) ?>">
</div>
<div class="mc-drawer__field">
    <label for="prJustification">Business justification</label>
    <textarea class="mc-drawer__textarea" id="prJustification" name="justification" maxlength="2000" placeholder="Why is this needed and what happens without it?" required><?= e($pf['justification']) ?></textarea>
</div>
<div class="mc-drawer__field">
    <label for="prQuotation"><?= $correcting ? 'Upload a new supplier quotation' : 'Supplier quotation (PDF or image)' ?></label>
    <?php if ($correcting && !empty($currentFiles)): ?>
        <p class="mc-drawer__hint" style="margin:0 5px 8px">Current: <?= e(implode(', ', array_map(fn($f) => $f['original_name'] . ' (rev ' . $f['revision_no'] . ')', $currentFiles))) ?></p>
    <?php endif; ?>
    <div class="mc-drawer__file-picker" data-file-picker>
        <button type="button" class="mc-drawer__pick">Choose file</button>
        <span class="mc-drawer__file-name" data-file-name>No file selected</span>
        <input id="prQuotation" name="quotation" type="file" accept="application/pdf,image/jpeg,image/png,image/webp" hidden>
    </div>
    <p class="mc-drawer__hint" id="prQuoteHint"><?= $correcting
        ? 'Optional unless required · saved as a new revision; earlier files stay on record · Max 5 MB'
        : 'Optional · PDF, JPG, PNG or WebP · Maximum 5 MB' ?></p>
</div>
<template id="prItemRow">
    <tr>
        <td><input class="mc-drawer__input" data-k="description" maxlength="255" placeholder="Item" required></td>
        <td><input class="mc-drawer__input" data-k="quantity" type="number" min="1" step="1" value="1" required></td>
        <td><input class="mc-drawer__input" data-k="unit_price" type="number" min="0.01" step="0.01" placeholder="0.00" required></td>
        <td class="num" data-line>0.00</td>
        <td><button type="button" class="icon-x" aria-label="Remove item">&times;</button></td>
    </tr>
</template>
