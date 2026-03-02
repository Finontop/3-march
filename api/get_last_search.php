<?php
// ════════════════════════════════════════════════════════════════
//  get_last_search.php
//  GET  ?buyer_id=123
//
//  Returns the most recent search session for this buyer,
//  including the full results JSON so the frontend can restore
//  results on any device without burning another credit.
//
//  Response:
//    { success: true, session: { id, product, city, state,
//      quantity, unit, budget_min, budget_max,
//      total_results, created_at, results: { ...allData } } }
//  or
//    { success: true, session: null }   (no searches yet)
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

    $stmt = $db->prepare(
        "SELECT id, product, city, state, quantity, unit,
                budget_min, budget_max, total_results,
                results_data, created_at
           FROM search_sessions
          WHERE buyer_id = ?
          ORDER BY created_at DESC
          LIMIT 1"
    );
    $stmt->execute([$buyerId]);
    $row = $stmt->fetch();

    if (!$row) {
        jsonOut(['success' => true, 'session' => null]);
    }

    // Decode stored JSON blob back into object
    $results = json_decode($row['results_data'], true);
    unset($row['results_data']);   // don't send the raw string

    // Cast numeric columns
    $row['id']            = (int)$row['id'];
    $row['budget_min']    = (int)$row['budget_min'];
    $row['budget_max']    = (int)$row['budget_max'];
    $row['total_results'] = (int)$row['total_results'];
    $row['results']       = $results ?? [];

    jsonOut(['success' => true, 'session' => $row]);

} catch (PDOException $e) {
    error_log('get_last_search.php PDO error: ' . $e->getMessage());
    jsonOut(['success' => false, 'error' => 'Database error. Please try again.'], 500);
}
