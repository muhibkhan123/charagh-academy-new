<?php
declare(strict_types=1);

function render_gate_passes(array $user): void
{
    $pdo = db();
    $canWrite = has_perm($user, 'attendanceWrite');
    $settings = get_settings();
    $bScope = branch_scope_sql($user);
    $bgScope = branch_scope_sql($user, 'g');
    $stStmt = $pdo->prepare("SELECT id, name, fname, category, phone, guardian_phone FROM students WHERE status = 'Active'{$bScope['sql']} ORDER BY name ASC");
    $stStmt->execute($bScope['params']);
    $students = $stStmt->fetchAll();
    $gpStmt = $pdo->prepare(
        "SELECT g.*, s.name AS student_name, s.category AS course, s.guardian_phone, s.phone AS student_phone
         FROM gate_passes g
         LEFT JOIN students s ON s.id = g.student_id
         WHERE 1=1{$bgScope['sql']}
         ORDER BY g.id DESC LIMIT 120"
    );
    $gpStmt->execute($bgScope['params']);
    $passes = $gpStmt->fetchAll();
    $openCnt = count(array_filter($passes, fn($p) => $p['status'] === 'Open'));
    $todayCnt = count(array_filter($passes, fn($p) => $p['issued_date'] === today_iso()));
    ?>
    <div class="page-head">
      <div>
        <h1>Gate Passes &amp; Campus Exit Log</h1>
        <p class="muted">Issue early-leave, medical &amp; visitor passes with guardian WhatsApp alerts and printable slips</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=gate_passes" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Currently Out (Open)</div><div class="kpi-value text-amber"><?= e($openCnt) ?></div><div class="kpi-sub">Active unreturned passes</div></div>
      <div class="card kpi-card"><div class="kpi-label">Issued Today</div><div class="kpi-value text-navy"><?= e($todayCnt) ?></div><div class="kpi-sub"><?= e(today_iso()) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Total Logged</div><div class="kpi-value"><?= e(count($passes)) ?></div><div class="kpi-sub">Latest 120 pass entries</div></div>
    </div>

    <?php if ($canWrite): ?>
      <div class="card">
        <h2>Issue New Gate Pass</h2>
        <form method="post" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="issue_gate_pass">
          <label>Student *
            <select name="student_id" required>
              <option value="">— Select Student —</option>
              <?php foreach ($students as $st): ?>
                <option value="<?= e($st['id']) ?>">#<?= e($st['id']) ?> <?= e($st['name']) ?> (<?= e($st['category']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Pass Type
            <select name="pass_type">
              <?php foreach (['Early Leave', 'Medical', 'Late Entry', 'Errand', 'Visitor'] as $pt): ?>
                <option value="<?= e($pt) ?>"><?= e($pt) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Date<input type="date" name="issued_date" value="<?= e(today_iso()) ?>"></label>
          <label>Exit Time<input type="time" name="out_time" value="<?= e(date('H:i')) ?>"></label>
          <label>Expected Return (optional)<input type="time" name="expected_return"></label>
          <label>Reason *<input type="text" name="reason" required placeholder="Family appointment / medical visit"></label>
          <label class="radio-opt span-full"><input type="checkbox" name="guardian_notified" value="1"> <span>Guardian informed / confirmed by phone or WhatsApp</span></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Issue Gate Pass</button></div>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <h2>Pass Register</h2>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Pass #</th><th>Student</th><th>Type</th><th>Date &amp; Time</th><th>Reason</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$passes): ?>
              <tr><td colspan="7" class="muted center">No gate passes issued yet.</td></tr>
            <?php else: foreach ($passes as $g):
              $tag = $g['status'] === 'Open' ? 'tag-gold' : ($g['status'] === 'Returned' ? 'tag-green' : 'tag-slate');
              $wa = wa_link($g['guardian_phone'] ?: $g['student_phone'], "Assalam-o-Alaikum, {$settings['name']} issued gate pass {$g['pass_no']} ({$g['pass_type']}) for {$g['student_name']} on {$g['issued_date']} at {$g['out_time']}. Reason: {$g['reason']}.");
            ?>
              <tr>
                <td class="mono xs"><strong><?= e($g['pass_no']) ?></strong><div class="muted"><?= e($g['approved_by']) ?></div></td>
                <td><a href="index.php?tab=student_view&id=<?= e($g['student_id']) ?>" class="link-sm"><?= e($g['student_name'] ?: '#' . $g['student_id']) ?></a><div class="xs muted"><?= e($g['course'] ?? '') ?></div></td>
                <td><span class="tag tag-navy"><?= e($g['pass_type']) ?></span><?php if ((int) $g['guardian_notified'] === 1): ?><div class="xs text-green">Guardian notified</div><?php endif; ?></td>
                <td class="mono xs"><?= e($g['issued_date']) ?><br>Out: <?= e($g['out_time'] ?: '—') ?><?php if ($g['actual_return'] !== ''): ?><br>In: <?= e($g['actual_return']) ?><?php elseif ($g['expected_return'] !== ''): ?><br>Due: <?= e($g['expected_return']) ?><?php endif; ?></td>
                <td class="sm"><?= e($g['reason']) ?></td>
                <td><span class="tag <?= $tag ?>"><?= e($g['status']) ?></span></td>
                <td class="num">
                  <div class="actions-cell">
                    <a href="print.php?doc=gatepass&id=<?= e($g['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Print Slip</a>
                    <?php if ($wa !== ''): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-xs btn-gold">WhatsApp</a><?php endif; ?>
                    <?php if ($canWrite): ?>
                      <?php if ($g['status'] === 'Open'): ?>
                        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="update_gate_pass_status"><input type="hidden" name="id" value="<?= e($g['id']) ?>"><input type="hidden" name="status" value="Returned"><button type="submit" class="btn btn-xs btn-primary">Returned</button></form>
                      <?php endif; ?>
                      <form method="post" class="inline" data-confirm="Delete gate pass <?= e($g['pass_no']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_gate_pass"><input type="hidden" name="id" value="<?= e($g['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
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

function render_transport(array $user): void
{
    $pdo = db();
    $canWrite = has_perm($user, 'studentsWrite');
    $sub = (string) ($_GET['sub'] ?? 'routes');
    if (!in_array($sub, ['routes', 'allocations'], true)) {
        $sub = 'routes';
    }
    $bScope = branch_scope_sql($user);
    $brScope = branch_scope_sql($user, 'r');
    $rtStmt = $pdo->prepare("SELECT * FROM transport_routes WHERE 1=1{$bScope['sql']} ORDER BY active DESC, route_name ASC");
    $rtStmt->execute($bScope['params']);
    $routes = $rtStmt->fetchAll();
    $alStmt = $pdo->prepare(
        "SELECT a.*, r.route_name, r.vehicle_no, s.name AS student_name, s.category AS course, s.phone
         FROM transport_allocations a
         JOIN transport_routes r ON r.id = a.route_id
         LEFT JOIN students s ON s.id = a.student_id
         WHERE 1=1{$brScope['sql']}
         ORDER BY a.status ASC, a.id DESC"
    );
    $alStmt->execute($brScope['params']);
    $allocs = $alStmt->fetchAll();
    $seatMap = [];
    $monthlyRev = 0.0;
    $activeSeats = 0;
    foreach ($allocs as $a) {
        if ($a['status'] === 'Active') {
            $rid = (int) $a['route_id'];
            $seatMap[$rid] = ($seatMap[$rid] ?? 0) + 1;
            $monthlyRev += (float) $a['monthly_fee'];
            $activeSeats++;
        }
    }
    $totalCap = 0;
    foreach ($routes as $r) {
        if ((int) $r['active'] === 1) $totalCap += (int) $r['capacity'];
    }
    $editId = (int) ($_GET['edit'] ?? 0);
    $editRoute = null;
    if ($editId > 0) {
        foreach ($routes as $r) { if ((int) $r['id'] === $editId) { $editRoute = $r; break; } }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Transport Routes &amp; Fleet</h1>
        <p class="muted">Manage academy vans, drivers, seat capacity, student allocations, and printable manifests</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=transport" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Active Routes</div><div class="kpi-value"><?= e(count(array_filter($routes, fn($r) => (int) $r['active'] === 1))) ?></div><div class="kpi-sub"><?= e(count($routes)) ?> total routes</div></div>
      <div class="card kpi-card"><div class="kpi-label">Seats Filled</div><div class="kpi-value text-navy"><?= e($activeSeats) ?> / <?= e($totalCap) ?></div><div class="kpi-sub"><?= e(max(0, $totalCap - $activeSeats)) ?> seats available</div></div>
      <div class="card kpi-card"><div class="kpi-label">Monthly Transport Billing</div><div class="kpi-value text-green"><?= e(fmt_rs($monthlyRev)) ?></div><div class="kpi-sub">Active route allocations</div></div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=transport&sub=routes" class="<?= $sub === 'routes' ? 'active' : '' ?>">Routes &amp; Vehicles</a>
      <a href="index.php?tab=transport&sub=allocations" class="<?= $sub === 'allocations' ? 'active' : '' ?>">Student Seats (<?= e($activeSeats) ?>)</a>
    </div>

    <?php if ($sub === 'routes'): ?>
      <?php if ($canWrite): ?>
        <div class="card">
          <h2><?= $editRoute ? 'Edit Transport Route' : 'Add Transport Route' ?></h2>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_transport_route">
            <input type="hidden" name="id" value="<?= e((int) ($editRoute['id'] ?? 0)) ?>">
            <label>Route Name *<input type="text" name="route_name" required value="<?= e($editRoute['route_name'] ?? '') ?>" placeholder="Route C — University Road"></label>
            <label>Vehicle No<input type="text" name="vehicle_no" value="<?= e($editRoute['vehicle_no'] ?? '') ?>" placeholder="BNA-402"></label>
            <label>Departure Time<input type="time" name="departure_time" value="<?= e($editRoute['departure_time'] ?? '08:00') ?>"></label>
            <label>Driver Name<input type="text" name="driver_name" value="<?= e($editRoute['driver_name'] ?? '') ?>"></label>
            <label>Driver Phone<input type="text" name="driver_phone" value="<?= e($editRoute['driver_phone'] ?? '') ?>"></label>
            <label>Monthly Fee (Rs.)<input type="number" name="monthly_fee" min="0" step="100" value="<?= e((float) ($editRoute['monthly_fee'] ?? 2500)) ?>"></label>
            <label>Seat Capacity<input type="number" name="capacity" min="1" max="100" value="<?= e((int) ($editRoute['capacity'] ?? 18)) ?>"></label>
            <label class="span-2">Major Stops<input type="text" name="stops" value="<?= e($editRoute['stops'] ?? '') ?>" placeholder="Town Hall, Main Chowk, Railway Road, Campus"></label>
            <label class="radio-opt span-full"><input type="checkbox" name="active" value="1" <?= !isset($editRoute) || (int) $editRoute['active'] === 1 ? 'checked' : '' ?>> <span>Route active for allocations</span></label>
            <div class="span-full row-end">
              <?php if ($editRoute): ?><a href="index.php?tab=transport" class="btn btn-outline">Cancel</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editRoute ? 'Update Route' : 'Save Route' ?></button>
            </div>
          </form>
        </div>
      <?php endif; ?>

      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Route &amp; Stops</th><th>Vehicle &amp; Driver</th><th>Departs</th><th class="num">Fee / Mo</th><th>Seats</th><th>Status</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$routes): ?>
                <tr><td colspan="7" class="muted center">No transport routes configured.</td></tr>
              <?php else: foreach ($routes as $r):
                $used = (int) ($seatMap[(int) $r['id']] ?? 0);
                $cap = max(1, (int) $r['capacity']);
                $pct = min(100, (int) round(($used / $cap) * 100));
              ?>
                <tr>
                  <td><strong><?= e($r['route_name']) ?></strong><div class="xs muted"><?= e($r['stops'] ?: '—') ?></div></td>
                  <td class="sm"><?= e($r['vehicle_no'] ?: '—') ?><div class="xs muted"><?= e($r['driver_name'] ?: '—') ?><?= $r['driver_phone'] ? ' · ' . e($r['driver_phone']) : '' ?></div></td>
                  <td class="mono xs"><?= e($r['departure_time']) ?></td>
                  <td class="num"><?= e(fmt_rs($r['monthly_fee'])) ?></td>
                  <td style="min-width:120px">
                    <div class="xs" style="display:flex;justify-content:space-between;margin-bottom:4px"><span><strong><?= e($used) ?></strong>/<?= e($cap) ?></span><span><?= e($pct) ?>%</span></div>
                    <div class="prog-track"><div class="prog-fill" style="width:<?= e($pct) ?>%"></div></div>
                  </td>
                  <td><span class="tag <?= (int) $r['active'] === 1 ? 'tag-green' : 'tag-slate' ?>"><?= (int) $r['active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                  <td class="num">
                    <div class="actions-cell">
                      <a href="print.php?doc=transport&id=<?= e($r['id']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Manifest</a>
                      <?php if ($canWrite): ?>
                        <a href="index.php?tab=transport&edit=<?= e($r['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                        <form method="post" class="inline" data-confirm="Delete route <?= e($r['route_name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_transport_route"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php else: ?>
      <?php if ($canWrite):
        $stuStmt = $pdo->prepare("SELECT id, name, category FROM students WHERE status = 'Active'{$bScope['sql']} ORDER BY name ASC");
        $stuStmt->execute($bScope['params']);
        $students = $stuStmt->fetchAll();
        $activeRoutes = array_filter($routes, fn($r) => (int) $r['active'] === 1);
      ?>
        <div class="card">
          <h2>Assign Student Seat</h2>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign_transport">
            <label>Student *
              <select name="student_id" required>
                <option value="">— Select Student —</option>
                <?php foreach ($students as $st): ?>
                  <option value="<?= e($st['id']) ?>">#<?= e($st['id']) ?> <?= e($st['name']) ?> (<?= e($st['category']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Route *
              <select name="route_id" required>
                <option value="">— Select Route —</option>
                <?php foreach ($activeRoutes as $r): ?>
                  <option value="<?= e($r['id']) ?>"><?= e($r['route_name']) ?> (<?= e((int) ($seatMap[(int) $r['id']] ?? 0)) ?>/<?= e($r['capacity']) ?> · <?= e(fmt_rs($r['monthly_fee'])) ?>)</option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Pickup Stop<input type="text" name="stop_name" placeholder="Main Chowk"></label>
            <label>Custom Fee / Mo (optional)<input type="number" name="monthly_fee" min="0" step="100" placeholder="Leave blank for default"></label>
            <label class="span-2">Note<input type="text" name="note" placeholder="Morning pick-up only, etc."></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-primary">Assign Seat</button></div>
          </form>
        </div>
      <?php endif; ?>

      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Student</th><th>Route</th><th>Stop</th><th class="num">Fee / Mo</th><th>Start</th><th>Status</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$allocs): ?>
                <tr><td colspan="7" class="muted center">No student seats allocated yet.</td></tr>
              <?php else: foreach ($allocs as $a): ?>
                <tr>
                  <td><a href="index.php?tab=student_view&id=<?= e($a['student_id']) ?>" class="link-sm"><?= e($a['student_name'] ?: '#' . $a['student_id']) ?></a><div class="xs muted"><?= e($a['course'] ?? '') ?></div></td>
                  <td class="sm"><strong><?= e($a['route_name'] ?: '—') ?></strong><div class="xs muted"><?= e($a['vehicle_no'] ?? '') ?></div></td>
                  <td class="sm"><?= e($a['stop_name'] ?: '—') ?></td>
                  <td class="num"><?= e(fmt_rs($a['monthly_fee'])) ?></td>
                  <td class="mono xs"><?= e($a['start_date']) ?></td>
                  <td><span class="tag <?= $a['status'] === 'Active' ? 'tag-green' : 'tag-slate' ?>"><?= e($a['status']) ?></span></td>
                  <td class="num">
                    <?php if ($canWrite && $a['status'] === 'Active'): ?>
                      <form method="post" class="inline" data-confirm="Release this transport seat?"><?= csrf_field() ?><input type="hidden" name="action" value="release_transport"><input type="hidden" name="id" value="<?= e($a['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Release</button></form>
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

function render_syllabus(array $user): void
{
    $pdo = db();
    $canWrite = has_perm($user, 'assignmentsWrite');
    $courses = $pdo->query('SELECT name FROM courses ORDER BY name ASC')->fetchAll(PDO::FETCH_COLUMN);
    $courseFilter = trim((string) ($_GET['course'] ?? ''));

    $allUnits = $pdo->query('SELECT * FROM syllabus_units ORDER BY course ASC, unit_no ASC')->fetchAll();
    $byCourse = [];
    foreach ($allUnits as $u) {
        $c = (string) $u['course'];
        if (!isset($byCourse[$c])) $byCourse[$c] = ['total' => 0, 'done' => 0, 'hours' => 0.0];
        $byCourse[$c]['total']++;
        $byCourse[$c]['hours'] += (float) $u['planned_hours'];
        if ($u['status'] === 'Completed') $byCourse[$c]['done']++;
    }
    $units = $courseFilter !== ''
        ? array_values(array_filter($allUnits, fn($u) => $u['course'] === $courseFilter))
        : $allUnits;

    $editId = (int) ($_GET['edit'] ?? 0);
    $editUnit = null;
    if ($editId > 0) {
        foreach ($allUnits as $u) { if ((int) $u['id'] === $editId) { $editUnit = $u; break; } }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Syllabus &amp; Lesson Plan Tracker</h1>
        <p class="muted">Monitor unit-by-unit course completion, planned teaching hours, and faculty pacing</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=syllabus" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <?php if (!$byCourse): ?>
        <div class="card kpi-card"><div class="kpi-label">Syllabus Units</div><div class="kpi-value">0</div><div class="kpi-sub">Add units below to track pacing</div></div>
      <?php else: foreach ($byCourse as $cName => $stat):
        $pct = $stat['total'] > 0 ? round(($stat['done'] / $stat['total']) * 100) : 0;
      ?>
        <div class="card kpi-card">
          <div class="kpi-label"><?= e($cName) ?></div>
          <div class="kpi-value text-navy"><?= e($pct) ?>%</div>
          <div class="prog-track" style="margin:6px 0"><div class="prog-fill" style="width:<?= e($pct) ?>%"></div></div>
          <div class="kpi-sub"><?= e($stat['done']) ?>/<?= e($stat['total']) ?> units · <?= e($stat['hours']) ?> hrs</div>
        </div>
      <?php endforeach; endif; ?>
    </div>

    <?php if ($canWrite): ?>
      <div class="card">
        <h2><?= $editUnit ? 'Edit Syllabus Unit' : 'Add Lesson Plan Unit' ?></h2>
        <form method="post" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_syllabus_unit">
          <input type="hidden" name="id" value="<?= e((int) ($editUnit['id'] ?? 0)) ?>">
          <label>Course *
            <select name="course" required>
              <?php foreach ($courses as $c): ?>
                <option value="<?= e($c) ?>" <?= ($editUnit['course'] ?? $courseFilter) === $c ? 'selected' : '' ?>><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Unit #<input type="number" name="unit_no" min="1" value="<?= e((int) ($editUnit['unit_no'] ?? 1)) ?>"></label>
          <label>Unit Title *<input type="text" name="title" required value="<?= e($editUnit['title'] ?? '') ?>" placeholder="Database Design & SQL"></label>
          <label class="span-2">Key Topics<input type="text" name="topics" value="<?= e($editUnit['topics'] ?? '') ?>" placeholder="Normalization, joins, indexing, backup"></label>
          <label>Planned Hours<input type="number" name="planned_hours" step="0.5" min="0.5" value="<?= e((float) ($editUnit['planned_hours'] ?? 6)) ?>"></label>
          <label>Instructor<input type="text" name="instructor" value="<?= e($editUnit['instructor'] ?? '') ?>"></label>
          <label>Target Date<input type="date" name="target_date" value="<?= e($editUnit['target_date'] ?? '') ?>"></label>
          <label>Status
            <select name="status">
              <?php foreach (['Pending', 'In Progress', 'Completed'] as $st): ?>
                <option value="<?= e($st) ?>" <?= ($editUnit['status'] ?? 'Pending') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="span-full">Reference / Slides URL (https://)<input type="url" name="resources_url" value="<?= e($editUnit['resources_url'] ?? '') ?>" placeholder="https://..."></label>
          <div class="span-full row-end">
            <?php if ($editUnit): ?><a href="index.php?tab=syllabus" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editUnit ? 'Update Unit' : 'Add Unit' ?></button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="syllabus">
        <select name="course" onchange="this.form.submit()">
          <option value="">All Courses</option>
          <?php foreach ($courses as $c): ?>
            <option value="<?= e($c) ?>" <?= $courseFilter === $c ? 'selected' : '' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Course</th><th>Unit</th><th>Instructor</th><th class="num">Hours</th><th>Target</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$units): ?>
              <tr><td colspan="7" class="muted center">No syllabus units found.</td></tr>
            <?php else: foreach ($units as $u):
              $tag = $u['status'] === 'Completed' ? 'tag-green' : ($u['status'] === 'In Progress' ? 'tag-gold' : 'tag-slate');
              $resUrl = safe_url($u['resources_url'] ?? '');
            ?>
              <tr>
                <td><strong><?= e($u['course']) ?></strong></td>
                <td><strong>#<?= e($u['unit_no']) ?> <?= e($u['title']) ?></strong><div class="xs muted"><?= e($u['topics'] ?: '') ?></div><?php if ($resUrl !== ''): ?><a href="<?= e($resUrl) ?>" target="_blank" rel="noopener noreferrer" class="link-sm xs">Resource link →</a><?php endif; ?></td>
                <td class="sm"><?= e($u['instructor'] ?: '—') ?></td>
                <td class="num"><?= e((float) $u['planned_hours']) ?>h</td>
                <td class="mono xs"><?= e($u['target_date'] ?: '—') ?><?php if ($u['completed_date'] !== ''): ?><div class="text-green">Done <?= e($u['completed_date']) ?></div><?php endif; ?></td>
                <td><span class="tag <?= $tag ?>"><?= e($u['status']) ?></span></td>
                <td class="num">
                  <?php if ($canWrite): ?>
                    <div class="actions-cell">
                      <a href="index.php?tab=syllabus&edit=<?= e($u['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                      <?php if ($u['status'] !== 'Completed'): ?>
                        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="advance_syllabus_status"><input type="hidden" name="id" value="<?= e($u['id']) ?>"><input type="hidden" name="status" value="<?= $u['status'] === 'Pending' ? 'In Progress' : 'Completed' ?>"><button type="submit" class="btn btn-xs btn-gold"><?= $u['status'] === 'Pending' ? 'Start' : 'Complete' ?></button></form>
                      <?php endif; ?>
                      <form method="post" class="inline" data-confirm="Delete unit #<?= e($u['unit_no']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_syllabus_unit"><input type="hidden" name="id" value="<?= e($u['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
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

function render_store(array $user): void
{
    $pdo = db();
    $canWrite = has_perm($user, 'feesWrite');
    $sub = (string) ($_GET['sub'] ?? 'inventory');
    if (!in_array($sub, ['inventory', 'sales'], true)) {
        $sub = 'inventory';
    }
    $bScope = branch_scope_sql($user);
    $biScope = branch_scope_sql($user, 'i');
    $itStmt = $pdo->prepare("SELECT * FROM store_items WHERE 1=1{$bScope['sql']} ORDER BY category ASC, name ASC");
    $itStmt->execute($bScope['params']);
    $items = $itStmt->fetchAll();
    $slStmt = $pdo->prepare(
        "SELECT sl.*, i.name AS item_name, i.sku, s.name AS student_name
         FROM store_sales sl
         JOIN store_items i ON i.id = sl.item_id
         LEFT JOIN students s ON s.id = sl.student_id
         WHERE 1=1{$biScope['sql']}
         ORDER BY sl.id DESC LIMIT 100"
    );
    $slStmt->execute($biScope['params']);
    $sales = $slStmt->fetchAll();
    $lowStock = 0; $stockVal = 0.0; $salesTotal = 0.0;
    foreach ($items as $it) {
        if ((int) $it['stock_qty'] <= (int) $it['reorder_level']) $lowStock++;
        $stockVal += (int) $it['stock_qty'] * (float) $it['unit_price'];
    }
    foreach ($sales as $sl) { $salesTotal += (float) $sl['total_amount']; }
    $editId = (int) ($_GET['edit'] ?? 0);
    $editItem = null;
    if ($editId > 0) {
        foreach ($items as $it) { if ((int) $it['id'] === $editId) { $editItem = $it; break; } }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Campus Store &amp; Stationery</h1>
        <p class="muted">Track books, uniforms &amp; lab supplies with atomic sales, low-stock alerts, and automatic finance posting</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=store" class="btn btn-outline">Export Inventory CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Catalog Items</div><div class="kpi-value"><?= e(count($items)) ?></div><div class="kpi-sub">Active SKUs</div></div>
      <div class="card kpi-card"><div class="kpi-label">Low-Stock Alerts</div><div class="kpi-value <?= $lowStock > 0 ? 'text-red' : 'text-green' ?>"><?= e($lowStock) ?></div><div class="kpi-sub">At or below reorder level</div></div>
      <div class="card kpi-card"><div class="kpi-label">Stock Value</div><div class="kpi-value text-navy"><?= e(fmt_rs($stockVal)) ?></div><div class="kpi-sub">Retail inventory value</div></div>
      <div class="card kpi-card"><div class="kpi-label">Recent Sales</div><div class="kpi-value text-green"><?= e(fmt_rs($salesTotal)) ?></div><div class="kpi-sub">Auto-posted to Finances</div></div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=store&sub=inventory" class="<?= $sub === 'inventory' ? 'active' : '' ?>">Inventory (<?= e(count($items)) ?>)</a>
      <a href="index.php?tab=store&sub=sales" class="<?= $sub === 'sales' ? 'active' : '' ?>">Sell / Issue &amp; History (<?= e(count($sales)) ?>)</a>
    </div>

    <?php if ($sub === 'inventory'): ?>
      <?php if ($canWrite): ?>
        <div class="card">
          <h2><?= $editItem ? 'Edit Store Item' : 'Add Store Item' ?></h2>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_store_item">
            <input type="hidden" name="id" value="<?= e((int) ($editItem['id'] ?? 0)) ?>">
            <label>SKU *<input type="text" name="sku" required value="<?= e($editItem['sku'] ?? '') ?>" placeholder="TCA-BK-03"></label>
            <label>Item Name *<input type="text" name="name" required value="<?= e($editItem['name'] ?? '') ?>" placeholder="Graphic Design Workbook"></label>
            <label>Category
              <select name="category">
                <?php foreach (['Books', 'Uniform', 'Stationery', 'Lab Supplies', 'Certificates', 'Other'] as $cat): ?>
                  <option value="<?= e($cat) ?>" <?= ($editItem['category'] ?? 'Books') === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Unit Price (Rs.)<input type="number" name="unit_price" min="0" step="10" value="<?= e((float) ($editItem['unit_price'] ?? 0)) ?>"></label>
            <label>Stock Qty<input type="number" name="stock_qty" min="0" value="<?= e((int) ($editItem['stock_qty'] ?? 0)) ?>"></label>
            <label>Reorder Alert At<input type="number" name="reorder_level" min="0" value="<?= e((int) ($editItem['reorder_level'] ?? 5)) ?>"></label>
            <label class="span-full">Supplier<input type="text" name="supplier" value="<?= e($editItem['supplier'] ?? '') ?>" placeholder="Publisher / Vendor name"></label>
            <div class="span-full row-end">
              <?php if ($editItem): ?><a href="index.php?tab=store" class="btn btn-outline">Cancel</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editItem ? 'Update Item' : 'Save Item' ?></button>
            </div>
          </form>
        </div>
      <?php endif; ?>

      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>SKU</th><th>Item</th><th>Category</th><th class="num">Price</th><th class="num">In Stock</th><th>Supplier</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$items): ?>
                <tr><td colspan="7" class="muted center">No store items added yet.</td></tr>
              <?php else: foreach ($items as $it):
                $low = (int) $it['stock_qty'] <= (int) $it['reorder_level'];
              ?>
                <tr>
                  <td class="mono xs"><?= e($it['sku']) ?></td>
                  <td><strong><?= e($it['name']) ?></strong></td>
                  <td><span class="tag tag-slate"><?= e($it['category']) ?></span></td>
                  <td class="num"><?= e(fmt_rs($it['unit_price'])) ?></td>
                  <td class="num"><span class="tag <?= $low ? 'tag-red' : 'tag-green' ?>"><?= e($it['stock_qty']) ?><?= $low ? ' Low' : '' ?></span></td>
                  <td class="sm muted"><?= e($it['supplier'] ?: '—') ?></td>
                  <td class="num">
                    <?php if ($canWrite): ?>
                      <div class="actions-cell">
                        <form method="post" class="inline-adjust">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="restock_store_item">
                          <input type="hidden" name="id" value="<?= e($it['id']) ?>">
                          <input type="number" name="add_qty" min="1" value="10" style="width:58px">
                          <button type="submit" class="btn btn-xs btn-gold">+Stock</button>
                        </form>
                        <a href="index.php?tab=store&edit=<?= e($it['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                        <form method="post" class="inline" data-confirm="Delete store item <?= e($it['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_store_item"><input type="hidden" name="id" value="<?= e($it['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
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
        $stuStmt = $pdo->prepare("SELECT id, name, category FROM students WHERE status = 'Active'{$bScope['sql']} ORDER BY name ASC");
        $stuStmt->execute($bScope['params']);
        $students = $stuStmt->fetchAll();
      ?>
        <div class="card">
          <h2>Sell or Issue Item</h2>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="sell_store_item">
            <label>Item *
              <select name="item_id" required>
                <option value="">— Select Item —</option>
                <?php foreach ($items as $it): ?>
                  <option value="<?= e($it['id']) ?>"><?= e($it['name']) ?> (<?= e($it['stock_qty']) ?> left · <?= e(fmt_rs($it['unit_price'])) ?>)</option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Student (optional)
              <select name="student_id">
                <option value="">Walk-in / General</option>
                <?php foreach ($students as $st): ?>
                  <option value="<?= e($st['id']) ?>">#<?= e($st['id']) ?> <?= e($st['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Quantity *<input type="number" name="qty" min="1" value="1" required></label>
            <label>Transaction Type
              <select name="sale_type">
                <option value="Sale">Paid Sale (post to Finances)</option>
                <option value="Issue">Free Issue / Internal Use</option>
              </select>
            </label>
            <label class="span-2">Note<input type="text" name="note" placeholder="Optional receipt note"></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-primary">Record Transaction</button></div>
          </form>
        </div>
      <?php endif; ?>

      <div class="card">
        <h2>Sales &amp; Issue Log</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Receipt #</th><th>Item</th><th>Student</th><th>Type</th><th class="num">Qty</th><th class="num">Total</th><th>Date</th></tr></thead>
            <tbody>
              <?php if (!$sales): ?>
                <tr><td colspan="7" class="muted center">No store sales recorded yet.</td></tr>
              <?php else: foreach ($sales as $sl): ?>
                <tr>
                  <td class="mono xs"><?= e($sl['receipt_no']) ?><div class="muted"><?= e($sl['sold_by']) ?></div></td>
                  <td><strong><?= e($sl['item_name'] ?: 'Deleted item') ?></strong></td>
                  <td class="sm"><?= e($sl['student_name'] ?: 'Walk-in') ?></td>
                  <td><span class="tag <?= $sl['sale_type'] === 'Sale' ? 'tag-green' : 'tag-slate' ?>"><?= e($sl['sale_type']) ?></span></td>
                  <td class="num"><?= e($sl['qty']) ?></td>
                  <td class="num"><strong><?= $sl['sale_type'] === 'Sale' ? e(fmt_rs($sl['total_amount'])) : '—' ?></strong></td>
                  <td class="mono xs"><?= e($sl['sale_date']) ?></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif;
}

function render_guardian_log(array $user): void
{
    $pdo = db();
    $canWrite = has_perm($user, 'studentsWrite');
    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $stStmt = $pdo->prepare("SELECT id, name, fname, phone, guardian_phone, category FROM students WHERE status != 'Dropped'{$bScope['sql']} ORDER BY name ASC");
    $stStmt->execute($bScope['params']);
    $students = $stStmt->fetchAll();
    $topicFilter = trim((string) ($_GET['topic'] ?? ''));
    $sql = "SELECT l.*, s.name AS student_name, s.category AS course
            FROM guardian_logs l
            JOIN students s ON s.id = l.student_id
            WHERE 1=1{$bsScope['sql']}";
    $params = $bsScope['params'];
    if ($topicFilter !== '') {
        $sql .= ' AND l.topic = ?';
        $params[] = $topicFilter;
    }
    $sql .= ' ORDER BY l.id DESC LIMIT 120';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $logs = $st->fetchAll();

    $openCnt = count(array_filter($logs, fn($l) => $l['status'] === 'Open'));
    $dueFollow = count(array_filter($logs, fn($l) => $l['status'] !== 'Closed' && $l['follow_up_date'] !== '' && $l['follow_up_date'] <= today_iso()));
    ?>
    <div class="page-head">
      <div>
        <h1>Guardian &amp; Parent Communication Log</h1>
        <p class="muted">Track parent calls, WhatsApp chats, meetings, and scheduled follow-ups for every student</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=guardian_logs" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Logged Contacts</div><div class="kpi-value"><?= e(count($logs)) ?></div><div class="kpi-sub">Total calls &amp; meetings</div></div>
      <div class="card kpi-card"><div class="kpi-label">Open Threads</div><div class="kpi-value text-amber"><?= e($openCnt) ?></div><div class="kpi-sub">Awaiting follow-up</div></div>
      <div class="card kpi-card"><div class="kpi-label">Follow-Ups Due</div><div class="kpi-value <?= $dueFollow > 0 ? 'text-red' : 'text-green' ?>"><?= e($dueFollow) ?></div><div class="kpi-sub">Due today or overdue</div></div>
    </div>

    <?php if ($canWrite): ?>
      <div class="card">
        <h2>Log Guardian Contact</h2>
        <form method="post" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_guardian_log">
          <label>Student *
            <select name="student_id" required>
              <option value="">— Select Student —</option>
              <?php foreach ($students as $s): ?>
                <option value="<?= e($s['id']) ?>">#<?= e($s['id']) ?> <?= e($s['name']) ?> (Guardian: <?= e($s['fname']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Contact Person (optional)<input type="text" name="contact_person" placeholder="Auto-fills guardian name"></label>
          <label>Phone (optional)<input type="text" name="phone" placeholder="Auto-fills guardian phone"></label>
          <label>Channel
            <select name="channel"><option>Call</option><option>WhatsApp</option><option>Meeting</option><option>SMS</option><option>Email</option></select>
          </label>
          <label>Topic
            <select name="topic"><option>Attendance</option><option>Fees</option><option>Academics</option><option>Behavior</option><option>General</option></select>
          </label>
          <label>Follow-Up Date<input type="date" name="follow_up_date"></label>
          <label class="span-full">Conversation Summary *<textarea name="summary" rows="2" required placeholder="Discussed attendance trend and guardian agreed to send student on time..."></textarea></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-primary">Save Log Entry</button></div>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="guardian_log">
        <select name="topic" onchange="this.form.submit()">
          <option value="">All Topics</option>
          <?php foreach (['Attendance', 'Fees', 'Academics', 'Behavior', 'General'] as $tp): ?>
            <option value="<?= e($tp) ?>" <?= $topicFilter === $tp ? 'selected' : '' ?>><?= e($tp) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Date</th><th>Student &amp; Guardian</th><th>Channel / Topic</th><th>Summary</th><th>Follow-Up</th><th>Status</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$logs): ?>
              <tr><td colspan="7" class="muted center">No guardian communications logged yet.</td></tr>
            <?php else: foreach ($logs as $l):
              $tag = $l['status'] === 'Closed' ? 'tag-green' : ($l['status'] === 'Followed Up' ? 'tag-navy' : 'tag-gold');
              $wa = wa_link($l['phone'], "Assalam-o-Alaikum {$l['contact_person']}, following up regarding {$l['student_name']} ({$l['topic']}).");
            ?>
              <tr>
                <td class="mono xs"><?= e($l['log_date']) ?><div class="muted"><?= e($l['logged_by']) ?></div></td>
                <td><a href="index.php?tab=student_view&id=<?= e($l['student_id']) ?>" class="link-sm"><?= e($l['student_name'] ?: '#' . $l['student_id']) ?></a><div class="xs muted"><?= e($l['contact_person']) ?><?= $l['phone'] ? ' · ' . e($l['phone']) : '' ?></div></td>
                <td><span class="tag tag-navy"><?= e($l['channel']) ?></span><div class="xs muted" style="margin-top:3px"><?= e($l['topic']) ?></div></td>
                <td class="sm"><?= e($l['summary']) ?></td>
                <td class="mono xs"><?= e($l['follow_up_date'] ?: '—') ?></td>
                <td><span class="tag <?= $tag ?>"><?= e($l['status']) ?></span></td>
                <td class="num">
                  <div class="actions-cell">
                    <?php if ($wa !== ''): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-xs btn-gold">WhatsApp</a><?php endif; ?>
                    <?php if ($canWrite): ?>
                      <?php if ($l['status'] !== 'Closed'): ?>
                        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="update_guardian_log_status"><input type="hidden" name="id" value="<?= e($l['id']) ?>"><input type="hidden" name="status" value="Closed"><button type="submit" class="btn btn-xs btn-outline">Close</button></form>
                      <?php endif; ?>
                      <form method="post" class="inline" data-confirm="Delete this guardian log?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_guardian_log"><input type="hidden" name="id" value="<?= e($l['id']) ?>"><button type="submit" class="btn btn-xs btn-danger">Delete</button></form>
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
