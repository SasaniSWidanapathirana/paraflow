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
  const perClaim = Number(form.dataset.perClaim) || 0;
  const remaining = Number(form.dataset.remaining) || 0;
  const baseHint = hint.textContent;

  // Show a warning (not a block): HR decides the eligible amount
  amount.addEventListener('input', () => {
    const v = Number(amount.value) || 0;
    const notes = [];
    if (perClaim && v > perClaim) notes.push('above the per-claim limit');
    if (v > remaining) notes.push('above your remaining yearly benefit');
    hint.textContent = notes.length ? `Note: this amount is ${notes.join(' and ')}. HR may approve a lower eligible amount.` : baseHint;
    hint.style.color = notes.length ? '#9a4a12' : '';
  });

  form.addEventListener('submit', async e => {
    if (form.matches('[data-pending]')) return; // correction form: not connected yet
    e.preventDefault();
    error.textContent = '';
    if (!form.reportValidity()) return;
    const file = receipt.files[0];
    if (!file) { error.textContent = 'Please attach the bill or receipt.'; return; }
    if (!['application/pdf', 'image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { error.textContent = 'Only PDF, JPG, PNG or WebP files are allowed.'; return; }
    if (file.size > 5 * 1024 * 1024) { error.textContent = 'File must be 5 MB or smaller.'; return; }

    const result = await window.pfSubmitForm(form, error);
    if (result) {
      window.pfCloseDrawer(drawer);
      window.pfToast(result.message);
      setTimeout(() => { location.href = location.pathname; }, 900);
    }
  });

  if (drawer.dataset.autoOpen === '1') window.pfOpenDrawer('claimDrawer');
})();
