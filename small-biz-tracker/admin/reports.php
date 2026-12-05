<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
require_module('reports');

$type = $_GET['type'] ?? 'daily';
if (!in_array($type, ['daily', 'weekly', 'monthly'], true)) $type = 'daily';
$date = $_GET['date'] ?? date('Y-m-d');
if (DateTime::createFromFormat('Y-m-d', $date) === false) $date = date('Y-m-d');
$ts = strtotime($date);
if ($type === 'daily') { $from = $to = date('Y-m-d', $ts); $label = date('l, F j, Y', $ts); }
elseif ($type === 'weekly') { $from = date('Y-m-d', strtotime('monday this week', $ts)); $to = date('Y-m-d', strtotime($from . ' +6 days')); $label = date('M j', strtotime($from)) . ' - ' . date('M j, Y', strtotime($to)); }
else { $from = date('Y-m-01', $ts); $to = date('Y-m-t', $ts); $label = date('F Y', $ts); }

// ---- CSV exports ----
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sbt_' . e($_GET['export']) . '_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    if ($_GET['export'] === 'inventory') {
        fputcsv($out, ['SKU', 'Product', 'Category', 'Qty', 'Min stock', 'Cost', 'Price', 'Stock value (cost)', 'Status']);
        foreach (db_all('SELECT p.*, c.name cat FROM products p JOIN categories c ON c.id = p.category_id WHERE p.is_archived = 0 ORDER BY p.name') as $p)
            fputcsv($out, [$p['sku'], $p['name'], $p['cat'], $p['quantity'], $p['min_stock'], $p['cost_price'], $p['selling_price'], $p['quantity'] * $p['cost_price'], $p['quantity'] <= 0 ? 'Out of stock' : ($p['quantity'] <= $p['min_stock'] ? 'Low' : 'OK')]);
    } else {
        fputcsv($out, ['Receipt', 'Date', 'Recorded by', 'Product', 'Qty', 'Unit price', 'Subtotal']);
        foreach (db_all('SELECT s.receipt_no, s.created_at, u.full_name, si.product_name, si.quantity, si.unit_price, si.subtotal FROM sales s JOIN users u ON u.id = s.user_id JOIN sale_items si ON si.sale_id = s.id WHERE DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.created_at', [$from, $to]) as $r)
            fputcsv($out, array_values($r));
    }
    fclose($out); exit;
}

$revenue = (float) db_val('SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(created_at) BETWEEN ? AND ?', [$from, $to]);
$txn = (int) db_val('SELECT COUNT(*) FROM sales WHERE DATE(created_at) BETWEEN ? AND ?', [$from, $to]);
$cogs = (float) db_val('SELECT COALESCE(SUM(si.unit_cost * si.quantity),0) FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE DATE(s.created_at) BETWEEN ? AND ?', [$from, $to]);
$expenses = (float) db_val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?', [$from, $to]);
$gross = $revenue - $cogs; $net = $gross - $expenses;

$daily = db_all('SELECT DATE(created_at) d, COUNT(*) n, SUM(total_amount) t FROM sales WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY d', [$from, $to]);
$best = db_all('SELECT si.product_name, SUM(si.quantity) qty, SUM(si.subtotal) amt, SUM(si.subtotal - si.unit_cost * si.quantity) profit FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE DATE(s.created_at) BETWEEN ? AND ? GROUP BY si.product_id, si.product_name ORDER BY qty DESC LIMIT 10', [$from, $to]);
$slow = db_all('SELECT p.name, p.quantity, COALESCE(SUM(CASE WHEN DATE(s.created_at) BETWEEN ? AND ? THEN si.quantity END),0) sold
                FROM products p LEFT JOIN sale_items si ON si.product_id = p.id LEFT JOIN sales s ON s.id = si.sale_id
                WHERE p.is_archived = 0 AND p.quantity > 0 GROUP BY p.id, p.name, p.quantity ORDER BY sold ASC, p.quantity DESC LIMIT 10', [$from, $to]);
$inv = db_one('SELECT COUNT(*) n, COALESCE(SUM(quantity * cost_price),0) cost, COALESCE(SUM(quantity * selling_price),0) retail, SUM(quantity <= min_stock AND quantity > 0) low, SUM(quantity = 0) outs FROM products WHERE is_archived = 0');
$byStaff = db_all('SELECT u.full_name, COUNT(*) n, SUM(s.total_amount) t FROM sales s JOIN users u ON u.id = s.user_id WHERE DATE(s.created_at) BETWEEN ? AND ? GROUP BY u.id, u.full_name ORDER BY t DESC', [$from, $to]);

$pageTitle = 'Reports & Analytics'; $active = 'reports';
$extraScripts = '<script src="' . BASE_URL . '/assets/vendor/chart/chart.umd.js"></script><script>
new Chart(document.getElementById("repChart"), {type:"line", data:{labels:' . json_encode(array_map(fn($r) => date('M d', strtotime($r['d'])), $daily)) . ', datasets:[{label:"Sales (PHP)", data:' . json_encode(array_map(fn($r) => (float) $r['t'], $daily)) . ', borderColor:"#1f8f5f", backgroundColor:"rgba(31,143,95,.15)", fill:true, tension:.3}]}, options:{plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true}}, maintainAspectRatio:false}});
</script>';
require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3 no-print"><div class="card-body"><form class="row g-2 align-items-end" method="get">
  <div class="col-6 col-md-3"><label class="form-label small mb-1">Report type</label><select class="form-select" name="type">
    <option value="daily" <?= $type === 'daily' ? 'selected' : '' ?>>Daily</option><option value="weekly" <?= $type === 'weekly' ? 'selected' : '' ?>>Weekly</option><option value="monthly" <?= $type === 'monthly' ? 'selected' : '' ?>>Monthly</option></select></div>
  <div class="col-6 col-md-3"><label class="form-label small mb-1">Date in period</label><input type="date" class="form-control" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>"></div>
  <div class="col-12 col-md-6 d-flex flex-wrap gap-2">
    <button class="btn btn-success"><i class="bi bi-bar-chart"></i> Generate</button>
    <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
    <a class="btn btn-outline-primary" href="?<?= e(http_build_query(['type' => $type, 'date' => $date, 'export' => 'sales'])) ?>"><i class="bi bi-filetype-csv"></i> Sales CSV</a>
    <a class="btn btn-outline-primary" href="?<?= e(http_build_query(['type' => $type, 'date' => $date, 'export' => 'inventory'])) ?>"><i class="bi bi-filetype-csv"></i> Inventory CSV</a>
  </div></form></div></div>

