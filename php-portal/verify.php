<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

$settings = get_settings();
$certNo = strtoupper(trim((string) ($_GET['cert'] ?? '')));
$record = null;
if ($certNo !== '') {
    $stmt = db()->prepare('SELECT cert_no, student_name, fname, course, duration, grade, percentage, issue_date, status FROM certificate_issues WHERE UPPER(cert_no) = ? LIMIT 1');
    $stmt->execute([$certNo]);
    $record = $stmt->fetch() ?: null;
}

$logoUrl = ($settings['logo'] === 'assets/logo.png' && is_file(__DIR__ . '/assets/logo-192.png'))
    ? 'assets/logo-192.png'
    : $settings['logo'];
$ogImgUrl = seo_canonical(is_file(__DIR__ . '/assets/logo.png') ? 'assets/logo.png' : $logoUrl);
$canonicalUrl = seo_canonical('verify.php');
$pageTitle = 'Verify Certificate | ' . $settings['name'];
$metaDesc = seo_meta_desc('Verify official graduation certificates issued by ' . $settings['name'] . ' instantly using the serial number printed on the certificate.');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($metaDesc) ?>">
  <meta name="theme-color" content="#082740">
  <?php if ($certNo !== ''): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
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
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:linear-gradient(145deg,#082740 0%,#0b3b60 70%,#114d7b 100%);color:#0f172a;overflow-x:clip}
    :focus-visible{outline:3px solid #c8961e;outline-offset:2px;border-radius:6px}
    .skip-link{position:absolute;left:-9999px;top:0;z-index:100;background:#082740;color:#fff;padding:12px 18px;font-weight:700;text-decoration:none}
    .skip-link:focus{left:0}
    .box{width:100%;max-width:520px;background:#fff;border-radius:16px;padding:clamp(20px,4vw,30px);box-shadow:0 24px 60px rgba(0,0,0,.3)}
    .brand{text-align:center;margin-bottom:20px}
    .brand img{width:64px;height:64px;object-fit:contain;margin-bottom:8px}
    .brand h1{margin:0;font-size:clamp(19px,4vw,22px);color:#082740}
    .muted{color:#475569;font-size:13.5px}
    label.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap}
    .row{display:flex;gap:8px;margin-top:12px;flex-wrap:wrap}
    input{flex:1 1 200px;min-width:0;min-height:44px;padding:10px 12px;border:1px solid #94a3b8;border-radius:8px;font-size:16px;font-family:ui-monospace,SFMono-Regular,Consolas,monospace}
    button{flex:0 0 auto;min-height:44px;background:#0b3b60;color:#fff;border:0;padding:10px 20px;border-radius:8px;font-weight:700;font-size:14.5px;cursor:pointer}
    button:hover{background:#114d7b}
    .result{margin-top:20px;padding:18px;border-radius:10px;border:1px solid}
    .ok{background:#ecfdf5;border-color:#6ee7b7;color:#065f46}
    .revoked{background:#fef2f2;border-color:#fca5a5;color:#991b1b}
    .miss{background:#fffbeb;border-color:#fcd34d;color:#78350f}
    .meta{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px;font-size:13.5px;color:#0f172a}
    .meta span{display:block;font-size:11.5px;color:#475569;text-transform:uppercase}
    .foot{text-align:center;margin-top:16px;font-size:13px;display:flex;justify-content:center;gap:16px;flex-wrap:wrap}
    a{color:#0b3b60;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;min-height:36px}
    @media(max-width:440px){.row button{width:100%}.meta{grid-template-columns:1fr}}
    @media(prefers-reduced-motion:reduce){*,*::before,*::after{transition-duration:0.01ms !important}}
  </style>
</head>
<body>
  <a href="#main-content" class="skip-link">Skip to verification form</a>
  <main id="main-content" class="box">
    <div class="brand">
      <img src="<?= e($logoUrl) ?>" alt="<?= e($settings['name']) ?> logo" width="64" height="64" fetchpriority="high" decoding="async">
      <h1><?= e($settings['name']) ?></h1>
      <p class="muted">Official Certificate Verification Portal</p>
    </div>
    <form method="get" class="row">
      <label class="sr" for="certInput">Certificate Serial Number</label>
      <input id="certInput" type="text" name="cert" value="<?= e($certNo) ?>" placeholder="TCA-CERT-YYYYMMDD-XXXXXX" required>
      <button type="submit">Verify</button>
    </form>

    <?php if ($certNo !== ''): ?>
      <?php if (!$record): ?>
        <div class="result miss" role="status">
          <strong>Certificate Not Found</strong>
          <div style="font-size:13.5px;margin-top:4px">No certificate matches serial <code><?= e($certNo) ?></code>. Please double-check the serial number printed on the certificate.</div>
        </div>
      <?php elseif ($record['status'] !== 'Active'): ?>
        <div class="result revoked" role="alert">
          <strong>Certificate Revoked</strong>
          <div style="font-size:13.5px;margin-top:4px">Serial <code><?= e($record['cert_no']) ?></code> was revoked by administration and is no longer valid.</div>
        </div>
      <?php else: ?>
        <div class="result ok" role="status">
          <strong>✓ Authentic Certificate Verified</strong>
          <div class="meta">
            <div><span>Serial Number</span><strong><?= e($record['cert_no']) ?></strong></div>
            <div><span>Issue Date</span><strong><?= e($record['issue_date']) ?></strong></div>
            <div><span>Graduate Name</span><strong><?= e($record['student_name']) ?></strong></div>
            <div><span>Father / Guardian</span><strong><?= e($record['fname']) ?></strong></div>
            <div><span>Course</span><strong><?= e($record['course']) ?></strong></div>
            <div><span>Grade / Score</span><strong><?= e($record['grade']) ?> (<?= e($record['percentage']) ?>%)</strong></div>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <nav class="foot" aria-label="Secondary links">
      <a href="website.php">← Back to Website</a>
      <a href="apply.php">Apply Online</a>
    </nav>
  </main>
</body>
</html>
