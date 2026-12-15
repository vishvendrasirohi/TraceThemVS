<?php
@ini_set('display_errors', 0);
error_reporting(0);
// SabPaisa PG 3.0 — Payment Session Creator
// This file runs on Hostinger's PHP server. Credentials never reach the browser.

header('Content-Type: application/json');

// ── Origin lock — only allow requests from our own domain ────────────────────
$allowed = ['https://tracethem.online', 'https://www.tracethem.online'];
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
} elseif (empty($origin)) {
    // Same-origin server-side call — allow
} else {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { http_response_code(405); echo json_encode(['error' => 'Method not allowed']); exit; }

// ── Basic rate limit — max 30 payment sessions per IP per hour ───────────────
$ip       = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$ip       = preg_replace('/[^a-zA-Z0-9:._-]/', '', explode(',', $ip)[0]);
$rl_file  = sys_get_temp_dir() . '/tt_pay_' . md5($ip) . '.json';
$rl_data  = file_exists($rl_file) ? json_decode(file_get_contents($rl_file), true) : ['count' => 0, 'window' => time()];
if (time() - $rl_data['window'] > 3600) { $rl_data = ['count' => 0, 'window' => time()]; }
$rl_data['count']++;
file_put_contents($rl_file, json_encode($rl_data));
if ($rl_data['count'] > 30) {
    http_response_code(429);
    echo json_encode(['error' => 'Too many requests. Please try again later.']);
    exit;
}

// ── Credentials (production) ─────────────────────────────────────────────────
$SP_MERCHANT_ID = 'TRAC1';
$SP_API_KEY     = 'sp_HGO6nXJUt4HU8LycB1osNai6f2O2LocUuOjJsqRt_R8';
$SP_SECRET_KEY  = 'sec_rldUqOPfdQe4iftN7fVeFMyK2AGB44MSK6RDmYvYA2c';
$SABPAISA_API   = 'https://merchant-api.sabpaisa.in/api/v2/payments';

// ── Parse request ────────────────────────────────────────────────────────────
$body          = json_decode(file_get_contents('php://input'), true) ?: [];
$type          = $body['type']          ?? null;
$customerName  = $body['customerName']  ?? 'User';
$customerEmail = $body['customerEmail'] ?? 'user@tracethem.online';
$customerPhone = $body['customerPhone'] ?? '9999999999';

// ── Amount is ALWAYS set server-side — never trust the client ────────────────
$VALID_TYPES = ['reveal' => 79.00, 'wipe' => 1499.00, 'audit' => 499.00];
if (!$type || !isset($VALID_TYPES[$type])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payment type']);
    exit;
}
$amount = $VALID_TYPES[$type];

// ── Tamper detection — log if client sent a different amount ─────────────────
$clientAmount = isset($body['amount']) ? (float)$body['amount'] : null;
if ($clientAmount !== null && abs($clientAmount - $amount) > 0.01) {
    $logLine = date('c') . '|TAMPER|ip=' . $ip . '|type=' . $type
             . '|client_sent=' . $clientAmount . '|correct=' . $amount
             . '|email=' . $customerEmail . "\n";
    @file_put_contents(sys_get_temp_dir() . '/tt_tamper.log', $logLine, FILE_APPEND | LOCK_EX);
}

// ── Build transaction ────────────────────────────────────────────────────────
$prefix        = ($type === 'reveal') ? 'TRC' : (($type === 'audit') ? 'AUDIT' : 'WIPE');
$merchantTxnId = $prefix . '_' . round(microtime(true) * 1000);
$amountPaise   = (int) round((float) $amount * 100);
$currency      = 'INR';
$timestamp     = time();

// HMAC-SHA256 checksum: merchantId|merchantTxnId|amount|currency|timestamp
$base     = "{$SP_MERCHANT_ID}|{$merchantTxnId}|{$amountPaise}|{$currency}|{$timestamp}";
$checksum = strtolower(hash_hmac('sha256', $base, $SP_SECRET_KEY));

// ── Return URL — auto-detects domain, works on any host ──────────────────────
$scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host      = $_SERVER['HTTP_HOST'] ?? 'tracethem.online';
$returnUrl = "{$scheme}://{$host}/payment/result?type={$type}&merchantTxnId={$merchantTxnId}";

// ── Call SabPaisa API ────────────────────────────────────────────────────────
$payload = json_encode([
    'merchantId'    => $SP_MERCHANT_ID,
    'merchantTxnId' => $merchantTxnId,
    'amount'        => $amountPaise,
    'currency'      => $currency,
    'customerName'  => $customerName,
    'customerEmail' => $customerEmail,
    'customerPhone' => $customerPhone,
    'returnUrl'     => $returnUrl,
    'checksum'      => $checksum,
    'timestamp'     => $timestamp,
]);

$ch = curl_init($SABPAISA_API);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'X-Api-Key: ' . $SP_API_KEY,
    ],
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
curl_close($ch);

if (!$response || $curlErr) {
    http_response_code(502);
    echo json_encode(['error' => 'Could not reach SabPaisa: ' . $curlErr]);
    exit;
}

$data = json_decode($response, true);

if ($httpCode < 200 || $httpCode >= 300 || empty($data['checkoutUrl'])) {
    http_response_code(502);
    echo json_encode(['error' => 'SabPaisa rejected the request', 'details' => $data]);
    exit;
}

// Append clientSecret to checkout URL if provided
$checkoutUrl = !empty($data['clientSecret'])
    ? $data['checkoutUrl'] . '?clientSecret=' . $data['clientSecret']
    : $data['checkoutUrl'];

echo json_encode([
    'checkoutUrl'   => $checkoutUrl,
    'paymentId'     => $data['paymentId']     ?? '',
    'sabpaisaTxnId' => $data['sabpaisaTxnId'] ?? $data['paymentId'] ?? '',
    'merchantTxnId' => $merchantTxnId,
]);
