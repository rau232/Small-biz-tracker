<?php
/**
 * Shared layout (top). Before including set: $pageTitle, $active (menu key).
 * The page must already have called require_login('admin'|'staff').
 */
require_once __DIR__ . '/functions.php';
$user = current_user();
$admin = $user['role'] === 'admin';
$menus = $admin ? [
    'dashboard' => ['Dashboard', 'bi-speedometer2', '/admin/dashboard.php'],
    'pos'       => ['Point of Sale', 'bi-cart-check', '/staff/pos.php'],
    'products'  => ['Products', 'bi-box-seam', '/admin/products.php'],
    'inventory' => ['Inventory', 'bi-clipboard-data', '/admin/inventory.php'],
    'sales'     => ['Sales & Transactions', 'bi-receipt', '/admin/sales.php'],
    'debts'     => ['Customer Debts', 'bi-journal-text', '/admin/debts.php'],
    'expenses'  => ['Expenses', 'bi-wallet2', '/admin/expenses.php'],
    'reports'   => ['Reports & Analytics', 'bi-graph-up-arrow', '/admin/reports.php'],
    'users'     => ['User Management', 'bi-people', '/admin/users.php'],
    'activity'  => ['Staff Activity', 'bi-clock-history', '/admin/activity.php'],
    'settings'  => ['Settings', 'bi-gear', '/admin/settings.php'],
] : [
    'dashboard'    => ['Dashboard', 'bi-speedometer2', '/staff/dashboard.php'],
    'pos'          => ['Point of Sale', 'bi-cart-check', '/staff/pos.php'],
    'products'     => ['Products & Stock', 'bi-box-seam', '/staff/products.php'],
    'transactions' => ['My Transactions', 'bi-receipt', '/staff/transactions.php'],
    'debts'        => ['Customer Debts', 'bi-journal-text', '/staff/debts.php'],
    'account'      => ['My Account', 'bi-person-gear', '/staff/account.php'],
];
if (!$admin) {
    if (can_access_module('inventory_restock')) $menus['inventory_restock'] = ['Inventory / Restock', 'bi-clipboard-data', '/admin/inventory.php'];
    if (can_access_module('expenses')) $menus['expenses'] = ['Expenses', 'bi-wallet2', '/admin/expenses.php'];
    if (can_access_module('reports')) $menus['reports'] = ['Reports & Analytics', 'bi-graph-up-arrow', '/admin/reports.php'];
    $menus = array_filter($menus, fn($item, $key) => !in_array($key, ['pos', 'products', 'transactions', 'debts'], true) || can_access_module($key), ARRAY_FILTER_USE_BOTH);
}
$unread = $admin ? (int) db_val('SELECT COUNT(*) FROM notifications WHERE is_read = 0') : 0;
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'Dashboard') ?> | <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/icons/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <i class="bi bi-shop"></i>
      <div><strong><?= APP_NAME ?></strong><small><?= $admin ? 'Owner / Admin' : 'Staff' ?></small></div>
    </div>
    <nav class="nav flex-column px-2">
      <?php foreach ($menus as $key => [$label, $icon, $href]): ?>
        <a class="nav-link <?= ($active ?? '') === $key ? 'active' : '' ?>" href="<?= BASE_URL . $href ?>">
          <i class="bi <?= $icon ?>"></i> <?= e($label) ?>
          <?php if ($key === 'inventory' && $unread): ?><span class="badge rounded-pill text-bg-danger ms-auto"><?= $unread ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <div class="small text-white-50 mb-2"><i class="bi bi-person-circle"></i> <?= e($user['full_name']) ?></div>
      <a class="btn btn-sm btn-outline-light w-100" href="<?= BASE_URL ?>/logout.php"><i class="bi bi-box-arrow-left"></i> Log out</a>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <h1 class="h5 mb-0 flex-grow-1"><?= e($pageTitle ?? '') ?></h1>
      <span class="badge text-bg-light border d-none d-md-inline"><i class="bi bi-calendar3"></i> <?= date('D, M d, Y') ?></span>
      <?php if ($admin): ?>
        <div class="dropdown">
          <button class="btn btn-light position-relative" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unread): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger"><?= $unread ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end p-0 notif-menu">
            <div class="p-2 border-bottom d-flex justify-content-between align-items-center">
              <strong class="small">Stock notifications</strong>
              <form method="post" action="<?= BASE_URL ?>/admin/notifications.php" class="m-0">
                <?= csrf_field() ?><input type="hidden" name="action" value="read_all">
                <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI']) ?>">
                <button class="btn btn-link btn-sm p-0">Mark all read</button>
              </form>
            </div>
            <?php $notifs = db_all('SELECT * FROM notifications ORDER BY is_read ASC, created_at DESC LIMIT 8');
            if (!$notifs): ?><div class="p-3 small text-muted">No notifications. All stocks are healthy.</div><?php endif;
            foreach ($notifs as $n): ?>
              <a href="<?= BASE_URL ?>/admin/inventory.php?view=low" class="dropdown-item small text-wrap py-2 <?= $n['is_read'] ? 'text-muted' : 'fw-semibold' ?>">
                <i class="bi <?= $n['type'] === 'out_of_stock' ? 'bi-x-octagon text-danger' : 'bi-exclamation-triangle text-warning' ?>"></i>
                <?= e($n['message']) ?><div class="text-muted fw-normal"><?= dt($n['created_at']) ?></div>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </header>
    <main class="content">
      <?= flash_render() ?>
