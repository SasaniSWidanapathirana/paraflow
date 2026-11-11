<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../models/AdminModel.php';

$user = require_login([ROLE_ADMIN]);
$am = new AdminModel(db());
$users = $am->users();
$roles = $am->roles();
$departments = $am->departments();

$pageTitle = 'Users & Roles';
$currentPage = 'users';
$breadcrumb = ['Administration', 'Users & Roles'];
$extraJs = ['admin.js'];
require __DIR__ . '/../components/layout_start.php';
?>
<div class="page-head">
    <div>
        <h1>Users &amp; Roles</h1>
        <p>Create accounts, assign roles and departments, and deactivate users who leave. Deactivated users cannot sign in, but their past requests and decisions stay on record.</p>
    </div>
    <div class="actions">
        <button type="button" class="btn btn--primary" data-drawer-open="userDrawer" data-user-new>
            <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>Add user
        </button>
    </div>
</div>

<div class="kpis">
    <?php foreach ($roles as $r): ?>
        <div class="kpi <?= ['', '', 'kpi--blue', 'kpi--orange', 'kpi--green', 'kpi--red'][(int)$r['role_id']] ?? '' ?>">
            <div class="kpi-icon"><?= e(initials($r['role_name'])) ?></div>
            <div><strong><?= (int)$r['user_count'] ?></strong><span><?= e($r['role_name']) ?></span><span class="sub muted" style="display:block;font-size:11px"><?= e($r['description']) ?></span></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="panel">
    <div class="toolbar filter-search-toolbar">
        <label class="search-box"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><input type="search" data-search="users" placeholder="Search name, email, code..." aria-label="Search users"></label>
    </div>
    <div class="filter-bar">
        <div class="filter-main">
            <span class="filter-label">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16l-6.5 7.3v5.2l-3 1.5v-6.7L4 5Z"/></svg>
                <span>Filter by role</span>
            </span>
            <span class="filter-divider" aria-hidden="true"></span>
            <div class="chips" data-filter="users" data-field="role" role="group" aria-label="Filter by role">
                <button type="button" class="chip" data-value="" aria-pressed="true">All<em><?= count($users) ?></em></button>
                <?php foreach ($roles as $r): ?>
                    <button type="button" class="chip" data-value="<?= e($r['role_name']) ?>" aria-pressed="false"><?= e($r['role_name']) ?><em><?= (int)$r['user_count'] ?></em></button>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-actions">
            <span class="filter-count" data-count="users" data-count-format="results" aria-live="polite"></span>
            <span class="filter-divider" aria-hidden="true"></span>
            <button type="button" class="filter-clear" data-clear-filters="users">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 1 0 2 5.3"/><path d="M20 4v7h-7"/></svg>
                <span>Clear filters</span>
            </button>
        </div>
    </div>
    <div class="dt-wrap">
        <table class="dt" data-table="users">
            <thead><tr>
                <th data-sort="code">Code</th><th data-sort="name">Name</th><th>Email</th><th data-sort="role">Role</th>
                <th data-sort="dept">Department</th><th>Position</th><th>Status</th><th>Actions</th>
            </tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr data-role="<?= e($u['role_name']) ?>" data-code="<?= e($u['employee_code']) ?>" data-name="<?= e($u['full_name']) ?>" data-dept="<?= e($u['department_name']) ?>">
                    <td class="ref"><?= e($u['employee_code']) ?></td>
                    <td><span class="name-cell"><?= avatar_html($u) ?><span class="name-cell__text"><?= e($u['full_name']) ?></span></span></td>
                    <td><?= e($u['email']) ?></td>
                    <td><span class="pill"><?= e($u['role_name']) ?></span></td>
                    <td><?= e($u['department_name']) ?></td>
                    <td><?= e($u['position'] ?? '—') ?></td>
                    <td><span class="badge <?= (int)$u['is_active'] ? 'approved' : 'neutral' ?>"><?= (int)$u['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                    <td class="nowrap">
                        <button type="button" class="btn btn--outline btn--sm" data-drawer-open="userDrawer"
                                data-user='<?= e(json_encode(['code' => $u['employee_code'], 'name' => $u['full_name'], 'email' => $u['email'], 'role' => (int)$u['role_id'], 'dept' => (int)$u['department_id'], 'position' => $u['position'], 'active' => (int)$u['is_active']])) ?>'>Edit</button>
                        <?php if ((int)$u['user_id'] !== $user['user_id']): ?>
                            <button type="button" class="btn btn--ghost btn--sm" data-pending="<?= (int)$u['is_active'] ? 'Deactivating' : 'Reactivating' ?> <?= e($u['full_name']) ?>"><?= (int)$u['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" data-empty="users" hidden>No users match.</div>
    <div class="dt-foot"><span data-count="users"></span><span>Users are never deleted, only deactivated, to keep the audit trail intact</span></div>
</div>

<div class="panel">
    <div class="panel-head">Departments</div>
    <div class="dt-wrap">
        <table class="dt">
            <thead><tr><th>Department</th><th class="num">Users</th><th>Head of Operations</th></tr></thead>
            <tbody>
            <?php foreach ($departments as $d):
                $heads = array_filter($users, fn($u) => (int)$u['department_id'] === (int)$d['department_id'] && (int)$u['role_id'] === ROLE_HEAD); ?>
                <tr><td><?= e($d['department_name']) ?></td><td class="num"><?= (int)$d['user_count'] ?></td>
                    <td><?= $heads ? e(implode(', ', array_column($heads, 'full_name'))) : '<span class="pill pill--orange">No head assigned — purchase requests from this department cannot be reviewed</span>' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / edit user drawer -->
<div class="mc-drawer-backdrop" data-backdrop-for="userDrawer" hidden></div>
<aside class="mc-drawer" id="userDrawer" role="dialog" aria-modal="true" aria-labelledby="userDrawerTitle" hidden>
    <div class="mc-drawer__header">
        <h2 id="userDrawerTitle">Add User</h2>
        <button type="button" class="mc-drawer__close" data-drawer-close aria-label="Close">&times;</button>
    </div>
    <form id="userForm" class="mc-drawer__body" data-pending="Saving the user account">
        <div class="mc-drawer__field"><label for="uCode">Employee code</label><input class="mc-drawer__input" id="uCode" name="employee_code" maxlength="20" required></div>
        <div class="mc-drawer__field"><label for="uName">Full name</label><input class="mc-drawer__input" id="uName" name="full_name" maxlength="120" required></div>
        <div class="mc-drawer__field"><label for="uEmail">Email</label><input class="mc-drawer__input" id="uEmail" name="email" type="email" maxlength="150" required></div>
        <div class="mc-drawer__field"><label for="uRole">Role</label>
            <select class="mc-drawer__input" id="uRole" name="role_id" required>
                <?php foreach ($roles as $r): ?><option value="<?= (int)$r['role_id'] ?>"><?= e($r['role_name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="mc-drawer__field"><label for="uDept">Department</label>
            <select class="mc-drawer__input" id="uDept" name="department_id" required>
                <?php foreach ($departments as $d): ?><option value="<?= (int)$d['department_id'] ?>"><?= e($d['department_name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="mc-drawer__field"><label for="uPosition">Position</label><input class="mc-drawer__input" id="uPosition" name="position" maxlength="100"></div>
        <div class="mc-drawer__field" id="uPasswordField"><label for="uPassword">Temporary password</label>
            <input class="mc-drawer__input" id="uPassword" name="password" type="password" minlength="8" autocomplete="new-password">
            <p class="mc-drawer__hint">At least 8 characters. Stored only as a secure hash. The user should change it after first sign-in.</p>
        </div>
        <div class="mc-drawer__field"><label><input type="checkbox" id="uActive" name="is_active" checked> Account active</label></div>
    </form>
    <div class="mc-drawer__footer">
        <button class="mc-drawer__submit" type="submit" form="userForm">Save user</button>
        <button class="mc-drawer__cancel" type="button" data-drawer-close>Cancel</button>
    </div>
</aside>
<?php require __DIR__ . '/../components/layout_end.php'; ?>
