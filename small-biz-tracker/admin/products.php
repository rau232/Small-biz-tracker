<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('admin');
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $sku = trim($_POST['sku'] ?? '');
            $cat = (int) ($_POST['category_id'] ?? 0);
            $unit = trim($_POST['unit'] ?? 'pc') ?: 'pc';
            $cost = round((float) ($_POST['cost_price'] ?? 0), 2);
            $price = round((float) ($_POST['selling_price'] ?? 0), 2);
            $qty = (int) ($_POST['quantity'] ?? 0);
            $min = (int) ($_POST['min_stock'] ?? 0);
            $errs = [];
            if ($name === '') $errs[] = 'Product name is required.';
            if ($sku === '') $errs[] = 'SKU / code is required.';
            if (!db_one('SELECT id FROM categories WHERE id = ?', [$cat])) $errs[] = 'Please choose a category.';
            if ($cost < 0 || $price <= 0) $errs[] = 'Cost must be 0 or more and selling price must be greater than 0.';
            if ($price < $cost) $errs[] = 'Selling price is lower than the purchase cost.';
            if ($qty < 0 || $min < 0) $errs[] = 'Quantity and minimum stock cannot be negative.';
            if (db_one('SELECT id FROM products WHERE sku = ? AND id <> ?', [$sku, $id])) $errs[] = 'That SKU is already used by another product.';
            if ($errs) { flash('error', implode(' ', $errs)); redirect($_SERVER['REQUEST_URI']); }

            if ($id) {
                $old = db_one('SELECT quantity FROM products WHERE id = ?', [$id]);
                db_exec('UPDATE products SET sku=?, name=?, category_id=?, unit=?, cost_price=?, selling_price=?, quantity=?, min_stock=? WHERE id=?',
                    [$sku, $name, $cat, $unit, $cost, $price, $qty, $min, $id]);
                if ($old && (int) $old['quantity'] !== $qty) {
                    $diff = $qty - (int) $old['quantity'];
                    record_movement($id, $me['id'], $diff > 0 ? 'adjustment_in' : 'adjustment_out', $diff, $qty, null, 'Quantity edited on product form');
                }
                log_activity('product_edit', "Edited product $name");
                flash('success', "Product \"$name\" updated.");
            } else {
                db_exec('INSERT INTO products (sku, name, category_id, unit, cost_price, selling_price, quantity, min_stock) VALUES (?,?,?,?,?,?,?,?)',
                    [$sku, $name, $cat, $unit, $cost, $price, $qty, $min]);
                $id = db_id();
                record_movement($id, $me['id'], 'initial', $qty, $qty, null, 'Opening stock');
                log_activity('product_add', "Added product $name");
                flash('success', "Product \"$name\" added.");
            }
            check_stock_alert($id);
        } elseif ($action === 'archive' || $action === 'restore') {
            $id = (int) $_POST['id'];
            db_exec('UPDATE products SET is_archived = ? WHERE id = ?', [$action === 'archive' ? 1 : 0, $id]);
            if ($action === 'archive') db_exec('DELETE FROM notifications WHERE product_id = ?', [$id]); else check_stock_alert($id);
            log_activity('product_' . $action, "Product ID $id");
            flash('success', $action === 'archive' ? 'Product archived. It no longer appears in the POS.' : 'Product restored.');
        } elseif ($action === 'add_category') {
            $cn = trim($_POST['category_name'] ?? '');
            if ($cn === '') flash('error', 'Category name is required.');
            elseif (db_one('SELECT id FROM categories WHERE name = ?', [$cn])) flash('error', 'That category already exists.');
            else { db_exec('INSERT INTO categories (name) VALUES (?)', [$cn]); log_activity('category_add', $cn); flash('success', "Category \"$cn\" added."); }
        }
    } catch (mysqli_sql_exception $ex) {
        flash('error', 'Database error: the change could not be saved.');
    }
    redirect($_SERVER['REQUEST_URI']);
}

