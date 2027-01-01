<?php
declare(strict_types=1);

function render_tickets(array $user): void
{
    $pdo = db();
    $statusFilter = trim((string) ($_GET['status'] ?? ''));
    $viewId = (int) ($_GET['view'] ?? 0);

    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $sql = "SELECT t.*, s.name AS student_name, s.category AS course FROM tickets t JOIN students s ON s.id = t.student_id WHERE 1=1{$bsScope['sql']}";
    $params = $bsScope['params'];
    if ($statusFilter !== '') {
        $sql .= ' AND t.status = ?';
        $params[] = $statusFilter;
    }
    $sql .= " ORDER BY CASE WHEN t.status = 'Open' THEN 0 WHEN t.status = 'In Progress' THEN 1 ELSE 2 END, t.id DESC";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    $stuStmt = $pdo->prepare("SELECT id, name, category FROM students WHERE status = 'Active'{$bScope['sql']} ORDER BY name ASC");
    $stuStmt->execute($bScope['params']);
    $students = $stuStmt->fetchAll();
    $counts = ['Open' => 0, 'In Progress' => 0, 'Resolved' => 0, 'Closed' => 0];
    $cStmt = $pdo->prepare("SELECT t.status, COUNT(*) AS cnt FROM tickets t JOIN students s ON s.id = t.student_id WHERE 1=1{$bsScope['sql']} GROUP BY t.status");
    $cStmt->execute($bsScope['params']);
    foreach ($cStmt->fetchAll() as $cr) {
        if (isset($counts[$cr['status']])) $counts[$cr['status']] = (int) $cr['cnt'];
    }

    $activeTicket = null;
    $messages = [];
    if ($viewId > 0) {
        $ts = $pdo->prepare("SELECT t.*, s.name AS student_name, s.category AS course, s.phone FROM tickets t JOIN students s ON s.id = t.student_id WHERE t.id = ?{$bsScope['sql']}");
        $ts->execute(array_merge([$viewId], $bsScope['params']));
        $activeTicket = $ts->fetch() ?: null;
        if ($activeTicket) {
            $ms = $pdo->prepare('SELECT * FROM ticket_messages WHERE ticket_id = ? ORDER BY id ASC');
            $ms->execute([$viewId]);
            $messages = $ms->fetchAll();
        }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Student Helpdesk</h1>
        <p class="muted">Threaded support tickets for fee queries, technical help, schedules &amp; complaints</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=tickets" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Open</div><div class="kpi-value text-red"><?= e($counts['Open']) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">In Progress</div><div class="kpi-value text-amber"><?= e($counts['In Progress']) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Resolved</div><div class="kpi-value text-green"><?= e($counts['Resolved']) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Closed</div><div class="kpi-value muted"><?= e($counts['Closed']) ?></div></div>
    </div>

    <?php if ($activeTicket): ?>
      <div class="card">
        <div class="row-between" style="flex-wrap:wrap;gap:10px;margin-bottom:12px">
          <div>
            <div class="mono xs muted"><?= e($activeTicket['ticket_no']) ?> · <?= e($activeTicket['category']) ?> · Priority: <?= e($activeTicket['priority']) ?></div>
            <h2 style="margin:2px 0"><?= e($activeTicket['subject']) ?></h2>
            <div class="muted sm">Student: <strong><?= e($activeTicket['student_name']) ?></strong> (<?= e($activeTicket['course']) ?>) · <a href="index.php?tab=student_view&id=<?= e($activeTicket['student_id']) ?>" class="link-sm">Open 360° Profile</a></div>
          </div>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <form method="post" class="inline-adjust">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update_ticket_status">
              <input type="hidden" name="ticket_id" value="<?= e($activeTicket['id']) ?>">
              <select name="status" style="width:auto">
                <?php foreach (['Open', 'In Progress', 'Resolved', 'Closed'] as $opt): ?>
                  <option value="<?= e($opt) ?>" <?= $activeTicket['status'] === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-xs btn-gold">Update Status</button>
            </form>
            <a href="index.php?tab=tickets" class="btn btn-xs btn-outline">Back to List</a>
          </div>
        </div>
        <div class="stack-sm" style="margin-bottom:14px">
          <?php foreach ($messages as $m):
            $isStaff = $m['sender_role'] === 'staff';
          ?>
            <div class="list-item" style="border-left:3px solid <?= $isStaff ? '#0b3b60' : '#c8961e' ?>">
              <div class="row-between xs">
                <strong><?= e($m['sender_name']) ?> <span class="tag <?= $isStaff ? 'tag-navy' : 'tag-gold' ?>"><?= e(ucfirst($m['sender_role'])) ?></span></strong>
                <span class="muted"><?= e($m['sent_at']) ?></span>
              </div>
              <p style="margin:6px 0 0;white-space:pre-line"><?= e($m['message']) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
        <form method="post" class="stack-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reply_ticket">
          <input type="hidden" name="ticket_id" value="<?= e($activeTicket['id']) ?>">
          <textarea name="message" rows="3" required placeholder="Type your reply to the student..."></textarea>
          <div class="row-end"><button type="submit" class="btn btn-primary">Send Reply</button></div>
        </form>
      </div>
    <?php endif; ?>

    <details class="card collapsible">
      <summary>+ Open Ticket on Behalf of Student</summary>
      <form method="post" class="form-grid" style="margin-top:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_ticket">
        <label>Student *
          <select name="student_id" required>
            <?php foreach ($students as $s): ?>
              <option value="<?= e($s['id']) ?>">#<?= e($s['id']) ?> · <?= e($s['name']) ?> (<?= e($s['category']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Category
          <select name="category">
            <?php foreach (['Fee Query', 'Technical Issue', 'Schedule Change', 'Certificate', 'Complaint', 'General'] as $c): ?>
              <option value="<?= e($c) ?>"><?= e($c) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Priority
          <select name="priority">
            <?php foreach (['Low', 'Normal', 'High', 'Urgent'] as $p): ?>
              <option value="<?= e($p) ?>" <?= $p === 'Normal' ? 'selected' : '' ?>><?= e($p) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="span-full">Subject *<input type="text" name="subject" required placeholder="Brief summary of the request"></label>
        <label class="span-full">Message *<textarea name="message" rows="3" required></textarea></label>
        <div class="span-full row-end"><button type="submit" class="btn btn-primary">Create Ticket</button></div>
      </form>
    </details>

    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="tickets">
        <select name="status">
          <option value="">All statuses</option>
          <?php foreach (['Open', 'In Progress', 'Resolved', 'Closed'] as $stOpt): ?>
            <option value="<?= e($stOpt) ?>" <?= $statusFilter === $stOpt ? 'selected' : '' ?>><?= e($stOpt) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline">Filter</button>
      </form>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Ticket</th><th>Student</th><th>Subject</th><th>Category</th><th>Priority</th><th>Status</th><th>Updated</th><th class="num"></th></tr></thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="8" class="muted center">No support tickets found.</td></tr>
            <?php else: foreach ($rows as $t): ?>
              <tr>
                <td class="mono xs"><strong><?= e($t['ticket_no']) ?></strong></td>
                <td><?= e($t['student_name']) ?><div class="muted xs"><?= e($t['course']) ?></div></td>
                <td><strong><?= e($t['subject']) ?></strong></td>
                <td class="muted sm"><?= e($t['category']) ?></td>
                <td><span class="tag <?= $t['priority'] === 'Urgent' ? 'tag-red' : ($t['priority'] === 'High' ? 'tag-gold' : 'tag-slate') ?>"><?= e($t['priority']) ?></span></td>
                <td><span class="tag <?= $t['status'] === 'Resolved' ? 'tag-green' : ($t['status'] === 'Open' ? 'tag-red' : 'tag-navy') ?>"><?= e($t['status']) ?></span></td>
                <td class="muted xs"><?= e($t['updated_at']) ?></td>
                <td class="num"><a href="index.php?tab=tickets&view=<?= e($t['id']) ?>" class="btn btn-xs btn-primary">Open</a></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

function render_library(array $user): void
{
    $pdo = db();
    $sub = (string) ($_GET['sub'] ?? 'catalog');
    $books = $pdo->query('SELECT * FROM library_books ORDER BY title ASC')->fetchAll();
    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    $stStmt = $pdo->prepare("SELECT id, name, category FROM students WHERE status = 'Active'{$bScope['sql']} ORDER BY name ASC");
    $stStmt->execute($bScope['params']);
    $students = $stStmt->fetchAll();
    $isStmt = $pdo->prepare("SELECT li.*, lb.title AS book_title, s.name AS student_name, s.category FROM library_issues li JOIN library_books lb ON lb.id = li.book_id JOIN students s ON s.id = li.student_id WHERE 1=1{$bsScope['sql']} ORDER BY CASE WHEN li.status = 'Issued' THEN 0 ELSE 1 END, li.due_date ASC");
    $isStmt->execute($bsScope['params']);
    $issues = $isStmt->fetchAll();
    $editBook = null;
    if (!empty($_GET['edit_book'])) {
        $eb = $pdo->prepare('SELECT * FROM library_books WHERE id = ?');
        $eb->execute([(int) $_GET['edit_book']]);
        $editBook = $eb->fetch() ?: null;
    }
    $today = today_iso();
    $issuedCount = 0; $overdueCount = 0; $totalCopies = 0;
    foreach ($books as $b) $totalCopies += (int) $b['total_copies'];
    foreach ($issues as $ir) {
        if ($ir['status'] === 'Issued') {
            $issuedCount++;
            if ($ir['due_date'] < $today) $overdueCount++;
        }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Library &amp; Resources</h1>
        <p class="muted">Manage book catalog, shelf locations, issue/return tracking, and late fines</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=library" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Book Titles</div><div class="kpi-value"><?= e(count($books)) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Total Copies</div><div class="kpi-value text-navy"><?= e($totalCopies) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Currently Issued</div><div class="kpi-value text-amber"><?= e($issuedCount) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Overdue Returns</div><div class="kpi-value <?= $overdueCount > 0 ? 'text-red' : 'text-green' ?>"><?= e($overdueCount) ?></div></div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=library&sub=catalog" class="<?= $sub === 'catalog' ? 'active' : '' ?>">Book Catalog</a>
      <a href="index.php?tab=library&sub=issues" class="<?= $sub === 'issues' ? 'active' : '' ?>">Issue / Return (<?= e($issuedCount) ?>)</a>
    </div>

    <?php if ($sub === 'issues'): ?>
      <details class="card collapsible" open>
        <summary>+ Issue Book to Student</summary>
        <form method="post" class="form-grid" style="margin-top:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="issue_book">
          <label>Book (available) *
            <select name="book_id" required>
              <?php foreach ($books as $b): if ((int) $b['available_copies'] < 1) continue; ?>
                <option value="<?= e($b['id']) ?>"><?= e($b['title']) ?> (<?= e($b['available_copies']) ?> avail.)</option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Student *
            <select name="student_id" required>
              <?php foreach ($students as $s): ?>
                <option value="<?= e($s['id']) ?>">#<?= e($s['id']) ?> · <?= e($s['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Due Date *<input type="date" name="due_date" required value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>"></label>
          <div class="span-full row-end"><button type="submit" class="btn btn-gold">Issue Book</button></div>
        </form>
      </details>

      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Book</th><th>Student</th><th>Issued</th><th>Due Date</th><th>Status</th><th class="num">Late Fee</th><th class="num">Action</th></tr></thead>
            <tbody>
              <?php if (!$issues): ?>
                <tr><td colspan="7" class="muted center">No library issue records yet.</td></tr>
              <?php else: foreach ($issues as $ir):
                $isOver = $ir['status'] === 'Issued' && $ir['due_date'] < $today;
                $daysLate = $isOver ? (int) floor((strtotime($today) - strtotime((string) $ir['due_date'])) / 86400) : 0;
              ?>
                <tr>
                  <td><strong><?= e($ir['book_title']) ?></strong></td>
                  <td><?= e($ir['student_name']) ?><div class="muted xs"><?= e($ir['category']) ?></div></td>
                  <td class="mono xs"><?= e($ir['issue_date']) ?></td>
                  <td class="mono xs <?= $isOver ? 'text-red' : '' ?>"><?= e($ir['due_date']) ?><?= $isOver ? " ({$daysLate}d late)" : '' ?></td>
                  <td><span class="tag <?= $ir['status'] === 'Returned' ? 'tag-green' : ($isOver ? 'tag-red' : 'tag-gold') ?>"><?= e($ir['status']) ?></span></td>
                  <td class="num"><?= (float) $ir['late_fee'] > 0 ? e(fmt_rs($ir['late_fee'])) : '—' ?></td>
                  <td class="num actions-cell">
                    <?php if ($ir['status'] === 'Issued'): ?>
                      <form method="post" class="inline-adjust" style="justify-content:flex-end">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="return_book">
                        <input type="hidden" name="issue_id" value="<?= e($ir['id']) ?>">
                        <input type="hidden" name="fine_per_day" value="20">
                        <input type="hidden" name="record_income" value="1">
                        <button type="submit" class="btn btn-xs btn-primary">Mark Returned</button>
                      </form>
                    <?php else: ?>
                      <span class="muted xs"><?= e($ir['return_date']) ?></span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php else: ?>
      <details class="card collapsible" <?= $editBook ? 'open' : '' ?>>
        <summary><?= $editBook ? 'Edit Book: ' . e($editBook['title']) : '+ Add Book to Catalog' ?></summary>
        <form method="post" class="form-grid" style="margin-top:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_book">
          <input type="hidden" name="id" value="<?= e($editBook['id'] ?? 0) ?>">
          <label class="span-2">Book Title *<input type="text" name="title" required value="<?= e($editBook['title'] ?? '') ?>"></label>
          <label>Author<input type="text" name="author" value="<?= e($editBook['author'] ?? '') ?>"></label>
          <label>ISBN<input type="text" name="isbn" value="<?= e($editBook['isbn'] ?? '') ?>"></label>
          <label>Category<input type="text" name="category" value="<?= e($editBook['category'] ?? 'General') ?>"></label>
          <label>Shelf / Rack<input type="text" name="shelf" value="<?= e($editBook['shelf'] ?? '') ?>" placeholder="A-1"></label>
          <label>Total Copies<input type="number" min="1" name="total_copies" value="<?= e($editBook['total_copies'] ?? 1) ?>"></label>
          <div class="span-full row-end">
            <?php if ($editBook): ?><a href="index.php?tab=library" class="btn btn-outline">Cancel</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $editBook ? 'Update Book' : 'Save Book' ?></button>
          </div>
        </form>
      </details>

      <div class="card">
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>Title</th><th>Author</th><th>ISBN</th><th>Category</th><th>Shelf</th><th class="num">Avail / Total</th><th class="num">Actions</th></tr></thead>
            <tbody>
              <?php if (!$books): ?>
                <tr><td colspan="7" class="muted center">No books in catalog yet.</td></tr>
              <?php else: foreach ($books as $b): ?>
                <tr>
                  <td><strong><?= e($b['title']) ?></strong></td>
                  <td class="muted"><?= e($b['author']) ?></td>
                  <td class="mono xs muted"><?= e($b['isbn']) ?></td>
                  <td><?= e($b['category']) ?></td>
                  <td class="mono"><?= e($b['shelf']) ?></td>
                  <td class="num"><strong class="<?= (int) $b['available_copies'] > 0 ? 'text-green' : 'text-red' ?>"><?= e($b['available_copies']) ?></strong> / <?= e($b['total_copies']) ?></td>
                  <td class="num actions-cell">
                    <a href="index.php?tab=library&edit_book=<?= e($b['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                    <form method="post" class="inline" data-confirm="Delete book <?= e($b['title']) ?>?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_book">
                      <input type="hidden" name="id" value="<?= e($b['id']) ?>">
                      <button type="submit" class="btn btn-xs btn-danger">Del</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif;
}

function render_assets(array $user): void
{
    $pdo = db();
    $condFilter = trim((string) ($_GET['condition'] ?? ''));
    $bScope = branch_scope_sql($user);
    $sql = "SELECT * FROM assets WHERE 1=1{$bScope['sql']}";
    $params = $bScope['params'];
    if ($condFilter !== '') {
        $sql .= ' AND condition_status = ?';
        $params[] = $condFilter;
    }
    $sql .= ' ORDER BY asset_tag ASC';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    $editAsset = null;
    if (!empty($_GET['edit'])) {
        $ea = $pdo->prepare("SELECT * FROM assets WHERE id = ?{$bScope['sql']}");
        $ea->execute(array_merge([(int) $_GET['edit']], $bScope['params']));
        $editAsset = $ea->fetch() ?: null;
    }
    $totalVal = 0.0; $needsFix = 0;
    $totQ = $pdo->prepare("SELECT cost, condition_status FROM assets WHERE 1=1{$bScope['sql']}");
    $totQ->execute($bScope['params']);
    foreach ($totQ->fetchAll() as $a) {
        $totalVal += (float) $a['cost'];
        if (in_array($a['condition_status'], ['Needs Repair', 'Damaged'], true)) $needsFix++;
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Assets &amp; Lab Inventory</h1>
        <p class="muted">Track academy computers, projectors, furniture, locations, and maintenance status</p>
      </div>
      <div class="head-actions">
        <a href="index.php?export=csv&type=assets" class="btn btn-outline">Export CSV</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Tracked Assets</div><div class="kpi-value"><?= e(count($rows)) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Total Asset Value</div><div class="kpi-value text-navy"><?= e(fmt_rs($totalVal)) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Needs Repair / Damaged</div><div class="kpi-value <?= $needsFix > 0 ? 'text-red' : 'text-green' ?>"><?= e($needsFix) ?></div></div>
    </div>

    <details class="card collapsible" <?= $editAsset ? 'open' : '' ?>>
      <summary><?= $editAsset ? 'Edit Asset: ' . e($editAsset['asset_tag']) : '+ Add Academy Asset' ?></summary>
      <form method="post" class="form-grid" style="margin-top:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_asset">
        <input type="hidden" name="id" value="<?= e($editAsset['id'] ?? 0) ?>">
        <label>Asset Tag *<input type="text" name="asset_tag" required value="<?= e($editAsset['asset_tag'] ?? '') ?>" placeholder="TCA-PC-002"></label>
        <label class="span-2">Item Name *<input type="text" name="name" required value="<?= e($editAsset['name'] ?? '') ?>" placeholder="Desktop PC / Projector"></label>
        <label>Category
          <select name="category">
            <?php foreach (['Electronics', 'Furniture', 'Networking', 'Lab Equipment', 'Office', 'Other'] as $c): ?>
              <option value="<?= e($c) ?>" <?= ($editAsset['category'] ?? 'Electronics') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Room / Location<input type="text" name="location" value="<?= e($editAsset['location'] ?? '') ?>" placeholder="Lab 1"></label>
        <label>Condition
          <select name="condition_status">
            <?php foreach (['Good', 'Needs Repair', 'Damaged', 'Retired'] as $cs): ?>
              <option value="<?= e($cs) ?>" <?= ($editAsset['condition_status'] ?? 'Good') === $cs ? 'selected' : '' ?>><?= e($cs) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Purchase Date<input type="date" name="purchase_date" value="<?= e($editAsset['purchase_date'] ?? today_iso()) ?>"></label>
        <label>Cost (Rs.)<input type="number" min="0" step="1" name="cost" value="<?= e($editAsset['cost'] ?? 0) ?>"></label>
        <label>Assigned To<input type="text" name="assigned_to" value="<?= e($editAsset['assigned_to'] ?? '') ?>"></label>
        <label class="span-full">Notes<input type="text" name="notes" value="<?= e($editAsset['notes'] ?? '') ?>"></label>
        <div class="span-full row-end">
          <?php if ($editAsset): ?><a href="index.php?tab=assets" class="btn btn-outline">Cancel</a><?php endif; ?>
          <button type="submit" class="btn btn-primary"><?= $editAsset ? 'Update Asset' : 'Save Asset' ?></button>
        </div>
      </form>
    </details>

    <div class="card">
      <form method="get" class="filter-bar">
        <input type="hidden" name="tab" value="assets">
        <select name="condition">
          <option value="">All conditions</option>
          <?php foreach (['Good', 'Needs Repair', 'Damaged', 'Retired'] as $cs): ?>
            <option value="<?= e($cs) ?>" <?= $condFilter === $cs ? 'selected' : '' ?>><?= e($cs) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline">Filter</button>
      </form>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Tag</th><th>Item</th><th>Category</th><th>Location</th><th>Assigned To</th><th>Condition</th><th class="num">Cost</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="8" class="muted center">No assets recorded yet.</td></tr>
            <?php else: foreach ($rows as $a): ?>
              <tr>
                <td class="mono"><strong><?= e($a['asset_tag']) ?></strong></td>
                <td><strong><?= e($a['name']) ?></strong><div class="muted xs"><?= e($a['notes']) ?></div></td>
                <td class="muted"><?= e($a['category']) ?></td>
                <td><?= e($a['location']) ?></td>
                <td class="muted"><?= e($a['assigned_to']) ?></td>
                <td><span class="tag <?= $a['condition_status'] === 'Good' ? 'tag-green' : ($a['condition_status'] === 'Needs Repair' ? 'tag-gold' : 'tag-red') ?>"><?= e($a['condition_status']) ?></span></td>
                <td class="num"><?= e(fmt_rs($a['cost'])) ?></td>
                <td class="num actions-cell">
                  <a href="index.php?tab=assets&edit=<?= e($a['id']) ?>" class="btn btn-xs btn-outline">Edit</a>
                  <form method="post" class="inline" data-confirm="Delete asset <?= e($a['asset_tag']) ?>?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_asset">
                    <input type="hidden" name="id" value="<?= e($a['id']) ?>">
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

function render_student_view(array $user): void
{
    $pdo = db();
    $sid = (int) ($_GET['id'] ?? 0);
    $bScope = branch_scope_sql($user);
    $st = $pdo->prepare("SELECT * FROM students WHERE id = ?{$bScope['sql']}");
    $st->execute(array_merge([$sid], $bScope['params']));
    $s = $st->fetch();
    if (!$s) {
        echo '<div class="card muted">Student record not found in your branch. <a href="index.php?tab=students" class="link-sm">Back to directory</a></div>';
        return;
    }

    $photo = safe_photo_path($s['photo'] ?? '');
    $net = student_net_fee($s);
    $arr = student_arrears($s);

    $attRows = $pdo->prepare('SELECT status, COUNT(*) AS cnt FROM attendance WHERE student_id = ? GROUP BY status');
    $attRows->execute([$sid]);
    $attTot = 0; $attPres = 0;
    foreach ($attRows->fetchAll() as $ar) {
        $attTot += (int) $ar['cnt'];
        if (in_array($ar['status'], ['Present', 'Late'], true)) $attPres += (int) $ar['cnt'];
    }
    $attPct = $attTot > 0 ? round(($attPres / $attTot) * 100) : null;

    $rcStmt = $pdo->prepare('SELECT * FROM fee_payments WHERE student_id = ? ORDER BY id DESC LIMIT 10');
    $rcStmt->execute([$sid]);
    $receipts = $rcStmt->fetchAll();

    $trStmt = $pdo->prepare('SELECT * FROM test_results WHERE student_id = ? ORDER BY id DESC');
    $trStmt->execute([$sid]);
    $results = $trStmt->fetchAll();

    $rkStmt = $pdo->prepare('SELECT * FROM student_remarks WHERE student_id = ? ORDER BY id DESC');
    $rkStmt->execute([$sid]);
    $remarks = $rkStmt->fetchAll();

    $bkStmt = $pdo->prepare('SELECT li.*, lb.title FROM library_issues li JOIN library_books lb ON lb.id = li.book_id WHERE li.student_id = ? ORDER BY li.id DESC LIMIT 8');
    $bkStmt->execute([$sid]);
    $books = $bkStmt->fetchAll();

    $tkStmt = $pdo->prepare('SELECT * FROM tickets WHERE student_id = ? ORDER BY id DESC LIMIT 8');
    $tkStmt->execute([$sid]);
    $tickets = $tkStmt->fetchAll();

    $wa = wa_link((string) ($s['guardian_phone'] ?: $s['phone']), "Assalam-o-Alaikum, this is The Charagh Academy regarding {$s['name']} (Reg #{$sid}).");
    ?>
    <div class="page-head">
      <div style="display:flex;align-items:center;gap:14px">
        <?php if ($photo !== ''): ?>
          <img src="<?= e($photo) ?>" alt="" class="avatar-lg">
        <?php endif; ?>
        <div>
          <h1><?= e($s['name']) ?> <span class="mono muted" style="font-size:16px">#<?= e($sid) ?></span></h1>
          <p class="muted">S/D of <?= e($s['fname']) ?> · <?= e($s['category']) ?> (<?= e($s['batch']) ?>) · Status: <strong><?= e($s['status']) ?></strong></p>
        </div>
      </div>
      <div class="head-actions">
        <?php if ($wa !== ''): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-outline">WA Parent</a><?php endif; ?>
        <a href="print.php?doc=idcard&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-outline">ID Card</a>
        <a href="print.php?doc=admit&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-outline">Admit Card</a>
        <a href="print.php?doc=statement&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-outline">Fee Statement</a>
        <a href="print.php?doc=transcript&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-outline">Transcript</a>
        <a href="print.php?doc=certificate&id=<?= e($sid) ?>" target="_blank" rel="noopener" class="btn btn-gold">Certificate</a>
        <a href="index.php?tab=students&edit=<?= e($sid) ?>" class="btn btn-primary">Edit</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card"><div class="kpi-label">Attendance</div><div class="kpi-value <?= $attPct !== null && $attPct < 75 ? 'text-red' : 'text-green' ?>"><?= $attPct !== null ? e($attPct . '%') : '—' ?></div><div class="kpi-sub"><?= e($attPres) ?> / <?= e($attTot) ?> classes</div></div>
      <div class="card kpi-card"><div class="kpi-label">Net Fee</div><div class="kpi-value"><?= e(fmt_rs($net)) ?></div><div class="kpi-sub">Discount: <?= e(fmt_rs($s['discount'])) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Fee Paid</div><div class="kpi-value text-green"><?= e(fmt_rs($s['paid'])) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Arrears Due</div><div class="kpi-value <?= $arr > 0 ? 'text-red' : 'text-navy' ?>"><?= e(fmt_rs($arr)) ?></div></div>
    </div>

    <div class="grid-2">
      <div class="card">
        <h2>Behavior, Achievements &amp; Notes</h2>
        <?php if (has_perm($user, 'studentsWrite')): ?>
          <form method="post" class="form-grid" style="margin-bottom:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_student_remark">
            <input type="hidden" name="student_id" value="<?= e($sid) ?>">
            <label>Type
              <select name="remark_type">
                <?php foreach (['Achievement', 'Warning', 'Parent Call', 'Note'] as $rt): ?>
                  <option value="<?= e($rt) ?>"><?= e($rt) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="span-2">Title *<input type="text" name="title" required placeholder="e.g. Top Speaker Award / Absent Warning"></label>
            <label class="span-full">Details<input type="text" name="details" placeholder="Optional details..."></label>
            <div class="span-full row-end"><button type="submit" class="btn btn-xs btn-primary">Add Remark</button></div>
          </form>
        <?php endif; ?>
        <?php if (!$remarks): ?>
          <p class="muted sm">No remarks recorded yet.</p>
        <?php else: ?>
          <div class="stack-sm">
            <?php foreach ($remarks as $rk): ?>
              <div class="list-item row-between">
                <div>
                  <span class="tag <?= $rk['remark_type'] === 'Achievement' ? 'tag-green' : ($rk['remark_type'] === 'Warning' ? 'tag-red' : 'tag-navy') ?>"><?= e($rk['remark_type']) ?></span>
                  <strong><?= e($rk['title']) ?></strong>
                  <div class="muted xs"><?= e($rk['details']) ?></div>
                  <div class="meta-line"><?= e($rk['remark_date']) ?> · <?= e($rk['author']) ?></div>
                </div>
                <?php if (has_perm($user, 'studentsWrite')): ?>
                  <form method="post" class="inline" data-confirm="Delete this remark?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_student_remark">
                    <input type="hidden" name="student_id" value="<?= e($sid) ?>">
                    <input type="hidden" name="id" value="<?= e($rk['id']) ?>">
                    <button type="submit" class="btn btn-xs btn-danger">Del</button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2>Contact &amp; Profile Details</h2>
        <table class="tbl">
          <tbody>
            <tr><td class="muted">Student Phone</td><td><?= e($s['phone'] ?: '—') ?></td></tr>
            <tr><td class="muted">Guardian Phone</td><td><?= e($s['guardian_phone'] ?: '—') ?></td></tr>
            <tr><td class="muted">CNIC / B-Form</td><td class="mono"><?= e($s['cnic'] ?: '—') ?></td></tr>
            <tr><td class="muted">Gender</td><td><?= e($s['gender']) ?></td></tr>
            <tr><td class="muted">Duration</td><td><?= e($s['duration']) ?></td></tr>
            <tr><td class="muted">Enroll Date</td><td class="mono"><?= e($s['enroll_date']) ?></td></tr>
            <tr><td class="muted">Portal Username</td><td class="mono">std_<?= e($sid) ?></td></tr>
            <tr><td class="muted">Address</td><td><?= e($s['address'] ?: '—') ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="grid-2">
      <div class="card">
        <h2>Fee Receipts &amp; Assessments</h2>
        <?php if ($receipts): ?>
          <table class="tbl" style="margin-bottom:14px">
            <thead><tr><th>Receipt</th><th>Date</th><th class="num">Amount</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($receipts as $r): ?>
                <tr><td class="mono"><?= e($r['receipt_no']) ?></td><td><?= e($r['pay_date']) ?></td><td class="num text-green"><?= e(fmt_rs($r['amount'])) ?></td><td class="num"><a href="print.php?doc=receipt&id=<?= e($r['id']) ?>" target="_blank" rel="noopener" class="link-sm">Print</a></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
        <h3>Assessment History</h3>
        <?php if (!$results): ?>
          <p class="muted xs">No test scores yet.</p>
        <?php else: ?>
          <table class="tbl">
            <thead><tr><th>Test</th><th class="num">Written</th><th class="num">Speech</th><th class="num">%</th></tr></thead>
            <tbody>
              <?php foreach ($results as $tr):
                $got = (float) $tr['score'] + (float) $tr['speech_marks'];
                $mx = max(1.0, (float) $tr['total'] + (float) $tr['total_speech_max']);
              ?>
                <tr><td><?= e($tr['test_title']) ?></td><td class="num"><?= e($tr['score']) ?>/<?= e($tr['total']) ?></td><td class="num"><?= e($tr['speech_marks']) ?>/<?= e($tr['total_speech_max']) ?></td><td class="num"><strong><?= e(round(($got / $mx) * 100, 1)) ?>%</strong></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2>Library &amp; Support Tickets</h2>
        <h3>Books Borrowed</h3>
        <?php if (!$books): ?>
          <p class="muted xs" style="margin-bottom:12px">No library loans.</p>
        <?php else: ?>
          <div class="stack-sm" style="margin-bottom:14px">
            <?php foreach ($books as $b): ?>
              <div class="list-item row-between">
                <span><strong><?= e($b['title']) ?></strong> · Due <?= e($b['due_date']) ?></span>
                <span class="tag <?= $b['status'] === 'Returned' ? 'tag-green' : 'tag-gold' ?>"><?= e($b['status']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <h3>Support Tickets</h3>
        <?php if (!$tickets): ?>
          <p class="muted xs">No support tickets.</p>
        <?php else: ?>
          <div class="stack-sm">
            <?php foreach ($tickets as $tk): ?>
              <div class="list-item row-between">
                <span><strong class="mono"><?= e($tk['ticket_no']) ?></strong> · <?= e($tk['subject']) ?></span>
                <a href="index.php?tab=tickets&view=<?= e($tk['id']) ?>" class="btn btn-xs btn-outline"><?= e($tk['status']) ?></a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php
}
