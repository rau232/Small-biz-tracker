<?php
/**
 * Small Biz Tracker - configuration
 * Default XAMPP settings: user "root", empty password.
 */
// Use the local Laragon database on localhost and InfinityFree credentials on the hosted site.
$__requestHost = strtolower((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST));
$__isLocal = in_array($__requestHost, ['localhost', '127.0.0.1', '::1'], true)
    || str_ends_with($__requestHost, '.test')
    || str_ends_with($__requestHost, '.local');

if ($__isLocal) {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'small_biz_tracker');
    define('DB_USER', 'root');
    define('DB_PASS', '');
} else {
    define('DB_HOST', 'sql302.infinityfree.com');
    define('DB_NAME', 'if0_43617612_small_biz_tracker');
    define('DB_USER', 'if0_43617612');
    define('DB_PASS', 'kRB0OOTcMs56tj');
}


define('APP_NAME', 'Small Biz Tracker');
define('CURRENCY', '₱');
define('PER_PAGE', 15);

date_default_timezone_set('Asia/Manila');

// Base URL path of the project (auto-detected, e.g. "/small-biz-tracker")
$__root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$__doc  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
define('BASE_URL', ($__doc !== '' && strpos($__root, $__doc) === 0) ? substr($__root, strlen($__doc)) : '/small-biz-tracker');
