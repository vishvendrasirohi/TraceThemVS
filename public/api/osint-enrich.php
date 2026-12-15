<?php
// Free OSINT enrichment — checks 15+ platforms, no API keys needed

header('Content-Type: application/json');

// ── Origin lock ───────────────────────────────────────────────────────────────
$allowed = ['https://tracethem.online', 'https://www.tracethem.online'];
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
} elseif (!empty($origin)) {
    http_response_code(403); echo json_encode(['error' => 'Forbidden']); exit;
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { http_response_code(405); echo json_encode(['error' => 'Method not allowed']); exit; }

// ── Rate limit — 60 OSINT lookups per IP per hour ────────────────────────────
$ip      = preg_replace('/[^a-zA-Z0-9:._-]/', '', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'x')[0]);
$rl_file = sys_get_temp_dir() . '/tt_osint_' . md5($ip) . '.json';
$rl      = file_exists($rl_file) ? json_decode(file_get_contents($rl_file), true) : ['n' => 0, 't' => time()];
if (time() - $rl['t'] > 3600) { $rl = ['n' => 0, 't' => time()]; }
$rl['n']++;
file_put_contents($rl_file, json_encode($rl));
if ($rl['n'] > 60) { http_response_code(429); echo json_encode(['error' => 'Rate limit exceeded.']); exit; }

$body    = json_decode(file_get_contents('php://input'), true) ?: [];
$email   = strtolower(trim($body['email']   ?? ''));
$name    = $body['name']    ?? '';
$aliases = $body['aliases'] ?? '';
$phone   = preg_replace('/\D/', '', $body['phone'] ?? '');
if (strlen($phone) === 11 && $phone[0] === '9') $phone = substr($phone, 1); // strip country code

$result = [
    'gravatar'    => false,
    'gravatarUrl' => null,
    'github'      => null,
    'keybase'     => null,
    'reddit'      => null,
    'emailDomain' => null,
    'avatarUrl'   => null,
    'platforms'   => [],
    'phoneIntel'  => null,
];

// ── Surepass Phone Intelligence ───────────────────────────────────────────────
$SUREPASS_TOKEN = getenv('SUREPASS_TOKEN') ?: 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJmcmVzaCI6ZmFsc2UsImlhdCI6MTc5NzI0MTcwNCwianRpIjoiMmIwMDczYWYtMWEzYS00OGE1LWI2YzQtZTg2YWQ3MjdlNzA4IiwidHlwZSI6ImFjY2VzcyIsImlkZW50aXR5IjoiZGV2LnZpc2h2ZW5kcmFzaXJvaGlfNjE2NTUzMTQ2MDQyQHN1cmVwYXNzLmlvIiwibmJmIjoxNzk3MjQxNzA0LCJleHAiOjE3OTk4MzM3MDQsImVtYWlsIjoidmlzaHZlbmRyYXNpcm9oaV82MTY1NTMxNDYwNDJAc3VyZXBhc3MuaW8iLCJ0ZW5hbnRfaWQiOiJtYWluIiwidXNlcl9jbGFpbXMiOnsic2NvcGVzIjpbInVzZXIiXX19.4mmI5Ud8ZSdwBI85ZF9sN_4ntK4lNpcODYngkDnXkoc'; // sandbox token — replace with production token before go-live
if ($phone && strlen($phone) === 10 && $SUREPASS_TOKEN) {
    // Determine endpoint — sandbox vs production token
    $spEndpoint = str_starts_with($SUREPASS_TOKEN, 'eyJ') && strpos($SUREPASS_TOKEN, 'sandbox') === false
        ? 'https://kyc-api.surepass.app/api/v1/prefill/prefill-by-mobile'
        : 'https://sandbox.surepass.app/api/v1/prefill/prefill-by-mobile';

    $spBody = false; $spCode = 0;
    try {
        $ch = curl_init($spEndpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['mobile' => $phone]),
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $SUREPASS_TOKEN,
                'Content-Type: application/json',
            ],
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $spBody = curl_exec($ch);
        $spCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        // Fallback to sandbox if production endpoint used wrong token
        if ($spCode === 401 && $spEndpoint !== 'https://sandbox.surepass.app/api/v1/prefill/prefill-by-mobile') {
            $ch2 = curl_init('https://sandbox.surepass.app/api/v1/prefill/prefill-by-mobile');
            curl_setopt_array($ch2, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['mobile' => $phone]), CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $SUREPASS_TOKEN, 'Content-Type: application/json'], CURLOPT_SSL_VERIFYPEER => false]);
            $spBody = curl_exec($ch2); $spCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE); curl_close($ch2);
        }
    } catch (\Throwable $e) { $spCode = 0; }

    // Only process on success — any error (401 expired, 402 balance, 500) silently skipped
    if ($spCode === 200) {
        $sp = json_decode($spBody, true);
        if (!empty($sp['success']) && !empty($sp['data']['details'])) {
            $d  = $sp['data']['details'];
            $pi = $d['personal_info'] ?? [];
            $ai = $d['address_info']  ?? [];
            $ph = $d['phone_info']    ?? [];
            $em = $d['email_info']    ?? [];
            $ii = $d['identity_info'] ?? [];

            // Income range (masked — never return exact amount)
            $inc = (int)($pi['total_income'] ?? 0);
            $incRange = '';
            if ($inc > 0) {
                if ($inc < 300000)      $incRange = '<3L';
                elseif ($inc < 600000)  $incRange = '3-6L';
                elseif ($inc < 1200000) $incRange = '6-12L';
                else                    $incRange = '12L+';
            }

            // Age range (masked — never return exact DOB)
            $age = (int)($pi['age'] ?? 0);
            $ageRange = $age > 0 ? (floor($age/5)*5) . '-' . (floor($age/5)*5+4) : '';

            // State list from addresses
            $states = array_unique(array_filter(array_column($ai, 'state')));

            // Contradiction signals
            $signals = [];
            if (count($ph) > 1) $signals[] = 'multiple_phones';
            if (count($states) > 1) $signals[] = 'multi_state';
            if (count($ai) > 2) $signals[] = 'address_inconsistency';

            $result['phoneIntel'] = [
                'found'          => true,
                'nameInitial'    => !empty($pi['full_name']) ? substr(trim($pi['full_name']), 0, 1) . '***' : null,
                'gender'         => $pi['gender'] ?? null,
                'ageRange'       => $ageRange,
                'incomeRange'    => $incRange,
                'addressCount'   => count($ai),
                'stateList'      => array_values($states),
                'phoneCount'     => count($ph),
                'emailLinked'    => count($em) > 0,
                'hasPAN'         => !empty($ii['pan_number']),
                'hasAadhaar'     => !empty($ii['aadhaar_number']),
                'riskSignals'    => $signals,
                'clientId'       => $sp['data']['client_id'] ?? null,
            ];
        }
    }
}

