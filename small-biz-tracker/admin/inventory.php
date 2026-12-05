<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
require_module('inventory_restock');
$me = current_user();
$isAdmin = $me['role'] === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pid = (int) ($_POST['product_id'] ?? 0);
    $qty = (int) ($_POST['qty'] ?? 0);
    $mode = $_POST['action'] ?? '';
    $note = trim($_POST['note'] ?? '');
    $conn = db();
    try {
        if (!in_array($mode, ['restock', 'deduct'], true)) throw new RuntimeException('Invalid action.');
        if (!$isAdmin && $mode !== 'restock') throw new RuntimeException('You are not allowed to deduct stock.');
        if ($qty <= 0) throw new RuntimeException('Quantity must be at least 1.');
        $conn->begin_transaction();
        $p = db_one('SELECT id, name, quantity FROM products WHERE id = ? AND is_archived = 0 FOR UPDATE', [$pid]);
        if (!$p) throw new RuntimeException('Product not found.');
        if ($mode === 'restock') {
            $new = $p['quantity'] + $qty;
            if ($isAdmin && $_POST['new_cost'] !== '' && (float) $_POST['new_cost'] >= 0) db_exec('UPDATE products SET cost_price = ? WHERE id = ?', [round((float) $_POST['new_cost'], 2), $pid]);
            db_exec('UPDATE products SET quantity = ? WHERE id = ?', [$new, $pid]);
            record_movement($pid, $me['id'], 'restock', $qty, $new, null, $note ?: 'Restock');
            $msg = "Added $qty to {$p['name']}. New stock: $new.";
        } else {
            if ($qty > $p['quantity']) throw new RuntimeException("Cannot deduct $qty: only {$p['quantity']} in stock.");
            $new = $p['quantity'] - $qty;
            db_exec('UPDATE products SET quantity = ? WHERE id = ?', [$new, $pid]);
            record_movement($pid, $me['id'], 'adjustment_out', -$qty, $new, null, $note ?: 'Stock deduction (damaged / expired / lost)');
            $msg = "Deducted $qty from {$p['name']}. New stock: $new.";
        }
        check_stock_alert($pid);
        log_activity('inventory_' . $mode, $msg);
        $conn->commit();
        flash('success', $msg);
    } catch (Throwable $ex) {
        try { $conn->rollback(); } catch (Throwable $x) {}
        flash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'Database error. Nothing was changed.');
    }
    redirect($_SERVER['REQUEST_URI']);
}

$view = $_GET['view'] ?? 'stock';
if (!in_array($view, ['stock', 'low', 'history'], true)) $view = 'stock';
$q = trim($_GET['q'] ?? '');
$allProducts = db_all('SELECT id, name, quantity, unit, cost_price FROM products WHERE is_archived = 0 ORDER BY name');

$pageTitle = 'Inventory Management'; $active = $isAdmin ? 'inventory' : 'inventory_restock';
require __DIR__ . '/../includes/header.php';
?>
<ul class="nav nav-pills mb-3">
  <li class="nav-item"><a class="nav-link <?= $view === 'stock' ? 'active' : '' ?>" href="?view=stock">Current stock</a></li>
  <li class="nav-item"><a class="nav-link <?= $view === 'low' ? 'active' : '' ?>" href="?view=low">Low / out of stock</a></li>
  <li class="nav-item"><a class="nav-link <?= $view === 'history' ? 'active' : '' ?>" href="?view=history">Movement history</a></li>
  <li class="nav-item ms-auto"><button class="btn btn-success" onclick="openStock('restock')"><i class="bi bi-plus-circle"></i> Restock</button>
    <?php if ($isAdmin): ?><button class="btn btn-outline-danger" onclick="openStock('deduct')"><i class="bi bi-dash-circle"></i> Deduct stock</button><?php endif; ?></li>
</ul>

<?php if ($view === 'history'):
  $type = $_GET['type'] ?? '';
  $where = ['1=1']; $params = [];
  if ($q !== '') { $where[] = 'p.name LIKE ?'; $params[] = "%$q%"; }
  if (in_array($type, ['initial', 'restock', 'sale', 'adjustment_in', 'adjustment_out'], true)) { $where[] = 'm.movement_type = ?'; $params[] = $type; }
  if (!empty($_GET['from'])) { $where[] = 'DATE(m.created_at) >= ?'; $params[] = $_GET['from']; }
  if (!empty($_GET['to'])) { $where[] = 'DATE(m.created_at) <= ?'; $params[] = $_GET['to']; }
  $W = implode(' AND ', $where);
  $total = (int) db_val("SELECT COUNT(*) FROM inventory_movements m JOIN products p ON p.id = m.product_id WHERE $W", $params);
  [$off, $per, $page, $pages] = paginate($total, 20);
  $rows = db_all("SELECT m.*, p.name pname, u.full_name FROM inventory_movements m JOIN products p ON p.id = m.product_id LEFT JOIN users u ON u.id = m.user_id WHERE $W ORDER BY m.created_at DESC, m.id DESC LIMIT $per OFFSET $off", $params);
  $labels = ['initial' => ['Opening', 'secondary'], 'restock' => ['Restock', 'success'], 'sale' => ['Sale', 'primary'], 'adjustment_in' => ['Adjust +', 'info'], 'adjustment_out' => ['Deduction', 'danger']];
