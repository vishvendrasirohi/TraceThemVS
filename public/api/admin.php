<?php
// TraceThem Analytics Dashboard — password protected
// Access: /api/admin.php?k=YOUR_KEY

define('ADMIN_KEY', 'c1t2st2s9');
define('LOG_DIR',   __DIR__ . '/../logs');

if (($_GET['k'] ?? '') !== ADMIN_KEY) {
    http_response_code(403);
    echo '403 Forbidden'; exit;
}

// ── CSV reader ───────────────────────────────────────────────────────────────
function readCsv($file) {
    if (!file_exists($file)) return [];
    $rows = [];
    $handle = fopen($file, 'r');
    $headers = fgetcsv($handle);
    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) === count($headers))
            $rows[] = array_combine($headers, $row);
    }
    fclose($handle);
    return $rows;
}

$visits   = readCsv(LOG_DIR . '/visits.csv');
$searches = readCsv(LOG_DIR . '/searches.csv');
$payments = readCsv(LOG_DIR . '/payments.csv');

// ── Aggregate stats ──────────────────────────────────────────────────────────
$totalVisits   = count($visits);
$totalSearches = count($searches);
$totalPayInits   = count(array_filter($payments, fn($r) => ($r['status'] ?? '') === 'initiated'));
$totalPaySuccess = count(array_filter($payments, fn($r) => ($r['status'] ?? '') === 'success'));
$totalRevenue    = array_sum(array_column(array_filter($payments, fn($r) => in_array($r['status'] ?? '', ['initiated','success'])), 'amount_inr'));
$confirmedRevenue= array_sum(array_column(array_filter($payments, fn($r) => ($r['status'] ?? '') === 'success'), 'amount_inr'));

// Unique IPs (by daily hash — approximate)
$uniqueVisitIPs   = count(array_unique(array_column($visits,   'ip_hash')));
$uniqueSearchIPs  = count(array_unique(array_column($searches, 'ip_hash')));

// Visits by day
$visitsByDay = [];
foreach ($visits as $v) {
    $day = substr($v['timestamp'] ?? '', 0, 10);
    $visitsByDay[$day] = ($visitsByDay[$day] ?? 0) + 1;
}
krsort($visitsByDay);

// Top referrers
$refs = [];
foreach ($visits as $v) {
    $ref = $v['referrer'] ?? '-';
    if ($ref === '-' || $ref === '') $ref = '(direct)';
    else {
        // strip to domain only
        $ref = preg_replace('#^https?://(www\.)?([^/]+).*#', '$2', $ref);
    }
    $refs[$ref] = ($refs[$ref] ?? 0) + 1;
}
arsort($refs);

// UTM sources
$utms = [];
foreach ($visits as $v) {
    $u = $v['utm_source'] ?? '-';
    if ($u && $u !== '-') $utms[$u] = ($utms[$u] ?? 0) + 1;
}
arsort($utms);

// Funnel: visits vs scans vs payment clicks
$convScanRate = $totalVisits > 0 ? round($totalSearches / $totalVisits * 100, 1) : 0;
$convPayRate  = $totalSearches > 0 ? round($totalPayInits / $totalSearches * 100, 1) : 0;

// Signals histogram
$sigBuckets = ['0' => 0, '1-5' => 0, '6-15' => 0, '16+' => 0];
foreach ($searches as $s) {
    $n = intval($s['signals_found'] ?? 0);
    if ($n === 0) $sigBuckets['0']++;
    elseif ($n <= 5) $sigBuckets['1-5']++;
    elseif ($n <= 15) $sigBuckets['6-15']++;
    else $sigBuckets['16+']++;
}

// State breakdown (India regions)
$stateMap = [];
foreach ($visits as $v) {
    $state = $v['state'] ?? '';
    if ($state && $state !== 'Unknown' && $state !== 'Local' && $state !== '') {
        $stateMap[$state] = ($stateMap[$state] ?? 0) + 1;
    }
}
arsort($stateMap);
$topStates = array_slice($stateMap, 0, 10, true);

