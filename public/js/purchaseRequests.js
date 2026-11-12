/* New purchase request drawer: item rows, live total, quotation rule and approval route preview. */
(() => {
  'use strict';
  const form = document.getElementById('prForm');
  if (!form) return;
  const drawer = document.getElementById('prDrawer');
  const body = document.getElementById('prItems');
  const tpl = document.getElementById('prItemRow');
  const totalEl = document.getElementById('prTotal');
  const routeEl = document.getElementById('prRoute');
  const category = document.getElementById('prCategory');
  const quoteHint = document.getElementById('prQuoteHint');
  const quotation = document.getElementById('prQuotation');
  const error = document.getElementById('prError');
  const steps = JSON.parse(form.dataset.steps || '[]');
  const fmt = n => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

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
      row.querySelector('[data-k=unit_price]').value = item.unit_price;
    }
    renumber();
    update();
  };

  const conditionMet = (s, amount) => {
    if (!s.field) return true;
    const v = Number(s.value);
    return { '>': amount > v, '>=': amount >= v, '<': amount < v, '<=': amount <= v, '=': amount === v }[s.op] ?? true;
  };

  function quoteThreshold() {
    const opt = category.selectedOptions[0];
    return opt && opt.value && opt.dataset.quote !== '' ? Number(opt.dataset.quote) : null;
  }

  function total() {
    let sum = 0;
    Array.from(body.rows).forEach(row => {
      const q = Number(row.querySelector('[data-k=quantity]').value) || 0;
      const p = Number(row.querySelector('[data-k=unit_price]').value) || 0;
      row.querySelector('.line-total').textContent = fmt(q * p);
      sum += q * p;
    });
    return Math.round(sum * 100) / 100;
  }

  function update() {
    const t = total();
    totalEl.textContent = 'LKR ' + fmt(t);
    const route = steps.filter(s => conditionMet(s, t)).map(s => `${s.name} (${s.role})`);
    routeEl.textContent = route.length ? 'Approval route: ' + route.join(' → ') : '';

    const threshold = quoteThreshold();
    if (!category.value) {
      quoteHint.textContent = 'Choose a category to see whether a quotation is required.';
    } else if (threshold === null) {
      quoteHint.textContent = 'Optional for this category · PDF, JPG, PNG or WebP · Max 5 MB';
    } else if (t > threshold && form.dataset.hasQuote === '1') {
      quoteHint.textContent = `Required above LKR ${fmt(threshold)} · your current quotation is kept unless you upload a new one`;
    } else if (t > threshold) {
      quoteHint.textContent = `Required: total is above LKR ${fmt(threshold)} for this category · Max 5 MB`;
    } else {
      quoteHint.textContent = `Optional until the total is above LKR ${fmt(threshold)} · Max 5 MB`;
    }
  }

  body.addEventListener('input', update);
  body.addEventListener('click', e => {
    if (e.target.closest('.icon-x') && body.rows.length > 1) { e.target.closest('tr').remove(); renumber(); update(); }
  });
  document.getElementById('prAddItem').addEventListener('click', () => addRow());
  category.addEventListener('change', update);
  // Correction form: start from the request's existing items
  const existing = JSON.parse(form.dataset.items || '[]');
  if (existing.length) existing.forEach(addRow); else addRow();

  form.addEventListener('submit', async e => {
    e.preventDefault();
    error.textContent = '';
    if (!form.reportValidity()) return;
    const t = total();
    const threshold = quoteThreshold();
    const file = quotation.files[0];
    if (threshold !== null && t > threshold && !file && form.dataset.hasQuote !== '1') { error.textContent = 'A supplier quotation is required for this amount.'; return; }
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

  if (drawer.dataset.autoOpen === '1') window.pfOpenDrawer('prDrawer');
})();
