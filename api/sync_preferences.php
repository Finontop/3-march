<?php
// ════════════════════════════════════════════════════════════════
//  sync_preferences.php
//
//  GET  ?buyer_id=123
//    → Returns stored preferences (default product, city, state,
//      budgets) so any device gets the right form defaults.
//
//  POST { buyer_id, default_product, city, state,
//         budget_min, budget_max }
//    → Upserts the buyer's preferences on the server.
//      Does NOT touch credit_balance (that's managed by save_search).
//
//  Response (GET):
//    { success: true, preferences: { default_product, city, state,
//      budget_min, budget_max, credit_balance } }
//
//  Response (POST):
//    { success: true }
// ════════════════════════════════════════════════════════════════

require_once __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];

// ── GET — read preferences ────────────────────────────────────────
if ($method === 'GET') {
    $buyerId = (int)($_GET['buyer_id'] ?? 0);
    if (!$buyerId) {
        jsonOut(['success' => false, 'error' => 'buyer_id is required'], 400);
    }

    try {
        $db = getDB();

        // Create row with defaults if first time
        $db->prepare(
            "INSERT IGNORE INTO buyer_preferences (buyer_id) VALUES (?)"
        )->execute([$buyerId]);

        $stmt = $db->prepare(
            "SELECT default_product, city, state,
                    budget_min, budget_max, credit_balance
               FROM buyer_preferences
              WHERE buyer_id = ?"
        );
        $stmt->execute([$buyerId]);
        $prefs = $stmt->fetch();

        // Cast numeric fields
        if ($prefs) {
            $prefs['budget_min']      = (int)$prefs['budget_min'];
            $prefs['budget_max']      = (int)$prefs['budget_max'];
            $prefs['credit_balance']  = (int)$prefs['credit_balance'];
        }

        jsonOut(['success' => true, 'preferences' => $prefs ?: null]);

    } catch (PDOException $e) {
        error_log('sync_preferences GET error: ' . $e->getMessage());
        jsonOut(['success' => false, 'error' => 'Database error.'], 500);
    }
}

// ── POST — write preferences ─────────────────────────────────────
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true);
    if (!$body) {
        jsonOut(['success' => false, 'error' => 'Invalid JSON body'], 400);
    }

    $buyerId = (int)($body['buyer_id'] ?? 0);
    if (!$buyerId) {
        jsonOut(['success' => false, 'error' => 'buyer_id is required'], 400);
    }

    $defaultProduct = trim($body['default_product'] ?? '');
    $city           = trim($body['city']            ?? '');
    $state          = trim($body['state']           ?? '');
    $budgetMin      = (int)($body['budget_min']     ?? 0);
    $budgetMax      = (int)($body['budget_max']     ?? 0);

    try {
        $db = getDB();

        // INSERT if new buyer, UPDATE if existing.
        // Uses ON DUPLICATE KEY to never overwrite credit_balance.
        $stmt = $db->prepare(
            "INSERT INTO buyer_preferences
                 (buyer_id, default_product, city, state, budget_min, budget_max)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               default_product = VALUES(default_product),
               city            = VALUES(city),
               state           = VALUES(state),
               budget_min      = VALUES(budget_min),
               budget_max      = VALUES(budget_max),
               updated_at      = NOW()"
        );
        $stmt->execute([
            $buyerId, $defaultProduct, $city, $state, $budgetMin, $budgetMax,
        ]);

        jsonOut(['success' => true]);

    } catch (PDOException $e) {
        error_log('sync_preferences POST error: ' . $e->getMessage());
        jsonOut(['success' => false, 'error' => 'Database error.'], 500);
    }
}

jsonOut(['success' => false, 'error' => 'Method not allowed'], 405);
