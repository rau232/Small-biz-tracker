<?php
require_once __DIR__ . '/functions.php';
require_login();
$me = current_user();
if ($me['role'] === 'staff') require_module('debts');
$isAdmin = $me['role'] === 'admin';
$scope = $isAdmin ? '' : ' AND d.user_id = ?';
$params = $isAdmin ? [] : [(int) $me['id']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $debtId = (int) ($_POST['debt_id'] ?? 0);
    $amount = round((float) ($_POST['amount'] ?? 0), 2);
    $note = trim($_POST['note'] ?? '');
    $conn = db();
    try {
        $conn->begin_transaction();
        $debt = db_one("SELECT d.* FROM customer_debts d WHERE d.id = ? $scope FOR UPDATE", array_merge([$debtId], $params));
        if (!$debt || $debt['status'] !== 'open') throw new RuntimeException('Open debt record not found.');
        if ($amount <= 0 || $amount > (float) $debt['balance']) throw new RuntimeException('Payment must be above zero and no more than the remaining balance.');
        $newBalance = round((float) $debt['balance'] - $amount, 2);
        db_exec('INSERT INTO debt_payments (debt_id, user_id, amount, note) VALUES (?,?,?,?)', [$debtId, (int) $me['id'], $amount, $note ?: null]);
        db_exec("UPDATE customer_debts SET balance = ?, status = ? WHERE id = ?", [$newBalance, $newBalance <= 0 ? 'paid' : 'open', $debtId]);
        log_activity('debt_payment', "Payment " . number_format($amount, 2) . " for debt #$debtId; balance " . number_format($newBalance, 2));
        $conn->commit();
        flash('success', 'Payment recorded. Remaining balance: ' . peso($newBalance));
    } catch (Throwable $e) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
        flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Payment could not be saved.');
    }
    redirect($_SERVER['REQUEST_URI']);
}

$rows = db_all("SELECT d.*, s.receipt_no, u.full_name AS recorded_by FROM customer_debts d LEFT JOIN sales s ON s.id = d.sale_id LEFT JOIN users u ON u.id = d.user_id WHERE 1=1 $scope ORDER BY (d.status = 'open') DESC, d.created_at DESC", $params);
$payments = [];
if ($rows) {
    $ids = array_map(fn($r) => (int) $r['id'], $rows);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all("SELECT p.*, u.full_name FROM debt_payments p LEFT JOIN users u ON u.id = p.user_id WHERE p.debt_id IN ($marks) ORDER BY p.created_at DESC, p.id DESC", $ids) as $pay) $payments[$pay['debt_id']][] = $pay;
}
$pageTitle = 'Customer Debts'; $active = 'debts';
require __DIR__ . '/header.php';
?>
<div class="card"><div class="card-header">Utang ledger</div><div class="table-responsive"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Customer / date</th><th>Sale</th><th>Recorded by</th><th class="text-end">Original</th><th class="text-end">Balance</th><th>Status</th><th>Payment history / action</th></tr></thead><tbody>
<?php foreach ($rows as $d): ?><tr><td><?= e($d['customer_name']) ?><?php if ($d['customer_contact']): ?><div class="small text-muted"><?= e($d['customer_contact']) ?></div><?php endif ?><div class="small text-muted"><?= dt($d['created_at']) ?></div></td>
<td><?= e($d['receipt_no'] ?? 'Manual debt') ?></td><td><?= e($d['recorded_by'] ?? '-') ?></td><td class="text-end"><?= peso($d['original_amount']) ?></td><td class="text-end fw-semibold"><?= peso($d['balance']) ?></td><td><span class="badge text-bg-<?= $d['status'] === 'paid' ? 'success' : 'warning' ?>"><?= e(ucfirst($d['status'])) ?></span></td>
<td><?php if (!empty($payments[$d['id']])): foreach ($payments[$d['id']] as $pay): ?><div class="small"><?= peso($pay['amount']) ?> · <?= dt($pay['created_at']) ?> · <?= e($pay['full_name'] ?? '-') ?><?= $pay['note'] ? ' · ' . e($pay['note']) : '' ?></div><?php endforeach; else: ?><span class="small text-muted">No payments yet</span><?php endif ?>
<?php if ($d['status'] === 'open'): ?><form method="post" class="d-flex gap-1 mt-2"><?= csrf_field() ?><input type="hidden" name="debt_id" value="<?= (int) $d['id'] ?>"><input class="form-control form-control-sm" type="number" name="amount" min="0.01" max="<?= e($d['balance']) ?>" step="0.01" placeholder="Amount" required><input class="form-control form-control-sm" name="note" maxlength="200" placeholder="Note (optional)"><button class="btn btn-sm btn-success">Pay</button></form><?php endif ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No customer debts recorded yet. Use the utang option at checkout for credit sales.</td></tr><?php endif ?></tbody></table></div></div>
<?php require __DIR__ . '/footer.php'; ?>
