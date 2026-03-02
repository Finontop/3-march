<?php
/**
 * GST Lookup — gstincheck.co.in
 * GET /api/gst-lookup.php?gstin=24ENAPP6835H1ZU
 * FREE KEY: https://gstincheck.co.in/ → Enter email → Copy key
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// ─────────────────────────────────────────────────────────────
$GST_API_KEY = 'd51faa1ed67649dadc281516daf2ef4f';  // ← gstincheck.co.in key
// ─────────────────────────────────────────────────────────────

$gstin = strtoupper(trim($_GET['gstin'] ?? ''));

if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
    echo json_encode(['success' => false, 'error' => 'Invalid GSTIN format']);
    exit;
}

// ── STATE MAP ──
$gst_states = [
    '01'=>'Jammu & Kashmir','02'=>'Himachal Pradesh','03'=>'Punjab','04'=>'Chandigarh',
    '05'=>'Uttarakhand','06'=>'Haryana','07'=>'Delhi','08'=>'Rajasthan','09'=>'Uttar Pradesh',
    '10'=>'Bihar','11'=>'Sikkim','12'=>'Arunachal Pradesh','13'=>'Nagaland','14'=>'Manipur',
    '15'=>'Mizoram','16'=>'Tripura','17'=>'Meghalaya','18'=>'Assam','19'=>'West Bengal',
    '20'=>'Jharkhand','21'=>'Odisha','22'=>'Chhattisgarh','23'=>'Madhya Pradesh','24'=>'Gujarat',
    '25'=>'Daman & Diu','26'=>'Dadra & Nagar Haveli','27'=>'Maharashtra','28'=>'Andhra Pradesh (old)',
    '29'=>'Karnataka','30'=>'Goa','31'=>'Lakshadweep','32'=>'Kerala','33'=>'Tamil Nadu',
    '34'=>'Puducherry','35'=>'Andaman & Nicobar','36'=>'Telangana','37'=>'Andhra Pradesh','38'=>'Ladakh'
];
$state_code = substr($gstin, 0, 2);
$state_name = $gst_states[$state_code] ?? $state_code;

// ── NBA → CATEGORY SLUG MAP ──
function mapNBAtoCategory(array $nba, string $ctb): string {
    $text = strtolower(implode(' ', $nba) . ' ' . $ctb);
    if (str_contains($text, 'manufacture'))   return 'manufacturer';
    if (str_contains($text, 'wholesale'))      return 'wholesale';
    if (str_contains($text, 'retail'))         return 'retailer';
    if (str_contains($text, 'export'))         return 'exporter';
    if (str_contains($text, 'import'))         return 'importer';
    if (str_contains($text, 'service'))        return 'service';
    if (str_contains($text, 'works contract')) return 'contractor';
    if (str_contains($text, 'e-commerce'))     return 'ecommerce';
    if (str_contains($text, 'agent'))          return 'agent';
    return 'trader';
}

// ── NO KEY = FALLBACK ──
if (empty($GST_API_KEY) || $GST_API_KEY === 'PASTE_YOUR_KEY_HERE') {
    echo json_encode([
        'success'  => true, 'gstin' => $gstin, 'state' => $state_name,
        'fallback' => true, 'message' => 'Add API key for full data'
    ]);
    exit;
}

// ── API CALL ──
$url = 'https://sheet.gstincheck.co.in/check/' . $GST_API_KEY . '/' . $gstin;
$ch  = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL            => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 12,
    CURLOPT_SSL_VERIFYPEER => false
]);
$response  = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code === 401) { echo json_encode(['success'=>false,'error'=>'Invalid API key']); exit; }
if ($http_code === 429) { echo json_encode(['success'=>false,'error'=>'Daily limit reached (20/day free)']); exit; }
if ($http_code !== 200) { echo json_encode(['success'=>false,'error'=>'HTTP '.$http_code]); exit; }

$api = json_decode($response, true);
if (!$api || !isset($api['flag']) || !$api['flag']) {
    echo json_encode(['success'=>false,'error'=>'GSTIN not found or inactive']);
    exit;
}

// ── PARSE RESPONSE ──
$data  = $api['data']          ?? [];
$pradr = $data['pradr']['addr'] ?? [];

// Nature of Business Activities (e.g. ["Retail Business","Wholesale Business"])
$nba_raw = $data['nba'] ?? [];
$nba_arr = is_array($nba_raw) ? $nba_raw : [$nba_raw];
$nba_arr = array_filter($nba_arr); // remove empty values

// Constitution of Business
$ctb = $data['ctb'] ?? '';

// Auto-detect category from NBA
$category = mapNBAtoCategory($nba_arr, $ctb);

// Business type human label
$biz_type_map = [
    'Proprietorship'          => 'Proprietor',
    'Partnership'             => 'Partnership Firm',
    'Private Limited Company' => 'Private Limited',
    'Public Limited Company'  => 'Public Limited',
    'HUF'                     => 'HUF',
    'LLP'                     => 'LLP',
    'Society / Club / Trust'  => 'Society',
    'Government Department'   => 'Government',
];
$biz_type = $biz_type_map[$ctb] ?? $ctb;

echo json_encode([
    'success'       => true,
    'gstin'         => $gstin,
    'legal_name'    => $data['lgnm']      ?? '',
    'trade_name'    => $data['tradeNam']  ?? '',
    'address'       => $data['pradr']['adr'] ?? '',
    'city'          => $pradr['dst']      ?? $pradr['loc'] ?? '',
    'state'         => $state_name,
    'pincode'       => $pradr['pncd']     ?? '',
    'business_type' => $biz_type,
    'gst_status'    => $data['sts']       ?? 'Active',
    'taxpayer_type' => $data['dty']       ?? '',
    'nba'           => array_values($nba_arr),
    'nba_string'    => implode(', ', $nba_arr),
    'category_hint' => $category,
    'full_data'     => true
]);
?>