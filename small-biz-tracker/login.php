<?php
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) redirect(home_for(current_user()['role']));

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } elseif (attempt_login($username, $password)) {
        redirect(home_for(current_user()['role']));
    } else {
        $error = 'Invalid username or password, or the account is deactivated.';
    }
}
if (($_GET['msg'] ?? '') === 'disabled') $error = 'Your account was deactivated. Please contact the store owner.';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login | <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/icons/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>
<div class="login-wrap">
  <div class="card login-card shadow-lg">
    <div class="card-body p-4 p-md-5">
      <div class="text-center mb-4">
        <i class="bi bi-shop display-4 text-success"></i>
        <h1 class="h4 mt-2 mb-0"><?= APP_NAME ?></h1>
        <div class="text-muted small">Inventory &amp; sales tracker for sari-sari stores</div>
      </div>
      <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label">Username</label>
          <div class="input-group"><span class="input-group-text"><i class="bi bi-person"></i></span>
            <input class="form-control" name="username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus></div>
        </div>
        <div class="mb-3">
          <label class="form-label">Password</label>
          <div class="input-group"><span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" name="password" id="loginPassword" required>
            <button class="btn btn-outline-secondary" type="button" id="togglePassword" aria-label="Show password" title="Show password"><i class="bi bi-eye"></i></button></div>
        </div>
        <button class="btn btn-success w-100 py-2">Log in</button>
      </form>
    </div>
  </div>
</div>
<script>
document.getElementById('togglePassword').addEventListener('click', function () {
  var password = document.getElementById('loginPassword');
  var showing = password.type === 'password';
  password.type = showing ? 'text' : 'password';
  this.innerHTML = '<i class="bi bi-' + (showing ? 'eye-slash' : 'eye') + '"></i>';
  this.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
  this.title = showing ? 'Hide password' : 'Show password';
});
</script>
</body>
</html>