<h2 class="h5 mb-3"><?= ucfirst($type) ?> report: <?= e($label) ?> <small class="text-muted"><?= e(setting('store_name')) ?></small></h2>
<div class="row g-3 mb-3">
  <?php foreach ([['Revenue (sales)', $revenue, 'success'], ['Cost of goods sold', $cogs, 'secondary'], ['Gross profit', $gross, 'primary'], ['Expenses', $expenses, 'danger'], ['Net profit (est.)', $net, $net >= 0 ? 'success' : 'danger']] as [$l, $v, $c]): ?>
    <div class="col-6 col-lg"><div class="card stat-card h-100"><div class="card-body"><div class="text-muted small"><?= $l ?></div><div class="value text-<?= $c ?>"><?= peso($v) ?></div></div></div></div>
  <?php endforeach; ?>
</div>
<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card h-100"><div class="card-header">Sales trend (<?= $txn ?> transactions)</div><div class="card-body" style="height:280px">
    <?php if ($daily): ?><canvas id="repChart"></canvas><?php else: ?><p class="text-muted">No sales in this period.</p><?php endif; ?></div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-header">Sales by staff</div><table class="table table-sm mb-0"><tbody>
    <?php foreach ($byStaff as $s): ?><tr><td><?= e($s['full_name']) ?><div class="small text-muted"><?= (int) $s['n'] ?> transactions</div></td><td class="text-end"><?= peso($s['t']) ?></td></tr><?php endforeach;
    if (!$byStaff): ?><tr><td class="text-muted text-center py-3">No data.</td></tr><?php endif; ?></tbody></table></div></div>
</div>
<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-trophy text-warning"></i> Best-selling products</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Product</th><th class="text-end">Qty</th><th class="text-end">Sales</th><th class="text-end">Profit</th></tr></thead><tbody>
    <?php foreach ($best as $b): ?><tr><td><?= e($b['product_name']) ?></td><td class="text-end"><?= (int) $b['qty'] ?></td><td class="text-end"><?= peso($b['amt']) ?></td><td class="text-end"><?= peso($b['profit']) ?></td></tr><?php endforeach;
    if (!$best): ?><tr><td colspan="4" class="text-center text-muted py-3">No sales in this period.</td></tr><?php endif; ?></tbody></table></div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-hourglass-split text-secondary"></i> Slow-moving products (in stock, fewest sold)</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Product</th><th class="text-end">Sold</th><th class="text-end">On hand</th></tr></thead><tbody>
    <?php foreach ($slow as $s): ?><tr><td><?= e($s['name']) ?></td><td class="text-end"><?= (int) $s['sold'] ?></td><td class="text-end"><?= (int) $s['quantity'] ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
</div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Daily breakdown</div><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Date</th><th class="text-end">Transactions</th><th class="text-end">Sales</th></tr></thead><tbody>
    <?php foreach ($daily as $d): ?><tr><td><?= dt($d['d'], 'D, M d') ?></td><td class="text-end"><?= (int) $d['n'] ?></td><td class="text-end"><?= peso($d['t']) ?></td></tr><?php endforeach;
    if (!$daily): ?><tr><td colspan="3" class="text-center text-muted py-3">No sales.</td></tr><?php endif; ?></tbody></table></div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Inventory report (current)</div><table class="table table-sm mb-0"><tbody>
    <tr><td>Active products</td><td class="text-end"><?= (int) $inv['n'] ?></td></tr>
    <tr><td>Stock value (at cost)</td><td class="text-end"><?= peso($inv['cost']) ?></td></tr>
    <tr><td>Stock value (at selling price)</td><td class="text-end"><?= peso($inv['retail']) ?></td></tr>
    <tr><td>Low-stock products</td><td class="text-end"><?= (int) $inv['low'] ?></td></tr>
    <tr><td>Out-of-stock products</td><td class="text-end"><?= (int) $inv['outs'] ?></td></tr></tbody></table></div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
