/* ParaFlow shared page behaviour: sidebar, tables, drawers, toasts. */
(() => {
  'use strict';
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  /* ---------- toast ---------- */
  const toastEl = $('#toast');
  let toastTimer;
  window.pfToast = (message, isError = false) => {
    if (!toastEl) return alert(message);
    toastEl.textContent = message;
    toastEl.classList.toggle('err', isError);
    toastEl.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toastEl.hidden = true; }, 4200);
  };
  window.pfCsrf = () => $('meta[name="csrf-token"]')?.content || '';

  /* ---------- sidebar ---------- */
  $('#sidebarToggle')?.addEventListener('click', () => $('.app')?.classList.toggle('collapsed'));
  const menuSearch = $('#menuSearch');
  menuSearch?.addEventListener('input', () => {
    const q = menuSearch.value.trim().toLowerCase();
    $$('.menu-item, .fav-link').forEach(a => a.classList.toggle('is-hidden', q !== '' && !a.textContent.toLowerCase().includes(q)));
  });
  document.addEventListener('keydown', e => {
    if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
      e.preventDefault();
      menuSearch?.focus();
    }
  });

  /* ---------- clickable rows ---------- */
  document.addEventListener('click', e => {
    const row = e.target.closest('tr[data-href]');
    if (row && !e.target.closest('a, button, form, input, select')) location.href = row.dataset.href;
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Enter' && e.target.matches('tr[data-href]')) location.href = e.target.dataset.href;
  });

  /* ---------- tables: search, chip filter, sort ----------
     <table data-table="x">, <input data-search="x">, <div data-filter="x" data-field="status"> chips,
     rows carry data-search-text and data-<field>; sortable <th data-sort="key" data-type="num|text">,
     cells carry data-<key> on the row. */
  $$('table[data-table]').forEach(table => {
    const name = table.dataset.table;
    const body = table.tBodies[0];
    const rows = () => Array.from(body.rows).filter(r => !r.classList.contains('no-filter'));
    const search = $(`[data-search="${name}"]`);
    const filters = $$(`[data-filter="${name}"]`);
    const empty = $(`[data-empty="${name}"]`);
    const counts = $$(`[data-count="${name}"]`);

    const apply = () => {
      const q = (search?.value || '').trim().toLowerCase();
      let shown = 0;
      rows().forEach(row => {
        let ok = !q || (row.dataset.searchText || row.textContent).toLowerCase().includes(q);
        filters.forEach(group => {
          const active = $('[aria-pressed="true"]', group);
          const value = active?.dataset.value || '';
          if (ok && value) ok = (row.dataset[group.dataset.field] || '') === value;
        });
        row.hidden = !ok;
        if (ok) shown++;
      });
      if (empty) empty.hidden = shown !== 0;
      counts.forEach(count => {
        count.textContent = count.dataset.countFormat === 'results'
          ? `${shown} result${shown === 1 ? '' : 's'}`
          : `${shown} of ${rows().length} shown`;
      });
    };

    search?.addEventListener('input', apply);
    filters.forEach(group => group.addEventListener('click', e => {
      const chip = e.target.closest('.chip');
      if (!chip) return;
      $$('.chip', group).forEach(c => c.setAttribute('aria-pressed', String(c === chip)));
      apply();
    }));
    $$(`[data-clear-filters="${name}"]`).forEach(button => button.addEventListener('click', () => {
      if (search) search.value = '';
      filters.forEach(group => {
        $$('.chip', group).forEach(chip => chip.setAttribute('aria-pressed', String(chip.dataset.value === '')));
      });
      apply();
    }));

    $$('th[data-sort]', table).forEach(th => th.addEventListener('click', () => {
      const key = th.dataset.sort;
      const dir = th.dataset.dir === 'asc' ? 'desc' : 'asc';
      $$('th[data-sort]', table).forEach(h => delete h.dataset.dir);
      th.dataset.dir = dir;
      const numeric = th.dataset.type === 'num';
      const sorted = rows().sort((a, b) => {
        const x = a.dataset[key] ?? '', y = b.dataset[key] ?? '';
        const cmp = numeric ? Number(x) - Number(y) : x.localeCompare(y, undefined, { numeric: true });
        return dir === 'asc' ? cmp : -cmp;
      });
      body.append(...sorted);
    }));
    apply();
  });

  /* ---------- drawers ----------
     Button: data-drawer-open="drawerId". Drawer: <aside class="mc-drawer" id="drawerId">,
     backdrop: <div class="mc-drawer-backdrop" data-backdrop-for="drawerId">. */
  let lastFocus = null;
  const backdropFor = id => $(`[data-backdrop-for="${id}"]`);
  window.pfOpenDrawer = id => {
    const drawer = document.getElementById(id);
    if (!drawer) return;
    lastFocus = document.activeElement;
    const backdrop = backdropFor(id);
    if (backdrop) backdrop.hidden = false;
    drawer.hidden = false;
    document.body.classList.add('mc-drawer-open');
    requestAnimationFrame(() => { backdrop?.classList.add('is-visible'); drawer.classList.add('is-open'); });
    setTimeout(() => $('input:not([type=hidden]):not([disabled]), select, textarea', drawer)?.focus(), 120);
    drawer.dispatchEvent(new CustomEvent('drawer:open'));
  };
  window.pfCloseDrawer = drawer => {
    if (!drawer || drawer.hidden) return;
    const backdrop = backdropFor(drawer.id);
    drawer.classList.remove('is-open');
    backdrop?.classList.remove('is-visible');
    document.body.classList.remove('mc-drawer-open');
    setTimeout(() => { drawer.hidden = true; if (backdrop) backdrop.hidden = true; lastFocus?.focus?.(); }, 260);
  };
  document.addEventListener('click', e => {
    const opener = e.target.closest('[data-drawer-open]');
    if (opener) { e.preventDefault(); window.pfOpenDrawer(opener.dataset.drawerOpen); return; }
    if (e.target.closest('[data-drawer-close]')) window.pfCloseDrawer(e.target.closest('.mc-drawer'));
    const backdrop = e.target.closest('[data-backdrop-for]');
    if (backdrop) window.pfCloseDrawer(document.getElementById(backdrop.dataset.backdropFor));
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') $$('.mc-drawer.is-open').forEach(d => window.pfCloseDrawer(d));
  });

  /* ---------- file pickers inside drawers ---------- */
  $$('[data-file-picker]').forEach(picker => {
    const input = $('input[type=file]', picker);
    const label = $('[data-file-name]', picker);
    $('button', picker)?.addEventListener('click', () => input.click());
    input?.addEventListener('change', () => { label.textContent = input.files[0]?.name || 'No file selected'; });
  });

  /* ---------- confirm before submitting ---------- */
  document.addEventListener('submit', e => {
    const msg = e.target.dataset.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
  }, true);

  /* ---------- screens whose save operation is not built yet ----------
     Forms with data-pending are not saved yet: they only check required fields and close their drawer. */
  document.addEventListener('submit', e => {
    const form = e.target;
    if (!form.matches('[data-pending]')) return;
    e.preventDefault();
    if (!form.reportValidity()) return;
    const drawer = form.closest('.mc-drawer');
    if (drawer) window.pfCloseDrawer(drawer);
  });

  /* ---------- shared AJAX form submit for request forms ---------- */
  window.pfSubmitForm = async (form, errorEl) => {
    errorEl.textContent = '';
    const submit = $('[type=submit]', form) || $(`[form="${form.id}"]`);
    if (submit) submit.disabled = true;
    try {
      const data = new FormData(form);
      data.append('csrf_token', window.pfCsrf());
      const res = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' });
      const body = await res.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
      if (!res.ok || !body.success) throw new Error(body.message || 'Submission failed.');
      return body;
    } catch (err) {
      errorEl.textContent = err.message || 'Submission failed. Please try again.';
      return null;
    } finally {
      if (submit) submit.disabled = false;
    }
  };
})();
