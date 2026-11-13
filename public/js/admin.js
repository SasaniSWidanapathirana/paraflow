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
    // Only one Head of Operations: lock that option unless this is the current head
    const roleSel = document.getElementById('uRole');
    const headId = Number(roleSel.dataset.headId) || 0;
    const headOpt = roleSel.querySelector(`option[value="${roleSel.dataset.headRole}"]`);
    if (headOpt) {
      const locked = headId !== 0 && (!data || data.role !== Number(roleSel.dataset.headRole));
      headOpt.disabled = locked;
      headOpt.textContent = headOpt.textContent.replace(/ \(already assigned\)$/, '') + (locked ? ' (already assigned)' : '');
    }
    // Only one Administrator: same rule
    const adminId = Number(roleSel.dataset.adminId) || 0;
    const adminOpt = roleSel.querySelector(`option[value="${roleSel.dataset.adminRole}"]`);
    if (adminOpt) {
      const lockedAdmin = adminId !== 0 && (!data || data.role !== Number(roleSel.dataset.adminRole));
      adminOpt.disabled = lockedAdmin;
      adminOpt.textContent = adminOpt.textContent.replace(/ \(already assigned\)$/, '') + (lockedAdmin ? ' (already assigned)' : '');
    }
    set('uCode', data ? data.code : (roleSel.dataset.nextCode || ''));
    set('uId', data ? data.id : '');
    document.getElementById('userError').textContent = '';
    if (data) {
      set('uCode', data.code); set('uName', data.name); set('uEmail', data.email);
      set('uRole', data.role); set('uDept', data.dept); set('uPosition', data.position);
      document.getElementById('uActive').checked = data.active === 1;
    }
  }, true);

  // Users: save (add or edit) through controller/userController.php
  const userForm = document.getElementById('userForm');
  userForm?.addEventListener('submit', async e => {
    e.preventDefault();
    if (!userForm.reportValidity()) return;
    const result = await window.pfSubmitForm(userForm, document.getElementById('userError'));
    if (result) {
      window.pfCloseDrawer(document.getElementById('userDrawer'));
      window.pfToast(result.message);
      setTimeout(() => location.reload(), 800);
    } else {
      window.pfToast(document.getElementById('userError').textContent || 'Could not save the user.', true);
    }
  });

  // Users: activate / deactivate
  document.addEventListener('click', async e => {
    const btn = e.target.closest('[data-user-toggle]');
    if (!btn) return;
    const u = JSON.parse(btn.dataset.userToggle);
    if (!confirm(`${u.active ? 'Deactivate' : 'Reactivate'} ${u.name}?`)) return;
    btn.disabled = true;
    try {
      const body = new FormData();
      body.append('op', 'toggle');
      body.append('user_id', u.id);
      body.append('csrf_token', window.pfCsrf());
      const res = await fetch(userForm.getAttribute('action'), { method: 'POST', body, credentials: 'same-origin' });
      const out = await res.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
      if (!res.ok || !out.success) throw new Error(out.message || 'Could not update the user.');
      window.pfToast(out.message);
      setTimeout(() => location.reload(), 800);
    } catch (err) {
      window.pfToast(err.message, true);
      btn.disabled = false;
    }
  });

  // Purchase category: save through controller/categoryController.php
  const catForm = document.getElementById('catForm');
  catForm?.addEventListener('submit', async e => {
    e.preventDefault();
    const errorEl = document.getElementById('catError');
    if (!catForm.reportValidity()) return;
    const result = await window.pfSubmitForm(catForm, errorEl);
    if (result) {
      window.pfCloseDrawer(document.getElementById('catDrawer'));
      window.pfToast(result.message);
      setTimeout(() => location.reload(), 800);
    } else {
      window.pfToast(errorEl?.textContent || 'Could not save the category.', true);
    }
  });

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
