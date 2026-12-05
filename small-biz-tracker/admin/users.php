<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('admin');
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['action'] ?? ''; $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($a === 'save') {
            $name = trim($_POST['full_name'] ?? ''); $uname = strtolower(trim($_POST['username'] ?? '')); $pw = $_POST['password'] ?? '';
            $errs = [];
            if ($name === '') $errs[] = 'Full name is required.';
            if (!preg_match('/^[a-z0-9._-]{3,30}$/', $uname)) $errs[] = 'Username must be 3-30 letters/numbers (a-z, 0-9, . _ -).';
            if (db_one('SELECT id FROM users WHERE username = ? AND id <> ?', [$uname, $id])) $errs[] = 'That username is already taken.';
            if (!$id && strlen($pw) < 6) $errs[] = 'Password must be at least 6 characters.';
            if ($errs) { flash('error', implode(' ', $errs)); }
            elseif ($id) {
                $u = db_one('SELECT role FROM users WHERE id = ?', [$id]);
                if ($u) { db_exec('UPDATE users SET full_name = ?, username = ? WHERE id = ?', [$name, $uname, $id]); log_activity('user_edit', "Edited user $uname"); flash('success', 'User updated.'); }
            } else {
                db_exec('INSERT INTO users (full_name, username, password_hash, role) VALUES (?,?,?,?)', [$name, $uname, password_hash($pw, PASSWORD_DEFAULT), 'staff']);
                log_activity('user_add', "Created staff $uname"); flash('success', "Staff account \"$uname\" created.");
            }
        } elseif ($a === 'permissions') {
            $target = db_one("SELECT id, full_name FROM users WHERE id = ? AND role = 'staff'", [$id]);
            if (!$target) throw new RuntimeException('Staff account not found.');
            $keys = array_keys(staff_module_defaults());
            $allowed = $_POST['permissions'] ?? [];
            db()->begin_transaction();
            foreach ($keys as $key) {
                $value = isset($allowed[$key]) ? 1 : 0;
                db_exec('INSERT INTO staff_permissions (user_id, module_key, is_allowed, changed_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE is_allowed = VALUES(is_allowed), changed_by = VALUES(changed_by)',
                    [$id, $key, $value, (int) $me['id']]);
            }
            log_activity('staff_permissions', 'Updated feature access for ' . $target['full_name']);
            db()->commit();
            flash('success', 'Feature access updated for ' . $target['full_name'] . '.');
        } elseif ($a === 'toggle') {
            if ($id === (int) $me['id']) flash('error', 'You cannot deactivate your own account.');
            else { db_exec('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$id]); log_activity('user_toggle', "User ID $id"); flash('success', 'Account status changed.'); }
        } elseif ($a === 'reset') {
            $pw = $_POST['password'] ?? '';
            if (strlen($pw) < 6) flash('error', 'New password must be at least 6 characters.');
            else { db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]); log_activity('password_reset', "User ID $id"); flash('success', 'Password reset. Tell the staff member their new password.'); }
        }
    } catch (Throwable $ex) {
        try { db()->rollback(); } catch (Throwable $ignored) {}
        flash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'Database error. Nothing was saved.');
    }
    redirect($_SERVER['REQUEST_URI']);
}

$users = db_all('SELECT u.*, (SELECT COUNT(*) FROM sales WHERE user_id = u.id) tx, (SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE user_id = u.id) amt FROM users u ORDER BY u.role, u.full_name');
$staffPermissionMap = [];
foreach ($users as $u) if ($u['role'] === 'staff') $staffPermissionMap[(int) $u['id']] = staff_module_permissions((int) $u['id']);
$logUser = (int) ($_GET['log_user'] ?? 0);
$lw = $logUser ? 'WHERE l.user_id = ?' : ''; $lp = $logUser ? [$logUser] : [];
$logTotal = (int) db_val("SELECT COUNT(*) FROM activity_logs l $lw", $lp);
[$off, $per, $page, $pages] = paginate($logTotal, 10);
$logs = db_all("SELECT l.*, u.full_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id $lw ORDER BY l.created_at DESC, l.id DESC LIMIT $per OFFSET $off", $lp);

