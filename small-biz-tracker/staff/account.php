<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('staff');
require_once __DIR__ . '/../includes/account_form.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrf_check(); handle_account_post(); redirect($_SERVER['REQUEST_URI']); }
$pageTitle = 'My Account'; $active = 'account';
require __DIR__ . '/../includes/header.php';
?>
<div class="row"><div class="col-lg-7"><?php render_account_forms(); ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
