<?php
// Read-only product & stock list for staff (no edit / delete, no cost prices shown)
require_once __DIR__ . '/../includes/functions.php';
require_login('staff');
require_module('products');

$q = trim($_GET['q'] ?? ''); $cat = (int) ($_GET['cat'] ?? 0); $st = $_GET['status'] ?? '';
$where = ['p.is_archived = 0']; $params = [];
if ($q !== '') { $where[] = '(p.name LIKE ? OR p.sku LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($cat) { $where[] = 'p.category_id = ?'; $params[] = $cat; }
if ($st === 'low') $where[] = 'p.quantity > 0 AND p.quantity <= p.min_stock';
if ($st === 'out') $where[] = 'p.quantity <= 0';
$W = implode(' AND ', $where);
$total = (int) db_val("SELECT COUNT(*) FROM products p WHERE $W", $params);
[$off, $per, $page, $pages] = paginate($total);
$rows = db_all("SELECT p.*, c.name category FROM products p JOIN categories c ON c.id = p.category_id WHERE $W ORDER BY p.name LIMIT $per OFFSET $off", $params);
$cats = db_all('SELECT * FROM categories ORDER BY name');

$pageTitle = 'Products & Stock'; $active = 'products';
require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3"><div class="card-body"><form class="row g-2" method="get">
  <div class="col-md-5"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search product name or SKU"></div>
  <div class="col-6 col-md-3"><select class="form-select" name="cat"><option value="0">All categories</option>
    <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><select class="form-select" name="status"><option value="">Any stock</option><option value="low" <?= $st === 'low' ? 'selected' : '' ?>>Low</option><option value="out" <?= $st === 'out' ? 'selected' : '' ?>>Out of stock</option></select></div>
  <div class="col-md-2"><button class="btn btn-outline-success w-100"><i class="bi bi-search"></i> Search</button></div></form></div></div>
<div class="card"><div class="card-header">Products (<?= $total ?>) <small class="text-muted">- view only</small></div>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Product</th><th>Category</th><th class="text-end">Price</th><th class="text-end">Available</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($rows as $p): ?><tr><td class="fw-semibold"><?= e($p['name']) ?></td><td><?= e($p['category']) ?></td><td class="text-end"><?= peso($p['selling_price']) ?></td>
    <td class="text-end"><?= (int) $p['quantity'] ?> <small class="text-muted"><?= e($p['unit']) ?></small></td><td><?= stock_badge($p) ?></td></tr><?php endforeach;
  if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">No products found.</td></tr><?php endif; ?></tbody></table></div>
  <div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