$pageTitle = 'User Management'; $active = 'users';
require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3">
  <div class="card-header d-flex justify-content-between align-items-center"><span>Accounts</span>
    <button class="btn btn-sm btn-success" onclick="openUser()"><i class="bi bi-person-plus"></i> Add staff</button></div>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Last login</th><th class="text-end">Transactions</th><th class="text-end">Actions</th></tr></thead><tbody>
    <?php foreach ($users as $u): ?>
      <tr><td class="fw-semibold"><?= e($u['full_name']) ?></td><td><?= e($u['username']) ?></td>
        <td><span class="badge text-bg-<?= $u['role'] === 'admin' ? 'dark' : 'info' ?>"><?= $u['role'] === 'admin' ? 'Admin' : 'Staff' ?></span></td>
        <td><?= $u['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Deactivated</span>' ?></td>
        <td class="small"><?= dt($u['last_login']) ?></td><td class="text-end"><?= (int) $u['tx'] ?> (<?= peso($u['amt']) ?>)</td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-outline-primary" title="Edit" onclick='openUser(<?= json_encode(['id' => $u['id'], 'full_name' => $u['full_name'], 'username' => $u['username']], JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
          <?php if ($u['role'] === 'staff'): ?><button class="btn btn-sm btn-outline-success" title="Feature access" onclick='openPermissions(<?= (int) $u['id'] ?>, <?= json_encode($u['full_name'], JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>, <?= json_encode($staffPermissionMap[(int) $u['id']], JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="bi bi-toggles"></i></button><?php endif; ?>
          <button class="btn btn-sm btn-outline-warning" title="Reset password" onclick="openReset(<?= (int) $u['id'] ?>, '<?= e(addslashes($u['username'])) ?>')"><i class="bi bi-key"></i></button>
          <?php if ((int) $u['id'] !== (int) $me['id']): ?>
          <form method="post" class="d-inline" data-confirm="<?= $u['is_active'] ? 'Deactivate this account? They will be logged out and cannot sign in.' : 'Reactivate this account?' ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $u['id'] ?>">
            <button class="btn btn-sm btn-outline-<?= $u['is_active'] ? 'danger' : 'success' ?>" title="<?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>"><i class="bi bi-<?= $u['is_active'] ? 'person-x' : 'person-check' ?>"></i></button></form>
          <?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</div>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2"><span>User activity log</span>
    <form method="get" class="d-flex gap-2"><select name="log_user" class="form-select form-select-sm" onchange="this.form.submit()"><option value="0">All users</option>
      <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $logUser == $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></form></div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th></tr></thead><tbody>
    <?php foreach ($logs as $l): ?><tr><td class="text-nowrap"><?= dt($l['created_at']) ?></td><td><?= e($l['full_name'] ?? '-') ?></td><td><code><?= e($l['action']) ?></code></td><td class="small"><?= e($l['details']) ?></td></tr><?php endforeach;
    if (!$logs): ?><tr><td colspan="4" class="text-center text-muted py-3">No activity.</td></tr><?php endif; ?>
  </tbody></table></div>
  <div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div>
</div>

<div class="modal fade" id="userModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="u_id" value="0">
  <div class="modal-header"><h5 class="modal-title" id="u_title">Add staff account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-12"><label class="form-label">Full name *</label><input class="form-control" name="full_name" id="u_name" required maxlength="100"></div>
    <div class="col-12"><label class="form-label">Username *</label><input class="form-control" name="username" id="u_uname" required maxlength="30" autocomplete="off"></div>
    <div class="col-12" id="u_pwwrap"><label class="form-label">Password * <small class="text-muted">(min 6 characters)</small></label><input type="text" class="form-control" name="password" id="u_pw" minlength="6" autocomplete="off"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Save</button></div>
</form></div></div>
<div class="modal fade" id="resetModal" tabindex="-1"><div class="modal-dialog modal-sm"><form method="post" class="modal-content">
  <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" id="r_id">
  <div class="modal-header"><h5 class="modal-title">Reset password</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><p class="small mb-2">New password for <strong id="r_name"></strong>:</p><input type="text" class="form-control" name="password" minlength="6" required autocomplete="off"></div>
  <div class="modal-footer"><button class="btn btn-warning">Reset</button></div>
</form></div></div>
<div class="modal fade" id="permissionsModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_field() ?><input type="hidden" name="action" value="permissions"><input type="hidden" name="id" id="perm_user_id">
  <div class="modal-header"><h5 class="modal-title">Feature access for <span id="perm_user_name"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <p class="small text-muted">Choose which modules this staff account can open. Inventory access here allows restocking; stock deductions and cost changes stay admin-only.</p>
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="permissions[pos]" id="perm_pos"><label class="form-check-label" for="perm_pos">Point of Sale</label></div>
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="permissions[products]" id="perm_products"><label class="form-check-label" for="perm_products">Products &amp; Stock</label></div>
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="permissions[inventory_restock]" id="perm_inventory_restock"><label class="form-check-label" for="perm_inventory_restock">Inventory and restock</label></div>
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="permissions[transactions]" id="perm_transactions"><label class="form-check-label" for="perm_transactions">My Transactions and receipts</label></div>
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="permissions[debts]" id="perm_debts"><label class="form-check-label" for="perm_debts">Customer Debts and payments</label></div>
    <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="permissions[expenses]" id="perm_expenses"><label class="form-check-label" for="perm_expenses">Expenses (own records only)</label></div>
    <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="permissions[reports]" id="perm_reports"><label class="form-check-label" for="perm_reports">Reports &amp; Analytics (store-wide)</label></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Save access</button></div>
</form></div></div>
<?php
$extraScripts = <<<'JS'
<script>
function openUser(u) {
  document.getElementById('u_title').textContent = u ? 'Edit account' : 'Add staff account';
  document.getElementById('u_id').value = u ? u.id : 0;
  document.getElementById('u_name').value = u ? u.full_name : '';
  document.getElementById('u_uname').value = u ? u.username : '';
  document.getElementById('u_pwwrap').style.display = u ? 'none' : '';
  document.getElementById('u_pw').required = !u; document.getElementById('u_pw').value = '';
  new bootstrap.Modal(document.getElementById('userModal')).show();
}
function openReset(id, name) {
  document.getElementById('r_id').value = id; document.getElementById('r_name').textContent = name;
  new bootstrap.Modal(document.getElementById('resetModal')).show();
}
function openPermissions(id, name, permissions) {
  document.getElementById('perm_user_id').value = id;
  document.getElementById('perm_user_name').textContent = name;
  Object.keys(permissions).forEach(function (key) {
    var input = document.getElementById('perm_' + key);
    if (input) input.checked = !!permissions[key];
  });
  new bootstrap.Modal(document.getElementById('permissionsModal')).show();
}
</script>
JS;
require __DIR__ . '/../includes/footer.php'; ?>
