<?php
@ini_set('display_errors', 0);
error_reporting(0);
// Internal activity logger — visits, searches, payment events

header('Content-Type: application/json');

$allowed = ['https://tracethem.online', 'https://www.tracethem.online'];
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
} elseif (!empty($origin)) {
    http_response_code(403); echo json_encode(['ok' => false]); exit;
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { http_response_code(405); exit; }

// ── Hardcoded log dir — public_html/logs/ (protected by .htaccess below) ────
$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir)) @mkdir($logDir, 0755, true);

// Protect from web access
$htaccess = $logDir . '/.htaccess';
if (!file_exists($htaccess)) {
    file_put_contents($htaccess, "Order deny,allow\nDeny from all\n");
}

// ── Common fields ────────────────────────────────────────────────────────────
$body   = json_decode(file_get_contents('php://input'), true) ?: [];
$type   = preg_replace('/[^a-z]/', '', $body['type'] ?? 'search');
$ip     = preg_replace('/[^a-zA-Z0-9:._-]/', '', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'x')[0]);
$ipHash = substr(md5($ip . date('Y-m-d')), 0, 8); // daily rotating, non-reversible

// ── IP Geolocation (India region) ────────────────────────────────────────────
function getRegion($ip) {
    if (in_array($ip, ['127.0.0.1', '::1', 'x']) || str_starts_with($ip, '192.168.') || str_starts_with($ip, '10.')) {
        return ['city' => 'Local', 'state' => 'Local'];
    }
    $cacheDir = __DIR__ . '/../logs/geo_cache';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    $cacheFile = $cacheDir . '/' . md5($ip) . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 86400 * 7) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if ($cached) return $cached;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 2]]);
    $raw = @file_get_contents("http://ip-api.com/json/{$ip}?fields=status,city,regionName&lang=en", false, $ctx);
    if ($raw) {
        $geo = json_decode($raw, true);
        if (($geo['status'] ?? '') === 'success') {
            $result = ['city' => substr($geo['city'] ?? 'Unknown', 0, 40), 'state' => substr($geo['regionName'] ?? 'Unknown', 0, 40)];
            @file_put_contents($cacheFile, json_encode($result));
            return $result;
        }
    }
    return ['city' => 'Unknown', 'state' => 'Unknown'];
}
$geo = getRegion($ip);
$ts     = date('Y-m-d H:i:s');
$ua     = str_replace(['"',"\n","\r"], '', substr($_SERVER['HTTP_USER_AGENT'] ?? '-', 0, 80));

// ── Visit ────────────────────────────────────────────────────────────────────
if ($type === 'visit') {
    $ref    = str_replace(['"',"\n","\r"], '', substr($body['referrer'] ?? '-', 0, 120));
    $utm    = str_replace(['"',"\n","\r"], '', substr($body['utm_source'] ?? '-', 0, 40));
    $page   = str_replace(['"',"\n","\r"], '', substr($body['page'] ?? '/', 0, 60));

    $logFile = $logDir . '/visits.csv';
    if (!file_exists($logFile)) {
        file_put_contents($logFile, "timestamp,ip_hash,city,state,referrer,utm_source,page,user_agent\n");
    }
    $city  = str_replace(['"',"\n"], '', $geo['city']);
    $state = str_replace(['"',"\n"], '', $geo['state']);
    file_put_contents($logFile, "\"{$ts}\",\"{$ipHash}\",\"{$city}\",\"{$state}\",\"{$ref}\",\"{$utm}\",\"{$page}\",\"{$ua}\"\n", FILE_APPEND | LOCK_EX);

// ── Search ───────────────────────────────────────────────────────────────────
} elseif ($type === 'search') {
    $signals = intval($body['signals'] ?? 0);
    $cats    = str_replace(['"',"\n"], '', substr($body['categories'] ?? '', 0, 80));

    $logFile = $logDir . '/searches.csv';
    if (!file_exists($logFile)) {
        file_put_contents($logFile, "timestamp,ip_hash,signals_found,categories,user_agent\n");
    }
    file_put_contents($logFile, "\"{$ts}\",\"{$ipHash}\",{$signals},\"{$cats}\",\"{$ua}\"\n", FILE_APPEND | LOCK_EX);

// ── Payment event ────────────────────────────────────────────────────────────
} elseif ($type === 'payment') {
    $amount  = intval($body['amount'] ?? 0);
    $payType = preg_replace('/[^a-zA-Z]/', '', $body['payType'] ?? 'unknown');
    $txnId   = preg_replace('/[^a-zA-Z0-9_-]/', '', $body['txnId'] ?? '-');
    $status  = preg_replace('/[^a-zA-Z]/', '', $body['status'] ?? 'initiated');

    $logFile = $logDir . '/payments.csv';
    if (!file_exists($logFile)) {
        file_put_contents($logFile, "timestamp,ip_hash,amount_inr,type,txn_id,status,user_agent\n");
    }
    file_put_contents($logFile, "\"{$ts}\",\"{$ipHash}\",{$amount},\"{$payType}\",\"{$txnId}\",\"{$status}\",\"{$ua}\"\n", FILE_APPEND | LOCK_EX);
}

echo json_encode(['ok' => true]);
