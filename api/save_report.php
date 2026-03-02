<?php
// ════════════════════════════════════════════════════════════════
//  save_report.php  —  place in /api/
//
//  POST { seller_id, strategy, competitors, top_competitor,
//         run_label, competitor_count, keyword_count }
//
//  Called by dashboard.js immediately after seller_research.php
//  returns successfully. Stores the full JSON blobs so any device
//  can restore the report without re-running analysis.
//
//  Keeps only the last 10 reports per seller to avoid table bloat.
//
//  Returns: { success: true, report_id: 42 }
// ════════════════════════════════════════════════════════════════

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
    jsonOut(['success'=>false,'error'=>'POST required'],405);

$body = json_decode(file_get_contents('php://input'), true);
if (!$body) jsonOut(['success'=>false,'error'=>'Invalid JSON'],400);

$sellerId = (int)($body['seller_id'] ?? 0);
$strategy = $body['strategy'] ?? null;
if (!$sellerId || empty($strategy))
    jsonOut(['success'=>false,'error'=>'seller_id and strategy required'],400);

$runLabel    = trim($body['run_label'] ?? '') ?: date('d M Y, h:i A');
$compCount   = (int)($body['competitor_count'] ?? count($body['competitors'] ?? []));
$kwCount     = (int)($body['keyword_count']    ?? count($strategy['keyword_targets'] ?? []));

try {
    $db = getDB();

    $db->prepare(
        "INSERT INTO seller_reports
             (seller_id, strategy_json, competitors_json, top_competitor_json,
              competitor_count, keyword_count, run_label)
         VALUES (?,?,?,?,?,?,?)"
    )->execute([
        $sellerId,
        json_encode($strategy,                    JSON_UNESCAPED_UNICODE),
        json_encode($body['competitors']  ?? [],  JSON_UNESCAPED_UNICODE),
        json_encode($body['top_competitor'] ?? null, JSON_UNESCAPED_UNICODE),
        $compCount, $kwCount, $runLabel,
    ]);
    $reportId = (int)$db->lastInsertId();

    // Prune: keep only the most recent 10 reports per seller
    $db->prepare(
        "DELETE FROM seller_reports
          WHERE seller_id = ?
            AND id NOT IN (
              SELECT id FROM (
                SELECT id FROM seller_reports
                WHERE seller_id = ?
                ORDER BY created_at DESC LIMIT 10
              ) t
            )"
    )->execute([$sellerId, $sellerId]);

    jsonOut(['success'=>true,'report_id'=>$reportId]);

} catch (PDOException $e) {
    error_log('save_report.php: '.$e->getMessage());
    jsonOut(['success'=>false,'error'=>'Database error'],500);
}
