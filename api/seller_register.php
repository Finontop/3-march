<?php
/**
 * api/seller_register.php — Seller registration (Manual + GST)
 */
ob_start();
ini_set('display_errors', 0);
error_reporting(0);
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require __DIR__ . "/config.php";
require __DIR__ . "/discord.php";

$raw  = file_get_contents("php://input");
$data = json_decode($raw ?: '{}', true) ?: [];

if (!$data || empty($data["email"]) || empty($data["password"])) {
    sendJSON(["success" => false, "error" => "Email and password are required"]);
}

// ── Field extraction ────────────────────────────────────────────
$email    = strtolower(trim($data["email"]));
$password = trim($data["password"]);

// Name: trade_name → legal_name → business_name → name
$name = trim(
    $data["trade_name"]    ??
    $data["legal_name"]    ??
    $data["business_name"] ??
    $data["name"]          ?? ""
);

$category      = trim($data["category"]      ?? "");
$city          = trim($data["city"]          ?? "");
$state         = trim($data["state"]         ?? "");
$contact       = trim($data["phone"]         ?? $data["contact"] ?? "");
$website       = trim($data["website"]       ?? "");
$source        = trim($data["source"]        ?? "manual");

// GST-specific
$gstin         = strtoupper(trim($data["gstin"]         ?? ""));
$legal_name    = trim($data["legal_name"]    ?? "");
$trade_name    = trim($data["trade_name"]    ?? "");
$business_type = trim($data["business_type"] ?? "");
$gst_status    = trim($data["gst_status"]    ?? "Active");
$address       = trim($data["address"]       ?? "");
$pincode       = trim($data["pincode"]       ?? "");
$nba_string    = trim($data["nba_string"]    ?? "");

// ── Validate ────────────────────────────────────────────────────
if (!filter_var($email, FILTER_VALIDATE_EMAIL))
    sendJSON(["success" => false, "error" => "Enter a valid email address."]);
if (strlen($password) < 8)
    sendJSON(["success" => false, "error" => "Password must be at least 8 characters."]);
if (!$name)
    sendJSON(["success" => false, "error" => "Business name is required."]);

// ── Duplicate check ─────────────────────────────────────────────
try {
    $chk = db()->prepare("SELECT id FROM sellers WHERE email = ? LIMIT 1");
    $chk->execute([$email]);
    if ($chk->fetch())
        sendJSON(["success" => false, "error" => "An account with this email already exists. Please sign in."]);
} catch (Exception $e) {}

$hash = password_hash($password, PASSWORD_DEFAULT);

// ── INSERT sellers ──────────────────────────────────────────────
try {
    $stmt = db()->prepare("INSERT INTO sellers
        (name, category, city, state, website, contact, email, password)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$name, $category, $city, $state, $website, $contact, $email, $hash]);
    $id = (int) db()->lastInsertId();
} catch (Exception $e) {
    sendJSON(["success" => false, "error" => $e->getMessage()]);
}

// ── INSERT seller_details (GST data + products) ─────────────────
try {
    $sd = db()->prepare("INSERT IGNORE INTO seller_details
        (seller_id, gst_number, business_type, products_offered, address, pincode)
        VALUES (?, ?, ?, ?, ?, ?)");
    $sd->execute([
        $id,
        $gstin         ?: null,
        $business_type ?: null,
        $nba_string    ?: null,
        $address       ?: null,
        $pincode       ?: null,
    ]);
} catch (Exception $e) { /* seller_details may not exist yet — non-fatal */ }

// ── Discord notification ────────────────────────────────────────
$is_gst   = !empty($gstin);
$location = implode(", ", array_filter([$city, $state]));
sendDiscord("🏪 New Seller Registered" . ($is_gst ? " (GST ✓)" : ""), 0x0071E3, [
    ["Business",    $name],
    ["Category",    $category ?: "—"],
    ["Location",    $location ?: "—"],
    ["Email",       $email],
    ["Phone",       $contact  ?: "—"],
    ["GSTIN",       $gstin    ?: "—"],
    ["NBA",         $nba_string ?: "—", false],
    ["Source",      $source],
]);

// ── Respond ─────────────────────────────────────────────────────
sendJSON([
    "success"   => true,
    "seller_id" => $id,
    "seller"    => [
        "id"                => $id,
        "seller_id"         => $id,
        "name"              => $name,
        "business_name"     => $name,
        "legal_name"        => $legal_name,
        "trade_name"        => $trade_name,
        "email"             => $email,
        "city"              => $city,
        "state"             => $state,
        "category"          => $category,
        "contact"           => $contact,
        "gstin"             => $gstin,
        "subscription_tier" => "free",
        "source"            => $source,
    ],
    "details"   => [
        "gst_number"       => $gstin,
        "business_type"    => $business_type,
        "products_offered" => $nba_string,
        "address"          => $address,
        "pincode"          => $pincode,
        "setup_complete"   => false,
    ],
]);
?>