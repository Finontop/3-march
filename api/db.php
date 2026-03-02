<?php
// ════════════════════════════════════════════════════════════════
//  db.php  —  Shared database connection + response helpers
//  Place this file in your  /api/  folder alongside the others.
//  ⚠️  Set your real credentials in the four DB_* constants below.
// ════════════════════════════════════════════════════════════════

define('DB_HOST',    'sql311.infinityfree.com');   // ← your MySQL host
define('DB_NAME',    'if0_41214152_stest');    // ← your database name
define('DB_USER',    'if0_41214152');        // ← your MySQL username
define('DB_PASS',    'LGjkW1eFXy6');            // ← your MySQL password
define('DB_CHARSET', 'utf8mb4');
define("DB_PORT", "3306");

// ── Singleton PDO connection ─────────────────────────────────────
function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST, DB_NAME, DB_CHARSET
    );
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}

// ── Standard JSON output + exit ──────────────────────────────────
function jsonOut(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── Handle CORS preflight ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    jsonOut(['ok' => true]);
}
