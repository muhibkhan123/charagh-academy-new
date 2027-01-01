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
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Verify Certificate — <?= e($settings['name']) ?></title>
  <style>
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:linear-gradient(145deg,#082740 0%,#0b3b60 70%,#114d7b 100%);color:#0f172a}
    .box{width:100%;max-width:520px;background:#fff;border-radius:16px;padding:30px;box-shadow:0 24px 60px rgba(0,0,0,.3)}
    .brand{text-align:center;margin-bottom:20px}
    .brand img{width:64px;height:64px;object-fit:contain;margin-bottom:8px}
    .brand h1{margin:0;font-size:20px;color:#082740}
    .muted{color:#64748b;font-size:13px}
    .row{display:flex;gap:8px;margin-top:12px}
    input{flex:1;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;font-family:ui-monospace,SFMono-Regular,Consolas,monospace}
    button{background:#0b3b60;color:#fff;border:0;padding:10px 18px;border-radius:8px;font-weight:700;cursor:pointer}
    .result{margin-top:20px;padding:18px;border-radius:10px;border:1px solid}
    .ok{background:#ecfdf5;border-color:#6ee7b7;color:#065f46}
    .revoked{background:#fef2f2;border-color:#fca5a5;color:#991b1b}
    .miss{background:#fffbeb;border-color:#fcd34d;color:#92400e}
    .meta{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:12px;font-size:13px;color:#0f172a}
    .meta span{display:block;font-size:11px;color:#64748b;text-transform:uppercase}
    .foot{text-align:center;margin-top:16px;font-size:12px}
    a{color:#0b3b60;font-weight:600;text-decoration:none}
  </style>
</head>
<body>
  <div class="box">
    <div class="brand">
      <img src="<?= e($settings['logo']) ?>" alt="Logo">
      <h1><?= e($settings['name']) ?></h1>
      <p class="muted">Official Certificate Verification Portal</p>
    </div>
    <form method="get" class="row">
      <input type="text" name="cert" value="<?= e($certNo) ?>" placeholder="TCA-CERT-YYYYMMDD-XXXXXX" required>
      <button type="submit">Verify</button>
    </form>

    <?php if ($certNo !== ''): ?>
      <?php if (!$record): ?>
        <div class="result miss">
          <strong>Certificate Not Found</strong>
          <div style="font-size:13px;margin-top:4px">No certificate matches serial <code><?= e($certNo) ?></code>. Please double-check the serial number printed on the certificate.</div>
        </div>
      <?php elseif ($record['status'] !== 'Active'): ?>
        <div class="result revoked">
          <strong>Certificate Revoked</strong>
          <div style="font-size:13px;margin-top:4px">Serial <code><?= e($record['cert_no']) ?></code> was revoked by administration and is no longer valid.</div>
        </div>
      <?php else: ?>
        <div class="result ok">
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

    <div class="foot"><a href="index.php">← Back to Portal Login</a></div>
  </div>
</body>
</html>
