<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}
function is_logged_in(): bool { return isset($_SESSION['user']); }
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }

function staff_module_defaults(): array {
    return ['pos' => true, 'products' => true, 'inventory_restock' => false, 'transactions' => true, 'debts' => true, 'expenses' => false, 'reports' => false];
}

function staff_module_permissions(int $userId): array {
    $permissions = staff_module_defaults();
    foreach (db_all('SELECT module_key, is_allowed FROM staff_permissions WHERE user_id = ?', [$userId]) as $row) {
        if (array_key_exists($row['module_key'], $permissions)) $permissions[$row['module_key']] = (bool) $row['is_allowed'];
    }
    return $permissions;
}

function can_access_module(string $module): bool {
    $user = current_user();
    if (!$user) return false;
    if ($user['role'] === 'admin') return true;
    $permissions = staff_module_permissions((int) $user['id']);
    return $permissions[$module] ?? false;
}

function require_module(string $module): void {
    require_login();
    if (can_access_module($module)) return;
    http_response_code(403);
    $home = home_for(current_user()['role']);
    die('<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="' . BASE_URL . '/assets/vendor/bootstrap/bootstrap.min.css">'
      . '<div class="container py-5 text-center"><h1 class="display-5">403 - Module access disabled</h1>'
      . '<p class="lead">Your account does not have permission to open this feature. Contact the store owner.</p>'
      . '<a class="btn btn-success" href="' . $home . '">Back to my dashboard</a></div>');
}

function home_for(string $role): string {
    return BASE_URL . ($role === 'admin' ? '/admin/dashboard.php' : '/staff/dashboard.php');
}

/** Server-side authorization. Re-checks the account in the DB on every request. */
function require_login(?string $role = null): void {
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    $u = db_one('SELECT id, full_name, username, role, is_active FROM users WHERE id = ?', [(int) $_SESSION['user']['id']]);
    if (!$u || !$u['is_active']) {           // deactivated or deleted while logged in
        session_destroy();
        header('Location: ' . BASE_URL . '/login.php?msg=disabled');
        exit;
    }
    $_SESSION['user'] = ['id' => (int) $u['id'], 'full_name' => $u['full_name'], 'username' => $u['username'], 'role' => $u['role']];
    if ($role !== null && $u['role'] !== $role) {
        http_response_code(403);
        $home = home_for($u['role']);
        die('<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="' . BASE_URL . '/assets/vendor/bootstrap/bootstrap.min.css">'
          . '<div class="container py-5 text-center"><h1 class="display-5">403 - Access denied</h1>'
          . '<p class="lead">Your account does not have permission to open this page.</p>'
          . '<a class="btn btn-success" href="' . $home . '">Back to my dashboard</a></div>');
    }
}

function attempt_login(string $username, string $password): bool {
    $u = db_one('SELECT * FROM users WHERE username = ?', [$username]);
    if (!$u || !password_verify($password, $u['password_hash']) || !$u['is_active']) {
        if ($u) log_activity('login_failed', 'Failed sign-in attempt for this account', (int) $u['id']);
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int) $u['id'], 'full_name' => $u['full_name'], 'username' => $u['username'], 'role' => $u['role']];
    db_exec('UPDATE users SET last_login = NOW() WHERE id = ?', [(int) $u['id']]);
    log_activity('login', 'User logged in', (int) $u['id']);
    return true;
}

// ---------- CSRF ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}
function csrf_check(): void {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(419);
        die('Security token expired. Please go back, refresh the page and try again.');
    }
}
