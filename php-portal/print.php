<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

send_no_cache_headers();
$user = require_login();
$settings = get_settings();
$pdo = db();
$doc = preg_replace('/[^a-z_]/', '', strtolower((string) ($_GET['doc'] ?? '')));
$id = (int) ($_GET['id'] ?? 0);

// Authorization helper for student ownership
$isStudent = ($user['role'] ?? '') === 'student';
$ownStudentId = (int) ($user['student_id'] ?? 0);

$title = 'Printable Document';
$bodyHtml = '';

if ($doc === 'receipt') {
    $stmt = $pdo->prepare('SELECT * FROM fee_payments WHERE id = ?');
    $stmt->execute([$id]);
    $p = $stmt->fetch();
    if (!$p) {
        http_response_code(404);
        exit('Receipt not found.');
    }
    if ($isStudent && (int) $p['student_id'] !== $ownStudentId) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!$isStudent) {
        require_perm('feesRead');
        if (!can_access_branch($user, (int) ($p['branch_id'] ?? 0))) {
            http_response_code(403);
            exit('Access denied: receipt belongs to another branch.');
        }
    }
    $title = 'Fee Receipt ' . $p['receipt_no'];
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div>
          <h1><?= e($settings['name']) ?></h1>
          <p><?= e($settings['tagline']) ?> · <?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p>
        </div>
        <div class="badge">FEE RECEIPT</div>
      </div>
      <div class="meta-grid">
        <div><span>Receipt No:</span> <strong class="mono"><?= e($p['receipt_no']) ?></strong></div>
        <div><span>Date:</span> <strong><?= e($p['pay_date']) ?></strong></div>
        <div><span>Student:</span> <strong><?= e($p['student_name']) ?> (#<?= e($p['student_id']) ?>)</strong></div>
        <div><span>Course:</span> <strong><?= e($p['course']) ?></strong></div>
        <div><span>Method:</span> <strong><?= e($p['method']) ?></strong></div>
        <div><span>Received By:</span> <strong><?= e($p['received_by']) ?></strong></div>
      </div>
      <table class="tbl">
        <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
        <tbody>
          <tr><td>Tuition Fee Payment <?= $p['note'] ? '— ' . e($p['note']) : '' ?></td><td class="num"><strong><?= e(fmt_rs($p['amount'])) ?></strong></td></tr>
          <tr><td>Remaining Balance After Payment</td><td class="num"><?= e(fmt_rs($p['arrears_after'])) ?></td></tr>
        </tbody>
      </table>
      <div class="sig-row">
        <div>Accountant Signature</div>
        <div>Authorized Stamp</div>
      </div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'demand') {
    if ($isStudent && $id !== $ownStudentId) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!$isStudent) {
        require_perm('feesRead');
    }
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $s = $stmt->fetch();
    if (!$s) exit('Student not found.');
    if (!$isStudent && !can_access_branch($user, (int) ($s['branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: student belongs to another branch.');
    }
    $net = student_net_fee($s);
    $arr = student_arrears($s);
    $title = 'Fee Demand Slip #' . $s['id'];
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div>
          <h1><?= e($settings['name']) ?></h1>
          <p><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p>
        </div>
        <div class="badge">FEE REMINDER</div>
      </div>
      <p>Dear <strong><?= e($s['fname']) ?></strong>, this is a friendly reminder regarding the tuition balance for <strong><?= e($s['name']) ?></strong> (Reg #<?= e($s['id']) ?>, <?= e($s['category']) ?>).</p>
      <table class="tbl">
        <tbody>
          <tr><td>Total Fee</td><td class="num"><?= e(fmt_rs($s['total_fee'])) ?></td></tr>
          <tr><td>Discount</td><td class="num"><?= e(fmt_rs($s['discount'])) ?></td></tr>
          <tr><td>Net Payable</td><td class="num"><?= e(fmt_rs($net)) ?></td></tr>
          <tr><td>Amount Paid</td><td class="num"><?= e(fmt_rs($s['paid'])) ?></td></tr>
          <tr><td><strong>Balance Due</strong></td><td class="num"><strong style="color:#b91c1c"><?= e(fmt_rs($arr)) ?></strong></td></tr>
        </tbody>
      </table>
      <div class="sig-row"><div>Date: <?= e(today_iso()) ?></div><div>Accounts Office</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'idcard') {
    if ($isStudent && $id !== $ownStudentId) {
        http_response_code(403);
        exit('Access denied.');
    }
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $s = $stmt->fetch();
    if (!$s) exit('Student not found.');
    if (!$isStudent && !can_access_branch($user, (int) ($s['branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: student belongs to another branch.');
    }
    $photo = safe_photo_path($s['photo'] ?? '');
    $title = 'Student ID Card #' . $s['id'];
    ob_start(); ?>
    <div class="id-card">
      <div class="id-top">
        <img src="<?= e($settings['logo']) ?>" alt="" class="id-logo">
        <div>
          <div class="id-brand"><?= e($settings['name']) ?></div>
          <div class="id-tag">OFFICIAL STUDENT CARD</div>
        </div>
      </div>
      <div class="id-body" style="text-align:center">
        <?php if ($photo !== ''): ?>
          <img src="<?= e($photo) ?>" alt="" style="width:82px;height:82px;border-radius:50%;object-fit:cover;border:3px solid #c8961e;margin-bottom:8px">
        <?php endif; ?>
        <div class="id-name"><?= e($s['name']) ?></div>
        <div class="id-course"><?= e($s['category']) ?> · <?= e($s['batch']) ?></div>
        <div class="id-grid" style="text-align:left">
          <div><span>Reg ID</span><strong>TCA-<?= e(str_pad((string) $s['id'], 4, '0', STR_PAD_LEFT)) ?></strong></div>
          <div><span>Guardian</span><strong><?= e($s['fname']) ?></strong></div>
          <div><span>Phone</span><strong><?= e($s['phone']) ?></strong></div>
          <div><span>Enrolled</span><strong><?= e($s['enroll_date']) ?></strong></div>
        </div>
      </div>
      <div class="id-foot"><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'transcript' || $doc === 'certificate') {
    if ($isStudent && $id !== $ownStudentId) {
        http_response_code(403);
        exit('Access denied.');
    }
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $s = $stmt->fetch();
    if (!$s) exit('Student not found.');
    if (!$isStudent && !can_access_branch($user, (int) ($s['branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: student belongs to another branch.');
    }
    $resStmt = $pdo->prepare('SELECT * FROM test_results WHERE student_id = ? ORDER BY res_date ASC');
    $resStmt->execute([$id]);
    $results = $resStmt->fetchAll();
    $gotAll = 0.0;
    $maxAll = 0.0;
    foreach ($results as $r) {
        $gotAll += (float) $r['score'] + (float) $r['speech_marks'];
        $maxAll += (float) $r['total'] + (float) $r['total_speech_max'];
    }
    $pct = $maxAll > 0 ? round(($gotAll / $maxAll) * 100, 1) : 0;
    [$grade, $remark] = grade_for_pct($pct);

    if ($doc === 'certificate') {
        $certStmt = $pdo->prepare("SELECT cert_no, issue_date FROM certificate_issues WHERE student_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1");
        $certStmt->execute([$id]);
        $issued = $certStmt->fetch();
        $title = 'Certificate — ' . $s['name'];
        ob_start(); ?>
        <div class="cert-box">
          <img src="<?= e($settings['logo']) ?>" alt="" class="cert-logo">
          <div class="cert-kicker"><?= e($settings['name']) ?></div>
          <h1 class="cert-title">Certificate of Completion</h1>
          <p class="cert-lead">This certifies that</p>
          <div class="cert-name"><?= e($s['name']) ?></div>
          <p class="cert-text">S/D of <strong><?= e($s['fname']) ?></strong> (Reg #<?= e($s['id']) ?>) has successfully completed the course in <strong><?= e($s['category']) ?></strong> (<?= e($s['duration']) ?>)<?= $maxAll > 0 ? ' with Grade <strong>' . e($grade) . '</strong> (' . e($pct) . '%)' : '' ?>.</p>
          <?php if ($issued): ?>
            <p style="font-size:12px;color:#475569;margin-top:16px">Serial: <strong class="mono"><?= e($issued['cert_no']) ?></strong> · Verify at <span class="mono">verify.php?cert=<?= e($issued['cert_no']) ?></span></p>
          <?php endif; ?>
          <div class="sig-row">
            <div>Date: <?= e($issued['issue_date'] ?? today_iso()) ?></div>
            <div>Principal / Director</div>
          </div>
        </div>
        <?php $bodyHtml = ob_get_clean();
    } else {
        $title = 'Academic Transcript — ' . $s['name'];
        ob_start(); ?>
        <div class="doc-box">
          <div class="doc-header">
            <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
            <div>
              <h1><?= e($settings['name']) ?></h1>
              <p><?= e($settings['tagline']) ?></p>
            </div>
            <div class="badge">TRANSCRIPT</div>
          </div>
          <div class="meta-grid">
            <div><span>Student:</span> <strong><?= e($s['name']) ?></strong></div>
            <div><span>Reg ID:</span> <strong>#<?= e($s['id']) ?></strong></div>
            <div><span>Guardian:</span> <strong><?= e($s['fname']) ?></strong></div>
            <div><span>Course:</span> <strong><?= e($s['category']) ?></strong></div>
          </div>
          <table class="tbl">
            <thead><tr><th>Assessment</th><th>Date</th><th class="num">Written</th><th class="num">Speech</th><th class="num">Total</th></tr></thead>
            <tbody>
              <?php if (!$results): ?>
                <tr><td colspan="5">No assessment scores recorded yet.</td></tr>
              <?php else: foreach ($results as $r): ?>
                <tr>
                  <td><?= e($r['test_title']) ?></td>
                  <td><?= e($r['res_date']) ?></td>
                  <td class="num"><?= e($r['score']) ?>/<?= e($r['total']) ?></td>
                  <td class="num"><?= e($r['speech_marks']) ?>/<?= e($r['total_speech_max']) ?></td>
                  <td class="num"><strong><?= e((float)$r['score'] + (float)$r['speech_marks']) ?>/<?= e((float)$r['total'] + (float)$r['total_speech_max']) ?></strong></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
          <?php if ($maxAll > 0): ?>
            <p style="text-align:right;margin-top:12px">Overall: <strong><?= e($pct) ?>% — Grade <?= e($grade) ?> (<?= e($remark) ?>)</strong></p>
          <?php endif; ?>
          <div class="sig-row"><div>Controller of Exams</div><div>Principal Signature</div></div>
        </div>
        <?php $bodyHtml = ob_get_clean();
    }
} elseif ($doc === 'paper') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('assessmentsRead');
    $stmt = $pdo->prepare('SELECT * FROM tests WHERE id = ?');
    $stmt->execute([$id]);
    $t = $stmt->fetch();
    if (!$t) exit('Test not found.');
    $qs = json_decode((string) $t['questions_json'], true) ?: [];
    $title = 'Exam Paper — ' . $t['title'];
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div>
          <h1><?= e($settings['name']) ?></h1>
          <p><?= e($t['title']) ?> · <?= e($t['category']) ?></p>
        </div>
        <div class="badge">EXAM PAPER</div>
      </div>
      <div class="meta-grid">
        <div><span>Student Name:</span> _______________________</div>
        <div><span>Reg ID:</span> _______________________</div>
        <div><span>Date:</span> <?= e(today_iso()) ?></div>
        <div><span>Total Questions:</span> <strong><?= e(count($qs)) ?></strong></div>
      </div>
      <?php foreach ($qs as $i => $q): ?>
        <div style="margin:14px 0">
          <strong><?= e($i + 1) ?>. <?= e($q['q']) ?> <span style="color:#64748b;font-weight:400">(<?= e($q['marks'] ?? 1) ?> marks)</span></strong>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;margin-top:6px;padding-left:16px">
            <?php foreach ($q['options'] as $oi => $opt): ?>
              <div><?= e(['A', 'B', 'C', 'D'][$oi] ?? '-') ?>) <?= e($opt) ?></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'salary') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('hrRead');
    $stmt = $pdo->prepare('SELECT * FROM payroll_records WHERE id = ?');
    $stmt->execute([$id]);
    $r = $stmt->fetch();
    if (!$r) exit('Salary slip not found.');
    if (!can_access_branch($user, (int) ($r['branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: salary slip belongs to another branch.');
    }
    $title = 'Salary Slip ' . $r['slip_no'];
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?></p></div>
        <div class="badge">SALARY SLIP</div>
      </div>
      <div class="meta-grid">
        <div><span>Slip No:</span> <strong class="mono"><?= e($r['slip_no']) ?></strong></div>
        <div><span>Pay Month:</span> <strong><?= e($r['pay_month']) ?></strong></div>
        <div><span>Employee:</span> <strong><?= e($r['staff_name']) ?></strong></div>
        <div><span>Designation:</span> <strong><?= e($r['designation']) ?></strong></div>
        <div><span>Status:</span> <strong><?= e($r['status']) ?></strong></div>
        <div><span>Paid Date:</span> <strong><?= e($r['paid_date'] ?? 'Pending') ?></strong></div>
      </div>
      <table class="tbl">
        <tbody>
          <tr><td>Base Salary</td><td class="num"><?= e(fmt_rs($r['base_salary'])) ?></td></tr>
          <tr><td>Bonus</td><td class="num"><?= e(fmt_rs($r['bonus'])) ?></td></tr>
          <tr><td>Deductions</td><td class="num">-<?= e(fmt_rs($r['deductions'])) ?></td></tr>
          <tr><td>Absent Days</td><td class="num"><?= e($r['absent_days']) ?> day(s)</td></tr>
          <tr><td><strong>Net Salary</strong></td><td class="num"><strong><?= e(fmt_rs($r['net_salary'])) ?></strong></td></tr>
        </tbody>
      </table>
      <?php if ($r['note']): ?><p style="margin-top:10px"><em>Note: <?= e($r['note']) ?></em></p><?php endif; ?>
      <div class="sig-row"><div>Employee Signature</div><div>Director Approval</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'honorroll') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('reportsRead');
    $bsScope = branch_scope_sql($user, 's');
    $hStmt = $pdo->prepare("
        SELECT s.id, s.name, s.category,
               SUM(r.score + r.speech_marks) AS got_marks,
               SUM(r.total + r.total_speech_max) AS max_marks
        FROM test_results r
        JOIN students s ON s.id = r.student_id
        WHERE 1=1{$bsScope['sql']}
        GROUP BY s.id, s.name, s.category
        HAVING SUM(r.total + r.total_speech_max) > 0
        ORDER BY (SUM(r.score + r.speech_marks) / SUM(r.total + r.total_speech_max)) DESC
        LIMIT 20
    ");
    $hStmt->execute($bsScope['params']);
    $rows = $hStmt->fetchAll();
    $title = 'Honor Roll Merit List';
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p>Top Academic Performers · Generated <?= e(today_iso()) ?></p></div>
        <div class="badge">HONOR ROLL</div>
      </div>
      <table class="tbl">
        <thead><tr><th>Rank</th><th>Student</th><th>Course</th><th class="num">Percentage</th><th>Grade</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $i => $r):
            $pct = round(((float) $r['got_marks'] / max(1.0, (float) $r['max_marks'])) * 100, 1);
            [$gr] = grade_for_pct($pct);
          ?>
            <tr>
              <td>#<?= e($i + 1) ?></td>
              <td><strong><?= e($r['name']) ?></strong></td>
              <td><?= e($r['category']) ?></td>
              <td class="num"><strong><?= e($pct) ?>%</strong></td>
              <td><?= e($gr) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="sig-row"><div>Academic Coordinator</div><div>Principal</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'notice') {
    $stmt = $pdo->prepare('SELECT * FROM notices WHERE id = ?');
    $stmt->execute([$id]);
    $n = $stmt->fetch();
    if (!$n) exit('Notice not found.');
    if ($isStudent && !in_array($n['audience'], ['Everyone', 'Students'], true)) {
        $stCourse = $pdo->prepare('SELECT category FROM students WHERE id = ?');
        $stCourse->execute([$ownStudentId]);
        if ($n['audience'] !== 'Course' || $n['target_course'] !== (string) $stCourse->fetchColumn()) {
            http_response_code(403);
            exit('Access denied.');
        }
    }
    $title = 'Notice — ' . $n['title'];
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?></p></div>
        <div class="badge">NOTICE</div>
      </div>
      <h2><?= e($n['title']) ?></h2>
      <p style="color:#64748b;font-size:13px">Date: <?= e($n['notice_date']) ?> · Audience: <?= e($n['audience']) ?> · Priority: <?= e($n['priority']) ?></p>
      <div style="margin-top:16px;white-space:pre-line;line-height:1.7"><?= e($n['body']) ?></div>
      <div class="sig-row"><div>Issued by: <?= e($n['author']) ?></div><div>Office Stamp</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'statement') {
    if ($isStudent && $id !== $ownStudentId) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (!$isStudent) {
        require_perm('feesRead');
    }
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $s = $stmt->fetch();
    if (!$s) exit('Student not found.');
    if (!$isStudent && !can_access_branch($user, (int) ($s['branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: student belongs to another branch.');
    }
    $pStmt = $pdo->prepare('SELECT * FROM fee_payments WHERE student_id = ? ORDER BY pay_date ASC, id ASC');
    $pStmt->execute([$id]);
    $pays = $pStmt->fetchAll();
    $iStmt = $pdo->prepare('SELECT * FROM installments WHERE student_id = ? ORDER BY due_date ASC');
    $iStmt->execute([$id]);
    $insts = $iStmt->fetchAll();
    $net = student_net_fee($s);
    $arr = student_arrears($s);
    $title = 'Fee Statement — ' . $s['name'];
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p></div>
        <div class="badge">ACCOUNT STATEMENT</div>
      </div>
      <div class="meta-grid">
        <div><span>Student:</span> <strong><?= e($s['name']) ?> (#<?= e($s['id']) ?>)</strong></div>
        <div><span>Course:</span> <strong><?= e($s['category']) ?> (<?= e($s['batch']) ?>)</strong></div>
        <div><span>Net Tuition:</span> <strong><?= e(fmt_rs($net)) ?></strong> (Fee <?= e(fmt_rs($s['total_fee'])) ?> − Disc <?= e(fmt_rs($s['discount'])) ?>)</div>
        <div><span>Balance Due:</span> <strong style="color:<?= $arr > 0 ? '#b91c1c' : '#047857' ?>"><?= e(fmt_rs($arr)) ?></strong></div>
      </div>
      <h3 style="margin:12px 0 6px;font-size:13px">Payment Receipts</h3>
      <table class="tbl">
        <thead><tr><th>Date</th><th>Receipt</th><th>Method</th><th>Note</th><th class="num">Amount</th><th class="num">Balance After</th></tr></thead>
        <tbody>
          <?php if (!$pays): ?><tr><td colspan="6">No payments recorded.</td></tr><?php else: foreach ($pays as $p): ?>
            <tr><td><?= e($p['pay_date']) ?></td><td class="mono"><?= e($p['receipt_no']) ?></td><td><?= e($p['method']) ?></td><td><?= e($p['note']) ?></td><td class="num"><?= e(fmt_rs($p['amount'])) ?></td><td class="num"><?= e(fmt_rs($p['arrears_after'])) ?></td></tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <?php if ($insts): ?>
        <h3 style="margin:16px 0 6px;font-size:13px">Installment Schedule</h3>
        <table class="tbl">
          <thead><tr><th>Label</th><th>Due Date</th><th>Status</th><th class="num">Amount</th></tr></thead>
          <tbody>
            <?php foreach ($insts as $in): ?>
              <tr><td><?= e($in['label']) ?></td><td><?= e($in['due_date']) ?></td><td><?= e($in['status']) ?></td><td class="num"><?= e(fmt_rs($in['amount'])) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
      <div class="sig-row"><div>Printed: <?= e(today_iso()) ?></div><div>Accounts Office</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'sheet') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('attendanceRead');
    $course = trim((string) ($_GET['course'] ?? ''));
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? (string) $_GET['month'] : current_month();
    $bScope = branch_scope_sql($user);
    $sql = "SELECT id, name, category FROM students WHERE status = 'Active'{$bScope['sql']}";
    $params = $bScope['params'];
    if ($course !== '') { $sql .= ' AND category = ?'; $params[] = $course; }
    $sql .= ' ORDER BY name ASC';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();
    $daysInMonth = (int) date('t', strtotime($month . '-01'));
    $title = 'Attendance Sheet — ' . ($course !== '' ? $course : 'All Courses') . ' (' . $month . ')';
    ob_start(); ?>
    <div class="doc-box" style="max-width:1050px">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p>Attendance Sheet · <?= e($course !== '' ? $course : 'All Active Courses') ?> · <?= e($month) ?></p></div>
        <div class="badge">ROLL CALL</div>
      </div>
      <table class="tbl" style="font-size:10px">
        <thead><tr><th>ID</th><th style="min-width:120px">Student Name</th><?php for ($d = 1; $d <= $daysInMonth; $d++): ?><th style="padding:3px;text-align:center"><?= $d ?></th><?php endfor; ?></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr><td class="mono" style="padding:4px">#<?= e($r['id']) ?></td><td style="padding:4px;white-space:nowrap"><?= e($r['name']) ?></td><?php for ($d = 1; $d <= $daysInMonth; $d++): ?><td style="border:1px solid #cbd5e1;padding:3px">&nbsp;</td><?php endfor; ?></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="sig-row"><div>Instructor Signature</div><div>Academic Coordinator</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'pnl') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('viewRevenue');
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? (string) $_GET['month'] : '';
    $year = preg_match('/^\d{4}$/', (string) ($_GET['year'] ?? '')) ? (string) $_GET['year'] : date('Y');
    $prefix = $month !== '' ? $month : $year;
    $label = $month !== '' ? date('F Y', strtotime($month . '-01')) : "Annual {$year}";

    $bScope = branch_scope_sql($user);
    $inStmt = $pdo->prepare("SELECT category, SUM(amount) AS total FROM transactions WHERE tx_type = 'income' AND tx_date LIKE ?{$bScope['sql']} GROUP BY category ORDER BY SUM(amount) DESC");
    $inStmt->execute(array_merge([$prefix . '%'], $bScope['params']));
    $incRows = $inStmt->fetchAll();

    $exStmt = $pdo->prepare("SELECT category, SUM(amount) AS total FROM transactions WHERE tx_type = 'expense' AND tx_date LIKE ?{$bScope['sql']} GROUP BY category ORDER BY SUM(amount) DESC");
    $exStmt->execute(array_merge([$prefix . '%'], $bScope['params']));
    $expRows = $exStmt->fetchAll();

    $totalIn = array_sum(array_map(static fn($r) => (float) $r['total'], $incRows));
    $totalEx = array_sum(array_map(static fn($r) => (float) $r['total'], $expRows));
    $net = $totalIn - $totalEx;
    $margin = $totalIn > 0 ? round(($net / $totalIn) * 100, 1) : 0;
    $title = "Profit & Loss Statement — {$label}";
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div>
          <h1><?= e($settings['name']) ?></h1>
          <p>Income Statement (Profit &amp; Loss) · <?= e($label) ?></p>
        </div>
        <div class="badge">P&amp;L REPORT</div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px">
        <div>
          <h3 style="margin:0 0 6px;color:#047857;font-size:13px">Revenue / Income</h3>
          <table class="tbl">
            <thead><tr><th>Category</th><th class="num">Amount</th></tr></thead>
            <tbody>
              <?php if (!$incRows): ?><tr><td colspan="2">No income recorded.</td></tr>
              <?php else: foreach ($incRows as $r): ?>
                <tr><td><?= e($r['category']) ?></td><td class="num"><?= e(fmt_rs($r['total'])) ?></td></tr>
              <?php endforeach; endif; ?>
              <tr><td><strong>Total Income</strong></td><td class="num"><strong style="color:#047857"><?= e(fmt_rs($totalIn)) ?></strong></td></tr>
            </tbody>
          </table>
        </div>
        <div>
          <h3 style="margin:0 0 6px;color:#b91c1c;font-size:13px">Operating Expenses</h3>
          <table class="tbl">
            <thead><tr><th>Category</th><th class="num">Amount</th></tr></thead>
            <tbody>
              <?php if (!$expRows): ?><tr><td colspan="2">No expenses recorded.</td></tr>
              <?php else: foreach ($expRows as $r): ?>
                <tr><td><?= e($r['category']) ?></td><td class="num"><?= e(fmt_rs($r['total'])) ?></td></tr>
              <?php endforeach; endif; ?>
              <tr><td><strong>Total Expenses</strong></td><td class="num"><strong style="color:#b91c1c"><?= e(fmt_rs($totalEx)) ?></strong></td></tr>
            </tbody>
          </table>
        </div>
      </div>
      <div class="meta-grid" style="margin-top:20px;grid-template-columns:1fr 1fr 1fr">
        <div><span>Net Profit / Loss:</span><br><strong style="font-size:18px;color:<?= $net >= 0 ? '#047857' : '#b91c1c' ?>"><?= e(fmt_rs($net)) ?></strong></div>
        <div><span>Profit Margin:</span><br><strong style="font-size:18px"><?= e($margin) ?>%</strong></div>
        <div><span>Report Generated:</span><br><strong><?= e(today_iso()) ?></strong></div>
      </div>
      <div class="sig-row"><div>Prepared By (Accounts)</div><div>Approved By (Director)</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'admit') {
    if ($isStudent && $id !== $ownStudentId) {
        http_response_code(403);
        exit('Access denied.');
    }
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $s = $stmt->fetch();
    if (!$s) exit('Student not found.');
    if (!$isStudent && !can_access_branch($user, (int) ($s['branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: student belongs to another branch.');
    }
    $photo = safe_photo_path($s['photo'] ?? '');
    $arr = student_arrears($s);
    $evStmt = $pdo->prepare("SELECT * FROM calendar_events WHERE event_type = 'Exam' AND event_date >= ? AND (course = '' OR course = ?) ORDER BY event_date ASC LIMIT 6");
    $evStmt->execute([today_iso(), (string) $s['category']]);
    $exams = $evStmt->fetchAll();
    $title = 'Exam Admit Card #' . $s['id'];
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div>
          <h1><?= e($settings['name']) ?></h1>
          <p><?= e($settings['tagline']) ?> · <?= e($settings['address']) ?></p>
        </div>
        <div class="badge">ADMIT CARD</div>
      </div>
      <div style="display:flex;gap:18px;align-items:center;margin-bottom:16px">
        <?php if ($photo !== ''): ?>
          <img src="<?= e($photo) ?>" alt="" style="width:88px;height:88px;border-radius:10px;object-fit:cover;border:2px solid #0b3b60">
        <?php endif; ?>
        <div class="meta-grid" style="flex:1;margin:0">
          <div><span>Roll / Reg No:</span> <strong class="mono">TCA-<?= e(str_pad((string) $s['id'], 4, '0', STR_PAD_LEFT)) ?></strong></div>
          <div><span>Batch:</span> <strong><?= e($s['batch']) ?></strong></div>
          <div><span>Candidate Name:</span> <strong><?= e($s['name']) ?></strong></div>
          <div><span>Guardian:</span> <strong><?= e($s['fname']) ?></strong></div>
          <div><span>Course:</span> <strong><?= e($s['category']) ?></strong></div>
          <div><span>Fee Clearance:</span> <strong style="color:<?= $arr <= 0 ? '#047857' : '#b91c1c' ?>"><?= $arr <= 0 ? 'CLEARED' : 'PENDING (' . e(fmt_rs($arr)) . ')' ?></strong></div>
        </div>
      </div>
      <h3 style="margin:12px 0 6px;font-size:13px">Scheduled Exam Dates</h3>
      <table class="tbl">
        <thead><tr><th>Date</th><th>Examination / Paper</th><th>Remarks</th></tr></thead>
        <tbody>
          <?php if (!$exams): ?>
            <tr><td colspan="3">Please follow the examination schedule announced on the campus notice board.</td></tr>
          <?php else: foreach ($exams as $ex): ?>
            <tr><td class="mono"><?= e($ex['event_date']) ?></td><td><strong><?= e($ex['title']) ?></strong></td><td><?= e($ex['description']) ?></td></tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <p style="font-size:11.5px;color:#475569;margin-top:14px">Instructions: Bring this Admit Card and Student ID Card to the examination hall 15 minutes before start time. Mobile phones are strictly prohibited.</p>
      <div class="sig-row"><div>Candidate Signature</div><div>Controller of Examinations</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'batch_idcards') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('studentsRead');
    $course = trim((string) ($_GET['course'] ?? ''));
    $bScope = branch_scope_sql($user);
    $sql = "SELECT * FROM students WHERE status = 'Active'{$bScope['sql']}";
    $params = $bScope['params'];
    if ($course !== '') { $sql .= ' AND category = ?'; $params[] = $course; }
    $sql .= ' ORDER BY category, name ASC LIMIT 40';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $list = $st->fetchAll();
    $title = 'Batch ID Cards — ' . ($course !== '' ? $course : 'All Active');
    ob_start(); ?>
    <div style="max-width:820px;margin:0 auto;display:grid;grid-template-columns:repeat(2,1fr);gap:14px">
      <?php foreach ($list as $s): $photo = safe_photo_path($s['photo'] ?? ''); ?>
        <div class="id-card" style="width:100%;margin:0;page-break-inside:avoid">
          <div class="id-top" style="padding:10px 12px">
            <img src="<?= e($settings['logo']) ?>" alt="" class="id-logo" style="width:36px;height:36px">
            <div><div class="id-brand" style="font-size:13px"><?= e($settings['name']) ?></div><div class="id-tag">OFFICIAL STUDENT CARD</div></div>
          </div>
          <div class="id-body" style="padding:12px;display:flex;gap:12px;align-items:center">
            <?php if ($photo !== ''): ?>
              <img src="<?= e($photo) ?>" alt="" style="width:62px;height:62px;border-radius:8px;object-fit:cover;border:2px solid #c8961e;flex-shrink:0">
            <?php endif; ?>
            <div style="min-width:0;font-size:11.5px">
              <div style="font-size:15px;font-weight:800;color:#082740"><?= e($s['name']) ?></div>
              <div style="color:#c8961e;font-weight:700;margin-bottom:4px"><?= e($s['category']) ?> · <?= e($s['batch']) ?></div>
              <div><strong>ID:</strong> TCA-<?= e(str_pad((string) $s['id'], 4, '0', STR_PAD_LEFT)) ?> · <strong>Ph:</strong> <?= e($s['phone']) ?></div>
              <div><strong>Guardian:</strong> <?= e($s['fname']) ?></div>
            </div>
          </div>
          <div class="id-foot" style="font-size:10px;padding:6px"><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'datesheet') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('assessmentsRead');
    $course = trim((string) ($_GET['course'] ?? ''));
    $bScope = branch_scope_sql($user);
    $sql = "SELECT * FROM exam_schedules WHERE status != 'Cancelled'{$bScope['sql']}";
    $params = $bScope['params'];
    if ($course !== '') { $sql .= ' AND course = ?'; $params[] = $course; }
    $sql .= ' ORDER BY exam_date ASC, start_time ASC';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();
    $title = 'Exam Date Sheet — ' . ($course !== '' ? $course : 'All Courses');
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p></div>
        <div class="badge">EXAM DATE SHEET</div>
      </div>
      <p style="font-size:13px;color:#475569;margin-top:0"><strong>Scope:</strong> <?= e($course !== '' ? $course : 'All Courses') ?> &nbsp;·&nbsp; <strong>Issued:</strong> <?= e(today_iso()) ?></p>
      <table class="tbl">
        <thead><tr><th>Date</th><th>Time</th><th>Examination</th><th>Course / Batch</th><th>Room</th><th>Invigilator</th><th class="num">Marks</th></tr></thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="7">No scheduled exams found.</td></tr>
          <?php else: foreach ($rows as $r): ?>
            <tr>
              <td class="mono"><?= e($r['exam_date']) ?></td>
              <td class="mono"><?= e($r['start_time']) ?>–<?= e($r['end_time']) ?></td>
              <td><strong><?= e($r['title']) ?></strong></td>
              <td><?= e($r['course']) ?> (<?= e($r['batch']) ?>)</td>
              <td><?= e($r['room']) ?></td>
              <td><?= e($r['invigilator'] ?: 'TBA') ?></td>
              <td class="num"><?= e($r['total_marks']) ?> (<?= e($r['pass_marks']) ?> pass)</td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <p style="font-size:11.5px;color:#475569;margin-top:16px">Candidates must carry their official Student ID Card and Admit Card and report 15 minutes before the scheduled start time.</p>
      <div class="sig-row"><div>Academic Coordinator</div><div>Controller of Examinations</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'alumni') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('studentsRead');
    $rows = $pdo->query('SELECT * FROM alumni ORDER BY graduation_year DESC, name ASC')->fetchAll();
    $placed = count(array_filter($rows, fn($r) => in_array($r['employment_status'], ['Employed', 'Self-Employed'], true)));
    $rate = count($rows) > 0 ? round(($placed / count($rows)) * 100) : 0;
    $title = 'Alumni & Placement Directory';
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p></div>
        <div class="badge">ALUMNI REPORT</div>
      </div>
      <div class="meta-grid">
        <div><span>Total Alumni:</span> <strong><?= e(count($rows)) ?></strong></div>
        <div><span>Placement Rate:</span> <strong><?= e($rate) ?>% (<?= e($placed) ?> placed)</strong></div>
      </div>
      <table class="tbl">
        <thead><tr><th>Graduate</th><th>Course</th><th>Year</th><th>Status</th><th>Employer / Role</th><th class="num">Package</th></tr></thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="6">No alumni records recorded yet.</td></tr>
          <?php else: foreach ($rows as $r): ?>
            <tr>
              <td><strong><?= e($r['name']) ?></strong></td>
              <td><?= e($r['course']) ?></td>
              <td class="mono"><?= e($r['graduation_year']) ?></td>
              <td><?= e($r['employment_status']) ?></td>
              <td><?= e(trim($r['employer'] . ($r['role_title'] ? ' — ' . $r['role_title'] : '')) ?: '—') ?></td>
              <td class="num"><?= (float) $r['package_monthly'] > 0 ? e(fmt_rs($r['package_monthly'])) : '—' ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <div class="sig-row"><div>Placement Officer</div><div>Principal</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'gatepass') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('attendanceRead');
    $st = $pdo->prepare(
        'SELECT g.*, s.name AS student_name, s.fname, s.category, s.batch, s.phone, s.guardian_phone
         FROM gate_passes g
         LEFT JOIN students s ON s.id = g.student_id
         WHERE g.id = ? LIMIT 1'
    );
    $st->execute([$id]);
    $gp = $st->fetch();
    if (!$gp) {
        http_response_code(404);
        exit('Gate pass not found.');
    }
    if (!can_access_branch($user, (int) ($gp['branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: gate pass belongs to another branch.');
    }
    $title = 'Gate Pass — ' . $gp['pass_no'];
    ob_start(); ?>
    <div class="doc-box" style="max-width:560px">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p></div>
        <div class="badge">GATE PASS</div>
      </div>
      <div class="meta-grid">
        <div><span>Pass No:</span> <strong class="mono"><?= e($gp['pass_no']) ?></strong></div>
        <div><span>Type:</span> <strong><?= e($gp['pass_type']) ?></strong></div>
        <div><span>Student:</span> <strong><?= e($gp['student_name'] ?: '#' . $gp['student_id']) ?></strong></div>
        <div><span>Course / Batch:</span> <strong><?= e(($gp['category'] ?? '') . ' · ' . ($gp['batch'] ?? '')) ?></strong></div>
        <div><span>Guardian:</span> <strong><?= e($gp['fname'] ?? '—') ?></strong></div>
        <div><span>Contact:</span> <strong class="mono"><?= e($gp['guardian_phone'] ?: ($gp['phone'] ?? '—')) ?></strong></div>
        <div><span>Date:</span> <strong class="mono"><?= e($gp['issued_date']) ?></strong></div>
        <div><span>Exit / Return:</span> <strong class="mono"><?= e($gp['out_time']) ?> / <?= e($gp['actual_return'] ?: ($gp['expected_return'] ?: '—')) ?></strong></div>
      </div>
      <p style="font-size:13.5px;margin:12px 0"><strong>Reason:</strong> <?= e($gp['reason']) ?></p>
      <p style="font-size:12px;color:#475569"><strong>Approved By:</strong> <?= e($gp['approved_by']) ?> &nbsp;·&nbsp; <strong>Guardian Notified:</strong> <?= (int) $gp['guardian_notified'] === 1 ? 'Yes' : 'No' ?> &nbsp;·&nbsp; <strong>Status:</strong> <?= e($gp['status']) ?></p>
      <div class="sig-row"><div>Security / Gate Check</div><div>Authorized Signature</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'transport') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_perm('studentsRead');
    $rStmt = $pdo->prepare('SELECT * FROM transport_routes WHERE id = ? LIMIT 1');
    $rStmt->execute([$id]);
    $route = $rStmt->fetch();
    if (!$route) {
        http_response_code(404);
        exit('Transport route not found.');
    }
    if (!can_access_branch($user, (int) ($route['branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: transport route belongs to another branch.');
    }
    $pStmt = $pdo->prepare(
        "SELECT a.*, s.name AS student_name, s.category, s.phone, s.guardian_phone
         FROM transport_allocations a
         LEFT JOIN students s ON s.id = a.student_id
         WHERE a.route_id = ? AND a.status = 'Active'
         ORDER BY a.stop_name ASC, s.name ASC"
    );
    $pStmt->execute([$id]);
    $passengers = $pStmt->fetchAll();
    $title = 'Transport Manifest — ' . $route['route_name'];
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p></div>
        <div class="badge">ROUTE MANIFEST</div>
      </div>
      <div class="meta-grid">
        <div><span>Route:</span> <strong><?= e($route['route_name']) ?></strong></div>
        <div><span>Vehicle:</span> <strong class="mono"><?= e($route['vehicle_no'] ?: '—') ?></strong></div>
        <div><span>Driver:</span> <strong><?= e($route['driver_name'] ?: '—') ?></strong></div>
        <div><span>Driver Phone:</span> <strong class="mono"><?= e($route['driver_phone'] ?: '—') ?></strong></div>
        <div><span>Departure:</span> <strong class="mono"><?= e($route['departure_time']) ?></strong></div>
        <div><span>Seats Filled:</span> <strong><?= e(count($passengers)) ?> / <?= e($route['capacity']) ?></strong></div>
      </div>
      <table class="tbl">
        <thead><tr><th>#</th><th>Student</th><th>Course</th><th>Pickup Stop</th><th>Contact</th><th class="num">Fee / Mo</th></tr></thead>
        <tbody>
          <?php if (!$passengers): ?>
            <tr><td colspan="6">No active students assigned to this route.</td></tr>
          <?php else: foreach ($passengers as $idx => $p): ?>
            <tr>
              <td class="mono"><?= e($idx + 1) ?></td>
              <td><strong><?= e($p['student_name'] ?: '#' . $p['student_id']) ?></strong></td>
              <td><?= e($p['category'] ?? '') ?></td>
              <td><?= e($p['stop_name'] ?: '—') ?></td>
              <td class="mono"><?= e($p['guardian_phone'] ?: ($p['phone'] ?? '—')) ?></td>
              <td class="num"><?= e(fmt_rs($p['monthly_fee'])) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <div class="sig-row"><div>Driver Signature</div><div>Transport Coordinator</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'branches') {
    if (($user['role'] ?? '') !== 'super_admin') {
        http_response_code(403);
        exit('Access denied.');
    }
    $month = current_month();
    $branchesList = all_branches(false);
    $totInc = 0.0; $totExp = 0.0; $totArr = 0.0; $totStd = 0;
    $rows = [];
    foreach ($branchesList as $b) {
        $bid = (int) $b['id'];
        $s1 = $pdo->prepare("SELECT COUNT(*) FROM students WHERE branch_id = ? AND status = 'Active'");
        $s1->execute([$bid]);
        $act = (int) $s1->fetchColumn();
        $s2 = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN (total_fee - discount - paid) > 0 THEN (total_fee - discount - paid) ELSE 0 END), 0) FROM students WHERE branch_id = ? AND status != 'Dropped'");
        $s2->execute([$bid]);
        $arr = (float) $s2->fetchColumn();
        $s3 = $pdo->prepare('SELECT tx_type, COALESCE(SUM(amount),0) AS tot FROM transactions WHERE branch_id = ? AND tx_date LIKE ? GROUP BY tx_type');
        $s3->execute([$bid, $month . '%']);
        $inc = 0.0; $exp = 0.0;
        foreach ($s3->fetchAll() as $tr) {
            if ($tr['tx_type'] === 'income') $inc = (float) $tr['tot'];
            else $exp = (float) $tr['tot'];
        }
        $rows[] = ['b' => $b, 'act' => $act, 'arr' => $arr, 'inc' => $inc, 'exp' => $exp];
        $totStd += $act; $totArr += $arr; $totInc += $inc; $totExp += $exp;
    }
    $title = 'Multi-Branch Executive Report — ' . $month;
    ob_start(); ?>
    <div class="doc-box">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p></div>
        <div class="badge">MULTI-BRANCH REPORT</div>
      </div>
      <div class="meta-grid">
        <div><span>Reporting Month:</span> <strong class="mono"><?= e($month) ?></strong></div>
        <div><span>Total Campuses:</span> <strong><?= e(count($branchesList)) ?></strong></div>
        <div><span>Network Active Students:</span> <strong><?= e($totStd) ?></strong></div>
        <div><span>Network Net Cashflow:</span> <strong><?= e(fmt_rs($totInc - $totExp)) ?></strong></div>
      </div>
      <table class="tbl">
        <thead><tr><th>Code</th><th>Branch</th><th>Manager</th><th class="num">Active Std.</th><th class="num">Income</th><th class="num">Expense</th><th class="num">Arrears</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="mono"><?= e($r['b']['branch_code']) ?></td>
              <td><strong><?= e($r['b']['name']) ?></strong><?= (int) ($r['b']['is_head_office'] ?? 0) === 1 ? ' (HQ)' : '' ?></td>
              <td><?= e($r['b']['manager_name'] ?: '—') ?></td>
              <td class="num"><?= e($r['act']) ?></td>
              <td class="num"><?= e(fmt_rs($r['inc'])) ?></td>
              <td class="num"><?= e(fmt_rs($r['exp'])) ?></td>
              <td class="num"><?= e(fmt_rs($r['arr'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <th colspan="3">Network Consolidated Totals</th>
            <th class="num"><?= e($totStd) ?></th>
            <th class="num"><?= e(fmt_rs($totInc)) ?></th>
            <th class="num"><?= e(fmt_rs($totExp)) ?></th>
            <th class="num"><?= e(fmt_rs($totArr)) ?></th>
          </tr>
        </tfoot>
      </table>
      <div class="sig-row"><div>Finance Controller</div><div>Director / Principal</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} elseif ($doc === 'transfer') {
    if ($isStudent) {
        http_response_code(403);
        exit('Access denied.');
    }
    if (($user['role'] ?? '') !== 'super_admin' && !has_perm($user, 'studentsRead')) {
        http_response_code(403);
        exit('Access denied.');
    }
    $tStmt = $pdo->prepare(
        'SELECT t.*, s.name AS student_name, s.fname, s.category, s.phone
         FROM branch_transfers t
         LEFT JOIN students s ON s.id = t.student_id
         WHERE t.id = ? LIMIT 1'
    );
    $tStmt->execute([$id]);
    $trf = $tStmt->fetch();
    if (!$trf) {
        http_response_code(404);
        exit('Transfer record not found.');
    }
    if (!can_access_branch($user, (int) ($trf['from_branch_id'] ?? 0)) && !can_access_branch($user, (int) ($trf['to_branch_id'] ?? 0))) {
        http_response_code(403);
        exit('Access denied: transfer belongs to other branches.');
    }
    $title = 'Branch Transfer Certificate — ' . $trf['transfer_no'];
    ob_start(); ?>
    <div class="doc-box" style="max-width:620px">
      <div class="doc-header">
        <img src="<?= e($settings['logo']) ?>" alt="" class="logo">
        <div><h1><?= e($settings['name']) ?></h1><p><?= e($settings['address']) ?> · <?= e($settings['mobile']) ?></p></div>
        <div class="badge">TRANSFER SLIP</div>
      </div>
      <div class="meta-grid">
        <div><span>Transfer No:</span> <strong class="mono"><?= e($trf['transfer_no']) ?></strong></div>
        <div><span>Transfer Date:</span> <strong class="mono"><?= e($trf['transfer_date']) ?></strong></div>
        <div><span>Student Name:</span> <strong><?= e($trf['student_name'] ?: '#' . $trf['student_id']) ?></strong></div>
        <div><span>Guardian:</span> <strong><?= e($trf['fname'] ?? '—') ?></strong></div>
        <div><span>Course:</span> <strong><?= e($trf['category'] ?? '—') ?></strong></div>
        <div><span>Phone:</span> <strong class="mono"><?= e($trf['phone'] ?? '—') ?></strong></div>
        <div><span>From Branch:</span> <strong><?= e(branch_name((int) $trf['from_branch_id'])) ?></strong></div>
        <div><span>To Branch:</span> <strong><?= e(branch_name((int) $trf['to_branch_id'])) ?></strong></div>
      </div>
      <p style="font-size:13.5px;margin:12px 0"><strong>Reason:</strong> <?= e($trf['reason'] ?: 'Inter-branch campus transfer') ?></p>
      <?php if (!empty($trf['note'])): ?>
        <p style="font-size:12.5px;color:#475569"><strong>Note:</strong> <?= e($trf['note']) ?></p>
      <?php endif; ?>
      <p style="font-size:12px;color:#475569"><strong>Processed By:</strong> <?= e($trf['transferred_by']) ?> &nbsp;·&nbsp; <strong>Status:</strong> <?= e($trf['status']) ?></p>
      <div class="sig-row"><div>Releasing Campus</div><div>Receiving Campus</div></div>
    </div>
    <?php $bodyHtml = ob_get_clean();
} else {
    http_response_code(400);
    exit('Unknown printable document.');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?= e($title) ?></title>
  <style>
    body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f1f5f9;color:#0f172a;margin:0;padding:24px}
    .toolbar{max-width:760px;margin:0 auto 14px;display:flex;justify-content:space-between;align-items:center}
    .btn{background:#0b3b60;color:#fff;border:0;padding:9px 18px;border-radius:8px;font-weight:600;cursor:pointer;text-decoration:none;font-size:13px}
    .btn-ghost{background:#fff;color:#0f172a;border:1px solid #cbd5e1}
    .doc-box{max-width:760px;margin:0 auto;background:#fff;padding:34px;border-radius:10px;border:1px solid #e2e8f0}
    .doc-header{display:flex;align-items:center;gap:14px;border-bottom:2px solid #0b3b60;padding-bottom:14px;margin-bottom:20px}
    .logo{width:54px;height:54px;object-fit:contain}
    .doc-header h1{margin:0;font-size:20px;color:#0b3b60}
    .doc-header p{margin:3px 0 0;font-size:12px;color:#64748b}
    .badge{margin-left:auto;background:#fdf8eb;color:#9a7112;border:1px solid #e9c96c;padding:6px 12px;border-radius:6px;font-size:11px;font-weight:800;letter-spacing:.08em}
    .meta-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px 16px;font-size:13px;margin-bottom:18px;background:#f8fafc;padding:12px 14px;border-radius:8px}
    .meta-grid span{color:#64748b}
    .tbl{width:100%;border-collapse:collapse;font-size:13px;margin-top:10px}
    .tbl th,.tbl td{padding:9px 10px;border-bottom:1px solid #e2e8f0;text-align:left}
    .tbl th{background:#f8fafc;font-size:11px;text-transform:uppercase;color:#475569}
    .num{text-align:right;font-variant-numeric:tabular-nums}
    .mono{font-family:ui-monospace,SFMono-Regular,Consolas,monospace}
    .sig-row{display:flex;justify-content:space-between;margin-top:46px;padding-top:8px;font-size:12px;color:#475569}
    .sig-row > div{border-top:1px solid #94a3b8;padding-top:6px;min-width:170px;text-align:center}
    .id-card{width:370px;margin:20px auto;background:#fff;border-radius:14px;overflow:hidden;border:2px solid #0b3b60}
    .id-top{background:#0b3b60;color:#fff;padding:14px 16px;display:flex;align-items:center;gap:12px}
    .id-logo{width:46px;height:46px;background:#fff;border-radius:8px;padding:3px;object-fit:contain}
    .id-brand{font-weight:800;font-size:15px}
    .id-tag{font-size:10px;color:#dfb13f;letter-spacing:.1em;margin-top:2px}
    .id-body{padding:18px 16px}
    .id-name{font-size:20px;font-weight:800;color:#082740}
    .id-course{font-size:12px;color:#c8961e;font-weight:700;margin-bottom:12px}
    .id-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:12px}
    .id-grid span{display:block;font-size:10px;color:#64748b;text-transform:uppercase}
    .id-foot{background:#f8fafc;border-top:1px solid #e2e8f0;padding:8px 16px;font-size:11px;color:#475569;text-align:center}
    .cert-box{max-width:780px;margin:10px auto;background:#fff;padding:48px;border:10px double #c8961e;text-align:center}
    .cert-logo{width:76px;height:76px;object-fit:contain;margin-bottom:8px}
    .cert-kicker{font-size:14px;font-weight:700;letter-spacing:.12em;color:#0b3b60;text-transform:uppercase}
    .cert-title{font-size:34px;color:#082740;margin:10px 0 6px;font-family:Georgia,serif}
    .cert-lead{color:#64748b;margin:8px 0}
    .cert-name{font-size:28px;font-weight:800;color:#c8961e;border-bottom:2px solid #0b3b60;display:inline-block;padding:4px 28px;margin-bottom:14px}
    .cert-text{font-size:15px;line-height:1.8;max-width:560px;margin:0 auto}
    @media print { body{background:#fff;padding:0} .toolbar{display:none} .doc-box,.cert-box{border-radius:0} }
  </style>
</head>
<body>
  <div class="toolbar">
    <a href="javascript:window.close()" class="btn btn-ghost">Close</a>
    <button type="button" onclick="window.print()" class="btn">Print / Save PDF</button>
  </div>
  <?= $bodyHtml ?>
</body>
</html>
