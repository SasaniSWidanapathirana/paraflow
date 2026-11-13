/* New medical claim drawer: client checks, then multipart submit to controller/medicalBillClaim.php */
(() => {
  'use strict';
  const form = document.getElementById('claimForm');
  if (!form) return;
  const drawer = document.getElementById('claimDrawer');
  const error = document.getElementById('claimError');
  const amount = document.getElementById('mcAmount');
  const hint = document.getElementById('mcLimitHint');
  const receipt = document.getElementById('mcReceipt');
  const subtype = document.getElementById('mcSubtype');
  let limits = {};
  try { limits = JSON.parse(form.dataset.limits || '{}'); } catch (_) { limits = {}; }
  const fmt = n => Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  let baseHint = hint.textContent;

  // Show a warning (not a block): HR decides the eligible amount
  function update() {
    const current = limits[subtype.value];
    if (!current) {
      baseHint = 'Select a claim type to see its yearly limit and your remaining balance.';
      hint.textContent = baseHint;
      hint.style.color = '';
      return;
    }
    baseHint = `${current.label} yearly limit LKR ${fmt(current.annual)} · Remaining this year LKR ${fmt(current.remaining)}`;
    const v = Number(amount.value) || 0;
    const notes = [];
    if (v > current.remaining) notes.push(`above your remaining ${current.label} benefit for the year`);
    const over = v > current.remaining + 0.004;
    if (over) {
      hint.textContent = current.remaining > 0
        ? `Too high: you have LKR ${fmt(current.remaining)} left in ${current.label} for this year. Enter ${fmt(current.remaining)} or less.`
        : `You have no ${current.label} benefit left for this year.`;
      hint.style.color = '#c4161f';
    } else {
      hint.textContent = baseHint;
      hint.style.color = '';
    }
  }
  amount.addEventListener('input', update);
  subtype.addEventListener('change', update);
  update();

  form.addEventListener('submit', async e => {
    e.preventDefault();
    error.textContent = '';
    if (!subtype.value) { error.textContent = 'Select the claim type: OPD or Hospital charges.'; return; }
    const cur = limits[subtype.value];
    if (cur && (Number(amount.value) || 0) > cur.remaining + 0.004) {
      error.textContent = cur.remaining > 0
        ? `The claim amount is above your remaining ${cur.label} benefit (LKR ${fmt(cur.remaining)}). Enter ${fmt(cur.remaining)} or less.`
        : `You have no ${cur.label} benefit left for this year.`;
      amount.focus();
      return;
    }
    if (!form.reportValidity()) return;
    const file = receipt.files[0];
    if (!file && form.dataset.hasReceipt !== '1') { error.textContent = 'Please attach the bill or receipt.'; return; }
    if (file && !['application/pdf', 'image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { error.textContent = 'Only PDF, JPG, PNG or WebP files are allowed.'; return; }
    if (file && file.size > 5 * 1024 * 1024) { error.textContent = 'File must be 5 MB or smaller.'; return; }

    const result = await window.pfSubmitForm(form, error);
    if (result) {
      window.pfCloseDrawer(drawer);
      window.pfToast(result.message);
      const keep = form.querySelector('[name=request_id]') ? location.search : '';
      setTimeout(() => { location.href = location.pathname + keep; }, 900);
    }
  });

  if (drawer && drawer.dataset.autoOpen === '1') window.pfOpenDrawer('claimDrawer');
})();
