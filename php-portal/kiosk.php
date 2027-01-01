<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

$settings = get_settings();
$pdo = db();
$today = today_iso();
header('X-Robots-Tag: noindex, nofollow');

if (($settings['kiosk_enabled'] ?? '1') === '0') {
    http_response_code(503);
    exit('Campus kiosk is currently disabled by administrator.');
}

$mode = ($_GET['mode'] ?? '') === 'checkin' ? 'checkin' : 'display';
$kioskTheme = ($settings['kiosk_theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
$refreshSec = max(15, min(600, (int) ($settings['kiosk_refresh_sec'] ?? 60)));
$tickerText = trim((string) ($settings['kiosk_ticker'] ?? ''));
$lateTime = (string) ($settings['kiosk_late_time'] ?? '09:30');
$pinHash = (string) ($settings['kiosk_pin_hash'] ?? '');
$checkinEnabled = ($settings['kiosk_checkin_enabled'] ?? '1') !== '0';

// Handle PIN unlock & student attendance self check-in
$checkinMsg = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    $postAct = (string) ($_POST['action'] ?? '');
    if ($postAct === 'kiosk_unlock') {
        $pin = trim((string) ($_POST['pin'] ?? ''));
        if ($pinHash === '' || password_verify($pin, $pinHash)) {
            $_SESSION['kiosk_unlocked'] = true;
            $checkinMsg = ['ok' => true, 'title' => 'Terminal Unlocked', 'sub' => 'Students can now check in using their Reg ID.'];
        } else {
            $checkinMsg = ['ok' => false, 'title' => 'Incorrect PIN', 'sub' => 'Please try again or contact the administrator.'];
        }
    } elseif ($postAct === 'kiosk_lock') {
        unset($_SESSION['kiosk_unlocked']);
    } elseif ($postAct === 'kiosk_checkin' && $checkinEnabled) {
        $locked = $pinHash !== '' && empty($_SESSION['kiosk_unlocked']);
        if ($locked) {
            $checkinMsg = ['ok' => false, 'title' => 'Terminal Locked', 'sub' => 'Administrator must unlock check-in mode with PIN first.'];
        } else {
            $rawId = strtoupper(trim((string) ($_POST['reg_id'] ?? '')));
            $rawId = preg_replace('/^TCA-/', '', $rawId);
            $sid = (int) ltrim((string) preg_replace('/\D+/', '', (string) $rawId), '0');
            if ($sid <= 0) {
                $checkinMsg = ['ok' => false, 'title' => 'Invalid Reg ID', 'sub' => 'Enter your numeric ID (e.g. 1 or TCA-0001).'];
            } else {
                $st = $pdo->prepare("SELECT * FROM students WHERE id = ? AND status = 'Active' LIMIT 1");
                $st->execute([$sid]);
                $student = $st->fetch();
                if (!$student) {
                    $checkinMsg = ['ok' => false, 'title' => 'Student Not Found', 'sub' => "No active student found for ID #{$sid}."];
                } else {
                    $nowHm = date('H:i');
                    $status = $nowHm > $lateTime ? 'Late' : 'Present';
                    $attSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                        ? 'REPLACE INTO attendance (id, att_date, student_id, course, status, note, marked_by) VALUES (?,?,?,?,?,?,?)'
                        : 'INSERT OR REPLACE INTO attendance (id, att_date, student_id, course, status, note, marked_by) VALUES (?,?,?,?,?,?,?)';
                    $pdo->prepare($attSql)->execute(["{$today}_{$sid}", $today, $sid, $student['category'], $status, "Kiosk check-in at {$nowHm}", 'Kiosk Terminal']);
                    $checkinMsg = [
                        'ok' => true,
                        'title' => "Welcome, {$student['name']}!",
                        'sub' => "Marked {$status} at {$nowHm} · {$student['category']} ({$student['batch']})",
                        'photo' => safe_photo_path($student['photo'] ?? ''),
                        'status' => $status,
                    ];
                }
            }
        }
    }
}

$kioskUnlocked = $pinHash === '' || !empty($_SESSION['kiosk_unlocked']);

// Build signage slides array from DB + live notices/events/schedule
$slides = [];
$dbSlides = $pdo->query("SELECT * FROM kiosk_slides WHERE active = 1 ORDER BY sort_order ASC, id DESC")->fetchAll();
foreach ($dbSlides as $sl) {
    if ($sl['start_date'] !== '' && $sl['start_date'] > $today) continue;
    if ($sl['end_date'] !== '' && $sl['end_date'] < $today) continue;
    $slides[] = [
        'type' => $sl['slide_type'],
        'accent' => $sl['accent_color'],
        'title' => $sl['title'],
        'body' => $sl['body'],
        'duration' => max(5, (int) $sl['duration_sec']) * 1000,
    ];
}

// Append pinned campus notices
foreach ($pdo->query('SELECT * FROM notices WHERE pinned = 1 ORDER BY notice_date DESC LIMIT 3')->fetchAll() as $nt) {
    $slides[] = [
        'type' => 'Notice · ' . $nt['priority'],
        'accent' => $nt['priority'] === 'Urgent' ? 'red' : 'navy',
        'title' => $nt['title'],
        'body' => $nt['body'],
        'duration' => 9000,
    ];
}

// Append upcoming calendar events
$evStmt = $pdo->prepare('SELECT * FROM calendar_events WHERE event_date >= ? ORDER BY event_date ASC LIMIT 3');
$evStmt->execute([$today]);
foreach ($evStmt->fetchAll() as $ev) {
    $slides[] = [
        'type' => 'Upcoming ' . $ev['event_type'],
        'accent' => $ev['event_type'] === 'Exam' ? 'red' : 'gold',
        'title' => $ev['title'] . ' (' . $ev['event_date'] . ')',
        'body' => trim(($ev['course'] ? $ev['course'] . ' · ' : '') . ($ev['description'] ?: 'Check with the academy office for full details.')),
        'duration' => 8000,
    ];
}

if (!$slides) {
    $slides[] = [
        'type' => 'Welcome',
        'accent' => 'gold',
        'title' => 'Welcome to ' . $settings['name'],
        'body' => $settings['tagline'],
        'duration' => 10000,
    ];
}

$dayShort = date('D');
$todayClasses = [];
foreach ($pdo->query('SELECT * FROM timetable ORDER BY start_time ASC')->fetchAll() as $slot) {
    $ds = json_decode((string) $slot['days_json'], true) ?: [];
    if (in_array($dayShort, $ds, true)) {
        $todayClasses[] = $slot;
    }
}

$checkedInStmt = $pdo->prepare('SELECT COUNT(*) FROM attendance WHERE att_date = ? AND status IN (\'Present\', \'Late\')');
$checkedInStmt->execute([$today]);
$checkedInToday = (int) $checkedInStmt->fetchColumn();

if ($tickerText === '') {
    $tickerText = 'Welcome to ' . $settings['name'] . ' · ' . $settings['tagline'] . ' · Admissions open — apply at apply.php · Verify certificates at verify.php · ' . $settings['mobile'];
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <?php if ($mode === 'display'): ?>
    <meta http-equiv="refresh" content="<?= e($refreshSec) ?>">
  <?php endif; ?>
  <title>Kiosk — <?= e($settings['name']) ?></title>
  <style>
    :root{
      --bg:<?= $kioskTheme === 'light' ? '#f8fafc' : '#06192a' ?>;
      --panel:<?= $kioskTheme === 'light' ? '#ffffff' : '#0b2740' ?>;
      --border:<?= $kioskTheme === 'light' ? '#cbd5e1' : 'rgba(255,255,255,.12)' ?>;
      --text:<?= $kioskTheme === 'light' ? '#0f172a' : '#f8fafc' ?>;
      --muted:<?= $kioskTheme === 'light' ? '#64748b' : '#94a3b8' ?>;
      --gold:#dfb13f;
    }
    *{box-sizing:border-box}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;flex-direction:column}
    .topbar{display:flex;justify-content:space-between;align-items:center;padding:16px 28px;background:var(--panel);border-bottom:1px solid var(--border);gap:14px;flex-wrap:wrap}
    .brand{display:flex;align-items:center;gap:12px}
    .brand img{width:46px;height:46px;object-fit:contain;background:#fff;border-radius:10px;padding:3px}
    .brand h1{margin:0;font-size:20px}
    .brand p{margin:2px 0 0;font-size:12px;color:var(--gold);font-weight:700}
    .clock{font-size:26px;font-weight:900;font-variant-numeric:tabular-nums;text-align:right;line-height:1.1}
    .clock span{display:block;font-size:12px;font-weight:600;color:var(--muted)}
    .mode-links{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
    .btn{padding:8px 14px;border-radius:8px;font-weight:700;font-size:12.5px;border:1px solid var(--border);background:transparent;color:var(--text);cursor:pointer;text-decoration:none}
    .btn-gold{background:#c8961e;color:#fff;border-color:#c8961e}
    .content{flex:1;display:grid;grid-template-columns:1.55fr .85fr;gap:22px;padding:24px 28px}
    .slide-stage{background:var(--panel);border:1px solid var(--border);border-radius:20px;padding:40px;display:flex;flex-direction:column;justify-content:center;position:relative;overflow:hidden;min-height:360px}
    .accent-bar{position:absolute;top:0;left:0;right:0;height:8px;background:#0b3b60}
    .accent-gold{background:#c8961e}.accent-green{background:#059669}.accent-red{background:#dc2626}.accent-navy{background:#1d4ed8}
    .slide-kicker{font-size:14px;text-transform:uppercase;letter-spacing:.12em;font-weight:800;color:var(--gold);margin-bottom:14px}
    .slide-title{font-size:clamp(28px,4vw,52px);font-weight:900;line-height:1.1;margin:0 0 18px}
    .slide-body{font-size:clamp(17px,2vw,24px);line-height:1.55;color:var(--muted);margin:0;white-space:pre-line}
    .side-col{display:flex;flex-direction:column;gap:18px}
    .panel{background:var(--panel);border:1px solid var(--border);border-radius:16px;padding:20px}
    .panel h2{margin:0 0 12px;font-size:15px;text-transform:uppercase;letter-spacing:.08em;color:var(--gold)}
    .cls-item{padding:10px 0;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;gap:10px;font-size:14px}
    .cls-item:last-child{border-bottom:0}
    .ticker-wrap{background:#c8961e;color:#fff;overflow:hidden;white-space:nowrap;padding:11px 0;font-weight:800;font-size:15px}
    .ticker-move{display:inline-block;padding-left:100%;animation:marq 28s linear infinite}
    @keyframes marq{0%{transform:translateX(0)}100%{transform:translateX(-100%)}}
    .checkin-box{max-width:540px;margin:40px auto;background:var(--panel);border:1px solid var(--border);border-radius:20px;padding:34px;text-align:center;width:calc(100% - 32px)}
    .checkin-input{width:100%;padding:16px;font-size:26px;text-align:center;font-weight:900;border-radius:12px;border:2px solid var(--border);background:var(--bg);color:var(--text);margin:14px 0;font-family:monospace}
    .ok-card{background:rgba(5,150,105,.15);border:2px solid #10b981;border-radius:14px;padding:18px;margin-bottom:16px}
    .err-card{background:rgba(220,38,38,.15);border:2px solid #ef4444;border-radius:14px;padding:18px;margin-bottom:16px}
    @media(max-width:920px){.content{grid-template-columns:1fr}}
  </style>
</head>
<body>
  <div class="topbar">
    <div class="brand">
      <img src="<?= e($settings['logo']) ?>" alt="Logo">
      <div>
        <h1><?= e($settings['name']) ?></h1>
        <p><?= e($mode === 'checkin' ? 'SELF-SERVICE ATTENDANCE KIOSK' : 'CAMPUS DIGITAL SIGNAGE') ?></p>
      </div>
    </div>
    <div class="mode-links">
      <a href="kiosk.php" class="btn <?= $mode === 'display' ? 'btn-gold' : '' ?>">TV Signage</a>
      <?php if ($checkinEnabled): ?>
        <a href="kiosk.php?mode=checkin" class="btn <?= $mode === 'checkin' ? 'btn-gold' : '' ?>">Check-In Mode</a>
      <?php endif; ?>
      <button type="button" class="btn" onclick="document.documentElement.requestFullscreen && document.documentElement.requestFullscreen()">Fullscreen</button>
      <a href="website.php" class="btn">Website</a>
    </div>
    <div class="clock" id="clock">--:--<span><?= e(date('l, d M Y')) ?></span></div>
  </div>

  <?php if ($mode === 'checkin'): ?>
    <div class="checkin-box">
      <?php if ($checkinMsg): ?>
        <div class="<?= $checkinMsg['ok'] ? 'ok-card' : 'err-card' ?>">
          <?php if (!empty($checkinMsg['photo'])): ?>
            <img src="<?= e($checkinMsg['photo']) ?>" alt="" style="width:76px;height:76px;border-radius:50%;object-fit:cover;border:3px solid #10b981;margin-bottom:8px">
          <?php endif; ?>
          <div style="font-size:22px;font-weight:900"><?= e($checkinMsg['title']) ?></div>
          <div style="font-size:14px;margin-top:4px"><?= e($checkinMsg['sub']) ?></div>
        </div>
      <?php endif; ?>

      <?php if (!$checkinEnabled): ?>
        <h2>Check-In Disabled</h2>
        <p style="color:var(--muted)">Self-service check-in is currently turned off in Kiosk Manager.</p>
      <?php elseif (!$kioskUnlocked): ?>
        <h2 style="margin:0 0 8px">Unlock Attendance Terminal</h2>
        <p style="color:var(--muted);margin:0 0 12px">Enter the administrator Kiosk PIN to enable student check-in.</p>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="kiosk_unlock">
          <input type="password" name="pin" required autofocus class="checkin-input" placeholder="••••">
          <button type="submit" class="btn btn-gold" style="width:100%;padding:14px;font-size:16px">Unlock Terminal</button>
        </form>
      <?php else: ?>
        <h2 style="margin:0 0 6px;font-size:26px">Student Attendance Check-In</h2>
        <p style="color:var(--muted);margin:0">Enter your Reg ID (e.g. <strong>1</strong> or <strong>TCA-0001</strong>)</p>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="kiosk_checkin">
          <input type="text" name="reg_id" required autofocus autocomplete="off" class="checkin-input" placeholder="TCA-0001">
          <button type="submit" class="btn btn-gold" style="width:100%;padding:14px;font-size:17px">Mark Present Now</button>
        </form>
        <p style="color:var(--muted);font-size:13px;margin:16px 0 0">Checked in today: <strong style="color:var(--gold)"><?= e($checkedInToday) ?></strong> · Late cutoff: <?= e($lateTime) ?></p>
        <?php if ($pinHash !== ''): ?>
          <form method="post" style="margin-top:12px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="kiosk_lock">
            <button type="submit" class="btn" style="font-size:11.5px">Lock Terminal</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="content">
      <div class="slide-stage">
        <div class="accent-bar" id="sBar"></div>
        <div class="slide-kicker" id="sType"></div>
        <h2 class="slide-title" id="sTitle"></h2>
        <p class="slide-body" id="sBody"></p>
      </div>
      <div class="side-col">
        <div class="panel">
          <h2>Today's Classes (<?= e($dayShort) ?>)</h2>
          <?php if (!$todayClasses): ?>
            <p style="color:var(--muted);font-size:14px;margin:0">No scheduled classes today.</p>
          <?php else: foreach (array_slice($todayClasses, 0, 6) as $cl): ?>
            <div class="cls-item">
              <div><strong><?= e($cl['course']) ?></strong><div style="font-size:12px;color:var(--muted)"><?= e($cl['room']) ?> · <?= e($cl['instructor']) ?></div></div>
              <div style="font-family:monospace;font-weight:700;color:var(--gold)"><?= e($cl['start_time']) ?></div>
            </div>
          <?php endforeach; endif; ?>
        </div>
        <div class="panel">
          <h2>Campus Pulse</h2>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
            <div><div style="font-size:32px;font-weight:900;color:var(--gold)"><?= e($checkedInToday) ?></div><div style="font-size:12px;color:var(--muted)">Checked In Today</div></div>
            <div><div style="font-size:32px;font-weight:900"><?= e(count($todayClasses)) ?></div><div style="font-size:12px;color:var(--muted)">Classes Today</div></div>
          </div>
        </div>
      </div>
    </div>
    <div class="ticker-wrap"><div class="ticker-move"><?= e($tickerText) ?> &nbsp;&nbsp; • &nbsp;&nbsp; <?= e($tickerText) ?></div></div>
  <?php endif; ?>

  <script>
    (function(){
      var clk=document.getElementById('clock');
      function tick(){
        var d=new Date();
        var t=d.toLocaleTimeString([], {hour:'2-digit',minute:'2-digit',second:'2-digit'});
        var dt=d.toLocaleDateString([], {weekday:'long',day:'numeric',month:'short',year:'numeric'});
        if(clk){clk.firstChild.nodeValue=t;var sp=clk.querySelector('span');if(sp)sp.textContent=dt;}
      }
      tick();setInterval(tick,1000);

      var slides=<?= json_encode($slides, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
      var sBar=document.getElementById('sBar');
      var sType=document.getElementById('sType');
      var sTitle=document.getElementById('sTitle');
      var sBody=document.getElementById('sBody');
      if(sTitle && slides.length){
        var idx=0;
        function show(){
          var s=slides[idx%slides.length];
          if(sBar)sBar.className='accent-bar accent-'+(s.accent||'navy');
          if(sType)sType.textContent=s.type||'Announcement';
          sTitle.textContent=s.title||'';
          if(sBody)sBody.textContent=s.body||'';
          idx++;
          setTimeout(show, Math.max(5000, s.duration||9000));
        }
        show();
      }
    })();
  </script>
</body>
</html>
