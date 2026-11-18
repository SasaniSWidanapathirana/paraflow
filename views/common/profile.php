<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/profileModels.php';

$user = require_login();
$p = (new Profile(db()))->find($user['user_id']);
if (!$p) { http_response_code(404); exit('Profile not found'); }
$full = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: $user['full_name'];

$pageTitle = 'My Profile';
$currentPage = 'profile';
$breadcrumb = ['Account', 'My Profile'];
$extraCss = ['profile.css'];
$extraJs = ['profile.js'];
require __DIR__ . '/../components/layout_start.php';
?>
<section class="pf-page" id="profilePage" data-api="<?= e(url('controller/profileController.php')) ?>" data-csrf="<?= e(csrf_token()) ?>" style="padding:0;background:none">
  <div class="pf-card">
    <div class="pf-head">
      <div><h1>My Profile</h1><p>Manage your personal information and contact details.</p></div>
      <button type="button" class="pf-btn pf-btn--outline" id="pfEdit">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>Edit
      </button>
    </div>

    <div class="pf-msg" id="pfMsg" role="status" aria-live="polite" hidden></div>

    <div class="pf-body">
      <aside class="pf-side">
        <div class="pf-avatar" id="pfAvatar" data-initials="<?= e(initials($full)) ?>">
          <?php if ($p['photo']): ?><img id="pfImg" src="<?= e(url('public/uploads/avatars/' . basename($p['photo']))) ?>" alt="Profile photo">
          <?php else: ?><img id="pfImg" hidden alt="Profile photo"><span id="pfIni"><?= e(initials($full)) ?></span><?php endif; ?>
        </div>
        <h2 id="pfFullName"><?= e($full) ?></h2>
        <span class="pf-role"><?= e($p['role']) ?></span>
        <span class="muted"><?= e($user['employee_code']) ?> · <?= e($p['department']) ?></span>
        <button type="button" class="pf-btn pf-btn--outline" id="pfPhotoBtn">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M4 20h16"/></svg>Change Photo
        </button>
        <button type="button" class="pf-btn pf-btn--danger" id="pfPhotoRemove" <?= $p['photo'] ? '' : 'hidden' ?>>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/></svg>Remove Photo
        </button>
        <input type="file" id="pfPhoto" accept="image/jpeg,image/png,image/webp" hidden>
        <p class="pf-hint">JPG, PNG or WebP · Max 2 MB</p>
      </aside>

      <form class="pf-form" id="pfForm" novalidate>
        <h3>Contact Information</h3>
        <div class="pf-grid">
          <div class="pf-f"><label for="first_name">First name <b>*</b></label><input id="first_name" name="first_name" maxlength="50" required data-editable value="<?= e($p['first_name']) ?>" disabled></div>
          <div class="pf-f"><label for="last_name">Last name <b>*</b></label><input id="last_name" name="last_name" maxlength="50" required data-editable value="<?= e($p['last_name']) ?>" disabled></div>

          <div class="pf-f"><label for="email">Email</label><input id="email" type="email" value="<?= e($p['email']) ?>" disabled title="Managed by the Administrator"></div>
          <div class="pf-f"><label for="position">Position</label><input id="position" value="<?= e($p['position']) ?>" disabled title="Managed by the Administrator"></div>

          <div class="pf-f"><label for="department">Department</label><input id="department" value="<?= e($p['department']) ?>" disabled></div>
          <div class="pf-f"><label for="date_of_birth">Date of birth</label><input id="date_of_birth" type="date" name="date_of_birth" max="<?= date('Y-m-d') ?>" data-editable value="<?= e($p['date_of_birth'] ?? '') ?>" disabled></div>

          <div class="pf-f"><label for="sex">Sex</label>
            <select id="sex" name="sex" data-editable disabled>
              <option value="">Select</option>
              <?php foreach (['Male', 'Female', 'Other'] as $s): ?><option<?= ($p['sex'] ?? '') === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
            </select></div>
          <div class="pf-f"><label for="mobile_phone">Mobile phone</label><input id="mobile_phone" type="tel" name="mobile_phone" maxlength="20" data-editable value="<?= e($p['mobile_phone']) ?>" disabled></div>

          <div class="pf-f"><label for="work_phone">Work phone</label><input id="work_phone" type="tel" name="work_phone" maxlength="20" data-editable value="<?= e($p['work_phone']) ?>" disabled></div>
          <div class="pf-f"><label for="hod">Head of Operations</label><input id="hod" value="<?= e($p['head_of_department']) ?>" disabled></div>

          <div class="pf-f"><label for="supervisor">Supervisor</label><input id="supervisor" value="<?= e($p['supervisor']) ?>" disabled></div>
        </div>
        <p class="hint" style="margin-top:14px">Email, position, department and managers are maintained by the Administrator.</p>
      </form>
    </div>

    <div class="pf-foot">
      <button type="button" class="pf-btn pf-btn--ghost" id="pfCancel" disabled>Cancel</button>
      <button type="submit" class="pf-btn pf-btn--primary" id="pfSave" form="pfForm" disabled>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h11l3 3v15H5Z"/><path d="M8 3v6h8V3"/><path d="M8 21v-7h8v7"/></svg>Save Changes
      </button>
    </div>
  </div>

  <form class="pf-card pw-card" id="pwForm" novalidate>
    <div class="pf-head">
      <div><h1 style="font-size:24px">Change Password</h1><p>Use a password you don't use anywhere else. You'll stay signed in on this device.</p></div>
    </div>
    <div class="pw-grid">
      <div class="pf-f"><label for="pwCurrent">Current password <b>*</b></label><input id="pwCurrent" name="current_password" type="password" autocomplete="current-password" required></div>
      <div class="pf-f">
        <label for="pwNew">New password <b>*</b></label>
        <input id="pwNew" name="new_password" type="password" autocomplete="new-password" minlength="8" required>
        <div class="pw-meter" aria-hidden="true"><span id="pwMeter"></span></div>
      </div>
      <div class="pf-f"><label for="pwConfirm">Confirm new password <b>*</b></label><input id="pwConfirm" name="confirm_password" type="password" autocomplete="new-password" required></div>
    </div>
    <ul class="pw-rules" id="pwRules">
      <li data-rule="len">At least 8 characters</li>
      <li data-rule="case">Upper and lower case letters</li>
      <li data-rule="num">A number</li>
      <li data-rule="diff">Different from the current password</li>
      <li data-rule="match">Both new passwords match</li>
    </ul>
    <div class="pf-foot" style="margin-top:18px">
      <label class="switch" style="margin-right:auto"><input type="checkbox" id="pwShow"><span class="switch-track" aria-hidden="true"></span><span class="switch-text">Show passwords</span></label>
      <button type="submit" class="pf-btn pf-btn--primary">Update password</button>
    </div>
  </form>
</section>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
