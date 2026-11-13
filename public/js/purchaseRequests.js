/* New purchase request drawer: item rows (description and quantity). */
(() => {
  'use strict';
  const form = document.getElementById('prForm');
  if (!form) return;
  const drawer = document.getElementById('prDrawer');
  const body = document.getElementById('prItems');
  const tpl = document.getElementById('prItemRow');
  const error = document.getElementById('prError');

  const renumber = () => Array.from(body.rows).forEach((row, i) => {
    row.querySelectorAll('[data-k]').forEach(input => { input.name = `items[${i}][${input.dataset.k}]`; });
    row.querySelector('.icon-x').disabled = body.rows.length === 1;
  });

  const addRow = (item = null) => {
    body.append(tpl.content.cloneNode(true));
    if (item) {
      const row = body.rows[body.rows.length - 1];
      row.querySelector('[data-k=description]').value = item.description;
      row.querySelector('[data-k=quantity]').value = item.quantity;
    }
    renumber();
  };

  body.addEventListener('click', e => {
    if (e.target.closest('.icon-x') && body.rows.length > 1) { e.target.closest('tr').remove(); renumber(); }
  });
  document.getElementById('prAddItem').addEventListener('click', () => addRow());
  // Correction form: start from the request's existing items
  const existing = JSON.parse(form.dataset.items || '[]');
  if (existing.length) existing.forEach(addRow); else addRow();

  form.addEventListener('submit', async e => {
    e.preventDefault();
    error.textContent = '';
    if (!form.reportValidity()) return;

    const result = await window.pfSubmitForm(form, error);
    if (result) {
      window.pfCloseDrawer(drawer);
      window.pfToast(result.message);
      const keep = form.querySelector('[name=request_id]') ? location.search : '';
      setTimeout(() => { location.href = location.pathname + keep; }, 900);
    }
  });

  if (drawer.dataset.autoOpen === '1') window.pfOpenDrawer('prDrawer');
})();
