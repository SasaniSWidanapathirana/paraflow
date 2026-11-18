/* New purchase request drawer: item rows (description, quantity, unit price) and the running total. */
(() => {
  'use strict';
  const form = document.getElementById('prForm');
  if (!form) return;
  const drawer = document.getElementById('prDrawer');
  const body = document.getElementById('prItems');
  const tpl = document.getElementById('prItemRow');
  const error = document.getElementById('prError');

  const fmt = n => n.toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const totalEl = document.getElementById('prTotal');
  // Display only: the server recalculates the total from the item rows
  const recalc = () => {
    let total = 0;
    Array.from(body.rows).forEach(row => {
      const qty = parseInt(row.querySelector('[data-k=quantity]').value, 10) || 0;
      const price = parseFloat(row.querySelector('[data-k=unit_price]').value) || 0;
      const line = Math.round(qty * price * 100) / 100;
      total += line;
      row.querySelector('[data-line]').textContent = fmt(line);
    });
    if (totalEl) totalEl.textContent = fmt(total);
  };

  const renumber = () => {
    Array.from(body.rows).forEach((row, i) => {
      row.querySelectorAll('[data-k]').forEach(input => { input.name = `items[${i}][${input.dataset.k}]`; });
      row.querySelector('.icon-x').disabled = body.rows.length === 1;
    });
    recalc();
  };
  body.addEventListener('input', recalc);

  const addRow = (item = null) => {
    body.append(tpl.content.cloneNode(true));
    if (item) {
      const row = body.rows[body.rows.length - 1];
      row.querySelector('[data-k=description]').value = item.description;
      row.querySelector('[data-k=quantity]').value = item.quantity;
      if (item.unit_price !== undefined && item.unit_price !== null && Number(item.unit_price) > 0) {
        row.querySelector('[data-k=unit_price]').value = Number(item.unit_price).toFixed(2);
      }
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
