<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
require_module('expenses');
$me = current_user();
$isAdmin = $me['role'] === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['action'] ?? '';
    if ($a === 'save') {
        $id = (int) ($_POST['id'] ?? 0); $cat = (int) $_POST['category_id']; $desc = trim($_POST['description'] ?? '');
        $amt = round((float) ($_POST['amount'] ?? 0), 2); $date = $_POST['expense_date'] ?? '';
        $okDate = DateTime::createFromFormat('Y-m-d', $date) !== false && $date <= date('Y-m-d');
        if ($desc === '' || $amt <= 0 || !$okDate || !db_one('SELECT id FROM expense_categories WHERE id = ?', [$cat])) {
            flash('error', 'Please enter a description, a category, an amount above zero and a valid date (not in the future).');
        } elseif ($id) {
            if (!$isAdmin && !db_one('SELECT id FROM expenses WHERE id = ? AND user_id = ?', [$id, (int) $me['id']])) { flash('error', 'You can only edit your own expense records.'); redirect($_SERVER['REQUEST_URI']); }
            db_exec('UPDATE expenses SET category_id=?, description=?, amount=?, expense_date=? WHERE id=?', [$cat, $desc, $amt, $date, $id]);
            log_activity('expense_edit', "$desc " . number_format($amt, 2)); flash('success', 'Expense updated.');
        } else {
            db_exec('INSERT INTO expenses (category_id, description, amount, expense_date, user_id) VALUES (?,?,?,?,?)', [$cat, $desc, $amt, $date, $me['id']]);
            log_activity('expense_add', "$desc " . number_format($amt, 2)); flash('success', 'Expense recorded.');
        }
    } elseif ($a === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if (!$isAdmin && !db_one('SELECT id FROM expenses WHERE id = ? AND user_id = ?', [$id, (int) $me['id']])) { flash('error', 'You can only delete your own expense records.'); redirect($_SERVER['REQUEST_URI']); }
        db_exec('DELETE FROM expenses WHERE id = ?', [$id]); log_activity('expense_delete', 'Expense ID ' . $id); flash('success', 'Expense deleted.');
    } elseif ($a === 'add_category') {
        if (!$isAdmin) { flash('error', 'Only the admin can add expense categories.'); redirect($_SERVER['REQUEST_URI']); }
        $n = trim($_POST['category_name'] ?? '');
        if ($n === '') flash('error', 'Category name is required.');
        elseif (db_one('SELECT id FROM expense_categories WHERE name = ?', [$n])) flash('error', 'That category already exists.');
        else { db_exec('INSERT INTO expense_categories (name) VALUES (?)', [$n]); flash('success', 'Category added.'); }
    }
    redirect($_SERVER['REQUEST_URI']);
}

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$cat = (int) ($_GET['cat'] ?? 0); $day = $_GET['day'] ?? '';
$where = ["DATE_FORMAT(e.expense_date,'%Y-%m') = ?"]; $params = [$month];
if (!$isAdmin) { $where[] = 'e.user_id = ?'; $params[] = (int) $me['id']; }
if ($cat) { $where[] = 'e.category_id = ?'; $params[] = $cat; }
if ($day !== '') { $where[] = 'e.expense_date = ?'; $params[] = $day; }
$W = implode(' AND ', $where);
$total = (float) db_val("SELECT COALESCE(SUM(e.amount),0) FROM expenses e WHERE $W", $params);
$count = (int) db_val("SELECT COUNT(*) FROM expenses e WHERE $W", $params);
$todayTotal = (float) db_val('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date = CURDATE()' . ($isAdmin ? '' : ' AND user_id = ?'), $isAdmin ? [] : [(int) $me['id']]);
[$off, $per, $page, $pages] = paginate($count);
$rows = db_all("SELECT e.*, c.name category, u.full_name FROM expenses e JOIN expense_categories c ON c.id = e.category_id LEFT JOIN users u ON u.id = e.user_id WHERE $W ORDER BY e.expense_date DESC, e.id DESC LIMIT $per OFFSET $off", $params);
$byCat = db_all('SELECT c.name, SUM(e.amount) t FROM expenses e JOIN expense_categories c ON c.id = e.category_id WHERE DATE_FORMAT(e.expense_date,"%Y-%m") = ?' . ($isAdmin ? '' : ' AND e.user_id = ?') . ' GROUP BY c.id, c.name ORDER BY t DESC', $isAdmin ? [$month] : [$month, (int) $me['id']]);
$cats = db_all('SELECT * FROM expense_categories ORDER BY name');

