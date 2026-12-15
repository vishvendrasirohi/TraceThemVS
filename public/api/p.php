<?php
@ini_set('display_errors', 0);
error_reporting(0);
// OSINT enrichment — 20+ sources, no API keys needed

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

// ── Rate limit — 60 lookups per IP per hour ───────────────────────────────────
$ip      = preg_replace('/[^a-zA-Z0-9:._-]/', '', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'x')[0]);
$rl_file = sys_get_temp_dir() . '/tt_osint_' . md5($ip) . '.json';
$rl      = file_exists($rl_file) ? json_decode(file_get_contents($rl_file), true) : ['n' => 0, 't' => time()];
if (time() - $rl['t'] > 3600) { $rl = ['n' => 0, 't' => time()]; }
$rl['n']++;
file_put_contents($rl_file, json_encode($rl));
if ($rl['n'] > 60) { http_response_code(429); echo json_encode(['error' => 'Rate limit exceeded.']); exit; }

// ── Input ─────────────────────────────────────────────────────────────────────
$body    = json_decode(file_get_contents('php://input'), true) ?: [];
$email   = strtolower(trim($body['email']   ?? ''));
$name    = $body['name']    ?? '';
$aliases = $body['aliases'] ?? '';
$phone   = preg_replace('/\D/', '', $body['phone'] ?? '');

// ── Result skeleton ───────────────────────────────────────────────────────────
$result = [
    'gravatar'       => false,
    'gravatarUrl'    => null,
    'gravatarProfile'=> null,   // full linked accounts from gravatar JSON
    'github'         => null,
    'keybase'        => null,
    'reddit'         => null,
    'whatsapp'       => null,
    'hibp'           => null,   // have i been pwned
    'telecom'        => null,   // operator + circle from phone prefix
    'googleAccount'  => null,   // google account existence
    'hackerNews'     => null,   // HN profile
    'emailDomain'    => null,
    'avatarUrl'      => null,
    'platforms'      => [],
];

// ── Helper: single HEAD check ─────────────────────────────────────────────────
function headCheck($url, $timeout = 5) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY         => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

// ── Helper: GET JSON ──────────────────────────────────────────────────────────
function getJson($url, $ua = 'TraceThem-OSINT/1.0', $timeout = 6) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_USERAGENT      => $ua,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $body ? json_decode($body, true) : null];
}

// ══════════════════════════════════════════════════════════════════════════════
// EMAIL-BASED CHECKS
// ══════════════════════════════════════════════════════════════════════════════

if ($email) {
    $emailMd5 = md5($email);
    $result['emailDomain'] = substr(strrchr($email, '@'), 1) ?: null;

    // ── 1. Gravatar avatar check ──────────────────────────────────────────────
    $avatarUrl = "https://www.gravatar.com/avatar/{$emailMd5}?d=404&s=200";
    if (headCheck($avatarUrl) === 200) {
        $result['gravatar']    = true;
        $result['gravatarUrl'] = $avatarUrl;
        $result['avatarUrl']   = $avatarUrl;
        $result['platforms'][] = ['id' => 'gravatar', 'name' => 'Email Profile', 'category' => 'identity', 'found' => true, 'url' => "https://gravatar.com/{$emailMd5}"];

        // ── 1b. Gravatar full profile JSON — linked accounts, bio, location ──
        [$gCode, $gData] = getJson("https://www.gravatar.com/{$emailMd5}.json");
        if ($gCode === 200 && !empty($gData['entry'][0])) {
            $entry = $gData['entry'][0];
            $linkedAccounts = [];
            foreach ($entry['accounts'] ?? [] as $acc) {
                if (!empty($acc['name']) && !empty($acc['url'])) {
                    $linkedAccounts[] = ['name' => $acc['name'], 'url' => $acc['url'], 'verified' => $acc['verified'] ?? false];
                }
            }
            $result['gravatarProfile'] = [
                'displayName'    => $entry['name']['formatted'] ?? ($entry['displayName'] ?? null),
                'location'       => $entry['currentLocation'] ?? null,
                'aboutMe'        => $entry['aboutMe'] ?? null,
                'jobTitle'       => $entry['currentEmployer'] ?? null,
                'linkedAccounts' => $linkedAccounts,
            ];
        }
    }

    // ── 2. Have I Been Pwned — breach exposure ────────────────────────────────
    $ch = curl_init("https://haveibeenpwned.com/api/v3/breachedaccount/" . urlencode($email) . "?truncateResponse=true");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_USERAGENT      => 'TraceThem-OSINT/1.0 (contact: support@tracethem.online)',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER     => ['hibp-api-key: '],  // no key — free endpoint for truncated results
    ]);
    $hibpBody = curl_exec($ch);
    $hibpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($hibpCode === 200 && $hibpBody) {
        $breaches = json_decode($hibpBody, true) ?: [];
        $names = array_column($breaches, 'Name');
        $result['hibp'] = ['found' => true, 'count' => count($names), 'breaches' => array_slice($names, 0, 8)];
    } elseif ($hibpCode === 404) {
        $result['hibp'] = ['found' => false, 'count' => 0, 'breaches' => []];
    }

    // ── 3. Google account existence ───────────────────────────────────────────
    $gAccCode = headCheck("https://mail.google.com/mail/gethovercard?v=1&email=" . urlencode($email));
    $result['googleAccount'] = ['found' => in_array($gAccCode, [200, 204], true)];
}

