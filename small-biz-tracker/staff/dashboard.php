<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('staff');
$me = current_user();

$myToday = db_one('SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) t FROM sales WHERE user_id = ? AND DATE(created_at) = CURDATE()', [$me['id']]);
$available = (int) db_val('SELECT COUNT(*) FROM products WHERE is_archived = 0 AND quantity > 0');
$low = low_stock_products();
$recent = db_all('SELECT * FROM sales WHERE user_id = ? ORDER BY created_at DESC LIMIT 5', [$me['id']]);

$pageTitle = 'Staff Dashboard'; $active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3 border-0 text-white" style="background:linear-gradient(135deg,#14532d,#1f8f5f)"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div><div class="h5 mb-0">Hello, <?= e($me['full_name']) ?>!</div><div class="small opacity-75">Ready to serve customers today.</div></div>
  <?php if (can_access_module('pos')): ?><a href="pos.php" class="btn btn-light btn-lg"><i class="bi bi-cart-check"></i> Open POS</a><?php endif; ?></div></div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">My sales today</div><div class="value"><?= peso($myToday['t']) ?></div><div class="small text-muted"><?= (int) $myToday['n'] ?> transaction(s)</div></div></div></div>
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Products available</div><div class="value"><?= $available ?></div></div></div></div>
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Low / out-of-stock alerts</div><div class="value <?= $low ? 'text-warning' : '' ?>"><?= count($low) ?></div></div></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Low-stock alerts <small class="text-muted">(the owner is notified automatically)</small></div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Product</th><th class="text-end">Left</th><th>Status</th></tr></thead><tbody>
    <?php foreach (array_slice($low, 0, 8) as $p): ?><tr><td><?= e($p['name']) ?></td><td class="text-end"><?= (int) $p['quantity'] ?></td><td><?= stock_badge($p) ?></td></tr><?php endforeach;
    if (!$low): ?><tr><td colspan="3" class="text-center text-muted py-3">Everything is well stocked.</td></tr><?php endif; ?></tbody></table></div></div></div>
  <?php if (can_access_module('transactions')): ?><div class="col-lg-6"><div class="card h-100"><div class="card-header d-flex justify-content-between">My recent transactions <a href="transactions.php" class="small">View all</a></div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Receipt</th><th>Time</th><th class="text-end">Total</th></tr></thead><tbody>
    <?php foreach ($recent as $s): ?><tr><td><a href="receipt.php?id=<?= (int) $s['id'] ?>"><?= e($s['receipt_no']) ?></a></td><td><?= dt($s['created_at'], 'M d, h:i A') ?></td><td class="text-end"><?= peso($s['total_amount']) ?></td></tr><?php endforeach;
    if (!$recent): ?><tr><td colspan="3" class="text-center text-muted py-3">No sales yet.</td></tr><?php endif; ?></tbody></table></div></div></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