// City breakdown
$cityMap = [];
foreach ($visits as $v) {
    $city  = $v['city']  ?? '';
    $state = $v['state'] ?? '';
    if ($city && $city !== 'Unknown' && $city !== 'Local') {
        $key = $city . ($state ? ", $state" : '');
        $cityMap[$key] = ($cityMap[$key] ?? 0) + 1;
    }
}
arsort($cityMap);
$topCities = array_slice($cityMap, 0, 10, true);

// Recent rows
$recentVisits   = array_slice(array_reverse($visits),   0, 15);
$recentSearches = array_slice(array_reverse($searches), 0, 15);
$recentPayments = array_slice(array_reverse($payments), 0, 20);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>TraceThem — Analytics</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;background:#0f172a;color:#e2e8f0;font-size:13px;line-height:1.5}
.wrap{max-width:1100px;margin:0 auto;padding:24px 16px}
h1{font-size:18px;font-weight:700;color:#fff;margin-bottom:4px}
.sub{color:#64748b;font-size:11px;margin-bottom:24px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:24px}
.card{background:#1e293b;border:1px solid #334155;border-radius:12px;padding:16px}
.card .num{font-size:28px;font-weight:800;color:#fff;line-height:1}
.card .lbl{font-size:10px;color:#64748b;text-transform:uppercase;letter-spacing:.08em;margin-top:4px}
.card .sub2{font-size:11px;color:#94a3b8;margin-top:2px}
.section{background:#1e293b;border:1px solid #334155;border-radius:12px;margin-bottom:16px;overflow:hidden}
.section-hd{padding:10px 16px;border-bottom:1px solid #334155;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#64748b;display:flex;align-items:center;justify-content:space-between}
table{width:100%;border-collapse:collapse}
th{text-align:left;padding:8px 12px;font-size:9px;color:#64748b;text-transform:uppercase;letter-spacing:.08em;border-bottom:1px solid #1e293b;background:#0f172a}
td{padding:7px 12px;border-bottom:1px solid #1e293b;vertical-align:top;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:200px}
tr:last-child td{border-bottom:none}
tr:hover td{background:#1e293b}
.badge{display:inline-block;padding:1px 6px;border-radius:4px;font-size:9px;font-weight:700;text-transform:uppercase}
.green{background:#166534;color:#86efac}.red{background:#7f1d1d;color:#fca5a5}
.bar-row{display:flex;align-items:center;gap:8px;padding:5px 12px;border-bottom:1px solid #1e293b}
.bar-row:last-child{border-bottom:none}
.bar-label{width:120px;color:#94a3b8;font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.bar-track{flex:1;background:#0f172a;border-radius:4px;height:8px;overflow:hidden}
.bar-fill{height:100%;background:#0ea5e9;border-radius:4px}
.bar-count{width:36px;text-align:right;color:#fff;font-weight:700;font-size:11px}
.funnel{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:#334155}
.funnel-step{background:#1e293b;padding:16px;text-align:center}
.funnel-step .n{font-size:24px;font-weight:800;color:#fff}
.funnel-step .l{font-size:9px;color:#64748b;text-transform:uppercase;letter-spacing:.08em;margin-top:2px}
.funnel-step .r{font-size:11px;color:#0ea5e9;margin-top:4px;font-weight:600}
.ts{color:#475569;font-size:11px}
</style>
</head>
<body>
<div class="wrap">
  <h1>TraceThem — Analytics</h1>
  <div class="sub">Internal dashboard · <?= date('d M Y H:i') ?> IST</div>

  <!-- Summary cards -->
  <div class="grid">
    <div class="card">
      <div class="num"><?= $totalVisits ?></div>
      <div class="lbl">Total Visits</div>
      <div class="sub2"><?= $uniqueVisitIPs ?> unique IPs</div>
    </div>
    <div class="card">
      <div class="num"><?= $totalSearches ?></div>
      <div class="lbl">Scans Run</div>
      <div class="sub2"><?= $uniqueSearchIPs ?> unique IPs</div>
    </div>
    <div class="card">
      <div class="num"><?= $totalPayInits ?></div>
      <div class="lbl">Pay Clicks</div>
      <div class="sub2"><?= $totalPaySuccess ?> confirmed ✓</div>
    </div>
    <div class="card">
      <div class="num">₹<?= number_format($confirmedRevenue ?: $totalRevenue) ?></div>
      <div class="lbl"><?= $totalPaySuccess > 0 ? 'Confirmed Revenue' : 'Revenue Initiated' ?></div>
      <div class="sub2">₹<?= number_format($totalRevenue) ?> total initiated</div>
    </div>
  </div>

  <!-- Funnel -->
  <div class="section" style="margin-bottom:16px">
    <div class="section-hd">Conversion Funnel</div>
    <div class="funnel">
      <div class="funnel-step">
        <div class="n"><?= $totalVisits ?></div>
        <div class="l">Visits</div>
        <div class="r">100%</div>
      </div>
      <div class="funnel-step">
        <div class="n"><?= $totalSearches ?></div>
        <div class="l">Ran a scan</div>
        <div class="r"><?= $convScanRate ?>%</div>
      </div>
      <div class="funnel-step">
        <div class="n"><?= $totalPayInits ?></div>
        <div class="l">Clicked ₹79</div>
        <div class="r"><?= $convPayRate ?>% of scans</div>
      </div>
    </div>
  </div>

  <!-- India Region Breakdown -->
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
    <div class="section">
      <div class="section-hd">🗺️ Top States (India)</div>
      <?php $maxSt = max(array_values($topStates) ?: [1]); foreach ($topStates as $state => $cnt): ?>
      <div class="bar-row">
        <div class="bar-label"><?= htmlspecialchars($state) ?></div>
        <div class="bar-track"><div class="bar-fill" style="width:<?= round($cnt/$maxSt*100) ?>%"></div></div>
        <div class="bar-count"><?= $cnt ?></div>
      </div>
      <?php endforeach; if (!$topStates): ?><div style="padding:12px;color:#475569">Collecting data... (new visits will show regions)</div><?php endif; ?>
    </div>
    <div class="section">
      <div class="section-hd">📍 Top Cities</div>
      <?php $maxCt = max(array_values($topCities) ?: [1]); foreach ($topCities as $city => $cnt): ?>
      <div class="bar-row">
        <div class="bar-label"><?= htmlspecialchars($city) ?></div>
        <div class="bar-track"><div class="bar-fill" style="width:<?= round($cnt/$maxCt*100) ?>%"></div></div>
        <div class="bar-count"><?= $cnt ?></div>
      </div>
      <?php endforeach; if (!$topCities): ?><div style="padding:12px;color:#475569">Collecting data...</div><?php endif; ?>
    </div>
  </div>

  <!-- Traffic sources -->
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
    <div class="section">
      <div class="section-hd">Traffic Sources (Referrer)</div>
      <?php $maxRef = max(array_values($refs) ?: [1]); foreach (array_slice($refs, 0, 10, true) as $ref => $cnt): ?>
      <div class="bar-row">
        <div class="bar-label"><?= htmlspecialchars($ref) ?></div>
        <div class="bar-track"><div class="bar-fill" style="width:<?= round($cnt/$maxRef*100) ?>%"></div></div>
        <div class="bar-count"><?= $cnt ?></div>
      </div>
      <?php endforeach; if (!$refs): ?><div style="padding:12px;color:#475569">No data yet</div><?php endif; ?>
    </div>
    <div class="section">
      <div class="section-hd">UTM Sources (Paid / Campaign)</div>
      <?php $maxUtm = max(array_values($utms) ?: [1]); foreach (array_slice($utms, 0, 10, true) as $utm => $cnt): ?>
      <div class="bar-row">
        <div class="bar-label"><?= htmlspecialchars($utm) ?></div>
        <div class="bar-track"><div class="bar-fill" style="width:<?= round($cnt/$maxUtm*100) ?>%"></div></div>
        <div class="bar-count"><?= $cnt ?></div>
      </div>
      <?php endforeach; if (!$utms): ?><div style="padding:12px;color:#475569">No UTM traffic yet</div><?php endif; ?>
    </div>
  </div>

  <!-- Visits by day -->
  <div class="section" style="margin-bottom:16px">
    <div class="section-hd">Visits by Day <span><?= $totalVisits ?> total</span></div>
    <?php $maxDay = max(array_values($visitsByDay) ?: [1]); foreach (array_slice($visitsByDay, 0, 14, true) as $day => $cnt): ?>
    <div class="bar-row">
      <div class="bar-label" style="width:90px"><?= $day ?></div>
      <div class="bar-track"><div class="bar-fill" style="width:<?= round($cnt/$maxDay*100) ?>%"></div></div>
      <div class="bar-count"><?= $cnt ?></div>
    </div>
    <?php endforeach; if (!$visitsByDay): ?><div style="padding:12px;color:#475569">No data yet</div><?php endif; ?>
  </div>

  <!-- Signals histogram -->
  <div class="section" style="margin-bottom:16px">
    <div class="section-hd">Signals Found per Scan</div>
    <?php $maxSig = max(array_values($sigBuckets) ?: [1]); foreach ($sigBuckets as $bucket => $cnt): ?>
    <div class="bar-row">
      <div class="bar-label"><?= $bucket ?> signals</div>
      <div class="bar-track"><div class="bar-fill" style="width:<?= $maxSig > 0 ? round($cnt/$maxSig*100) : 0 ?>%"></div></div>
      <div class="bar-count"><?= $cnt ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Payment events -->
  <div class="section" style="margin-bottom:16px">
    <div class="section-hd">Payment Events <span><?= count($payments) ?> total</span></div>
    <?php if ($recentPayments): ?>
    <table>
      <tr><th>Time</th><th>IP Hash</th><th>Amount</th><th>Type</th><th>Status</th><th>Txn ID</th></tr>
      <?php foreach ($recentPayments as $r): ?>
      <tr>
        <td class="ts"><?= htmlspecialchars($r['timestamp'] ?? '') ?></td>
        <td><?= htmlspecialchars($r['ip_hash'] ?? '') ?></td>
        <td>₹<?= htmlspecialchars($r['amount_inr'] ?? '') ?></td>
        <td><?= htmlspecialchars($r['type'] ?? '') ?></td>
        <td><span class="badge <?= ($r['status']??'') === 'initiated' ? 'green' : 'red' ?>"><?= htmlspecialchars($r['status'] ?? '') ?></span></td>
        <td><?= htmlspecialchars($r['txn_id'] ?? '') ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php else: ?><div style="padding:12px;color:#475569">No payment events yet</div><?php endif; ?>
  </div>

  <!-- Recent scans -->
  <div class="section" style="margin-bottom:16px">
    <div class="section-hd">Recent Scans <span><?= count($searches) ?> total</span></div>
    <?php if ($recentSearches): ?>
    <table>
      <tr><th>Time</th><th>IP Hash</th><th>Signals</th><th>Categories</th></tr>
      <?php foreach ($recentSearches as $r): ?>
      <tr>
        <td class="ts"><?= htmlspecialchars($r['timestamp'] ?? '') ?></td>
        <td><?= htmlspecialchars($r['ip_hash'] ?? '') ?></td>
        <td><?= htmlspecialchars($r['signals_found'] ?? '0') ?></td>
        <td><?= htmlspecialchars($r['categories'] ?? '-') ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php else: ?><div style="padding:12px;color:#475569">No scans yet</div><?php endif; ?>
  </div>

  <!-- Recent visits -->
  <div class="section">
    <div class="section-hd">Recent Visits <span><?= count($visits) ?> total</span></div>
    <?php if ($recentVisits): ?>
    <table>
      <tr><th>Time</th><th>IP Hash</th><th>Referrer</th><th>UTM</th></tr>
      <?php foreach ($recentVisits as $r): ?>
      <tr>
        <td class="ts"><?= htmlspecialchars($r['timestamp'] ?? '') ?></td>
        <td><?= htmlspecialchars($r['ip_hash'] ?? '') ?></td>
        <td style="max-width:220px"><?= htmlspecialchars($r['referrer'] ?? '-') ?></td>
        <td><?= htmlspecialchars($r['utm_source'] ?? '-') ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php else: ?><div style="padding:12px;color:#475569">No visits logged yet</div><?php endif; ?>
  </div>

  <div style="margin-top:16px;color:#334155;font-size:10px">IPs are hashed daily — no raw PII stored.</div>
</div>
</body>
</html>
