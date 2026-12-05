<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('admin');
require_once __DIR__ . '/../includes/account_form.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'store') {
        $name = trim($_POST['store_name'] ?? ''); $min = (int) ($_POST['default_min_stock'] ?? 5);
        if ($name === '' || $min < 0) flash('error', 'Store name is required and the default minimum stock cannot be negative.');
        else {
            set_setting('store_name', $name); set_setting('store_address', trim($_POST['store_address'] ?? ''));
            set_setting('store_contact', trim($_POST['store_contact'] ?? '')); set_setting('receipt_footer', trim($_POST['receipt_footer'] ?? ''));
            set_setting('default_min_stock', (string) $min);
            log_activity('settings', 'Updated store settings'); flash('success', 'Store settings saved.');
        }
    } elseif (($_POST['action'] ?? '') === 'recheck') {
        foreach (db_all('SELECT id FROM products WHERE is_archived = 0') as $p) check_stock_alert((int) $p['id']);
        flash('success', 'Stock alerts re-checked for all products.');
    } else handle_account_post();
    redirect($_SERVER['REQUEST_URI']);
}
$pageTitle = 'Settings'; $active = 'settings';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-3"><div class="col-lg-6">
  <div class="card"><div class="card-header">Store information &amp; inventory settings</div><div class="card-body">
    <form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="store">
      <div class="col-12"><label class="form-label">Store name</label><input class="form-control" name="store_name" value="<?= e(setting('store_name')) ?>" required maxlength="100"></div>
      <div class="col-12"><label class="form-label">Address</label><input class="form-control" name="store_address" value="<?= e(setting('store_address')) ?>" maxlength="200"></div>
      <div class="col-md-6"><label class="form-label">Contact</label><input class="form-control" name="store_contact" value="<?= e(setting('store_contact')) ?>" maxlength="100"></div>
      <div class="col-md-6"><label class="form-label">Default minimum stock</label><input type="number" min="0" class="form-control" name="default_min_stock" value="<?= (int) setting('default_min_stock', '5') ?>">
        <div class="form-text">Used as the starting value when adding a new product.</div></div>
      <div class="col-12"><label class="form-label">Receipt footer message</label><input class="form-control" name="receipt_footer" value="<?= e(setting('receipt_footer')) ?>" maxlength="150"></div>
      <div class="col-12 d-flex gap-2"><button class="btn btn-success">Save settings</button></div>
    </form>
    <hr><form method="post" class="d-flex align-items-center gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="recheck">
      <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-repeat"></i> Re-check low-stock alerts</button><span class="small text-muted">Use after changing minimum-stock levels.</span></form>
  </div></div>
</div><div class="col-lg-6"><?php render_account_forms(); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