// ══════════════════════════════════════════════════════════════════════════════
// USERNAME CANDIDATES
// ══════════════════════════════════════════════════════════════════════════════

$rawNames  = array_filter(array_merge([$name], array_map('trim', explode(',', $aliases))));
$usernames = array_unique(array_filter(array_map(function ($n) {
    return substr(preg_replace('/[^a-z0-9-]/', '', strtolower(preg_replace('/\s+/', '', $n))), 0, 39);
}, $rawNames), function ($u) { return strlen($u) >= 3; }));
$usernames = array_slice(array_values($usernames), 0, 5);

// ── 4. GitHub — full API + repos ─────────────────────────────────────────────
foreach ($usernames as $username) {
    if ($result['github']) break;
    [$ghCode, $g] = getJson("https://api.github.com/users/{$username}");
    if ($ghCode === 200 && $g) {
        // fetch top repos
        [$rCode, $repos] = getJson("https://api.github.com/users/{$username}/repos?sort=pushed&per_page=5");
        $topRepos = [];
        if ($rCode === 200 && is_array($repos)) {
            foreach (array_slice($repos, 0, 5) as $repo) {
                $topRepos[] = ['name' => $repo['name'], 'language' => $repo['language'] ?? null, 'stars' => $repo['stargazers_count'] ?? 0];
            }
        }
        $result['github'] = [
            'found'       => true,
            'username'    => $username,
            'displayName' => $g['name'] ?? null,
            'bio'         => $g['bio'] ?? null,
            'location'    => $g['location'] ?? null,
            'company'     => $g['company'] ?? null,
            'publicRepos' => $g['public_repos'] ?? 0,
            'followers'   => $g['followers'] ?? 0,
            'avatarUrl'   => $g['avatar_url'] ?? null,
            'profileUrl'  => "https://github.com/{$username}",
            'topRepos'    => $topRepos,
            'createdAt'   => $g['created_at'] ?? null,
        ];
        if (!$result['avatarUrl'] && !empty($g['avatar_url'])) $result['avatarUrl'] = $g['avatar_url'];
        $result['platforms'][] = ['id' => 'github', 'name' => 'GitHub', 'category' => 'career', 'found' => true, 'url' => "https://github.com/{$username}"];
    }
}

// ── 5. Reddit — about + post history (subreddits) ────────────────────────────
foreach ($usernames as $username) {
    if ($result['reddit']) break;
    [$rbCode, $r] = getJson("https://www.reddit.com/user/{$username}/about.json", 'TraceThem-OSINT/1.0');
    if ($rbCode === 200 && $r) {
        $karma = ($r['data']['link_karma'] ?? 0) + ($r['data']['comment_karma'] ?? 0);
        // fetch recent posts to extract subreddit activity
        [$postsCode, $postsData] = getJson("https://www.reddit.com/user/{$username}/submitted.json?limit=25", 'TraceThem-OSINT/1.0');
        $subreddits = [];
        if ($postsCode === 200 && !empty($postsData['data']['children'])) {
            foreach ($postsData['data']['children'] as $post) {
                $sr = $post['data']['subreddit'] ?? null;
                if ($sr) $subreddits[$sr] = ($subreddits[$sr] ?? 0) + 1;
            }
            arsort($subreddits);
            $subreddits = array_keys(array_slice($subreddits, 0, 8, true));
        }
        $result['reddit'] = [
            'found'       => true,
            'username'    => $username,
            'karma'       => $karma,
            'profileUrl'  => "https://reddit.com/u/{$username}",
            'subreddits'  => $subreddits,
            'accountAge'  => $r['data']['created_utc'] ?? null,
        ];
        $result['platforms'][] = ['id' => 'reddit', 'name' => 'Reddit', 'category' => 'social', 'found' => true, 'url' => "https://reddit.com/u/{$username}"];
    }
}

