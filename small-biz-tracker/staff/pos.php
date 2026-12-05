<?php
require_once __DIR__ . '/../includes/functions.php';
require_module('pos');   // admins always have access; staff access is configurable
$products = db_all('SELECT p.id, p.name, p.selling_price, p.quantity, p.unit, p.min_stock, p.category_id FROM products p WHERE p.is_archived = 0 ORDER BY p.name');
$cats = db_all('SELECT * FROM categories ORDER BY name');

$pageTitle = 'Point of Sale'; $active = 'pos';
$extraScripts = '<script>window.POS_CONFIG = ' . json_encode([
    'csrf' => csrf_token(), 'api' => BASE_URL . '/api/checkout.php', 'receipt' => BASE_URL . '/staff/receipt.php?id=',
]) . ';</script><script src="' . BASE_URL . '/assets/js/pos.js"></script>';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-3">
  <div class="col-lg-7 col-xl-8">
    <div class="card">
      <div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-8"><div class="input-group"><span class="input-group-text"><i class="bi bi-search"></i></span>
            <input id="posSearch" class="form-control" placeholder="Search product name..." autofocus></div></div>
          <div class="col-4"><select id="posCat" class="form-select"><option value="0">All</option>
            <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="pos-products">
          <div class="row g-2" id="posGrid">
            <?php foreach ($products as $p): $out = $p['quantity'] <= 0; ?>
              <div class="col-6 col-md-4 col-xl-3 pos-item" data-name="<?= e(strtolower($p['name'])) ?>" data-cat="<?= (int) $p['category_id'] ?>">
                <button type="button" class="pos-tile" <?= $out ? 'disabled' : '' ?>
                  data-id="<?= (int) $p['id'] ?>" data-name="<?= e($p['name']) ?>" data-price="<?= e($p['selling_price']) ?>" data-stock="<?= (int) $p['quantity'] ?>">
                  <div class="nm"><?= e($p['name']) ?></div>
                  <div class="pr"><?= peso($p['selling_price']) ?></div>
                  <div class="small <?= $out ? 'text-danger' : ($p['quantity'] <= $p['min_stock'] ? 'text-warning' : 'text-muted') ?>">
                    <?= $out ? 'Out of stock' : (int) $p['quantity'] . ' ' . e($p['unit']) . ' left' ?></div>
                </button>
              </div>
            <?php endforeach; ?>
          </div>
          <p id="posNone" class="text-muted text-center py-4 d-none">No matching product.</p>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-5 col-xl-4">
    <div class="card cart-box">
      <div class="card-header d-flex justify-content-between"><span><i class="bi bi-cart3"></i> Current sale</span>
        <button class="btn btn-sm btn-outline-danger" id="clearCart" type="button">Clear</button></div>
      <div class="card-body p-0">
        <div class="table-responsive" style="max-height:260px;overflow:auto">
          <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Item</th><th style="width:120px">Qty</th><th class="text-end">Subtotal</th><th></th></tr></thead>
            <tbody id="cartBody"><tr><td colspan="4" class="text-center text-muted py-4">Tap a product to add it.</td></tr></tbody>
          </table>
        </div>
        <div class="p-3 border-top">
          <div class="d-flex justify-content-between fs-5"><span>Total</span><strong id="cartTotal"><?= CURRENCY ?>0.00</strong></div>
          <label class="form-label mt-2 mb-1">Amount received (<?= CURRENCY ?>)</label>
          <input type="number" min="0" step="0.01" class="form-control form-control-lg" id="received" placeholder="0.00">
          <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="creditSale"><label class="form-check-label" for="creditSale">Record unpaid balance as customer utang</label></div>
          <div id="creditFields" class="row g-2 mt-1 d-none"><div class="col-12"><input class="form-control" id="customerName" maxlength="100" placeholder="Customer name"></div><div class="col-12"><input class="form-control" id="customerContact" maxlength="50" placeholder="Contact (optional)"></div></div>
          <div class="d-flex flex-wrap gap-1 mt-2" id="quickCash"></div>
          <div class="d-flex justify-content-between align-items-center mt-3"><span>Change</span><span class="change-box" id="changeAmt"><?= CURRENCY ?>0.00</span></div>
          <div id="posMsg" class="small mt-2"></div>
          <button class="btn btn-success w-100 btn-lg mt-2" id="confirmBtn" disabled><i class="bi bi-check2-circle"></i> Confirm sale</button>
        </div>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
