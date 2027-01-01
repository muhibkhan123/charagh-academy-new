<?php
declare(strict_types=1);

function render_certificates(array $user): void
{
    $pdo = db();
    $bsScope = branch_scope_sql($user, 's');
    $bScope = branch_scope_sql($user);
    $stStmt = $pdo->prepare("SELECT id, name, category, status FROM students WHERE 1=1{$bScope['sql']} ORDER BY name ASC");
    $stStmt->execute($bScope['params']);
    $students = $stStmt->fetchAll();
    $isStmt = $pdo->prepare("SELECT ci.* FROM certificate_issues ci JOIN students s ON s.id = ci.student_id WHERE 1=1{$bsScope['sql']} ORDER BY ci.id DESC");
    $isStmt->execute($bsScope['params']);
    $issued = $isStmt->fetchAll();
    ?>
    <div class="page-head">
      <div>
        <h1>Certificates & Verification</h1>
        <p class="muted">Issue serial-tracked certificates verifiable publicly at <a href="verify.php" target="_blank" rel="noopener" class="link-sm">verify.php</a></p>
      </div>
      <div class="head-actions">
        <a href="verify.php" target="_blank" rel="noopener" class="btn btn-outline">Open Verification Portal</a>
      </div>
    </div>

    <?php if (has_perm($user, 'studentsWrite')): ?>
      <div class="card">
        <h2>Issue Official Certificate</h2>
        <form method="post" class="filter-bar" style="margin:10px 0 0">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="issue_certificate">
          <input type="hidden" name="return_tab" value="certificates">
          <select name="student_id" required style="min-width:280px">
            <?php foreach ($students as $s): ?>
              <option value="<?= e($s['id']) ?>">#<?= e($s['id']) ?> · <?= e($s['name']) ?> — <?= e($s['category']) ?> (<?= e($s['status']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-gold">Issue Verified Certificate</button>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <h2>Issued Certificate Registry</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Serial No</th><th>Student</th><th>Course</th><th>Grade</th><th>Issued</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$issued): ?>
              <tr><td colspan="7" class="muted center">No certificates issued yet.</td></tr>
            <?php else: foreach ($issued as $c): ?>
              <tr>
                <td class="mono"><strong><?= e($c['cert_no']) ?></strong></td>
                <td><?= e($c['student_name']) ?><div class="muted xs">S/D: <?= e($c['fname']) ?></div></td>
                <td><?= e($c['course']) ?></td>
                <td><strong><?= e($c['grade']) ?></strong> (<?= e($c['percentage']) ?>%)</td>
                <td class="muted"><?= e($c['issue_date']) ?></td>
                <td><span class="tag <?= $c['status'] === 'Active' ? 'tag-green' : 'tag-red' ?>"><?= e($c['status']) ?></span></td>
                <td class="num actions-cell">
                  <a href="verify.php?cert=<?= e(rawurlencode((string) $c['cert_no'])) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Verify</a>
                  <a href="print.php?doc=certificate&id=<?= e($c['student_id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-gold">Print</a>
                  <?php if (has_perm($user, 'studentsWrite')): ?>
                    <form method="post" class="inline" data-confirm="Toggle status for <?= e($c['cert_no']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle_certificate_status">
                      <input type="hidden" name="return_tab" value="certificates">
                      <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                      <button type="submit" class="btn btn-xs <?= $c['status'] === 'Active' ? 'btn-danger' : 'btn-outline' ?>"><?= $c['status'] === 'Active' ? 'Revoke' : 'Restore' ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

function render_calendar(array $user): void
{
    $pdo = db();
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $events = $pdo->query('SELECT * FROM calendar_events ORDER BY event_date ASC, id DESC')->fetchAll();
    ?>
    <div class="page-head">
      <div>
        <h1>Academic Calendar</h1>
        <p class="muted">Schedule exams, holidays, seminars, and tuition deadlines</p>
      </div>
    </div>

    <?php if (has_perm($user, 'noticesWrite')): ?>
      <details class="card collapsible">
        <summary>+ Add Calendar Event</summary>
        <form method="post" class="form-grid" style="margin-top:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_event">
          <input type="hidden" name="return_tab" value="calendar">
          <label>Date *<input type="date" name="event_date" required value="<?= e(today_iso()) ?>"></label>
          <label class="span-2">Event Title *<input type="text" name="title" required placeholder="Midterm Exam Week"></label>
          <label>Type
            <select name="event_type">
              <?php foreach (['Exam', 'Holiday', 'Seminar', 'Fee Due', 'Event'] as $t): ?>
                <option value="<?= e($t) ?>"><?= e($t) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Course (optional)
            <select name="course">
              <option value="">All courses</option>
              <?php foreach ($courses as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label>Description<input type="text" name="description"></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Save Event</button></div>
        </form>
      </details>
    <?php endif; ?>

    <div class="card">
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Date</th><th>Title</th><th>Type</th><th>Course</th><th>Description</th><th class="num"></th></tr></thead>
          <tbody>
            <?php if (!$events): ?>
              <tr><td colspan="6" class="muted center">No calendar events scheduled yet.</td></tr>
            <?php else: foreach ($events as $ev): ?>
              <tr>
                <td class="mono"><strong><?= e($ev['event_date']) ?></strong></td>
                <td><strong><?= e($ev['title']) ?></strong></td>
                <td><span class="tag <?= $ev['event_type'] === 'Exam' ? 'tag-red' : ($ev['event_type'] === 'Holiday' ? 'tag-gold' : 'tag-navy') ?>"><?= e($ev['event_type']) ?></span></td>
                <td class="muted"><?= e($ev['course'] ?: 'All') ?></td>
                <td class="muted sm"><?= e($ev['description']) ?></td>
                <td class="num">
                  <?php if (has_perm($user, 'noticesWrite')): ?>
                    <form method="post" class="inline" data-confirm="Remove event <?= e($ev['title']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_event">
                      <input type="hidden" name="return_tab" value="calendar">
                      <input type="hidden" name="id" value="<?= e($ev['id']) ?>">
                      <button type="submit" class="btn btn-xs btn-danger">Del</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

function render_attendance_monthly(array $user): void
{
    $pdo = db();
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? (string) $_GET['month'] : current_month();
    $courseFilter = trim((string) ($_GET['course'] ?? ''));
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);

    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $sql = "SELECT id, name, category FROM students WHERE status = 'Active'{$bScope['sql']}";
    $params = $bScope['params'];
    if ($courseFilter !== '') { $sql .= ' AND category = ?'; $params[] = $courseFilter; }
    $sql .= ' ORDER BY category, name';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $students = $st->fetchAll();

    $aStmt = $pdo->prepare("SELECT a.student_id, a.status, COUNT(*) AS cnt FROM attendance a JOIN students s ON s.id = a.student_id WHERE a.att_date LIKE ?{$bsScope['sql']} GROUP BY a.student_id, a.status");
    $aStmt->execute(array_merge([$month . '%'], $bsScope['params']));
    $stats = [];
    foreach ($aStmt->fetchAll() as $r) {
        $stats[(int) $r['student_id']][$r['status']] = (int) $r['cnt'];
    }
    ?>
    <div class="card">
      <div class="row-between" style="flex-wrap:wrap;gap:10px;margin-bottom:14px">
        <form method="get" class="filter-bar" style="margin:0">
          <input type="hidden" name="tab" value="attendance">
          <input type="hidden" name="sub" value="monthly">
          <input type="month" name="month" value="<?= e($month) ?>">
          <select name="course">
            <option value="">All active courses</option>
            <?php foreach ($courses as $c): ?><option value="<?= e($c) ?>" <?= $courseFilter === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-outline">View Summary</button>
        </form>
        <a href="print.php?doc=sheet&month=<?= e(rawurlencode($month)) ?>&course=<?= e(rawurlencode($courseFilter)) ?>" target="_blank" rel="noopener" class="btn btn-gold">Print Blank Sheet</a>
      </div>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>ID</th><th>Student</th><th>Course</th><th class="num">Present</th><th class="num">Absent</th><th class="num">Late</th><th class="num">Leave</th><th class="num">Attendance %</th></tr></thead>
          <tbody>
            <?php foreach ($students as $s):
              $m = $stats[(int) $s['id']] ?? [];
              $p = $m['Present'] ?? 0; $a = $m['Absent'] ?? 0; $l = $m['Late'] ?? 0; $lv = $m['Leave'] ?? 0;
              $tot = $p + $a + $l + $lv;
              $pct = $tot > 0 ? round((($p + $l) / $tot) * 100) : null;
            ?>
              <tr>
                <td class="mono">#<?= e($s['id']) ?></td>
                <td><strong><?= e($s['name']) ?></strong></td>
                <td class="muted"><?= e($s['category']) ?></td>
                <td class="num text-green"><?= e($p) ?></td>
                <td class="num text-red"><?= e($a) ?></td>
                <td class="num text-amber"><?= e($l) ?></td>
                <td class="num muted"><?= e($lv) ?></td>
                <td class="num <?= $pct !== null && $pct < 75 ? 'text-red' : 'text-navy' ?>"><strong><?= $pct !== null ? e($pct . '%') : '—' ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

function render_leave_requests(array $user): void
{
    $bsScope = branch_scope_sql($user, 's');
    $lrStmt = db()->prepare("SELECT l.*, s.name AS student_name, s.category FROM leave_requests l JOIN students s ON s.id = l.student_id WHERE 1=1{$bsScope['sql']} ORDER BY CASE WHEN l.status = 'Pending' THEN 0 ELSE 1 END, l.id DESC");
    $lrStmt->execute($bsScope['params']);
    $rows = $lrStmt->fetchAll();
    ?>
    <div class="card">
      <h2>Student Leave Requests</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Student</th><th>Dates</th><th>Reason</th><th>Status</th><th class="num">Action</th></tr></thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="5" class="muted center">No leave requests submitted yet.</td></tr>
            <?php else: foreach ($rows as $r): ?>
              <tr>
                <td><strong><?= e($r['student_name']) ?></strong><div class="muted xs"><?= e($r['category']) ?></div></td>
                <td class="mono xs"><?= e($r['from_date']) ?> → <?= e($r['to_date']) ?></td>
                <td class="sm"><?= e($r['reason']) ?></td>
                <td><span class="tag <?= $r['status'] === 'Approved' ? 'tag-green' : ($r['status'] === 'Rejected' ? 'tag-red' : 'tag-gold') ?>"><?= e($r['status']) ?></span></td>
                <td class="num actions-cell">
                  <?php if ($r['status'] === 'Pending' && has_perm($user, 'attendanceWrite')): ?>
                    <form method="post" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="review_leave_request">
                      <input type="hidden" name="return_tab" value="attendance">
                      <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                      <input type="hidden" name="decision" value="Approved">
                      <button type="submit" class="btn btn-xs btn-gold">Approve</button>
                    </form>
                    <form method="post" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="review_leave_request">
                      <input type="hidden" name="return_tab" value="attendance">
                      <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                      <input type="hidden" name="decision" value="Rejected">
                      <button type="submit" class="btn btn-xs btn-danger">Reject</button>
                    </form>
                  <?php else: ?>
                    <span class="xs muted"><?= e($r['reviewed_by']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

function render_staff_attendance(array $user): void
{
    $pdo = db();
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : today_iso();
    $bScope = branch_scope_sql($user);
    $bsfScope = branch_scope_sql($user, 'sf');
    $stStmt = $pdo->prepare("SELECT * FROM staff_profiles WHERE active = 1{$bScope['sql']} ORDER BY name ASC");
    $stStmt->execute($bScope['params']);
    $staff = $stStmt->fetchAll();
    $aStmt = $pdo->prepare("SELECT sa.* FROM staff_attendance sa JOIN staff_profiles sf ON sf.id = sa.staff_id WHERE sa.att_date = ?{$bsfScope['sql']}");
    $aStmt->execute(array_merge([$date], $bsfScope['params']));
    $existing = [];
    foreach ($aStmt->fetchAll() as $r) {
        $existing[(int) $r['staff_id']] = $r;
    }
    ?>
    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="hr_payroll">
        <input type="hidden" name="sub" value="attendance">
        <input type="date" name="date" value="<?= e($date) ?>">
        <button type="submit" class="btn btn-outline">Load Date</button>
      </form>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_staff_attendance">
        <input type="hidden" name="return_tab" value="hr_payroll">
        <input type="hidden" name="att_date" value="<?= e($date) ?>">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Staff Member</th><th>Designation</th><th>Status</th><th>Remark</th></tr></thead>
            <tbody>
              <?php foreach ($staff as $s):
                $sid = (int) $s['id'];
                $rec = $existing[$sid] ?? null;
                $cur = $rec ? $rec['status'] : 'Present';
              ?>
                <tr>
                  <td><strong><?= e($s['name']) ?></strong></td>
                  <td class="muted"><?= e($s['designation']) ?></td>
                  <td>
                    <div class="radio-row">
                      <?php foreach (['Present', 'Absent', 'Late', 'Leave'] as $opt): ?>
                        <label class="radio-opt"><input type="radio" name="status[<?= e($sid) ?>]" value="<?= e($opt) ?>" <?= $cur === $opt ? 'checked' : '' ?> <?= has_perm($user, 'hrWrite') ? '' : 'disabled' ?>><span><?= e($opt) ?></span></label>
                      <?php endforeach; ?>
                    </div>
                  </td>
                  <td><input type="text" name="note[<?= e($sid) ?>]" value="<?= e($rec['note'] ?? '') ?>" placeholder="Note" <?= has_perm($user, 'hrWrite') ? '' : 'disabled' ?>></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (has_perm($user, 'hrWrite') && $staff): ?>
          <div class="row-end" style="margin-top:12px"><button type="submit" class="btn btn-primary">Save Staff Attendance</button></div>
        <?php endif; ?>
      </form>
    </div>
    <?php
}