// ---------- list ----------
$q = trim($_GET['q'] ?? ''); $cat = (int) ($_GET['cat'] ?? 0); $show = $_GET['show'] ?? 'active';
$where = ['p.is_archived = ?']; $params = [$show === 'archived' ? 1 : 0];
if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($cat) { $where[] = 'p.category_id = ?'; $params[] = $cat; }
$W = implode(' AND ', $where);
$total = (int) db_val("SELECT COUNT(*) FROM products p WHERE $W", $params);
[$off, $per, $page, $pages] = paginate($total);
$items = db_all("SELECT p.*, c.name category FROM products p JOIN categories c ON c.id = p.category_id WHERE $W ORDER BY p.name LIMIT $per OFFSET $off", $params);
$cats = db_all('SELECT * FROM categories ORDER BY name');

$pageTitle = 'Product Management'; $active = 'products';
require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3"><div class="card-body">
  <form class="row g-2 align-items-end" method="get">
    <div class="col-12 col-md-4"><label class="form-label small mb-1">Search name / SKU</label><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="e.g. sardines"></div>
    <div class="col-6 col-md-3"><label class="form-label small mb-1">Category</label>
      <select class="form-select" name="cat"><option value="0">All categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1">Show</label>
      <select class="form-select" name="show"><option value="active">Active</option><option value="archived" <?= $show === 'archived' ? 'selected' : '' ?>>Archived</option></select></div>
    <div class="col-12 col-md-3 d-flex gap-2">
      <button class="btn btn-outline-success flex-fill"><i class="bi bi-search"></i> Filter</button>
      <button type="button" class="btn btn-success flex-fill" onclick="openProduct()"><i class="bi bi-plus-lg"></i> Add product</button>
    </div>
  </form>
</div></div>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><?= $show === 'archived' ? 'Archived products' : 'Products' ?> (<?= $total ?>)</span>
    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#catModal"><i class="bi bi-tags"></i> Add category</button>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>SKU</th><th>Product</th><th>Category</th><th class="text-end">Cost</th><th class="text-end">Price</th><th class="text-end">Qty</th><th class="text-end">Min</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($items as $p): ?>
        <tr>
          <td class="text-muted small"><?= e($p['sku']) ?></td>
          <td class="fw-semibold"><?= e($p['name']) ?></td>
          <td><?= e($p['category']) ?></td>
          <td class="text-end"><?= peso($p['cost_price']) ?></td>
          <td class="text-end"><?= peso($p['selling_price']) ?></td>
          <td class="text-end"><?= (int) $p['quantity'] ?> <small class="text-muted"><?= e($p['unit']) ?></small></td>
          <td class="text-end"><?= (int) $p['min_stock'] ?></td>
          <td><?= $p['is_archived'] ? '<span class="badge text-bg-secondary">Archived</span>' : stock_badge($p) ?></td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-info" title="View details" onclick='viewProduct(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="bi bi-eye"></i></button>
            <?php if (!$p['is_archived']): ?>
              <button class="btn btn-sm btn-outline-primary" title="Edit" onclick='openProduct(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
              <form method="post" class="d-inline" data-confirm="Archive this product? It will be hidden from the POS but its sales history is kept.">
                <?= csrf_field() ?><input type="hidden" name="action" value="archive"><input type="hidden" name="id" value="<?= $p['id'] ?>">
                <button class="btn btn-sm btn-outline-danger" title="Archive"><i class="bi bi-archive"></i></button></form>
            <?php else: ?>
              <form method="post" class="d-inline">
                <?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= $p['id'] ?>">
                <button class="btn btn-sm btn-outline-success" title="Restore"><i class="bi bi-arrow-counterclockwise"></i> Restore</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; if (!$items): ?><tr><td colspan="9" class="text-center text-muted py-4">No products found.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div>
</div>

