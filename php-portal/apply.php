<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

$settings = get_settings();
$pdo = db();
$courses = $pdo->query('SELECT * FROM courses ORDER BY name ASC')->fetchAll();

$error = '';
$successRef = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    if (is_apply_limited()) {
        $error = 'Too many applications submitted from your connection. Please try again in an hour.';
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $course = trim((string) ($_POST['course'] ?? ''));
        $batch = in_array($_POST['batch'] ?? 'Morning', ['Morning', 'Afternoon', 'Evening', 'Weekend'], true) ? $_POST['batch'] : 'Morning';
        $guardian = trim((string) ($_POST['guardian'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($name === '' || strlen($phone) < 7 || $course === '') {
            $error = 'Please enter your full name, a valid phone number, and preferred course.';
        } else {
            record_apply_attempt();
            $today = today_iso();
            $fullNotes = trim(($guardian !== '' ? "Guardian: {$guardian} | " : '') . "Batch: {$batch}" . ($notes !== '' ? " | {$notes}" : ''));
            $pdo->prepare('INSERT INTO inquiries (name, phone, email, course, source, status, follow_up_date, created_date, notes, assigned_to) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$name, $phone, $email, $course, 'Online Form', 'New', $today, $today, $fullNotes, 'Admissions']);
            $newId = (int) $pdo->lastInsertId();
            $successRef = 'TCA-APP-' . str_pad((string) $newId, 4, '0', STR_PAD_LEFT);
            log_activity("Online admission application received: {$name} ({$course}) [{$successRef}]", 'success', 'online_form');
        }
    }
}

$logoUrl = ($settings['logo'] === 'assets/logo.png' && is_file(__DIR__ . '/assets/logo-192.png'))
    ? 'assets/logo-192.png'
    : $settings['logo'];
$ogImgUrl = seo_canonical(is_file(__DIR__ . '/assets/logo.png') ? 'assets/logo.png' : $logoUrl);
$canonicalUrl = seo_canonical('apply.php');
$pageTitle = 'Online Admission Form | ' . $settings['name'];
$metaDesc = seo_meta_desc('Apply online for English Language, Computer Science, and career courses at ' . $settings['name'] . '. Choose your preferred batch and submit in under a minute.');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($metaDesc) ?>">
  <meta name="theme-color" content="#082740">
  <link rel="icon" type="image/png" href="<?= e($logoUrl) ?>">
  <link rel="apple-touch-icon" href="<?= e($logoUrl) ?>">
  <?php if ($canonicalUrl !== ''): ?><link rel="canonical" href="<?= e($canonicalUrl) ?>"><?php endif; ?>
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="<?= e($settings['name']) ?>">
  <meta property="og:title" content="<?= e($pageTitle) ?>">
  <meta property="og:description" content="<?= e($metaDesc) ?>">
  <?php if ($canonicalUrl !== ''): ?><meta property="og:url" content="<?= e($canonicalUrl) ?>"><?php endif; ?>
  <?php if ($ogImgUrl !== ''): ?><meta property="og:image" content="<?= e($ogImgUrl) ?>"><?php endif; ?>
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($pageTitle) ?>">
  <meta name="twitter:description" content="<?= e($metaDesc) ?>">
  <style>
    *{box-sizing:border-box}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:linear-gradient(145deg,#082740 0%,#0b3b60 65%,#114d7b 100%);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;color:#0f172a;overflow-x:clip}
    :focus-visible{outline:3px solid #c8961e;outline-offset:2px;border-radius:6px}
    .skip-link{position:absolute;left:-9999px;top:0;z-index:100;background:#082740;color:#fff;padding:12px 18px;font-weight:700;text-decoration:none}
    .skip-link:focus{left:0}
    .box{background:#fff;max-width:560px;width:100%;border-radius:16px;padding:clamp(20px,4vw,30px);box-shadow:0 24px 60px rgba(0,0,0,.3)}
    .brand{text-align:center;margin-bottom:20px}
    .brand img{width:68px;height:68px;object-fit:contain;margin-bottom:6px}
    .brand h1{margin:0;font-size:clamp(19px,4vw,22px);color:#082740}
    .brand p{margin:4px 0 0;color:#475569;font-size:13.5px}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .full{grid-column:1/-1}
    label{display:flex;flex-direction:column;gap:4px;font-size:13px;font-weight:700;color:#1e293b}
    input,select,textarea{width:100%;padding:10px 12px;min-height:44px;border:1px solid #94a3b8;border-radius:8px;font-size:16px;font-family:inherit;background:#fff;color:#0f172a}
    .btn{display:inline-flex;align-items:center;justify-content:center;padding:11px 16px;min-height:46px;border-radius:8px;font-weight:700;font-size:14.5px;border:0;cursor:pointer;text-decoration:none}
    .btn-primary{background:#0b3b60;color:#fff;width:100%}
    .btn-primary:hover{background:#114d7b}
    .msg-ok{background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46;padding:16px;border-radius:10px;text-align:center}
    .msg-err{background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;padding:11px 14px;border-radius:8px;font-size:13.5px;margin-bottom:14px}
    .foot{margin-top:18px;text-align:center;font-size:13px;color:#475569;display:flex;justify-content:center;gap:14px;flex-wrap:wrap;align-items:center}
    .foot a{color:#0b3b60;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;min-height:36px}
    @media(max-width:560px){.grid{grid-template-columns:1fr}}
    @media(prefers-reduced-motion:reduce){*,*::before,*::after{transition-duration:0.01ms !important}}
  </style>
</head>
<body>
  <a href="#main-content" class="skip-link">Skip to application form</a>
  <main id="main-content" class="box">
    <div class="brand">
      <img src="<?= e($logoUrl) ?>" alt="<?= e($settings['name']) ?> logo" width="68" height="68" fetchpriority="high" decoding="async">
      <h1><?= e($settings['name']) ?></h1>
      <p>Online Admission Application Form</p>
    </div>

    <?php if ($successRef !== ''): ?>
      <div class="msg-ok" role="status">
        <h2 style="margin:0 0 6px;font-size:18px">Application Submitted!</h2>
        <p style="margin:0 0 8px">Thank you for applying. Our admissions team will contact you shortly.</p>
        <p style="margin:0;font-size:14px">Reference ID: <strong style="font-family:monospace"><?= e($successRef) ?></strong></p>
      </div>
      <div style="margin-top:14px;text-align:center">
        <a href="apply.php" class="btn" style="background:#f1f5f9;color:#0f172a;width:100%">Submit Another Application</a>
      </div>
    <?php else: ?>
      <?php if ($error !== ''): ?>
        <div class="msg-err" role="alert"><?= e($error) ?></div>
      <?php endif; ?>
      <form method="post" class="grid">
        <?= csrf_field() ?>
        <label class="full">Full Name *<input type="text" name="name" autocomplete="name" required placeholder="e.g. Muhammad Ali"></label>
        <label>Father / Guardian Name<input type="text" name="guardian" placeholder="Optional"></label>
        <label>Phone / WhatsApp *<input type="tel" name="phone" autocomplete="tel" required placeholder="0300-0000000"></label>
        <label>Email Address<input type="email" name="email" autocomplete="email" placeholder="Optional"></label>
        <label>Preferred Course *
          <select name="course" required>
            <?php if (!$courses): ?>
              <option value="English Language">English Language</option>
              <option value="Computer Science">Computer Science</option>
            <?php else: foreach ($courses as $c): ?>
              <option value="<?= e($c['name']) ?>"><?= e($c['name']) ?> (<?= e(fmt_rs($c['default_fee'])) ?> · <?= e($c['duration']) ?>)</option>
            <?php endforeach; endif; ?>
          </select>
        </label>
        <label class="full">Preferred Batch
          <select name="batch">
            <?php foreach (['Morning', 'Afternoon', 'Evening', 'Weekend'] as $b): ?>
              <option value="<?= e($b) ?>"><?= e($b) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="full">Questions / Notes<textarea name="notes" rows="2" placeholder="Previous education, timing preference, etc."></textarea></label>
        <div class="full" style="margin-top:4px">
          <button type="submit" class="btn btn-primary">Submit Admission Application</button>
        </div>
      </form>
    <?php endif; ?>

    <nav class="foot" aria-label="Secondary links">
      <a href="website.php">← Back to Website</a>
      <a href="verify.php">Verify Certificate</a>
      <a href="index.php?login=cms">CMS Login</a>
      <span><?= e($settings['mobile']) ?></span>
    </nav>
  </main>
</body>
</html>
