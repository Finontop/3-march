<?php
// ════════════════════════════════════════════════════════════════
//  get_report.php  —  place in /api/
//
//  GET  ?seller_id=123
//
//  Returns the most recent saved AI analysis for this seller.
//  Dashboard calls this on every page load — if a report exists
//  it renders immediately on any device, zero credits spent.
//
//  Response (found):
//    { success:true, report:{ id, strategy, competitors,
//      top_competitor, competitor_count, keyword_count,
//      run_label, created_at } }
//
//  Response (none saved yet):
//    { success:true, report:null }
// ════════════════════════════════════════════════════════════════

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET')
    jsonOut(['success'=>false,'error'=>'GET required'],405);

$sellerId = (int)($_GET['seller_id'] ?? 0);
if (!$sellerId) jsonOut(['success'=>false,'error'=>'seller_id required'],400);

try {
    $stmt = getDB()->prepare(
        "SELECT id, strategy_json, competitors_json, top_competitor_json,
                competitor_count, keyword_count, run_label, created_at
           FROM seller_reports
          WHERE seller_id = ?
          ORDER BY created_at DESC
          LIMIT 1"
    );
    $stmt->execute([$sellerId]);
    $row = $stmt->fetch();

    if (!$row) jsonOut(['success'=>true,'report'=>null]);

    jsonOut(['success'=>true,'report'=>[
        'id'               => (int)$row['id'],
        'strategy'         => json_decode($row['strategy_json'],     true) ?? [],
        'competitors'      => json_decode($row['competitors_json'],  true) ?? [],
        'top_competitor'   => json_decode($row['top_competitor_json'],true),
        'competitor_count' => (int)$row['competitor_count'],
        'keyword_count'    => (int)$row['keyword_count'],
        'run_label'        => $row['run_label'],
        'created_at'       => $row['created_at'],
    ]]);

} catch (PDOException $e) {
    error_log('get_report.php: '.$e->getMessage());
    jsonOut(['success'=>false,'error'=>'Database error'],500);
}