<!-- Add/Edit modal -->
<div class="modal fade" id="productModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="f_id" value="0">
  <div class="modal-header"><h5 class="modal-title" id="productTitle">Add product</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-md-8"><label class="form-label">Product name *</label><input class="form-control" name="name" id="f_name" required maxlength="120"></div>
    <div class="col-md-4"><label class="form-label">SKU / code *</label><input class="form-control" name="sku" id="f_sku" required maxlength="30"></div>
    <div class="col-md-6"><label class="form-label">Category *</label>
      <select class="form-select" name="category_id" id="f_cat" required><option value="">Choose...</option>
        <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label">Unit</label><input class="form-control" name="unit" id="f_unit" value="pc" maxlength="20" placeholder="pc, pack, bottle, sachet"></div>
    <div class="col-md-3 col-6"><label class="form-label">Purchase cost (<?= CURRENCY ?>) *</label><input type="number" step="0.01" min="0" class="form-control" name="cost_price" id="f_cost" required></div>
    <div class="col-md-3 col-6"><label class="form-label">Selling price (<?= CURRENCY ?>) *</label><input type="number" step="0.01" min="0.01" class="form-control" name="selling_price" id="f_price" required></div>
    <div class="col-md-3 col-6"><label class="form-label">Quantity *</label><input type="number" min="0" step="1" class="form-control" name="quantity" id="f_qty" required value="0"></div>
    <div class="col-md-3 col-6"><label class="form-label">Minimum stock *</label><input type="number" min="0" step="1" class="form-control" name="min_stock" id="f_min" required value="<?= (int) setting('default_min_stock', '5') ?>"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Save product</button></div>
</form></div></div>

<!-- View modal -->
<div class="modal fade" id="viewModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Product details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body" id="viewBody"></div>
  <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Close</button></div>
</div></div></div>

<!-- Category modal -->
<div class="modal fade" id="catModal" tabindex="-1"><div class="modal-dialog modal-sm"><form method="post" class="modal-content">
  <?= csrf_field() ?><input type="hidden" name="action" value="add_category">
  <div class="modal-header"><h5 class="modal-title">New category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><input class="form-control" name="category_name" placeholder="Category name" required maxlength="60"></div>
  <div class="modal-footer"><button class="btn btn-success">Add</button></div>
</form></div></div>

<?php
$extraScripts = <<<'JS'
<script>
function openProduct(p) {
  var m = new bootstrap.Modal(document.getElementById('productModal'));
  document.getElementById('productTitle').textContent = p ? 'Edit product' : 'Add product';
  document.getElementById('f_id').value = p ? p.id : 0;
  document.getElementById('f_name').value = p ? p.name : '';
  document.getElementById('f_sku').value = p ? p.sku : '';
  document.getElementById('f_cat').value = p ? p.category_id : '';
  document.getElementById('f_unit').value = p ? p.unit : 'pc';
  document.getElementById('f_cost').value = p ? p.cost_price : '';
  document.getElementById('f_price').value = p ? p.selling_price : '';
  document.getElementById('f_qty').value = p ? p.quantity : 0;
  if (p === undefined) document.getElementById('f_min').value = document.getElementById('f_min').defaultValue;
  else document.getElementById('f_min').value = p.min_stock;
  m.show();
}
function viewProduct(p) {
  var margin = (p.selling_price - p.cost_price).toFixed(2);
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
  document.getElementById('viewBody').innerHTML =
    '<h5>' + esc(p.name) + '</h5><div class="text-muted mb-3">' + esc(p.sku) + ' &middot; ' + esc(p.category) + '</div>' +
    '<table class="table table-sm mb-0"><tr><th>Purchase cost</th><td>&#8369;' + Number(p.cost_price).toFixed(2) + '</td></tr>' +
    '<tr><th>Selling price</th><td>&#8369;' + Number(p.selling_price).toFixed(2) + '</td></tr>' +
    '<tr><th>Profit per ' + esc(p.unit) + '</th><td>&#8369;' + margin + '</td></tr>' +
    '<tr><th>Current stock</th><td>' + p.quantity + ' ' + esc(p.unit) + '</td></tr>' +
    '<tr><th>Minimum stock</th><td>' + p.min_stock + '</td></tr>' +
    '<tr><th>Stock value (cost)</th><td>&#8369;' + (p.quantity * p.cost_price).toFixed(2) + '</td></tr>' +
    '<tr><th>Added</th><td>' + esc(p.created_at) + '</td></tr></table>';
  new bootstrap.Modal(document.getElementById('viewModal')).show();
}
</script>
JS;
require __DIR__ . '/../includes/footer.php'; ?>