$pageTitle = 'Expense Management'; $active = 'expenses';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Expenses today</div><div class="value"><?= peso($todayTotal) ?></div></div></div></div>
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Expenses (<?= e(date('F Y', strtotime($month . '-01'))) ?>, filtered)</div><div class="value"><?= peso($total) ?></div></div></div></div>
  <div class="col-md-4"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Records</div><div class="value"><?= $count ?></div></div></div></div>
</div>
<div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end" method="get">
  <div class="col-6 col-md-2"><label class="form-label small mb-1">Month</label><input type="month" class="form-control" name="month" value="<?= e($month) ?>"></div>
  <div class="col-6 col-md-2"><label class="form-label small mb-1">Specific day</label><input type="date" class="form-control" name="day" value="<?= e($day) ?>"></div>
  <div class="col-6 col-md-3"><label class="form-label small mb-1">Category</label><select class="form-select" name="cat"><option value="0">All</option>
    <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-6 col-md-2"><button class="btn btn-outline-success w-100"><i class="bi bi-funnel"></i> Filter</button></div>
  <div class="col-12 col-md-3 d-flex gap-2"><button type="button" class="btn btn-success flex-fill" onclick="openExpense()"><i class="bi bi-plus-lg"></i> Add expense</button>
    <?php if ($isAdmin): ?><button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#ecatModal" title="Add category"><i class="bi bi-tags"></i></button><?php endif; ?></div>
</form></div></div>

<div class="row g-3">
  <div class="col-xl-8"><div class="card"><div class="card-header">Expense records</div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Date</th><th>Description</th><th>Category</th><th class="text-end">Amount</th><th class="text-end">Actions</th></tr></thead><tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td class="text-nowrap"><?= dt($r['expense_date'], 'M d, Y') ?></td><td><?= e($r['description']) ?></td><td><span class="badge text-bg-light border"><?= e($r['category']) ?></span></td>
          <td class="text-end fw-semibold"><?= peso($r['amount']) ?></td>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary" onclick='openExpense(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'><i class="bi bi-pencil"></i></button>
            <form method="post" class="d-inline" data-confirm="Delete this expense record?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>">
              <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">No expenses found.</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div></div></div>
  <div class="col-xl-4"><div class="card"><div class="card-header">By category (<?= e(date('M Y', strtotime($month . '-01'))) ?>)</div>
    <table class="table table-sm mb-0"><tbody>
      <?php foreach ($byCat as $b): ?><tr><td><?= e($b['name']) ?></td><td class="text-end"><?= peso($b['t']) ?></td></tr><?php endforeach;
      if (!$byCat): ?><tr><td class="text-center text-muted py-3">No data.</td></tr><?php endif; ?></tbody></table></div></div>
</div>

<div class="modal fade" id="expModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="x_id" value="0">
  <div class="modal-header"><h5 class="modal-title" id="x_title">Add expense</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-12"><label class="form-label">Description *</label><input class="form-control" name="description" id="x_desc" required maxlength="200"></div>
    <div class="col-md-6"><label class="form-label">Category *</label><select class="form-select" name="category_id" id="x_cat" required>
      <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label">Amount (<?= CURRENCY ?>) *</label><input type="number" step="0.01" min="0.01" class="form-control" name="amount" id="x_amt" required></div>
    <div class="col-md-6"><label class="form-label">Date *</label><input type="date" class="form-control" name="expense_date" id="x_date" max="<?= date('Y-m-d') ?>" required></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Save</button></div>
</form></div></div>
<?php if ($isAdmin): ?><div class="modal fade" id="ecatModal" tabindex="-1"><div class="modal-dialog modal-sm"><form method="post" class="modal-content">
  <?= csrf_field() ?><input type="hidden" name="action" value="add_category">
  <div class="modal-header"><h5 class="modal-title">New expense category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><input class="form-control" name="category_name" required maxlength="60"></div>
  <div class="modal-footer"><button class="btn btn-success">Add</button></div></form></div></div><?php endif; ?>
<?php
$today = date('Y-m-d');
$extraScripts = <<<JS
<script>
function openExpense(r) {
  document.getElementById('x_title').textContent = r ? 'Edit expense' : 'Add expense';
  document.getElementById('x_id').value = r ? r.id : 0;
  document.getElementById('x_desc').value = r ? r.description : '';
  document.getElementById('x_cat').value = r ? r.category_id : document.getElementById('x_cat').options[0].value;
  document.getElementById('x_amt').value = r ? r.amount : '';
  document.getElementById('x_date').value = r ? r.expense_date : '$today';
  new bootstrap.Modal(document.getElementById('expModal')).show();
}
</script>
JS;
require __DIR__ . '/../includes/footer.php'; ?>
