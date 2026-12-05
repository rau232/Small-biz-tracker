<?php
/**
 * Shared "my account" handler + form (profile name + change password).
 * Included by admin/settings.php and staff/account.php (both already did require_login).
 */
function handle_account_post(): void {
    $me = current_user();
    $a = $_POST['action'] ?? '';
    if ($a === 'profile') {
        $name = trim($_POST['full_name'] ?? '');
        if ($name === '') flash('error', 'Full name is required.');
        else { db_exec('UPDATE users SET full_name = ? WHERE id = ?', [$name, (int) $me['id']]); log_activity('profile_edit', 'Updated own profile'); flash('success', 'Account information saved.'); }
    } elseif ($a === 'password') {
        $row = db_one('SELECT password_hash FROM users WHERE id = ?', [(int) $me['id']]);
        $cur = $_POST['current'] ?? ''; $new = $_POST['new'] ?? ''; $conf = $_POST['confirm'] ?? '';
        if (!password_verify($cur, $row['password_hash'])) flash('error', 'Current password is incorrect.');
        elseif (strlen($new) < 6) flash('error', 'New password must be at least 6 characters.');
        elseif ($new !== $conf) flash('error', 'New password and confirmation do not match.');
        else { db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), (int) $me['id']]); log_activity('password_change', 'Changed own password'); flash('success', 'Password changed.'); }
    }
}
function render_account_forms(): void {
    $me = current_user(); ?>
    <div class="card mb-3"><div class="card-header">Account information</div><div class="card-body">
      <form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
        <div class="col-md-6"><label class="form-label">Full name</label><input class="form-control" name="full_name" value="<?= e($me['full_name']) ?>" required maxlength="100"></div>
        <div class="col-md-6"><label class="form-label">Username</label><input class="form-control" value="<?= e($me['username']) ?>" disabled><div class="form-text">Ask the owner to change your username.</div></div>
        <div class="col-12"><button class="btn btn-success">Save information</button></div></form></div></div>
    <div class="card"><div class="card-header">Change password</div><div class="card-body">
      <form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="col-md-4"><label class="form-label">Current password</label><input type="password" class="form-control" name="current" required></div>
        <div class="col-md-4"><label class="form-label">New password</label><input type="password" class="form-control" name="new" minlength="6" required></div>
        <div class="col-md-4"><label class="form-label">Confirm new password</label><input type="password" class="form-control" name="confirm" minlength="6" required></div>
        <div class="col-12"><button class="btn btn-success">Change password</button></div></form></div></div>
<?php }
