<?php
declare(strict_types=1);

function render_dashboard(array $user): void
{
    $pdo = db();
    $today = today_iso();
    $month = current_month();

    $students = $pdo->query('SELECT * FROM students ORDER BY id DESC')->fetchAll();
    $activeCount = 0;
    $totalArrears = 0.0;
    $defaulters = [];
    foreach ($students as $s) {
        if ($s['status'] === 'Active') {
            $activeCount++;
        }
        $arr = student_arrears($s);
        if ($arr > 0) {
            $totalArrears += $arr;
            $defaulters[] = ['student' => $s, 'arrears' => $arr];
        }
    }
    usort($defaulters, static fn($a, $b) => $b['arrears'] <=> $a['arrears']);

    $monthIncome = 0.0;
    $monthExpense = 0.0;
    if (has_perm($user, 'viewRevenue')) {
        $txStmt = $pdo->prepare('SELECT tx_type, SUM(amount) AS total FROM transactions WHERE tx_date LIKE ? GROUP BY tx_type');
        $txStmt->execute([$month . '%']);
        foreach ($txStmt->fetchAll() as $row) {
            if ($row['tx_type'] === 'income') {
                $monthIncome = (float) $row['total'];
            } else {
                $monthExpense = (float) $row['total'];
            }
        }
    }

    $dueLeadsStmt = $pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE status NOT IN ('Converted', 'Lost') AND follow_up_date <= ?");
    $dueLeadsStmt->execute([$today]);
    $dueLeads = (int) $dueLeadsStmt->fetchColumn();

    $overdueInstStmt = $pdo->prepare("SELECT COUNT(*) FROM installments WHERE status = 'Pending' AND due_date < ?");
    $overdueInstStmt->execute([$today]);
    $overdueInst = (int) $overdueInstStmt->fetchColumn();

    $attStmt = $pdo->prepare('SELECT status, COUNT(*) AS cnt FROM attendance WHERE att_date = ? GROUP BY status');
    $attStmt->execute([$today]);
    $attPresent = 0;
    $attTotal = 0;
    foreach ($attStmt->fetchAll() as $r) {
        $attTotal += (int) $r['cnt'];
        if (in_array($r['status'], ['Present', 'Late'], true)) {
            $attPresent += (int) $r['cnt'];
        }
    }
    $attPct = $attTotal > 0 ? round(($attPresent / $attTotal) * 100) : 0;

    // Top performers from test_results
    $leaders = $pdo->query("
        SELECT s.id, s.name, s.category,
               SUM(r.score + r.speech_marks) AS got_marks,
               SUM(r.total + r.total_speech_max) AS max_marks
        FROM test_results r
        JOIN students s ON s.id = r.student_id
        GROUP BY s.id, s.name, s.category
        HAVING SUM(r.total + r.total_speech_max) > 0
        ORDER BY (SUM(r.score + r.speech_marks) / SUM(r.total + r.total_speech_max)) DESC
        LIMIT 5
    ")->fetchAll();

    // Notices
    $notices = $pdo->query('SELECT * FROM notices ORDER BY pinned DESC, notice_date DESC, id DESC LIMIT 4')->fetchAll();

    // Recent receipts
    $receipts = has_perm($user, 'feesRead')
        ? $pdo->query('SELECT * FROM fee_payments ORDER BY id DESC LIMIT 6')->fetchAll()
        : [];
    ?>
    <div class="page-head">
      <div>
        <h1>Dashboard</h1>
        <p class="muted">Campus overview for <?= e(date('l, d F Y')) ?></p>
      </div>
      <div class="head-actions">
        <?php if (has_perm($user, 'studentsWrite')): ?>
          <a href="index.php?tab=students#add-student" class="btn btn-primary">+ Enroll Student</a>
        <?php endif; ?>
        <?php if (has_perm($user, 'feesWrite')): ?>
          <a href="index.php?tab=fees" class="btn btn-gold">Collect Fee</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card">
        <div class="kpi-label">Active Students</div>
        <div class="kpi-value"><?= e($activeCount) ?></div>
        <div class="kpi-sub"><?= e(count($students)) ?> total enrolled</div>
      </div>
      <?php if (has_perm($user, 'viewRevenue')): ?>
        <div class="card kpi-card">
          <div class="kpi-label">Income (<?= e($month) ?>)</div>
          <div class="kpi-value text-green"><?= e(fmt_rs($monthIncome)) ?></div>
          <div class="kpi-sub">Expenses: <?= e(fmt_rs($monthExpense)) ?></div>
        </div>
        <div class="card kpi-card">
          <div class="kpi-label">Net Surplus</div>
          <div class="kpi-value <?= ($monthIncome - $monthExpense) >= 0 ? 'text-navy' : 'text-red' ?>">
            <?= e(fmt_rs($monthIncome - $monthExpense)) ?>
          </div>
          <div class="kpi-sub">Current month cashflow</div>
        </div>
      <?php endif; ?>
      <?php if (has_perm($user, 'feesRead')): ?>
        <div class="card kpi-card">
          <div class="kpi-label">Pending Arrears</div>
          <div class="kpi-value text-amber"><?= e(fmt_rs($totalArrears)) ?></div>
          <div class="kpi-sub"><?= e(count($defaulters)) ?> student(s) with dues</div>
        </div>
      <?php endif; ?>
      <div class="card kpi-card">
        <div class="kpi-label">Attendance Today</div>
        <div class="kpi-value"><?= e($attTotal > 0 ? $attPct . '%' : '—') ?></div>
        <div class="kpi-sub"><?= e($attPresent) ?> / <?= e($attTotal) ?> marked</div>
      </div>
    </div>

    <?php if ($dueLeads > 0 || $overdueInst > 0): ?>
      <div class="alert-strip">
        <strong>Action Alerts:</strong>
        <?php if ($dueLeads > 0): ?>
          <a href="index.php?tab=inquiries" class="alert-chip"><?= e($dueLeads) ?> inquiry follow-up(s) due</a>
        <?php endif; ?>
        <?php if ($overdueInst > 0 && has_perm($user, 'feesRead')): ?>
          <a href="index.php?tab=fees&sub=installments" class="alert-chip alert-red"><?= e($overdueInst) ?> overdue installment(s)</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="grid-2">
      <div class="card">
        <div class="card-head">
          <h2>Recent Notices</h2>
          <a href="index.php?tab=notices" class="link-sm">View all</a>
        </div>
        <?php if (!$notices): ?>
          <p class="muted">No announcements posted yet.</p>
        <?php else: ?>
          <div class="stack-sm">
            <?php foreach ($notices as $n): ?>
              <div class="list-item">
                <div class="row-between">
                  <strong><?= $n['pinned'] ? '★ ' : '' ?><?= e($n['title']) ?></strong>
                  <span class="tag <?= $n['priority'] === 'Urgent' ? 'tag-red' : ($n['priority'] === 'Important' ? 'tag-gold' : 'tag-slate') ?>"><?= e($n['priority']) ?></span>
                </div>
                <p class="muted sm"><?= e(mb_strimwidth((string) $n['body'], 0, 120, '…')) ?></p>
                <div class="meta-line"><?= e($n['audience']) ?> · <?= e($n['notice_date']) ?> · <a href="print.php?doc=notice&id=<?= e($n['id']) ?>" target="_blank" rel="noopener">Print</a></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <div class="card-head">
          <h2>Top Performers</h2>
          <a href="index.php?tab=assessments&sub=results" class="link-sm">Analytics</a>
        </div>
        <?php if (!$leaders): ?>
          <p class="muted">No assessment results recorded yet.</p>
        <?php else: ?>
          <table class="tbl">
            <thead><tr><th>Rank</th><th>Student</th><th>Course</th><th class="num">Score</th></tr></thead>
            <tbody>
              <?php foreach ($leaders as $i => $l):
                  $pct = round(((float) $l['got_marks'] / max(1.0, (float) $l['max_marks'])) * 100, 1);
              ?>
                <tr>
                  <td>#<?= e($i + 1) ?></td>
                  <td><strong><?= e($l['name']) ?></strong></td>
                  <td class="muted"><?= e($l['category']) ?></td>
                  <td class="num"><strong><?= e($pct) ?>%</strong></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <?php if (has_perm($user, 'feesRead')): ?>
      <div class="grid-2">
        <div class="card">
          <div class="card-head">
            <h2>Recent Fee Receipts</h2>
            <a href="index.php?tab=fees&sub=history" class="link-sm">Full history</a>
          </div>
          <?php if (!$receipts): ?>
            <p class="muted">No fee receipts yet.</p>
          <?php else: ?>
            <table class="tbl">
              <thead><tr><th>Receipt</th><th>Student</th><th>Date</th><th class="num">Amount</th><th></th></tr></thead>
              <tbody>
                <?php foreach ($receipts as $r): ?>
                  <tr>
                    <td class="mono"><?= e($r['receipt_no']) ?></td>
                    <td><?= e($r['student_name']) ?></td>
                    <td class="muted"><?= e($r['pay_date']) ?></td>
                    <td class="num text-green"><?= e(fmt_rs($r['amount'])) ?></td>
                    <td class="num"><a href="print.php?doc=receipt&id=<?= e($r['id']) ?>" target="_blank" rel="noopener" class="link-sm">Print</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>

        <div class="card">
          <div class="card-head">
            <h2>Pending Fee Balances</h2>
            <a href="index.php?tab=fees&sub=pending" class="link-sm">All dues</a>
          </div>
          <?php if (!$defaulters): ?>
            <p class="muted">All student fees are cleared.</p>
          <?php else: ?>
            <table class="tbl">
              <thead><tr><th>Student</th><th>Course</th><th class="num">Arrears</th><th></th></tr></thead>
              <tbody>
                <?php foreach (array_slice($defaulters, 0, 6) as $d): $st = $d['student']; ?>
                  <tr>
                    <td><strong><?= e($st['name']) ?></strong></td>
                    <td class="muted"><?= e($st['category']) ?></td>
                    <td class="num text-red"><?= e(fmt_rs($d['arrears'])) ?></td>
                    <td class="num"><a href="print.php?doc=demand&id=<?= e($st['id']) ?>" target="_blank" rel="noopener" class="link-sm">Slip</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </div>
    <?php endif;
}

function render_inquiries(array $user): void
{
    $pdo = db();
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $statusFilter = trim((string) ($_GET['status'] ?? ''));
    $search = trim((string) ($_GET['q'] ?? ''));

    $sql = 'SELECT * FROM inquiries WHERE 1=1';
    $params = [];
    if ($statusFilter !== '') {
        $sql .= ' AND status = ?';
        $params[] = $statusFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (name LIKE ? OR phone LIKE ? OR course LIKE ?)';
        $like = "%{$search}%";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= ' ORDER BY follow_up_date ASC, id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $editRow = null;
    if (!empty($_GET['edit']) && has_perm($user, 'inquiriesWrite')) {
        $es = $pdo->prepare('SELECT * FROM inquiries WHERE id = ?');
        $es->execute([(int) $_GET['edit']]);
        $editRow = $es->fetch() ?: null;
    }

    $statuses = ['New', 'Contacted', 'Follow-up', 'Trial Class', 'Converted', 'Lost'];
    $sources = ['Walk-in', 'WhatsApp', 'Phone', 'Facebook', 'Website', 'Referral'];
    ?>
    <div class="page-head">
      <div>
        <h1>Admissions & Inquiries</h1>
        <p class="muted">Track prospective students and convert leads in one click</p>
      </div>
    </div>

    <?php if (has_perm($user, 'inquiriesWrite')): ?>
      <details class="card collapsible" <?= $editRow ? 'open' : '' ?>>
        <summary><?= $editRow ? 'Edit Inquiry #' . e($editRow['id']) : '+ Add New Inquiry / Lead' ?></summary>
        <form method="post" class="form-grid" style="margin-top:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_inquiry">
          <input type="hidden" name="return_tab" value="inquiries">
          <input type="hidden" name="id" value="<?= e($editRow['id'] ?? 0) ?>">

          <label>Full Name *<input type="text" name="name" required value="<?= e($editRow['name'] ?? '') ?>"></label>
          <label>Phone *<input type="text" name="phone" required value="<?= e($editRow['phone'] ?? '') ?>"></label>
          <label>Email<input type="email" name="email" value="<?= e($editRow['email'] ?? '') ?>"></label>
          <label>Course Interest
            <select name="course">
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>" <?= ($editRow['course'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Source
            <select name="source">
              <?php foreach ($sources as $src): ?>
                <option value="<?= e($src) ?>" <?= ($editRow['source'] ?? 'Walk-in') === $src ? 'selected' : '' ?>><?= e($src) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Status
            <select name="status">
              <?php foreach ($statuses as $st): ?>
                <option value="<?= e($st) ?>" <?= ($editRow['status'] ?? 'New') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Follow-up Date<input type="date" name="follow_up_date" value="<?= e($editRow['follow_up_date'] ?? today_iso()) ?>"></label>
          <label class="span-2">Notes<input type="text" name="notes" value="<?= e($editRow['notes'] ?? '') ?>"></label>
          <div class="span-full row-end">
            <?php if ($editRow): ?><a href="index.php?tab=inquiries" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editRow ? 'Update Inquiry' : 'Save Inquiry' ?></button>
          </div>
        </form>
      </details>
    <?php endif; ?>

    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="inquiries">
        <input type="text" name="q" placeholder="Search name, phone, course..." value="<?= e($search) ?>">
        <select name="status">
          <option value="">All statuses</option>
          <?php foreach ($statuses as $st): ?>
            <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline">Filter</button>
      </form>

      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Name</th><th>Phone</th><th>Course</th><th>Source</th><th>Follow-up</th><th>Status</th><th>Notes</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="8" class="muted center">No inquiries found.</td></tr>
            <?php else: foreach ($rows as $r):
              $isDue = !in_array($r['status'], ['Converted', 'Lost'], true) && $r['follow_up_date'] <= today_iso();
            ?>
              <tr>
                <td><strong><?= e($r['name']) ?></strong></td>
                <td><?= e($r['phone']) ?></td>
                <td><?= e($r['course']) ?></td>
                <td class="muted"><?= e($r['source']) ?></td>
                <td class="<?= $isDue ? 'text-red' : '' ?>"><?= e($r['follow_up_date']) ?><?= $isDue ? ' (Due)' : '' ?></td>
                <td><span class="tag <?= $r['status'] === 'Converted' ? 'tag-green' : ($r['status'] === 'Lost' ? 'tag-slate' : 'tag-gold') ?>"><?= e($r['status']) ?></span></td>
                <td class="muted sm"><?= e($r['notes']) ?></td>
                <td class="num actions-cell">
                  <?php if (has_perm($user, 'inquiriesWrite')): ?>
                    <a href="index.php?tab=inquiries&edit=<?= e($r['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                    <?php if ($r['status'] !== 'Converted' && has_perm($user, 'studentsWrite')): ?>
                      <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="convert_inquiry">
                        <input type="hidden" name="return_tab" value="inquiries">
                        <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-gold">Enroll</button>
                      </form>
                    <?php endif; ?>
                    <form method="post" class="inline" data-confirm="Delete inquiry for <?= e($r['name']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_inquiry">
                      <input type="hidden" name="return_tab" value="inquiries">
                      <input type="hidden" name="id" value="<?= e($r['id']) ?>">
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

function render_students(array $user): void
{
    $pdo = db();
    $courses = $pdo->query('SELECT * FROM courses ORDER BY name')->fetchAll();
    $q = trim((string) ($_GET['q'] ?? ''));
    $courseFilter = trim((string) ($_GET['course'] ?? ''));
    $statusFilter = trim((string) ($_GET['status'] ?? ''));

    $sql = 'SELECT * FROM students WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $sql .= ' AND (name LIKE ? OR fname LIKE ? OR phone LIKE ? OR CAST(id AS CHAR) LIKE ?)';
        $like = "%{$q}%";
        array_push($params, $like, $like, $like, $like);
    }
    if ($courseFilter !== '') {
        $sql .= ' AND category = ?';
        $params[] = $courseFilter;
    }
    if ($statusFilter !== '') {
        $sql .= ' AND status = ?';
        $params[] = $statusFilter;
    }
    $sql .= ' ORDER BY id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $editStudent = null;
    if (!empty($_GET['edit']) && has_perm($user, 'studentsWrite')) {
        $es = $pdo->prepare('SELECT * FROM students WHERE id = ?');
        $es->execute([(int) $_GET['edit']]);
        $editStudent = $es->fetch() ?: null;
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Students Directory</h1>
        <p class="muted"><?= e(count($students)) ?> student record(s) matched</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=students" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <?php if (has_perm($user, 'studentsWrite')): ?>
      <details id="add-student" class="card collapsible" <?= $editStudent ? 'open' : '' ?>>
        <summary><?= $editStudent ? 'Edit Student #' . e($editStudent['id']) . ' — ' . e($editStudent['name']) : '+ Enroll New Student' ?></summary>
        <form method="post" class="form-grid" style="margin-top:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_student">
          <input type="hidden" name="return_tab" value="students">
          <input type="hidden" name="id" value="<?= e($editStudent['id'] ?? 0) ?>">

          <label>Student Name *<input type="text" name="name" required value="<?= e($editStudent['name'] ?? '') ?>"></label>
          <label>Father / Guardian<input type="text" name="fname" value="<?= e($editStudent['fname'] ?? '') ?>"></label>
          <label>Student Phone<input type="text" name="phone" value="<?= e($editStudent['phone'] ?? '') ?>"></label>
          <label>Guardian Phone<input type="text" name="guardian_phone" value="<?= e($editStudent['guardian_phone'] ?? '') ?>"></label>
          <label>CNIC / B-Form<input type="text" name="cnic" value="<?= e($editStudent['cnic'] ?? '') ?>"></label>
          <label>Gender
            <select name="gender">
              <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                <option value="<?= e($g) ?>" <?= ($editStudent['gender'] ?? 'Male') === $g ? 'selected' : '' ?>><?= e($g) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Course
            <select name="category">
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c['name']) ?>" <?= ($editStudent['category'] ?? '') === $c['name'] ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e(fmt_rs($c['default_fee'])) ?>)</option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Duration<input type="text" name="duration" value="<?= e($editStudent['duration'] ?? '3 Months') ?>"></label>
          <label>Batch
            <select name="batch">
              <?php foreach (['Morning', 'Afternoon', 'Evening', 'Weekend'] as $b): ?>
                <option value="<?= e($b) ?>" <?= ($editStudent['batch'] ?? 'Morning') === $b ? 'selected' : '' ?>><?= e($b) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Total Fee (Rs.)<input type="number" step="1" min="0" name="total_fee" value="<?= e($editStudent['total_fee'] ?? 15000) ?>"></label>
          <label>Discount (Rs.)<input type="number" step="1" min="0" name="discount" value="<?= e($editStudent['discount'] ?? 0) ?>"></label>
          <label>Paid Amount (Rs.)<input type="number" step="1" min="0" name="paid" value="<?= e($editStudent['paid'] ?? 0) ?>"></label>
          <label>Enroll Date<input type="date" name="enroll_date" value="<?= e($editStudent['enroll_date'] ?? today_iso()) ?>"></label>
          <label>Status
            <select name="status">
              <?php foreach (['Active', 'Completed', 'Suspended', 'Dropped'] as $sVal): ?>
                <option value="<?= e($sVal) ?>" <?= ($editStudent['status'] ?? 'Active') === $sVal ? 'selected' : '' ?>><?= e($sVal) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php if (!$editStudent): ?>
            <label>Portal Password (optional)<input type="text" name="portal_password" placeholder="Auto-generated if empty"></label>
          <?php endif; ?>
          <label class="span-2">Address<input type="text" name="address" value="<?= e($editStudent['address'] ?? '') ?>"></label>
          <label class="span-full">Notes<input type="text" name="notes" value="<?= e($editStudent['notes'] ?? '') ?>"></label>

          <div class="span-full row-end">
            <?php if ($editStudent): ?><a href="index.php?tab=students" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editStudent ? 'Update Student' : 'Enroll Student' ?></button>
          </div>
        </form>
      </details>
    <?php endif; ?>

    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="students">
        <input type="text" name="q" placeholder="Search name, ID, guardian, phone..." value="<?= e($q) ?>">
        <select name="course">
          <option value="">All courses</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?= e($c['name']) ?>" <?= $courseFilter === $c['name'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="status">
          <option value="">All statuses</option>
          <?php foreach (['Active', 'Completed', 'Suspended', 'Dropped'] as $sv): ?>
            <option value="<?= e($sv) ?>" <?= $statusFilter === $sv ? 'selected' : '' ?>><?= e($sv) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline">Filter</button>
      </form>

      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>ID</th><th>Student</th><th>Course / Batch</th><th>Phone</th><th class="num">Net Fee</th><th class="num">Paid</th><th class="num">Arrears</th><th>Status</th><th class="num">Documents / Actions</th></tr></thead>
          <tbody>
            <?php if (!$students): ?>
              <tr><td colspan="9" class="muted center">No students found.</td></tr>
            <?php else: foreach ($students as $s):
              $net = student_net_fee($s);
              $arr = student_arrears($s);
            ?>
              <tr>
                <td class="mono">#<?= e($s['id']) ?></td>
                <td>
                  <strong><?= e($s['name']) ?></strong>
                  <div class="muted xs"><?= e($s['fname']) ?> · Login: <span class="mono">std_<?= e($s['id']) ?></span></div>
                </td>
                <td>
                  <?= e($s['category']) ?>
                  <div class="muted xs"><?= e($s['batch']) ?> · <?= e($s['duration']) ?></div>
                </td>
                <td><?= e($s['phone']) ?></td>
                <td class="num"><?= e(fmt_rs($net)) ?></td>
                <td class="num text-green"><?= e(fmt_rs($s['paid'])) ?></td>
                <td class="num <?= $arr > 0 ? 'text-red' : 'muted' ?>"><?= e(fmt_rs($arr)) ?></td>
                <td><span class="tag <?= $s['status'] === 'Active' ? 'tag-green' : ($s['status'] === 'Completed' ? 'tag-navy' : 'tag-slate') ?>"><?= e($s['status']) ?></span></td>
                <td class="num actions-cell">
                  <a href="print.php?doc=idcard&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline" title="ID Card">ID</a>
                  <a href="print.php?doc=transcript&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline" title="Transcript">Marks</a>
                  <a href="print.php?doc=certificate&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-gold" title="Certificate">Cert</a>
                  <?php if (has_perm($user, 'studentsWrite')): ?>
                    <a href="index.php?tab=students&edit=<?= e($s['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                  <?php endif; ?>
                  <?php if (has_perm($user, 'studentsDelete')): ?>
                    <form method="post" class="inline" data-confirm="Delete student <?= e($s['name']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_student">
                      <input type="hidden" name="return_tab" value="students">
                      <input type="hidden" name="id" value="<?= e($s['id']) ?>">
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

function render_attendance(array $user): void
{
    $pdo = db();
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : today_iso();
    $courseFilter = trim((string) ($_GET['course'] ?? ''));
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);

    $sql = "SELECT * FROM students WHERE status = 'Active'";
    $params = [];
    if ($courseFilter !== '') {
        $sql .= ' AND category = ?';
        $params[] = $courseFilter;
    }
    $sql .= ' ORDER BY category, name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $attStmt = $pdo->prepare('SELECT * FROM attendance WHERE att_date = ?');
    $attStmt->execute([$date]);
    $existing = [];
    foreach ($attStmt->fetchAll() as $a) {
        $existing[(int) $a['student_id']] = $a;
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Daily Attendance</h1>
        <p class="muted">Mark daily attendance register for <?= e($date) ?></p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=attendance" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="attendance">
        <input type="date" name="date" value="<?= e($date) ?>">
        <select name="course">
          <option value="">All active courses</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?= e($c) ?>" <?= $courseFilter === $c ? 'selected' : '' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline">Load Register</button>
      </form>

      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_attendance">
        <input type="hidden" name="return_tab" value="attendance">
        <input type="hidden" name="att_date" value="<?= e($date) ?>">

        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>ID</th><th>Student</th><th>Course</th><th>Status</th><th>Remark</th></tr></thead>
            <tbody>
              <?php if (!$students): ?>
                <tr><td colspan="5" class="muted center">No active students for this filter.</td></tr>
              <?php else: foreach ($students as $s):
                $sid = (int) $s['id'];
                $rec = $existing[$sid] ?? null;
                $cur = $rec ? $rec['status'] : 'Present';
              ?>
                <tr>
                  <td class="mono">#<?= e($sid) ?></td>
                  <td><strong><?= e($s['name']) ?></strong></td>
                  <td class="muted">
                    <?= e($s['category']) ?>
                    <input type="hidden" name="course[<?= e($sid) ?>]" value="<?= e($s['category']) ?>">
                  </td>
                  <td>
                    <div class="radio-row">
                      <?php foreach (['Present', 'Absent', 'Late', 'Leave'] as $stOpt): ?>
                        <label class="radio-opt">
                          <input type="radio" name="status[<?= e($sid) ?>]" value="<?= e($stOpt) ?>" <?= $cur === $stOpt ? 'checked' : '' ?> <?= has_perm($user, 'attendanceWrite') ? '' : 'disabled' ?>>
                          <span><?= e($stOpt) ?></span>
                        </label>
                      <?php endforeach; ?>
                    </div>
                  </td>
                  <td><input type="text" name="note[<?= e($sid) ?>]" value="<?= e($rec['note'] ?? '') ?>" placeholder="Optional note" <?= has_perm($user, 'attendanceWrite') ? '' : 'disabled' ?>></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>

        <?php if (has_perm($user, 'attendanceWrite') && $students): ?>
          <div class="row-end" style="margin-top:14px">
            <button type="submit" class="btn btn-primary">Save Attendance Register</button>
          </div>
        <?php endif; ?>
      </form>
    </div>
    <?php
}

function render_timetable(array $user): void
{
    $pdo = db();
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $slots = $pdo->query('SELECT * FROM timetable ORDER BY start_time ASC, course ASC')->fetchAll();
    $daysList = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    ?>
    <div class="page-head">
      <div>
        <h1>Class Timetable</h1>
        <p class="muted">Weekly schedule with automatic room and instructor conflict checks</p>
      </div>
    </div>

    <?php if (has_perm($user, 'timetableWrite')): ?>
      <details class="card collapsible">
        <summary>+ Add Class Slot</summary>
        <form method="post" class="form-grid" style="margin-top:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_timetable">
          <input type="hidden" name="return_tab" value="timetable">
          <label>Course
            <select name="course">
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>"><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Batch
            <select name="batch">
              <?php foreach (['Morning', 'Afternoon', 'Evening', 'Weekend'] as $b): ?>
                <option value="<?= e($b) ?>"><?= e($b) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Room / Lab *<input type="text" name="room" required placeholder="Lab 1"></label>
          <label>Instructor *<input type="text" name="instructor" required placeholder="Sir Kamran"></label>
          <label>Start Time<input type="time" name="start_time" required value="09:00"></label>
          <label>End Time<input type="time" name="end_time" required value="10:30"></label>
          <label class="span-2">Topic / Focus<input type="text" name="topic" placeholder="Spoken English Practice"></label>
          <div class="span-full">
            <span class="label-text">Days *</span>
            <div class="radio-row" style="margin-top:6px">
              <?php foreach ($daysList as $d): ?>
                <label class="radio-opt"><input type="checkbox" name="days[]" value="<?= e($d) ?>"><span><?= e($d) ?></span></label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Save Slot</button></div>
        </form>
      </details>
    <?php endif; ?>

    <div class="card">
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Time</th><th>Course</th><th>Batch</th><th>Days</th><th>Room</th><th>Instructor</th><th>Topic</th><th class="num"></th></tr></thead>
          <tbody>
            <?php if (!$slots): ?>
              <tr><td colspan="8" class="muted center">No timetable slots configured.</td></tr>
            <?php else: foreach ($slots as $s):
              $days = json_decode((string) $s['days_json'], true) ?: [];
            ?>
              <tr>
                <td class="mono"><strong><?= e($s['start_time']) ?> – <?= e($s['end_time']) ?></strong></td>
                <td><?= e($s['course']) ?></td>
                <td><?= e($s['batch']) ?></td>
                <td><?= e(implode(', ', $days)) ?></td>
                <td><span class="tag tag-navy"><?= e($s['room']) ?></span></td>
                <td><?= e($s['instructor']) ?></td>
                <td class="muted"><?= e($s['topic']) ?></td>
                <td class="num">
                  <?php if (has_perm($user, 'timetableWrite')): ?>
                    <form method="post" class="inline" data-confirm="Remove this timetable slot?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_timetable">
                      <input type="hidden" name="return_tab" value="timetable">
                      <input type="hidden" name="id" value="<?= e($s['id']) ?>">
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

function render_notices(array $user): void
{
    $pdo = db();
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $notices = $pdo->query('SELECT * FROM notices ORDER BY pinned DESC, notice_date DESC, id DESC')->fetchAll();
    ?>
    <div class="page-head">
      <div>
        <h1>Notice Board</h1>
        <p class="muted">Publish announcements for students, teachers, or specific courses</p>
      </div>
    </div>

    <?php if (has_perm($user, 'noticesWrite')): ?>
      <details class="card collapsible">
        <summary>+ Publish New Notice</summary>
        <form method="post" class="form-grid" style="margin-top:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_notice">
          <input type="hidden" name="return_tab" value="notices">
          <label class="span-2">Title *<input type="text" name="title" required></label>
          <label>Audience
            <select name="audience">
              <?php foreach (['Everyone', 'Students', 'Teachers', 'Course'] as $a): ?>
                <option value="<?= e($a) ?>"><?= e($a) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Target Course (if Course)
            <select name="target_course">
              <option value="">All courses</option>
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>"><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Priority
            <select name="priority">
              <option value="Normal">Normal</option>
              <option value="Important">Important</option>
              <option value="Urgent">Urgent</option>
            </select>
          </label>
          <label class="radio-opt" style="align-self:end;padding-bottom:8px">
            <input type="checkbox" name="pinned" value="1"><span>Pin to top</span>
          </label>
          <label class="span-full">Announcement Body *<textarea name="body" rows="3" required></textarea></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Publish Notice</button></div>
        </form>
      </details>
    <?php endif; ?>

    <div class="stack">
      <?php if (!$notices): ?>
        <div class="card muted center">No notices published yet.</div>
      <?php else: foreach ($notices as $n): ?>
        <div class="card">
          <div class="row-between">
            <div>
              <h3 style="margin:0"><?= $n['pinned'] ? '★ ' : '' ?><?= e($n['title']) ?></h3>
              <div class="meta-line"><?= e($n['audience']) ?><?= $n['target_course'] ? ' · ' . e($n['target_course']) : '' ?> · <?= e($n['notice_date']) ?> · by <?= e($n['author']) ?></div>
            </div>
            <div class="actions-cell">
              <span class="tag <?= $n['priority'] === 'Urgent' ? 'tag-red' : ($n['priority'] === 'Important' ? 'tag-gold' : 'tag-slate') ?>"><?= e($n['priority']) ?></span>
              <a href="print.php?doc=notice&id=<?= e($n['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Print</a>
              <?php if (has_perm($user, 'noticesWrite')): ?>
                <form method="post" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_pin_notice">
                  <input type="hidden" name="return_tab" value="notices">
                  <input type="hidden" name="id" value="<?= e($n['id']) ?>">
                  <button type="submit" class="btn btn-xs btn-outline"><?= $n['pinned'] ? 'Unpin' : 'Pin' ?></button>
                </form>
                <form method="post" class="inline" data-confirm="Delete this notice?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_notice">
                  <input type="hidden" name="return_tab" value="notices">
                  <input type="hidden" name="id" value="<?= e($n['id']) ?>">
                  <button type="submit" class="btn btn-xs btn-danger">Del</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
          <p style="margin-top:10px;white-space:pre-line"><?= e($n['body']) ?></p>
        </div>
      <?php endforeach; endif; ?>
    </div>
    <?php
}
