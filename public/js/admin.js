/* Administrator screens: fill edit drawers from the clicked row. */
(() => {
  'use strict';
  const set = (id, value) => { const el = document.getElementById(id); if (el) el.value = value ?? ''; };

  // Users: Add vs Edit
  document.addEventListener('click', e => {
    const btn = e.target.closest('[data-drawer-open="userDrawer"]');
    if (!btn) return;
    const form = document.getElementById('userForm');
    form.reset();
    const data = btn.dataset.user ? JSON.parse(btn.dataset.user) : null;
    document.getElementById('userDrawerTitle').textContent = data ? `Edit ${data.name}` : 'Add User';
    document.getElementById('uPasswordField').hidden = !!data;
    document.getElementById('uPassword').required = !data;
    if (data) {
      set('uCode', data.code); set('uName', data.name); set('uEmail', data.email);
      set('uRole', data.role); set('uDept', data.dept); set('uPosition', data.position);
      document.getElementById('uActive').checked = data.active === 1;
    }
  }, true);

  // Workflow step / category / rule editors: copy data-* JSON into the matching drawer form
  document.addEventListener('click', e => {
    const btn = e.target.closest('[data-fill]');
    if (!btn) return;
    const data = JSON.parse(btn.dataset.fill);
    Object.entries(data).forEach(([id, value]) => {
      const el = document.getElementById(id);
      if (!el) return;
      if (el.type === 'checkbox') el.checked = !!Number(value);
      else if (el.tagName === 'H2') el.textContent = value;
      else el.value = value ?? '';
    });
  }, true);

  // Workflow step editor: show condition inputs only when a condition is used
  const cond = document.getElementById('sCondition');
  const condFields = document.getElementById('sConditionFields');
  const sync = () => { if (cond && condFields) condFields.hidden = cond.value === ''; };
  cond?.addEventListener('change', sync);
  document.addEventListener('drawer:open', sync, true);
  document.getElementById('stepDrawer')?.addEventListener('drawer:open', sync);
})();
