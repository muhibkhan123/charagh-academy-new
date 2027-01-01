<?php
declare(strict_types=1);

function render_branches(array $user): void
{
    $isSuperAdmin = (($user['role'] ?? '') === 'super_admin');
    if (!$isSuperAdmin && !has_perm($user, 'branchesView')) {
        echo '<div class="card muted">Multi-Branch Command Center requires branch view permission.</div>';
        return;
    }

    $pdo = db();
    $sub = preg_replace('/[^a-z_]/', '', (string) ($_GET['sub'] ?? 'overview'));
    if (!$isSuperAdmin || !in_array($sub, ['overview', 'manage', 'transfers', 'assignments'], true)) {
        $sub = 'overview';
    }
    $month = current_month();
    $branches = all_branches(false);
    $activeBranchId = active_branch_id($user);

    // Precompute live metrics per branch
    $stats = [];
    $totStudents = 0;
    $totActive = 0;
    $totIncome = 0.0;
    $totExpense = 0.0;
    $totArrears = 0.0;
    $totTarget = 0.0;
    $activeBranchesCount = 0;

    foreach ($branches as $b) {
        $bid = (int) $b['id'];
        if (($b['status'] ?? 'Active') === 'Active') {
            $activeBranchesCount++;
        }
        $s1 = $pdo->prepare('SELECT COUNT(*) FROM students WHERE branch_id = ?');
        $s1->execute([$bid]);
        $allCnt = (int) $s1->fetchColumn();

        $s2 = $pdo->prepare("SELECT COUNT(*) FROM students WHERE branch_id = ? AND status = 'Active'");
        $s2->execute([$bid]);
        $actCnt = (int) $s2->fetchColumn();

        $s3 = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN (total_fee - discount - paid) > 0 THEN (total_fee - discount - paid) ELSE 0 END), 0) FROM students WHERE branch_id = ? AND status != 'Dropped'");
        $s3->execute([$bid]);
        $arr = (float) $s3->fetchColumn();

        $s4 = $pdo->prepare('SELECT tx_type, COALESCE(SUM(amount), 0) AS tot FROM transactions WHERE branch_id = ? AND tx_date LIKE ? GROUP BY tx_type');
        $s4->execute([$bid, $month . '%']);
        $inc = 0.0;
        $exp = 0.0;
        foreach ($s4->fetchAll() as $tr) {
            if ($tr['tx_type'] === 'income') $inc = (float) $tr['tot'];
            else $exp = (float) $tr['tot'];
        }

        $s5 = $pdo->prepare("SELECT COUNT(*) FROM users WHERE branch_id = ? AND role IN ('teacher', 'super_admin') AND active = 1");
        $s5->execute([$bid]);
        $staffCnt = (int) $s5->fetchColumn();

        $s6 = $pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE branch_id = ? AND status NOT IN ('Converted', 'Lost')");
        $s6->execute([$bid]);
        $openLeads = (int) $s6->fetchColumn();

        $target = (float) ($b['monthly_target_revenue'] ?? 0);
        $targetPct = $target > 0 ? min(100, round(($inc / $target) * 100)) : 0;

        $stats[$bid] = [
            'all_students' => $allCnt,
            'active_students' => $actCnt,
            'arrears' => $arr,
            'income' => $inc,
            'expense' => $exp,
            'net' => $inc - $exp,
            'staff' => $staffCnt,
            'leads' => $openLeads,
            'target' => $target,
            'target_pct' => $targetPct,
        ];

        $totStudents += $allCnt;
        $totActive += $actCnt;
        $totIncome += $inc;
        $totExpense += $exp;
        $totArrears += $arr;
        $totTarget += $target;
    }

    $trfMonthStmt = $pdo->prepare('SELECT COUNT(*) FROM branch_transfers WHERE transfer_date LIKE ?');
    $trfMonthStmt->execute([$month . '%']);
    $trfThisMonth = (int) $trfMonthStmt->fetchColumn();
    ?>
    <div class="page-head">
      <div>
        <h1>Multi-Branch Command Center</h1>
        <p class="muted">Consolidated campus oversight, branch targets, transfers &amp; staff assignments</p>
      </div>
      <div class="head-actions">
        <?php if ($isSuperAdmin): ?>
          <?php if ($activeBranchId > 0): ?>
            <form method="post" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="switch_branch">
              <input type="hidden" name="branch_id" value="0">
              <input type="hidden" name="return_tab" value="branches">
              <button type="submit" class="btn btn-outline">View All Branches (HQ)</button>
            </form>
          <?php endif; ?>
          <a href="print.php?doc=branches" target="_blank" rel="noopener" class="btn btn-outline">Print Report</a>
          <a href="index.php?export=csv&type=branches" class="btn btn-gold">Export CSV</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=branches&sub=overview" class="<?= $sub === 'overview' ? 'active' : '' ?>">Executive Overview</a>
      <?php if ($isSuperAdmin): ?>
        <a href="index.php?tab=branches&sub=manage" class="<?= $sub === 'manage' ? 'active' : '' ?>">Manage Branches (<?= e(count($branches)) ?>)</a>
        <a href="index.php?tab=branches&sub=transfers" class="<?= $sub === 'transfers' ? 'active' : '' ?>">Student Transfers</a>
        <a href="index.php?tab=branches&sub=assignments" class="<?= $sub === 'assignments' ? 'active' : '' ?>">Staff Assignments</a>
      <?php endif; ?>
    </div>

    <?php if ($sub === 'overview'): ?>
      <div class="kpi-grid">
        <div class="card kpi-card">
          <div class="kpi-label">Active Campuses</div>
          <div class="kpi-value"><?= e($activeBranchesCount) ?> / <?= e(count($branches)) ?></div>
          <div class="kpi-sub">Current view: <?= e(branch_name($activeBranchId)) ?></div>
        </div>
        <div class="card kpi-card">
          <div class="kpi-label">Total Active Students</div>
          <div class="kpi-value"><?= e($totActive) ?></div>
          <div class="kpi-sub"><?= e($totStudents) ?> total across network</div>
        </div>
        <div class="card kpi-card">
          <div class="kpi-label">Network Revenue (<?= e($month) ?>)</div>
          <div class="kpi-value text-green"><?= e(fmt_rs($totIncome)) ?></div>
          <div class="kpi-sub">Expenses: <?= e(fmt_rs($totExpense)) ?> · Net: <?= e(fmt_rs($totIncome - $totExpense)) ?></div>
        </div>
        <div class="card kpi-card">
          <div class="kpi-label">Network Receivables</div>
          <div class="kpi-value text-amber"><?= e(fmt_rs($totArrears)) ?></div>
          <div class="kpi-sub"><?= e($trfThisMonth) ?> transfer(s) this month</div>
        </div>
      </div>

      <div class="card">
        <div class="card-head">
          <h2>Branch-by-Branch Performance (<?= e($month) ?>)</h2>
          <a href="index.php?tab=branches&sub=manage" class="link-sm">+ Add / Edit Branch</a>
        </div>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Campus</th>
                <th>Manager</th>
                <th class="num">Students</th>
                <th class="num">Open Leads</th>
                <th class="num">Income</th>
                <th class="num">Expense</th>
                <th class="num">Net</th>
                <th class="num">Arrears</th>
                <th style="min-width:150px">Monthly Target</th>
                <th class="num">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($branches as $b):
                $bid = (int) $b['id'];
                $st = $stats[$bid];
                $isCurrent = $activeBranchId === $bid;
              ?>
                <tr>
                  <td>
                    <div style="font-weight:700">
                      <?= e($b['name']) ?>
                      <?php if ((int) $b['is_head_office'] === 1): ?>
                        <span class="tag tag-gold">HQ</span>
                      <?php endif; ?>
                      <?php if (($b['status'] ?? 'Active') !== 'Active'): ?>
                        <span class="tag tag-red">Inactive</span>
                      <?php endif; ?>
                    </div>
                    <div class="xs muted mono"><?= e($b['branch_code']) ?><?= $b['city'] ? ' · ' . e($b['city']) : '' ?></div>
                  </td>
                  <td>
                    <div><?= e($b['manager_name'] ?: '—') ?></div>
                    <div class="xs muted"><?= e($st['staff']) ?> staff acct(s)</div>
                  </td>
                  <td class="num"><strong><?= e($st['active_students']) ?></strong> <span class="xs muted">/ <?= e($st['all_students']) ?></span></td>
                  <td class="num"><?= e($st['leads']) ?></td>
                  <td class="num text-green"><?= e(fmt_rs($st['income'])) ?></td>
                  <td class="num text-red"><?= e(fmt_rs($st['expense'])) ?></td>
                  <td class="num <?= $st['net'] >= 0 ? 'text-navy' : 'text-red' ?>"><strong><?= e(fmt_rs($st['net'])) ?></strong></td>
                  <td class="num text-amber"><?= e(fmt_rs($st['arrears'])) ?></td>
                  <td>
                    <?php if ($st['target'] > 0): ?>
                      <div class="row-between xs" style="margin-bottom:4px">
                        <span><?= e($st['target_pct']) ?>%</span>
                        <span class="muted"><?= e(fmt_rs($st['target'])) ?></span>
                      </div>
                      <div class="prog-track"><div class="prog-fill" style="width:<?= e($st['target_pct']) ?>%"></div></div>
                    <?php else: ?>
                      <span class="xs muted">No target set</span>
                    <?php endif; ?>
                  </td>
                  <td class="num">
                    <?php if ($isSuperAdmin): ?>
                      <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="switch_branch">
                        <input type="hidden" name="branch_id" value="<?= e($bid) ?>">
                        <input type="hidden" name="return_tab" value="dashboard">
                        <button type="submit" class="btn btn-xs <?= $isCurrent ? 'btn-gold' : 'btn-primary' ?>">
                          <?= $isCurrent ? 'Active View' : 'Enter Branch' ?>
                        </button>
                      </form>
                    <?php else: ?>
                      <span class="xs muted"><?= $isCurrent ? 'Your Branch' : 'Read-only' ?></span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="grid-2">
        <div class="card">
          <h2>Revenue Share by Campus</h2>
          <?php if ($totIncome <= 0): ?>
            <p class="muted sm">No income transactions logged this month yet.</p>
          <?php else: ?>
            <div class="stack-sm">
              <?php foreach ($branches as $b):
                $bid = (int) $b['id'];
                $share = round(($stats[$bid]['income'] / $totIncome) * 100, 1);
              ?>
                <div>
                  <div class="row-between sm" style="margin-bottom:4px">
                    <span><strong><?= e($b['name']) ?></strong> <span class="xs muted">(<?= e($b['branch_code']) ?>)</span></span>
                    <span class="mono"><?= e(fmt_rs($stats[$bid]['income'])) ?> · <?= e($share) ?>%</span>
                  </div>
                  <div class="prog-track"><div class="prog-fill" style="width:<?= e(min(100, $share)) ?>%"></div></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <div class="card">
          <h2>Quick Branch Setup Tips</h2>
          <ul class="sm muted" style="margin:0;padding-left:18px;display:flex;flex-direction:column;gap:7px">
            <li>Use the <strong>Active Campus switcher</strong> in the left sidebar anytime to filter Dashboard KPIs and auto-tag new enrollments, inquiries, and transactions.</li>
            <li>Keep <strong>All Branches (HQ)</strong> selected for network-wide consolidated cashflow and executive comparisons.</li>
            <li>Teachers and students are automatically locked to their assigned branch for strict data isolation.</li>
            <li>Moving a student? Use <strong>Student Transfers</strong> to atomically migrate their enrollment, login, and generate a printable Transfer Certificate.</li>
          </ul>
        </div>
      </div>

    <?php elseif ($sub === 'manage'):
      $editId = (int) ($_GET['edit'] ?? 0);
      $editing = $editId > 0 ? get_branch($editId) : null;
      $editingMgr = $editing ? branch_manager_for_branch((int) $editing['id']) : null;
    ?>
      <div class="card" id="branch-form">
        <h2><?= $editing ? 'Edit Branch: ' . e($editing['name']) : 'Add New Branch Campus' ?></h2>
        <form method="post" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_branch">
          <input type="hidden" name="id" value="<?= e($editing['id'] ?? 0) ?>">
          <label>Branch Code *
            <input type="text" name="branch_code" required maxlength="30" placeholder="e.g. BR-03" value="<?= e($editing['branch_code'] ?? '') ?>">
          </label>
          <label>Campus Name *
            <input type="text" name="name" required maxlength="150" placeholder="e.g. Gulberg Campus" value="<?= e($editing['name'] ?? '') ?>">
          </label>
          <label>City
            <input type="text" name="city" maxlength="80" placeholder="e.g. Bannu" value="<?= e($editing['city'] ?? '') ?>">
          </label>
          <label>Campus Manager
            <input type="text" name="manager_name" maxlength="120" placeholder="e.g. Sir Ahmed" value="<?= e($editing['manager_name'] ?? '') ?>">
          </label>
          <label>Phone
            <input type="text" name="phone" maxlength="40" placeholder="0300-0000000" value="<?= e($editing['phone'] ?? '') ?>">
          </label>
          <label>Email
            <input type="email" name="email" maxlength="140" placeholder="campus@charaghacademy.edu.pk" value="<?= e($editing['email'] ?? '') ?>">
          </label>
          <label class="span-2">Street Address
            <input type="text" name="address" maxlength="255" placeholder="Full campus address" value="<?= e($editing['address'] ?? '') ?>">
          </label>
          <label>Monthly Revenue Target (Rs.)
            <input type="number" name="monthly_target_revenue" min="0" step="100" value="<?= e($editing['monthly_target_revenue'] ?? 150000) ?>">
          </label>
          <label class="span-2">Opening Hours
            <input type="text" name="opening_hours" maxlength="120" value="<?= e($editing['opening_hours'] ?? 'Mon–Sat · 8:00 AM – 6:00 PM') ?>">
          </label>
          <label>Status
            <select name="status">
              <option value="Active" <?= ($editing['status'] ?? 'Active') === 'Active' ? 'selected' : '' ?>>Active</option>
              <option value="Inactive" <?= ($editing['status'] ?? '') === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
          </label>
          <label class="span-full">Notes
            <input type="text" name="notes" placeholder="Optional facilities, labs, or shift focus" value="<?= e($editing['notes'] ?? '') ?>">
          </label>
          <div class="span-full" style="border-top:1px solid var(--border);padding-top:12px;margin-top:4px">
            <strong class="sm">Branch Portal Login Account (CMS Login)</strong>
            <div class="xs muted" style="margin-top:2px">
              <?php if ($editing && $editingMgr): ?>
                Current branch login: <span class="mono"><strong>@<?= e($editingMgr['username']) ?></strong></span> — leave password blank to keep current password, or enter a new password (min 6 chars) to reset it.
              <?php elseif ($editing): ?>
                No branch manager login assigned yet. Enter both username and password below to create one for this branch.
              <?php else: ?>
                Create a separate login for this branch manager. They will sign in via <strong>CMS Login</strong> and only see this branch's students, fees &amp; staff.
              <?php endif; ?>
            </div>
          </div>
          <label>Manager Username<?= $editing && $editingMgr ? ' (linked)' : '' ?>
            <input type="text" name="manager_username" maxlength="50" autocomplete="off"
                   placeholder="e.g. gulberg_mgr"
                   value="<?= $editing && $editingMgr ? e($editingMgr['username']) : '' ?>"
                   <?= $editing && $editingMgr ? 'readonly style="background:#f3f4f6"' : '' ?>>
          </label>
          <label><?= $editing && $editingMgr ? 'Reset Password (optional)' : 'Manager Password' ?>
            <input type="password" name="manager_password" minlength="6" autocomplete="new-password"
                   placeholder="<?= $editing && $editingMgr ? 'Leave blank to keep current' : 'Min 6 characters' ?>">
          </label>
          <div class="span-full row-end">
            <?php if ($editing): ?>
              <a href="index.php?tab=branches&sub=manage" class="btn btn-outline">Cancel</a>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editing ? 'Update Branch' : 'Create Branch' ?></button>
          </div>
        </form>
      </div>

      <div class="card">
        <h2>All Registered Branches</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Code</th>
                <th>Name &amp; Address</th>
                <th>Contact</th>
                <th>Manager</th>
                <th class="num">Students</th>
                <th class="num">Target / Mo</th>
                <th>Status</th>
                <th class="num">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($branches as $b):
                $bid = (int) $b['id'];
                $isHq = (int) ($b['is_head_office'] ?? 0) === 1;
              ?>
                <tr>
                  <td class="mono"><strong><?= e($b['branch_code']) ?></strong></td>
                  <td>
                    <div style="font-weight:700"><?= e($b['name']) ?> <?= $isHq ? '<span class="tag tag-gold">HQ</span>' : '' ?></div>
                    <div class="xs muted"><?= e(trim(($b['address'] ?? '') . ($b['city'] ? ', ' . $b['city'] : ''), ', ')) ?: '—' ?></div>
                  </td>
                  <td class="sm">
                    <div><?= e($b['phone'] ?: '—') ?></div>
                    <div class="xs muted"><?= e($b['email'] ?: '') ?></div>
                  </td>
                  <?php $mgrAcct = branch_manager_for_branch($bid); ?>
                  <td>
                    <div><?= e($b['manager_name'] ?: '—') ?></div>
                    <?php if ($mgrAcct): ?>
                      <div class="xs mono muted">@<?= e($mgrAcct['username']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="num"><?= e($stats[$bid]['all_students']) ?></td>
                  <td class="num"><?= e(fmt_rs($b['monthly_target_revenue'] ?? 0)) ?></td>
                  <td>
                    <span class="tag <?= ($b['status'] ?? 'Active') === 'Active' ? 'tag-green' : 'tag-red' ?>">
                      <?= e($b['status'] ?? 'Active') ?>
                    </span>
                  </td>
                  <td class="num">
                    <div class="actions-cell">
                      <a href="index.php?tab=branches&sub=manage&edit=<?= e($bid) ?>#branch-form" class="btn btn-xs btn-outline">Edit</a>
                      <?php if (!$isHq): ?>
                        <form method="post" class="inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="set_head_office">
                          <input type="hidden" name="id" value="<?= e($bid) ?>">
                          <button type="submit" class="btn btn-xs btn-outline">Set HQ</button>
                        </form>
                        <form method="post" class="inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_branch_status">
                          <input type="hidden" name="id" value="<?= e($bid) ?>">
                          <button type="submit" class="btn btn-xs btn-outline"><?= ($b['status'] ?? 'Active') === 'Active' ? 'Disable' : 'Enable' ?></button>
                        </form>
                        <form method="post" class="inline" onsubmit="return confirm(<?= e(json_encode('Delete branch ' . $b['name'] . '? Only empty branches can be deleted.')) ?>);">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_branch">
                          <input type="hidden" name="id" value="<?= e($bid) ?>">
                          <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($sub === 'transfers'):
      $allStudents = $pdo->query('SELECT id, name, category, branch_id, status FROM students ORDER BY name ASC')->fetchAll();
      $activeBranchesList = all_branches(true);
      $history = $pdo->query(
          'SELECT t.*, s.name AS student_name, s.category AS course
           FROM branch_transfers t
           LEFT JOIN students s ON s.id = t.student_id
           ORDER BY t.id DESC LIMIT 100'
      )->fetchAll();
    ?>
      <div class="card">
        <h2>Transfer Student Between Branches</h2>
        <?php if (count($activeBranchesList) < 2): ?>
          <p class="muted sm">Create at least two active branches first under <a href="index.php?tab=branches&sub=manage" class="link-sm">Manage Branches</a> to transfer students between campuses.</p>
        <?php else: ?>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="transfer_student_branch">
            <label class="span-2">Select Student *
              <select name="student_id" required>
                <option value="">Choose student...</option>
                <?php foreach ($allStudents as $st): ?>
                  <option value="<?= e($st['id']) ?>">
                    #<?= e($st['id']) ?> — <?= e($st['name']) ?> (<?= e($st['category']) ?>) · Currently: <?= e(branch_name((int) ($st['branch_id'] ?? 1))) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Destination Branch *
              <select name="to_branch_id" required>
                <option value="">Choose target branch...</option>
                <?php foreach ($activeBranchesList as $b): ?>
                  <option value="<?= e($b['id']) ?>"><?= e($b['branch_code']) ?> — <?= e($b['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Transfer Date
              <input type="date" name="transfer_date" value="<?= e(today_iso()) ?>">
            </label>
            <label class="span-2">Reason for Transfer
              <input type="text" name="reason" placeholder="e.g. Family relocation, preferred evening schedule">
            </label>
            <label class="span-full">Administrative Note
              <input type="text" name="note" placeholder="Optional handover note for receiving campus manager">
            </label>
            <div class="span-full row-end">
              <button type="submit" class="btn btn-primary">Execute Atomic Transfer</button>
            </div>
          </form>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2>Transfer History</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Transfer #</th>
                <th>Date</th>
                <th>Student</th>
                <th>From Campus</th>
                <th>To Campus</th>
                <th>Reason</th>
                <th>Processed By</th>
                <th class="num">Slip</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$history): ?>
                <tr><td colspan="8" class="muted">No inter-branch transfers recorded yet.</td></tr>
              <?php else: foreach ($history as $h): ?>
                <tr>
                  <td class="mono"><strong><?= e($h['transfer_no']) ?></strong></td>
                  <td class="mono"><?= e($h['transfer_date']) ?></td>
                  <td>
                    <div style="font-weight:700"><?= e($h['student_name'] ?: '#' . $h['student_id']) ?></div>
                    <div class="xs muted"><?= e($h['course'] ?? '') ?></div>
                  </td>
                  <td><?= e(branch_name((int) $h['from_branch_id'])) ?></td>
                  <td><strong><?= e(branch_name((int) $h['to_branch_id'])) ?></strong></td>
                  <td class="sm"><?= e($h['reason'] ?: '—') ?></td>
                  <td class="sm muted"><?= e($h['transferred_by']) ?></td>
                  <td class="num">
                    <a href="print.php?doc=transfer&id=<?= e($h['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Print Slip</a>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php else:
      $staffUsers = $pdo->query("SELECT id, username, name, role, category, active, branch_id FROM users WHERE role != 'student' ORDER BY role ASC, name ASC")->fetchAll();
    ?>
      <div class="card">
        <h2>Staff &amp; Account Branch Assignments</h2>
        <p class="sm muted" style="margin-top:0">Teachers are strictly scoped to their assigned campus. Administrators can always view all branches or switch into any single branch from the sidebar.</p>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Account</th>
                <th>Role</th>
                <th>Department / Course</th>
                <th>Status</th>
                <th>Assigned Branch</th>
                <th class="num">Update</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($staffUsers as $su): ?>
                <tr>
                  <td>
                    <div style="font-weight:700"><?= e($su['name']) ?></div>
                    <div class="xs muted mono">@<?= e($su['username']) ?></div>
                  </td>
                  <td><span class="tag <?= $su['role'] === 'super_admin' ? 'tag-gold' : 'tag-navy' ?>"><?= e(role_label((string) $su['role'])) ?></span></td>
                  <td><?= e($su['category'] ?: 'All / Admin') ?></td>
                  <td><span class="tag <?= (int) $su['active'] === 1 ? 'tag-green' : 'tag-red' ?>"><?= (int) $su['active'] === 1 ? 'Active' : 'Disabled' ?></span></td>
                  <td colspan="2">
                    <form method="post" class="inline-adjust" style="justify-content:space-between">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="assign_user_branch">
                      <input type="hidden" name="user_id" value="<?= e($su['id']) ?>">
                      <select name="branch_id" style="max-width:240px">
                        <?php foreach ($branches as $b): ?>
                          <option value="<?= e($b['id']) ?>" <?= (int) ($su['branch_id'] ?? 1) === (int) $b['id'] ? 'selected' : '' ?>>
                            <?= e($b['branch_code']) ?> — <?= e($b['name']) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit" class="btn btn-xs btn-primary">Save</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif;
}
