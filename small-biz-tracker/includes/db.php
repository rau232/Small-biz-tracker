<?php
require_once __DIR__ . '/../config/config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function db(): mysqli {
    static $conn = null;
    if ($conn === null) {
        try {
            $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            $conn->set_charset('utf8mb4');
            $conn->query("SET time_zone = '+08:00'");
        } catch (mysqli_sql_exception $e) {
            http_response_code(500);
            die('<h3>Database connection failed.</h3><p>Start MySQL in XAMPP and import <code>database/small_biz_tracker.sql</code>. Check <code>config/config.php</code>.</p>');
        }
    }
    return $conn;
}

/** Prepared statement runner. Param types are detected automatically. */
function db_stmt(string $sql, array $params = []): mysqli_stmt {
    $stmt = db()->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}
function db_all(string $sql, array $params = []): array {
    return db_stmt($sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}
function db_one(string $sql, array $params = []): ?array {
    $r = db_stmt($sql, $params)->get_result()->fetch_assoc();
    return $r ?: null;
}
function db_val(string $sql, array $params = []) {
    $r = db_stmt($sql, $params)->get_result()->fetch_row();
    return $r ? $r[0] : null;
}
/** Run INSERT/UPDATE/DELETE. Returns affected rows. */
function db_exec(string $sql, array $params = []): int {
    $s = db_stmt($sql, $params);
    return $s->affected_rows;
}
function db_id(): int { return (int) db()->insert_id; }