// ── 1. Gravatar — profile picture linked to email ───────────────────────────
if ($email) {
    $emailMd5 = md5($email);
    $result['emailDomain'] = substr(strrchr($email, '@'), 1) ?: null;
    $avatarUrl = "https://www.gravatar.com/avatar/{$emailMd5}?d=404&s=200";
    $ch = curl_init($avatarUrl);
    curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    curl_exec($ch);
    if (curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200) {
        $result['gravatar']    = true;
        $result['gravatarUrl'] = "https://www.gravatar.com/avatar/{$emailMd5}?d=404&s=200";
        $result['avatarUrl']   = $result['gravatarUrl'];
        $result['platforms'][] = ['id' => 'gravatar', 'name' => 'Email Profile', 'category' => 'identity', 'found' => true, 'url' => "https://gravatar.com/{$emailMd5}"];
    }
    curl_close($ch);
}

// ── 2. Build username candidates ─────────────────────────────────────────────
$rawNames  = array_filter(array_merge([$name], array_map('trim', explode(',', $aliases))));
$usernames = array_unique(array_filter(array_map(function ($n) {
    return substr(preg_replace('/[^a-z0-9-]/', '', strtolower(preg_replace('/\s+/', '', $n))), 0, 39);
}, $rawNames), function ($u) { return strlen($u) >= 3; }));
$usernames = array_slice(array_values($usernames), 0, 5);

// ── Helper: HEAD check ────────────────────────────────────────────────────────
function headCheck($url, $timeout = 5) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY         => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; TraceThem/1.0)',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

