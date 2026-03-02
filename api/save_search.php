<?php
// ════════════════════════════════════════════════════════════════
//  save_search.php
//  POST  { buyer_id, product, city, state, quantity, unit,
//          budget_min, budget_max, results }
//
//  Logic:
//   1. Ensure buyer has a preferences row (creates with 30 credits)
//   2. Check if same product+city was searched within 24 h  →  cache hit
//      (update results if new search has more, but don't deduct a credit)
//   3. If out of credits → return out_of_credits flag
//   4. Insert new search_session with full results JSON
//   5. Deduct 1 credit, log it
//   6. Return { success, session_id, credits_remaining, already_cached }
// ════════════════════════════════════════════════════════════════

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonOut(['success' => false, 'error' => 'POST required'], 405);
}

$raw = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!$body) {
    jsonOut(['success' => false, 'error' => 'Invalid JSON body'], 400);
}

// ── Parse & validate input ───────────────────────────────────────
$buyerId   = (int)($body['buyer_id']   ?? 0);
$product   = trim($body['product']     ?? '');
$city      = trim($body['city']        ?? '');
$state     = trim($body['state']       ?? '');
$quantity  = trim($body['quantity']    ?? '');
$unit      = trim($body['unit']        ?? '');
$budgetMin = (int)($body['budget_min'] ?? 0);
$budgetMax = (int)($body['budget_max'] ?? 0);
$results   = $body['results']          ?? [];     // full allData object from JS

if (!$buyerId || !$product || !$city) {
    jsonOut(['success' => false, 'error' => 'buyer_id, product, and city are required'], 400);
}

try {
    $db = getDB();

    // ── 1. Ensure preferences row exists (default 30 credits) ────
    $db->prepare(
        "INSERT IGNORE INTO buyer_preferences (buyer_id) VALUES (?)"
    )->execute([$buyerId]);

    // ── 2. Read current credit balance ───────────────────────────
    $stmt = $db->prepare(
        "SELECT credit_balance FROM buyer_preferences WHERE buyer_id = ?"
    );
    $stmt->execute([$buyerId]);
    $balance = (int)($stmt->fetchColumn() ?? 0);

    // ── 3. Deduplication check: same product + city in last 24 h ─
    $stmt = $db->prepare(
        "SELECT id, total_results
           FROM search_sessions
          WHERE buyer_id    = ?
            AND LOWER(product) = LOWER(?)
            AND LOWER(city)    = LOWER(?)
            AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
          ORDER BY created_at DESC
          LIMIT 1"
    );
    $stmt->execute([$buyerId, $product, $city]);
    $cached = $stmt->fetch();

    if ($cached) {
        // If this re-search returned more results, silently update the cache
        $newTotal = count($results['db_sellers'] ?? []) + count($results['external'] ?? []);
        if ($newTotal > (int)$cached['total_results']) {
            $db->prepare(
                "UPDATE search_sessions
                    SET results_data  = ?,
                        total_results = ?,
                        updated_at    = NOW()
                  WHERE id = ?"
            )->execute([json_encode($results, JSON_UNESCAPED_UNICODE), $newTotal, $cached['id']]);
        }

        jsonOut([
            'success'           => true,
            'already_cached'    => true,
            'session_id'        => (int)$cached['id'],
            'credits_remaining' => $balance,
        ]);
    }

    // ── 4. Check credits ─────────────────────────────────────────
    if ($balance <= 0) {
        jsonOut([
            'success'           => false,
            'out_of_credits'    => true,
            'credits_remaining' => 0,
            'error'             => 'No analyse credits remaining. Please top up.',
        ]);
    }

    // ── 5. Insert new session ────────────────────────────────────
    $totalResults = count($results['db_sellers'] ?? []) + count($results['external'] ?? []);
    $resultsJson  = json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $db->prepare(
        "INSERT INTO search_sessions
             (buyer_id, product, city, state, quantity, unit,
              budget_min, budget_max, total_results, results_data)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([
        $buyerId, $product, $city, $state,
        $quantity, $unit,
        $budgetMin, $budgetMax,
        $totalResults, $resultsJson,
    ]);
    $sessionId = (int)$db->lastInsertId();

    // ── 6. Deduct 1 credit + write to audit log ──────────────────
    $db->prepare(
        "UPDATE buyer_preferences
            SET credit_balance = credit_balance - 1
          WHERE buyer_id = ?"
    )->execute([$buyerId]);

    $db->prepare(
        "INSERT INTO credit_log (buyer_id, session_id, delta, action)
         VALUES (?, ?, -1, 'search')"
    )->execute([$buyerId, $sessionId]);

    jsonOut([
        'success'           => true,
        'already_cached'    => false,
        'session_id'        => $sessionId,
        'credits_remaining' => $balance - 1,
    ]);

} catch (PDOException $e) {
    // Never expose raw DB errors to client
    error_log('save_search.php PDO error: ' . $e->getMessage());
    jsonOut(['success' => false, 'error' => 'Database error. Please try again.'], 500);
}
