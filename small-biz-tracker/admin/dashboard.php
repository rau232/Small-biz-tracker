<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('admin');

$today = date('Y-m-d');
$weekStart = date('Y-m-d', strtotime('monday this week'));
$monthStart = date('Y-m-01');

$totalProducts = (int) db_val('SELECT COUNT(*) FROM products WHERE is_archived = 0');
$invValue = (float) db_val('SELECT COALESCE(SUM(quantity * cost_price),0) FROM products WHERE is_archived = 0');
$salesSum = fn($from) => (float) db_val('SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(created_at) >= ?', [$from]);
$salesToday = (float) db_val('SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(created_at) = ?', [$today]);
$salesWeek = $salesSum($weekStart);
$salesMonth = $salesSum($monthStart);
$salesAll = (float) db_val('SELECT COALESCE(SUM(total_amount),0) FROM sales');
$txToday = (int) db_val('SELECT COUNT(*) FROM sales WHERE DATE(created_at) = ?', [$today]);
$expMonth = (float) db_val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date >= ?', [$monthStart]);
$expAll = (float) db_val('SELECT COALESCE(SUM(amount),0) FROM expenses');
$gpMonth = (float) db_val('SELECT COALESCE(SUM(si.subtotal - si.unit_cost * si.quantity),0) FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE DATE(s.created_at) >= ?', [$monthStart]);
$profitMonth = $gpMonth - $expMonth;
$lowList = low_stock_products(8);
$lowCount = count(low_stock_products());
$outCount = (int) db_val('SELECT COUNT(*) FROM products WHERE is_archived = 0 AND quantity <= 0');

// Chart data: last 14 days
$rows = db_all('SELECT DATE(created_at) d, SUM(total_amount) t FROM sales WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) GROUP BY DATE(created_at)');
$byDay = array_column($rows, 't', 'd'); $labels = []; $data = [];
for ($i = 13; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i days")); $labels[] = date('M d', strtotime($d)); $data[] = round((float) ($byDay[$d] ?? 0), 2); }
$top = db_all('SELECT si.product_name, SUM(si.quantity) q FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE s.created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY si.product_id, si.product_name ORDER BY q DESC LIMIT 5');
$recent = db_all('SELECT s.*, u.full_name, (SELECT COUNT(*) FROM sale_items WHERE sale_id = s.id) items FROM sales s JOIN users u ON u.id = s.user_id ORDER BY s.created_at DESC LIMIT 8');

$pageTitle = 'Admin Dashboard'; $active = 'dashboard';
$extraScripts = '<script src="' . BASE_URL . '/assets/vendor/chart/chart.umd.js"></script><script>
new Chart(document.getElementById("salesChart"), {type:"bar", data:{labels:' . json_encode($labels) . ', datasets:[{label:"Sales (PHP)", data:' . json_encode($data) . ', backgroundColor:"#1f8f5f", borderRadius:4}]}, options:{plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true}}, maintainAspectRatio:false}});
new Chart(document.getElementById("topChart"), {type:"doughnut", data:{labels:' . json_encode(array_column($top, 'product_name')) . ', datasets:[{data:' . json_encode(array_map('intval', array_column($top, 'q'))) . ', backgroundColor:["#1f8f5f","#f59e0b","#3b82f6","#ef4444","#8b5cf6"]}]}, options:{plugins:{legend:{position:"bottom"}}, maintainAspectRatio:false}});
</script>';
require __DIR__ . '/../includes/header.php';

function stat_card($icon, $color, $label, $value, $sub = '') {
    echo '<div class="col-6 col-xl-3"><div class="card stat-card h-100"><div class="card-body d-flex gap-3 align-items-center">'
       . '<div class="icon bg-' . $color . '-subtle text-' . $color . '"><i class="bi ' . $icon . '"></i></div>'
       . '<div><div class="text-muted small">' . $label . '</div><div class="value">' . $value . '</div>'
       . ($sub ? '<div class="small text-muted">' . $sub . '</div>' : '') . '</div></div></div></div>';
}
?>
<?php if ($lowCount): ?>
  <div class="alert alert-warning d-flex align-items-center gap-2">
    <i class="bi bi-exclamation-triangle-fill"></i>
    <div><strong><?= $lowCount ?> product(s)</strong> need restocking (<?= $outCount ?> out of stock).
      <a href="inventory.php?view=low" class="alert-link">View low-stock list</a></div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <?php
  stat_card('bi-box-seam', 'success', 'Total products', number_format($totalProducts), 'active items');
  stat_card('bi-cash-stack', 'primary', 'Inventory value', peso($invValue), 'at cost price');
  stat_card('bi-calendar-day', 'success', "Today's sales", peso($salesToday), $txToday . ' transaction(s)');
  stat_card('bi-calendar-week', 'info', 'This week', peso($salesWeek), 'since ' . date('M d', strtotime($weekStart)));
  stat_card('bi-calendar-month', 'primary', 'This month', peso($salesMonth), date('F Y'));
  stat_card('bi-graph-up', 'secondary', 'Total sales (all time)', peso($salesAll));
  stat_card('bi-wallet2', 'danger', 'Expenses (this month)', peso($expMonth), 'All time: ' . peso($expAll));
  stat_card('bi-piggy-bank', $profitMonth >= 0 ? 'success' : 'danger', 'Est. profit (month)', peso($profitMonth), 'Gross ' . peso($gpMonth) . ' &minus; expenses');
  ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card h-100"><div class="card-header">Sales - last 14 days</div>
    <div class="card-body" style="height:300px"><canvas id="salesChart"></canvas></div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-header">Best sellers (30 days, qty)</div>
    <div class="card-body" style="height:300px"><?php if ($top): ?><canvas id="topChart"></canvas><?php else: ?><p class="text-muted">No sales yet.</p><?php endif; ?></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header d-flex justify-content-between">Low-stock &amp; out-of-stock <a class="small" href="inventory.php?view=low">View all</a></div>
    <div class="table-responsive"><table class="table table-hover mb-0 align-middle">
      <thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Min</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($lowList as $p): ?>
        <tr><td><?= e($p['name']) ?></td><td class="text-end"><?= (int) $p['quantity'] ?></td><td class="text-end"><?= (int) $p['min_stock'] ?></td><td><?= stock_badge($p) ?></td></tr>
      <?php endforeach; if (!$lowList): ?><tr><td colspan="4" class="text-center text-muted py-3">All products are well stocked.</td></tr><?php endif; ?>
    </tbody></table></div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header d-flex justify-content-between">Recent transactions <a class="small" href="sales.php">View all</a></div>
    <div class="table-responsive"><table class="table table-hover mb-0 align-middle">
      <thead><tr><th>Receipt</th><th>Staff</th><th>Date</th><th class="text-end">Total</th></tr></thead><tbody>
      <?php foreach ($recent as $s): ?>
        <tr><td><a href="sale_view.php?id=<?= (int) $s['id'] ?>"><?= e($s['receipt_no']) ?></a></td><td><?= e($s['full_name']) ?></td><td><?= dt($s['created_at'], 'M d, h:i A') ?></td><td class="text-end"><?= peso($s['total_amount']) ?></td></tr>
      <?php endforeach; if (!$recent): ?><tr><td colspan="4" class="text-center text-muted py-3">No transactions yet.</td></tr><?php endif; ?>
    </tbody></table></div></div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
