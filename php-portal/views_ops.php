<?php
declare(strict_types=1);

function render_fees(array $user): void
{
    $pdo = db();
    $sub = (string) ($_GET['sub'] ?? 'collect');
    $methodFilter = trim((string) ($_GET['method'] ?? ''));
    $qFilter = trim((string) ($_GET['q'] ?? ''));
    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $stStmt = $pdo->prepare("SELECT * FROM students WHERE 1=1{$bScope['sql']} ORDER BY name ASC");
    $stStmt->execute($bScope['params']);
    $students = $stStmt->fetchAll();
    $withDues = array_filter($students, static fn($s) => student_arrears($s) > 0);

    $paySql = "SELECT * FROM fee_payments WHERE 1=1{$bScope['sql']}";
    $payParams = $bScope['params'];
    if ($methodFilter !== '') {
        $paySql .= ' AND method = ?';
        $payParams[] = $methodFilter;
    }
    if ($qFilter !== '') {
        $paySql .= ' AND (receipt_no LIKE ? OR student_name LIKE ? OR course LIKE ?)';
        $lk = "%{$qFilter}%";
        array_push($payParams, $lk, $lk, $lk);
    }
    $paySql .= ' ORDER BY id DESC LIMIT 150';
    $payStmt = $pdo->prepare($paySql);
    $payStmt->execute($payParams);
    $payments = $payStmt->fetchAll();

    $instStmt = $pdo->prepare("SELECT i.*, s.name AS student_name, s.category, s.phone FROM installments i JOIN students s ON s.id = i.student_id WHERE 1=1{$bsScope['sql']} ORDER BY i.due_date ASC, i.id DESC");
    $instStmt->execute($bsScope['params']);
    $installments = $instStmt->fetchAll();
    ?>
    <div class="page-head">
      <div>
        <h1>Fee Management</h1>
        <p class="muted">Collect tuition payments, send reminders, manage installments, and print receipts</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=fees" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=fees&sub=collect" class="<?= $sub === 'collect' ? 'active' : '' ?>">Collect Fee</a>
      <a href="index.php?tab=fees&sub=pending" class="<?= $sub === 'pending' ? 'active' : '' ?>">Pending Dues (<?= e(count($withDues)) ?>)</a>
      <a href="index.php?tab=fees&sub=installments" class="<?= $sub === 'installments' ? 'active' : '' ?>">Installments</a>
      <a href="index.php?tab=fees&sub=history" class="<?= $sub === 'history' ? 'active' : '' ?>">Receipt History</a>
    </div>

    <?php if ($sub === 'collect'): ?>
      <div class="card">
        <h2>Record Fee Payment</h2>
        <?php if (!has_perm($user, 'feesWrite')): ?>
          <p class="muted">Read-only access.</p>
        <?php elseif (!$withDues): ?>
          <p class="muted">All enrolled students have cleared their fees!</p>
        <?php else: ?>
          <form method="post" class="form-grid" style="margin-top:12px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="collect_fee">
            <input type="hidden" name="return_tab" value="fees">
            <label class="span-2">Student (with dues) *
              <select name="student_id" required>
                <?php foreach ($withDues as $s): ?>
                  <option value="<?= e($s['id']) ?>">#<?= e($s['id']) ?> · <?= e($s['name']) ?> — <?= e($s['category']) ?> (Due: <?= e(fmt_rs(student_arrears($s))) ?>)</option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Amount (Rs.) *<input type="number" min="1" step="1" name="amount" required></label>
            <label>Method
              <select name="method">
                <?php foreach (['Cash', 'Bank Transfer', 'JazzCash', 'EasyPaisa', 'Cheque'] as $m): ?>
                  <option value="<?= e($m) ?>"><?= e($m) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Payment Date<input type="date" name="pay_date" value="<?= e(today_iso()) ?>"></label>
            <label class="span-2">Note<input type="text" name="note" placeholder="e.g. Second installment"></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-gold">Collect & Issue Receipt</button></div>
          </form>
        <?php endif; ?>
      </div>
    <?php elseif ($sub === 'pending'): ?>
      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>ID</th><th>Student</th><th>Course</th><th class="num">Net Fee</th><th class="num">Paid</th><th class="num">Arrears</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$withDues): ?>
                <tr><td colspan="7" class="muted center">No pending dues.</td></tr>
              <?php else: foreach ($withDues as $s):
                $dueAmt = student_arrears($s);
                $wa = wa_link((string) ($s['guardian_phone'] ?: $s['phone']), "Assalam-o-Alaikum, gentle reminder that fee balance of " . fmt_rs($dueAmt) . " is pending for {$s['name']} ({$s['category']}) at The Charagh Academy.");
              ?>
                <tr>
                  <td class="mono">#<?= e($s['id']) ?></td>
                  <td><strong><?= e($s['name']) ?></strong><div class="muted xs"><?= e($s['phone']) ?></div></td>
                  <td><?= e($s['category']) ?></td>
                  <td class="num"><?= e(fmt_rs(student_net_fee($s))) ?></td>
                  <td class="num text-green"><?= e(fmt_rs($s['paid'])) ?></td>
                  <td class="num text-red"><strong><?= e(fmt_rs($dueAmt)) ?></strong></td>
                  <td class="num actions-cell">
                    <?php if ($wa !== ''): ?>
                      <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">WA Reminder</a>
                    <?php endif; ?>
                    <a href="print.php?doc=statement&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Stmt</a>
                    <a href="print.php?doc=demand&id=<?= e($s['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Demand Slip</a>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php elseif ($sub === 'installments'): ?>
      <?php if (has_perm($user, 'feesWrite')):
        $courseList = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
      ?>
        <details class="card collapsible">
          <summary>+ Bulk Generate Monthly Installments for a Course</summary>
          <form method="post" class="form-grid" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="bulk_generate_installments">
            <input type="hidden" name="return_tab" value="fees">
            <label>Course
              <select name="course">
                <option value="">All active courses</option>
                <?php foreach ($courseList as $cn): ?>
                  <option value="<?= e($cn) ?>"><?= e($cn) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Installment Label *<input type="text" name="label" required placeholder="e.g. Monthly Fee <?= e(date('M Y')) ?>"></label>
            <label>Amount (Rs.) *<input type="number" min="1" name="amount" required></label>
            <label>Due Date *<input type="date" name="due_date" required value="<?= e(date('Y-m-d', strtotime('+10 days'))) ?>"></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-gold">Generate for Active Students</button></div>
          </form>
          <p class="muted xs" style="margin:8px 0 0">Automatically skips students who already have an installment with the same label and due date.</p>
        </details>

        <details class="card collapsible">
          <summary>+ Schedule Single Installment</summary>
          <form method="post" class="form-grid" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_installment">
            <input type="hidden" name="return_tab" value="fees">
            <label>Student
              <select name="student_id" required>
                <?php foreach ($students as $s): ?>
                  <option value="<?= e($s['id']) ?>">#<?= e($s['id']) ?> · <?= e($s['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Label *<input type="text" name="label" required placeholder="Second Installment"></label>
            <label>Amount (Rs.) *<input type="number" min="1" name="amount" required></label>
            <label>Due Date *<input type="date" name="due_date" required value="<?= e(date('Y-m-d', strtotime('+15 days'))) ?>"></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-primary">Schedule</button></div>
          </form>
        </details>
      <?php endif; ?>
      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Student</th><th>Installment</th><th>Due Date</th><th class="num">Amount</th><th>Status</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$installments): ?>
                <tr><td colspan="6" class="muted center">No installments scheduled.</td></tr>
              <?php else: foreach ($installments as $inst):
                $overdue = $inst['status'] === 'Pending' && $inst['due_date'] < today_iso();
              ?>
                <tr>
                  <td><strong><?= e($inst['student_name']) ?></strong><div class="muted xs"><?= e($inst['category']) ?></div></td>
                  <td><?= e($inst['label']) ?></td>
                  <td class="<?= $overdue ? 'text-red' : '' ?>"><?= e($inst['due_date']) ?><?= $overdue ? ' (Overdue)' : '' ?></td>
                  <td class="num"><?= e(fmt_rs($inst['amount'])) ?></td>
                  <td><span class="tag <?= $inst['status'] === 'Paid' ? 'tag-green' : ($overdue ? 'tag-red' : 'tag-gold') ?>"><?= e($inst['status']) ?></span></td>
                  <td class="num actions-cell">
                    <?php if ($inst['status'] === 'Pending' && has_perm($user, 'feesWrite')): ?>
                      <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="collect_fee">
                        <input type="hidden" name="return_tab" value="fees">
                        <input type="hidden" name="student_id" value="<?= e($inst['student_id']) ?>">
                        <input type="hidden" name="installment_id" value="<?= e($inst['id']) ?>">
                        <input type="hidden" name="amount" value="<?= e($inst['amount']) ?>">
                        <input type="hidden" name="method" value="Cash">
                        <input type="hidden" name="note" value="<?= e($inst['label']) ?>">
                        <button type="submit" class="btn btn-xs btn-gold">Mark Paid</button>
                      </form>
                      <form method="post" class="inline" data-confirm="Delete this installment?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_installment">
                        <input type="hidden" name="return_tab" value="fees">
                        <input type="hidden" name="id" value="<?= e($inst['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-danger">Del</button>
                      </form>
                    <?php else: ?>
                      <span class="mono xs muted"><?= e($inst['receipt_no'] ?? '') ?></span>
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
        <form method="get" class="filter-bar">
          <input type="hidden" name="tab" value="fees">
          <input type="hidden" name="sub" value="history">
          <input type="text" name="q" placeholder="Search receipt, student, course..." value="<?= e($qFilter) ?>">
          <select name="method">
            <option value="">All methods</option>
            <?php foreach (['Cash', 'Bank Transfer', 'JazzCash', 'EasyPaisa', 'Cheque'] as $m): ?>
              <option value="<?= e($m) ?>" <?= $methodFilter === $m ? 'selected' : '' ?>><?= e($m) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-outline">Filter</button>
        </form>
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Receipt</th><th>Date</th><th>Student</th><th>Course</th><th>Method</th><th class="num">Amount</th><th class="num">Balance After</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$payments): ?>
                <tr><td colspan="8" class="muted center">No receipts recorded yet.</td></tr>
              <?php else: foreach ($payments as $p): ?>
                <tr>
                  <td class="mono"><?= e($p['receipt_no']) ?></td>
                  <td><?= e($p['pay_date']) ?></td>
                  <td><strong><?= e($p['student_name']) ?></strong></td>
                  <td class="muted"><?= e($p['course']) ?></td>
                  <td><?= e($p['method']) ?></td>
                  <td class="num text-green"><strong><?= e(fmt_rs($p['amount'])) ?></strong></td>
                  <td class="num muted"><?= e(fmt_rs($p['arrears_after'])) ?></td>
                  <td class="num actions-cell">
                    <a href="print.php?doc=statement&id=<?= e($p['student_id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Stmt</a>
                    <a href="print.php?doc=receipt&id=<?= e($p['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Print</a>
                    <?php if (has_perm($user, 'feesWrite')): ?>
                      <form method="post" class="inline" data-confirm="Void receipt <?= e($p['receipt_no']) ?> and restore student's balance?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_receipt">
                        <input type="hidden" name="return_tab" value="fees">
                        <input type="hidden" name="id" value="<?= e($p['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-danger">Void</button>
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

