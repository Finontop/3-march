<?php
// ════════════════════════════════════════════════════════════════
//  sync_seller_profile.php  —  place in /api/
//
//  GET  ?seller_id=123
//    Returns stored extended profile fields so any device gets
//    the correct sellerDetails on login.
//
//  POST { seller_id, business_type, gst_number, employees,
//         annual_turnover, products_offered }
//    Upserts the row. Safe to call on every onboard.html save.
//    Never touches the sellers table (name, city etc stay there).
// ════════════════════════════════════════════════════════════════

require_once __DIR__ . '/db.php';   // ← shared PDO + jsonOut()

$method = $_SERVER['REQUEST_METHOD'];

// ── GET ──────────────────────────────────────────────────────────
if ($method === 'GET') {
    $sellerId = (int)($_GET['seller_id'] ?? 0);
    if (!$sellerId) jsonOut(['success'=>false,'error'=>'seller_id required'],400);

    try {
        $stmt = getDB()->prepare(
            "SELECT business_type, gst_number, employees,
                    annual_turnover, products_offered
               FROM seller_details WHERE seller_id = ? LIMIT 1"
        );
        $stmt->execute([$sellerId]);
        jsonOut(['success'=>true,'details'=>$stmt->fetch() ?: null]);
    } catch (PDOException $e) {
        error_log('sync_seller_profile GET: '.$e->getMessage());
        jsonOut(['success'=>false,'error'=>'Database error'],500);
    }
}

// ── POST ─────────────────────────────────────────────────────────
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!$body) jsonOut(['success'=>false,'error'=>'Invalid JSON'],400);

    $sellerId = (int)($body['seller_id'] ?? 0);
    if (!$sellerId) jsonOut(['success'=>false,'error'=>'seller_id required'],400);

    try {
        getDB()->prepare(
            "INSERT INTO seller_details
                 (seller_id, business_type, gst_number, employees,
                  annual_turnover, products_offered)
             VALUES (?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE
               business_type    = VALUES(business_type),
               gst_number       = VALUES(gst_number),
               employees        = VALUES(employees),
               annual_turnover  = VALUES(annual_turnover),
               products_offered = VALUES(products_offered),
               updated_at       = NOW()"
        )->execute([
            $sellerId,
            trim($body['business_type']    ?? ''),
            trim($body['gst_number']       ?? ''),
            trim($body['employees']        ?? ''),
            trim($body['annual_turnover']  ?? ''),
            trim($body['products_offered'] ?? ''),
        ]);
        jsonOut(['success'=>true]);
    } catch (PDOException $e) {
        error_log('sync_seller_profile POST: '.$e->getMessage());
        jsonOut(['success'=>false,'error'=>'Database error'],500);
    }
}

jsonOut(['success'=>false,'error'=>'Method not allowed'],405);