// ── 6. Keybase — full profile with verified identity proofs ──────────────────
foreach ($usernames as $username) {
    if ($result['keybase']) break;
    [$kbCode, $kbData] = getJson("https://keybase.io/{$username}/usercard");
    if ($kbCode === 200 && !empty($kbData['them'])) {
        $them = $kbData['them'];
        $proofs = [];
        foreach ($them['proofs_summary']['all'] ?? [] as $p) {
            $proofs[] = ['service' => $p['proof_type'], 'username' => $p['nametag'] ?? null, 'url' => $p['service_url'] ?? null];
        }
        $result['keybase'] = [
            'found'      => true,
            'username'   => $username,
            'profileUrl' => "https://keybase.io/{$username}",
            'fullName'   => $them['profile']['full_name'] ?? null,
            'location'   => $them['profile']['location'] ?? null,
            'bio'        => $them['profile']['bio'] ?? null,
            'proofs'     => $proofs,  // verified cross-platform links
        ];
        $result['platforms'][] = ['id' => 'keybase', 'name' => 'Keybase', 'category' => 'identity', 'found' => true, 'url' => "https://keybase.io/{$username}"];
    } elseif (headCheck("https://keybase.io/{$username}/pic") === 200) {
        $result['keybase'] = ['found' => true, 'username' => $username, 'profileUrl' => "https://keybase.io/{$username}", 'proofs' => []];
        $result['platforms'][] = ['id' => 'keybase', 'name' => 'Keybase', 'category' => 'identity', 'found' => true, 'url' => "https://keybase.io/{$username}"];
    }
}

// ── 7. HackerNews profile ─────────────────────────────────────────────────────
foreach ($usernames as $username) {
    if ($result['hackerNews']) break;
    [$hnCode, $hn] = getJson("https://hacker-news.firebaseio.com/v0/user/{$username}.json");
    if ($hnCode === 200 && $hn) {
        $result['hackerNews'] = [
            'found'   => true,
            'username'=> $username,
            'karma'   => $hn['karma'] ?? 0,
            'about'   => $hn['about'] ?? null,
            'url'     => "https://news.ycombinator.com/user?id={$username}",
        ];
        $result['platforms'][] = ['id' => 'hackernews', 'name' => 'HackerNews', 'category' => 'career', 'found' => true, 'url' => "https://news.ycombinator.com/user?id={$username}"];
    }
}

// ══════════════════════════════════════════════════════════════════════════════
// PHONE-BASED CHECKS
// ══════════════════════════════════════════════════════════════════════════════