?>
  <div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" method="get"><input type="hidden" name="view" value="history">
    <div class="col-md-3"><label class="form-label small mb-1">Product</label><input class="form-control" name="q" value="<?= e($q) ?>"></div>
    <div class="col-md-2"><label class="form-label small mb-1">Type</label><select class="form-select" name="type"><option value="">All</option>
      <?php foreach ($labels as $k => $l): ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= $l[0] ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 col-6"><label class="form-label small mb-1">From</label><input type="date" class="form-control" name="from" value="<?= e($_GET['from'] ?? '') ?>"></div>
    <div class="col-md-2 col-6"><label class="form-label small mb-1">To</label><input type="date" class="form-control" name="to" value="<?= e($_GET['to'] ?? '') ?>"></div>
    <div class="col-md-3"><button class="btn btn-outline-success w-100"><i class="bi bi-funnel"></i> Filter</button></div></form></div></div>
  <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Date</th><th>Product</th><th>Type</th><th class="text-end">Change</th><th class="text-end">Stock after</th><th>By</th><th>Note</th></tr></thead><tbody>
    <?php foreach ($rows as $r): [$lbl, $col] = $labels[$r['movement_type']]; ?>
      <tr><td class="text-nowrap"><?= dt($r['created_at']) ?></td><td><?= e($r['pname']) ?></td><td><span class="badge text-bg-<?= $col ?>"><?= $lbl ?></span></td>
        <td class="text-end fw-semibold <?= $r['quantity_change'] < 0 ? 'text-danger' : 'text-success' ?>"><?= $r['quantity_change'] > 0 ? '+' : '' ?><?= (int) $r['quantity_change'] ?></td>
        <td class="text-end"><?= (int) $r['quantity_after'] ?></td><td><?= e($r['full_name'] ?? '-') ?></td><td class="small text-muted"><?= e($r['note']) ?></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No movements found.</td></tr><?php endif; ?>
  </tbody></table></div><div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div></div>

<?php else:
  $where = ['p.is_archived = 0']; $params = [];
  if ($view === 'low') $where[] = 'p.quantity <= p.min_stock';
  if ($q !== '') { $where[] = 'p.name LIKE ?'; $params[] = "%$q%"; }
  $W = implode(' AND ', $where);
  $total = (int) db_val("SELECT COUNT(*) FROM products p WHERE $W", $params);
  [$off, $per, $page, $pages] = paginate($total, 20);
  $rows = db_all("SELECT p.*, c.name category FROM products p JOIN categories c ON c.id = p.category_id WHERE $W ORDER BY " . ($view === 'low' ? 'p.quantity ASC, ' : '') . "p.name LIMIT $per OFFSET $off", $params);
?>
  <div class="card mb-3"><div class="card-body"><form class="row g-2" method="get"><input type="hidden" name="view" value="<?= e($view) ?>">
    <div class="col-md-9"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search product..."></div>
    <div class="col-md-3"><button class="btn btn-outline-success w-100"><i class="bi bi-search"></i> Search</button></div></form></div></div>
  <div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Product</th><th>Category</th><th class="text-end">In stock</th><th class="text-end">Minimum</th><?php if ($isAdmin): ?><th class="text-end">Stock value</th><?php endif; ?><th>Status</th><th class="text-end">Quick action</th></tr></thead><tbody>
    <?php foreach ($rows as $p): ?>
      <tr><td class="fw-semibold"><?= e($p['name']) ?></td><td><?= e($p['category']) ?></td>
        <td class="text-end"><?= (int) $p['quantity'] ?> <small class="text-muted"><?= e($p['unit']) ?></small></td><td class="text-end"><?= (int) $p['min_stock'] ?></td>
        <?php if ($isAdmin): ?><td class="text-end"><?= peso($p['quantity'] * $p['cost_price']) ?></td><?php endif; ?><td><?= stock_badge($p) ?></td>
        <td class="text-end"><button class="btn btn-sm btn-success" onclick="openStock('restock', <?= (int) $p['id'] ?>)"><i class="bi bi-plus-lg"></i> Restock</button></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4"><?= $view === 'low' ? 'No low-stock products. 🎉' : 'No products found.' ?></td></tr><?php endif; ?>
  </tbody></table></div><div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div></div>
<?php endif; ?>

<div class="modal fade" id="stockModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_field() ?><input type="hidden" name="action" id="s_action" value="restock">
  <div class="modal-header"><h5 class="modal-title" id="s_title">Restock</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-12"><label class="form-label">Product</label><select class="form-select" name="product_id" id="s_product" required>
      <option value="">Choose...</option>
      <?php foreach ($allProducts as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['name']) ?> (stock: <?= (int) $p['quantity'] ?>)</option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label">Quantity</label><input type="number" min="1" step="1" class="form-control" name="qty" required></div>
    <div class="col-6 <?= $isAdmin ? '' : 'd-none' ?>" id="s_costwrap"><label class="form-label">New unit cost <small class="text-muted">(optional)</small></label><input type="number" min="0" step="0.01" class="form-control" name="new_cost"></div>
    <div class="col-12"><label class="form-label">Note / reason</label><input class="form-control" name="note" maxlength="200" placeholder="e.g. Delivered by supplier / damaged / expired"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success" id="s_btn">Save</button></div>
</form></div></div>
<?php
$extraScripts = <<<'JS'
<script>
function openStock(mode, pid) {
  document.getElementById('s_action').value = mode;
  document.getElementById('s_title').textContent = mode === 'restock' ? 'Restock product (stock in)' : 'Deduct stock (damaged / expired / lost)';
  document.getElementById('s_costwrap').style.display = mode === 'restock' ? '' : 'none';
  document.getElementById('s_btn').className = 'btn ' + (mode === 'restock' ? 'btn-success' : 'btn-danger');
  document.getElementById('s_product').value = pid || '';
  new bootstrap.Modal(document.getElementById('stockModal')).show();
}
</script>
JS;
require __DIR__ . '/../includes/footer.php'; ?>
