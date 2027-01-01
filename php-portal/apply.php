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
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Online Admission Application — <?= e($settings['name']) ?></title>
  <style>
    *{box-sizing:border-box}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:linear-gradient(145deg,#082740 0%,#0b3b60 65%,#114d7b 100%);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;color:#0f172a}
    .box{background:#fff;max-width:560px;width:100%;border-radius:16px;padding:30px;box-shadow:0 24px 60px rgba(0,0,0,.3)}
    .brand{text-align:center;margin-bottom:20px}
    .brand img{width:68px;height:68px;object-fit:contain;margin-bottom:6px}
    .brand h1{margin:0;font-size:21px;color:#082740}
    .brand p{margin:4px 0 0;color:#64748b;font-size:13px}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .full{grid-column:1/-1}
    label{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;color:#334155}
    input,select,textarea{width:100%;padding:9px 11px;border:1px solid #cbd5e1;border-radius:8px;font-size:13.5px;font-family:inherit}
    .btn{display:inline-flex;align-items:center;justify-content:center;padding:11px 16px;border-radius:8px;font-weight:700;font-size:14px;border:0;cursor:pointer;text-decoration:none}
    .btn-primary{background:#0b3b60;color:#fff;width:100%}
    .btn-primary:hover{background:#114d7b}
    .msg-ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:16px;border-radius:10px;text-align:center}
    .msg-err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:11px 14px;border-radius:8px;font-size:13px;margin-bottom:14px}
    .foot{margin-top:18px;text-align:center;font-size:12px;color:#64748b;display:flex;justify-content:center;gap:16px;flex-wrap:wrap}
    .foot a{color:#0b3b60;font-weight:700;text-decoration:none}
    @media(max-width:560px){.grid{grid-template-columns:1fr}}
  </style>
</head>
<body>
  <div class="box">
    <div class="brand">
      <img src="<?= e($settings['logo']) ?>" alt="Logo">
      <h1><?= e($settings['name']) ?></h1>
      <p>Online Admission Application Form</p>
    </div>

    <?php if ($successRef !== ''): ?>
      <div class="msg-ok">
        <h2 style="margin:0 0 6px;font-size:18px">Application Submitted!</h2>
        <p style="margin:0 0 8px">Thank you for applying. Our admissions team will contact you shortly.</p>
        <p style="margin:0;font-size:13px">Reference ID: <strong style="font-family:monospace"><?= e($successRef) ?></strong></p>
      </div>
      <div style="margin-top:14px;text-align:center">
        <a href="apply.php" class="btn" style="background:#f1f5f9;color:#0f172a">Submit Another Application</a>
      </div>
    <?php else: ?>
      <?php if ($error !== ''): ?>
        <div class="msg-err"><?= e($error) ?></div>
      <?php endif; ?>
      <form method="post" class="grid">
        <?= csrf_field() ?>
        <label class="full">Full Name *<input type="text" name="name" required placeholder="e.g. Muhammad Ali"></label>
        <label>Father / Guardian Name<input type="text" name="guardian" placeholder="Optional"></label>
        <label>Phone / WhatsApp *<input type="text" name="phone" required placeholder="0300-0000000"></label>
        <label>Email Address<input type="email" name="email" placeholder="Optional"></label>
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

    <div class="foot">
      <a href="index.php">Portal Sign In</a>
      <a href="verify.php">Verify Certificate</a>
      <span><?= e($settings['mobile']) ?></span>
    </div>
  </div>
</body>
</html>
