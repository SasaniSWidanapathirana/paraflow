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
  const perClaim = Number(form.dataset.perClaim) || 0;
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
    baseHint = `Per-claim limit LKR ${fmt(perClaim)} · ${current.label} yearly limit LKR ${fmt(current.annual)} · Remaining this year LKR ${fmt(current.remaining)}`;
    const v = Number(amount.value) || 0;
    const notes = [];
    if (perClaim && v > perClaim) notes.push('above the per-claim limit');
    if (v > current.remaining) notes.push(`above your remaining ${current.label} benefit for the year`);
    hint.textContent = notes.length ? `Note: this amount is ${notes.join(' and ')}. HR may approve a lower eligible amount.` : baseHint;
    hint.style.color = notes.length ? '#9a4a12' : '';
  }
  amount.addEventListener('input', update);
  subtype.addEventListener('change', update);
  update();

  form.addEventListener('submit', async e => {
    e.preventDefault();
    error.textContent = '';
    if (!subtype.value) { error.textContent = 'Select the claim type: OPD or Hospital charges.'; return; }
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
