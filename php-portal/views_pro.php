<?php
declare(strict_types=1);

function render_scholarships(array $user): void
{
    $pdo = db();
    $sub = (string) ($_GET['sub'] ?? 'schemes');
    if (!in_array($sub, ['schemes', 'awards'], true)) {
        $sub = 'schemes';
    }
    $canWrite = has_perm($user, 'feesWrite');
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name ASC')->fetchAll(PDO::FETCH_COLUMN);
    $schemes = $pdo->query('SELECT * FROM scholarships ORDER BY active DESC, id DESC')->fetchAll();
    $bsScope = branch_scope_sql($user, 's');
    $awStmt = $pdo->prepare(
        "SELECT a.*, s.name AS student_name, s.category AS student_course, s.total_fee, s.discount, s.paid, sc.name AS scheme_name, sc.scheme_type, sc.scheme_value
         FROM scholarship_awards a
         JOIN students s ON s.id = a.student_id
         LEFT JOIN scholarships sc ON sc.id = a.scholarship_id
         WHERE 1=1{$bsScope['sql']}
         ORDER BY a.id DESC"
    );
    $awStmt->execute($bsScope['params']);
    $awards = $awStmt->fetchAll();
    $totalWaived = 0.0;
    foreach ($awards as $aw) {
        $totalWaived += (float) $aw['discount_amount'];
    }
    $activeSchemes = count(array_filter($schemes, fn($r) => (int) $r['active'] === 1));
    $editId = (int) ($_GET['edit'] ?? 0);
    $editScheme = null;
    if ($editId > 0) {
        foreach ($schemes as $r) {
            if ((int) $r['id'] === $editId) { $editScheme = $r; break; }
        }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Scholarships &amp; Fee Waivers</h1>
        <p class="muted">Create merit, sibling &amp; need-based schemes and apply atomic fee waivers to student accounts</p>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Active Schemes</div><div class="kpi-value"><?= e($activeSchemes) ?></div><div class="kpi-sub"><?= e(count($schemes)) ?> total configured</div></div>
      <div class="card kpi-card"><div class="kpi-label">Awards Granted</div><div class="kpi-value"><?= e(count($awards)) ?></div><div class="kpi-sub">Active student waivers</div></div>
      <div class="card kpi-card"><div class="kpi-label">Total Tuition Waived</div><div class="kpi-value text-green"><?= e(fmt_rs($totalWaived)) ?></div><div class="kpi-sub">Deducted from net fee</div></div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=scholarships&sub=schemes" class="<?= $sub === 'schemes' ? 'active' : '' ?>">Scholarship Schemes</a>
      <a href="index.php?tab=scholarships&sub=awards" class="<?= $sub === 'awards' ? 'active' : '' ?>">Awarded Students (<?= e(count($awards)) ?>)</a>
    </div>

    <?php if ($sub === 'schemes'): ?>
      <?php if ($canWrite): ?>
        <div class="card">
          <h2><?= $editScheme ? 'Edit Scholarship Scheme' : 'New Scholarship Scheme' ?></h2>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_scholarship">
            <input type="hidden" name="id" value="<?= e((int) ($editScheme['id'] ?? 0)) ?>">
            <label>Scheme Name *<input type="text" name="name" required value="<?= e($editScheme['name'] ?? '') ?>" placeholder="Merit Topper Grant"></label>
            <label>Discount Type
              <select name="scheme_type">
                <option value="percent" <?= ($editScheme['scheme_type'] ?? 'percent') === 'percent' ? 'selected' : '' ?>>Percentage (%)</option>
                <option value="fixed" <?= ($editScheme['scheme_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Fixed Amount (Rs.)</option>
              </select>
            </label>
            <label>Value *<input type="number" name="scheme_value" step="0.01" min="1" required value="<?= e($editScheme['scheme_value'] ?? '10') ?>"></label>
            <label>Applicable Course
              <select name="course">
                <option value="">All Courses</option>
                <?php foreach ($courses as $c): ?>
                  <option value="<?= e($c) ?>" <?= ($editScheme['course'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="span-2">Eligibility Criteria<input type="text" name="criteria" value="<?= e($editScheme['criteria'] ?? '') ?>" placeholder="90%+ board marks or approved need review"></label>
            <label class="radio-opt span-full"><input type="checkbox" name="active" value="1" <?= !isset($editScheme) || (int) $editScheme['active'] === 1 ? 'checked' : '' ?>> <span>Scheme active for new awards</span></label>
            <div class="span-full row-end">
              <?php if ($editScheme): ?><a href="index.php?tab=scholarships" class="btn btn-outline">Cancel</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editScheme ? 'Update Scheme' : 'Save Scheme' ?></button>
            </div>
          </form>
        </div>
      <?php endif; ?>

      <div class="card">
        <h2>Configured Schemes</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Scheme</th><th>Value</th><th>Course</th><th>Criteria</th><th>Status</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$schemes): ?>
                <tr><td colspan="6" class="muted center">No scholarship schemes yet.</td></tr>
              <?php else: foreach ($schemes as $sc): ?>
                <tr>
                  <td><strong><?= e($sc['name']) ?></strong></td>
                  <td><span class="tag tag-gold"><?= $sc['scheme_type'] === 'percent' ? e((float) $sc['scheme_value']) . '%' : e(fmt_rs($sc['scheme_value'])) ?></span></td>
                  <td><?= e($sc['course'] !== '' ? $sc['course'] : 'All Courses') ?></td>
                  <td class="sm muted"><?= e($sc['criteria'] ?: '—') ?></td>
                  <td><span class="tag <?= (int) $sc['active'] === 1 ? 'tag-green' : 'tag-slate' ?>"><?= (int) $sc['active'] === 1 ? 'Active' : 'Paused' ?></span></td>
                  <td class="num">
                    <?php if ($canWrite): ?>
                      <div class="actions-cell">
                        <a href="index.php?tab=scholarships&edit=<?= e($sc['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_scholarship"><input type="hidden" name="id" value="<?= e($sc['id']) ?>"><button type="submit" class="btn btn-xs btn-outline"><?= (int) $sc['active'] === 1 ? 'Pause' : 'Enable' ?></button></form>
                        <form method="post" class="inline" data-confirm="Delete scholarship scheme <?= e($sc['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_scholarship"><input type="hidden" name="id" value="<?= e($sc['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php else: ?>
      <?php if ($canWrite):
        $bScope = branch_scope_sql($user);
        $stuStmt = $pdo->prepare("SELECT id, name, category, total_fee, discount, paid FROM students WHERE status = 'Active'{$bScope['sql']} ORDER BY name ASC");
        $stuStmt->execute($bScope['params']);
        $students = $stuStmt->fetchAll();
        $activeList = array_filter($schemes, fn($r) => (int) $r['active'] === 1);
      ?>
        <div class="card">
          <h2>Award Scholarship to Student</h2>
          <p class="muted sm" style="margin-top:-4px">Automatically calculates waiver and updates the student's fee discount inside an atomic transaction.</p>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="award_scholarship">
            <label>Student *
              <select name="student_id" required>
                <option value="">— Select Student —</option>
                <?php foreach ($students as $st): $arr = student_arrears($st); ?>
                  <option value="<?= e($st['id']) ?>">#<?= e($st['id']) ?> <?= e($st['name']) ?> (<?= e($st['category']) ?> · Due <?= e(fmt_rs($arr)) ?>)</option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Scholarship Scheme *
              <select name="scholarship_id" required>
                <option value="">— Select Scheme —</option>
                <?php foreach ($activeList as $sc): ?>
                  <option value="<?= e($sc['id']) ?>"><?= e($sc['name']) ?> (<?= $sc['scheme_type'] === 'percent' ? e((float) $sc['scheme_value']) . '%' : e(fmt_rs($sc['scheme_value'])) ?>)</option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Approval Note<input type="text" name="note" placeholder="Principal approval ref / merit proof"></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-gold">Grant Scholarship</button></div>
          </form>
        </div>
      <?php endif; ?>

      <div class="card">
        <h2>Award Registry</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Student</th><th>Scheme</th><th class="num">Waiver</th><th>Date</th><th>Approved By</th><th>Note</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$awards): ?>
                <tr><td colspan="7" class="muted center">No scholarships awarded yet.</td></tr>
              <?php else: foreach ($awards as $aw): ?>
                <tr>
                  <td><a href="index.php?tab=student_view&id=<?= e($aw['student_id']) ?>" class="link-sm"><?= e($aw['student_name'] ?: '#' . $aw['student_id']) ?></a><div class="xs muted"><?= e($aw['student_course'] ?? '') ?></div></td>
                  <td><strong><?= e($aw['scheme_name'] ?: 'Scheme') ?></strong></td>
                  <td class="num text-green"><strong><?= e(fmt_rs($aw['discount_amount'])) ?></strong></td>
                  <td class="mono xs"><?= e($aw['awarded_date']) ?></td>
                  <td class="sm"><?= e($aw['awarded_by']) ?></td>
                  <td class="sm muted"><?= e($aw['note'] ?: '—') ?></td>
                  <td class="num">
                    <?php if ($canWrite): ?>
                      <form method="post" class="inline" data-confirm="Revoke this scholarship and add <?= e(fmt_rs($aw['discount_amount'])) ?> back to the student's payable fee?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="revoke_scholarship">
                        <input type="hidden" name="id" value="<?= e($aw['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-danger">Revoke</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif;
}

function render_batches(array $user): void
{
    $pdo = db();
    $canWrite = has_perm($user, 'studentsWrite');
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name ASC')->fetchAll(PDO::FETCH_COLUMN);
    $bScope = branch_scope_sql($user);
    $btStmt = $pdo->prepare("SELECT * FROM batches WHERE 1=1{$bScope['sql']} ORDER BY CASE status WHEN 'Active' THEN 1 WHEN 'Planned' THEN 2 ELSE 3 END, id DESC");
    $btStmt->execute($bScope['params']);
    $batches = $btStmt->fetchAll();
    $enStmt = $pdo->prepare("SELECT category, batch, COUNT(*) AS cnt FROM students WHERE status = 'Active'{$bScope['sql']} GROUP BY category, batch");
    $enStmt->execute($bScope['params']);
    $enrollRows = $enStmt->fetchAll();
    $enrollMap = [];
    foreach ($enrollRows as $er) {
        $enrollMap[strtolower($er['category'] . '|' . $er['batch'])] = (int) $er['cnt'];
    }
    $totalCap = 0; $totalEnr = 0; $activeCnt = 0;
    foreach ($batches as $b) {
        if ($b['status'] === 'Active') {
            $activeCnt++;
            $totalCap += (int) $b['capacity'];
            $totalEnr += (int) ($enrollMap[strtolower($b['course'] . '|' . $b['shift'])] ?? 0);
        }
    }
    $utilPct = $totalCap > 0 ? min(100, round(($totalEnr / $totalCap) * 100)) : 0;
    $editId = (int) ($_GET['edit'] ?? 0);
    $editBatch = null;
    if ($editId > 0) {
        foreach ($batches as $b) { if ((int) $b['id'] === $editId) { $editBatch = $b; break; } }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Batches &amp; Seat Capacity</h1>
        <p class="muted">Plan cohorts, monitor room fill rates, and roll over courses into the next intake</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=batches" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Active Batches</div><div class="kpi-value"><?= e($activeCnt) ?></div><div class="kpi-sub"><?= e(count($batches)) ?> total cohorts</div></div>
      <div class="card kpi-card"><div class="kpi-label">Active Capacity</div><div class="kpi-value"><?= e($totalEnr) ?> / <?= e($totalCap) ?></div><div class="kpi-sub"><?= e(max(0, $totalCap - $totalEnr)) ?> seats open</div></div>
      <div class="card kpi-card"><div class="kpi-label">Utilization Rate</div><div class="kpi-value text-navy"><?= e($utilPct) ?>%</div><div class="prog-track" style="margin-top:8px"><div class="prog-fill" style="width:<?= e($utilPct) ?>%"></div></div></div>
    </div>

    <?php if ($canWrite): ?>
      <div class="card">
        <h2><?= $editBatch ? 'Edit Batch Cohort' : 'Create New Batch' ?></h2>
        <form method="post" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_batch">
          <input type="hidden" name="id" value="<?= e((int) ($editBatch['id'] ?? 0)) ?>">
          <label>Batch Name *<input type="text" name="name" required value="<?= e($editBatch['name'] ?? '') ?>" placeholder="CS Morning Batch B"></label>
          <label>Course *
            <select name="course" required>
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>" <?= ($editBatch['course'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Shift
            <select name="shift">
              <?php foreach (['Morning', 'Afternoon', 'Evening', 'Weekend'] as $sh): ?>
                <option value="<?= e($sh) ?>" <?= ($editBatch['shift'] ?? 'Morning') === $sh ? 'selected' : '' ?>><?= e($sh) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Instructor<input type="text" name="instructor" value="<?= e($editBatch['instructor'] ?? '') ?>" placeholder="Sir Kamran"></label>
          <label>Room / Lab<input type="text" name="room" value="<?= e($editBatch['room'] ?? '') ?>" placeholder="Lab 1"></label>
          <label>Seat Capacity<input type="number" name="capacity" min="1" max="500" value="<?= e((int) ($editBatch['capacity'] ?? 25)) ?>"></label>
          <label>Start Date<input type="date" name="start_date" value="<?= e($editBatch['start_date'] ?? today_iso()) ?>"></label>
          <label>End Date<input type="date" name="end_date" value="<?= e($editBatch['end_date'] ?? date('Y-m-d', strtotime('+90 days'))) ?>"></label>
          <label>Status
            <select name="status">
              <?php foreach (['Planned', 'Active', 'Completed'] as $st): ?>
                <option value="<?= e($st) ?>" <?= ($editBatch['status'] ?? 'Active') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Fee Override (Rs., 0 = default)<input type="number" name="fee_override" min="0" step="100" value="<?= e((float) ($editBatch['fee_override'] ?? 0)) ?>"></label>
          <label class="span-2">Notes<input type="text" name="notes" value="<?= e($editBatch['notes'] ?? '') ?>" placeholder="Lab syllabus, cohort coordinator, etc."></label>
          <div class="span-full row-end">
            <?php if ($editBatch): ?><a href="index.php?tab=batches" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editBatch ? 'Update Batch' : 'Save Batch' ?></button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <h2>All Cohorts</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Batch</th><th>Course / Shift</th><th>Instructor &amp; Room</th><th>Dates</th><th>Seat Fill</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$batches): ?>
              <tr><td colspan="7" class="muted center">No batches created yet.</td></tr>
            <?php else: foreach ($batches as $b):
              $enrolled = (int) ($enrollMap[strtolower($b['course'] . '|' . $b['shift'])] ?? 0);
              $cap = max(1, (int) $b['capacity']);
              $pct = min(100, (int) round(($enrolled / $cap) * 100));
              $stTag = $b['status'] === 'Active' ? 'tag-green' : ($b['status'] === 'Planned' ? 'tag-gold' : 'tag-slate');
            ?>
              <tr>
                <td><strong><?= e($b['name']) ?></strong><?php if ((float) $b['fee_override'] > 0): ?><div class="xs muted">Override: <?= e(fmt_rs($b['fee_override'])) ?></div><?php endif; ?></td>
                <td><?= e($b['course']) ?><div class="xs muted"><?= e($b['shift']) ?></div></td>
                <td class="sm"><?= e($b['instructor'] ?: '—') ?><div class="xs muted"><?= e($b['room'] ?: 'Room TBD') ?></div></td>
                <td class="mono xs"><?= e($b['start_date'] ?: '—') ?><br><?= e($b['end_date'] ?: '—') ?></td>
                <td style="min-width:130px">
                  <div class="xs" style="display:flex;justify-content:space-between;margin-bottom:4px"><span><strong><?= e($enrolled) ?></strong>/<?= e($cap) ?></span><span class="<?= $pct >= 95 ? 'text-red' : 'muted' ?>"><?= e($pct) ?>%</span></div>
                  <div class="prog-track"><div class="prog-fill" style="width:<?= e($pct) ?>%"></div></div>
                </td>
                <td><span class="tag <?= $stTag ?>"><?= e($b['status']) ?></span></td>
                <td class="num">
                  <div class="actions-cell">
                    <a href="index.php?tab=students&q=<?= e(rawurlencode((string) $b['course'])) ?>" class="btn btn-xs btn-outline">Roster</a>
                    <?php if ($canWrite): ?>
                      <a href="index.php?tab=batches&edit=<?= e($b['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="clone_batch"><input type="hidden" name="id" value="<?= e($b['id']) ?>"><button type="submit" class="btn btn-xs btn-gold" title="Create next intake batch">Next Intake</button></form>
                      <form method="post" class="inline" data-confirm="Delete batch <?= e($b['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_batch"><input type="hidden" name="id" value="<?= e($b['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

function render_reminders(array $user): void
{
    $pdo = db();
    $settings = get_settings();
    $canWrite = has_perm($user, 'feesWrite');
    $sub = (string) ($_GET['sub'] ?? 'queue');
    if (!in_array($sub, ['queue', 'history', 'templates'], true)) {
        $sub = 'queue';
    }
    $defaultTpl = "Assalam-o-Alaikum {name}, this is a friendly reminder from {academy} regarding your pending fee of {amount} for {course}. Please clear your dues at your earliest convenience. Thank you!";
    $tpl = trim((string) ($settings['fee_reminder_template'] ?? '')) !== '' ? (string) $settings['fee_reminder_template'] : $defaultTpl;

    $today = today_iso();
    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $ovStmt = $pdo->prepare("SELECT i.student_id, MIN(i.due_date) AS earliest_due, COUNT(*) AS overdue_cnt FROM installments i JOIN students s ON s.id = i.student_id WHERE i.status = 'Pending' AND i.due_date < ?{$bsScope['sql']} GROUP BY i.student_id");
    $ovStmt->execute(array_merge([$today], $bsScope['params']));
    $overdueRows = $ovStmt->fetchAll();
    $overdueMap = [];
    foreach ($overdueRows as $or) {
        $overdueMap[(int) $or['student_id']] = $or;
    }
    $stuStmt = $pdo->prepare("SELECT * FROM students WHERE status != 'Dropped'{$bScope['sql']} ORDER BY name ASC");
    $stuStmt->execute($bScope['params']);
    $students = $stuStmt->fetchAll();
    $defaulters = [];
    $totalDue = 0.0;
    $criticalCnt = 0;
    foreach ($students as $s) {
        $arr = student_arrears($s);
        if ($arr <= 0) continue;
        $ov = $overdueMap[(int) $s['id']] ?? null;
        $daysLate = $ov ? max(0, (int) floor((time() - strtotime((string) $ov['earliest_due'])) / 86400)) : 0;
        if ($daysLate >= 15) $criticalCnt++;
        $totalDue += $arr;
        $defaulters[] = ['student' => $s, 'arrears' => $arr, 'days_late' => $daysLate, 'overdue_cnt' => (int) ($ov['overdue_cnt'] ?? 0)];
    }
    usort($defaulters, fn($a, $b) => [$b['days_late'], $b['arrears']] <=> [$a['days_late'], $a['arrears']]);

    $hStmt = $pdo->prepare(
        "SELECT r.*, s.name AS student_name, s.phone AS student_phone, s.category AS course
         FROM fee_reminders r
         JOIN students s ON s.id = r.student_id
         WHERE 1=1{$bsScope['sql']}
         ORDER BY r.id DESC LIMIT 120"
    );
    $hStmt->execute($bsScope['params']);
    $history = $hStmt->fetchAll();
    $promisedCnt = count(array_filter($history, fn($h) => $h['status'] === 'Promised'));
    ?>
    <div class="page-head">
      <div>
        <h1>Fee Defaulters &amp; Reminder Queue</h1>
        <p class="muted">Track pending dues, send 1-click WhatsApp reminders, and log promise-to-pay dates</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=defaulters" class="btn btn-outline">Export Defaulters CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Pending Accounts</div><div class="kpi-value text-red"><?= e(count($defaulters)) ?></div><div class="kpi-sub"><?= e($criticalCnt) ?> overdue 15+ days</div></div>
      <div class="card kpi-card"><div class="kpi-label">Total Receivables</div><div class="kpi-value"><?= e(fmt_rs($totalDue)) ?></div><div class="kpi-sub">Active unpaid fee balance</div></div>
      <div class="card kpi-card"><div class="kpi-label">Promised to Pay</div><div class="kpi-value text-amber"><?= e($promisedCnt) ?></div><div class="kpi-sub">Logged follow-ups awaiting payment</div></div>
      <div class="card kpi-card"><div class="kpi-label">Reminders Logged</div><div class="kpi-value"><?= e(count($history)) ?></div><div class="kpi-sub">Audit trail saved</div></div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=reminders&sub=queue" class="<?= $sub === 'queue' ? 'active' : '' ?>">Defaulter Queue (<?= e(count($defaulters)) ?>)</a>
      <a href="index.php?tab=reminders&sub=history" class="<?= $sub === 'history' ? 'active' : '' ?>">Follow-up History (<?= e(count($history)) ?>)</a>
      <a href="index.php?tab=reminders&sub=templates" class="<?= $sub === 'templates' ? 'active' : '' ?>">Message Template</a>
    </div>

    <?php if ($sub === 'queue'): ?>
      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Student</th><th>Course &amp; Contact</th><th class="num">Balance Due</th><th>Severity</th><th class="num">Reminder Actions</th></tr></thead>
            <tbody>
              <?php if (!$defaulters): ?>
                <tr><td colspan="5" class="text-green center">All enrolled student accounts are clear!</td></tr>
              <?php else: foreach ($defaulters as $d):
                $s = $d['student'];
                $arr = $d['arrears'];
                $days = $d['days_late'];
                $msg = str_replace(
                    ['{name}', '{academy}', '{amount}', '{course}'],
                    [$s['name'], $settings['name'], fmt_rs($arr), $s['category']],
                    $tpl
                );
                $wa = wa_link($s['phone'] ?: $s['guardian_phone'], $msg);
                $sevTag = $days >= 15 ? 'tag-red' : ($days > 0 ? 'tag-gold' : 'tag-slate');
                $sevTxt = $days > 0 ? "{$days}d overdue" : 'Upcoming';
              ?>
                <tr>
                  <td><a href="index.php?tab=student_view&id=<?= e($s['id']) ?>" class="link-sm">#<?= e($s['id']) ?> <?= e($s['name']) ?></a><div class="xs muted">Guardian: <?= e($s['fname']) ?></div></td>
                  <td class="sm"><?= e($s['category']) ?><div class="xs muted mono"><?= e($s['phone'] ?: ($s['guardian_phone'] ?: 'No phone')) ?></div></td>
                  <td class="num text-red"><strong><?= e(fmt_rs($arr)) ?></strong></td>
                  <td><span class="tag <?= $sevTag ?>"><?= e($sevTxt) ?></span></td>
                  <td class="num">
                    <div class="actions-cell">
                      <?php if ($wa !== ''): ?>
                        <a href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-xs btn-gold">WhatsApp</a>
                      <?php endif; ?>
                      <a href="print.php?doc=demand&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Demand Notice</a>
                      <?php if ($canWrite): ?>
                        <details style="display:inline-block;text-align:left">
                          <summary class="btn btn-xs btn-primary" style="list-style:none">Log Follow-Up</summary>
                          <form method="post" class="card stack-sm" style="position:relative;min-width:260px;margin:6px 0 0;padding:12px">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="log_fee_reminder">
                            <input type="hidden" name="student_id" value="<?= e($s['id']) ?>">
                            <input type="hidden" name="amount_due" value="<?= e($arr) ?>">
                            <input type="hidden" name="template_name" value="Standard">
                            <select name="channel"><option>WhatsApp</option><option>Phone</option><option>SMS</option><option>Email</option><option>In-Person</option></select>
                            <textarea name="message" rows="2" required><?= e($msg) ?></textarea>
                            <select name="status"><option value="Logged">Sent / Logged</option><option value="Promised">Promised to Pay</option><option value="Resolved">Resolved</option></select>
                            <label class="xs">Promised Date<input type="date" name="promised_date"></label>
                            <button type="submit" class="btn btn-xs btn-primary">Save Log</button>
                          </form>
                        </details>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php elseif ($sub === 'history'): ?>
      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Date</th><th>Student</th><th>Channel</th><th class="num">Due</th><th>Status</th><th>Promised</th><th class="num">Update</th></tr></thead>
            <tbody>
              <?php if (!$history): ?>
                <tr><td colspan="7" class="muted center">No fee reminders logged yet.</td></tr>
              <?php else: foreach ($history as $h):
                $sTag = $h['status'] === 'Resolved' ? 'tag-green' : ($h['status'] === 'Promised' ? 'tag-gold' : 'tag-slate');
              ?>
                <tr>
                  <td class="mono xs"><?= e($h['sent_at']) ?><div class="muted"><?= e($h['sent_by']) ?></div></td>
                  <td><a href="index.php?tab=student_view&id=<?= e($h['student_id']) ?>" class="link-sm"><?= e($h['student_name'] ?: '#' . $h['student_id']) ?></a><div class="xs muted"><?= e(substr((string) $h['message'], 0, 72)) ?>...</div></td>
                  <td><span class="tag tag-navy"><?= e($h['channel']) ?></span></td>
                  <td class="num"><?= e(fmt_rs($h['amount_due'])) ?></td>
                  <td><span class="tag <?= $sTag ?>"><?= e($h['status']) ?></span></td>
                  <td class="mono xs"><?= e($h['promised_date'] ?: '—') ?></td>
                  <td class="num">
                    <?php if ($canWrite): ?>
                      <form method="post" class="inline-adjust" style="justify-content:flex-end">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_reminder_status">
                        <input type="hidden" name="id" value="<?= e($h['id']) ?>">
                        <input type="hidden" name="promised_date" value="<?= e($h['promised_date']) ?>">
                        <select name="status" style="width:auto;padding:4px 6px;font-size:11.5px">
                          <?php foreach (['Logged', 'Promised', 'Resolved'] as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $h['status'] === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-xs btn-outline">Save</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php else: ?>
      <div class="card">
        <h2>WhatsApp &amp; SMS Reminder Template</h2>
        <p class="muted sm">Available placeholders: <code>{name}</code>, <code>{academy}</code>, <code>{amount}</code>, <code>{course}</code></p>
        <form method="post" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_reminder_template">
          <textarea name="fee_reminder_template" rows="4" required <?= !$canWrite ? 'disabled' : '' ?>><?= e($tpl) ?></textarea>
          <?php if ($canWrite): ?>
            <div class="row-end"><button type="submit" class="btn btn-primary">Save Template</button></div>
          <?php endif; ?>
        </form>
      </div>
    <?php endif;
}

function render_alumni(array $user): void
{
    $pdo = db();
    $canWrite = has_perm($user, 'studentsWrite');
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name ASC')->fetchAll(PDO::FETCH_COLUMN);
    $statusFilter = trim((string) ($_GET['status'] ?? ''));
    $sql = 'SELECT * FROM alumni';
    $params = [];
    if ($statusFilter !== '') {
        $sql .= ' WHERE employment_status = ?';
        $params[] = $statusFilter;
    }
    $sql .= ' ORDER BY graduation_year DESC, id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $alumni = $stmt->fetchAll();

    $allAlumni = $pdo->query('SELECT employment_status, package_monthly FROM alumni')->fetchAll();
    $total = count($allAlumni);
    $placed = 0; $pkgSum = 0.0; $pkgCnt = 0;
    foreach ($allAlumni as $a) {
        if (in_array($a['employment_status'], ['Employed', 'Self-Employed'], true)) {
            $placed++;
        }
        if ((float) $a['package_monthly'] > 0) {
            $pkgSum += (float) $a['package_monthly'];
            $pkgCnt++;
        }
    }
    $rate = $total > 0 ? round(($placed / $total) * 100) : 0;
    $avgPkg = $pkgCnt > 0 ? round($pkgSum / $pkgCnt) : 0;
    $editId = (int) ($_GET['edit'] ?? 0);
    $editRow = null;
    if ($editId > 0) {
        foreach ($alumni as $r) { if ((int) $r['id'] === $editId) { $editRow = $r; break; } }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Alumni &amp; Placement Tracker</h1>
        <p class="muted">Track graduate outcomes, employers, monthly packages, and campus placement rate</p>
      </div>
      <div class="head-actions">
        <?php if ($canWrite): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="import_completed_alumni"><button type="submit" class="btn btn-gold">Import Completed Students</button></form>
        <?php endif; ?>
        <a href="print.php?doc=alumni" target="_blank" rel="noopener" class="btn btn-outline">Print Directory</a>
        <a href="index.php?export=csv&type=alumni" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Total Alumni</div><div class="kpi-value"><?= e($total) ?></div><div class="kpi-sub">Recorded graduates</div></div>
      <div class="card kpi-card"><div class="kpi-label">Placed / Self-Employed</div><div class="kpi-value text-green"><?= e($placed) ?></div><div class="kpi-sub">Active career outcomes</div></div>
      <div class="card kpi-card"><div class="kpi-label">Placement Rate</div><div class="kpi-value text-navy"><?= e($rate) ?>%</div><div class="prog-track" style="margin-top:8px"><div class="prog-fill" style="width:<?= e($rate) ?>%"></div></div></div>
      <div class="card kpi-card"><div class="kpi-label">Avg. Monthly Package</div><div class="kpi-value"><?= e($avgPkg > 0 ? fmt_rs($avgPkg) : '—') ?></div><div class="kpi-sub">From reported salaries</div></div>
    </div>

    <?php if ($canWrite): ?>
      <div class="card">
        <h2><?= $editRow ? 'Edit Alumni Profile' : 'Add Alumni Record' ?></h2>
        <form method="post" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_alumni">
          <input type="hidden" name="id" value="<?= e((int) ($editRow['id'] ?? 0)) ?>">
          <input type="hidden" name="student_id" value="<?= e((int) ($editRow['student_id'] ?? 0)) ?>">
          <label>Full Name *<input type="text" name="name" required value="<?= e($editRow['name'] ?? '') ?>"></label>
          <label>Course *
            <select name="course" required>
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>" <?= ($editRow['course'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Graduation Year<input type="text" name="graduation_year" maxlength="4" value="<?= e($editRow['graduation_year'] ?? date('Y')) ?>"></label>
          <label>Status
            <select name="employment_status">
              <?php foreach (['Employed', 'Self-Employed', 'Higher Studies', 'Seeking'] as $st): ?>
                <option value="<?= e($st) ?>" <?= ($editRow['employment_status'] ?? 'Employed') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Employer / Business<input type="text" name="employer" value="<?= e($editRow['employer'] ?? '') ?>" placeholder="Company or Freelance"></label>
          <label>Role / Designation<input type="text" name="role_title" value="<?= e($editRow['role_title'] ?? '') ?>" placeholder="Junior Developer"></label>
          <label>Monthly Package (Rs.)<input type="number" name="package_monthly" min="0" step="500" value="<?= e((float) ($editRow['package_monthly'] ?? 0)) ?>"></label>
          <label>City<input type="text" name="city" value="<?= e($editRow['city'] ?? '') ?>"></label>
          <label>Phone<input type="text" name="phone" value="<?= e($editRow['phone'] ?? '') ?>"></label>
          <label>Email<input type="email" name="email" value="<?= e($editRow['email'] ?? '') ?>"></label>
          <label>Placed Date<input type="date" name="placed_date" value="<?= e($editRow['placed_date'] ?? '') ?>"></label>
          <label>Notes<input type="text" name="notes" value="<?= e($editRow['notes'] ?? '') ?>"></label>
          <div class="span-full row-end">
            <?php if ($editRow): ?><a href="index.php?tab=alumni" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editRow ? 'Update Alumni' : 'Save Alumni' ?></button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="alumni">
        <select name="status" onchange="this.form.submit()">
          <option value="">All Statuses</option>
          <?php foreach (['Employed', 'Self-Employed', 'Higher Studies', 'Seeking'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Graduate</th><th>Course / Year</th><th>Status</th><th>Employer &amp; Role</th><th class="num">Package</th><th>Contact</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$alumni): ?>
              <tr><td colspan="7" class="muted center">No alumni records match your filter.</td></tr>
            <?php else: foreach ($alumni as $a):
              $tag = in_array($a['employment_status'], ['Employed', 'Self-Employed'], true) ? 'tag-green' : ($a['employment_status'] === 'Higher Studies' ? 'tag-navy' : 'tag-gold');
            ?>
              <tr>
                <td><strong><?= e($a['name']) ?></strong><?php if ($a['city'] !== ''): ?><div class="xs muted"><?= e($a['city']) ?></div><?php endif; ?></td>
                <td><?= e($a['course']) ?><div class="xs muted">Class of <?= e($a['graduation_year']) ?></div></td>
                <td><span class="tag <?= $tag ?>"><?= e($a['employment_status']) ?></span></td>
                <td class="sm"><?= e($a['employer'] ?: '—') ?><div class="xs muted"><?= e($a['role_title'] ?: '') ?></div></td>
                <td class="num"><?= (float) $a['package_monthly'] > 0 ? e(fmt_rs($a['package_monthly'])) : '—' ?></td>
                <td class="xs mono"><?= e($a['phone'] ?: '—') ?><?php if ($a['email'] !== ''): ?><br><?= e($a['email']) ?><?php endif; ?></td>
                <td class="num">
                  <?php if ($canWrite): ?>
                    <div class="actions-cell">
                      <a href="index.php?tab=alumni&edit=<?= e($a['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                      <form method="post" class="inline" data-confirm="Remove <?= e($a['name']) ?> from Alumni directory?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_alumni"><input type="hidden" name="id" value="<?= e($a['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
                    </div>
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

function render_exams(array $user): void
{
    $pdo = db();
    $canWrite = has_perm($user, 'assessmentsWrite');
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name ASC')->fetchAll(PDO::FETCH_COLUMN);
    $bScope = branch_scope_sql($user);
    $exStmt = $pdo->prepare("SELECT * FROM exam_schedules WHERE 1=1{$bScope['sql']} ORDER BY exam_date ASC, start_time ASC");
    $exStmt->execute($bScope['params']);
    $exams = $exStmt->fetchAll();
    $today = today_iso();
    $upcoming = count(array_filter($exams, fn($e) => $e['status'] === 'Scheduled' && $e['exam_date'] >= $today));
    $completed = count(array_filter($exams, fn($e) => $e['status'] === 'Completed'));
    $editId = (int) ($_GET['edit'] ?? 0);
    $editExam = null;
    if ($editId > 0) {
        foreach ($exams as $ex) { if ((int) $ex['id'] === $editId) { $editExam = $ex; break; } }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Exam Schedules &amp; Date Sheet</h1>
        <p class="muted">Schedule exams with automatic room &amp; invigilator conflict detection and printable date sheets</p>
      </div>
      <div class="head-actions">
        <a href="print.php?doc=datesheet" target="_blank" rel="noopener" class="btn btn-gold">Print Date Sheet</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Upcoming Exams</div><div class="kpi-value text-navy"><?= e($upcoming) ?></div><div class="kpi-sub">Scheduled from today</div></div>
      <div class="card kpi-card"><div class="kpi-label">Completed</div><div class="kpi-value text-green"><?= e($completed) ?></div><div class="kpi-sub">Finished examinations</div></div>
      <div class="card kpi-card"><div class="kpi-label">Total Entries</div><div class="kpi-value"><?= e(count($exams)) ?></div><div class="kpi-sub">Across all courses</div></div>
    </div>

    <?php if ($canWrite): ?>
      <div class="card">
        <h2><?= $editExam ? 'Edit Exam Entry' : 'Schedule Exam' ?></h2>
        <form method="post" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_exam_schedule">
          <input type="hidden" name="id" value="<?= e((int) ($editExam['id'] ?? 0)) ?>">
          <label>Exam Title *<input type="text" name="title" required value="<?= e($editExam['title'] ?? '') ?>" placeholder="Final Practical Examination"></label>
          <label>Course *
            <select name="course" required>
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>" <?= ($editExam['course'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Batch
            <select name="batch">
              <?php foreach (['All', 'Morning', 'Afternoon', 'Evening', 'Weekend'] as $b): ?>
                <option value="<?= e($b) ?>" <?= ($editExam['batch'] ?? 'All') === $b ? 'selected' : '' ?>><?= e($b) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Exam Date *<input type="date" name="exam_date" required value="<?= e($editExam['exam_date'] ?? date('Y-m-d', strtotime('+7 days'))) ?>"></label>
          <label>Start Time *<input type="time" name="start_time" required value="<?= e($editExam['start_time'] ?? '09:00') ?>"></label>
          <label>End Time *<input type="time" name="end_time" required value="<?= e($editExam['end_time'] ?? '11:00') ?>"></label>
          <label>Room / Hall *<input type="text" name="room" required value="<?= e($editExam['room'] ?? 'Hall A') ?>"></label>
          <label>Invigilator<input type="text" name="invigilator" value="<?= e($editExam['invigilator'] ?? '') ?>" placeholder="Sir Kamran"></label>
          <label>Status
            <select name="status">
              <?php foreach (['Scheduled', 'Completed', 'Cancelled'] as $st): ?>
                <option value="<?= e($st) ?>" <?= ($editExam['status'] ?? 'Scheduled') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Total Marks<input type="number" name="total_marks" min="1" value="<?= e((int) ($editExam['total_marks'] ?? 100)) ?>"></label>
          <label>Passing Marks<input type="number" name="pass_marks" min="0" value="<?= e((int) ($editExam['pass_marks'] ?? 50)) ?>"></label>
          <label>Instructions<input type="text" name="instructions" value="<?= e($editExam['instructions'] ?? '') ?>" placeholder="Bring ID & admit card"></label>
          <div class="span-full row-end">
            <?php if ($editExam): ?><a href="index.php?tab=exams" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editExam ? 'Update Exam' : 'Add to Date Sheet' ?></button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <h2>Master Date Sheet</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Date &amp; Time</th><th>Exam / Course</th><th>Room &amp; Invigilator</th><th class="num">Marks</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$exams): ?>
              <tr><td colspan="6" class="muted center">No exams scheduled yet.</td></tr>
            <?php else: foreach ($exams as $ex):
              $tag = $ex['status'] === 'Completed' ? 'tag-green' : ($ex['status'] === 'Cancelled' ? 'tag-red' : 'tag-navy');
            ?>
              <tr>
                <td class="mono xs"><strong><?= e($ex['exam_date']) ?></strong><br><?= e($ex['start_time']) ?>–<?= e($ex['end_time']) ?></td>
                <td><strong><?= e($ex['title']) ?></strong><div class="xs muted"><?= e($ex['course']) ?> · <?= e($ex['batch']) ?></div><?php if ($ex['instructions'] !== ''): ?><div class="xs muted"><?= e($ex['instructions']) ?></div><?php endif; ?></td>
                <td class="sm"><?= e($ex['room']) ?><div class="xs muted"><?= e($ex['invigilator'] ?: 'TBA') ?></div></td>
                <td class="num xs"><strong><?= e($ex['total_marks']) ?></strong><div class="muted">Pass <?= e($ex['pass_marks']) ?></div></td>
                <td><span class="tag <?= $tag ?>"><?= e($ex['status']) ?></span></td>
                <td class="num">
                  <?php if ($canWrite): ?>
                    <div class="actions-cell">
                      <a href="index.php?tab=exams&edit=<?= e($ex['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                      <?php if ($ex['status'] === 'Scheduled'): ?>
                        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="set_exam_status"><input type="hidden" name="id" value="<?= e($ex['id']) ?>"><input type="hidden" name="status" value="Completed"><button type="submit" class="btn btn-xs btn-gold">Complete</button></form>
                      <?php endif; ?>
                      <form method="post" class="inline" data-confirm="Delete exam <?= e($ex['title']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_exam_schedule"><input type="hidden" name="id" value="<?= e($ex['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
                    </div>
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
