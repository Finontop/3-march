<?php
// ════════════════════════════════════════════════════════════════
//  get_credits.php
//  GET  ?buyer_id=123
//
//  Returns the buyer's current credit balance plus usage stats.
//  Creates a preferences row (with default 30 credits) if the
//  buyer has never searched before.
//
//  Response:
//    { success: true, remaining: 27, today_used: 1,
//      this_month_used: 3, total_used: 15 }
// ════════════════════════════════════════════════════════════════

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonOut(['success' => false, 'error' => 'GET required'], 405);
}

$buyerId = (int)($_GET['buyer_id'] ?? 0);
if (!$buyerId) {
    jsonOut(['success' => false, 'error' => 'buyer_id is required'], 400);
}

try {
    $db = getDB();

    // Ensure preferences row exists so new buyers always get a balance
    $db->prepare(
        "INSERT IGNORE INTO buyer_preferences (buyer_id) VALUES (?)"
    )->execute([$buyerId]);

    // ── Current balance ───────────────────────────────────────────
    $stmt = $db->prepare(
        "SELECT credit_balance FROM buyer_preferences WHERE buyer_id = ?"
    );
    $stmt->execute([$buyerId]);
    $balance = (int)($stmt->fetchColumn() ?? 30);

    // ── Credits used today ────────────────────────────────────────
    $stmt = $db->prepare(
        "SELECT COALESCE(SUM(ABS(delta)), 0)
           FROM credit_log
          WHERE buyer_id  = ?
            AND delta     < 0
            AND DATE(created_at) = CURDATE()"
    );
    $stmt->execute([$buyerId]);
    $todayUsed = (int)$stmt->fetchColumn();

    // ── Credits used this calendar month ─────────────────────────
    $stmt = $db->prepare(
        "SELECT COALESCE(SUM(ABS(delta)), 0)
           FROM credit_log
          WHERE buyer_id  = ?
            AND delta     < 0
            AND YEAR(created_at)  = YEAR(CURDATE())
            AND MONTH(created_at) = MONTH(CURDATE())"
    );
    $stmt->execute([$buyerId]);
    $monthUsed = (int)$stmt->fetchColumn();

    // ── Total credits ever used ───────────────────────────────────
    $stmt = $db->prepare(
        "SELECT COALESCE(SUM(ABS(delta)), 0)
           FROM credit_log
          WHERE buyer_id = ? AND delta < 0"
    );
    $stmt->execute([$buyerId]);
    $totalUsed = (int)$stmt->fetchColumn();

    jsonOut([
        'success'          => true,
        'remaining'        => $balance,
        'today_used'       => $todayUsed,
        'this_month_used'  => $monthUsed,
        'total_used'       => $totalUsed,
    ]);

} catch (PDOException $e) {
    error_log('get_credits.php PDO error: ' . $e->getMessage());
    jsonOut(['success' => false, 'error' => 'Database error. Please try again.'], 500);
}
