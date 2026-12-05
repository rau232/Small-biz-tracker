<?php
// A staff member sees ONLY the sales they recorded themselves.
require_once __DIR__ . '/../includes/functions.php';
require_login('staff');
require_module('transactions');
$me = current_user();

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-29 days')); $to = $_GET['to'] ?? date('Y-m-d');
$total = (int) db_val('SELECT COUNT(*) FROM sales WHERE user_id = ? AND DATE(created_at) BETWEEN ? AND ?', [$me['id'], $from, $to]);
$sum = (float) db_val('SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE user_id = ? AND DATE(created_at) BETWEEN ? AND ?', [$me['id'], $from, $to]);
[$off, $per, $page, $pages] = paginate($total);
$rows = db_all("SELECT s.*, (SELECT COALESCE(SUM(quantity),0) FROM sale_items WHERE sale_id = s.id) units FROM sales s WHERE s.user_id = ? AND DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.created_at DESC LIMIT $per OFFSET $off", [$me['id'], $from, $to]);

$pageTitle = 'My Transactions'; $active = 'transactions';
require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" method="get">
  <div class="col-6 col-md-3"><label class="form-label small mb-1">From</label><input type="date" class="form-control" name="from" value="<?= e($from) ?>"></div>
  <div class="col-6 col-md-3"><label class="form-label small mb-1">To</label><input type="date" class="form-control" name="to" value="<?= e($to) ?>"></div>
  <div class="col-md-3"><button class="btn btn-outline-success w-100"><i class="bi bi-funnel"></i> Filter</button></div>
  <div class="col-md-3 text-md-end"><div class="small text-muted">Total in range</div><div class="h5 mb-0"><?= peso($sum) ?></div></div></form></div></div>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Receipt</th><th>Date</th><th class="text-end">Items</th><th class="text-end">Total</th><th class="text-end">Received</th><th class="text-end">Change</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $s): ?><tr><td><?= e($s['receipt_no']) ?></td><td class="text-nowrap"><?= dt($s['created_at']) ?></td><td class="text-end"><?= (int) $s['units'] ?></td>
    <td class="text-end fw-semibold"><?= peso($s['total_amount']) ?></td><td class="text-end"><?= peso($s['amount_received']) ?></td><td class="text-end"><?= peso($s['change_amount']) ?></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="receipt.php?id=<?= (int) $s['id'] ?>"><i class="bi bi-eye"></i> Details</a></td></tr><?php endforeach;
  if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No transactions found.</td></tr><?php endif; ?></tbody></table></div>
  <div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
