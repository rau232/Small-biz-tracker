<?php
require_once __DIR__ . '/../includes/functions.php';
require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'read_all') {
        db_exec('UPDATE notifications SET is_read = 1 WHERE is_read = 0');
    }
    $back = $_POST['back'] ?? '';
    // only allow redirecting back inside this app
    if ($back === '' || strpos($back, BASE_URL) !== 0 || strpos($back, '//') !== false) $back = BASE_URL . '/admin/dashboard.php';
    redirect($back);
}
redirect(BASE_URL . '/admin/dashboard.php');
