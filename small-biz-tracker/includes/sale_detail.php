<?php
/**
 * Shared receipt / transaction detail page.
 * Admin may open any sale; staff may only open their own (server-side check).
 */
require_once __DIR__ . '/functions.php';
require_login();
$user = current_user();
if ($user['role'] === 'staff') require_module('transactions');
$id = (int) ($_GET['id'] ?? 0);
$sale = db_one('SELECT s.*, u.full_name FROM sales s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$id]);
if (!$sale || ($user['role'] !== 'admin' && (int) $sale['user_id'] !== (int) $user['id'])) {
    http_response_code(404);
    flash('error', 'Transaction not found.');
    redirect($user['role'] === 'admin' ? BASE_URL . '/admin/sales.php' : BASE_URL . '/staff/transactions.php');
}
$items = db_all('SELECT * FROM sale_items WHERE sale_id = ?', [$id]);
$debt = db_one('SELECT * FROM customer_debts WHERE sale_id = ?', [$id]);
$profit = 0; foreach ($items as $i) $profit += $i['subtotal'] - $i['unit_cost'] * $i['quantity'];
$admin = $user['role'] === 'admin';
$backUrl = $admin ? BASE_URL . '/admin/sales.php' : BASE_URL . '/staff/transactions.php';
$pageTitle = 'Transaction ' . $sale['receipt_no']; $active = $admin ? 'sales' : 'transactions';
require __DIR__ . '/header.php';
?>
<?php if (isset($_GET['new'])): ?>
  <div class="alert alert-success no-print"><i class="bi bi-check-circle-fill"></i> <strong>Sale saved!</strong> Inventory was updated automatically.
    <a href="<?= BASE_URL ?>/staff/pos.php" class="btn btn-success btn-sm ms-2">New sale</a></div>
<?php endif; ?>
<div class="mb-3"><a class="btn btn-outline-secondary" href="<?= e($backUrl) ?>"><i class="bi bi-arrow-left"></i> Back to <?= $admin ? 'Sales &amp; Transactions' : 'My Transactions' ?></a></div>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="receipt">
      <div class="text-center"><strong><?= e(setting('store_name', APP_NAME)) ?></strong><br>
        <?= e(setting('store_address')) ?><br><?= e(setting('store_contact')) ?></div>
      <hr>
      <div>Receipt: <?= e($sale['receipt_no']) ?></div>
      <div>Date: <?= dt($sale['created_at']) ?></div>
      <div>Cashier: <?= e($sale['full_name']) ?></div>
      <hr>
      <?php foreach ($items as $i): ?>
        <div><?= e($i['product_name']) ?></div>
        <div class="row-i"><span>&nbsp;&nbsp;<?= (int) $i['quantity'] ?> x <?= number_format($i['unit_price'], 2) ?></span><span><?= number_format($i['subtotal'], 2) ?></span></div>
      <?php endforeach; ?>
      <hr>
      <div class="row-i"><strong>TOTAL</strong><strong><?= peso($sale['total_amount']) ?></strong></div>
      <div class="row-i"><span>Cash</span><span><?= peso($sale['amount_received']) ?></span></div>
      <div class="row-i"><span>Change</span><span><?= peso($sale['change_amount']) ?></span></div>
      <?php if ($debt): ?><hr><div><strong>UTANG: <?= e($debt['customer_name']) ?></strong></div><div class="row-i"><span>Balance due</span><strong><?= peso($debt['balance']) ?></strong></div><?php endif; ?>
      <hr>
      <div class="text-center"><?= e(setting('receipt_footer', 'Thank you!')) ?><br><small>Sample receipt - prototype</small></div>
    </div>
  </div>
  <div class="col-lg-6 no-print">
    <div class="card"><div class="card-header">Transaction details</div><div class="card-body">
      <table class="table table-sm mb-3">
        <tr><th>Receipt no.</th><td><?= e($sale['receipt_no']) ?></td></tr>
        <tr><th>Date &amp; time</th><td><?= dt($sale['created_at']) ?></td></tr>
        <tr><th>Recorded by</th><td><?= e($sale['full_name']) ?></td></tr>
        <tr><th>Items sold</th><td><?= count($items) ?> line(s), <?= array_sum(array_column($items, 'quantity')) ?> pc</td></tr>
        <tr><th>Total</th><td><?= peso($sale['total_amount']) ?></td></tr>
        <tr><th>Payment</th><td><?= $debt ? 'Credit / Utang' : 'Cash' ?></td></tr>
        <?php if ($debt): ?><tr><th>Customer</th><td><?= e($debt['customer_name']) ?></td></tr><tr><th>Remaining balance</th><td><?= peso($debt['balance']) ?> (<?= e($debt['status']) ?>)</td></tr><?php endif; ?>
        <?php if ($admin): ?><tr><th>Estimated profit</th><td><?= peso($profit) ?></td></tr><?php endif; ?>
      </table>
      <div class="d-flex gap-2 flex-wrap">
        <button class="btn btn-success" onclick="window.print()"><i class="bi bi-printer"></i> Print receipt</button>
        <a class="btn btn-outline-success" href="<?= BASE_URL ?>/staff/pos.php"><i class="bi bi-cart-plus"></i> New sale</a>
      </div>
      <p class="sample-note mt-3 mb-0">Completed transactions cannot be edited. Only the owner can review them.</p>
    </div></div>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
