<?php
declare(strict_types=1);

function render_dashboard(array $user): void
{
    $pdo = db();
    $today = today_iso();
    $month = current_month();
    $activeBranchId = active_branch_id($user);
    $bs = branch_scope_sql($user);
    $bsS = branch_scope_sql($user, 's');

    $stStmt = $pdo->prepare('SELECT * FROM students WHERE 1=1' . $bs['sql'] . ' ORDER BY id DESC');
    $stStmt->execute($bs['params']);
    $students = $stStmt->fetchAll();
    $activeCount = 0;
    $totalArrears = 0.0;
    $defaulters = [];
    $courseCounts = [];
    foreach ($students as $s) {
        if ($s['status'] === 'Active') {
            $activeCount++;
        }
        $cat = (string) $s['category'];
        $courseCounts[$cat] = ($courseCounts[$cat] ?? 0) + 1;
        $arr = student_arrears($s);
        if ($arr > 0) {
            $totalArrears += $arr;
            $defaulters[] = ['student' => $s, 'arrears' => $arr];
        }
    }
    arsort($courseCounts);
    usort($defaulters, static fn($a, $b) => $b['arrears'] <=> $a['arrears']);

    $monthIncome = 0.0;
    $monthExpense = 0.0;
    $chartMonths = [];
    if (has_perm($user, 'viewRevenue')) {
        $txStmt = $pdo->prepare('SELECT tx_type, SUM(amount) AS total FROM transactions WHERE tx_date LIKE ?' . $bs['sql'] . ' GROUP BY tx_type');
        $txStmt->execute(array_merge([$month . '%'], $bs['params']));
        foreach ($txStmt->fetchAll() as $row) {
            if ($row['tx_type'] === 'income') $monthIncome = (float) $row['total'];
            else $monthExpense = (float) $row['total'];
        }
        // Build 6-month pure-CSS bar chart series
        for ($i = 5; $i >= 0; $i--) {
            $m = date('Y-m', strtotime("-{$i} months"));
            $label = date('M', strtotime($m . '-01'));
            $ms = $pdo->prepare('SELECT tx_type, SUM(amount) AS total FROM transactions WHERE tx_date LIKE ?' . $bs['sql'] . ' GROUP BY tx_type');
            $ms->execute(array_merge([$m . '%'], $bs['params']));
            $inc = 0.0; $exp = 0.0;
            foreach ($ms->fetchAll() as $mr) {
                if ($mr['tx_type'] === 'income') $inc = (float) $mr['total'];
                else $exp = (float) $mr['total'];
            }
            $chartMonths[] = ['label' => $label, 'income' => $inc, 'expense' => $exp];
        }
    }

    $dueLeadsStmt = $pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE status NOT IN ('Converted', 'Lost') AND follow_up_date <= ?" . $bs['sql']);
    $dueLeadsStmt->execute(array_merge([$today], $bs['params']));
    $dueLeads = (int) $dueLeadsStmt->fetchColumn();

    $overdueInstStmt = $pdo->prepare("SELECT COUNT(*) FROM installments i JOIN students s ON s.id = i.student_id WHERE i.status = 'Pending' AND i.due_date < ?" . $bsS['sql']);
    $overdueInstStmt->execute(array_merge([$today], $bsS['params']));
    $overdueInst = (int) $overdueInstStmt->fetchColumn();

    $pendingSubs = (int) $pdo->query("SELECT COUNT(*) FROM submissions WHERE status = 'Submitted'")->fetchColumn();

    $attStmt = $pdo->prepare('SELECT a.status, COUNT(*) AS cnt FROM attendance a JOIN students s ON s.id = a.student_id WHERE a.att_date = ?' . $bsS['sql'] . ' GROUP BY a.status');
    $attStmt->execute(array_merge([$today], $bsS['params']));
    $attPresent = 0; $attTotal = 0;
    foreach ($attStmt->fetchAll() as $r) {
        $attTotal += (int) $r['cnt'];
        if (in_array($r['status'], ['Present', 'Late'], true)) $attPresent += (int) $r['cnt'];
    }
    $attPct = $attTotal > 0 ? round(($attPresent / $attTotal) * 100) : 0;

    $leadStmt = $pdo->prepare("
        SELECT s.id, s.name, s.category,
               SUM(r.score + r.speech_marks) AS got_marks,
               SUM(r.total + r.total_speech_max) AS max_marks
        FROM test_results r
        JOIN students s ON s.id = r.student_id
        WHERE 1=1 {$bsS['sql']}
        GROUP BY s.id, s.name, s.category
        HAVING SUM(r.total + r.total_speech_max) > 0
        ORDER BY (SUM(r.score + r.speech_marks) / SUM(r.total + r.total_speech_max)) DESC
        LIMIT 5
    ");
    $leadStmt->execute($bsS['params']);
    $leaders = $leadStmt->fetchAll();

    $notices = $pdo->query('SELECT * FROM notices ORDER BY pinned DESC, notice_date DESC, id DESC LIMIT 4')->fetchAll();
    $receipts = [];
    if (has_perm($user, 'feesRead')) {
        $recStmt = $pdo->prepare('SELECT * FROM fee_payments WHERE 1=1' . $bs['sql'] . ' ORDER BY id DESC LIMIT 6');
        $recStmt->execute($bs['params']);
        $receipts = $recStmt->fetchAll();
    }

    $upcomingStmt = $pdo->prepare('SELECT * FROM calendar_events WHERE event_date >= ? ORDER BY event_date ASC, id DESC LIMIT 5');
    $upcomingStmt->execute([$today]);
    $upcomingEvents = $upcomingStmt->fetchAll();

    // Compute At-Risk Students (<75% attendance, overdue installment, or <50% avg score)
    $attTotals = [];
    foreach ($pdo->query('SELECT student_id, status, COUNT(*) AS cnt FROM attendance GROUP BY student_id, status')->fetchAll() as $ar) {
        $sid = (int) $ar['student_id'];
        if (!isset($attTotals[$sid])) $attTotals[$sid] = ['total' => 0, 'present' => 0];
        $attTotals[$sid]['total'] += (int) $ar['cnt'];
        if (in_array($ar['status'], ['Present', 'Late'], true)) $attTotals[$sid]['present'] += (int) $ar['cnt'];
    }
    $overdueByStudent = [];
    $ovStmt = $pdo->prepare("SELECT student_id, COUNT(*) AS cnt FROM installments WHERE status = 'Pending' AND due_date < ? GROUP BY student_id");
    $ovStmt->execute([$today]);
    foreach ($ovStmt->fetchAll() as $or) {
        $overdueByStudent[(int) $or['student_id']] = (int) $or['cnt'];
    }
    $scoreByStudent = [];
    foreach ($pdo->query('SELECT student_id, SUM(score + speech_marks) AS got_m, SUM(total + total_speech_max) AS max_m FROM test_results GROUP BY student_id HAVING SUM(total + total_speech_max) > 0')->fetchAll() as $sr) {
        $scoreByStudent[(int) $sr['student_id']] = round(((float) $sr['got_m'] / (float) $sr['max_m']) * 100, 1);
    }
    $atRisk = [];
    foreach ($students as $s) {
        if ($s['status'] !== 'Active') continue;
        $sid = (int) $s['id'];
        $reasons = [];
        $am = $attTotals[$sid] ?? ['total' => 0, 'present' => 0];
        if ($am['total'] >= 3) {
            $ap = round(($am['present'] / $am['total']) * 100);
            if ($ap < 75) $reasons[] = "Low Att. ({$ap}%)";
        }
        if (!empty($overdueByStudent[$sid])) {
            $reasons[] = $overdueByStudent[$sid] . ' overdue inst.';
        }
        if (isset($scoreByStudent[$sid]) && $scoreByStudent[$sid] < 50) {
            $reasons[] = "Avg {$scoreByStudent[$sid]}%";
        }
        if ($reasons) {
            $atRisk[] = ['student' => $s, 'reasons' => $reasons];
        }
    }
    $atRisk = array_slice($atRisk, 0, 8);
    ?>
    <div class="page-head">
      <div>
        <h1>Dashboard</h1>
        <p class="muted">
          <span class="tag tag-gold" style="margin-right:6px"><?= e(branch_name($activeBranchId)) ?></span>
          Campus overview for <?= e(date('l, d F Y')) ?>
        </p>
      </div>
      <div class="head-actions">
        <?php if (($user['role'] ?? '') === 'super_admin'): ?>
          <a href="index.php?tab=branches" class="btn btn-outline">Branches</a>
        <?php endif; ?>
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
          <div class="kpi-value <?= ($monthIncome - $monthExpense) >= 0 ? 'text-navy' : 'text-red' ?>"><?= e(fmt_rs($monthIncome - $monthExpense)) ?></div>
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

    <?php if ($dueLeads > 0 || $overdueInst > 0 || $pendingSubs > 0): ?>
      <div class="alert-strip">
        <strong>Action Alerts:</strong>
        <?php if ($dueLeads > 0 && has_perm($user, 'inquiriesRead')): ?>
          <a href="index.php?tab=inquiries" class="alert-chip"><?= e($dueLeads) ?> inquiry follow-up(s) due</a>
        <?php endif; ?>
        <?php if ($overdueInst > 0 && has_perm($user, 'feesRead')): ?>
          <a href="index.php?tab=fees&sub=installments" class="alert-chip alert-red"><?= e($overdueInst) ?> overdue installment(s)</a>
        <?php endif; ?>
        <?php if ($pendingSubs > 0 && has_perm($user, 'assignmentsRead')): ?>
          <a href="index.php?tab=assignments" class="alert-chip"><?= e($pendingSubs) ?> submission(s) to grade</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="grid-2">
      <?php if (has_perm($user, 'viewRevenue') && $chartMonths):
        $maxVal = 1.0;
        foreach ($chartMonths as $cm) {
            $maxVal = max($maxVal, $cm['income'], $cm['expense']);
        }
      ?>
        <div class="card">
          <div class="card-head">
            <h2>6-Month Cashflow</h2>
            <span class="xs muted"><span style="color:#047857">■</span> Income &nbsp; <span style="color:#b91c1c">■</span> Expense</span>
          </div>
          <div class="bar-chart">
            <?php foreach ($chartMonths as $cm):
              $ih = round(($cm['income'] / $maxVal) * 100);
              $eh = round(($cm['expense'] / $maxVal) * 100);
            ?>
              <div class="bar-col">
                <div class="bar-pair">
                  <div class="bar-fill bar-inc" style="height:<?= e(max(2, $ih)) ?>%" title="Income: <?= e(fmt_rs($cm['income'])) ?>"></div>
                  <div class="bar-fill bar-exp" style="height:<?= e(max(2, $eh)) ?>%" title="Expense: <?= e(fmt_rs($cm['expense'])) ?>"></div>
                </div>
                <span class="xs muted"><?= e($cm['label']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="card">
        <div class="card-head">
          <h2>Enrollment by Course</h2>
          <a href="index.php?tab=reports" class="link-sm">Reports</a>
        </div>
        <?php if (!$courseCounts): ?>
          <p class="muted">No students enrolled yet.</p>
        <?php else:
          $maxC = max(1, max($courseCounts));
        ?>
          <div class="stack-sm">
            <?php foreach ($courseCounts as $cName => $cCnt): ?>
              <div>
                <div class="row-between xs" style="margin-bottom:3px">
                  <strong><?= e($cName) ?></strong>
                  <span class="muted"><?= e($cCnt) ?> student(s)</span>
                </div>
                <div class="prog-track"><div class="prog-fill" style="width:<?= e(round(($cCnt / $maxC) * 100)) ?>%"></div></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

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

    <div class="grid-2">
      <div class="card">
        <div class="card-head">
          <h2>At-Risk Students Alert</h2>
          <a href="index.php?tab=attendance&sub=monthly" class="link-sm">Attendance</a>
        </div>
        <?php if (!$atRisk): ?>
          <p class="muted">No active students are currently flagged at risk.</p>
        <?php else: ?>
          <div class="stack-sm">
            <?php foreach ($atRisk as $item):
              $rs = $item['student'];
              $rStr = implode(' · ', $item['reasons']);
              $waRisk = wa_link((string) ($rs['guardian_phone'] ?: $rs['phone']), "Assalam-o-Alaikum, this is an academic update from The Charagh Academy regarding {$rs['name']} ({$rs['category']}): {$rStr}. Please contact administration.");
            ?>
              <div class="list-item row-between">
                <div>
                  <strong><?= e($rs['name']) ?></strong> <span class="muted xs">· <?= e($rs['category']) ?></span>
                  <div class="xs text-red" style="margin-top:2px"><?= e($rStr) ?></div>
                </div>
                <?php if ($waRisk !== ''): ?>
                  <a href="<?= e($waRisk) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">WA Parent</a>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <div class="card-head">
          <h2>Upcoming Calendar Events</h2>
          <?php if (has_perm($user, 'noticesRead')): ?>
            <a href="index.php?tab=calendar" class="link-sm">Full Calendar</a>
          <?php endif; ?>
        </div>
        <?php if (!$upcomingEvents): ?>
          <p class="muted">No upcoming events scheduled.</p>
        <?php else: ?>
          <div class="stack-sm">
            <?php foreach ($upcomingEvents as $ev): ?>
              <div class="list-item row-between">
                <div>
                  <strong><?= e($ev['title']) ?></strong>
                  <div class="meta-line"><?= e($ev['event_date']) ?> · <?= e($ev['course'] ?: 'All courses') ?></div>
                </div>
                <span class="tag <?= $ev['event_type'] === 'Exam' ? 'tag-red' : ($ev['event_type'] === 'Holiday' ? 'tag-gold' : 'tag-navy') ?>"><?= e($ev['event_type']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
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

    $bScope = branch_scope_sql($user);
    $sql = "SELECT * FROM inquiries WHERE 1=1{$bScope['sql']}";
    $params = $bScope['params'];
    if ($statusFilter !== '') {
        $sql .= ' AND status = ?';
        $params[] = $statusFilter;
    }
    if ($search !== '') {
        $sql .= ' AND (name LIKE ? OR phone LIKE ? OR course LIKE ?)';
        $like = "%{$search}%";
        array_push($params, $like, $like, $like);
    }
    $sql .= ' ORDER BY follow_up_date ASC, id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $editRow = null;
    if (!empty($_GET['edit']) && has_perm($user, 'inquiriesWrite')) {
        $es = $pdo->prepare("SELECT * FROM inquiries WHERE id = ?{$bScope['sql']}");
        $es->execute(array_merge([(int) $_GET['edit']], $bScope['params']));
        $editRow = $es->fetch() ?: null;
    }

    $statuses = ['New', 'Contacted', 'Follow-up', 'Trial Class', 'Converted', 'Lost'];
    $sources = ['Walk-in', 'WhatsApp', 'Phone', 'Facebook', 'Website', 'Referral'];
    ?>
    <div class="page-head">
      <div>
        <h1>Admissions & Inquiries</h1>
        <p class="muted">Track prospective students, follow up via WhatsApp, and convert leads in one click</p>
      </div>
      <div class="head-actions">
        <a href="apply.php" target="_blank" rel="noopener" class="btn btn-gold">Open Online Form</a>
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
              $wa = wa_link((string) $r['phone'], "Assalam-o-Alaikum {$r['name']}, thank you for inquiring about {$r['course']} at The Charagh Academy.");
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
                  <?php if ($wa !== ''): ?>
                    <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">WA</a>
                  <?php endif; ?>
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

    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $sql = "SELECT * FROM students WHERE 1=1{$bScope['sql']}";
    $params = $bScope['params'];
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

    // Attendance percentages per student (branch-scoped)
    $attMap = [];
    $attQ = $pdo->prepare("SELECT a.student_id, a.status, COUNT(*) AS cnt FROM attendance a JOIN students s ON s.id = a.student_id WHERE 1=1{$bsScope['sql']} GROUP BY a.student_id, a.status");
    $attQ->execute($bsScope['params']);
    foreach ($attQ->fetchAll() as $ar) {
        $sid = (int) $ar['student_id'];
        if (!isset($attMap[$sid])) $attMap[$sid] = ['total' => 0, 'present' => 0];
        $attMap[$sid]['total'] += (int) $ar['cnt'];
        if (in_array($ar['status'], ['Present', 'Late'], true)) $attMap[$sid]['present'] += (int) $ar['cnt'];
    }

    $editStudent = null;
    $editStudentLogin = null;
    if (!empty($_GET['edit']) && has_perm($user, 'studentsWrite')) {
        $es = $pdo->prepare("SELECT * FROM students WHERE id = ?{$bScope['sql']}");
        $es->execute(array_merge([(int) $_GET['edit']], $bScope['params']));
        $editStudent = $es->fetch() ?: null;
        if ($editStudent) {
            $ls = $pdo->prepare("SELECT username FROM users WHERE student_id = ? AND role = 'student' LIMIT 1");
            $ls->execute([(int) $editStudent['id']]);
            $editStudentLogin = $ls->fetchColumn() ?: null;
        }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Students Directory</h1>
        <p class="muted"><?= e(count($students)) ?> student record(s) matched</p>
      </div>
      <div class="head-actions">
        <a href="print.php?doc=batch_idcards&course=<?= e(rawurlencode($courseFilter)) ?>" target="_blank" rel="noopener" class="btn btn-outline">Print Batch IDs</a>
        <a href="index.php?export=csv&type=students_template" class="btn btn-outline">CSV Template</a>
        <a href="index.php?export=csv&type=students" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <?php if (has_perm($user, 'studentsWrite')): ?>
      <details class="card collapsible">
        <summary>⇄ Batch Graduate / Promote Course Students</summary>
        <form method="post" class="form-grid" style="margin-top:12px" data-confirm="Update status/batch for all active students in the selected course?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="bulk_promote_students">
          <label>Source Course *
            <select name="from_course" required>
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c['name']) ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>New Status
            <select name="new_status">
              <option value="Completed">Completed (Graduate)</option>
              <option value="Active">Active (Batch Transfer)</option>
              <option value="Suspended">Suspended</option>
            </select>
          </label>
          <label>New Batch (optional)
            <select name="new_batch">
              <option value="">Keep current batch</option>
              <?php foreach (['Morning', 'Afternoon', 'Evening', 'Weekend'] as $b): ?>
                <option value="<?= e($b) ?>"><?= e($b) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <div class="span-full row-end"><button type="submit" class="btn btn-gold">Apply Batch Update</button></div>
        </form>
      </details>

      <details class="card collapsible">
        <summary>↑ Bulk Import Students via CSV</summary>
        <form method="post" enctype="multipart/form-data" class="filter-bar" style="margin:12px 0 0">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="import_students_csv">
          <input type="hidden" name="return_tab" value="students">
          <input type="file" name="csv_file" accept=".csv,text/csv" required style="max-width:300px">
          <button type="submit" class="btn btn-gold">Import CSV</button>
          <a href="index.php?export=csv&type=students_template" class="link-sm" style="align-self:center">Download sample template</a>
        </form>
        <p class="muted xs" style="margin:8px 0 0">Max 2 MB CSV. Automatically creates portal logins (default username = first name, default password = last name) assigned to the active branch.</p>
      </details>

      <details id="add-student" class="card collapsible" <?= $editStudent ? 'open' : '' ?>>
        <summary><?= $editStudent ? 'Edit Student #' . e($editStudent['id']) . ' — ' . e($editStudent['name']) : '+ Enroll New Student' ?></summary>
        <form method="post" enctype="multipart/form-data" class="form-grid" style="margin-top:14px">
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
            <label>Portal Username (optional)<input type="text" name="portal_username" autocomplete="off" placeholder="Default: first name (lowercase)"></label>
            <label>Portal Password (optional)<input type="text" name="portal_password" autocomplete="new-password" placeholder="Default: last name (lowercase)"></label>
          <?php endif; ?>
          <label class="span-2">Address<input type="text" name="address" value="<?= e($editStudent['address'] ?? '') ?>"></label>
          <label>Student Photo (JPG/PNG/WEBP, max 2 MB)
            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
            <?php if ($editStudent && ($curPhoto = safe_photo_path($editStudent['photo'] ?? '')) !== ''): ?>
              <span class="xs muted" style="display:flex;align-items:center;gap:6px;margin-top:4px">
                <img src="<?= e($curPhoto) ?>" alt="Current Photo" class="avatar-xs"> Current photo saved
              </span>
            <?php endif; ?>
          </label>
          <label class="span-full">Notes<input type="text" name="notes" value="<?= e($editStudent['notes'] ?? '') ?>"></label>

          <div class="span-full row-end">
            <?php if ($editStudent): ?><a href="index.php?tab=students" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editStudent ? 'Update Student' : 'Enroll Student' ?></button>
          </div>
        </form>
        <?php if ($editStudent): ?>
          <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border)">
            <form method="post" class="inline-adjust">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reset_student_password">
              <input type="hidden" name="return_tab" value="students">
              <input type="hidden" name="student_id" value="<?= e($editStudent['id']) ?>">
              <strong class="xs">Reset Portal Password (@<?= e($editStudentLogin ?: ('std_' . $editStudent['id'])) ?>):</strong>
              <input type="text" name="new_password" placeholder="Leave blank for random password" style="width:230px">
              <button type="submit" class="btn btn-xs btn-gold">Reset Password</button>
            </form>
          </div>
        <?php endif; ?>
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
          <thead><tr><th>ID</th><th>Student</th><th>Course / Batch</th><th class="num">Att.</th><th class="num">Net Fee</th><th class="num">Paid</th><th class="num">Arrears</th><th>Status</th><th class="num">Documents / Actions</th></tr></thead>
          <tbody>
            <?php if (!$students): ?>
              <tr><td colspan="9" class="muted center">No students found.</td></tr>
            <?php else: foreach ($students as $s):
              $net = student_net_fee($s);
              $arr = student_arrears($s);
              $am = $attMap[(int) $s['id']] ?? ['total' => 0, 'present' => 0];
              $apct = $am['total'] > 0 ? round(($am['present'] / $am['total']) * 100) . '%' : '—';
            ?>
              <tr>
                <td class="mono">#<?= e($s['id']) ?></td>
                <td>
                  <div style="display:flex;align-items:center;gap:9px">
                    <?php $sPhoto = safe_photo_path($s['photo'] ?? ''); if ($sPhoto !== ''): ?>
                      <img src="<?= e($sPhoto) ?>" alt="" class="avatar-sm">
                    <?php endif; ?>
                    <div>
                      <a href="index.php?tab=student_view&id=<?= e($s['id']) ?>" class="link-sm"><strong><?= e($s['name']) ?></strong></a>
                      <div class="muted xs"><?= e($s['fname']) ?> · Login: <span class="mono">std_<?= e($s['id']) ?></span></div>
                    </div>
                  </div>
                </td>
                <td>
                  <?= e($s['category']) ?>
                  <div class="muted xs"><?= e($s['batch']) ?> · <?= e($s['duration']) ?></div>
                </td>
                <td class="num muted"><?= e($apct) ?></td>
                <td class="num"><?= e(fmt_rs($net)) ?></td>
                <td class="num text-green"><?= e(fmt_rs($s['paid'])) ?></td>
                <td class="num <?= $arr > 0 ? 'text-red' : 'muted' ?>"><?= e(fmt_rs($arr)) ?></td>
                <td><span class="tag <?= $s['status'] === 'Active' ? 'tag-green' : ($s['status'] === 'Completed' ? 'tag-navy' : 'tag-slate') ?>"><?= e($s['status']) ?></span></td>
                <td class="num actions-cell">
                  <a href="index.php?tab=student_view&id=<?= e($s['id']) ?>" class="btn btn-xs btn-primary">360°</a>
                  <a href="print.php?doc=idcard&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">ID</a>
                  <a href="print.php?doc=admit&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Admit</a>
                  <a href="print.php?doc=statement&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Stmt</a>
                  <a href="print.php?doc=transcript&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Marks</a>
                  <a href="print.php?doc=certificate&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-gold">Cert</a>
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
    $sub = (string) ($_GET['sub'] ?? 'daily');
    $pendingLeaves = (int) $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'Pending'")->fetchColumn();
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : today_iso();
    $courseFilter = trim((string) ($_GET['course'] ?? ''));
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    ?>
    <div class="page-head">
      <div>
        <h1>Attendance & Leaves</h1>
        <p class="muted">Daily register, monthly summaries, blank printable sheets, and student leave approvals</p>
      </div>
      <div class="head-actions">
        <a href="print.php?doc=sheet&month=<?= e(rawurlencode(current_month())) ?>&course=<?= e(rawurlencode($courseFilter)) ?>" target="_blank" rel="noopener" class="btn btn-outline">Print Blank Sheet</a>
        <a href="index.php?export=csv&type=attendance" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=attendance&sub=daily" class="<?= $sub === 'daily' ? 'active' : '' ?>">Daily Register</a>
      <a href="index.php?tab=attendance&sub=monthly" class="<?= $sub === 'monthly' ? 'active' : '' ?>">Monthly Summary</a>
      <a href="index.php?tab=attendance&sub=leaves" class="<?= $sub === 'leaves' ? 'active' : '' ?>">Leave Requests<?= $pendingLeaves > 0 ? ' (' . e($pendingLeaves) . ')' : '' ?></a>
    </div>

    <?php
    if ($sub === 'monthly') {
        render_attendance_monthly($user);
        return;
    }
    if ($sub === 'leaves') {
        render_leave_requests($user);
        return;
    }

    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $sql = "SELECT * FROM students WHERE status = 'Active'{$bScope['sql']}";
    $params = $bScope['params'];
    if ($courseFilter !== '') {
        $sql .= ' AND category = ?';
        $params[] = $courseFilter;
    }
    $sql .= ' ORDER BY category, name';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $attStmt = $pdo->prepare("SELECT a.* FROM attendance a JOIN students s ON s.id = a.student_id WHERE a.att_date = ?{$bsScope['sql']}");
    $attStmt->execute(array_merge([$date], $bsScope['params']));
    $existing = [];
    $counts = ['Present' => 0, 'Absent' => 0, 'Late' => 0, 'Leave' => 0];
    foreach ($attStmt->fetchAll() as $a) {
        $existing[(int) $a['student_id']] = $a;
        if (isset($counts[$a['status']])) $counts[$a['status']]++;
    }
    ?>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Present</div><div class="kpi-value text-green"><?= e($counts['Present']) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Absent</div><div class="kpi-value text-red"><?= e($counts['Absent']) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Late</div><div class="kpi-value text-amber"><?= e($counts['Late']) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Leave</div><div class="kpi-value muted"><?= e($counts['Leave']) ?></div></div>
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
    $editSlot = null;
    if (!empty($_GET['edit']) && has_perm($user, 'timetableWrite')) {
        $es = $pdo->prepare('SELECT * FROM timetable WHERE id = ?');
        $es->execute([(int) $_GET['edit']]);
        $editSlot = $es->fetch() ?: null;
    }
    $editDays = $editSlot ? (json_decode((string) $editSlot['days_json'], true) ?: []) : [];
    ?>
    <div class="page-head">
      <div>
        <h1>Class Timetable</h1>
        <p class="muted">Weekly schedule with automatic room and instructor conflict checks</p>
      </div>
    </div>

    <?php if (has_perm($user, 'timetableWrite')): ?>
      <details class="card collapsible" <?= $editSlot ? 'open' : '' ?>>
        <summary><?= $editSlot ? 'Edit Class Slot #' . e($editSlot['id']) : '+ Add Class Slot' ?></summary>
        <form method="post" class="form-grid" style="margin-top:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_timetable">
          <input type="hidden" name="return_tab" value="timetable">
          <input type="hidden" name="id" value="<?= e($editSlot['id'] ?? 0) ?>">
          <label>Course
            <select name="course">
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>" <?= ($editSlot['course'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Batch
            <select name="batch">
              <?php foreach (['Morning', 'Afternoon', 'Evening', 'Weekend'] as $b): ?>
                <option value="<?= e($b) ?>" <?= ($editSlot['batch'] ?? 'Morning') === $b ? 'selected' : '' ?>><?= e($b) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Room / Lab *<input type="text" name="room" required value="<?= e($editSlot['room'] ?? '') ?>" placeholder="Lab 1"></label>
          <label>Instructor *<input type="text" name="instructor" required value="<?= e($editSlot['instructor'] ?? '') ?>" placeholder="Sir Kamran"></label>
          <label>Start Time<input type="time" name="start_time" required value="<?= e($editSlot['start_time'] ?? '09:00') ?>"></label>
          <label>End Time<input type="time" name="end_time" required value="<?= e($editSlot['end_time'] ?? '10:30') ?>"></label>
          <label class="span-2">Topic / Focus<input type="text" name="topic" value="<?= e($editSlot['topic'] ?? '') ?>" placeholder="Spoken English Practice"></label>
          <div class="span-full">
            <span class="label-text">Days *</span>
            <div class="radio-row" style="margin-top:6px">
              <?php foreach ($daysList as $d): ?>
                <label class="radio-opt"><input type="checkbox" name="days[]" value="<?= e($d) ?>" <?= in_array($d, $editDays, true) ? 'checked' : '' ?>><span><?= e($d) ?></span></label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="span-full row-end">
            <?php if ($editSlot): ?><a href="index.php?tab=timetable" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editSlot ? 'Update Slot' : 'Save Slot' ?></button>
          </div>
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
                <td class="num actions-cell">
                  <?php if (has_perm($user, 'timetableWrite')): ?>
                    <a href="index.php?tab=timetable&edit=<?= e($s['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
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
    $editNotice = null;
    if (!empty($_GET['edit']) && has_perm($user, 'noticesWrite')) {
        $en = $pdo->prepare('SELECT * FROM notices WHERE id = ?');
        $en->execute([(int) $_GET['edit']]);
        $editNotice = $en->fetch() ?: null;
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Notice Board</h1>
        <p class="muted">Publish announcements for students, teachers, or specific courses</p>
      </div>
    </div>

    <?php if (has_perm($user, 'noticesWrite')): ?>
      <details class="card collapsible" <?= $editNotice ? 'open' : '' ?>>
        <summary><?= $editNotice ? 'Edit Notice #' . e($editNotice['id']) : '+ Publish New Notice' ?></summary>
        <form method="post" class="form-grid" style="margin-top:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="<?= $editNotice ? 'update_notice' : 'save_notice' ?>">
          <input type="hidden" name="return_tab" value="notices">
          <?php if ($editNotice): ?><input type="hidden" name="id" value="<?= e($editNotice['id']) ?>"><?php endif; ?>
          <label class="span-2">Title *<input type="text" name="title" required value="<?= e($editNotice['title'] ?? '') ?>"></label>
          <label>Audience
            <select name="audience">
              <?php foreach (['Everyone', 'Students', 'Teachers', 'Course'] as $a): ?>
                <option value="<?= e($a) ?>" <?= ($editNotice['audience'] ?? 'Everyone') === $a ? 'selected' : '' ?>><?= e($a) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Target Course (if Course)
            <select name="target_course">
              <option value="">All courses</option>
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>" <?= ($editNotice['target_course'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Priority
            <select name="priority">
              <?php foreach (['Normal', 'Important', 'Urgent'] as $pr): ?>
                <option value="<?= e($pr) ?>" <?= ($editNotice['priority'] ?? 'Normal') === $pr ? 'selected' : '' ?>><?= e($pr) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="radio-opt" style="align-self:end;padding-bottom:8px">
            <input type="checkbox" name="pinned" value="1" <?= !empty($editNotice['pinned']) ? 'checked' : '' ?>><span>Pin to top</span>
          </label>
          <label class="span-full">Announcement Body *<textarea name="body" rows="3" required><?= e($editNotice['body'] ?? '') ?></textarea></label>
          <div class="span-full row-end">
            <?php if ($editNotice): ?><a href="index.php?tab=notices" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editNotice ? 'Update Notice' : 'Publish Notice' ?></button>
          </div>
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
                <a href="index.php?tab=notices&edit=<?= e($n['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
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
