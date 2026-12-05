<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('admin');

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-29 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$staff = (int) ($_GET['staff'] ?? 0);
$q = trim($_GET['q'] ?? '');
$where = ['DATE(s.created_at) BETWEEN ? AND ?']; $params = [$from, $to];
if ($staff) { $where[] = 's.user_id = ?'; $params[] = $staff; }
if ($q !== '') { $where[] = '(s.receipt_no LIKE ? OR EXISTS (SELECT 1 FROM sale_items x WHERE x.sale_id = s.id AND x.product_name LIKE ?))'; $params[] = "%$q%"; $params[] = "%$q%"; }
$W = implode(' AND ', $where);

$sum = db_one("SELECT COUNT(*) n, COALESCE(SUM(s.total_amount),0) t FROM sales s WHERE $W", $params);
$units = (int) db_val("SELECT COALESCE(SUM(si.quantity),0) FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE $W", $params);
[$off, $per, $page, $pages] = paginate((int) $sum['n']);
$rows = db_all("SELECT s.*, u.full_name, (SELECT COALESCE(SUM(quantity),0) FROM sale_items WHERE sale_id = s.id) units FROM sales s JOIN users u ON u.id = s.user_id WHERE $W ORDER BY s.created_at DESC LIMIT $per OFFSET $off", $params);
$byProduct = db_all("SELECT si.product_name, SUM(si.quantity) qty, SUM(si.subtotal) amt FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE $W GROUP BY si.product_id, si.product_name ORDER BY qty DESC LIMIT 10", $params);
$users = db_all('SELECT id, full_name FROM users ORDER BY full_name');

$pageTitle = 'Sales & Transactions'; $active = 'sales';
require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" method="get">
  <div class="col-6 col-md-2"><label class="form-label small mb-1">From</label><input type="date" class="form-control" name="from" value="<?= e($from) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label small mb-1">To</label><input type="date" class="form-control" name="to" value="<?= e($to) ?>"></div>
  <div class="col-6 col-md-3"><label class="form-label small mb-1">Recorded by</label><select class="form-select" name="staff"><option value="0">All</option>
    <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $staff == $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-3"><label class="form-label small mb-1">Receipt / product</label><input class="form-control" name="q" value="<?= e($q) ?>"></div>
  <div class="col-12 col-md-2"><button class="btn btn-outline-success w-100"><i class="bi bi-funnel"></i> Filter</button></div>
</form></div></div>

<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Total sales (filtered)</div><div class="value"><?= peso($sum['t']) ?></div></div></div></div>
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Transactions</div><div class="value"><?= number_format($sum['n']) ?></div></div></div></div>
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Items sold</div><div class="value"><?= number_format($units) ?></div></div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-8"><div class="card">
    <div class="card-header">Transaction history</div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Receipt</th><th>Date</th><th>Recorded by</th><th class="text-end">Items</th><th class="text-end">Total</th><th class="text-end">Received</th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $s): ?>
        <tr><td><?= e($s['receipt_no']) ?></td><td class="text-nowrap"><?= dt($s['created_at']) ?></td><td><?= e($s['full_name']) ?></td>
          <td class="text-end"><?= (int) $s['units'] ?></td><td class="text-end fw-semibold"><?= peso($s['total_amount']) ?></td><td class="text-end"><?= peso($s['amount_received']) ?></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="sale_view.php?id=<?= (int) $s['id'] ?>"><i class="bi bi-eye"></i> View</a></td></tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No transactions in this range.</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div>
  </div></div>
  <div class="col-xl-4"><div class="card">
    <div class="card-header">Products sold (top 10 in range)</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Amount</th></tr></thead><tbody>
      <?php foreach ($byProduct as $b): ?><tr><td><?= e($b['product_name']) ?></td><td class="text-end"><?= (int) $b['qty'] ?></td><td class="text-end"><?= peso($b['amt']) ?></td></tr><?php endforeach;
      if (!$byProduct): ?><tr><td colspan="3" class="text-center text-muted py-3">No data.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