// ── 3. GitHub — full API ──────────────────────────────────────────────────────
foreach ($usernames as $username) {
    if ($result['github']) break;
    $ch = curl_init("https://api.github.com/users/{$username}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_USERAGENT      => 'TraceThem-OSINT/1.0',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $ghBody = curl_exec($ch);
    $ghCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($ghCode === 200) {
        $g = json_decode($ghBody, true);
        $result['github'] = [
            'found'       => true,
            'username'    => $username,
            'displayName' => $g['name'] ?? null,
            'bio'         => $g['bio'] ?? null,
            'publicRepos' => $g['public_repos'] ?? 0,
            'avatarUrl'   => $g['avatar_url'] ?? null,
            'profileUrl'  => "https://github.com/{$username}",
        ];
        if (!$result['avatarUrl'] && !empty($g['avatar_url'])) {
            $result['avatarUrl'] = $g['avatar_url'];
        }
        $result['platforms'][] = ['id' => 'github', 'name' => 'GitHub', 'category' => 'career', 'found' => true, 'url' => "https://github.com/{$username}"];
    }
}

// ── 4. Reddit — public API ───────────────────────────────────────────────────
foreach ($usernames as $username) {
    if ($result['reddit']) break;
    $ch = curl_init("https://www.reddit.com/user/{$username}/about.json");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_USERAGENT      => 'TraceThem-OSINT/1.0',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $rbBody = curl_exec($ch);
    $rbCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($rbCode === 200) {
        $r = json_decode($rbBody, true);
        $karma = ($r['data']['link_karma'] ?? 0) + ($r['data']['comment_karma'] ?? 0);
        $result['reddit'] = ['found' => true, 'username' => $username, 'karma' => $karma, 'profileUrl' => "https://reddit.com/u/{$username}"];
        $result['platforms'][] = ['id' => 'reddit', 'name' => 'Reddit', 'category' => 'social', 'found' => true, 'url' => "https://reddit.com/u/{$username}"];
    }
}

// ── 5. Keybase ───────────────────────────────────────────────────────────────
foreach ($usernames as $username) {
    if ($result['keybase']) break;
    $code = headCheck("https://keybase.io/{$username}/pic");
    if ($code === 200) {
        $result['keybase'] = ['found' => true, 'username' => $username, 'profileUrl' => "https://keybase.io/{$username}"];
        $result['platforms'][] = ['id' => 'keybase', 'name' => 'Keybase', 'category' => 'identity', 'found' => true, 'url' => "https://keybase.io/{$username}"];
    }
}

// ── 6. Multi-platform HEAD checks (run in parallel via curl_multi) ────────────
$platformChecks = [];
foreach ($usernames as $username) {
    $platformChecks[] = ['id' => 'twitter',    'name' => 'Twitter/X',   'cat' => 'social',  'url' => "https://twitter.com/{$username}",           'expect' => 200];
    $platformChecks[] = ['id' => 'instagram',  'name' => 'Instagram',   'cat' => 'social',  'url' => "https://www.instagram.com/{$username}/",     'expect' => 200];
    $platformChecks[] = ['id' => 'tiktok',     'name' => 'TikTok',      'cat' => 'social',  'url' => "https://www.tiktok.com/@{$username}",        'expect' => 200];
    $platformChecks[] = ['id' => 'pinterest',  'name' => 'Pinterest',   'cat' => 'social',  'url' => "https://www.pinterest.com/{$username}/",     'expect' => 200];
    $platformChecks[] = ['id' => 'snapchat',   'name' => 'Snapchat',    'cat' => 'social',  'url' => "https://www.snapchat.com/add/{$username}",   'expect' => 200];
    $platformChecks[] = ['id' => 'telegram',   'name' => 'Telegram',    'cat' => 'social',  'url' => "https://t.me/{$username}",                   'expect' => 200];
    $platformChecks[] = ['id' => 'twitch',     'name' => 'Twitch',      'cat' => 'social',  'url' => "https://www.twitch.tv/{$username}",          'expect' => 200];
    $platformChecks[] = ['id' => 'onlyfans',   'name' => 'OnlyFans',    'cat' => 'adult',   'url' => "https://onlyfans.com/{$username}",           'expect' => 200];
    $platformChecks[] = ['id' => 'linkedin',   'name' => 'LinkedIn',    'cat' => 'career',  'url' => "https://www.linkedin.com/in/{$username}",    'expect' => 200];
    $platformChecks[] = ['id' => 'medium',     'name' => 'Medium',      'cat' => 'social',  'url' => "https://medium.com/@{$username}",            'expect' => 200];
}

// Deduplicate by platform id (keep first username match only)
$seen = [];
$uniqueChecks = [];
foreach ($platformChecks as $check) {
    if (!isset($seen[$check['id']])) {
        $seen[$check['id']] = true;
        $uniqueChecks[] = $check;
    }
}

// Run parallel curl_multi
$mh      = curl_multi_init();
$handles = [];
foreach ($uniqueChecks as $i => $check) {
    $ch = curl_init($check['url']);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY         => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    curl_multi_add_handle($mh, $ch);
    $handles[$i] = $ch;
}

$running = null;
do { curl_multi_exec($mh, $running); curl_multi_select($mh); } while ($running > 0);

$foundPlatformIds = array_column($result['platforms'], 'id');
foreach ($uniqueChecks as $i => $check) {
    $code = curl_getinfo($handles[$i], CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($mh, $handles[$i]);
    curl_close($handles[$i]);
    if ($code === 200 && !in_array($check['id'], $foundPlatformIds)) {
        $result['platforms'][] = ['id' => $check['id'], 'name' => $check['name'], 'category' => $check['cat'], 'found' => true, 'url' => $check['url']];
        $foundPlatformIds[] = $check['id'];
    }
}
curl_multi_close($mh);

// Summary counts
$result['platformCount'] = count($result['platforms']);

echo json_encode($result);
