<?php
require_once __DIR__ . '/auth.php';

function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function peso($n): string { return CURRENCY . number_format((float) $n, 2); }
function dt($s, string $fmt = 'M d, Y h:i A'): string { return $s ? date($fmt, strtotime($s)) : '-'; }

function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flash_render(): string {
    $h = '';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) {
        $cls = $t === 'error' ? 'danger' : $t;
        $h .= '<div class="alert alert-' . e($cls) . ' alert-dismissible fade show" role="alert">' . e($m)
            . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
    return $h;
}
function redirect(string $url): void { header('Location: ' . $url); exit; }

function log_activity(string $action, string $details = '', ?int $uid = null): void {
    $uid = $uid ?? (current_user()['id'] ?? null);
    db_exec('INSERT INTO activity_logs (user_id, action, details) VALUES (?,?,?)',
        [$uid, $action, mb_substr($details, 0, 255)]);
}

function setting(string $key, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db_all('SELECT setting_key, setting_value FROM store_settings') as $r) $cache[$r['setting_key']] = $r['setting_value'];
    }
    return $cache[$key] ?? $default;
}
function set_setting(string $key, string $value): void {
    db_exec('INSERT INTO store_settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$key, $value]);
}

/** Returns [offset, perPage, page, pages] */
function paginate(int $total, int $perPage = PER_PAGE): array {
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
    return [($page - 1) * $perPage, $perPage, $page, $pages];
}
function pagination_html(int $page, int $pages): string {
    if ($pages <= 1) return '';
    $q = $_GET; $h = '<nav><ul class="pagination pagination-sm justify-content-center mb-0">';
    $link = function ($p, $label, $active = false, $disabled = false) use ($q) {
        $q['page'] = $p;
        return '<li class="page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '') . '"><a class="page-link" href="?' . e(http_build_query($q)) . '">' . $label . '</a></li>';
    };
    $h .= $link($page - 1, '&laquo;', false, $page <= 1);
    for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) $h .= $link($i, $i, $i === $page);
    $h .= $link($page + 1, '&raquo;', false, $page >= $pages);
    return $h . '</ul></nav>';
}

/** Check stock after a change and create / clear notifications for the owner. */
function check_stock_alert(int $productId): void {
    $p = db_one('SELECT id, name, quantity, min_stock FROM products WHERE id = ? AND is_archived = 0', [$productId]);
    if (!$p) return;
    if ($p['quantity'] <= 0) {
        $type = 'out_of_stock'; $msg = "{$p['name']} is OUT OF STOCK.";
    } elseif ($p['quantity'] <= $p['min_stock']) {
        $type = 'low_stock'; $msg = "{$p['name']} is low: {$p['quantity']} left (minimum {$p['min_stock']}).";
    } else {
        db_exec('DELETE FROM notifications WHERE product_id = ?', [$productId]);   // restocked: clear alerts
        return;
    }
    $existing = db_one('SELECT id, type FROM notifications WHERE product_id = ? ORDER BY id DESC LIMIT 1', [$productId]);
    if ($existing && $existing['type'] === $type) {
        db_exec('UPDATE notifications SET message = ?, created_at = NOW() WHERE id = ?', [$msg, (int) $existing['id']]);
    } else {
        db_exec('DELETE FROM notifications WHERE product_id = ?', [$productId]);
        db_exec('INSERT INTO notifications (product_id, type, message) VALUES (?,?,?)', [$productId, $type, $msg]);
    }
}

/** Record an inventory movement row. */
function record_movement(int $productId, ?int $userId, string $type, int $change, int $after, ?int $ref = null, string $note = ''): void {
    db_exec('INSERT INTO inventory_movements (product_id, user_id, movement_type, quantity_change, quantity_after, reference_id, note) VALUES (?,?,?,?,?,?,?)',
        [$productId, $userId, $type, $change, $after, $ref, $note]);
}

function low_stock_products(int $limit = 0): array {
    $sql = 'SELECT p.*, c.name AS category FROM products p JOIN categories c ON c.id = p.category_id
            WHERE p.is_archived = 0 AND p.quantity <= p.min_stock ORDER BY p.quantity ASC, p.name';
    if ($limit) $sql .= ' LIMIT ' . (int) $limit;
    return db_all($sql);
}

function stock_badge(array $p): string {
    if ($p['quantity'] <= 0) return '<span class="badge text-bg-danger">Out of stock</span>';
    if ($p['quantity'] <= $p['min_stock']) return '<span class="badge text-bg-warning">Low stock</span>';
    return '<span class="badge text-bg-success">In stock</span>';
}
