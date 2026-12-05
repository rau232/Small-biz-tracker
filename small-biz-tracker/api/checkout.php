<?php
/**
 * POS checkout endpoint (JSON). Used by staff and admin.
 * Everything happens in ONE database transaction:
 *   lock products -> validate stock -> insert sale + items -> deduct stock -> log movements -> commit
 */
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json');

function fail(string $msg, int $code = 422): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

if (!is_logged_in()) fail('Please log in again.', 401);
require_login();                       // re-validates the account is still active
if (!can_access_module('pos')) fail('Your account does not have permission to use the POS.', 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Invalid request.', 405);
if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) fail('Security token expired. Refresh the page.', 419);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in) || empty($in['items']) || !is_array($in['items'])) fail('The cart is empty.');
$received = round((float) ($in['received'] ?? 0), 2);
$credit = !empty($in['credit']);
$customerName = trim((string) ($in['customer_name'] ?? ''));
$customerContact = trim((string) ($in['customer_contact'] ?? ''));

// merge duplicate lines & validate quantities
$lines = [];
foreach ($in['items'] as $it) {
    $pid = (int) ($it['id'] ?? 0); $q = (int) ($it['qty'] ?? 0);
    if ($pid <= 0 || $q <= 0) fail('Invalid item or quantity in the cart.');
    $lines[$pid] = ($lines[$pid] ?? 0) + $q;
}
ksort($lines);   // consistent lock order prevents deadlocks
$user = current_user();
$conn = db();

try {
    $conn->begin_transaction();
    $total = 0.0; $rows = [];
    foreach ($lines as $pid => $q) {
        $p = db_one('SELECT id, name, quantity, selling_price, cost_price, is_archived FROM products WHERE id = ? FOR UPDATE', [$pid]);
        if (!$p || $p['is_archived']) throw new RuntimeException('A product in the cart is no longer available.');
        if ($q > (int) $p['quantity']) throw new RuntimeException("Not enough stock for {$p['name']}. Available: {$p['quantity']}.");
        $sub = round($q * (float) $p['selling_price'], 2);
        $total += $sub;
        $rows[] = [$p, $q, $sub];
    }
    $total = round($total, 2);
    if ($received < 0) throw new RuntimeException('Amount received cannot be negative.');
    if ($credit) {
        if ($customerName === '' || mb_strlen($customerName) > 100) throw new RuntimeException('Enter a valid customer name for the debt record.');
        if (mb_strlen($customerContact) > 50) throw new RuntimeException('Customer contact must be 50 characters or fewer.');
        if ($received >= $total) throw new RuntimeException('The received amount must be less than the total for a credit sale.');
        $change = 0;
    } else {
        if ($received + 0.001 < $total) throw new RuntimeException('Amount received is less than the total (' . peso($total) . ').');
        $change = round($received - $total, 2);
    }

    $tmp = 'TMP-' . bin2hex(random_bytes(6));
    db_exec('INSERT INTO sales (receipt_no, user_id, total_amount, amount_received, change_amount, payment_type) VALUES (?,?,?,?,?,?)',
        [$tmp, (int) $user['id'], $total, $received, $change, $credit ? 'credit' : 'cash']);
    $saleId = db_id();
    $receiptNo = 'SBT-' . date('Ymd') . '-' . str_pad((string) $saleId, 4, '0', STR_PAD_LEFT);
    db_exec('UPDATE sales SET receipt_no = ? WHERE id = ?', [$receiptNo, $saleId]);

    if ($credit) {
        $balance = round($total - $received, 2);
        db_exec('INSERT INTO customer_debts (customer_name, customer_contact, sale_id, original_amount, balance, user_id) VALUES (?,?,?,?,?,?)',
            [$customerName, $customerContact ?: null, $saleId, $total, $balance, (int) $user['id']]);
        $debtId = db_id();
        log_activity('debt_record', "Debt #$debtId for $customerName; original " . number_format($total, 2) . ", balance " . number_format($balance, 2));
        if ($received > 0) {
            db_exec('INSERT INTO debt_payments (debt_id, user_id, amount, note) VALUES (?,?,?,?)',
                [$debtId, (int) $user['id'], $received, 'Initial payment at sale']);
            log_activity('debt_payment', "Initial payment " . number_format($received, 2) . " for debt #$debtId ($customerName)");
        }
    }

    foreach ($rows as [$p, $q, $sub]) {
        $after = (int) $p['quantity'] - $q;
        db_exec('INSERT INTO sale_items (sale_id, product_id, product_name, quantity, unit_price, unit_cost, subtotal) VALUES (?,?,?,?,?,?,?)',
            [$saleId, (int) $p['id'], $p['name'], $q, (float) $p['selling_price'], (float) $p['cost_price'], $sub]);
        db_exec('UPDATE products SET quantity = ? WHERE id = ?', [$after, (int) $p['id']]);
        record_movement((int) $p['id'], (int) $user['id'], 'sale', -$q, $after, $saleId, "Sale $receiptNo");
    }
    $conn->commit();
} catch (RuntimeException $ex) {
    $conn->rollback();
    fail($ex->getMessage());
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $x) {}
    fail('Could not save the sale. Nothing was changed. Please try again.', 500);
}

// After commit: low-stock check + notify owner, then log
$alerts = [];
foreach (array_keys($lines) as $pid) {
    check_stock_alert((int) $pid);
    $p = db_one('SELECT name, quantity, min_stock FROM products WHERE id = ?', [(int) $pid]);
    if ($p && $p['quantity'] <= $p['min_stock']) $alerts[] = $p['name'] . ($p['quantity'] <= 0 ? ' is now OUT OF STOCK' : ' is low (' . $p['quantity'] . ' left)');
}
log_activity($credit ? 'credit_sale' : 'sale', "Recorded " . ($credit ? "credit sale for $customerName, balance " . number_format($total - $received, 2) : "sale") . " $receiptNo total " . number_format($total, 2));

echo json_encode(['ok' => true, 'sale_id' => $saleId, 'receipt_no' => $receiptNo, 'total' => $total, 'change' => $change, 'alerts' => $alerts]);