if ($phone) {
    $normalized = strlen($phone) === 10 ? '91' . $phone : $phone;

    // ── 8. WhatsApp active check ──────────────────────────────────────────────
    $waCode = headCheck("https://api.whatsapp.com/send?phone={$normalized}", 6);
    $waFound = in_array($waCode, [200, 302], true);
    $result['whatsapp'] = ['found' => $waFound, 'phone' => $normalized];
    if ($waFound) {
        $result['platforms'][] = ['id' => 'whatsapp', 'name' => 'WhatsApp', 'category' => 'social', 'found' => true, 'url' => "https://wa.me/{$normalized}"];
    }

    // ── 9. Telecom circle lookup from prefix ──────────────────────────────────
    $tenDigit = strlen($phone) === 10 ? $phone : substr($phone, -10);
    $prefix5  = substr($tenDigit, 0, 5);
    $prefix4  = substr($tenDigit, 0, 4);

    // Major Indian telecom prefix table (operator|circle)
    $telecomMap = [
        // Jio — starts with 6/7/8/9 (6xxx is almost exclusively Jio)
        '62' => 'Jio|Pan-India', '63' => 'Jio|Pan-India', '64' => 'Jio|Pan-India',
        '65' => 'Jio|Pan-India', '66' => 'Jio|Pan-India', '67' => 'Jio|Pan-India',
        '68' => 'Jio|Pan-India', '69' => 'Jio|Pan-India',
        // Airtel
        '9810' => 'Airtel|Delhi',   '9811' => 'Airtel|Delhi',   '9871' => 'Airtel|Delhi',
        '9820' => 'Airtel|Mumbai',  '9821' => 'Airtel|Mumbai',
        '9830' => 'Airtel|Kolkata', '9831' => 'Airtel|Kolkata',
        '9840' => 'Airtel|Chennai', '9841' => 'Airtel|Chennai',
        '9845' => 'Airtel|Karnataka', '9844' => 'Airtel|Karnataka',
        '9850' => 'Airtel|Maharashtra', '9860' => 'Airtel|Maharashtra',
        '9870' => 'Airtel|UP West', '9935' => 'Airtel|UP East',
        '9876' => 'Airtel|Punjab',  '9855' => 'Airtel|Punjab',
        '9878' => 'Airtel|Punjab',  '9814' => 'Airtel|Punjab',
        '9815' => 'Airtel|Punjab',  '9872' => 'Airtel|Punjab',
        // Vi (Vodafone-Idea)
        '9890' => 'Vi|Maharashtra', '9820' => 'Vi|Mumbai',
        '9825' => 'Vi|Gujarat',     '9898' => 'Vi|Gujarat',
        '9909' => 'Vi|Gujarat',     '9426' => 'Vi|Gujarat',
        '9979' => 'Vi|Gujarat',
        '9886' => 'Vi|Karnataka',   '9880' => 'Vi|Karnataka',
        '9961' => 'Vi|Kerala',      '9946' => 'Vi|Kerala',
        // BSNL
        '9415' => 'BSNL|UP East',  '9450' => 'BSNL|UP East',
        '9451' => 'BSNL|UP East',  '9452' => 'BSNL|UP East',
        '9454' => 'BSNL|UP East',
        '9454' => 'BSNL|UP West',  '9412' => 'BSNL|Uttarakhand',
        '9436' => 'BSNL|NE-I',     '9862' => 'BSNL|NE-I',
    ];

    $operator = null;
    $circle   = null;
    // Try 4-digit prefix first, then 2-digit
    foreach ([$prefix4, substr($tenDigit, 0, 2)] as $pfx) {
        if (isset($telecomMap[$pfx])) {
            [$operator, $circle] = explode('|', $telecomMap[$pfx]);
            break;
        }
    }
    // Fallback: first digit heuristic
    if (!$operator) {
        $first = $tenDigit[0] ?? '';
        if ($first === '6') { $operator = 'Jio'; $circle = 'Pan-India'; }
        elseif (in_array($first, ['7','8'])) { $operator = 'Unknown'; $circle = 'India'; }
        elseif ($first === '9') { $operator = 'Unknown'; $circle = 'India'; }
    }
    $result['telecom'] = ['operator' => $operator, 'circle' => $circle, 'number' => $tenDigit];
}

// ══════════════════════════════════════════════════════════════════════════════
// MULTI-PLATFORM PARALLEL HEAD CHECKS (curl_multi)
// ══════════════════════════════════════════════════════════════════════════════

