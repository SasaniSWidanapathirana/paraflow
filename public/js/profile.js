(() => {
  const page = document.getElementById('profilePage');
  if (!page) return;
  const $ = id => document.getElementById(id);
  const form = $('pfForm'), editBtn = $('pfEdit'), saveBtn = $('pfSave'), cancelBtn = $('pfCancel');
  const fields = [...form.querySelectorAll('[data-editable]')];
  let saved = snapshot();

  function snapshot() { return Object.fromEntries(fields.map(f => [f.name, f.value])); }
  const dirty = () => fields.some(f => f.value !== saved[f.name]);

  function say(text, type) {
    const m = $('pfMsg'); m.textContent = text; m.className = 'pf-msg ' + type; m.hidden = false;
    clearTimeout(say.t); say.t = setTimeout(() => m.hidden = true, 4000);
  }
  function setEditing(on) {
    fields.forEach(f => f.disabled = !on);
    editBtn.disabled = on; cancelBtn.disabled = !on; saveBtn.disabled = true;
    if (on) fields[0].focus();
  }
  function validate() {
    let ok = true;
    fields.forEach(f => {
      const value = f.value.trim();
      const bad = (f.required && !value) || (f.type === 'email' && value && !f.validity.valid) || (f.type === 'tel' && value && !/^\+?[0-9 ()-]{7,20}$/.test(value));
      f.closest('.pf-f').classList.toggle('invalid', bad);
      if (bad) ok = false;
    });
    return ok;
  }
  async function post(data) {
    data.append('csrf_token', page.dataset.csrf);
    const res = await fetch(page.dataset.api, { method: 'POST', body: data, credentials: 'same-origin' });
    return res.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
  }

  editBtn.addEventListener('click', () => setEditing(true));
  form.addEventListener('input', () => { saveBtn.disabled = !dirty(); });
  cancelBtn.addEventListener('click', () => {
    fields.forEach(f => { f.value = saved[f.name]; f.closest('.pf-f').classList.remove('invalid'); });
    setEditing(false);
  });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (!dirty()) return;
    if (!validate()) return say('Please fill in all required fields correctly.', 'err');
    saveBtn.disabled = true;
    const data = new FormData(form); data.append('action', 'update');
    try {
      const r = await post(data);
      if (r.success) { saved = snapshot(); setEditing(false); $('pfFullName').textContent = [$('first_name').value.trim(), $('last_name').value.trim()].join(' '); say(r.message, 'ok'); }
      else { saveBtn.disabled = false; say(r.message, 'err'); }
    } catch { saveBtn.disabled = false; say('Network error. Please try again.', 'err'); }
  });

  // ---- photo ----
  $('pfPhotoBtn').addEventListener('click', () => $('pfPhoto').click());
  $('pfPhoto').addEventListener('change', async e => {
    const file = e.target.files[0]; if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return say('Use a JPG, PNG or WebP image.', 'err');
    if (file.size > 2 * 1024 * 1024) return say('Photo must be 2 MB or smaller.', 'err');
    const data = new FormData(); data.append('action', 'photo'); data.append('photo', file);
    try {
      const r = await post(data);
      if (r.success) {
        const img = $('pfImg'); img.src = r.url + '?t=' + Date.now(); img.hidden = false; $('pfIni')?.remove();
        $('pfPhotoRemove').hidden = false;
        say(r.message, 'ok');
      } else say(r.message, 'err');
    } catch { say('Network error. Please try again.', 'err'); }
    e.target.value = '';
  });
  $('pfPhotoRemove').addEventListener('click', async e => {
    const btn = e.currentTarget;
    if (!confirm('Remove your profile photo?')) return;
    btn.disabled = true;
    const data = new FormData(); data.append('action', 'remove_photo');
    try {
      const r = await post(data);
      if (r.success) {
        const img = $('pfImg'); img.hidden = true; img.removeAttribute('src');
        if (!$('pfIni')) {
          const ini = document.createElement('span'); ini.id = 'pfIni';
          ini.textContent = $('pfAvatar').dataset.initials || '';
          $('pfAvatar').append(ini);
        }
        btn.hidden = true;
        say(r.message, 'ok');
      } else say(r.message, 'err');
    } catch { say('Network error. Please try again.', 'err'); }
    btn.disabled = false;
  });

  // ---- change password: live rule checklist and strength meter ----
  const pwForm = $('pwForm');
  if (pwForm) {
    const cur = $('pwCurrent'), next = $('pwNew'), confirmPw = $('pwConfirm'), meter = $('pwMeter');
    const rules = {
      len:   v => v.length >= 8,
      case:  v => /[a-z]/.test(v) && /[A-Z]/.test(v),
      num:   v => /\d/.test(v),
      diff:  v => v !== '' && v !== cur.value,
      match: v => v !== '' && v === confirmPw.value,
    };
    const check = () => {
      const v = next.value;
      let met = 0;
      Object.entries(rules).forEach(([key, test]) => {
        const ok = test(v);
        pwForm.querySelector(`[data-rule="${key}"]`).classList.toggle('met', ok);
        if (ok) met++;
      });
      const strength = Math.min(met, 4) / 4;
      meter.style.width = (strength * 100) + '%';
      meter.style.background = strength < .5 ? 'var(--red)' : strength < 1 ? 'var(--orange)' : 'var(--green)';
      const strong = ['len', 'case', 'num', 'diff'].every(k => rules[k](v));
      next.setCustomValidity(v && !strong ? 'Your new password does not meet all the requirements.' : '');
      confirmPw.setCustomValidity(confirmPw.value && confirmPw.value !== v ? 'The new passwords do not match.' : '');
    };
    [cur, next, confirmPw].forEach(input => input.addEventListener('input', check));
    $('pwShow').addEventListener('change', e => {
      [cur, next, confirmPw].forEach(input => { input.type = e.target.checked ? 'text' : 'password'; });
    });
    check();

    pwForm.addEventListener('submit', async e => {
      e.preventDefault();
      check();
      if (!pwForm.reportValidity()) return;
      const btn = pwForm.querySelector('[type=submit]');
      btn.disabled = true;
      const data = new FormData(pwForm); data.append('action', 'password');
      try {
        const r = await post(data);
        if (r.success) { pwForm.reset(); check(); say(r.message, 'ok'); }
        else say(r.message, 'err');
      } catch { say('Network error. Please try again.', 'err'); }
      btn.disabled = false;
    });
  }
})();