function render_finances(array $user): void
{
    $pdo = db();
    $typeFilter = trim((string) ($_GET['type'] ?? ''));
    $qFilter = trim((string) ($_GET['q'] ?? ''));

    $bScope = branch_scope_sql($user);
    $sql = "SELECT * FROM transactions WHERE 1=1{$bScope['sql']}";
    $params = $bScope['params'];
    if (in_array($typeFilter, ['income', 'expense'], true)) {
        $sql .= ' AND tx_type = ?';
        $params[] = $typeFilter;
    }
    if ($qFilter !== '') {
        $sql .= ' AND (category LIKE ? OR description LIKE ? OR reference_receipt LIKE ?)';
        $lk = "%{$qFilter}%";
        array_push($params, $lk, $lk, $lk);
    }
    $sql .= ' ORDER BY tx_date DESC, id DESC LIMIT 200';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $txs = $stmt->fetchAll();

    $recurring = $pdo->query('SELECT * FROM recurring_expenses ORDER BY day_of_month ASC')->fetchAll();
    $totalIn = 0.0; $totalOut = 0.0;
    $totStmt = $pdo->prepare("SELECT tx_type, SUM(amount) AS total FROM transactions WHERE 1=1{$bScope['sql']} GROUP BY tx_type");
    $totStmt->execute($bScope['params']);
    foreach ($totStmt->fetchAll() as $tot) {
        if ($tot['tx_type'] === 'income') $totalIn = (float) $tot['total'];
        else $totalOut = (float) $tot['total'];
    }
    $curMonth = current_month();
    ?>
    <div class="page-head">
      <div>
        <h1>Finances & Ledger</h1>
        <p class="muted">Academy income, expenses, and recurring monthly bills</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=transactions" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Total Income</div><div class="kpi-value text-green"><?= e(fmt_rs($totalIn)) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Total Expenses</div><div class="kpi-value text-red"><?= e(fmt_rs($totalOut)) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Net Balance</div><div class="kpi-value <?= ($totalIn - $totalOut) >= 0 ? 'text-navy' : 'text-red' ?>"><?= e(fmt_rs($totalIn - $totalOut)) ?></div></div>
    </div>

    <div class="grid-2">
      <div class="card">
        <h2>Log Income / Expense</h2>
        <form method="post" class="form-grid" style="margin-top:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_transaction">
          <input type="hidden" name="return_tab" value="finances">
          <label>Type
            <select name="tx_type">
              <option value="expense">Expense</option>
              <option value="income">Income</option>
            </select>
          </label>
          <label>Amount (Rs.) *<input type="number" min="1" required name="amount"></label>
          <label>Category<input type="text" name="category" required placeholder="Building Rent / Utilities"></label>
          <label>Date<input type="date" name="tx_date" value="<?= e(today_iso()) ?>"></label>
          <label class="span-full">Description *<input type="text" name="description" required></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Save Entry</button></div>
        </form>
      </div>

      <div class="card">
        <h2>Recurring Monthly Bills</h2>
        <form method="post" class="form-grid" style="margin-top:12px;margin-bottom:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_recurring">
          <input type="hidden" name="return_tab" value="finances">
          <label>Bill Title *<input type="text" name="title" required placeholder="Internet Bill"></label>
          <label>Category<input type="text" name="category" value="Utilities"></label>
          <label>Amount (Rs.) *<input type="number" min="1" required name="amount"></label>
          <label>Day (1–28)<input type="number" min="1" max="28" name="day_of_month" value="1"></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-outline">Add Template</button></div>
        </form>
        <div class="stack-sm">
          <?php foreach ($recurring as $rc): $posted = $rc['last_posted_month'] === $curMonth; ?>
            <div class="list-item row-between">
              <div>
                <strong><?= e($rc['title']) ?></strong>
                <div class="muted xs">Day <?= e($rc['day_of_month']) ?> · <?= e(fmt_rs($rc['amount'])) ?> · <?= e($rc['category']) ?></div>
              </div>
              <div class="actions-cell">
                <?php if ($posted): ?>
                  <span class="tag tag-green">Posted <?= e($curMonth) ?></span>
                <?php else: ?>
                  <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="post_recurring">
                    <input type="hidden" name="return_tab" value="finances">
                    <input type="hidden" name="id" value="<?= e($rc['id']) ?>">
                    <button type="submit" class="btn btn-xs btn-gold">Post Now</button>
                  </form>
                <?php endif; ?>
                <form method="post" class="inline" data-confirm="Remove recurring template <?= e($rc['title']) ?>?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_recurring">
                  <input type="hidden" name="return_tab" value="finances">
                  <input type="hidden" name="id" value="<?= e($rc['id']) ?>">
                  <button type="submit" class="btn btn-xs btn-danger">Del</button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head" style="flex-wrap:wrap;gap:10px">
        <h2>Transaction Ledger</h2>
        <form method="get" class="filter-bar" style="margin:0">
          <input type="hidden" name="tab" value="finances">
          <input type="text" name="q" placeholder="Search category or note..." value="<?= e($qFilter) ?>">
          <select name="type">
            <option value="">All types</option>
            <option value="income" <?= $typeFilter === 'income' ? 'selected' : '' ?>>Income</option>
            <option value="expense" <?= $typeFilter === 'expense' ? 'selected' : '' ?>>Expense</option>
          </select>
          <button type="submit" class="btn btn-outline">Filter</button>
        </form>
      </div>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Date</th><th>Type</th><th>Category</th><th>Description</th><th>Ref</th><th class="num">Amount</th><th class="num"></th></tr></thead>
          <tbody>
            <?php if (!$txs): ?>
              <tr><td colspan="7" class="muted center">No ledger entries yet.</td></tr>
            <?php else: foreach ($txs as $t): ?>
              <tr>
                <td class="muted"><?= e($t['tx_date']) ?></td>
                <td><span class="tag <?= $t['tx_type'] === 'income' ? 'tag-green' : 'tag-red' ?>"><?= e(ucfirst($t['tx_type'])) ?></span></td>
                <td><?= e($t['category']) ?></td>
                <td><?= e($t['description']) ?></td>
                <td class="mono xs muted"><?= e($t['reference_receipt']) ?></td>
                <td class="num <?= $t['tx_type'] === 'income' ? 'text-green' : 'text-red' ?>"><strong><?= e(fmt_rs($t['amount'])) ?></strong></td>
                <td class="num">
                  <form method="post" class="inline" data-confirm="Delete this ledger entry?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_transaction">
                    <input type="hidden" name="return_tab" value="finances">
                    <input type="hidden" name="id" value="<?= e($t['id']) ?>">
                    <button type="submit" class="btn btn-xs btn-danger">Del</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

function render_hr_payroll(array $user): void
{
    $pdo = db();
    $sub = (string) ($_GET['sub'] ?? (!empty($_GET['edit_staff']) ? 'directory' : 'payroll'));
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? (string) $_GET['month'] : current_month();
    $bScope = branch_scope_sql($user);
    $stQ = $pdo->prepare("SELECT * FROM staff_profiles WHERE 1=1{$bScope['sql']} ORDER BY active DESC, name ASC");
    $stQ->execute($bScope['params']);
    $staff = $stQ->fetchAll();
    $pStmt = $pdo->prepare("SELECT * FROM payroll_records WHERE pay_month = ?{$bScope['sql']} ORDER BY staff_name ASC");
    $pStmt->execute(array_merge([$month], $bScope['params']));
    $payroll = $pStmt->fetchAll();
    $editStaff = null;
    if (!empty($_GET['edit_staff']) && has_perm($user, 'hrWrite')) {
        $es = $pdo->prepare("SELECT * FROM staff_profiles WHERE id = ?{$bScope['sql']}");
        $es->execute(array_merge([(int) $_GET['edit_staff']], $bScope['params']));
        $editStaff = $es->fetch() ?: null;
    }
    ?>
    <div class="page-head">
      <div>
        <h1>HR & Payroll</h1>
        <p class="muted">Monthly payroll, staff attendance synced to salary deductions, and employee directory</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=payroll" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=hr_payroll&sub=payroll&month=<?= e(rawurlencode($month)) ?>" class="<?= $sub === 'payroll' ? 'active' : '' ?>">Payroll Slips</a>
      <a href="index.php?tab=hr_payroll&sub=attendance" class="<?= $sub === 'attendance' ? 'active' : '' ?>">Staff Attendance</a>
      <a href="index.php?tab=hr_payroll&sub=directory" class="<?= $sub === 'directory' ? 'active' : '' ?>">Staff Directory (<?= e(count($staff)) ?>)</a>
    </div>

    <?php if ($sub === 'attendance'):
        render_staff_attendance($user);
        return;
    elseif ($sub === 'payroll'): ?>
    <div class="card">
      <div class="row-between" style="flex-wrap:wrap;gap:12px">
        <form method="get" class="filter-bar" style="margin:0">
          <input type="hidden" name="tab" value="hr_payroll">
          <input type="hidden" name="sub" value="payroll">
          <input type="month" name="month" value="<?= e($month) ?>">
          <button type="submit" class="btn btn-outline">View Month</button>
        </form>
        <?php if (has_perm($user, 'hrWrite')): ?>
          <div style="display:flex;gap:8px;flex-wrap:wrap">
            <form method="post" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="sync_payroll_attendance">
              <input type="hidden" name="return_tab" value="hr_payroll">
              <input type="hidden" name="pay_month" value="<?= e($month) ?>">
              <button type="submit" class="btn btn-gold">Sync Absent Days</button>
            </form>
            <form method="post" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="generate_payroll">
              <input type="hidden" name="return_tab" value="hr_payroll">
              <input type="hidden" name="pay_month" value="<?= e($month) ?>">
              <button type="submit" class="btn btn-primary">Generate <?= e($month) ?> Slips</button>
            </form>
          </div>
        <?php endif; ?>
      </div>

      <div class="table-wrap" style="margin-top:14px">
        <table class="tbl">
          <thead><tr><th>Slip</th><th>Staff</th><th class="num">Base</th><th class="num">Bonus</th><th class="num">Deductions</th><th class="num">Absent</th><th class="num">Net Salary</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$payroll): ?>
              <tr><td colspan="9" class="muted center">No payroll slips generated for <?= e($month) ?>.</td></tr>
            <?php else: foreach ($payroll as $r): ?>
              <tr>
                <td class="mono"><?= e($r['slip_no']) ?></td>
                <td><strong><?= e($r['staff_name']) ?></strong><div class="muted xs"><?= e($r['designation']) ?></div></td>
                <td class="num"><?= e(fmt_rs($r['base_salary'])) ?></td>
                <td class="num text-green"><?= e(fmt_rs($r['bonus'])) ?></td>
                <td class="num text-red"><?= e(fmt_rs($r['deductions'])) ?></td>
                <td class="num"><?= e($r['absent_days']) ?>d</td>
                <td class="num"><strong><?= e(fmt_rs($r['net_salary'])) ?></strong></td>
                <td><span class="tag <?= $r['status'] === 'Paid' ? 'tag-green' : 'tag-gold' ?>"><?= e($r['status']) ?></span></td>
                <td class="num actions-cell">
                  <a href="print.php?doc=salary&id=<?= e($r['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Slip</a>
                  <?php if ($r['status'] === 'Pending' && has_perm($user, 'hrWrite')): ?>
                    <form method="post" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="pay_salary">
                      <input type="hidden" name="return_tab" value="hr_payroll">
                      <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                      <input type="hidden" name="method" value="Bank Transfer">
                      <button type="submit" class="btn btn-xs btn-gold">Pay</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
              <?php if ($r['status'] === 'Pending' && has_perm($user, 'hrWrite')): ?>
                <tr class="sub-row">
                  <td colspan="9">
                    <form method="post" class="inline-adjust">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="adjust_payroll">
                      <input type="hidden" name="return_tab" value="hr_payroll">
                      <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                      <span class="xs muted">Adjust:</span>
                      <label class="xs">Bonus <input type="number" name="bonus" value="<?= e($r['bonus']) ?>" style="width:85px"></label>
                      <label class="xs">Ded. <input type="number" name="deductions" value="<?= e($r['deductions']) ?>" style="width:85px"></label>
                      <label class="xs">Absent <input type="number" name="absent_days" min="0" max="30" value="<?= e($r['absent_days']) ?>" style="width:60px"></label>
                      <input type="text" name="note" value="<?= e($r['note']) ?>" placeholder="Note" style="width:160px">
                      <button type="submit" class="btn btn-xs btn-outline">Update</button>
                    </form>
                  </td>
                </tr>
              <?php endif; ?>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php else: ?>
    <?php if (has_perm($user, 'hrWrite')): ?>
      <details class="card collapsible" <?= $editStaff ? 'open' : '' ?>>
        <summary><?= $editStaff ? 'Edit Staff Member: ' . e($editStaff['name']) : '+ Add Staff Member' ?></summary>
        <form method="post" class="form-grid" style="margin-top:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_staff">
          <input type="hidden" name="return_tab" value="hr_payroll">
          <input type="hidden" name="id" value="<?= e($editStaff['id'] ?? 0) ?>">
          <label>Full Name *<input type="text" name="name" required value="<?= e($editStaff['name'] ?? '') ?>"></label>
          <label>Designation *<input type="text" name="designation" required value="<?= e($editStaff['designation'] ?? 'Instructor') ?>"></label>
          <label>Department<input type="text" name="department" value="<?= e($editStaff['department'] ?? 'Faculty') ?>"></label>
          <label>Phone *<input type="text" name="phone" required value="<?= e($editStaff['phone'] ?? '') ?>"></label>
          <label>CNIC<input type="text" name="cnic" value="<?= e($editStaff['cnic'] ?? '') ?>"></label>
          <label>Joining Date<input type="date" name="joining_date" value="<?= e($editStaff['joining_date'] ?? today_iso()) ?>"></label>
          <label>Monthly Salary (Rs.) *<input type="number" min="0" required name="monthly_salary" value="<?= e($editStaff['monthly_salary'] ?? 0) ?>"></label>
          <label>Bank / Account Details<input type="text" name="bank_details" value="<?= e($editStaff['bank_details'] ?? '') ?>"></label>
          <label class="radio-opt"><input type="checkbox" name="active" value="1" <?= !isset($editStaff['active']) || !empty($editStaff['active']) ? 'checked' : '' ?>><span>Active Employee</span></label>
          <div class="span-full row-end">
            <?php if ($editStaff): ?><a href="index.php?tab=hr_payroll" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editStaff ? 'Update Staff' : 'Save Staff' ?></button>
          </div>
        </form>
      </details>
    <?php endif; ?>

    <div class="card">
      <h2>Staff Directory</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Name</th><th>Designation</th><th>Department</th><th>Phone</th><th class="num">Monthly Salary</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php foreach ($staff as $st): ?>
              <tr>
                <td><strong><?= e($st['name']) ?></strong></td>
                <td><?= e($st['designation']) ?></td>
                <td class="muted"><?= e($st['department']) ?></td>
                <td><?= e($st['phone']) ?></td>
                <td class="num"><?= e(fmt_rs($st['monthly_salary'])) ?></td>
                <td><span class="tag <?= $st['active'] ? 'tag-green' : 'tag-slate' ?>"><?= $st['active'] ? 'Active' : 'Inactive' ?></span></td>
                <td class="num actions-cell">
                  <?php if (has_perm($user, 'hrWrite')): ?>
                    <a href="index.php?tab=hr_payroll&sub=directory&edit_staff=<?= e($st['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                    <form method="post" class="inline" data-confirm="Delete staff member <?= e($st['name']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_staff">
                      <input type="hidden" name="return_tab" value="hr_payroll">
                      <input type="hidden" name="id" value="<?= e($st['id']) ?>">
                      <button type="submit" class="btn btn-xs btn-danger">Del</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
    <?php
}

function render_assignments(array $user): void
{
    $pdo = db();
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $assignments = $pdo->query('SELECT * FROM assignments ORDER BY due_date ASC, id DESC')->fetchAll();
    $submissions = $pdo->query('SELECT sb.*, s.name AS student_name, a.title AS assignment_title, a.max_marks FROM submissions sb JOIN students s ON s.id = sb.student_id JOIN assignments a ON a.id = sb.assignment_id ORDER BY sb.id DESC')->fetchAll();
    $materials = $pdo->query('SELECT * FROM study_materials ORDER BY id DESC')->fetchAll();
    $editAssign = null;
    if (!empty($_GET['edit_assignment']) && has_perm($user, 'assignmentsWrite')) {
        $ea = $pdo->prepare('SELECT * FROM assignments WHERE id = ?');
        $ea->execute([(int) $_GET['edit_assignment']]);
        $editAssign = $ea->fetch() ?: null;
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Assignments & Study Materials</h1>
        <p class="muted">Distribute coursework, review student submissions, and share resources</p>
      </div>
    </div>

    <?php if (has_perm($user, 'assignmentsWrite')): ?>
      <div class="grid-2">
        <details class="card collapsible" <?= $editAssign ? 'open' : '' ?>>
          <summary><?= $editAssign ? 'Edit Assignment #' . e($editAssign['id']) : '+ Post Assignment' ?></summary>
          <form method="post" class="form-grid" style="margin-top:12px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editAssign ? 'update_assignment' : 'save_assignment' ?>">
            <input type="hidden" name="return_tab" value="assignments">
            <?php if ($editAssign): ?><input type="hidden" name="id" value="<?= e($editAssign['id']) ?>"><?php endif; ?>
            <label class="span-full">Title *<input type="text" name="title" required value="<?= e($editAssign['title'] ?? '') ?>"></label>
            <label>Course<select name="course"><?php foreach ($courses as $c): ?><option value="<?= e($c) ?>" <?= ($editAssign['course'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></label>
            <label>Due Date<input type="date" name="due_date" value="<?= e($editAssign['due_date'] ?? date('Y-m-d', strtotime('+7 days'))) ?>"></label>
            <label>Max Marks<input type="number" name="max_marks" min="1" value="<?= e($editAssign['max_marks'] ?? 20) ?>"></label>
            <label>Attachment URL<input type="url" name="attachment_url" value="<?= e($editAssign['attachment_url'] ?? '') ?>" placeholder="https://..."></label>
            <label class="span-full">Instructions *<textarea name="instructions" rows="2" required><?= e($editAssign['instructions'] ?? '') ?></textarea></label>
            <div class="span-full row-end">
              <?php if ($editAssign): ?><a href="index.php?tab=assignments" class="btn btn-outline">Cancel</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editAssign ? 'Update Assignment' : 'Post Assignment' ?></button>
            </div>
          </form>
        </details>

        <details class="card collapsible">
          <summary>+ Add Study Material</summary>
          <form method="post" class="form-grid" style="margin-top:12px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_material">
            <input type="hidden" name="return_tab" value="assignments">
            <label class="span-full">Title *<input type="text" name="title" required></label>
            <label>Course<select name="course"><?php foreach ($courses as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?></select></label>
            <label>Type<select name="mat_type"><option>Notes</option><option>Slides</option><option>Video</option><option>Exercise</option></select></label>
            <label class="span-full">Resource URL<input type="url" name="url" placeholder="https://..."></label>
            <label class="span-full">Description<input type="text" name="description"></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-gold">Save Material</button></div>
          </form>
        </details>
      </div>
    <?php endif; ?>

    <div class="card">
      <h2>Active Assignments</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Title</th><th>Course</th><th>Due Date</th><th class="num">Max Marks</th><th>Instructions</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$assignments): ?>
              <tr><td colspan="6" class="muted center">No assignments posted.</td></tr>
            <?php else: foreach ($assignments as $a): ?>
              <tr>
                <td><strong><?= e($a['title']) ?></strong></td>
                <td><?= e($a['course']) ?></td>
                <td><?= e($a['due_date']) ?></td>
                <td class="num"><?= e($a['max_marks']) ?></td>
                <td class="muted sm">
                  <?= e($a['instructions']) ?>
                  <?php if (($url = safe_url($a['attachment_url'])) !== ''): ?>
                    · <a href="<?= e($url) ?>" target="_blank" rel="noopener">Attachment</a>
                  <?php endif; ?>
                </td>
                <td class="num actions-cell">
                  <?php if (has_perm($user, 'assignmentsWrite')): ?>
                    <a href="index.php?tab=assignments&edit_assignment=<?= e($a['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                    <form method="post" class="inline" data-confirm="Delete assignment and its submissions?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_assignment">
                      <input type="hidden" name="return_tab" value="assignments">
                      <input type="hidden" name="id" value="<?= e($a['id']) ?>">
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

    <div class="card">
      <h2>Student Submissions</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Student</th><th>Assignment</th><th>Response</th><th>Status</th><th>Grade</th></tr></thead>
          <tbody>
            <?php if (!$submissions): ?>
              <tr><td colspan="5" class="muted center">No submissions yet.</td></tr>
            <?php else: foreach ($submissions as $sb): ?>
              <tr>
                <td><strong><?= e($sb['student_name']) ?></strong><div class="muted xs"><?= e($sb['submitted_date']) ?></div></td>
                <td><?= e($sb['assignment_title']) ?></td>
                <td class="sm">
                  <?= e($sb['content']) ?>
                  <?php if (($lurl = safe_url($sb['link_url'])) !== ''): ?>
                    <div><a href="<?= e($lurl) ?>" target="_blank" rel="noopener" class="link-sm">Open link</a></div>
                  <?php endif; ?>
                </td>
                <td><span class="tag <?= $sb['status'] === 'Graded' ? 'tag-green' : 'tag-gold' ?>"><?= e($sb['status']) ?></span></td>
                <td>
                  <?php if (has_perm($user, 'assignmentsWrite')): ?>
                    <form method="post" class="inline-adjust">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="grade_submission">
                      <input type="hidden" name="return_tab" value="assignments">
                      <input type="hidden" name="id" value="<?= e($sb['id']) ?>">
                      <input type="number" name="marks" min="0" max="<?= e($sb['max_marks']) ?>" value="<?= e($sb['marks'] ?? 0) ?>" style="width:60px">
                      <input type="text" name="feedback" value="<?= e($sb['feedback']) ?>" placeholder="Feedback" style="width:120px">
                      <button type="submit" class="btn btn-xs btn-primary">Save</button>
                    </form>
                  <?php else: ?>
                    <?= e($sb['marks'] ?? '—') ?> / <?= e($sb['max_marks']) ?>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card">
      <h2>Study Materials Library</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Title</th><th>Course</th><th>Type</th><th>Description</th><th>Link</th><th class="num"></th></tr></thead>
          <tbody>
            <?php if (!$materials): ?>
              <tr><td colspan="6" class="muted center">No materials added yet.</td></tr>
            <?php else: foreach ($materials as $m): ?>
              <tr>
                <td><strong><?= e($m['title']) ?></strong></td>
                <td><?= e($m['course']) ?></td>
                <td><span class="tag tag-navy"><?= e($m['mat_type']) ?></span></td>
                <td class="muted sm"><?= e($m['description']) ?></td>
                <td>
                  <?php if (($murl = safe_url($m['url'])) !== ''): ?>
                    <a href="<?= e($murl) ?>" target="_blank" rel="noopener" class="link-sm">Open</a>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td class="num">
                  <?php if (has_perm($user, 'assignmentsWrite')): ?>
                    <form method="post" class="inline" data-confirm="Delete study material?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_material">
                      <input type="hidden" name="return_tab" value="assignments">
                      <input type="hidden" name="id" value="<?= e($m['id']) ?>">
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

function render_assessments(array $user): void
{
    $pdo = db();
    $sub = (string) ($_GET['sub'] ?? 'tests');
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $mcqs = $pdo->query('SELECT * FROM mcq_bank ORDER BY subject, id DESC')->fetchAll();
    $tests = $pdo->query('SELECT * FROM tests ORDER BY id DESC')->fetchAll();
    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $stStmt = $pdo->prepare("SELECT * FROM students WHERE status = 'Active'{$bScope['sql']} ORDER BY name");
    $stStmt->execute($bScope['params']);
    $students = $stStmt->fetchAll();
    $resStmt = $pdo->prepare("SELECT r.*, s.name AS student_name, s.category FROM test_results r JOIN students s ON s.id = r.student_id WHERE 1=1{$bsScope['sql']} ORDER BY r.id DESC");
    $resStmt->execute($bsScope['params']);
    $results = $resStmt->fetchAll();
    $editMcq = null;
    if (!empty($_GET['edit_mcq']) && has_perm($user, 'assessmentsWrite')) {
        $em = $pdo->prepare('SELECT * FROM mcq_bank WHERE id = ?');
        $em->execute([(int) $_GET['edit_mcq']]);
        $editMcq = $em->fetch() ?: null;
    }
    $editOpts = $editMcq ? (json_decode((string) $editMcq['options_json'], true) ?: ['', '', '', '']) : ['', '', '', ''];
    ?>
    <div class="page-head">
      <div>
        <h1>Assessments & Honor Roll</h1>
        <p class="muted">Build tests from your MCQ bank, grade oral speech exams, and analyze scores</p>
      </div>
      <div class="head-actions">
        <a href="print.php?doc=honorroll" target="_blank" rel="noopener" class="btn btn-gold">Print Honor Roll</a>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=assessments&sub=tests" class="<?= $sub === 'tests' ? 'active' : '' ?>">Tests & Quizzes</a>
      <a href="index.php?tab=assessments&sub=mcq" class="<?= $sub === 'mcq' ? 'active' : '' ?>">MCQ Bank (<?= e(count($mcqs)) ?>)</a>
      <a href="index.php?tab=assessments&sub=speech" class="<?= $sub === 'speech' ? 'active' : '' ?>">Speech Grading</a>
      <a href="index.php?tab=assessments&sub=results" class="<?= $sub === 'results' ? 'active' : '' ?>">Results & Analytics</a>
    </div>

    <?php if ($sub === 'tests'): ?>
      <?php if (has_perm($user, 'assessmentsWrite') && $mcqs): ?>
        <details class="card collapsible">
          <summary>+ Publish Test from MCQ Bank</summary>
          <form method="post" class="form-grid" style="margin-top:12px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_test_from_bank">
            <input type="hidden" name="return_tab" value="assessments">
            <label class="span-2">Test Title *<input type="text" name="title" required placeholder="Midterm Assessment"></label>
            <label>Course<select name="category"><?php foreach ($courses as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?></select></label>
            <label>Marks / Question<input type="number" name="marks_each" min="1" value="5"></label>
            <label>Seconds / Question<input type="number" name="time_per_question" min="15" value="60"></label>
            <label>Speech Max Marks<input type="number" name="speech_max_marks" min="0" value="10"></label>
            <div class="span-full">
              <span class="label-text">Select Questions</span>
              <div class="stack-sm" style="margin-top:6px;max-height:220px;overflow:auto;border:1px solid var(--border);border-radius:8px;padding:10px">
                <?php foreach ($mcqs as $m): ?>
                  <label class="radio-opt"><input type="checkbox" name="mcq_ids[]" value="<?= e($m['id']) ?>"><span><strong>[<?= e($m['subject']) ?>]</strong> <?= e($m['question']) ?></span></label>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="span-full row-end"><button type="submit" class="btn btn-primary">Publish Test</button></div>
          </form>
        </details>
      <?php endif; ?>

      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Title</th><th>Course</th><th class="num">Questions</th><th class="num">Timer</th><th>Status</th><th>Window</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$tests): ?>
                <tr><td colspan="7" class="muted center">No tests created yet.</td></tr>
              <?php else: foreach ($tests as $t):
                $qs = json_decode((string) $t['questions_json'], true) ?: [];
              ?>
                <tr>
                  <td><strong><?= e($t['title']) ?></strong></td>
                  <td><?= e($t['category']) ?></td>
                  <td class="num"><?= e(count($qs)) ?></td>
                  <td class="num muted"><?= e($t['time_per_question']) ?>s/q</td>
                  <td><span class="tag <?= $t['is_published'] ? 'tag-green' : 'tag-slate' ?>"><?= $t['is_published'] ? 'Published' : 'Draft' ?></span></td>
                  <td class="muted sm"><?= e($t['start_date']) ?> → <?= e($t['end_date']) ?></td>
                  <td class="num actions-cell">
                    <a href="print.php?doc=paper&id=<?= e($t['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Print Paper</a>
                    <?php if (has_perm($user, 'assessmentsWrite')): ?>
                      <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_test_publish">
                        <input type="hidden" name="return_tab" value="assessments">
                        <input type="hidden" name="id" value="<?= e($t['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-outline"><?= $t['is_published'] ? 'Hide' : 'Publish' ?></button>
                      </form>
                      <form method="post" class="inline" data-confirm="Delete test <?= e($t['title']) ?> and all its results?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_test">
                        <input type="hidden" name="return_tab" value="assessments">
                        <input type="hidden" name="id" value="<?= e($t['id']) ?>">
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
    <?php elseif ($sub === 'mcq'): ?>
      <?php if (has_perm($user, 'assessmentsWrite')): ?>
        <div class="card">
          <h2><?= $editMcq ? 'Edit MCQ #' . e($editMcq['id']) : 'Add MCQ to Bank' ?></h2>
          <form method="post" class="form-grid" style="margin-top:12px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editMcq ? 'update_mcq' : 'save_mcq' ?>">
            <input type="hidden" name="return_tab" value="assessments">
            <?php if ($editMcq): ?><input type="hidden" name="id" value="<?= e($editMcq['id']) ?>"><?php endif; ?>
            <label>Subject<select name="subject"><?php foreach ($courses as $c): ?><option value="<?= e($c) ?>" <?= ($editMcq['subject'] ?? '') === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></label>
            <label class="span-2">Question *<input type="text" name="question" required value="<?= e($editMcq['question'] ?? '') ?>"></label>
            <label>Option A *<input type="text" name="opt0" required value="<?= e($editOpts[0] ?? '') ?>"></label>
            <label>Option B *<input type="text" name="opt1" required value="<?= e($editOpts[1] ?? '') ?>"></label>
            <label>Option C *<input type="text" name="opt2" required value="<?= e($editOpts[2] ?? '') ?>"></label>
            <label>Option D *<input type="text" name="opt3" required value="<?= e($editOpts[3] ?? '') ?>"></label>
            <label>Correct Answer
              <select name="correct_idx">
                <?php foreach (['A', 'B', 'C', 'D'] as $idx => $lbl): ?>
                  <option value="<?= e($idx) ?>" <?= (int) ($editMcq['correct_idx'] ?? 0) === $idx ? 'selected' : '' ?>>Option <?= e($lbl) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <div class="span-full row-end">
              <?php if ($editMcq): ?><a href="index.php?tab=assessments&sub=mcq" class="btn btn-outline">Cancel</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editMcq ? 'Update Question' : 'Add Question' ?></button>
            </div>
          </form>
        </div>
      <?php endif; ?>

      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Subject</th><th>Question</th><th>Options</th><th>Answer</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php foreach ($mcqs as $m):
                $opts = json_decode((string) $m['options_json'], true) ?: [];
                $ansLabel = ['A', 'B', 'C', 'D'][(int) $m['correct_idx']] ?? 'A';
              ?>
                <tr>
                  <td><span class="tag tag-navy"><?= e($m['subject']) ?></span></td>
                  <td><strong><?= e($m['question']) ?></strong></td>
                  <td class="muted sm"><?= e(implode(' · ', $opts)) ?></td>
                  <td><strong><?= e($ansLabel) ?></strong></td>
                  <td class="num actions-cell">
                    <?php if (has_perm($user, 'assessmentsWrite')): ?>
                      <a href="index.php?tab=assessments&sub=mcq&edit_mcq=<?= e($m['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                      <form method="post" class="inline" data-confirm="Delete this MCQ?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_mcq">
                        <input type="hidden" name="return_tab" value="assessments">
                        <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-danger">Del</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php elseif ($sub === 'speech'): ?>
      <div class="card">
        <h2>Record Speech / Oral Marks</h2>
        <?php if (!has_perm($user, 'assessmentsWrite')): ?>
          <p class="muted">Read-only access.</p>
        <?php else: ?>
          <form method="post" class="form-grid" style="margin-top:12px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_speech_marks">
            <input type="hidden" name="return_tab" value="assessments">
            <label>Assessment
              <select name="test_id" required>
                <?php foreach ($tests as $t): ?>
                  <option value="<?= e($t['id']) ?>"><?= e($t['title']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Student
              <select name="student_id" required>
                <?php foreach ($students as $s): ?>
                  <option value="<?= e($s['id']) ?>">#<?= e($s['id']) ?> · <?= e($s['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Marks Obtained<input type="number" step="0.5" min="0" name="marks" required></label>
            <label>Max Marks<input type="number" step="1" min="1" name="max_marks" value="10" required></label>
            <label>Skill Category<input type="text" name="speech_category" value="Fluency & Pronunciation"></label>
            <label class="span-2">Remarks<input type="text" name="speech_description" placeholder="Confident delivery"></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-gold">Save Speech Score</button></div>
          </form>
        <?php endif; ?>
      </div>
    <?php else:
      $sumPct = 0.0; $passed = 0; $bestPct = 0.0;
      foreach ($results as $r) {
          $g = (float) $r['score'] + (float) $r['speech_marks'];
          $mx = max(1.0, (float) $r['total'] + (float) $r['total_speech_max']);
          $p = ($g / $mx) * 100;
          $sumPct += $p;
          if ($p >= 50) $passed++;
          if ($p > $bestPct) $bestPct = $p;
      }
      $cntRes = count($results);
      $avgPct = $cntRes > 0 ? round($sumPct / $cntRes, 1) : 0;
      $passRate = $cntRes > 0 ? round(($passed / $cntRes) * 100) : 0;
    ?>
      <div class="kpi-grid">
        <div class="card kpi-card"><div class="kpi-label">Submissions</div><div class="kpi-value"><?= e($cntRes) ?></div></div>
        <div class="card kpi-card"><div class="kpi-label">Class Average</div><div class="kpi-value text-navy"><?= e($avgPct) ?>%</div></div>
        <div class="card kpi-card"><div class="kpi-label">Pass Rate</div><div class="kpi-value text-green"><?= e($passRate) ?>%</div></div>
        <div class="card kpi-card"><div class="kpi-label">Highest Score</div><div class="kpi-value text-amber"><?= e(round($bestPct, 1)) ?>%</div></div>
      </div>
      <div class="card">
        <h2>Student Results</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Student</th><th>Assessment</th><th>Date</th><th class="num">Written</th><th class="num">Speech</th><th class="num">%</th><th>Grade</th><th class="num"></th></tr></thead>
            <tbody>
              <?php if (!$results): ?>
                <tr><td colspan="8" class="muted center">No test results recorded yet.</td></tr>
              <?php else: foreach ($results as $r):
                $got = (float) $r['score'] + (float) $r['speech_marks'];
                $max = max(1.0, (float) $r['total'] + (float) $r['total_speech_max']);
                $pct = round(($got / $max) * 100, 1);
                [$gr, , $cls] = grade_for_pct($pct);
              ?>
                <tr>
                  <td><strong><?= e($r['student_name']) ?></strong><div class="muted xs"><?= e($r['category']) ?></div></td>
                  <td><?= e($r['test_title']) ?></td>
                  <td class="muted"><?= e($r['res_date']) ?></td>
                  <td class="num"><?= e($r['score']) ?>/<?= e($r['total']) ?></td>
                  <td class="num"><?= e($r['speech_marks']) ?>/<?= e($r['total_speech_max']) ?></td>
                  <td class="num"><strong><?= e($pct) ?>%</strong></td>
                  <td class="<?= e($cls) ?>"><strong><?= e($gr) ?></strong></td>
                  <td class="num">
                    <?php if (has_perm($user, 'assessmentsWrite')): ?>
                      <form method="post" class="inline" data-confirm="Delete this result record?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_test_result">
                        <input type="hidden" name="return_tab" value="assessments">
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
    <?php endif;
}

function render_reports(array $user): void
{
    $pdo = db();
    $rows = $pdo->query('
        SELECT category,
               COUNT(*) AS enrolled,
               SUM(total_fee - discount) AS expected_fee,
               SUM(paid) AS collected_fee
        FROM students
        GROUP BY category
        ORDER BY enrolled DESC
    ')->fetchAll();
    ?>
    <div class="page-head">
      <div>
        <h1>Reports & Exports</h1>
        <p class="muted">Download spreadsheet-ready CSV reports and view course-wise summary</p>
      </div>
    </div>

    <div class="kpi-grid">
      <a href="index.php?export=csv&type=students" class="card link-card"><strong>Students CSV</strong><span class="muted xs">Roster, fees, arrears</span></a>
      <?php if (has_perm($user, 'feesRead')): ?>
        <a href="index.php?export=csv&type=fees" class="card link-card"><strong>Fee Receipts CSV</strong><span class="muted xs">All collected payments</span></a>
      <?php endif; ?>
      <?php if (has_perm($user, 'viewRevenue')): ?>
        <a href="index.php?export=csv&type=transactions" class="card link-card"><strong>Ledger CSV</strong><span class="muted xs">Income &amp; expenses</span></a>
        <a href="print.php?doc=pnl&month=<?= e(current_month()) ?>" target="_blank" rel="noopener" class="card link-card"><strong>Monthly P&amp;L Slip</strong><span class="muted xs">Print <?= e(date('M Y')) ?> profit &amp; loss</span></a>
        <a href="print.php?doc=pnl&year=<?= e(date('Y')) ?>" target="_blank" rel="noopener" class="card link-card"><strong>Annual P&amp;L Report</strong><span class="muted xs">Print <?= e(date('Y')) ?> income statement</span></a>
      <?php endif; ?>
      <a href="index.php?export=csv&type=attendance" class="card link-card"><strong>Attendance CSV</strong><span class="muted xs">Daily attendance logs</span></a>
      <a href="index.php?export=csv&type=library" class="card link-card"><strong>Library CSV</strong><span class="muted xs">Catalog &amp; availability</span></a>
      <a href="index.php?export=csv&type=assets" class="card link-card"><strong>Assets CSV</strong><span class="muted xs">Lab inventory &amp; cost</span></a>
      <a href="index.php?export=csv&type=tickets" class="card link-card"><strong>Helpdesk CSV</strong><span class="muted xs">Support ticket history</span></a>
      <?php if (has_perm($user, 'hrRead')): ?>
        <a href="index.php?export=csv&type=payroll" class="card link-card"><strong>Payroll CSV</strong><span class="muted xs">Staff salary records</span></a>
      <?php endif; ?>
      <a href="print.php?doc=honorroll" target="_blank" rel="noopener" class="card link-card"><strong>Honor Roll Sheet</strong><span class="muted xs">Printable merit list</span></a>
    </div>

    <div class="card">
      <h2>Course-wise Summary</h2>
      <table class="tbl">
        <thead><tr><th>Course</th><th class="num">Students</th><?php if (has_perm($user, 'viewRevenue')): ?><th class="num">Expected Fee</th><th class="num">Collected</th><th class="num">Pending</th><?php endif; ?></tr></thead>
        <tbody>
          <?php foreach ($rows as $r):
            $exp = (float) $r['expected_fee'];
            $col = (float) $r['collected_fee'];
          ?>
            <tr>
              <td><strong><?= e($r['category']) ?></strong></td>
              <td class="num"><?= e($r['enrolled']) ?></td>
              <?php if (has_perm($user, 'viewRevenue')): ?>
                <td class="num"><?= e(fmt_rs($exp)) ?></td>
                <td class="num text-green"><?= e(fmt_rs($col)) ?></td>
                <td class="num text-red"><?= e(fmt_rs(max(0.0, $exp - $col))) ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php
}

function render_settings(array $user): void
{
    if ($user['role'] !== 'super_admin') {
        echo '<div class="card muted">Administrator access required.</div>';
        return;
    }
    $pdo = db();
    $sub = (string) ($_GET['sub'] ?? 'profile');
    $settings = get_settings();
    $courses = $pdo->query('SELECT * FROM courses ORDER BY name')->fetchAll();
    $staffUsers = $pdo->query("SELECT id, username, name, role, category, active, permissions_json FROM users WHERE role != 'student' ORDER BY role, username")->fetchAll();
    $editCourse = null;
    if (!empty($_GET['edit_course'])) {
        $ec = $pdo->prepare('SELECT * FROM courses WHERE id = ?');
        $ec->execute([(int) $_GET['edit_course']]);
        $editCourse = $ec->fetch() ?: null;
    }
    $permLabels = [];
    foreach (rbac_permission_catalog() as $grpItems) {
        foreach ($grpItems as $pk => $pl) {
            $permLabels[$pk] = $pl;
        }
    }
    $allStaffRoles = all_roles(true);
    ?>
    <div class="page-head">
      <div>
        <h1>Settings & Administration</h1>
        <p class="muted">Manage academy branding, courses, staff permissions (RBAC), and JSON backups</p>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=settings&sub=profile" class="<?= $sub === 'profile' ? 'active' : '' ?>">Academy Profile</a>
      <a href="index.php?tab=settings&sub=courses" class="<?= $sub === 'courses' ? 'active' : '' ?>">Courses (<?= e(count($courses)) ?>)</a>
      <a href="index.php?tab=settings&sub=staff" class="<?= $sub === 'staff' ? 'active' : '' ?>">Staff & RBAC</a>
      <a href="index.php?tab=settings&sub=backup" class="<?= $sub === 'backup' ? 'active' : '' ?>">Backup & Restore</a>
    </div>

    <?php if ($sub === 'profile'): ?>
      <div class="card" style="max-width:700px">
        <h2>Academy Profile</h2>
        <form method="post" class="form-grid" style="margin-top:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_settings">
          <input type="hidden" name="return_tab" value="settings">
          <label class="span-full">Academy Name<input type="text" name="name" value="<?= e($settings['name']) ?>" required></label>
          <label class="span-full">Tagline<input type="text" name="tagline" value="<?= e($settings['tagline']) ?>"></label>
          <label class="span-full">Address<input type="text" name="address" value="<?= e($settings['address']) ?>"></label>
          <label>Email<input type="email" name="email" value="<?= e($settings['email']) ?>"></label>
          <label>Mobile / Phone<input type="text" name="mobile" value="<?= e($settings['mobile']) ?>"></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Save Profile</button></div>
        </form>
      </div>
    <?php elseif ($sub === 'courses'): ?>
      <div class="card">
        <h2><?= $editCourse ? 'Edit Course: ' . e($editCourse['name']) : 'Add Course' ?></h2>
        <form method="post" class="form-grid" style="margin-bottom:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="<?= $editCourse ? 'update_course' : 'save_course' ?>">
          <input type="hidden" name="return_tab" value="settings">
          <?php if ($editCourse): ?><input type="hidden" name="id" value="<?= e($editCourse['id']) ?>"><?php endif; ?>
          <label>Course Name *<input type="text" name="name" required value="<?= e($editCourse['name'] ?? '') ?>"></label>
          <label>Default Fee<input type="number" name="default_fee" value="<?= e($editCourse['default_fee'] ?? 15000) ?>" min="0"></label>
          <label>Duration<input type="text" name="duration" value="<?= e($editCourse['duration'] ?? '3 Months') ?>"></label>
          <label>Schedule<input type="text" name="schedule" value="<?= e($editCourse['schedule'] ?? 'Mon–Fri · 9:00 AM') ?>"></label>
          <label>Instructor<input type="text" name="instructor" value="<?= e($editCourse['instructor'] ?? '') ?>"></label>
          <label>Description<input type="text" name="description" value="<?= e($editCourse['description'] ?? '') ?>"></label>
          <div class="span-full row-end">
            <?php if ($editCourse): ?><a href="index.php?tab=settings&sub=courses" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editCourse ? 'Update Course' : '+ Add Course' ?></button>
          </div>
        </form>
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Course</th><th class="num">Default Fee</th><th>Duration</th><th>Schedule</th><th>Instructor</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php foreach ($courses as $c): ?>
                <tr>
                  <td><strong><?= e($c['name']) ?></strong><div class="muted xs"><?= e($c['description']) ?></div></td>
                  <td class="num"><?= e(fmt_rs($c['default_fee'])) ?></td>
                  <td><?= e($c['duration']) ?></td>
                  <td class="muted"><?= e($c['schedule']) ?></td>
                  <td><?= e($c['instructor']) ?></td>
                  <td class="num actions-cell">
                    <a href="index.php?tab=settings&sub=courses&edit_course=<?= e($c['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                    <form method="post" class="inline" data-confirm="Delete course <?= e($c['name']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_course">
                      <input type="hidden" name="return_tab" value="settings">
                      <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                      <button type="submit" class="btn btn-xs btn-danger">Del</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php elseif ($sub === 'staff'): ?>
      <div class="card">
        <div class="row-between" style="flex-wrap:wrap;gap:10px;margin-bottom:8px">
          <h2 style="margin:0">Create Staff Account</h2>
          <a href="index.php?tab=roles" class="btn btn-xs btn-gold">Open Role Management (Checkboxes)</a>
        </div>
        <form method="post" class="form-grid" style="margin-top:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_staff_user">
          <input type="hidden" name="return_tab" value="settings">
          <label>Full Name *<input type="text" name="name" required></label>
          <label>Username *<input type="text" name="username" required></label>
          <label>Password (min 6) *<input type="password" name="password" minlength="6" required></label>
          <label>Role
            <select name="role">
              <?php foreach ($allStaffRoles as $sr): ?>
                <option value="<?= e($sr['slug']) ?>" <?= $sr['slug'] === 'teacher' ? 'selected' : '' ?>><?= e($sr['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="span-2">Assigned Course / Department (optional)<input type="text" name="category" placeholder="Computer Science"></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Create Account</button></div>
        </form>
      </div>

      <div class="stack">
        <?php foreach ($staffUsers as $su):
          $hasOverride = ($su['role'] !== 'super_admin' && !empty($su['permissions_json']));
          $roleBase = get_role_permissions((string) $su['role']);
          $suPerms = $hasOverride ? array_merge($roleBase, json_decode((string) $su['permissions_json'], true) ?: []) : $roleBase;
        ?>
          <div class="card">
            <div class="row-between" style="flex-wrap:wrap;gap:10px">
              <div>
                <strong><?= e($su['name']) ?></strong> <span class="mono muted xs">@<?= e($su['username']) ?></span>
                <span class="tag <?= $su['role'] === 'super_admin' ? 'tag-gold' : 'tag-navy' ?>"><?= e(role_label((string) $su['role'])) ?></span>
                <span class="tag <?= $su['active'] ? 'tag-green' : 'tag-red' ?>"><?= $su['active'] ? 'Active' : 'Disabled' ?></span>
                <?php if ($hasOverride): ?>
                  <span class="tag tag-red">Custom Override</span>
                <?php elseif ($su['role'] !== 'super_admin'): ?>
                  <span class="tag tag-slate">Inherits Role</span>
                <?php endif; ?>
              </div>
              <div class="actions-cell">
                <form method="post" class="inline-adjust">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reset_staff_password">
                  <input type="hidden" name="return_tab" value="settings">
                  <input type="hidden" name="user_id" value="<?= e($su['id']) ?>">
                  <input type="password" name="new_password" minlength="6" placeholder="New password" required style="width:130px">
                  <button type="submit" class="btn btn-xs btn-outline">Reset PW</button>
                </form>
                <?php if ((int) $su['id'] !== (int) $user['id']): ?>
                  <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_staff_active">
                    <input type="hidden" name="return_tab" value="settings">
                    <input type="hidden" name="user_id" value="<?= e($su['id']) ?>">
                    <button type="submit" class="btn btn-xs <?= $su['active'] ? 'btn-danger' : 'btn-gold' ?>"><?= $su['active'] ? 'Disable' : 'Enable' ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
            <?php if ($su['role'] !== 'super_admin'): ?>
              <details style="margin-top:12px">
                <summary class="link-sm" style="cursor:pointer">Optional Per-User Permission Override (<?= e(count($permLabels)) ?> toggles)</summary>
                <form method="post" style="margin-top:10px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_staff_permissions">
                  <input type="hidden" name="return_tab" value="settings">
                  <input type="hidden" name="user_id" value="<?= e($su['id']) ?>">
                  <div class="perm-grid" style="grid-template-columns:repeat(auto-fill,minmax(210px,1fr))">
                    <?php foreach ($permLabels as $pk => $plbl): ?>
                      <label class="radio-opt xs"><input type="checkbox" name="perms[<?= e($pk) ?>]" value="1" <?= !empty($suPerms[$pk]) ? 'checked' : '' ?>><span><?= e($plbl) ?></span></label>
                    <?php endforeach; ?>
                  </div>
                  <div class="row-end" style="margin-top:10px">
                    <a href="index.php?tab=roles&sub=matrix&role=<?= e($su['role']) ?>" class="btn btn-xs btn-outline">Edit Role Matrix Instead</a>
                    <button type="submit" class="btn btn-xs btn-primary">Save User Override</button>
                  </div>
                </form>
              </details>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="grid-2">
        <div class="card">
          <h2>Export Full JSON Backup</h2>
          <p class="muted sm">Download all academy records (settings, courses, students, inquiries, fees, installments, attendance, timetable, HR/payroll, assignments, assessments, ledger, notices, and logs) as a single JSON snapshot.</p>
          <a href="index.php?export=backup_json" class="btn btn-gold" style="margin-top:10px">Download JSON Backup</a>
        </div>
        <div class="card">
          <h2>Restore / Import JSON Backup</h2>
          <p class="muted sm">Upload a JSON backup exported from this PHP portal (max 10 MB). Runs safely inside a database transaction and preserves administrator login accounts.</p>
          <form method="post" enctype="multipart/form-data" class="stack-sm" style="margin-top:10px" data-confirm="Replace current academy records with the uploaded backup? Admin logins stay intact.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="import_backup_json">
            <input type="hidden" name="return_tab" value="settings">
            <input type="file" name="backup_file" accept=".json,application/json" required>
            <div><button type="submit" class="btn btn-primary">Restore Backup</button></div>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="row-between" style="flex-wrap:wrap;gap:10px;margin-bottom:10px">
          <div>
            <h2 style="margin:0">System Health &amp; Maintenance</h2>
            <p class="muted xs" style="margin:2px 0 0">PHP <?= e(PHP_VERSION) ?> · Driver: <strong class="mono"><?= e(strtoupper((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME))) ?></strong> · Public Links: <a href="apply.php" target="_blank" rel="noopener" class="link-sm">apply.php</a> · <a href="verify.php" target="_blank" rel="noopener" class="link-sm">verify.php</a></p>
          </div>
          <form method="post" class="inline" data-confirm="Prune rate-limit entries older than 7 days and audit logs older than 90 days?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="prune_maintenance">
            <button type="submit" class="btn btn-xs btn-outline">Clean Old Logs</button>
          </form>
        </div>
        <div class="kpi-grid" style="grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px;margin:0">
          <?php foreach (['students', 'inquiries', 'fee_payments', 'attendance', 'tests', 'tickets', 'library_books', 'assets', 'certificate_issues', 'audit_logs'] as $tblName):
            $cnt = (int) $pdo->query("SELECT COUNT(*) FROM {$tblName}")->fetchColumn();
          ?>
            <div style="border:1px solid var(--border);border-radius:8px;padding:8px 10px">
              <div class="xs muted mono"><?= e($tblName) ?></div>
              <div style="font-size:17px;font-weight:800"><?= e($cnt) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif;
}

function render_logs(array $user): void
{
    if ($user['role'] !== 'super_admin') {
        echo '<div class="card muted">Administrator access required.</div>';
        return;
    }
    $logs = db()->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 200')->fetchAll();
    ?>
    <div class="page-head">
      <div>
        <h1>Activity Logs</h1>
        <p class="muted">Security and operational audit trail</p>
      </div>
      <div class="head-actions">
        <form method="post" class="inline" data-confirm="Clear all audit logs?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="clear_logs">
          <input type="hidden" name="return_tab" value="logs">
          <button type="submit" class="btn btn-danger">Clear Logs</button>
        </form>
      </div>
    </div>
    <div class="card">
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Level</th></tr></thead>
          <tbody>
            <?php foreach ($logs as $l): ?>
              <tr>
                <td class="mono xs muted"><?= e($l['log_time']) ?></td>
                <td><strong><?= e($l['actor']) ?></strong></td>
                <td><?= e($l['action']) ?></td>
                <td><span class="tag <?= $l['log_type'] === 'warning' ? 'tag-red' : ($l['log_type'] === 'success' ? 'tag-green' : 'tag-slate') ?>"><?= e($l['log_type']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

function render_profile(array $user): void
{
    ?>
    <div class="page-head">
      <div>
        <h1>My Profile</h1>
        <p class="muted">Manage your account information and password</p>
      </div>
    </div>
    <div class="grid-2">
      <div class="card">
        <h2>Account Details</h2>
        <form method="post" class="form-grid" style="margin-top:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_profile">
          <input type="hidden" name="return_tab" value="profile">
          <label class="span-full">Full Name<input type="text" name="name" value="<?= e($user['name']) ?>" required></label>
          <label>Email<input type="email" name="email" value="<?= e($user['email'] ?? '') ?>"></label>
          <label>Phone<input type="text" name="phone" value="<?= e($user['phone'] ?? '') ?>"></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Save Profile</button></div>
        </form>
      </div>
      <div class="card">
        <h2>Change Password</h2>
        <form method="post" class="form-grid" style="margin-top:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change_password">
          <input type="hidden" name="return_tab" value="profile">
          <label class="span-full">Current Password *<input type="password" name="old_password" required></label>
          <label class="span-full">New Password (min 6 chars) *<input type="password" name="new_password" minlength="6" required></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-gold">Update Password</button></div>
        </form>
      </div>
    </div>
    <?php
}

function render_student_portal(array $user): void
{
    $pdo = db();
    $sid = (int) ($user['student_id'] ?? 0);
    $stStmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stStmt->execute([$sid]);
    $student = $stStmt->fetch();
    if (!$student) {
        echo '<div class="card muted">Student profile not linked. Please contact administration.</div>';
        return;
    }

    $arrears = student_arrears($student);
    $course = (string) $student['category'];

    $attHistoryStmt = $pdo->prepare('SELECT * FROM attendance WHERE student_id = ? ORDER BY att_date DESC LIMIT 20');
    $attHistoryStmt->execute([$sid]);
    $attHistory = $attHistoryStmt->fetchAll();

    $attStmt = $pdo->prepare('SELECT status, COUNT(*) AS cnt FROM attendance WHERE student_id = ? GROUP BY status');
    $attStmt->execute([$sid]);
    $attTotal = 0; $attPres = 0;
    foreach ($attStmt->fetchAll() as $r) {
        $attTotal += (int) $r['cnt'];
        if (in_array($r['status'], ['Present', 'Late'], true)) $attPres += (int) $r['cnt'];
    }
    $attPct = $attTotal > 0 ? round(($attPres / $attTotal) * 100) : 100;

    $notices = $pdo->prepare("SELECT * FROM notices WHERE audience IN ('Everyone', 'Students') OR (audience = 'Course' AND target_course = ?) ORDER BY pinned DESC, notice_date DESC LIMIT 5");
    $notices->execute([$course]);
    $noticeRows = $notices->fetchAll();

    $ttStmt = $pdo->prepare('SELECT * FROM timetable WHERE course = ? ORDER BY start_time ASC');
    $ttStmt->execute([$course]);
    $slots = $ttStmt->fetchAll();

    $instStmt = $pdo->prepare('SELECT * FROM installments WHERE student_id = ? ORDER BY due_date ASC');
    $instStmt->execute([$sid]);
    $instRows = $instStmt->fetchAll();

    $recStmt = $pdo->prepare('SELECT * FROM fee_payments WHERE student_id = ? ORDER BY id DESC');
    $recStmt->execute([$sid]);
    $receipts = $recStmt->fetchAll();

    $assignStmt = $pdo->prepare('SELECT * FROM assignments WHERE course = ? ORDER BY due_date ASC');
    $assignStmt->execute([$course]);
    $assignments = $assignStmt->fetchAll();

    $subStmt = $pdo->prepare('SELECT * FROM submissions WHERE student_id = ?');
    $subStmt->execute([$sid]);
    $mySubs = [];
    foreach ($subStmt->fetchAll() as $sb) {
        $mySubs[(int) $sb['assignment_id']] = $sb;
    }

    $matStmt = $pdo->prepare('SELECT * FROM study_materials WHERE course = ? ORDER BY id DESC');
    $matStmt->execute([$course]);
    $materials = $matStmt->fetchAll();

    $testStmt = $pdo->prepare('SELECT * FROM tests WHERE is_published = 1 AND category = ? ORDER BY id DESC');
    $testStmt->execute([$course]);
    $tests = $testStmt->fetchAll();

    $resStmt = $pdo->prepare('SELECT * FROM test_results WHERE student_id = ? ORDER BY id DESC');
    $resStmt->execute([$sid]);
    $results = $resStmt->fetchAll();
    $resultsByTest = [];
    foreach ($results as $rr) {
        $resultsByTest[(int) $rr['test_id']] = $rr;
    }

    $leaveStmt = $pdo->prepare('SELECT * FROM leave_requests WHERE student_id = ? ORDER BY id DESC LIMIT 10');
    $leaveStmt->execute([$sid]);
    $myLeaves = $leaveStmt->fetchAll();

    $evStmt = $pdo->prepare("SELECT * FROM calendar_events WHERE event_date >= ? AND (course = '' OR course = ?) ORDER BY event_date ASC LIMIT 6");
    $evStmt->execute([today_iso(), $course]);
    $myEvents = $evStmt->fetchAll();

    $certStmt = $pdo->prepare("SELECT * FROM certificate_issues WHERE student_id = ? AND status = 'Active' ORDER BY id DESC");
    $certStmt->execute([$sid]);
    $myCerts = $certStmt->fetchAll();

    $myBooksStmt = $pdo->prepare('SELECT li.*, lb.title FROM library_issues li JOIN library_books lb ON lb.id = li.book_id WHERE li.student_id = ? ORDER BY li.id DESC LIMIT 8');
    $myBooksStmt->execute([$sid]);
    $myBooks = $myBooksStmt->fetchAll();

    $myTkStmt = $pdo->prepare('SELECT * FROM tickets WHERE student_id = ? ORDER BY id DESC LIMIT 8');
    $myTkStmt->execute([$sid]);
    $myTickets = $myTkStmt->fetchAll();

    $myPhoto = safe_photo_path($student['photo'] ?? '');
    ?>
    <div class="page-head">
      <div style="display:flex;align-items:center;gap:14px">
        <?php if ($myPhoto !== ''): ?>
          <img src="<?= e($myPhoto) ?>" alt="Student Photo" class="avatar-lg">
        <?php endif; ?>
        <div>
          <h1>Welcome, <?= e($student['name']) ?></h1>
          <p class="muted">Reg #<?= e($student['id']) ?> · <?= e($course) ?> · <?= e($student['batch']) ?> Batch</p>
        </div>
      </div>
      <div class="head-actions">
        <a href="print.php?doc=idcard&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-outline">My ID Card</a>
        <a href="print.php?doc=admit&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-outline">Admit Card</a>
        <a href="print.php?doc=statement&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-outline">Fee Statement</a>
        <a href="print.php?doc=transcript&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-outline">Transcript</a>
        <a href="print.php?doc=certificate&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-gold">Certificate</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Attendance</div><div class="kpi-value <?= $attPct >= 75 ? 'text-green' : 'text-red' ?>"><?= e($attPct) ?>%</div><div class="kpi-sub"><?= e($attPres) ?> / <?= e($attTotal) ?> classes</div></div>
      <div class="card kpi-card"><div class="kpi-label">Fee Paid</div><div class="kpi-value text-green"><?= e(fmt_rs($student['paid'])) ?></div><div class="kpi-sub">of <?= e(fmt_rs(student_net_fee($student))) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Fee Balance</div><div class="kpi-value <?= $arrears > 0 ? 'text-red' : 'text-navy' ?>"><?= e(fmt_rs($arrears)) ?></div><div class="kpi-sub"><?= $arrears > 0 ? 'Pending' : 'All clear' ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Assessments Taken</div><div class="kpi-value"><?= e(count($results)) ?></div><div class="kpi-sub"><?= e(count($tests)) ?> available</div></div>
    </div>

    <?php if ($noticeRows): ?>
      <div class="card">
        <h2>Campus Notices</h2>
        <div class="stack-sm">
          <?php foreach ($noticeRows as $n): ?>
            <div class="list-item">
              <strong><?= $n['pinned'] ? '★ ' : '' ?><?= e($n['title']) ?></strong>
              <p class="muted sm"><?= e($n['body']) ?></p>
              <div class="meta-line"><?= e($n['notice_date']) ?> · <?= e($n['priority']) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="grid-2">
      <div class="card">
        <h2>My Class Schedule</h2>
        <?php if (!$slots): ?>
          <p class="muted">No classes scheduled yet.</p>
        <?php else: ?>
          <table class="tbl">
            <thead><tr><th>Time</th><th>Days</th><th>Room</th><th>Instructor</th></tr></thead>
            <tbody>
              <?php foreach ($slots as $sl): $ds = json_decode((string) $sl['days_json'], true) ?: []; ?>
                <tr>
                  <td class="mono"><?= e($sl['start_time']) ?>–<?= e($sl['end_time']) ?></td>
                  <td><?= e(implode(', ', $ds)) ?></td>
                  <td><?= e($sl['room']) ?></td>
                  <td><?= e($sl['instructor']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2>Installments & Receipts</h2>
        <?php if ($instRows): ?>
          <div class="stack-sm" style="margin-bottom:12px">
            <?php foreach ($instRows as $in): ?>
              <div class="list-item row-between">
                <span><strong><?= e($in['label']) ?></strong> · Due <?= e($in['due_date']) ?></span>
                <span class="tag <?= $in['status'] === 'Paid' ? 'tag-green' : 'tag-gold' ?>"><?= e(fmt_rs($in['amount'])) ?> · <?= e($in['status']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($receipts): ?>
          <table class="tbl">
            <thead><tr><th>Receipt</th><th>Date</th><th class="num">Amount</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($receipts as $rc): ?>
                <tr>
                  <td class="mono"><?= e($rc['receipt_no']) ?></td>
                  <td><?= e($rc['pay_date']) ?></td>
                  <td class="num text-green"><?= e(fmt_rs($rc['amount'])) ?></td>
                  <td class="num"><a href="print.php?doc=receipt&id=<?= e($rc['id']) ?>" target="_blank" rel="noopener" class="link-sm">Print</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h2>My Assignments</h2>
      <?php if (!$assignments): ?>
        <p class="muted">No assignments posted for your course.</p>
      <?php else: ?>
        <div class="stack">
          <?php foreach ($assignments as $a): $subm = $mySubs[(int) $a['id']] ?? null; ?>
            <div class="list-item">
              <div class="row-between">
                <strong><?= e($a['title']) ?></strong>
                <span class="tag <?= $subm ? ($subm['status'] === 'Graded' ? 'tag-green' : 'tag-navy') : 'tag-gold' ?>">
                  <?= $subm ? e($subm['status'] . ($subm['marks'] !== null ? " ({$subm['marks']}/{$a['max_marks']})" : '')) : 'Due ' . e($a['due_date']) ?>
                </span>
              </div>
              <p class="muted sm"><?= e($a['instructions']) ?></p>
              <?php if ($subm): ?>
                <div class="meta-line">Submitted <?= e($subm['submitted_date']) ?><?= $subm['feedback'] ? ' · Feedback: ' . e($subm['feedback']) : '' ?></div>
              <?php else: ?>
                <form method="post" class="form-grid" style="margin-top:10px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="student_submit_assignment">
                  <input type="hidden" name="return_tab" value="student_portal">
                  <input type="hidden" name="assignment_id" value="<?= e($a['id']) ?>">
                  <label class="span-2">Your Answer *<textarea name="content" rows="2" required></textarea></label>
                  <label>Link (optional)<input type="url" name="link_url" placeholder="https://..."></label>
                  <div class="span-full row-end"><button type="submit" class="btn btn-primary btn-xs">Submit Work</button></div>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="grid-2">
      <div class="card">
        <h2>Quizzes & Answer Review</h2>
        <?php if (!$tests): ?>
          <p class="muted">No quizzes published right now.</p>
        <?php else: foreach ($tests as $t):
          $done = $resultsByTest[(int) $t['id']] ?? null;
          $qs = json_decode((string) $t['questions_json'], true) ?: [];
          $totalSecs = max(30, count($qs) * max(15, (int) $t['time_per_question']));
        ?>
          <div class="list-item" style="margin-bottom:10px">
            <div class="row-between">
              <strong><?= e($t['title']) ?></strong>
              <?php if ($done): ?>
                <span class="tag tag-green">Score: <?= e($done['score']) ?>/<?= e($done['total']) ?></span>
              <?php else: ?>
                <span class="tag tag-gold"><?= e(round($totalSecs / 60, 1)) ?> min</span>
              <?php endif; ?>
            </div>
            <?php if (!$done && $qs): ?>
              <details style="margin-top:8px" data-quiz-seconds="<?= e($totalSecs) ?>">
                <summary class="link-sm" style="cursor:pointer">Start Timed Quiz (<?= e(count($qs)) ?> questions)</summary>
                <div class="quiz-timer xs" style="margin-top:8px">Time remaining: <strong class="timer-val"><?= e(gmdate('i:s', $totalSecs)) ?></strong></div>
                <form method="post" class="stack-sm quiz-form" style="margin-top:10px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="student_submit_quiz">
                  <input type="hidden" name="return_tab" value="student_portal">
                  <input type="hidden" name="test_id" value="<?= e($t['id']) ?>">
                  <?php foreach ($qs as $qi => $q): ?>
                    <div class="quiz-q">
                      <strong><?= e($qi + 1) ?>. <?= e($q['q']) ?></strong>
                      <?php foreach ($q['options'] as $oi => $opt): ?>
                        <label class="radio-opt" style="display:flex;margin-top:4px">
                          <input type="radio" name="ans[<?= e($qi) ?>]" value="<?= e($oi) ?>">
                          <span><?= e($opt) ?></span>
                        </label>
                      <?php endforeach; ?>
                    </div>
                  <?php endforeach; ?>
                  <button type="submit" class="btn btn-gold">Submit Quiz</button>
                </form>
              </details>
            <?php elseif ($done && !empty($done['answers_json'])):
              $review = json_decode((string) $done['answers_json'], true) ?: [];
            ?>
              <details style="margin-top:6px">
                <summary class="link-sm" style="cursor:pointer">Review Answers</summary>
                <div class="stack-sm" style="margin-top:8px">
                  <?php foreach ($review as $ri => $rv):
                    $isRight = ($rv['selected'] !== null && (int) $rv['selected'] === (int) $rv['correct']);
                  ?>
                    <div class="xs" style="padding:6px 8px;border-radius:6px;background:<?= $isRight ? '#ecfdf5' : '#fef2f2' ?>">
                      <strong><?= e($ri + 1) ?>. <?= e($rv['q']) ?></strong>
                      <div>Correct: <strong><?= e($rv['options'][$rv['correct']] ?? '—') ?></strong> · Yours: <?= e($rv['selected'] !== null ? ($rv['options'][$rv['selected']] ?? '—') : 'Unanswered') ?></div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </details>
            <?php endif; ?>
          </div>
        <?php endforeach; endif; ?>
      </div>

      <div class="card">
        <h2>Study Materials & Recent Attendance</h2>
        <?php if ($materials): ?>
          <div class="stack-sm" style="margin-bottom:16px">
            <?php foreach ($materials as $m): ?>
              <div class="list-item row-between">
                <div>
                  <strong><?= e($m['title']) ?></strong>
                  <div class="muted xs"><?= e($m['mat_type']) ?> · <?= e($m['description']) ?></div>
                </div>
                <?php if (($murl = safe_url($m['url'])) !== ''): ?>
                  <a href="<?= e($murl) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Open</a>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <h3>Recent Attendance</h3>
        <?php if (!$attHistory): ?>
          <p class="muted xs">No attendance records yet.</p>
        <?php else: ?>
          <table class="tbl">
            <thead><tr><th>Date</th><th>Status</th><th>Note</th></tr></thead>
            <tbody>
              <?php foreach ($attHistory as $ah): ?>
                <tr>
                  <td class="mono xs"><?= e($ah['att_date']) ?></td>
                  <td><span class="tag <?= $ah['status'] === 'Present' ? 'tag-green' : ($ah['status'] === 'Absent' ? 'tag-red' : 'tag-gold') ?>"><?= e($ah['status']) ?></span></td>
                  <td class="muted xs"><?= e($ah['note']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="grid-2">
      <div class="card">
        <h2>Request Leave</h2>
        <form method="post" class="form-grid" style="margin-top:10px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="student_submit_leave">
          <input type="hidden" name="return_tab" value="student_portal">
          <label>From Date *<input type="date" name="from_date" required value="<?= e(today_iso()) ?>"></label>
          <label>To Date *<input type="date" name="to_date" required value="<?= e(today_iso()) ?>"></label>
          <label class="span-full">Reason *<input type="text" name="reason" required placeholder="Family emergency / medical reason"></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary btn-xs">Submit Leave Request</button></div>
        </form>
        <?php if ($myLeaves): ?>
          <table class="tbl" style="margin-top:12px">
            <thead><tr><th>Dates</th><th>Reason</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($myLeaves as $lv): ?>
                <tr>
                  <td class="mono xs"><?= e($lv['from_date']) ?> → <?= e($lv['to_date']) ?></td>
                  <td class="sm"><?= e($lv['reason']) ?></td>
                  <td><span class="tag <?= $lv['status'] === 'Approved' ? 'tag-green' : ($lv['status'] === 'Rejected' ? 'tag-red' : 'tag-gold') ?>"><?= e($lv['status']) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2>Upcoming Events & My Certificates</h2>
        <?php if ($myEvents): ?>
          <div class="stack-sm" style="margin-bottom:14px">
            <?php foreach ($myEvents as $ev): ?>
              <div class="list-item row-between">
                <div>
                  <strong><?= e($ev['title']) ?></strong>
                  <div class="meta-line"><?= e($ev['event_date']) ?><?= $ev['description'] ? ' · ' . e($ev['description']) : '' ?></div>
                </div>
                <span class="tag <?= $ev['event_type'] === 'Exam' ? 'tag-red' : ($ev['event_type'] === 'Holiday' ? 'tag-gold' : 'tag-navy') ?>"><?= e($ev['event_type']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <p class="muted xs" style="margin-bottom:12px">No upcoming campus events.</p>
        <?php endif; ?>

        <h3>Verified Certificates</h3>
        <?php if (!$myCerts): ?>
          <p class="muted xs">No serial-verified certificates issued yet.</p>
        <?php else: ?>
          <div class="stack-sm">
            <?php foreach ($myCerts as $mc): ?>
              <div class="list-item row-between">
                <div>
                  <strong class="mono"><?= e($mc['cert_no']) ?></strong>
                  <div class="meta-line"><?= e($mc['course']) ?> · Issued <?= e($mc['issue_date']) ?> · Grade <?= e($mc['grade']) ?></div>
                </div>
                <a href="verify.php?cert=<?= e(rawurlencode((string) $mc['cert_no'])) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-gold">Verify</a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="grid-2" id="tickets">
      <div class="card">
        <h2>Support Helpdesk</h2>
        <form method="post" class="form-grid" style="margin:10px 0 14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_ticket">
          <label class="span-2">Subject *<input type="text" name="subject" required placeholder="Need help with fees / schedule..."></label>
          <label>Category
            <select name="category">
              <?php foreach (['Fee Query', 'Technical Issue', 'Schedule Change', 'Certificate', 'Complaint', 'General'] as $tc): ?>
                <option value="<?= e($tc) ?>"><?= e($tc) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="span-full">Message *<textarea name="message" rows="2" required></textarea></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-gold btn-xs">Open Ticket</button></div>
        </form>
        <?php if ($myTickets): ?>
          <div class="stack-sm">
            <?php foreach ($myTickets as $tk):
              $tmStmt = $pdo->prepare('SELECT * FROM ticket_messages WHERE ticket_id = ? ORDER BY id ASC');
              $tmStmt->execute([(int) $tk['id']]);
              $msgs = $tmStmt->fetchAll();
            ?>
              <details class="list-item">
                <summary class="row-between" style="cursor:pointer;list-style:none">
                  <span><strong class="mono xs"><?= e($tk['ticket_no']) ?></strong> · <?= e($tk['subject']) ?></span>
                  <span class="tag <?= $tk['status'] === 'Resolved' ? 'tag-green' : ($tk['status'] === 'Open' ? 'tag-red' : 'tag-navy') ?>"><?= e($tk['status']) ?></span>
                </summary>
                <div class="stack-sm" style="margin-top:8px">
                  <?php foreach ($msgs as $msg): ?>
                    <div class="xs" style="padding:6px 8px;border-radius:6px;background:rgba(15,23,42,.04)">
                      <strong><?= e($msg['sender_name']) ?></strong> (<?= e($msg['sent_at']) ?>): <?= e($msg['message']) ?>
                    </div>
                  <?php endforeach; ?>
                  <?php if ($tk['status'] !== 'Closed'): ?>
                    <form method="post" class="inline-adjust">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="reply_ticket">
                      <input type="hidden" name="ticket_id" value="<?= e($tk['id']) ?>">
                      <input type="text" name="message" required placeholder="Reply..." style="flex:1">
                      <button type="submit" class="btn btn-xs btn-primary">Send</button>
                    </form>
                  <?php endif; ?>
                </div>
              </details>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2>My Library Books</h2>
        <?php if (!$myBooks): ?>
          <p class="muted sm">You have no borrowed library books.</p>
        <?php else: ?>
          <table class="tbl">
            <thead><tr><th>Book</th><th>Due Date</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($myBooks as $mb): ?>
                <tr>
                  <td><strong><?= e($mb['title']) ?></strong></td>
                  <td class="mono xs"><?= e($mb['due_date']) ?></td>
                  <td><span class="tag <?= $mb['status'] === 'Returned' ? 'tag-green' : ($mb['due_date'] < today_iso() ? 'tag-red' : 'tag-gold') ?>"><?= e($mb['status']) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>
    <?php
}
