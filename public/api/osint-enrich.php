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
];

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
