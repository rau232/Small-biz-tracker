<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('admin');

$staff = db_all("SELECT id, full_name FROM users WHERE role = 'staff' ORDER BY full_name");
$userId = (int) ($_GET['user_id'] ?? 0);
$event = $_GET['event'] ?? 'all';
$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');
if (!in_array($event, ['all', 'login', 'logout', 'other'], true)) $event = 'all';
if ($userId && !array_filter($staff, fn($u) => (int) $u['id'] === $userId)) $userId = 0;
$where = ["u.role = 'staff'"];
$params = [];
if ($userId) { $where[] = 'l.user_id = ?'; $params[] = $userId; }
if ($event === 'login' || $event === 'logout') { $where[] = 'l.action = ?'; $params[] = $event; }
elseif ($event === 'other') { $where[] = "l.action NOT IN ('login','logout')"; }
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'DATE(l.created_at) >= ?'; $params[] = $from; }
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'DATE(l.created_at) <= ?'; $params[] = $to; }
$W = implode(' AND ', $where);
$total = (int) db_val("SELECT COUNT(*) FROM activity_logs l JOIN users u ON u.id = l.user_id WHERE $W", $params);
[$off, $per, $page, $pages] = paginate($total, 20);
$logs = db_all("SELECT l.*, u.full_name, u.username FROM activity_logs l JOIN users u ON u.id = l.user_id WHERE $W ORDER BY l.created_at DESC, l.id DESC LIMIT $per OFFSET $off", $params);

$pageTitle = 'Staff Activity'; $active = 'activity';
require __DIR__ . '/../includes/header.php';
?>
<div class="card mb-3"><div class="card-body"><form method="get" class="row g-2 align-items-end">
  <div class="col-md-3"><label class="form-label small">Staff member</label><select name="user_id" class="form-select"><option value="0">All staff</option><?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $userId === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small">Activity</label><select name="event" class="form-select"><option value="all" <?= $event === 'all' ? 'selected' : '' ?>>All activity</option><option value="login" <?= $event === 'login' ? 'selected' : '' ?>>Logins</option><option value="logout" <?= $event === 'logout' ? 'selected' : '' ?>>Logouts</option><option value="other" <?= $event === 'other' ? 'selected' : '' ?>>Other activity</option></select></div>
  <div class="col-md-2"><label class="form-label small">From</label><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
  <div class="col-md-2"><label class="form-label small">To</label><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
  <div class="col-md-3 d-flex gap-2"><button class="btn btn-success flex-fill"><i class="bi bi-funnel"></i> Filter</button><a class="btn btn-outline-secondary" href="activity.php">Reset</a></div>
</form></div></div>
<div class="card"><div class="card-header d-flex justify-content-between"><span>Staff sign-ins, sign-outs, and activity</span><span class="small text-muted">Times shown in Philippine Time (UTC+8)</span></div>
<div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Date and time (PHT)</th><th>Staff</th><th>Event</th><th>Details</th></tr></thead><tbody>
<?php foreach ($logs as $log): ?><tr>
  <td class="text-nowrap"><?= dt($log['created_at']) ?><div class="small text-muted">PHT (UTC+8)</div></td>
  <td><?= e($log['full_name']) ?><div class="small text-muted">@<?= e($log['username']) ?></div></td>
  <td><span class="badge text-bg-<?= $log['action'] === 'login' ? 'success' : ($log['action'] === 'logout' ? 'secondary' : ($log['action'] === 'login_failed' ? 'danger' : 'primary')) ?>"><?= e(ucwords(str_replace('_', ' ', $log['action']))) ?></span></td>
  <td class="small"><?= e($log['details']) ?></td>
</tr><?php endforeach; if (!$logs): ?><tr><td colspan="4" class="text-center text-muted py-4">No staff activity matches these filters.</td></tr><?php endif; ?></tbody></table></div>
<div class="card-footer bg-white"><?= pagination_html($page, $pages) ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