$platformChecks = [];
foreach ($usernames as $username) {
    // Social
    $platformChecks[] = ['id' => 'twitter',     'name' => 'Twitter/X',    'cat' => 'social',  'url' => "https://twitter.com/{$username}"];
    $platformChecks[] = ['id' => 'instagram',   'name' => 'Instagram',    'cat' => 'social',  'url' => "https://www.instagram.com/{$username}/"];
    $platformChecks[] = ['id' => 'tiktok',      'name' => 'TikTok',       'cat' => 'social',  'url' => "https://www.tiktok.com/@{$username}"];
    $platformChecks[] = ['id' => 'pinterest',   'name' => 'Pinterest',    'cat' => 'social',  'url' => "https://www.pinterest.com/{$username}/"];
    $platformChecks[] = ['id' => 'snapchat',    'name' => 'Snapchat',     'cat' => 'social',  'url' => "https://www.snapchat.com/add/{$username}"];
    $platformChecks[] = ['id' => 'telegram',    'name' => 'Telegram',     'cat' => 'social',  'url' => "https://t.me/{$username}"];
    $platformChecks[] = ['id' => 'twitch',      'name' => 'Twitch',       'cat' => 'social',  'url' => "https://www.twitch.tv/{$username}"];
    $platformChecks[] = ['id' => 'medium',      'name' => 'Medium',       'cat' => 'social',  'url' => "https://medium.com/@{$username}"];
    $platformChecks[] = ['id' => 'tumblr',      'name' => 'Tumblr',       'cat' => 'social',  'url' => "https://{$username}.tumblr.com"];
    $platformChecks[] = ['id' => 'quora',       'name' => 'Quora',        'cat' => 'social',  'url' => "https://www.quora.com/profile/{$username}"];
    $platformChecks[] = ['id' => 'soundcloud',  'name' => 'SoundCloud',   'cat' => 'social',  'url' => "https://soundcloud.com/{$username}"];
    $platformChecks[] = ['id' => 'flickr',      'name' => 'Flickr',       'cat' => 'social',  'url' => "https://www.flickr.com/people/{$username}"];
    $platformChecks[] = ['id' => 'vk',          'name' => 'VKontakte',    'cat' => 'social',  'url' => "https://vk.com/{$username}"];
    // Career / professional
    $platformChecks[] = ['id' => 'linkedin',    'name' => 'LinkedIn',     'cat' => 'career',  'url' => "https://www.linkedin.com/in/{$username}"];
    $platformChecks[] = ['id' => 'naukri',      'name' => 'Naukri',       'cat' => 'career',  'url' => "https://www.naukri.com/mnjuser/profile/{$username}"];
    $platformChecks[] = ['id' => 'angellist',   'name' => 'AngelList',    'cat' => 'career',  'url' => "https://wellfound.com/u/{$username}"];
    $platformChecks[] = ['id' => 'behance',     'name' => 'Behance',      'cat' => 'career',  'url' => "https://www.behance.net/{$username}"];
    $platformChecks[] = ['id' => 'dribbble',    'name' => 'Dribbble',     'cat' => 'career',  'url' => "https://dribbble.com/{$username}"];
    $platformChecks[] = ['id' => 'producthunt', 'name' => 'ProductHunt',  'cat' => 'career',  'url' => "https://www.producthunt.com/@{$username}"];
    // Adult
    $platformChecks[] = ['id' => 'onlyfans',    'name' => 'OnlyFans',     'cat' => 'adult',   'url' => "https://onlyfans.com/{$username}"];
    // Gaming
    $platformChecks[] = ['id' => 'steam',       'name' => 'Steam',        'cat' => 'social',  'url' => "https://steamcommunity.com/id/{$username}"];
    // Misc
    $platformChecks[] = ['id' => 'pastebin',    'name' => 'Pastebin',     'cat' => 'social',  'url' => "https://pastebin.com/u/{$username}"];
}

// Deduplicate — keep first username match per platform
$seen = []; $uniqueChecks = [];
foreach ($platformChecks as $check) {
    if (!isset($seen[$check['id']])) { $seen[$check['id']] = true; $uniqueChecks[] = $check; }
}

// Run all in parallel
$mh = curl_multi_init();
$handles = [];
foreach ($uniqueChecks as $i => $check) {
    $ch = curl_init($check['url']);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY         => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 7,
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

$foundIds = array_column($result['platforms'], 'id');
foreach ($uniqueChecks as $i => $check) {
    $code = curl_getinfo($handles[$i], CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($mh, $handles[$i]);
    curl_close($handles[$i]);
    if ($code === 200 && !in_array($check['id'], $foundIds)) {
        $result['platforms'][] = ['id' => $check['id'], 'name' => $check['name'], 'category' => $check['cat'], 'found' => true, 'url' => $check['url']];
        $foundIds[] = $check['id'];
    }
}
curl_multi_close($mh);

$result['platformCount'] = count($result['platforms']);
echo json_encode($result);
