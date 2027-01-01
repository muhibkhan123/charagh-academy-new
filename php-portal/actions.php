<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

function handle_ajax_get(): void
{
    $ajax = (string) ($_GET['ajax'] ?? '');
    if ($ajax !== 'search') {
        return;
    }
    header('Content-Type: application/json; charset=utf-8');
    $user = current_user();
    if (!$user) {
        http_response_code(401);
        echo json_encode(['items' => []]);
        exit;
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    if (strlen($q) < 1) {
        echo json_encode(['items' => []]);
        exit;
    }
    $like = '%' . $q . '%';
    $items = [];
    $pdo = db();

    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    if ($user['role'] !== 'student') {
        if (has_perm($user, 'studentsRead')) {
            $st = $pdo->prepare("SELECT id, name, category, phone FROM students WHERE (name LIKE ? OR phone LIKE ? OR category LIKE ?){$bScope['sql']} ORDER BY id DESC LIMIT 6");
            $st->execute(array_merge([$like, $like, $like], $bScope['params']));
            foreach ($st->fetchAll() as $r) {
                $items[] = [
                    'group' => 'Student',
                    'label' => '#' . $r['id'] . ' ' . $r['name'],
                    'sub' => $r['category'] . ($r['phone'] ? ' · ' . $r['phone'] : ''),
                    'url' => 'index.php?tab=students&q=' . rawurlencode((string) $r['name']),
                ];
            }
        }
        if (has_perm($user, 'inquiriesRead')) {
            $st = $pdo->prepare("SELECT id, name, course, status FROM inquiries WHERE (name LIKE ? OR phone LIKE ?){$bScope['sql']} ORDER BY id DESC LIMIT 4");
            $st->execute(array_merge([$like, $like], $bScope['params']));
            foreach ($st->fetchAll() as $r) {
                $items[] = [
                    'group' => 'Inquiry',
                    'label' => $r['name'],
                    'sub' => $r['course'] . ' · ' . $r['status'],
                    'url' => 'index.php?tab=inquiries&q=' . rawurlencode((string) $r['name']),
                ];
            }
        }
        if (has_perm($user, 'feesRead')) {
            $st = $pdo->prepare("SELECT id, receipt_no, student_name, amount FROM fee_payments WHERE (receipt_no LIKE ? OR student_name LIKE ?){$bScope['sql']} ORDER BY id DESC LIMIT 4");
            $st->execute(array_merge([$like, $like], $bScope['params']));
            foreach ($st->fetchAll() as $r) {
                $items[] = [
                    'group' => 'Receipt',
                    'label' => $r['receipt_no'] . ' — ' . $r['student_name'],
                    'sub' => fmt_rs($r['amount']),
                    'url' => 'print.php?doc=receipt&id=' . (int) $r['id'],
                ];
            }
        }
        $lb = $pdo->prepare('SELECT id, title, author, available_copies FROM library_books WHERE title LIKE ? OR author LIKE ? OR isbn LIKE ? LIMIT 4');
        $lb->execute([$like, $like, $like]);
        foreach ($lb->fetchAll() as $r) {
            $items[] = [
                'group' => 'Library',
                'label' => $r['title'],
                'sub' => ($r['author'] ?: 'Book') . ' · ' . (int) $r['available_copies'] . ' avail.',
                'url' => 'index.php?tab=library',
            ];
        }
        $tk = $pdo->prepare("SELECT t.id, t.ticket_no, t.subject, t.status FROM tickets t JOIN students s ON s.id = t.student_id WHERE (t.ticket_no LIKE ? OR t.subject LIKE ?){$bsScope['sql']} ORDER BY t.id DESC LIMIT 4");
        $tk->execute(array_merge([$like, $like], $bsScope['params']));
        foreach ($tk->fetchAll() as $r) {
            $items[] = [
                'group' => 'Ticket',
                'label' => $r['ticket_no'] . ' — ' . $r['subject'],
                'sub' => $r['status'],
                'url' => 'index.php?tab=tickets&view=' . (int) $r['id'],
            ];
        }
        try {
            $bt = $pdo->prepare("SELECT id, name, course, shift, status FROM batches WHERE (name LIKE ? OR course LIKE ? OR instructor LIKE ?){$bScope['sql']} ORDER BY id DESC LIMIT 4");
            $bt->execute(array_merge([$like, $like, $like], $bScope['params']));
            foreach ($bt->fetchAll() as $r) {
                $items[] = [
                    'group' => 'Batch',
                    'label' => $r['name'],
                    'sub' => $r['course'] . ' · ' . $r['shift'] . ' · ' . $r['status'],
                    'url' => 'index.php?tab=batches',
                ];
            }
            $al = $pdo->prepare('SELECT id, name, course, employer, employment_status FROM alumni WHERE name LIKE ? OR employer LIKE ? OR course LIKE ? ORDER BY id DESC LIMIT 4');
            $al->execute([$like, $like, $like]);
            foreach ($al->fetchAll() as $r) {
                $items[] = [
                    'group' => 'Alumni',
                    'label' => $r['name'],
                    'sub' => $r['course'] . ($r['employer'] ? ' · ' . $r['employer'] : '') . ' (' . $r['employment_status'] . ')',
                    'url' => 'index.php?tab=alumni',
                ];
            }
            $si = $pdo->prepare("SELECT id, sku, name, stock_qty, unit_price FROM store_items WHERE (name LIKE ? OR sku LIKE ? OR category LIKE ?){$bScope['sql']} ORDER BY name ASC LIMIT 4");
            $si->execute(array_merge([$like, $like, $like], $bScope['params']));
            foreach ($si->fetchAll() as $r) {
                $items[] = [
                    'group' => 'Store',
                    'label' => $r['sku'] . ' — ' . $r['name'],
                    'sub' => fmt_rs($r['unit_price']) . ' · ' . (int) $r['stock_qty'] . ' in stock',
                    'url' => 'index.php?tab=store',
                ];
            }
            $tr = $pdo->prepare("SELECT id, route_name, driver_name, vehicle_no FROM transport_routes WHERE (route_name LIKE ? OR driver_name LIKE ? OR stops LIKE ?){$bScope['sql']} ORDER BY route_name ASC LIMIT 4");
            $tr->execute(array_merge([$like, $like, $like], $bScope['params']));
            foreach ($tr->fetchAll() as $r) {
                $items[] = [
                    'group' => 'Transport',
                    'label' => $r['route_name'],
                    'sub' => trim($r['vehicle_no'] . ' · ' . $r['driver_name'], ' ·'),
                    'url' => 'index.php?tab=transport',
                ];
            }
            if (($user['role'] ?? '') === 'super_admin') {
                $br = $pdo->prepare('SELECT id, branch_code, name, city, status FROM branches WHERE name LIKE ? OR branch_code LIKE ? OR city LIKE ? ORDER BY is_head_office DESC, name ASC LIMIT 4');
                $br->execute([$like, $like, $like]);
                foreach ($br->fetchAll() as $r) {
                    $items[] = [
                        'group' => 'Branch',
                        'label' => $r['branch_code'] . ' — ' . $r['name'],
                        'sub' => trim(($r['city'] ?: 'Campus') . ' · ' . $r['status']),
                        'url' => 'index.php?tab=branches',
                    ];
                }
            }
        } catch (Throwable) {
            // Ignore if tables not initialized
        }
    }
    echo json_encode(['items' => $items]);
    exit;
}

function handle_export_get(): void
{
    $export = (string) ($_GET['export'] ?? '');
    if ($export === '') {
        return;
    }
    $user = require_login();
    if ($export === 'backup_json') {
        if ($user['role'] !== 'super_admin') {
            flash('Only administrators can export full backups.', 'error');
            redirect('index.php');
        }
        $tables = [
            'settings', 'courses', 'students', 'inquiries', 'fee_payments',
            'installments', 'attendance', 'timetable', 'assignments', 'submissions',
            'study_materials', 'staff_profiles', 'staff_attendance', 'payroll_records',
            'recurring_expenses', 'mcq_bank', 'tests', 'test_results', 'transactions',
            'notices', 'leave_requests', 'certificate_issues', 'calendar_events',
            'tickets', 'ticket_messages', 'library_books', 'library_issues',
            'assets', 'student_remarks', 'cms_pages', 'cms_testimonials',
            'cms_faqs', 'cms_gallery', 'cms_messages', 'kiosk_slides',
            'scholarships', 'scholarship_awards', 'batches', 'fee_reminders',
            'alumni', 'exam_schedules', 'gate_passes', 'transport_routes',
            'transport_allocations', 'syllabus_units', 'store_items', 'store_sales',
            'guardian_logs', 'branches', 'branch_transfers', 'roles', 'audit_logs',
        ];
        $payload = ['backupDate' => date('c')];
        foreach ($tables as $t) {
            $payload[$t] = db()->query("SELECT * FROM {$t}")->fetchAll();
        }
        log_activity('Exported JSON backup.', 'info');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="TCA_PHP_Backup_' . today_iso() . '.json"');
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($export === 'csv') {
        require_perm('reportsRead');
        $type = (string) ($_GET['type'] ?? 'students');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="TCA_' . preg_replace('/[^a-z0-9_-]/i', '', $type) . '_' . today_iso() . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        $bScope = branch_scope_sql($user);
        $bsScope = branch_scope_sql($user, 's');
        $brScope = branch_scope_sql($user, 'r');
        if ($type === 'students') {
            fputcsv($out, ['ID', 'Name', 'Guardian', 'Phone', 'Course', 'Batch', 'Total Fee', 'Discount', 'Paid', 'Arrears', 'Status', 'Enrolled']);
            $qSt = db()->prepare("SELECT * FROM students WHERE 1=1{$bScope['sql']} ORDER BY id DESC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $s) {
                fputcsv($out, array_map('csv_cell', [
                    $s['id'], $s['name'], $s['fname'], $s['phone'], $s['category'], $s['batch'],
                    $s['total_fee'], $s['discount'], $s['paid'], student_arrears($s), $s['status'], $s['enroll_date'],
                ]));
            }
        } elseif ($type === 'students_template') {
            fputcsv($out, ['name', 'fname', 'phone', 'guardian_phone', 'gender', 'category', 'duration', 'batch', 'total_fee', 'discount', 'paid', 'enroll_date']);
            fputcsv($out, ['Sample Student', 'Father Name', '0300-1234567', '0300-7654321', 'Male', 'Computer Science', '3 Months', 'Morning', '18000', '0', '5000', today_iso()]);
        } elseif ($type === 'fees') {
            require_perm('feesRead');
            fputcsv($out, ['Receipt', 'Date', 'Student ID', 'Student', 'Course', 'Method', 'Amount', 'Arrears After']);
            $qSt = db()->prepare("SELECT * FROM fee_payments WHERE 1=1{$bScope['sql']} ORDER BY id DESC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $p) {
                fputcsv($out, array_map('csv_cell', [
                    $p['receipt_no'], $p['pay_date'], $p['student_id'], $p['student_name'],
                    $p['course'], $p['method'], $p['amount'], $p['arrears_after'],
                ]));
            }
        } elseif ($type === 'transactions') {
            require_perm('viewRevenue');
            fputcsv($out, ['Date', 'Type', 'Category', 'Description', 'Receipt Ref', 'Amount']);
            $qSt = db()->prepare("SELECT * FROM transactions WHERE 1=1{$bScope['sql']} ORDER BY tx_date DESC, id DESC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $tx) {
                fputcsv($out, array_map('csv_cell', [
                    $tx['tx_date'], $tx['tx_type'], $tx['category'], $tx['description'],
                    $tx['reference_receipt'], $tx['amount'],
                ]));
            }
        } elseif ($type === 'attendance') {
            require_perm('attendanceRead');
            fputcsv($out, ['Date', 'Student ID', 'Course', 'Status', 'Note', 'Marked By']);
            $qSt = db()->prepare("SELECT a.* FROM attendance a JOIN students s ON s.id = a.student_id WHERE 1=1{$bsScope['sql']} ORDER BY a.att_date DESC");
            $qSt->execute($bsScope['params']);
            foreach ($qSt as $a) {
                fputcsv($out, array_map('csv_cell', [
                    $a['att_date'], $a['student_id'], $a['course'], $a['status'], $a['note'], $a['marked_by'],
                ]));
            }
        } elseif ($type === 'payroll') {
            require_perm('hrRead');
            fputcsv($out, ['Slip No', 'Month', 'Staff', 'Designation', 'Base', 'Bonus', 'Deductions', 'Absent Days', 'Net', 'Status', 'Paid Date']);
            $qSt = db()->prepare("SELECT * FROM payroll_records WHERE 1=1{$bScope['sql']} ORDER BY pay_month DESC, id DESC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $r) {
                fputcsv($out, array_map('csv_cell', [
                    $r['slip_no'], $r['pay_month'], $r['staff_name'], $r['designation'],
                    $r['base_salary'], $r['bonus'], $r['deductions'], $r['absent_days'],
                    $r['net_salary'], $r['status'], $r['paid_date'] ?? '',
                ]));
            }
        } elseif ($type === 'library') {
            fputcsv($out, ['ID', 'Title', 'Author', 'ISBN', 'Category', 'Shelf', 'Total Copies', 'Available']);
            foreach (db()->query('SELECT * FROM library_books ORDER BY title ASC') as $b) {
                fputcsv($out, array_map('csv_cell', [
                    $b['id'], $b['title'], $b['author'], $b['isbn'], $b['category'], $b['shelf'], $b['total_copies'], $b['available_copies'],
                ]));
            }
        } elseif ($type === 'assets') {
            fputcsv($out, ['Asset Tag', 'Name', 'Category', 'Location', 'Condition', 'Purchase Date', 'Cost', 'Assigned To']);
            $qSt = db()->prepare("SELECT * FROM assets WHERE 1=1{$bScope['sql']} ORDER BY asset_tag ASC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $a) {
                fputcsv($out, array_map('csv_cell', [
                    $a['asset_tag'], $a['name'], $a['category'], $a['location'], $a['condition_status'], $a['purchase_date'], $a['cost'], $a['assigned_to'],
                ]));
            }
        } elseif ($type === 'tickets') {
            fputcsv($out, ['Ticket No', 'Student ID', 'Subject', 'Category', 'Priority', 'Status', 'Created Date']);
            $qSt = db()->prepare("SELECT t.* FROM tickets t JOIN students s ON s.id = t.student_id WHERE 1=1{$bsScope['sql']} ORDER BY t.id DESC");
            $qSt->execute($bsScope['params']);
            foreach ($qSt as $t) {
                fputcsv($out, array_map('csv_cell', [
                    $t['ticket_no'], $t['student_id'], $t['subject'], $t['category'], $t['priority'], $t['status'], $t['created_date'],
                ]));
            }
        } elseif ($type === 'defaulters') {
            require_perm('feesRead');
            fputcsv($out, ['Student ID', 'Name', 'Guardian', 'Phone', 'Course', 'Batch', 'Net Fee', 'Paid', 'Arrears', 'Enrolled', 'Status']);
            $qSt = db()->prepare("SELECT * FROM students WHERE status != 'Dropped'{$bScope['sql']} ORDER BY id DESC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $s) {
                $arr = student_arrears($s);
                if ($arr <= 0) continue;
                fputcsv($out, array_map('csv_cell', [
                    $s['id'], $s['name'], $s['fname'], $s['phone'], $s['category'], $s['batch'],
                    student_net_fee($s), $s['paid'], $arr, $s['enroll_date'], $s['status'],
                ]));
            }
        } elseif ($type === 'batches') {
            fputcsv($out, ['ID', 'Batch Name', 'Course', 'Shift', 'Instructor', 'Room', 'Start Date', 'End Date', 'Capacity', 'Status']);
            $qSt = db()->prepare("SELECT * FROM batches WHERE 1=1{$bScope['sql']} ORDER BY id DESC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $b) {
                fputcsv($out, array_map('csv_cell', [
                    $b['id'], $b['name'], $b['course'], $b['shift'], $b['instructor'], $b['room'],
                    $b['start_date'], $b['end_date'], $b['capacity'], $b['status'],
                ]));
            }
        } elseif ($type === 'alumni') {
            fputcsv($out, ['ID', 'Name', 'Course', 'Year', 'Status', 'Employer', 'Role', 'Monthly Package', 'City', 'Phone', 'Email']);
            foreach (db()->query('SELECT * FROM alumni ORDER BY graduation_year DESC, id DESC') as $a) {
                fputcsv($out, array_map('csv_cell', [
                    $a['id'], $a['name'], $a['course'], $a['graduation_year'], $a['employment_status'],
                    $a['employer'], $a['role_title'], $a['package_monthly'], $a['city'], $a['phone'], $a['email'],
                ]));
            }
        } elseif ($type === 'gate_passes') {
            fputcsv($out, ['Pass No', 'Student ID', 'Type', 'Date', 'Out Time', 'Expected Return', 'Actual Return', 'Reason', 'Approved By', 'Status']);
            $qSt = db()->prepare("SELECT * FROM gate_passes WHERE 1=1{$bScope['sql']} ORDER BY id DESC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $g) {
                fputcsv($out, array_map('csv_cell', [
                    $g['pass_no'], $g['student_id'], $g['pass_type'], $g['issued_date'], $g['out_time'],
                    $g['expected_return'], $g['actual_return'], $g['reason'], $g['approved_by'], $g['status'],
                ]));
            }
        } elseif ($type === 'transport') {
            fputcsv($out, ['Allocation ID', 'Route ID', 'Student ID', 'Stop', 'Monthly Fee', 'Start Date', 'Status']);
            $qSt = db()->prepare("SELECT a.* FROM transport_allocations a JOIN transport_routes r ON r.id = a.route_id WHERE 1=1{$brScope['sql']} ORDER BY a.id DESC");
            $qSt->execute($brScope['params']);
            foreach ($qSt as $t) {
                fputcsv($out, array_map('csv_cell', [
                    $t['id'], $t['route_id'], $t['student_id'], $t['stop_name'], $t['monthly_fee'], $t['start_date'], $t['status'],
                ]));
            }
        } elseif ($type === 'syllabus') {
            fputcsv($out, ['Course', 'Unit #', 'Title', 'Planned Hours', 'Instructor', 'Target Date', 'Status', 'Completed Date']);
            foreach (db()->query('SELECT * FROM syllabus_units ORDER BY course ASC, unit_no ASC') as $u) {
                fputcsv($out, array_map('csv_cell', [
                    $u['course'], $u['unit_no'], $u['title'], $u['planned_hours'], $u['instructor'],
                    $u['target_date'], $u['status'], $u['completed_date'],
                ]));
            }
        } elseif ($type === 'store') {
            fputcsv($out, ['SKU', 'Item', 'Category', 'Unit Price', 'Stock Qty', 'Reorder Level', 'Supplier', 'Updated']);
            $qSt = db()->prepare("SELECT * FROM store_items WHERE 1=1{$bScope['sql']} ORDER BY name ASC");
            $qSt->execute($bScope['params']);
            foreach ($qSt as $i) {
                fputcsv($out, array_map('csv_cell', [
                    $i['sku'], $i['name'], $i['category'], $i['unit_price'], $i['stock_qty'],
                    $i['reorder_level'], $i['supplier'], $i['updated_at'],
                ]));
            }
        } elseif ($type === 'guardian_logs') {
            fputcsv($out, ['Date', 'Student ID', 'Contact Person', 'Phone', 'Channel', 'Topic', 'Summary', 'Follow-Up', 'Status', 'Logged By']);
            $qSt = db()->prepare("SELECT l.* FROM guardian_logs l JOIN students s ON s.id = l.student_id WHERE 1=1{$bsScope['sql']} ORDER BY l.id DESC");
            $qSt->execute($bsScope['params']);
            foreach ($qSt as $l) {
                fputcsv($out, array_map('csv_cell', [
                    $l['log_date'], $l['student_id'], $l['contact_person'], $l['phone'], $l['channel'],
                    $l['topic'], $l['summary'], $l['follow_up_date'], $l['status'], $l['logged_by'],
                ]));
            }
        } elseif ($type === 'branches') {
            if (($user['role'] ?? '') !== 'super_admin') {
                fputcsv($out, ['Access denied']);
                fclose($out);
                exit;
            }
            $month = current_month();
            fputcsv($out, ['Code', 'Branch Name', 'City', 'Manager', 'Phone', 'Status', 'HQ', 'Active Students', 'Total Students', 'Month Income', 'Month Expense', 'Net Cashflow', 'Arrears', 'Monthly Target', 'Target %']);
            foreach (all_branches(false) as $b) {
                $bid = (int) $b['id'];
                $stAct = db()->prepare("SELECT COUNT(*) FROM students WHERE branch_id = ? AND status = 'Active'");
                $stAct->execute([$bid]);
                $actCount = (int) $stAct->fetchColumn();
                $stAll = db()->prepare('SELECT COUNT(*) FROM students WHERE branch_id = ?');
                $stAll->execute([$bid]);
                $allCount = (int) $stAll->fetchColumn();
                $arrStmt = db()->prepare("SELECT COALESCE(SUM(CASE WHEN (total_fee - discount - paid) > 0 THEN (total_fee - discount - paid) ELSE 0 END), 0) FROM students WHERE branch_id = ? AND status != 'Dropped'");
                $arrStmt->execute([$bid]);
                $arrears = (float) $arrStmt->fetchColumn();
                $txS = db()->prepare('SELECT tx_type, COALESCE(SUM(amount),0) AS tot FROM transactions WHERE branch_id = ? AND tx_date LIKE ? GROUP BY tx_type');
                $txS->execute([$bid, $month . '%']);
                $inc = 0.0; $exp = 0.0;
                foreach ($txS->fetchAll() as $tr) {
                    if ($tr['tx_type'] === 'income') $inc = (float) $tr['tot'];
                    else $exp = (float) $tr['tot'];
                }
                $target = (float) ($b['monthly_target_revenue'] ?? 0);
                $pct = $target > 0 ? round(($inc / $target) * 100, 1) : 0;
                fputcsv($out, array_map('csv_cell', [
                    $b['branch_code'], $b['name'], $b['city'], $b['manager_name'], $b['phone'],
                    $b['status'], (int) $b['is_head_office'] === 1 ? 'Yes' : 'No',
                    $actCount, $allCount, $inc, $exp, $inc - $exp, $arrears, $target, $pct . '%',
                ]));
            }
        }
        fclose($out);
        exit;
    }
}

function handle_post_action(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    verify_csrf();
    $pdo = db();
    $action = (string) ($_POST['action'] ?? '');
    $returnTab = preg_replace('/[^a-z_]/', '', (string) ($_POST['return_tab'] ?? 'dashboard'));
    $back = 'index.php?tab=' . ($returnTab !== '' ? $returnTab : 'dashboard');

    // --- FIRST-RUN ADMIN SETUP (locks permanently once a super_admin exists) ---
    if ($action === 'setup_admin') {
        if (has_admin_account()) {
            flash('Admin account already configured.', 'warning');
            redirect('index.php');
        }
        $name = trim((string) ($_POST['name'] ?? 'Administrator'));
        $username = strtolower(trim((string) ($_POST['username'] ?? 'admin')));
        $password = (string) ($_POST['password'] ?? '');
        $loadDemo = !empty($_POST['load_demo']);
        if ($username === '' || strlen($password) < 6) {
            flash('Username is required and password must be at least 6 characters.', 'error');
            redirect('index.php');
        }
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, role, name, active) VALUES (?, ?, ?, ?, 1)');
        $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), 'super_admin', $name !== '' ? $name : 'Administrator']);
        $newId = (int) $pdo->lastInsertId();
        if ($loadDemo) {
            seed_sample_data();
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = $newId;
        $_SESSION['login_scope'] = 'admin';
        log_activity('Initial administrator account created.', 'success', $username);
        flash('Setup complete. Welcome to The Charagh Academy Portal!', 'success');
        redirect('index.php?tab=dashboard');
    }

    // --- AUTH (strictly isolated CMS [student/teacher] & Admin [super_admin] routes) ---
    if ($action === 'login_cms' || $action === 'login_admin') {
        $routeMode = (string) ($_GET['login'] ?? '');
        $loginScope = $action === 'login_admin' ? 'admin' : 'cms';
        $loginRedirect = 'index.php?login=' . $loginScope;

        // Block mismatched URL route vs POST action (prevents hidden-field tampering)
        if ($routeMode !== $loginScope) {
            flash('Invalid sign-in route.', 'error');
            redirect('index.php?login=' . ($routeMode === 'admin' ? 'admin' : 'cms'));
        }

        $username = strtolower(trim((string) ($_POST['username'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if ($username !== '' && is_login_locked($username)) {
            flash('Too many failed sign-in attempts. Please wait 10 minutes and try again.', 'error');
            redirect($loginRedirect);
        }

        $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(username) = ? AND active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        $role = $user ? strtolower(trim((string) ($user['role'] ?? ''))) : '';
        $roleAllowed = $user && (
            ($loginScope === 'cms' && $role !== 'super_admin' && $role !== '') ||
            ($loginScope === 'admin' && $role === 'super_admin')
        );

        $passOk = $user && password_verify($password, (string) $user['password_hash']);
        if (!$user || !$passOk || !$roleAllowed) {
            if ($username !== '') {
                record_failed_login($username);
            }
            if ($passOk && !$roleAllowed) {
                flash(
                    $loginScope === 'cms'
                        ? 'Admin accounts cannot sign in here. Please use the lock icon in the footer.'
                        : 'Student, teacher, and staff accounts cannot sign in here. Please use CMS Login.',
                    'error'
                );
            } else {
                flash(
                    $loginScope === 'cms'
                        ? 'Invalid CMS username or password.'
                        : 'Invalid admin username or password.',
                    'error'
                );
            }
            redirect($loginRedirect);
        }

        clear_failed_logins($username);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['login_scope'] = $loginScope;
        log_activity('Signed into portal (' . $loginScope . ').', 'success', $user['username']);
        flash('Welcome back, ' . $user['name'] . '.', 'success');
        redirect('index.php?tab=' . ($role === 'student' ? 'student_portal' : 'dashboard'));
    }

    // Explicitly reject any legacy/unscoped login POST
    if ($action === 'login') {
        flash('Please use the CMS Login button or footer Admin lock icon to sign in.', 'error');
        redirect('website.php');
    }

    if ($action === 'logout') {
        if (current_user()) {
            log_activity('Signed out of portal.', 'info');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?: '',
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }
        session_destroy();
        redirect('index.php');
    }

    // All remaining actions require authentication
    $user = require_login();

    // --- PROFILE ---
    if ($action === 'update_profile') {
        $name = trim((string) ($_POST['name'] ?? $user['name']));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?');
        $stmt->execute([$name, $email, $phone, (int) $user['id']]);
        log_activity('Updated profile details.', 'info');
        flash('Profile updated.', 'success');
        redirect('index.php?tab=profile');
    }

    if ($action === 'change_password') {
        $old = (string) ($_POST['old_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        if (!password_verify($old, (string) $user['password_hash'])) {
            flash('Current password is incorrect.', 'error');
            redirect('index.php?tab=profile');
        }
        if (strlen($new) < 6) {
            flash('New password must be at least 6 characters.', 'warning');
            redirect('index.php?tab=profile');
        }
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), (int) $user['id']]);
        log_activity('Changed account password.', 'warning');
        flash('Password updated securely.', 'success');
        redirect('index.php?tab=profile');
    }

    // --- STUDENT SELF-SUBMISSIONS ---
    if ($action === 'student_submit_assignment' && $user['role'] === 'student') {
        $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
        $content = trim((string) ($_POST['content'] ?? ''));
        $linkUrl = safe_url((string) ($_POST['link_url'] ?? ''));
        if ($assignmentId <= 0 || $content === '') {
            flash('Please write your assignment response.', 'warning');
            redirect('index.php?tab=student_portal');
        }
        $stmt = $pdo->prepare('INSERT INTO submissions (assignment_id, student_id, submitted_date, content, link_url, status) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$assignmentId, (int) $user['student_id'], today_iso(), $content, $linkUrl, 'Submitted']);
        log_activity("Submitted assignment #{$assignmentId}", 'success');
        flash('Assignment submitted!', 'success');
        redirect('index.php?tab=student_portal');
    }

    if ($action === 'student_submit_quiz' && $user['role'] === 'student') {
        $testId = (int) ($_POST['test_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM tests WHERE id = ? AND is_published = 1');
        $stmt->execute([$testId]);
        $test = $stmt->fetch();
        if (!$test) {
            flash('Assessment not available.', 'error');
            redirect('index.php?tab=student_portal');
        }
        $qs = json_decode((string) $test['questions_json'], true) ?: [];
        $picked = $_POST['ans'] ?? [];
        $obtained = 0;
        $total = 0;
        $review = [];
        foreach ($qs as $idx => $q) {
            $marks = max(1, (int) ($q['marks'] ?? 1));
            $total += $marks;
            $sel = isset($picked[$idx]) && $picked[$idx] !== '' ? (int) $picked[$idx] : null;
            if ($sel !== null && $sel === (int) $q['correct']) {
                $obtained += $marks;
            }
            $review[] = ['q' => $q['q'], 'options' => $q['options'], 'correct' => (int) $q['correct'], 'selected' => $sel, 'marks' => $marks];
        }
        $ins = $pdo->prepare('INSERT INTO test_results (test_id, test_title, student_id, score, total, speech_marks, total_speech_max, res_date, answers_json) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)');
        $ins->execute([$testId, $test['title'], (int) $user['student_id'], $obtained, $total, (int) $test['speech_max_marks'], today_iso(), json_encode($review)]);
        log_activity("Completed quiz \"{$test['title']}\" ({$obtained}/{$total})", 'success');
        flash("Assessment submitted! Score: {$obtained}/{$total}.", 'success');
        redirect('index.php?tab=student_portal');
    }

    // --- STUDENTS ---
    if ($action === 'save_student') {
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $fname = trim((string) ($_POST['fname'] ?? 'Guardian'));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $guardianPhone = trim((string) ($_POST['guardian_phone'] ?? ''));
        $cnic = trim((string) ($_POST['cnic'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        $gender = in_array($_POST['gender'] ?? 'Male', ['Male', 'Female', 'Other'], true) ? $_POST['gender'] : 'Male';
        $category = trim((string) ($_POST['category'] ?? 'Computer Science'));
        $duration = trim((string) ($_POST['duration'] ?? '3 Months'));
        $batch = in_array($_POST['batch'] ?? 'Morning', ['Morning', 'Afternoon', 'Evening', 'Weekend'], true) ? $_POST['batch'] : 'Morning';
        $totalFee = max(0.0, (float) ($_POST['total_fee'] ?? 0));
        $discount = max(0.0, (float) ($_POST['discount'] ?? 0));
        $paid = max(0.0, (float) ($_POST['paid'] ?? 0));
        $status = in_array($_POST['status'] ?? 'Active', ['Active', 'Completed', 'Suspended', 'Dropped'], true) ? $_POST['status'] : 'Active';
        $enrollDate = trim((string) ($_POST['enroll_date'] ?? today_iso()));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $portalUser = trim((string) ($_POST['portal_username'] ?? ''));
        $portalPass = trim((string) ($_POST['portal_password'] ?? ''));

        if ($name === '') {
            flash('Student name is required.', 'warning');
            redirect($back);
        }

        $uploadedPhoto = null;
        if (!empty($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $uploadedPhoto = upload_student_photo($_FILES['photo']);
            } catch (Throwable $ex) {
                flash($ex->getMessage(), 'error');
                redirect('index.php?tab=students');
            }
        }

        if ($id > 0) {
            ensure_record_branch($user, 'students', $id, 'index.php?tab=students');
            if ($uploadedPhoto !== null) {
                $stmt = $pdo->prepare('UPDATE students SET name=?, fname=?, phone=?, guardian_phone=?, cnic=?, address=?, gender=?, category=?, duration=?, batch=?, total_fee=?, discount=?, paid=?, enroll_date=?, status=?, notes=?, photo=? WHERE id=?');
                $stmt->execute([$name, $fname, $phone, $guardianPhone, $cnic, $address, $gender, $category, $duration, $batch, $totalFee, $discount, $paid, $enrollDate, $status, $notes, $uploadedPhoto, $id]);
            } else {
                $stmt = $pdo->prepare('UPDATE students SET name=?, fname=?, phone=?, guardian_phone=?, cnic=?, address=?, gender=?, category=?, duration=?, batch=?, total_fee=?, discount=?, paid=?, enroll_date=?, status=?, notes=? WHERE id=?');
                $stmt->execute([$name, $fname, $phone, $guardianPhone, $cnic, $address, $gender, $category, $duration, $batch, $totalFee, $discount, $paid, $enrollDate, $status, $notes, $id]);
            }
            log_activity("Updated student #{$id}: {$name}", 'info');
            flash('Student record updated.', 'success');
        } else {
            $targetBranch = target_branch_for_insert($user);
            $creds = build_student_credentials($name, $portalUser, $portalPass);
            $uname = $creds['username'];
            $initialPass = $creds['password'];
            $stmt = $pdo->prepare('INSERT INTO students (name, fname, phone, guardian_phone, cnic, address, gender, category, duration, batch, total_fee, discount, paid, enroll_date, status, notes, photo, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$name, $fname, $phone, $guardianPhone, $cnic, $address, $gender, $category, $duration, $batch, $totalFee, $discount, $paid, $enrollDate, $status, $notes, $uploadedPhoto ?? '', $targetBranch]);
            $newId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO users (username, password_hash, role, name, phone, student_id, active, branch_id) VALUES (?,?,?,?,?,?,1,?)')
                ->execute([$uname, password_hash($initialPass, PASSWORD_DEFAULT), 'student', $name, $phone, $newId, $targetBranch]);
            if ($paid > 0) {
                $recNo = 'REC-' . substr((string) time(), -6);
                $arrearsAfter = max(0.0, ($totalFee - $discount) - $paid);
                $pdo->prepare('INSERT INTO fee_payments (receipt_no, student_id, student_name, course, amount, method, pay_date, note, received_by, arrears_after, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$recNo, $newId, $name, $category, $paid, 'Cash', $enrollDate, 'Admission deposit', $user['name'], $arrearsAfter, $targetBranch]);
                $pdo->prepare('INSERT INTO transactions (tx_type, amount, category, description, tx_date, reference_receipt, branch_id) VALUES (?,?,?,?,?,?,?)')
                    ->execute(['income', $paid, 'Student Fees', "Admission fee from {$name} (Reg #{$newId})", $enrollDate, $recNo, $targetBranch]);
            }
            log_activity("Enrolled student #{$newId}: {$name} (" . branch_name($targetBranch) . ")", 'success');
            flash("Enrolled {$name} (#{$newId}) in " . branch_name($targetBranch) . ". Login Username: {$uname} | Password: {$initialPass}", 'success');
        }
        redirect('index.php?tab=students');
    }

    if ($action === 'delete_student') {
        require_perm('studentsDelete');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'students', $id, 'index.php?tab=students');
        $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
        $pdo->prepare("DELETE FROM users WHERE student_id = ? AND role = 'student'")->execute([$id]);
        log_activity("Deleted student #{$id}", 'warning');
        flash('Student deleted.', 'info');
        redirect('index.php?tab=students');
    }

    // --- INQUIRIES CRM ---
    if ($action === 'save_inquiry') {
        require_perm('inquiriesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $course = trim((string) ($_POST['course'] ?? ''));
        $source = trim((string) ($_POST['source'] ?? 'Walk-in'));
        $status = trim((string) ($_POST['status'] ?? 'New'));
        $followUp = trim((string) ($_POST['follow_up_date'] ?? today_iso()));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($id > 0) {
            ensure_record_branch($user, 'inquiries', $id, 'index.php?tab=inquiries');
            $pdo->prepare('UPDATE inquiries SET name=?, phone=?, email=?, course=?, source=?, status=?, follow_up_date=?, notes=? WHERE id=?')
                ->execute([$name, $phone, $email, $course, $source, $status, $followUp, $notes, $id]);
            flash('Inquiry updated.', 'success');
        } else {
            $targetBranch = target_branch_for_insert($user);
            $pdo->prepare('INSERT INTO inquiries (name, phone, email, course, source, status, follow_up_date, created_date, notes, assigned_to, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$name, $phone, $email, $course, $source, $status, $followUp, today_iso(), $notes, $user['name'], $targetBranch]);
            log_activity("Added inquiry: {$name} ({$course})", 'success');
            flash('Inquiry added.', 'success');
        }
        redirect('index.php?tab=inquiries');
    }

    if ($action === 'convert_inquiry') {
        require_perm('inquiriesWrite');
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'inquiries', $id, 'index.php?tab=inquiries');
        $stmt = $pdo->prepare('SELECT * FROM inquiries WHERE id = ?');
        $stmt->execute([$id]);
        $lead = $stmt->fetch();
        if (!$lead || $lead['status'] === 'Converted') {
            flash('Lead not eligible for conversion.', 'warning');
            redirect('index.php?tab=inquiries');
        }
        $cStmt = $pdo->prepare('SELECT * FROM courses WHERE name = ? LIMIT 1');
        $cStmt->execute([$lead['course']]);
        $course = $cStmt->fetch();
        $fee = $course ? (float) $course['default_fee'] : 15000.0;
        $dur = $course ? (string) $course['duration'] : '3 Months';

        $leadBranch = (int) ($lead['branch_id'] ?? target_branch_for_insert($user));
        if ($leadBranch <= 0) $leadBranch = target_branch_for_insert($user);
        $creds = build_student_credentials((string) $lead['name']);
        $uname = $creds['username'];
        $tempPass = $creds['password'];
        $pdo->prepare('INSERT INTO students (name, fname, phone, gender, category, duration, batch, total_fee, discount, paid, enroll_date, status, notes, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$lead['name'], 'Guardian', $lead['phone'], 'Male', $lead['course'], $dur, 'Morning', $fee, 0, 0, today_iso(), 'Active', "Converted from lead #{$id}", $leadBranch]);
        $newId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO users (username, password_hash, role, name, email, phone, student_id, active, branch_id) VALUES (?,?,?,?,?,?,?,1,?)')
            ->execute([$uname, password_hash($tempPass, PASSWORD_DEFAULT), 'student', $lead['name'], $lead['email'], $lead['phone'], $newId, $leadBranch]);
        $pdo->prepare("UPDATE inquiries SET status = 'Converted', converted_student_id = ? WHERE id = ?")->execute([$newId, $id]);
        log_activity("Converted lead #{$id} ({$lead['name']}) to Student #{$newId}", 'success');
        flash("Converted {$lead['name']} to Student #{$newId}. Login Username: {$uname} | Password: {$tempPass}", 'success');
        redirect('index.php?tab=inquiries');
    }

    if ($action === 'delete_inquiry') {
        require_perm('inquiriesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'inquiries', $id, 'index.php?tab=inquiries');
        $pdo->prepare('DELETE FROM inquiries WHERE id = ?')->execute([$id]);
        flash('Inquiry deleted.', 'info');
        redirect('index.php?tab=inquiries');
    }

    // --- ATTENDANCE ---
    if ($action === 'save_attendance') {
        require_perm('attendanceWrite');
        $date = trim((string) ($_POST['att_date'] ?? today_iso()));
        $statuses = $_POST['status'] ?? [];
        $notes = $_POST['note'] ?? [];
        $coursesMap = $_POST['course'] ?? [];
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'mysql'
            ? 'REPLACE INTO attendance (id, att_date, student_id, course, status, note, marked_by) VALUES (?,?,?,?,?,?,?)'
            : 'INSERT OR REPLACE INTO attendance (id, att_date, student_id, course, status, note, marked_by) VALUES (?,?,?,?,?,?,?)';
        $stmt = $pdo->prepare($sql);
        $count = 0;
        foreach ($statuses as $sid => $stVal) {
            if (!in_array($stVal, ['Present', 'Absent', 'Late', 'Leave'], true)) {
                continue;
            }
            $sidInt = (int) $sid;
            if (($user['role'] ?? '') !== 'super_admin') {
                $chkB = $pdo->prepare('SELECT branch_id FROM students WHERE id = ? LIMIT 1');
                $chkB->execute([$sidInt]);
                if (!can_access_branch($user, (int) $chkB->fetchColumn())) {
                    continue;
                }
            }
            $stmt->execute(["{$date}_{$sidInt}", $date, $sidInt, (string) ($coursesMap[$sid] ?? ''), $stVal, trim((string) ($notes[$sid] ?? '')), $user['name']]);
            $count++;
        }
        log_activity("Marked attendance for {$count} student(s) on {$date}", 'success');
        flash("Saved attendance for {$count} student(s).", 'success');
        redirect('index.php?tab=attendance&date=' . urlencode($date));
    }

    // --- TIMETABLE ---
    if ($action === 'save_timetable') {
        require_perm('timetableWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $course = trim((string) ($_POST['course'] ?? ''));
        $batch = trim((string) ($_POST['batch'] ?? 'Morning'));
        $days = array_values(array_intersect((array) ($_POST['days'] ?? []), ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']));
        $start = trim((string) ($_POST['start_time'] ?? '09:00'));
        $end = trim((string) ($_POST['end_time'] ?? '10:30'));
        $room = trim((string) ($_POST['room'] ?? ''));
        $instructor = trim((string) ($_POST['instructor'] ?? ''));
        $topic = trim((string) ($_POST['topic'] ?? ''));
        if (empty($days) || $end <= $start) {
            flash('Select at least one day and ensure end time is after start time.', 'warning');
            redirect('index.php?tab=timetable');
        }
        // Check room & instructor conflicts
        $existing = $pdo->query('SELECT * FROM timetable')->fetchAll();
        foreach ($existing as $slot) {
            if ((int) $slot['id'] === $id) continue;
            $slotDays = json_decode((string) $slot['days_json'], true) ?: [];
            $sharedDays = array_intersect($days, $slotDays);
            if (!empty($sharedDays) && time_overlap($start, $end, (string) $slot['start_time'], (string) $slot['end_time'])) {
                if (strcasecmp($slot['room'], $room) === 0) {
                    flash("Room conflict: {$room} is already booked on " . implode(', ', $sharedDays) . " ({$slot['start_time']}-{$slot['end_time']}).", 'error');
                    redirect('index.php?tab=timetable');
                }
                if (strcasecmp($slot['instructor'], $instructor) === 0) {
                    flash("Instructor conflict: {$instructor} is already teaching on " . implode(', ', $sharedDays) . " ({$slot['start_time']}-{$slot['end_time']}).", 'error');
                    redirect('index.php?tab=timetable');
                }
            }
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE timetable SET course=?, batch=?, days_json=?, start_time=?, end_time=?, room=?, instructor=?, topic=? WHERE id=?')
                ->execute([$course, $batch, json_encode($days), $start, $end, $room, $instructor, $topic, $id]);
            flash('Timetable slot updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO timetable (course, batch, days_json, start_time, end_time, room, instructor, topic) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$course, $batch, json_encode($days), $start, $end, $room, $instructor, $topic]);
            flash('Timetable slot added.', 'success');
        }
        redirect('index.php?tab=timetable');
    }

    if ($action === 'delete_timetable') {
        require_perm('timetableWrite');
        $pdo->prepare('DELETE FROM timetable WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Timetable slot removed.', 'info');
        redirect('index.php?tab=timetable');
    }

    // --- FEES & INSTALLMENTS ---
    if ($action === 'collect_fee') {
        require_perm('feesWrite');
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $amount = (float) ($_POST['amount'] ?? 0);
        $method = trim((string) ($_POST['method'] ?? 'Cash'));
        $payDate = trim((string) ($_POST['pay_date'] ?? today_iso()));
        $note = trim((string) ($_POST['note'] ?? ''));
        $instId = (int) ($_POST['installment_id'] ?? 0);

        ensure_student_branch($user, $studentId, 'index.php?tab=fees');
        $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
        $stmt->execute([$studentId]);
        $st = $stmt->fetch();
        if (!$st || $amount <= 0) {
            flash('Invalid student or payment amount.', 'warning');
            redirect('index.php?tab=fees');
        }
        $arrears = student_arrears($st);
        if ($amount > $arrears) {
            $amount = $arrears;
        }
        $newPaid = (float) $st['paid'] + $amount;
        $arrearsAfter = max(0.0, $arrears - $amount);
        $recNo = 'REC-' . substr((string) time(), -6);

        $stBranch = (int) ($st['branch_id'] ?? target_branch_for_insert($user));
        if ($stBranch <= 0) $stBranch = default_branch_id();
        $pdo->prepare('UPDATE students SET paid = ? WHERE id = ?')->execute([$newPaid, $studentId]);
        $pdo->prepare('INSERT INTO fee_payments (receipt_no, student_id, student_name, course, amount, method, pay_date, note, received_by, arrears_after, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$recNo, $studentId, $st['name'], $st['category'], $amount, $method, $payDate, $note, $user['name'], $arrearsAfter, $stBranch]);
        $pdo->prepare('INSERT INTO transactions (tx_type, amount, category, description, tx_date, reference_receipt, branch_id) VALUES (?,?,?,?,?,?,?)')
            ->execute(['income', $amount, 'Student Fees', "Fee from {$st['name']} (#{$studentId}) via {$method}", $payDate, $recNo, $stBranch]);
        if ($instId > 0) {
            $pdo->prepare("UPDATE installments SET status='Paid', paid_date=?, receipt_no=? WHERE id=?")->execute([$payDate, $recNo, $instId]);
        }
        log_activity("Collected " . fmt_rs($amount) . " from {$st['name']} ({$recNo})", 'success');
        flash("Payment recorded! Receipt: {$recNo}", 'success');
        redirect('index.php?tab=fees');
    }

    if ($action === 'add_installment') {
        require_perm('feesWrite');
        $pdo->prepare('INSERT INTO installments (student_id, label, amount, due_date, status) VALUES (?,?,?,?,?)')
            ->execute([(int) ($_POST['student_id'] ?? 0), trim((string) ($_POST['label'] ?? 'Installment')), max(1.0, (float) ($_POST['amount'] ?? 0)), trim((string) ($_POST['due_date'] ?? today_iso())), 'Pending']);
        flash('Installment scheduled.', 'success');
        redirect('index.php?tab=fees&sub=installments');
    }

    if ($action === 'delete_installment') {
        require_perm('feesWrite');
        $pdo->prepare('DELETE FROM installments WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Installment deleted.', 'info');
        redirect('index.php?tab=fees&sub=installments');
    }

    // --- FINANCES & RECURRING ---
    if ($action === 'save_transaction') {
        require_perm('viewRevenue');
        $type = ($_POST['tx_type'] ?? 'expense') === 'income' ? 'income' : 'expense';
        $txBranch = target_branch_for_insert($user);
        $pdo->prepare('INSERT INTO transactions (tx_type, amount, category, description, tx_date, branch_id) VALUES (?,?,?,?,?,?)')
            ->execute([$type, max(1.0, (float) ($_POST['amount'] ?? 0)), trim((string) ($_POST['category'] ?? 'Other')), trim((string) ($_POST['description'] ?? '')), trim((string) ($_POST['tx_date'] ?? today_iso())), $txBranch]);
        log_activity("Logged {$type}: " . trim((string) ($_POST['description'] ?? '')), 'success');
        flash('Transaction saved.', 'success');
        redirect('index.php?tab=finances');
    }

    if ($action === 'delete_transaction') {
        require_perm('viewRevenue');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'transactions', $id, 'index.php?tab=finances');
        $pdo->prepare('DELETE FROM transactions WHERE id = ?')->execute([$id]);
        flash('Transaction deleted.', 'info');
        redirect('index.php?tab=finances');
    }

    if ($action === 'add_recurring') {
        require_perm('viewRevenue');
        $pdo->prepare('INSERT INTO recurring_expenses (title, category, amount, day_of_month) VALUES (?,?,?,?)')
            ->execute([trim((string) ($_POST['title'] ?? '')), trim((string) ($_POST['category'] ?? 'Other')), max(1.0, (float) ($_POST['amount'] ?? 0)), max(1, min(28, (int) ($_POST['day_of_month'] ?? 1)))]);
        flash('Recurring bill template saved.', 'success');
        redirect('index.php?tab=finances');
    }

    if ($action === 'post_recurring') {
        require_perm('viewRevenue');
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM recurring_expenses WHERE id = ?');
        $stmt->execute([$id]);
        $rec = $stmt->fetch();
        $month = current_month();
        if ($rec && $rec['last_posted_month'] !== $month) {
            $pdo->prepare('INSERT INTO transactions (tx_type, amount, category, description, tx_date, branch_id) VALUES (?,?,?,?,?,?)')
                ->execute(['expense', (float) $rec['amount'], $rec['category'], "{$rec['title']} ({$month})", today_iso(), target_branch_for_insert($user)]);
            $pdo->prepare('UPDATE recurring_expenses SET last_posted_month = ? WHERE id = ?')->execute([$month, $id]);
            log_activity("Posted recurring bill: {$rec['title']}", 'info');
            flash("Posted {$rec['title']} for {$month}.", 'success');
        }
        redirect('index.php?tab=finances');
    }

    // --- HR & PAYROLL ---
    if ($action === 'save_staff') {
        require_perm('hrWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $data = [
            trim((string) ($_POST['name'] ?? '')),
            trim((string) ($_POST['designation'] ?? 'Instructor')),
            trim((string) ($_POST['department'] ?? 'Administration')),
            trim((string) ($_POST['phone'] ?? '')),
            trim((string) ($_POST['cnic'] ?? '')),
            trim((string) ($_POST['joining_date'] ?? today_iso())),
            max(0.0, (float) ($_POST['monthly_salary'] ?? 0)),
            trim((string) ($_POST['bank_details'] ?? '')),
            !empty($_POST['active']) ? 1 : 0,
        ];
        if ($id > 0) {
            ensure_record_branch($user, 'staff_profiles', $id, 'index.php?tab=hr_payroll');
            $data[] = $id;
            $pdo->prepare('UPDATE staff_profiles SET name=?, designation=?, department=?, phone=?, cnic=?, joining_date=?, monthly_salary=?, bank_details=?, active=? WHERE id=?')->execute($data);
            flash('Staff profile updated.', 'success');
        } else {
            $data[] = target_branch_for_insert($user);
            $pdo->prepare('INSERT INTO staff_profiles (name, designation, department, phone, cnic, joining_date, monthly_salary, bank_details, active, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($data);
            flash('Staff member added.', 'success');
        }
        redirect('index.php?tab=hr_payroll');
    }

    if ($action === 'generate_payroll') {
        require_perm('hrWrite');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_POST['pay_month'] ?? '')) ? (string) $_POST['pay_month'] : current_month();
        $bScope = branch_scope_sql($user);
        $sStmt = $pdo->prepare("SELECT * FROM staff_profiles WHERE active = 1{$bScope['sql']}");
        $sStmt->execute($bScope['params']);
        $activeStaff = $sStmt->fetchAll();
        $created = 0;
        foreach ($activeStaff as $s) {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM payroll_records WHERE staff_id = ? AND pay_month = ?');
            $chk->execute([(int) $s['id'], $month]);
            if ((int) $chk->fetchColumn() > 0) continue;
            $slipNo = 'PAY-' . str_replace('-', '', $month) . '-' . str_pad((string) $s['id'], 3, '0', STR_PAD_LEFT);
            $sfBranch = (int) ($s['branch_id'] ?? target_branch_for_insert($user));
            if ($sfBranch <= 0) $sfBranch = default_branch_id();
            $pdo->prepare('INSERT INTO payroll_records (slip_no, staff_id, staff_name, designation, pay_month, base_salary, net_salary, status, branch_id) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$slipNo, (int) $s['id'], $s['name'], $s['designation'], $month, (float) $s['monthly_salary'], (float) $s['monthly_salary'], 'Pending', $sfBranch]);
            $created++;
        }
        log_activity("Generated {$created} payroll slip(s) for {$month}", 'success');
        flash("Generated {$created} salary slip(s) for {$month}.", 'success');
        redirect('index.php?tab=hr_payroll&month=' . urlencode($month));
    }

    if ($action === 'adjust_payroll') {
        require_perm('hrWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'payroll_records', $id, 'index.php?tab=hr_payroll');
        $stmt = $pdo->prepare('SELECT * FROM payroll_records WHERE id = ?');
        $stmt->execute([$id]);
        $rec = $stmt->fetch();
        if ($rec) {
            $bonus = max(0.0, (float) ($_POST['bonus'] ?? 0));
            $deductions = max(0.0, (float) ($_POST['deductions'] ?? 0));
            $absent = max(0, min(30, (int) ($_POST['absent_days'] ?? 0)));
            $absentCut = $absent > 0 ? round(((float) $rec['base_salary'] / 30) * $absent) : 0;
            $net = max(0.0, (float) $rec['base_salary'] + $bonus - $deductions - $absentCut);
            $pdo->prepare('UPDATE payroll_records SET bonus=?, deductions=?, absent_days=?, net_salary=?, note=? WHERE id=?')
                ->execute([$bonus, $deductions, $absent, $net, trim((string) ($_POST['note'] ?? '')), $id]);
            flash('Salary slip updated.', 'success');
        }
        redirect('index.php?tab=hr_payroll');
    }

    if ($action === 'pay_salary') {
        require_perm('hrWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'payroll_records', $id, 'index.php?tab=hr_payroll');
        $method = trim((string) ($_POST['method'] ?? 'Bank Transfer'));
        $stmt = $pdo->prepare('SELECT * FROM payroll_records WHERE id = ?');
        $stmt->execute([$id]);
        $rec = $stmt->fetch();
        if ($rec && $rec['status'] === 'Pending') {
            $recBranch = (int) ($rec['branch_id'] ?? target_branch_for_insert($user));
            if ($recBranch <= 0) $recBranch = default_branch_id();
            $pdo->prepare("UPDATE payroll_records SET status='Paid', paid_date=?, method=? WHERE id=?")->execute([today_iso(), $method, $id]);
            $pdo->prepare('INSERT INTO transactions (tx_type, amount, category, description, tx_date, branch_id) VALUES (?,?,?,?,?,?)')
                ->execute(['expense', (float) $rec['net_salary'], 'Salaries', "Salary {$rec['pay_month']} — {$rec['staff_name']} ({$rec['slip_no']}, {$method})", today_iso(), $recBranch]);
            log_activity("Paid salary {$rec['slip_no']} to {$rec['staff_name']}", 'success');
            flash('Salary marked Paid and logged in Finances.', 'success');
        }
        redirect('index.php?tab=hr_payroll');
    }

    // --- ASSIGNMENTS & MATERIALS ---
    if ($action === 'save_assignment') {
        require_perm('assignmentsWrite');
        $pdo->prepare('INSERT INTO assignments (title, course, due_date, max_marks, instructions, created_by, created_date, attachment_url) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([trim((string) ($_POST['title'] ?? '')), trim((string) ($_POST['course'] ?? '')), trim((string) ($_POST['due_date'] ?? today_iso())), max(1, (int) ($_POST['max_marks'] ?? 20)), trim((string) ($_POST['instructions'] ?? '')), $user['name'], today_iso(), safe_url((string) ($_POST['attachment_url'] ?? ''))]);
        flash('Assignment posted.', 'success');
        redirect('index.php?tab=assignments');
    }

    if ($action === 'grade_submission') {
        require_perm('assignmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $marks = max(0, (int) ($_POST['marks'] ?? 0));
        $feedback = trim((string) ($_POST['feedback'] ?? ''));
        $pdo->prepare("UPDATE submissions SET marks=?, feedback=?, graded_by=?, status='Graded' WHERE id=?")->execute([$marks, $feedback, $user['name'], $id]);
        flash('Submission graded.', 'success');
        redirect('index.php?tab=assignments');
    }

    if ($action === 'save_material') {
        require_perm('assignmentsWrite');
        $pdo->prepare('INSERT INTO study_materials (title, course, mat_type, description, url, uploaded_by, mat_date) VALUES (?,?,?,?,?,?,?)')
            ->execute([trim((string) ($_POST['title'] ?? '')), trim((string) ($_POST['course'] ?? '')), trim((string) ($_POST['mat_type'] ?? 'Notes')), trim((string) ($_POST['description'] ?? '')), safe_url((string) ($_POST['url'] ?? '')), $user['name'], today_iso()]);
        flash('Study material added.', 'success');
        redirect('index.php?tab=assignments');
    }

    // --- NOTICES ---
    if ($action === 'save_notice') {
        require_perm('noticesWrite');
        $pdo->prepare('INSERT INTO notices (title, body, audience, target_course, priority, pinned, notice_date, author) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([trim((string) ($_POST['title'] ?? '')), trim((string) ($_POST['body'] ?? '')), trim((string) ($_POST['audience'] ?? 'Everyone')), trim((string) ($_POST['target_course'] ?? '')), trim((string) ($_POST['priority'] ?? 'Normal')), !empty($_POST['pinned']) ? 1 : 0, today_iso(), $user['name']]);
        flash('Notice published.', 'success');
        redirect('index.php?tab=notices');
    }

    if ($action === 'toggle_pin_notice') {
        require_perm('noticesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE notices SET pinned = CASE WHEN pinned = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([$id]);
        redirect('index.php?tab=notices');
    }

    if ($action === 'delete_notice') {
        require_perm('noticesWrite');
        $pdo->prepare('DELETE FROM notices WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Notice deleted.', 'info');
        redirect('index.php?tab=notices');
    }

    // --- ASSESSMENTS ---
    if ($action === 'save_mcq') {
        require_perm('assessmentsWrite');
        $opts = [trim((string) ($_POST['opt0'] ?? '')), trim((string) ($_POST['opt1'] ?? '')), trim((string) ($_POST['opt2'] ?? '')), trim((string) ($_POST['opt3'] ?? ''))];
        $pdo->prepare('INSERT INTO mcq_bank (subject, question, options_json, correct_idx) VALUES (?,?,?,?)')
            ->execute([trim((string) ($_POST['subject'] ?? '')), trim((string) ($_POST['question'] ?? '')), json_encode($opts), max(0, min(3, (int) ($_POST['correct_idx'] ?? 0)))]);
        flash('Question added to MCQ Bank.', 'success');
        redirect('index.php?tab=assessments&sub=mcq');
    }

    if ($action === 'create_test_from_bank') {
        require_perm('assessmentsWrite');
        $ids = array_map('intval', (array) ($_POST['mcq_ids'] ?? []));
        if (empty($ids)) {
            flash('Select at least one MCQ from the bank.', 'warning');
            redirect('index.php?tab=assessments');
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT * FROM mcq_bank WHERE id IN ({$placeholders})");
        $stmt->execute($ids);
        $marksEach = max(1, (int) ($_POST['marks_each'] ?? 5));
        $qs = [];
        foreach ($stmt->fetchAll() as $m) {
            $qs[] = ['q' => $m['question'], 'options' => json_decode((string) $m['options_json'], true) ?: [], 'correct' => (int) $m['correct_idx'], 'marks' => $marksEach];
        }
        $pdo->prepare('INSERT INTO tests (title, category, start_date, end_date, time_per_question, is_published, enforce_window, shuffle_questions, speech_max_marks, questions_json) VALUES (?,?,?,?,?,1,0,1,?,?)')
            ->execute([trim((string) ($_POST['title'] ?? 'New Test')), trim((string) ($_POST['category'] ?? '')), today_iso(), date('Y-m-d', strtotime('+30 days')), max(15, (int) ($_POST['time_per_question'] ?? 60)), max(0, (int) ($_POST['speech_max_marks'] ?? 10)), json_encode($qs)]);
        flash('Assessment published.', 'success');
        redirect('index.php?tab=assessments');
    }

    if ($action === 'save_speech_marks') {
        require_perm('assessmentsWrite');
        $testId = (int) ($_POST['test_id'] ?? 0);
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $marks = max(0.0, (float) ($_POST['marks'] ?? 0));
        $maxMarks = max(1.0, (float) ($_POST['max_marks'] ?? 10));
        $cat = trim((string) ($_POST['speech_category'] ?? 'Fluency'));
        $desc = trim((string) ($_POST['speech_description'] ?? ''));

        $chk = $pdo->prepare('SELECT id FROM test_results WHERE test_id = ? AND student_id = ? LIMIT 1');
        $chk->execute([$testId, $studentId]);
        $existingId = $chk->fetchColumn();
        if ($existingId) {
            $pdo->prepare('UPDATE test_results SET speech_marks=?, total_speech_max=?, speech_category=?, speech_description=? WHERE id=?')
                ->execute([$marks, $maxMarks, $cat, $desc, (int) $existingId]);
        } else {
            $tStmt = $pdo->prepare('SELECT * FROM tests WHERE id = ?');
            $tStmt->execute([$testId]);
            $t = $tStmt->fetch();
            $pdo->prepare('INSERT INTO test_results (test_id, test_title, student_id, score, total, speech_marks, total_speech_max, speech_category, speech_description, res_date) VALUES (?,?,?,0,0,?,?,?,?,?)')
                ->execute([$testId, $t ? $t['title'] : 'Oral Exam', $studentId, $marks, $maxMarks, $cat, $desc, today_iso()]);
        }
        flash('Speech evaluation saved.', 'success');
        redirect('index.php?tab=assessments&sub=speech');
    }

    // --- SETTINGS (Super Admin only) ---
    if ($action === 'save_settings' && $user['role'] === 'super_admin') {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'mysql'
            ? 'REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)'
            : 'INSERT OR REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)';
        $stmt = $pdo->prepare($sql);
        foreach (['name', 'tagline', 'address', 'email', 'mobile'] as $k) {
            $stmt->execute([$k, trim((string) ($_POST[$k] ?? ''))]);
        }
        log_activity('Updated academy profile settings.', 'info');
        flash('Academy profile saved.', 'success');
        redirect('index.php?tab=settings');
    }

    if ($action === 'save_course' && $user['role'] === 'super_admin') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $fee = max(0.0, (float) ($_POST['default_fee'] ?? 15000));
        $dur = trim((string) ($_POST['duration'] ?? '3 Months'));
        $sched = trim((string) ($_POST['schedule'] ?? 'Mon–Fri'));
        $inst = trim((string) ($_POST['instructor'] ?? ''));
        if ($name !== '') {
            $pdo->prepare('INSERT INTO courses (name, default_fee, duration, schedule, instructor) VALUES (?,?,?,?,?)')
                ->execute([$name, $fee, $dur, $sched, $inst]);
            flash("Added course \"{$name}\".", 'success');
        }
        redirect('index.php?tab=settings');
    }

    if ($action === 'create_staff_user' && $user['role'] === 'super_admin') {
        $uname = strtolower(trim((string) ($_POST['username'] ?? '')));
        $pass = (string) ($_POST['password'] ?? '');
        $name = trim((string) ($_POST['name'] ?? ''));
        $reqRole = strtolower(preg_replace('/[^a-z0-9_]/i', '', trim((string) ($_POST['role'] ?? 'teacher'))));
        $validRole = ($reqRole !== '' && $reqRole !== 'student' && get_role($reqRole) !== null) ? $reqRole : 'teacher';
        $cat = trim((string) ($_POST['category'] ?? ''));
        if ($uname === '' || strlen($pass) < 6) {
            flash('Username and a password of at least 6 characters are required.', 'warning');
            redirect('index.php?tab=settings&sub=staff');
        }
        $staffBranch = (int) ($_POST['branch_id'] ?? target_branch_for_insert($user));
        if ($staffBranch <= 0 || get_branch($staffBranch) === null) {
            $staffBranch = default_branch_id();
        }
        // Leave permissions_json NULL so user inherits live from the role's checkbox matrix
        $pdo->prepare('INSERT INTO users (username, password_hash, role, name, category, active, permissions_json, branch_id) VALUES (?,?,?,?,?,1,NULL,?)')
            ->execute([$uname, password_hash($pass, PASSWORD_DEFAULT), $validRole, $name, $cat !== '' ? $cat : null, $staffBranch]);
        log_activity("Created staff account @{$uname} with role {$validRole} (" . branch_name($staffBranch) . ")", 'warning');
        flash("Created staff account @{$uname} (" . role_label($validRole) . ").", 'success');
        redirect('index.php?tab=settings&sub=staff');
    }

    if ($action === 'clear_logs' && $user['role'] === 'super_admin') {
        $pdo->exec('DELETE FROM audit_logs');
        log_activity('Audit logs cleared by administrator.', 'warning');
        flash('Audit logs cleared.', 'info');
        redirect('index.php?tab=logs');
    }

    // --- EXTENDED FULL PARITY CRUD HANDLERS ---
    if ($action === 'reset_student_password') {
        require_perm('studentsWrite');
        $sid = (int) ($_POST['student_id'] ?? 0);
        ensure_student_branch($user, $sid, 'index.php?tab=students');
        $customPass = trim((string) ($_POST['new_password'] ?? ''));
        $st = $pdo->prepare('SELECT * FROM students WHERE id = ?');
        $st->execute([$sid]);
        $student = $st->fetch();
        if (!$student) {
            flash('Student not found.', 'error');
            redirect('index.php?tab=students');
        }
        $plain = $customPass !== '' ? $customPass : bin2hex(random_bytes(4));
        if (strlen($plain) < 6) {
            flash('Password must be at least 6 characters.', 'warning');
            redirect('index.php?tab=students');
        }
        $hash = password_hash($plain, PASSWORD_DEFAULT);
        $chk = $pdo->prepare("SELECT id, username FROM users WHERE student_id = ? AND role = 'student' LIMIT 1");
        $chk->execute([$sid]);
        $existingUser = $chk->fetch();
        if ($existingUser) {
            $pdo->prepare('UPDATE users SET password_hash = ?, active = 1 WHERE id = ?')->execute([$hash, (int) $existingUser['id']]);
            $uname = (string) $existingUser['username'];
        } else {
            $creds = build_student_credentials((string) $student['name'], '', $plain);
            $uname = $creds['username'];
            $stBranch = (int) ($student['branch_id'] ?? target_branch_for_insert($user));
            if ($stBranch <= 0) $stBranch = default_branch_id();
            $pdo->prepare('INSERT INTO users (username, password_hash, role, name, phone, student_id, active, branch_id) VALUES (?,?,?,?,?,?,1,?)')
                ->execute([$uname, $hash, 'student', $student['name'], $student['phone'], $sid, $stBranch]);
        }
        log_activity("Reset portal password for student #{$sid} (@{$uname})", 'warning');
        flash("Password reset for {$student['name']} (@{$uname}). New password: {$plain}", 'success');
        redirect('index.php?tab=students');
    }

    if ($action === 'delete_receipt') {
        require_perm('feesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'fee_payments', $id, 'index.php?tab=fees&sub=history');
        $stmt = $pdo->prepare('SELECT * FROM fee_payments WHERE id = ?');
        $stmt->execute([$id]);
        $p = $stmt->fetch();
        if ($p) {
            $pdo->beginTransaction();
            try {
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                    $pdo->prepare('UPDATE students SET paid = GREATEST(0, paid - ?) WHERE id = ?')->execute([(float) $p['amount'], (int) $p['student_id']]);
                } else {
                    $pdo->prepare('UPDATE students SET paid = MAX(0, paid - ?) WHERE id = ?')->execute([(float) $p['amount'], (int) $p['student_id']]);
                }
                $pdo->prepare('DELETE FROM transactions WHERE reference_receipt = ?')->execute([(string) $p['receipt_no']]);
                $pdo->prepare("UPDATE installments SET status = 'Pending', paid_date = NULL, receipt_no = NULL WHERE receipt_no = ?")->execute([(string) $p['receipt_no']]);
                $pdo->prepare('DELETE FROM fee_payments WHERE id = ?')->execute([$id]);
                $pdo->commit();
                log_activity("Voided fee receipt {$p['receipt_no']} (" . fmt_rs($p['amount']) . ")", 'warning');
                flash("Receipt {$p['receipt_no']} voided and balance restored.", 'info');
            } catch (Throwable $ex) {
                $pdo->rollBack();
                flash('Could not void receipt.', 'error');
            }
        }
        redirect('index.php?tab=fees&sub=history');
    }

    if ($action === 'delete_recurring') {
        require_perm('viewRevenue');
        $pdo->prepare('DELETE FROM recurring_expenses WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Recurring bill removed.', 'info');
        redirect('index.php?tab=finances');
    }

    if ($action === 'delete_staff') {
        require_perm('hrWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'staff_profiles', $id, 'index.php?tab=hr_payroll');
        $pdo->prepare('DELETE FROM staff_profiles WHERE id = ?')->execute([$id]);
        flash('Staff record deleted.', 'info');
        redirect('index.php?tab=hr_payroll');
    }

    if ($action === 'update_assignment') {
        require_perm('assignmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE assignments SET title=?, course=?, due_date=?, max_marks=?, instructions=?, attachment_url=? WHERE id=?')
            ->execute([trim((string) ($_POST['title'] ?? '')), trim((string) ($_POST['course'] ?? '')), trim((string) ($_POST['due_date'] ?? today_iso())), max(1, (int) ($_POST['max_marks'] ?? 20)), trim((string) ($_POST['instructions'] ?? '')), safe_url((string) ($_POST['attachment_url'] ?? '')), $id]);
        flash('Assignment updated.', 'success');
        redirect('index.php?tab=assignments');
    }

    if ($action === 'delete_assignment') {
        require_perm('assignmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM submissions WHERE assignment_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM assignments WHERE id = ?')->execute([$id]);
        flash('Assignment deleted.', 'info');
        redirect('index.php?tab=assignments');
    }

    if ($action === 'delete_material') {
        require_perm('assignmentsWrite');
        $pdo->prepare('DELETE FROM study_materials WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Study material deleted.', 'info');
        redirect('index.php?tab=assignments');
    }

    if ($action === 'update_notice') {
        require_perm('noticesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE notices SET title=?, body=?, audience=?, target_course=?, priority=?, pinned=? WHERE id=?')
            ->execute([trim((string) ($_POST['title'] ?? '')), trim((string) ($_POST['body'] ?? '')), trim((string) ($_POST['audience'] ?? 'Everyone')), trim((string) ($_POST['target_course'] ?? '')), trim((string) ($_POST['priority'] ?? 'Normal')), !empty($_POST['pinned']) ? 1 : 0, $id]);
        flash('Notice updated.', 'success');
        redirect('index.php?tab=notices');
    }

    if ($action === 'update_mcq') {
        require_perm('assessmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $opts = [trim((string) ($_POST['opt0'] ?? '')), trim((string) ($_POST['opt1'] ?? '')), trim((string) ($_POST['opt2'] ?? '')), trim((string) ($_POST['opt3'] ?? ''))];
        $pdo->prepare('UPDATE mcq_bank SET subject=?, question=?, options_json=?, correct_idx=? WHERE id=?')
            ->execute([trim((string) ($_POST['subject'] ?? '')), trim((string) ($_POST['question'] ?? '')), json_encode($opts), max(0, min(3, (int) ($_POST['correct_idx'] ?? 0))), $id]);
        flash('MCQ updated.', 'success');
        redirect('index.php?tab=assessments&sub=mcq');
    }

    if ($action === 'delete_mcq') {
        require_perm('assessmentsWrite');
        $pdo->prepare('DELETE FROM mcq_bank WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('MCQ deleted.', 'info');
        redirect('index.php?tab=assessments&sub=mcq');
    }

    if ($action === 'toggle_test_publish') {
        require_perm('assessmentsWrite');
        $pdo->prepare('UPDATE tests SET is_published = CASE WHEN is_published = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Assessment visibility updated.', 'info');
        redirect('index.php?tab=assessments&sub=tests');
    }

    if ($action === 'delete_test') {
        require_perm('assessmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM test_results WHERE test_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM tests WHERE id = ?')->execute([$id]);
        flash('Assessment deleted.', 'info');
        redirect('index.php?tab=assessments&sub=tests');
    }

    if ($action === 'delete_test_result') {
        require_perm('assessmentsWrite');
        $pdo->prepare('DELETE FROM test_results WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Test result deleted.', 'info');
        redirect('index.php?tab=assessments&sub=results');
    }

    if ($action === 'update_course' && $user['role'] === 'super_admin') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($id > 0 && $name !== '') {
            $oldNameStmt = $pdo->prepare('SELECT name FROM courses WHERE id = ?');
            $oldNameStmt->execute([$id]);
            $oldName = (string) $oldNameStmt->fetchColumn();
            $pdo->prepare('UPDATE courses SET name=?, default_fee=?, duration=?, schedule=?, instructor=?, description=? WHERE id=?')
                ->execute([$name, max(0.0, (float) ($_POST['default_fee'] ?? 0)), trim((string) ($_POST['duration'] ?? '3 Months')), trim((string) ($_POST['schedule'] ?? '')), trim((string) ($_POST['instructor'] ?? '')), trim((string) ($_POST['description'] ?? '')), $id]);
            if ($oldName !== '' && $oldName !== $name) {
                $pdo->prepare('UPDATE students SET category = ? WHERE category = ?')->execute([$name, $oldName]);
                $pdo->prepare('UPDATE timetable SET course = ? WHERE course = ?')->execute([$name, $oldName]);
                $pdo->prepare('UPDATE assignments SET course = ? WHERE course = ?')->execute([$name, $oldName]);
                $pdo->prepare('UPDATE study_materials SET course = ? WHERE course = ?')->execute([$name, $oldName]);
            }
            flash("Course \"{$name}\" updated.", 'success');
        }
        redirect('index.php?tab=settings&sub=courses');
    }

    if ($action === 'delete_course' && $user['role'] === 'super_admin') {
        $pdo->prepare('DELETE FROM courses WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Course deleted.', 'info');
        redirect('index.php?tab=settings&sub=courses');
    }

    if ($action === 'update_staff_permissions' && $user['role'] === 'super_admin') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $chk = $pdo->prepare('SELECT role FROM users WHERE id = ?');
        $chk->execute([$uid]);
        $targetRole = (string) $chk->fetchColumn();
        if ($targetRole !== '' && $targetRole !== 'super_admin' && $targetRole !== 'student') {
            $allowedKeys = all_permission_keys();
            $postedPerms = (array) ($_POST['perms'] ?? []);
            $clean = [];
            foreach ($allowedKeys as $k) {
                $clean[$k] = !empty($postedPerms[$k]);
            }
            $pdo->prepare('UPDATE users SET permissions_json = ? WHERE id = ?')->execute([json_encode($clean), $uid]);
            log_activity("Updated custom permission override for user #{$uid}", 'warning');
            flash('Custom user permission override saved.', 'success');
        }
        redirect('index.php?tab=settings&sub=staff');
    }

    if ($action === 'toggle_staff_active' && $user['role'] === 'super_admin') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid === (int) $user['id']) {
            flash('You cannot deactivate your own account.', 'warning');
        } else {
            $pdo->prepare("UPDATE users SET active = CASE WHEN active = 1 THEN 0 ELSE 1 END WHERE id = ? AND role != 'student'")->execute([$uid]);
            flash('Account status updated.', 'info');
        }
        redirect('index.php?tab=settings&sub=staff');
    }

    if ($action === 'reset_staff_password' && $user['role'] === 'super_admin') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $plain = (string) ($_POST['new_password'] ?? '');
        if (strlen($plain) < 6) {
            flash('Password must be at least 6 characters.', 'warning');
        } else {
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND role != 'student'")->execute([password_hash($plain, PASSWORD_DEFAULT), $uid]);
            log_activity("Admin reset password for user #{$uid}", 'warning');
            flash('Staff password updated.', 'success');
        }
        redirect('index.php?tab=settings&sub=staff');
    }

    if ($action === 'import_backup_json' && $user['role'] === 'super_admin') {
        if (empty($_FILES['backup_file']) || ($_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash('Please upload a valid .json backup file.', 'error');
            redirect('index.php?tab=settings&sub=backup');
        }
        if ((int) $_FILES['backup_file']['size'] > 10 * 1024 * 1024) {
            flash('Backup file exceeds 10 MB limit.', 'error');
            redirect('index.php?tab=settings&sub=backup');
        }
        $raw = file_get_contents((string) $_FILES['backup_file']['tmp_name']);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            flash('Invalid JSON backup file.', 'error');
            redirect('index.php?tab=settings&sub=backup');
        }
        // Strict table & column whitelist (never overwrites users/admin logins)
        $whitelist = [
            'settings' => ['setting_key', 'setting_value'],
            'courses' => ['id', 'name', 'default_fee', 'duration', 'schedule', 'instructor', 'description'],
            'students' => ['id', 'name', 'fname', 'phone', 'guardian_phone', 'cnic', 'address', 'gender', 'category', 'duration', 'batch', 'total_fee', 'discount', 'paid', 'enroll_date', 'status', 'notes', 'photo', 'branch_id'],
            'inquiries' => ['id', 'name', 'phone', 'email', 'course', 'source', 'status', 'follow_up_date', 'created_date', 'notes', 'assigned_to', 'converted_student_id', 'branch_id'],
            'fee_payments' => ['id', 'receipt_no', 'student_id', 'student_name', 'course', 'amount', 'method', 'pay_date', 'note', 'received_by', 'arrears_after', 'branch_id'],
            'installments' => ['id', 'student_id', 'label', 'amount', 'due_date', 'status', 'paid_date', 'receipt_no'],
            'attendance' => ['id', 'att_date', 'student_id', 'course', 'status', 'note', 'marked_by'],
            'timetable' => ['id', 'course', 'batch', 'days_json', 'start_time', 'end_time', 'room', 'instructor', 'topic'],
            'assignments' => ['id', 'title', 'course', 'due_date', 'max_marks', 'instructions', 'created_by', 'created_date', 'attachment_url'],
            'submissions' => ['id', 'assignment_id', 'student_id', 'submitted_date', 'content', 'link_url', 'marks', 'feedback', 'graded_by', 'status'],
            'study_materials' => ['id', 'title', 'course', 'mat_type', 'description', 'url', 'uploaded_by', 'mat_date'],
            'staff_profiles' => ['id', 'name', 'designation', 'department', 'phone', 'cnic', 'joining_date', 'monthly_salary', 'bank_details', 'active', 'branch_id'],
            'staff_attendance' => ['id', 'att_date', 'staff_id', 'status', 'note', 'marked_by'],
            'payroll_records' => ['id', 'slip_no', 'staff_id', 'staff_name', 'designation', 'pay_month', 'base_salary', 'bonus', 'deductions', 'absent_days', 'net_salary', 'status', 'paid_date', 'method', 'note'],
            'recurring_expenses' => ['id', 'title', 'category', 'amount', 'day_of_month', 'last_posted_month'],
            'mcq_bank' => ['id', 'subject', 'question', 'options_json', 'correct_idx'],
            'tests' => ['id', 'title', 'category', 'start_date', 'start_time', 'end_date', 'end_time', 'time_per_question', 'is_published', 'enforce_window', 'shuffle_questions', 'speech_max_marks', 'questions_json'],
            'test_results' => ['id', 'test_id', 'test_title', 'student_id', 'score', 'total', 'speech_marks', 'total_speech_max', 'speech_category', 'speech_description', 'res_date', 'answers_json'],
            'transactions' => ['id', 'tx_type', 'amount', 'category', 'description', 'tx_date', 'reference_receipt', 'branch_id'],
            'notices' => ['id', 'title', 'body', 'audience', 'target_course', 'priority', 'pinned', 'notice_date', 'author'],
            'leave_requests' => ['id', 'student_id', 'from_date', 'to_date', 'reason', 'status', 'reviewed_by', 'review_note', 'created_date'],
            'certificate_issues' => ['id', 'cert_no', 'student_id', 'student_name', 'fname', 'course', 'duration', 'grade', 'percentage', 'issue_date', 'issued_by', 'status'],
            'calendar_events' => ['id', 'event_date', 'title', 'event_type', 'course', 'description', 'created_by'],
            'tickets' => ['id', 'ticket_no', 'student_id', 'subject', 'category', 'priority', 'status', 'created_date', 'updated_at'],
            'ticket_messages' => ['id', 'ticket_id', 'sender_name', 'sender_role', 'message', 'sent_at'],
            'library_books' => ['id', 'title', 'author', 'isbn', 'category', 'shelf', 'total_copies', 'available_copies', 'created_date'],
            'library_issues' => ['id', 'book_id', 'student_id', 'issue_date', 'due_date', 'return_date', 'late_fee', 'status', 'issued_by'],
            'assets' => ['id', 'asset_tag', 'name', 'category', 'location', 'condition_status', 'purchase_date', 'cost', 'assigned_to', 'notes', 'branch_id'],
            'student_remarks' => ['id', 'student_id', 'remark_type', 'title', 'details', 'remark_date', 'author'],
            'cms_pages' => ['id', 'slug', 'title', 'subtitle', 'body', 'cta_label', 'cta_url', 'meta_description', 'published', 'sort_order', 'updated_at'],
            'cms_testimonials' => ['id', 'student_name', 'course', 'rating', 'quote', 'approved', 'sort_order', 'created_date'],
            'cms_faqs' => ['id', 'question', 'answer', 'category', 'published', 'sort_order'],
            'cms_gallery' => ['id', 'title', 'caption', 'image_path', 'category', 'published', 'sort_order', 'created_date'],
            'cms_messages' => ['id', 'name', 'phone', 'email', 'subject', 'message', 'status', 'created_at'],
            'kiosk_slides' => ['id', 'title', 'body', 'slide_type', 'accent_color', 'duration_sec', 'active', 'sort_order', 'start_date', 'end_date'],
            'scholarships' => ['id', 'name', 'scheme_type', 'scheme_value', 'course', 'criteria', 'active', 'created_date'],
            'scholarship_awards' => ['id', 'student_id', 'scholarship_id', 'discount_amount', 'awarded_date', 'awarded_by', 'note'],
            'batches' => ['id', 'name', 'course', 'shift', 'instructor', 'room', 'start_date', 'end_date', 'capacity', 'fee_override', 'status', 'notes', 'branch_id'],
            'fee_reminders' => ['id', 'student_id', 'channel', 'template_name', 'message', 'amount_due', 'status', 'promised_date', 'sent_by', 'sent_at', 'note'],
            'alumni' => ['id', 'student_id', 'name', 'course', 'graduation_year', 'employer', 'role_title', 'employment_status', 'package_monthly', 'city', 'phone', 'email', 'placed_date', 'notes'],
            'exam_schedules' => ['id', 'title', 'course', 'batch', 'exam_date', 'start_time', 'end_time', 'room', 'invigilator', 'total_marks', 'pass_marks', 'status', 'instructions', 'branch_id'],
            'gate_passes' => ['id', 'pass_no', 'student_id', 'pass_type', 'issued_date', 'out_time', 'expected_return', 'actual_return', 'reason', 'approved_by', 'guardian_notified', 'status', 'branch_id'],
            'transport_routes' => ['id', 'route_name', 'vehicle_no', 'driver_name', 'driver_phone', 'departure_time', 'monthly_fee', 'capacity', 'stops', 'active', 'branch_id'],
            'transport_allocations' => ['id', 'route_id', 'student_id', 'stop_name', 'monthly_fee', 'start_date', 'status', 'note'],
            'syllabus_units' => ['id', 'course', 'unit_no', 'title', 'topics', 'planned_hours', 'instructor', 'target_date', 'status', 'completed_date', 'resources_url'],
            'store_items' => ['id', 'sku', 'name', 'category', 'unit_price', 'stock_qty', 'reorder_level', 'supplier', 'updated_at', 'branch_id'],
            'store_sales' => ['id', 'receipt_no', 'item_id', 'student_id', 'qty', 'unit_price', 'total_amount', 'sale_type', 'sale_date', 'sold_by', 'note'],
            'guardian_logs' => ['id', 'student_id', 'contact_person', 'phone', 'channel', 'topic', 'summary', 'follow_up_date', 'status', 'logged_by', 'log_date'],
            'branches' => ['id', 'branch_code', 'name', 'city', 'address', 'phone', 'email', 'manager_name', 'opening_hours', 'status', 'is_head_office', 'monthly_target_revenue', 'notes', 'created_at'],
            'branch_transfers' => ['id', 'transfer_no', 'student_id', 'from_branch_id', 'to_branch_id', 'transfer_date', 'reason', 'transferred_by', 'status', 'note'],
            'roles' => ['id', 'slug', 'name', 'description', 'login_channel', 'is_system', 'permissions_json', 'created_at', 'updated_at'],
            'audit_logs' => ['id', 'action', 'actor', 'log_time', 'log_type'],
        ];
        $restoredTables = 0;
        $restoredRows = 0;
        $pdo->beginTransaction();
        try {
            foreach ($whitelist as $table => $cols) {
                if (!isset($data[$table]) || !is_array($data[$table])) {
                    continue;
                }
                $pdo->exec("DELETE FROM {$table}");
                $placeholders = implode(',', array_fill(0, count($cols), '?'));
                $colList = implode(',', $cols);
                $ins = $pdo->prepare("INSERT INTO {$table} ({$colList}) VALUES ({$placeholders})");
                foreach ($data[$table] as $row) {
                    if (!is_array($row)) continue;
                    $vals = [];
                    foreach ($cols as $c) {
                        $v = $row[$c] ?? null;
                        if (is_array($v) || is_object($v)) {
                            $v = json_encode($v);
                        }
                        $vals[] = $v;
                    }
                    $ins->execute($vals);
                    $restoredRows++;
                }
                $restoredTables++;
            }
            $pdo->commit();
            log_activity("Restored JSON backup ({$restoredRows} rows across {$restoredTables} tables).", 'warning');
            flash("Backup restored: {$restoredRows} records across {$restoredTables} modules.", 'success');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            flash('Backup restore failed. Existing data is unchanged.', 'error');
        }
        redirect('index.php?tab=settings&sub=backup');
    }

    // --- ADVANCED FEATURES: CSV IMPORT, STAFF ATTENDANCE, LEAVES, CERTIFICATES, BULK FEES, CALENDAR ---
    if ($action === 'import_students_csv') {
        require_perm('studentsWrite');
        if (empty($_FILES['csv_file']) || ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash('Please choose a valid CSV file.', 'error');
            redirect('index.php?tab=students');
        }
        if ((int) $_FILES['csv_file']['size'] > 2 * 1024 * 1024) {
            flash('CSV file exceeds 2 MB limit.', 'error');
            redirect('index.php?tab=students');
        }
        $fh = fopen((string) $_FILES['csv_file']['tmp_name'], 'r');
        if (!$fh) {
            flash('Could not read CSV file.', 'error');
            redirect('index.php?tab=students');
        }
        $header = fgetcsv($fh);
        if (!$header || count($header) < 2) {
            fclose($fh);
            flash('CSV file appears empty or missing header row.', 'error');
            redirect('index.php?tab=students');
        }
        $cols = array_map(static fn($h) => strtolower(trim(ltrim((string) $h, "\xEF\xBB\xBF"))), $header);
        $imported = 0;
        $skipped = 0;
        while (($row = fgetcsv($fh)) !== false) {
            if (count($row) < 2) { $skipped++; continue; }
            $map = [];
            foreach ($cols as $i => $key) {
                $map[$key] = trim((string) ($row[$i] ?? ''));
            }
            $name = $map['name'] ?? '';
            if ($name === '') { $skipped++; continue; }
            $fname = ($map['fname'] ?? '') !== '' ? $map['fname'] : 'Guardian';
            $phone = $map['phone'] ?? '';
            $gPhone = $map['guardian_phone'] ?? '';
            $gender = in_array($map['gender'] ?? 'Male', ['Male', 'Female', 'Other'], true) ? $map['gender'] : 'Male';
            $course = ($map['category'] ?? '') !== '' ? $map['category'] : 'Computer Science';
            $duration = ($map['duration'] ?? '') !== '' ? $map['duration'] : '3 Months';
            $batch = in_array($map['batch'] ?? 'Morning', ['Morning', 'Afternoon', 'Evening', 'Weekend'], true) ? $map['batch'] : 'Morning';
            $totalFee = max(0.0, (float) ($map['total_fee'] ?? 0));
            $discount = max(0.0, (float) ($map['discount'] ?? 0));
            $paid = max(0.0, (float) ($map['paid'] ?? 0));
            $enrollDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $map['enroll_date'] ?? '') ? $map['enroll_date'] : today_iso();

            $targetBranch = target_branch_for_insert($user);
            $creds = build_student_credentials($name);
            $pdo->prepare('INSERT INTO students (name, fname, phone, guardian_phone, gender, category, duration, batch, total_fee, discount, paid, enroll_date, status, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$name, $fname, $phone, $gPhone, $gender, $course, $duration, $batch, $totalFee, $discount, $paid, $enrollDate, 'Active', $targetBranch]);
            $newId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO users (username, password_hash, role, name, phone, student_id, active, branch_id) VALUES (?,?,?,?,?,?,1,?)')
                ->execute([$creds['username'], password_hash($creds['password'], PASSWORD_DEFAULT), 'student', $name, $phone, $newId, $targetBranch]);
            $imported++;
        }
        fclose($fh);
        log_activity("Bulk imported {$imported} student(s) via CSV ({$skipped} skipped).", 'success');
        flash("Imported {$imported} student(s) into " . branch_name(target_branch_for_insert($user)) . " ({$skipped} skipped). Default login: first name / last name.", 'success');
        redirect('index.php?tab=students');
    }

    if ($action === 'save_staff_attendance') {
        require_perm('hrWrite');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['att_date'] ?? '')) ? (string) $_POST['att_date'] : today_iso();
        $statuses = (array) ($_POST['status'] ?? []);
        $notes = (array) ($_POST['note'] ?? []);
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = $driver === 'mysql'
            ? 'REPLACE INTO staff_attendance (id, att_date, staff_id, status, note, marked_by) VALUES (?,?,?,?,?,?)'
            : 'INSERT OR REPLACE INTO staff_attendance (id, att_date, staff_id, status, note, marked_by) VALUES (?,?,?,?,?,?)';
        $stmt = $pdo->prepare($sql);
        $count = 0;
        foreach ($statuses as $stId => $stVal) {
            if (!in_array($stVal, ['Present', 'Absent', 'Late', 'Leave'], true)) continue;
            $sidInt = (int) $stId;
            if (($user['role'] ?? '') !== 'super_admin') {
                $chkB = $pdo->prepare('SELECT branch_id FROM staff_profiles WHERE id = ? LIMIT 1');
                $chkB->execute([$sidInt]);
                if (!can_access_branch($user, (int) $chkB->fetchColumn())) {
                    continue;
                }
            }
            $stmt->execute(["{$date}_{$sidInt}", $date, $sidInt, $stVal, trim((string) ($notes[$stId] ?? '')), $user['name']]);
            $count++;
        }
        log_activity("Marked staff attendance for {$count} staff member(s) on {$date}.", 'success');
        flash("Saved staff attendance for {$count} staff member(s).", 'success');
        redirect('index.php?tab=hr_payroll&sub=attendance&date=' . urlencode($date));
    }

    if ($action === 'sync_payroll_attendance') {
        require_perm('hrWrite');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_POST['pay_month'] ?? '')) ? (string) $_POST['pay_month'] : current_month();
        $bScope = branch_scope_sql($user);
        $stmt = $pdo->prepare("SELECT * FROM payroll_records WHERE pay_month = ? AND status = 'Pending'{$bScope['sql']}");
        $stmt->execute(array_merge([$month], $bScope['params']));
        $updated = 0;
        foreach ($stmt->fetchAll() as $rec) {
            $abStmt = $pdo->prepare("SELECT COUNT(*) FROM staff_attendance WHERE staff_id = ? AND att_date LIKE ? AND status = 'Absent'");
            $abStmt->execute([(int) $rec['staff_id'], $month . '%']);
            $absent = (int) $abStmt->fetchColumn();
            $absentCut = $absent > 0 ? round(((float) $rec['base_salary'] / 30) * $absent) : 0;
            $net = max(0.0, (float) $rec['base_salary'] + (float) $rec['bonus'] - (float) $rec['deductions'] - $absentCut);
            $pdo->prepare('UPDATE payroll_records SET absent_days = ?, net_salary = ? WHERE id = ?')->execute([$absent, $net, (int) $rec['id']]);
            $updated++;
        }
        flash("Synced attendance absent days into {$updated} pending salary slip(s).", 'success');
        redirect('index.php?tab=hr_payroll&month=' . urlencode($month));
    }

    if ($action === 'student_submit_leave' && $user['role'] === 'student') {
        $from = trim((string) ($_POST['from_date'] ?? ''));
        $to = trim((string) ($_POST['to_date'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from || $reason === '') {
            flash('Please enter valid leave dates and a reason.', 'warning');
            redirect('index.php?tab=student_portal');
        }
        $pdo->prepare('INSERT INTO leave_requests (student_id, from_date, to_date, reason, status, created_date) VALUES (?,?,?,?,?,?)')
            ->execute([(int) $user['student_id'], $from, $to, $reason, 'Pending', today_iso()]);
        log_activity("Submitted leave request ({$from} to {$to}).", 'info');
        flash('Leave request submitted for review.', 'success');
        redirect('index.php?tab=student_portal');
    }

    if ($action === 'review_leave_request') {
        require_perm('attendanceWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $decision = ($_POST['decision'] ?? '') === 'Approved' ? 'Approved' : 'Rejected';
        $note = trim((string) ($_POST['review_note'] ?? ''));
        $stmt = $pdo->prepare('SELECT * FROM leave_requests WHERE id = ?');
        $stmt->execute([$id]);
        $lr = $stmt->fetch();
        if ($lr && $lr['status'] === 'Pending') {
            ensure_student_branch($user, (int) $lr['student_id'], 'index.php?tab=attendance&sub=leaves');
            $pdo->prepare('UPDATE leave_requests SET status = ?, reviewed_by = ?, review_note = ? WHERE id = ?')
                ->execute([$decision, $user['name'], $note, $id]);
            if ($decision === 'Approved') {
                $st = $pdo->prepare('SELECT category FROM students WHERE id = ?');
                $st->execute([(int) $lr['student_id']]);
                $course = (string) $st->fetchColumn();
                $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                $attSql = $driver === 'mysql'
                    ? 'REPLACE INTO attendance (id, att_date, student_id, course, status, note, marked_by) VALUES (?,?,?,?,?,?,?)'
                    : 'INSERT OR REPLACE INTO attendance (id, att_date, student_id, course, status, note, marked_by) VALUES (?,?,?,?,?,?,?)';
                $attIns = $pdo->prepare($attSql);
                $cur = strtotime((string) $lr['from_date']);
                $end = strtotime((string) $lr['to_date']);
                $days = 0;
                while ($cur !== false && $end !== false && $cur <= $end && $days < 31) {
                    $d = date('Y-m-d', $cur);
                    $attIns->execute(["{$d}_{$lr['student_id']}", $d, (int) $lr['student_id'], $course, 'Leave', 'Approved leave: ' . $lr['reason'], $user['name']]);
                    $cur = strtotime('+1 day', $cur);
                    $days++;
                }
            }
            log_activity("Marked leave request #{$id} as {$decision}.", 'info');
            flash("Leave request {$decision}." . ($decision === 'Approved' ? ' Attendance marked as Leave.' : ''), 'success');
        }
        redirect('index.php?tab=attendance&sub=leaves');
    }

    if ($action === 'issue_certificate') {
        require_perm('studentsWrite');
        $sid = (int) ($_POST['student_id'] ?? 0);
        ensure_student_branch($user, $sid, 'index.php?tab=certificates');
        $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
        $stmt->execute([$sid]);
        $s = $stmt->fetch();
        if (!$s) {
            flash('Student not found.', 'error');
            redirect('index.php?tab=certificates');
        }
        $rs = $pdo->prepare('SELECT SUM(score + speech_marks) AS got, SUM(total + total_speech_max) AS mx FROM test_results WHERE student_id = ?');
        $rs->execute([$sid]);
        $totRow = $rs->fetch();
        $mx = (float) ($totRow['mx'] ?? 0);
        $pct = $mx > 0 ? round(((float) ($totRow['got'] ?? 0) / $mx) * 100, 1) : 100.0;
        [$grade] = $mx > 0 ? grade_for_pct($pct) : ['Pass'];
        $certNo = 'TCA-CERT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare('INSERT INTO certificate_issues (cert_no, student_id, student_name, fname, course, duration, grade, percentage, issue_date, issued_by, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$certNo, $sid, $s['name'], $s['fname'], $s['category'], $s['duration'], $grade, $pct, today_iso(), $user['name'], 'Active']);
        log_activity("Issued certificate {$certNo} to {$s['name']}", 'success');
        flash("Certificate issued! Serial: {$certNo}", 'success');
        redirect('index.php?tab=certificates');
    }

    if ($action === 'toggle_certificate_status') {
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE certificate_issues SET status = CASE WHEN status = 'Active' THEN 'Revoked' ELSE 'Active' END WHERE id = ?")->execute([$id]);
        flash('Certificate status updated.', 'info');
        redirect('index.php?tab=certificates');
    }

    if ($action === 'bulk_generate_installments') {
        require_perm('feesWrite');
        $course = trim((string) ($_POST['course'] ?? ''));
        $label = trim((string) ($_POST['label'] ?? 'Monthly Tuition'));
        $amount = max(1.0, (float) ($_POST['amount'] ?? 0));
        $dueDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['due_date'] ?? '')) ? (string) $_POST['due_date'] : today_iso();

        $bScope = branch_scope_sql($user);
        $sql = "SELECT id FROM students WHERE status = 'Active'{$bScope['sql']}";
        $params = $bScope['params'];
        if ($course !== '') {
            $sql .= ' AND category = ?';
            $params[] = $course;
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $created = 0;
        $chk = $pdo->prepare('SELECT COUNT(*) FROM installments WHERE student_id = ? AND label = ?');
        $ins = $pdo->prepare('INSERT INTO installments (student_id, label, amount, due_date, status) VALUES (?,?,?,?,?)');
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            $chk->execute([(int) $sid, $label]);
            if ((int) $chk->fetchColumn() > 0) continue;
            $ins->execute([(int) $sid, $label, $amount, $dueDate, 'Pending']);
            $created++;
        }
        log_activity("Bulk generated {$created} installment(s) for \"{$label}\".", 'success');
        flash("Generated {$created} pending installment(s) for \"{$label}\".", 'success');
        redirect('index.php?tab=fees&sub=installments');
    }

    if ($action === 'save_event') {
        require_perm('noticesWrite');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['event_date'] ?? '')) ? (string) $_POST['event_date'] : today_iso();
        $title = trim((string) ($_POST['title'] ?? ''));
        if ($title !== '') {
            $pdo->prepare('INSERT INTO calendar_events (event_date, title, event_type, course, description, created_by) VALUES (?,?,?,?,?,?)')
                ->execute([$date, $title, trim((string) ($_POST['event_type'] ?? 'Event')), trim((string) ($_POST['course'] ?? '')), trim((string) ($_POST['description'] ?? '')), $user['name']]);
            flash('Calendar event added.', 'success');
        }
        redirect('index.php?tab=calendar');
    }

    if ($action === 'delete_event') {
        require_perm('noticesWrite');
        $pdo->prepare('DELETE FROM calendar_events WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Event removed.', 'info');
        redirect('index.php?tab=calendar');
    }

    // --- HELPDESK / SUPPORT TICKETS ---
    if ($action === 'create_ticket') {
        $isStudent = $user['role'] === 'student';
        $sid = $isStudent ? (int) ($user['student_id'] ?? 0) : (int) ($_POST['student_id'] ?? 0);
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        $category = in_array($_POST['category'] ?? 'General', ['Fee Query', 'Technical Issue', 'Schedule Change', 'Certificate', 'Complaint', 'General'], true) ? $_POST['category'] : 'General';
        $priority = in_array($_POST['priority'] ?? 'Normal', ['Low', 'Normal', 'High', 'Urgent'], true) ? $_POST['priority'] : 'Normal';
        if ($sid <= 0 || $subject === '' || $message === '') {
            flash('Please fill in subject and message.', 'warning');
            redirect($isStudent ? 'index.php?tab=student_portal' : 'index.php?tab=tickets');
        }
        $now = date('Y-m-d H:i:s');
        $ticketNo = 'TKT-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO tickets (ticket_no, student_id, subject, category, priority, status, created_date, updated_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$ticketNo, $sid, $subject, $category, $priority, 'Open', today_iso(), $now]);
            $tid = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO ticket_messages (ticket_id, sender_name, sender_role, message, sent_at) VALUES (?,?,?,?,?)')
                ->execute([$tid, $user['name'], $isStudent ? 'student' : 'staff', $message, $now]);
            $pdo->commit();
            log_activity("Opened support ticket {$ticketNo}: {$subject}", 'info');
            flash("Support ticket {$ticketNo} created.", 'success');
        } catch (Throwable) {
            $pdo->rollBack();
            flash('Could not create ticket.', 'error');
        }
        redirect($isStudent ? 'index.php?tab=student_portal#tickets' : 'index.php?tab=tickets');
    }

    if ($action === 'reply_ticket') {
        $tid = (int) ($_POST['ticket_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));
        $isStudent = $user['role'] === 'student';
        $tkStmt = $pdo->prepare('SELECT * FROM tickets WHERE id = ?');
        $tkStmt->execute([$tid]);
        $tk = $tkStmt->fetch();
        if (!$tk || $message === '') {
            flash('Ticket not found or empty message.', 'warning');
            redirect($isStudent ? 'index.php?tab=student_portal' : 'index.php?tab=tickets');
        }
        if ($isStudent && (int) $tk['student_id'] !== (int) ($user['student_id'] ?? 0)) {
            flash('Access denied.', 'error');
            redirect('index.php?tab=student_portal');
        }
        $now = date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO ticket_messages (ticket_id, sender_name, sender_role, message, sent_at) VALUES (?,?,?,?,?)')
            ->execute([$tid, $user['name'], $isStudent ? 'student' : 'staff', $message, $now]);
        $nextStatus = $isStudent ? ($tk['status'] === 'Resolved' ? 'Open' : $tk['status']) : ($tk['status'] === 'Open' ? 'In Progress' : $tk['status']);
        $pdo->prepare('UPDATE tickets SET status = ?, updated_at = ? WHERE id = ?')->execute([$nextStatus, $now, $tid]);
        flash('Reply sent.', 'success');
        redirect($isStudent ? 'index.php?tab=student_portal#tickets' : 'index.php?tab=tickets&view=' . $tid);
    }

    if ($action === 'update_ticket_status' && $user['role'] !== 'student') {
        $tid = (int) ($_POST['ticket_id'] ?? 0);
        $st = in_array($_POST['status'] ?? 'Open', ['Open', 'In Progress', 'Resolved', 'Closed'], true) ? $_POST['status'] : 'Open';
        $pdo->prepare('UPDATE tickets SET status = ?, updated_at = ? WHERE id = ?')->execute([$st, date('Y-m-d H:i:s'), $tid]);
        flash("Ticket status updated to {$st}.", 'info');
        redirect('index.php?tab=tickets&view=' . $tid);
    }

    // --- LIBRARY MANAGEMENT ---
    if ($action === 'save_book' && $user['role'] !== 'student') {
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $author = trim((string) ($_POST['author'] ?? ''));
        $isbn = trim((string) ($_POST['isbn'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? 'General'));
        $shelf = trim((string) ($_POST['shelf'] ?? ''));
        $copies = max(1, (int) ($_POST['total_copies'] ?? 1));
        if ($title === '') {
            flash('Book title is required.', 'warning');
            redirect('index.php?tab=library');
        }
        if ($id > 0) {
            $old = $pdo->prepare('SELECT total_copies, available_copies FROM library_books WHERE id = ?');
            $old->execute([$id]);
            $prev = $old->fetch();
            $diff = $prev ? ($copies - (int) $prev['total_copies']) : 0;
            $newAvail = max(0, ($prev ? (int) $prev['available_copies'] : $copies) + $diff);
            $pdo->prepare('UPDATE library_books SET title=?, author=?, isbn=?, category=?, shelf=?, total_copies=?, available_copies=? WHERE id=?')
                ->execute([$title, $author, $isbn, $category, $shelf, $copies, $newAvail, $id]);
            flash('Book updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO library_books (title, author, isbn, category, shelf, total_copies, available_copies, created_date) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$title, $author, $isbn, $category, $shelf, $copies, $copies, today_iso()]);
            flash("Added \"{$title}\" to library catalog.", 'success');
        }
        redirect('index.php?tab=library');
    }

    if ($action === 'delete_book' && $user['role'] !== 'student') {
        $id = (int) ($_POST['id'] ?? 0);
        $active = $pdo->prepare("SELECT COUNT(*) FROM library_issues WHERE book_id = ? AND status = 'Issued'");
        $active->execute([$id]);
        if ((int) $active->fetchColumn() > 0) {
            flash('Cannot delete a book with active issued copies.', 'warning');
        } else {
            $pdo->prepare('DELETE FROM library_books WHERE id = ?')->execute([$id]);
            flash('Book removed from catalog.', 'info');
        }
        redirect('index.php?tab=library');
    }

    if ($action === 'issue_book' && $user['role'] !== 'student') {
        $bookId = (int) ($_POST['book_id'] ?? 0);
        $sid = (int) ($_POST['student_id'] ?? 0);
        ensure_student_branch($user, $sid, 'index.php?tab=library&sub=issues');
        $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['due_date'] ?? '')) ? (string) $_POST['due_date'] : date('Y-m-d', strtotime('+14 days'));
        $pdo->beginTransaction();
        try {
            $bk = $pdo->prepare('SELECT * FROM library_books WHERE id = ?');
            $bk->execute([$bookId]);
            $book = $bk->fetch();
            if (!$book || (int) $book['available_copies'] < 1) {
                $pdo->rollBack();
                flash('No copies currently available for this book.', 'warning');
                redirect('index.php?tab=library&sub=issues');
            }
            $pdo->prepare('UPDATE library_books SET available_copies = available_copies - 1 WHERE id = ?')->execute([$bookId]);
            $pdo->prepare('INSERT INTO library_issues (book_id, student_id, issue_date, due_date, status, issued_by) VALUES (?,?,?,?,?,?)')
                ->execute([$bookId, $sid, today_iso(), $due, 'Issued', $user['name']]);
            $pdo->commit();
            log_activity("Issued book \"{$book['title']}\" to student #{$sid}", 'info');
            flash("Issued \"{$book['title']}\" successfully.", 'success');
        } catch (Throwable) {
            $pdo->rollBack();
            flash('Could not issue book.', 'error');
        }
        redirect('index.php?tab=library&sub=issues');
    }

    if ($action === 'return_book' && $user['role'] !== 'student') {
        $issueId = (int) ($_POST['issue_id'] ?? 0);
        $finePerDay = max(0.0, (float) ($_POST['fine_per_day'] ?? 20));
        $recordIncome = !empty($_POST['record_income']);
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT li.*, lb.title FROM library_issues li JOIN library_books lb ON lb.id = li.book_id WHERE li.id = ? AND li.status = 'Issued'");
            $st->execute([$issueId]);
            $li = $st->fetch();
            if ($li) {
                $daysLate = max(0, (int) floor((strtotime(today_iso()) - strtotime((string) $li['due_date'])) / 86400));
                $lateFee = $daysLate * $finePerDay;
                $pdo->prepare("UPDATE library_issues SET status = 'Returned', return_date = ?, late_fee = ? WHERE id = ?")
                    ->execute([today_iso(), $lateFee, $issueId]);
                $pdo->prepare('UPDATE library_books SET available_copies = available_copies + 1 WHERE id = ?')->execute([(int) $li['book_id']]);
                if ($recordIncome && $lateFee > 0) {
                    $pdo->prepare('INSERT INTO transactions (tx_type, amount, category, description, tx_date, reference_receipt) VALUES (?,?,?,?,?,?)')
                        ->execute(['income', $lateFee, 'Library Fine', "Late fee for \"{$li['title']}\" ({$daysLate}d late)", today_iso(), "LIB-{$issueId}"]);
                }
                $pdo->commit();
                flash("Book returned." . ($lateFee > 0 ? " Late fee: " . fmt_rs($lateFee) : ''), 'success');
            } else {
                $pdo->rollBack();
            }
        } catch (Throwable) {
            $pdo->rollBack();
            flash('Could not return book.', 'error');
        }
        redirect('index.php?tab=library&sub=issues');
    }

    // --- ASSETS / LAB INVENTORY ---
    if ($action === 'save_asset' && $user['role'] !== 'student') {
        $id = (int) ($_POST['id'] ?? 0);
        $tag = strtoupper(trim((string) ($_POST['asset_tag'] ?? '')));
        $name = trim((string) ($_POST['name'] ?? ''));
        $cat = trim((string) ($_POST['category'] ?? 'Electronics'));
        $loc = trim((string) ($_POST['location'] ?? ''));
        $cond = in_array($_POST['condition_status'] ?? 'Good', ['Good', 'Needs Repair', 'Damaged', 'Retired'], true) ? $_POST['condition_status'] : 'Good';
        $pDate = trim((string) ($_POST['purchase_date'] ?? ''));
        $cost = max(0.0, (float) ($_POST['cost'] ?? 0));
        $assigned = trim((string) ($_POST['assigned_to'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($tag === '' || $name === '') {
            flash('Asset tag and name are required.', 'warning');
            redirect('index.php?tab=assets');
        }
        try {
            if ($id > 0) {
                ensure_record_branch($user, 'assets', $id, 'index.php?tab=assets');
                $pdo->prepare('UPDATE assets SET asset_tag=?, name=?, category=?, location=?, condition_status=?, purchase_date=?, cost=?, assigned_to=?, notes=? WHERE id=?')
                    ->execute([$tag, $name, $cat, $loc, $cond, $pDate, $cost, $assigned, $notes, $id]);
                flash("Asset {$tag} updated.", 'success');
            } else {
                $pdo->prepare('INSERT INTO assets (asset_tag, name, category, location, condition_status, purchase_date, cost, assigned_to, notes, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$tag, $name, $cat, $loc, $cond, $pDate, $cost, $assigned, $notes, target_branch_for_insert($user)]);
                flash("Asset {$tag} added.", 'success');
            }
        } catch (Throwable) {
            flash('Asset tag must be unique.', 'error');
        }
        redirect('index.php?tab=assets');
    }

    if ($action === 'delete_asset' && $user['role'] !== 'student') {
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'assets', $id, 'index.php?tab=assets');
        $pdo->prepare('DELETE FROM assets WHERE id = ?')->execute([$id]);
        flash('Asset deleted.', 'info');
        redirect('index.php?tab=assets');
    }

    // --- STUDENT REMARKS / ACHIEVEMENTS / WARNINGS ---
    if ($action === 'save_student_remark' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $sid = (int) ($_POST['student_id'] ?? 0);
        ensure_student_branch($user, $sid, 'index.php?tab=students');
        $rType = in_array($_POST['remark_type'] ?? 'Note', ['Achievement', 'Warning', 'Parent Call', 'Note'], true) ? $_POST['remark_type'] : 'Note';
        $title = trim((string) ($_POST['title'] ?? ''));
        $details = trim((string) ($_POST['details'] ?? ''));
        if ($sid > 0 && $title !== '') {
            $pdo->prepare('INSERT INTO student_remarks (student_id, remark_type, title, details, remark_date, author) VALUES (?,?,?,?,?,?)')
                ->execute([$sid, $rType, $title, $details, today_iso(), $user['name']]);
            log_activity("Logged {$rType} remark for student #{$sid}: {$title}", 'info');
            flash('Student remark saved.', 'success');
        }
        redirect('index.php?tab=student_view&id=' . $sid);
    }

    if ($action === 'delete_student_remark' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $sid = (int) ($_POST['student_id'] ?? 0);
        $pdo->prepare('DELETE FROM student_remarks WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Remark deleted.', 'info');
        redirect('index.php?tab=student_view&id=' . $sid);
    }

    // --- BATCH PROMOTION / GRADUATION ---
    if ($action === 'bulk_promote_students') {
        require_perm('studentsWrite');
        $fromCourse = trim((string) ($_POST['from_course'] ?? ''));
        $newStatus = in_array($_POST['new_status'] ?? 'Completed', ['Completed', 'Active', 'Suspended'], true) ? $_POST['new_status'] : 'Completed';
        $newBatch = trim((string) ($_POST['new_batch'] ?? ''));
        if ($fromCourse === '') {
            flash('Please select a source course.', 'warning');
            redirect('index.php?tab=students');
        }
        $bScope = branch_scope_sql($user);
        if ($newBatch !== '' && in_array($newBatch, ['Morning', 'Afternoon', 'Evening', 'Weekend'], true)) {
            $st = $pdo->prepare("UPDATE students SET status = ?, batch = ? WHERE category = ? AND status = 'Active'{$bScope['sql']}");
            $st->execute(array_merge([$newStatus, $newBatch, $fromCourse], $bScope['params']));
        } else {
            $st = $pdo->prepare("UPDATE students SET status = ? WHERE category = ? AND status = 'Active'{$bScope['sql']}");
            $st->execute(array_merge([$newStatus, $fromCourse], $bScope['params']));
        }
        $affected = $st->rowCount();
        log_activity("Batch updated {$affected} active student(s) in {$fromCourse} to {$newStatus}.", 'warning');
        flash("Updated {$affected} active student(s) in {$fromCourse} to status \"{$newStatus}\".", 'success');
        redirect('index.php?tab=students');
    }

    // --- DATABASE MAINTENANCE (Super Admin only) ---
    if ($action === 'prune_maintenance' && $user['role'] === 'super_admin') {
        $oldLogin = date('Y-m-d H:i:s', time() - 7 * 86400);
        $oldAudit = date('Y-m-d H:i:s', time() - 90 * 86400);
        $s1 = $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?');
        $s1->execute([$oldLogin]);
        $s2 = $pdo->prepare('DELETE FROM audit_logs WHERE log_time < ?');
        $s2->execute([$oldAudit]);
        log_activity("Maintenance pruned {$s1->rowCount()} rate-limit rows & {$s2->rowCount()} old audit logs.", 'info');
        flash("Database cleaned: removed {$s1->rowCount()} old rate-limit rows and {$s2->rowCount()} logs older than 90 days.", 'success');
        redirect('index.php?tab=settings&sub=backup');
    }

    // --- PUBLIC WEBSITE CMS & KIOSK MANAGER ---
    $upsertSetting = static function (string $key, string $val) use ($pdo): void {
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)'
            : 'INSERT OR REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)';
        $pdo->prepare($sql)->execute([$key, $val]);
    };

    if ($action === 'save_cms_settings' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $keys = [
            'site_hero_title', 'site_hero_subtitle', 'site_hero_cta',
            'site_about', 'site_stats_students', 'site_stats_courses',
            'site_stats_rate', 'site_facebook', 'site_whatsapp',
            'site_map_url', 'site_hours', 'site_announcement',
        ];
        foreach ($keys as $k) {
            $v = trim((string) ($_POST[$k] ?? ''));
            if (in_array($k, ['site_facebook', 'site_map_url'], true) && $v !== '') {
                $v = safe_url($v);
            }
            $upsertSetting($k, $v);
        }
        $theme = in_array($_POST['site_theme'] ?? 'navy', ['navy', 'emerald', 'charcoal'], true) ? $_POST['site_theme'] : 'navy';
        $upsertSetting('site_theme', $theme);
        $upsertSetting('site_published', !empty($_POST['site_published']) ? '1' : '0');
        log_activity('Updated public website CMS settings.', 'info');
        flash('Public website settings saved.', 'success');
        redirect('index.php?tab=cms&sub=site');
    }

    if ($action === 'save_cms_page' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $rawSlug = trim((string) ($_POST['slug'] ?? ''));
        $slug = strtolower(trim((string) preg_replace('/[^a-z0-9-]+/', '-', $rawSlug !== '' ? $rawSlug : $title), '-'));
        $subtitle = trim((string) ($_POST['subtitle'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        $ctaLabel = trim((string) ($_POST['cta_label'] ?? ''));
        $ctaUrl = trim((string) ($_POST['cta_url'] ?? ''));
        if ($ctaUrl !== '' && !preg_match('#^(https?://|/|apply\.php|website\.php|verify\.php|kiosk\.php|index\.php)#i', $ctaUrl)) {
            $ctaUrl = '';
        }
        $metaDesc = trim((string) ($_POST['meta_description'] ?? ''));
        $published = !empty($_POST['published']) ? 1 : 0;
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        if ($title === '' || $slug === '' || $body === '') {
            flash('Page title, slug, and content are required.', 'warning');
            redirect('index.php?tab=cms&sub=pages');
        }
        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE cms_pages SET slug=?, title=?, subtitle=?, body=?, cta_label=?, cta_url=?, meta_description=?, published=?, sort_order=?, updated_at=? WHERE id=?')
                    ->execute([$slug, $title, $subtitle, $body, $ctaLabel, $ctaUrl, $metaDesc, $published, $sortOrder, date('Y-m-d H:i:s'), $id]);
                flash("CMS page \"{$title}\" updated.", 'success');
            } else {
                $pdo->prepare('INSERT INTO cms_pages (slug, title, subtitle, body, cta_label, cta_url, meta_description, published, sort_order, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$slug, $title, $subtitle, $body, $ctaLabel, $ctaUrl, $metaDesc, $published, $sortOrder, date('Y-m-d H:i:s')]);
                flash("CMS page \"{$title}\" created.", 'success');
            }
        } catch (Throwable) {
            flash('Page slug must be unique.', 'error');
        }
        redirect('index.php?tab=cms&sub=pages');
    }

    if ($action === 'delete_cms_page' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $pdo->prepare('DELETE FROM cms_pages WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Page deleted.', 'info');
        redirect('index.php?tab=cms&sub=pages');
    }

    if ($action === 'save_cms_testimonial' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['student_name'] ?? ''));
        $course = trim((string) ($_POST['course'] ?? ''));
        $rating = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
        $quote = trim((string) ($_POST['quote'] ?? ''));
        $approved = !empty($_POST['approved']) ? 1 : 0;
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        if ($name === '' || $quote === '') {
            flash('Student name and quote are required.', 'warning');
            redirect('index.php?tab=cms&sub=testimonials');
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE cms_testimonials SET student_name=?, course=?, rating=?, quote=?, approved=?, sort_order=? WHERE id=?')
                ->execute([$name, $course, $rating, $quote, $approved, $sortOrder, $id]);
            flash('Testimonial updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO cms_testimonials (student_name, course, rating, quote, approved, sort_order, created_date) VALUES (?,?,?,?,?,?,?)')
                ->execute([$name, $course, $rating, $quote, $approved, $sortOrder, today_iso()]);
            flash('Testimonial added.', 'success');
        }
        redirect('index.php?tab=cms&sub=testimonials');
    }

    if ($action === 'toggle_testimonial_approved' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $pdo->prepare('UPDATE cms_testimonials SET approved = CASE WHEN approved = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Testimonial visibility updated.', 'info');
        redirect('index.php?tab=cms&sub=testimonials');
    }

    if ($action === 'delete_cms_testimonial' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $pdo->prepare('DELETE FROM cms_testimonials WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Testimonial deleted.', 'info');
        redirect('index.php?tab=cms&sub=testimonials');
    }

    if ($action === 'save_cms_faq' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $q = trim((string) ($_POST['question'] ?? ''));
        $a = trim((string) ($_POST['answer'] ?? ''));
        $cat = trim((string) ($_POST['category'] ?? 'General'));
        $pub = !empty($_POST['published']) ? 1 : 0;
        $sort = (int) ($_POST['sort_order'] ?? 0);
        if ($q === '' || $a === '') {
            flash('Question and answer are required.', 'warning');
            redirect('index.php?tab=cms&sub=faqs');
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE cms_faqs SET question=?, answer=?, category=?, published=?, sort_order=? WHERE id=?')
                ->execute([$q, $a, $cat, $pub, $sort, $id]);
            flash('FAQ updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO cms_faqs (question, answer, category, published, sort_order) VALUES (?,?,?,?,?)')
                ->execute([$q, $a, $cat, $pub, $sort]);
            flash('FAQ added.', 'success');
        }
        redirect('index.php?tab=cms&sub=faqs');
    }

    if ($action === 'delete_cms_faq' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $pdo->prepare('DELETE FROM cms_faqs WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('FAQ deleted.', 'info');
        redirect('index.php?tab=cms&sub=faqs');
    }

    if ($action === 'save_cms_gallery' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $title = trim((string) ($_POST['title'] ?? ''));
        $caption = trim((string) ($_POST['caption'] ?? ''));
        $cat = trim((string) ($_POST['category'] ?? 'Campus'));
        $pub = !empty($_POST['published']) ? 1 : 0;
        $sort = (int) ($_POST['sort_order'] ?? 0);
        $imgPath = safe_url((string) ($_POST['image_url'] ?? ''));
        if (!empty($_FILES['image_file']) && ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $uploaded = upload_gallery_photo($_FILES['image_file']);
                if ($uploaded !== null) {
                    $imgPath = $uploaded;
                }
            } catch (Throwable $ex) {
                flash($ex->getMessage(), 'error');
                redirect('index.php?tab=cms&sub=gallery');
            }
        }
        if ($title === '' || $imgPath === '') {
            flash('Title and either an uploaded image or valid HTTPS image URL are required.', 'warning');
            redirect('index.php?tab=cms&sub=gallery');
        }
        $pdo->prepare('INSERT INTO cms_gallery (title, caption, image_path, category, published, sort_order, created_date) VALUES (?,?,?,?,?,?,?)')
            ->execute([$title, $caption, $imgPath, $cat, $pub, $sort, today_iso()]);
        flash('Gallery item added.', 'success');
        redirect('index.php?tab=cms&sub=gallery');
    }

    if ($action === 'toggle_gallery_published' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $pdo->prepare('UPDATE cms_gallery SET published = CASE WHEN published = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Gallery visibility updated.', 'info');
        redirect('index.php?tab=cms&sub=gallery');
    }

    if ($action === 'delete_cms_gallery' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT image_path FROM cms_gallery WHERE id = ?');
        $stmt->execute([$id]);
        $path = (string) $stmt->fetchColumn();
        if ($path !== '' && str_starts_with($path, 'uploads/gallery/')) {
            $safe = safe_gallery_path($path);
            $full = __DIR__ . '/' . $safe;
            if ($safe !== '' && is_file($full)) {
                @unlink($full);
            }
        }
        $pdo->prepare('DELETE FROM cms_gallery WHERE id = ?')->execute([$id]);
        flash('Gallery item deleted.', 'info');
        redirect('index.php?tab=cms&sub=gallery');
    }

    if ($action === 'mark_cms_message' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? 'Read', ['New', 'Read', 'Replied'], true) ? $_POST['status'] : 'Read';
        $pdo->prepare('UPDATE cms_messages SET status = ? WHERE id = ?')->execute([$status, $id]);
        flash("Message marked {$status}.", 'info');
        redirect('index.php?tab=cms&sub=messages');
    }

    if ($action === 'convert_cms_message_to_inquiry' && $user['role'] !== 'student') {
        require_perm('inquiriesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM cms_messages WHERE id = ?');
        $stmt->execute([$id]);
        $m = $stmt->fetch();
        if ($m) {
            $defaultCourse = (string) ($pdo->query('SELECT name FROM courses ORDER BY name ASC LIMIT 1')->fetchColumn() ?: 'English Language');
            $today = today_iso();
            $pdo->prepare('INSERT INTO inquiries (name, phone, email, course, source, status, follow_up_date, created_date, notes, assigned_to) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$m['name'], $m['phone'] ?: 'N/A', $m['email'], $defaultCourse, 'Website', 'New', $today, $today, trim(($m['subject'] ? $m['subject'] . ' — ' : '') . $m['message']), $user['name']]);
            $pdo->prepare("UPDATE cms_messages SET status = 'Replied' WHERE id = ?")->execute([$id]);
            flash("Converted message from {$m['name']} into an Admissions inquiry.", 'success');
        }
        redirect('index.php?tab=cms&sub=messages');
    }

    if ($action === 'delete_cms_message' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $pdo->prepare('DELETE FROM cms_messages WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Message deleted.', 'info');
        redirect('index.php?tab=cms&sub=messages');
    }

    if ($action === 'save_kiosk_settings' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $upsertSetting('kiosk_enabled', !empty($_POST['kiosk_enabled']) ? '1' : '0');
        $upsertSetting('kiosk_checkin_enabled', !empty($_POST['kiosk_checkin_enabled']) ? '1' : '0');
        $upsertSetting('kiosk_ticker', trim((string) ($_POST['kiosk_ticker'] ?? '')));
        $upsertSetting('kiosk_refresh_sec', (string) max(15, min(600, (int) ($_POST['kiosk_refresh_sec'] ?? 60))));
        $upsertSetting('kiosk_theme', ($_POST['kiosk_theme'] ?? 'dark') === 'light' ? 'light' : 'dark');
        $upsertSetting('kiosk_late_time', preg_match('/^\d{2}:\d{2}$/', (string) ($_POST['kiosk_late_time'] ?? '')) ? (string) $_POST['kiosk_late_time'] : '09:30');
        $pin = trim((string) ($_POST['kiosk_pin'] ?? ''));
        if (!empty($_POST['clear_kiosk_pin'])) {
            $upsertSetting('kiosk_pin_hash', '');
        } elseif ($pin !== '') {
            if (strlen($pin) < 4) {
                flash('Kiosk PIN must be at least 4 characters.', 'warning');
                redirect('index.php?tab=kiosk_mgr&sub=settings');
            }
            $upsertSetting('kiosk_pin_hash', password_hash($pin, PASSWORD_DEFAULT));
        }
        log_activity('Updated Kiosk Manager settings.', 'info');
        flash('Kiosk settings saved.', 'success');
        redirect('index.php?tab=kiosk_mgr&sub=settings');
    }

    if ($action === 'save_kiosk_slide' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        $type = in_array($_POST['slide_type'] ?? 'Announcement', ['Announcement', 'Highlight', 'Course', 'Event', 'Quote'], true) ? $_POST['slide_type'] : 'Announcement';
        $accent = in_array($_POST['accent_color'] ?? 'navy', ['navy', 'gold', 'green', 'red'], true) ? $_POST['accent_color'] : 'navy';
        $dur = max(5, min(120, (int) ($_POST['duration_sec'] ?? 10)));
        $active = !empty($_POST['active']) ? 1 : 0;
        $sort = (int) ($_POST['sort_order'] ?? 0);
        $sDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['start_date'] ?? '')) ? (string) $_POST['start_date'] : '';
        $eDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['end_date'] ?? '')) ? (string) $_POST['end_date'] : '';
        if ($title === '' || $body === '') {
            flash('Slide title and body are required.', 'warning');
            redirect('index.php?tab=kiosk_mgr');
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE kiosk_slides SET title=?, body=?, slide_type=?, accent_color=?, duration_sec=?, active=?, sort_order=?, start_date=?, end_date=? WHERE id=?')
                ->execute([$title, $body, $type, $accent, $dur, $active, $sort, $sDate, $eDate, $id]);
            flash('Kiosk slide updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO kiosk_slides (title, body, slide_type, accent_color, duration_sec, active, sort_order, start_date, end_date) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$title, $body, $type, $accent, $dur, $active, $sort, $sDate, $eDate]);
            flash('Kiosk slide created.', 'success');
        }
        redirect('index.php?tab=kiosk_mgr');
    }

    if ($action === 'toggle_kiosk_slide' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $pdo->prepare('UPDATE kiosk_slides SET active = CASE WHEN active = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Slide status updated.', 'info');
        redirect('index.php?tab=kiosk_mgr');
    }

    if ($action === 'delete_kiosk_slide' && $user['role'] !== 'student') {
        require_perm('noticesWrite');
        $pdo->prepare('DELETE FROM kiosk_slides WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Kiosk slide deleted.', 'info');
        redirect('index.php?tab=kiosk_mgr');
    }

    // --- SCHOLARSHIPS & FEE WAIVERS ---
    if ($action === 'save_scholarship' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = in_array($_POST['scheme_type'] ?? 'percent', ['percent', 'fixed'], true) ? (string) $_POST['scheme_type'] : 'percent';
        $val = max(0.0, (float) ($_POST['scheme_value'] ?? 0));
        if ($type === 'percent' && $val > 100) {
            $val = 100.0;
        }
        $course = trim((string) ($_POST['course'] ?? ''));
        $criteria = trim((string) ($_POST['criteria'] ?? ''));
        $active = !empty($_POST['active']) ? 1 : 0;
        if ($name === '' || $val <= 0) {
            flash('Scholarship name and positive value are required.', 'warning');
            redirect('index.php?tab=scholarships');
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE scholarships SET name=?, scheme_type=?, scheme_value=?, course=?, criteria=?, active=? WHERE id=?')
                ->execute([$name, $type, $val, $course, $criteria, $active, $id]);
            log_activity("Updated scholarship scheme: {$name}", 'info');
            flash('Scholarship scheme updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO scholarships (name, scheme_type, scheme_value, course, criteria, active, created_date) VALUES (?,?,?,?,?,?,?)')
                ->execute([$name, $type, $val, $course, $criteria, $active, today_iso()]);
            log_activity("Created scholarship scheme: {$name}", 'success');
            flash('Scholarship scheme created.', 'success');
        }
        redirect('index.php?tab=scholarships');
    }

    if ($action === 'toggle_scholarship' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $pdo->prepare('UPDATE scholarships SET active = CASE WHEN active = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Scholarship status toggled.', 'info');
        redirect('index.php?tab=scholarships');
    }

    if ($action === 'delete_scholarship' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM scholarship_awards WHERE scholarship_id = ?');
        $cntStmt->execute([$id]);
        if ((int) $cntStmt->fetchColumn() > 0) {
            flash('Cannot delete scheme with awarded records. Revoke awards or disable it instead.', 'warning');
            redirect('index.php?tab=scholarships');
        }
        $pdo->prepare('DELETE FROM scholarships WHERE id = ?')->execute([$id]);
        flash('Scholarship scheme deleted.', 'info');
        redirect('index.php?tab=scholarships');
    }

    if ($action === 'award_scholarship' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $studentId = (int) ($_POST['student_id'] ?? 0);
        ensure_student_branch($user, $studentId, 'index.php?tab=scholarships&sub=awards');
        $schemeId = (int) ($_POST['scholarship_id'] ?? 0);
        $note = trim((string) ($_POST['note'] ?? ''));

        $stStmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
        $stStmt->execute([$studentId]);
        $student = $stStmt->fetch();
        $scStmt = $pdo->prepare('SELECT * FROM scholarships WHERE id = ? AND active = 1');
        $scStmt->execute([$schemeId]);
        $scheme = $scStmt->fetch();
        if (!$student || !$scheme) {
            flash('Select a valid student and active scholarship scheme.', 'warning');
            redirect('index.php?tab=scholarships&sub=awards');
        }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM scholarship_awards WHERE student_id = ? AND scholarship_id = ?');
        $dup->execute([$studentId, $schemeId]);
        if ((int) $dup->fetchColumn() > 0) {
            flash('This student has already received that scholarship scheme.', 'warning');
            redirect('index.php?tab=scholarships&sub=awards');
        }
        $totalFee = (float) $student['total_fee'];
        $existingDisc = (float) $student['discount'];
        $paid = (float) $student['paid'];
        $maxExtra = max(0.0, $totalFee - $existingDisc - $paid);
        $rawAmt = $scheme['scheme_type'] === 'percent'
            ? round(($totalFee * (float) $scheme['scheme_value']) / 100)
            : (float) $scheme['scheme_value'];
        $grantAmt = min($rawAmt, $maxExtra);
        if ($grantAmt <= 0) {
            flash('Student has no remaining fee balance eligible for an additional waiver.', 'warning');
            redirect('index.php?tab=scholarships&sub=awards');
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO scholarship_awards (student_id, scholarship_id, discount_amount, awarded_date, awarded_by, note) VALUES (?,?,?,?,?,?)')
                ->execute([$studentId, $schemeId, $grantAmt, today_iso(), $user['name'], $note]);
            $pdo->prepare('UPDATE students SET discount = discount + ? WHERE id = ?')
                ->execute([$grantAmt, $studentId]);
            $pdo->commit();
            log_activity("Awarded {$scheme['name']} (" . fmt_rs($grantAmt) . ") to {$student['name']}", 'success');
            flash("Awarded {$scheme['name']} (" . fmt_rs($grantAmt) . ") to {$student['name']}. Fee balance updated!", 'success');
        } catch (Throwable) {
            $pdo->rollBack();
            flash('Failed to apply scholarship award.', 'error');
        }
        redirect('index.php?tab=scholarships&sub=awards');
    }

    if ($action === 'revoke_scholarship' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $awardId = (int) ($_POST['id'] ?? 0);
        $awStmt = $pdo->prepare('SELECT * FROM scholarship_awards WHERE id = ?');
        $awStmt->execute([$awardId]);
        $aw = $awStmt->fetch();
        if ($aw) {
            $pdo->beginTransaction();
            try {
                $stStmt = $pdo->prepare('SELECT discount FROM students WHERE id = ?');
                $stStmt->execute([(int) $aw['student_id']]);
                $currDisc = (float) ($stStmt->fetchColumn() ?: 0);
                $newDisc = max(0.0, $currDisc - (float) $aw['discount_amount']);
                $pdo->prepare('UPDATE students SET discount = ? WHERE id = ?')->execute([$newDisc, (int) $aw['student_id']]);
                $pdo->prepare('DELETE FROM scholarship_awards WHERE id = ?')->execute([$awardId]);
                $pdo->commit();
                log_activity("Revoked scholarship award #{$awardId} (" . fmt_rs($aw['discount_amount']) . ')', 'warning');
                flash('Scholarship revoked and student discount adjusted.', 'info');
            } catch (Throwable) {
                $pdo->rollBack();
                flash('Failed to revoke scholarship.', 'error');
            }
        }
        redirect('index.php?tab=scholarships&sub=awards');
    }

    // --- BATCHES & COHORTS ---
    if ($action === 'save_batch' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $course = trim((string) ($_POST['course'] ?? ''));
        $shift = in_array($_POST['shift'] ?? 'Morning', ['Morning', 'Afternoon', 'Evening', 'Weekend'], true) ? (string) $_POST['shift'] : 'Morning';
        $instructor = trim((string) ($_POST['instructor'] ?? ''));
        $room = trim((string) ($_POST['room'] ?? ''));
        $startDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['start_date'] ?? '')) ? (string) $_POST['start_date'] : '';
        $endDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['end_date'] ?? '')) ? (string) $_POST['end_date'] : '';
        $capacity = max(1, min(500, (int) ($_POST['capacity'] ?? 25)));
        $feeOverride = max(0.0, (float) ($_POST['fee_override'] ?? 0));
        $status = in_array($_POST['status'] ?? 'Active', ['Planned', 'Active', 'Completed'], true) ? (string) $_POST['status'] : 'Active';
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($name === '' || $course === '') {
            flash('Batch name and course are required.', 'warning');
            redirect('index.php?tab=batches');
        }
        if ($id > 0) {
            ensure_record_branch($user, 'batches', $id, 'index.php?tab=batches');
            $pdo->prepare('UPDATE batches SET name=?, course=?, shift=?, instructor=?, room=?, start_date=?, end_date=?, capacity=?, fee_override=?, status=?, notes=? WHERE id=?')
                ->execute([$name, $course, $shift, $instructor, $room, $startDate, $endDate, $capacity, $feeOverride, $status, $notes, $id]);
            log_activity("Updated batch: {$name}", 'info');
            flash('Batch updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO batches (name, course, shift, instructor, room, start_date, end_date, capacity, fee_override, status, notes, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$name, $course, $shift, $instructor, $room, $startDate, $endDate, $capacity, $feeOverride, $status, $notes, target_branch_for_insert($user)]);
            log_activity("Created batch: {$name}", 'success');
            flash('Batch created.', 'success');
        }
        redirect('index.php?tab=batches');
    }

    if ($action === 'clone_batch' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $srcId = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'batches', $srcId, 'index.php?tab=batches');
        $st = $pdo->prepare('SELECT * FROM batches WHERE id = ?');
        $st->execute([$srcId]);
        $b = $st->fetch();
        if ($b) {
            $newName = $b['name'] . ' (Next Intake)';
            $newStart = date('Y-m-d', strtotime('+1 day'));
            $newEnd = date('Y-m-d', strtotime('+91 days'));
            $bBranch = (int) ($b['branch_id'] ?? target_branch_for_insert($user));
            if ($bBranch <= 0) $bBranch = default_branch_id();
            $pdo->prepare('INSERT INTO batches (name, course, shift, instructor, room, start_date, end_date, capacity, fee_override, status, notes, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$newName, $b['course'], $b['shift'], $b['instructor'], $b['room'], $newStart, $newEnd, (int) $b['capacity'], (float) $b['fee_override'], 'Planned', $b['notes'], $bBranch]);
            log_activity("Cloned batch {$b['name']} -> {$newName}", 'success');
            flash("Created next-intake batch: {$newName}", 'success');
        }
        redirect('index.php?tab=batches');
    }

    if ($action === 'delete_batch' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'batches', $id, 'index.php?tab=batches');
        $pdo->prepare('DELETE FROM batches WHERE id = ?')->execute([$id]);
        flash('Batch deleted.', 'info');
        redirect('index.php?tab=batches');
    }

    // --- FEE DEFAULTERS & REMINDER QUEUE ---
    if ($action === 'save_reminder_template' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $tpl = trim((string) ($_POST['fee_reminder_template'] ?? ''));
        if ($tpl !== '') {
            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $sql = $driver === 'mysql'
                ? 'REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)'
                : 'INSERT OR REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)';
            $pdo->prepare($sql)->execute(['fee_reminder_template', $tpl]);
            flash('Reminder message template saved.', 'success');
        }
        redirect('index.php?tab=reminders&sub=templates');
    }

    if ($action === 'log_fee_reminder' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $studentId = (int) ($_POST['student_id'] ?? 0);
        ensure_student_branch($user, $studentId, 'index.php?tab=reminders');
        $channel = in_array($_POST['channel'] ?? 'WhatsApp', ['WhatsApp', 'SMS', 'Phone', 'Email', 'In-Person'], true) ? (string) $_POST['channel'] : 'WhatsApp';
        $tplName = trim((string) ($_POST['template_name'] ?? 'Standard'));
        $message = trim((string) ($_POST['message'] ?? ''));
        $amtDue = max(0.0, (float) ($_POST['amount_due'] ?? 0));
        $status = in_array($_POST['status'] ?? 'Logged', ['Logged', 'Promised', 'Resolved'], true) ? (string) $_POST['status'] : 'Logged';
        $promisedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['promised_date'] ?? '')) ? (string) $_POST['promised_date'] : '';
        $note = trim((string) ($_POST['note'] ?? ''));
        if ($studentId <= 0 || $message === '') {
            flash('Student and reminder message are required.', 'warning');
            redirect('index.php?tab=reminders');
        }
        $pdo->prepare('INSERT INTO fee_reminders (student_id, channel, template_name, message, amount_due, status, promised_date, sent_by, sent_at, note) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$studentId, $channel, $tplName, $message, $amtDue, $status, $promisedDate, $user['name'], date('Y-m-d H:i:s'), $note]);
        log_activity("Logged {$channel} fee reminder for student #{$studentId} (" . fmt_rs($amtDue) . ')', 'info');
        flash('Fee reminder logged in follow-up history.', 'success');
        redirect('index.php?tab=reminders');
    }

    if ($action === 'update_reminder_status' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? 'Logged', ['Logged', 'Promised', 'Resolved'], true) ? (string) $_POST['status'] : 'Logged';
        $promisedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['promised_date'] ?? '')) ? (string) $_POST['promised_date'] : '';
        $pdo->prepare('UPDATE fee_reminders SET status=?, promised_date=? WHERE id=?')->execute([$status, $promisedDate, $id]);
        flash('Reminder status updated.', 'success');
        redirect('index.php?tab=reminders&sub=history');
    }

    // --- ALUMNI & PLACEMENT TRACKER ---
    if ($action === 'save_alumni' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $sid = (int) ($_POST['student_id'] ?? 0) ?: null;
        $name = trim((string) ($_POST['name'] ?? ''));
        $course = trim((string) ($_POST['course'] ?? ''));
        $year = preg_replace('/[^0-9]/', '', (string) ($_POST['graduation_year'] ?? date('Y')));
        if (strlen($year) !== 4) $year = date('Y');
        $employer = trim((string) ($_POST['employer'] ?? ''));
        $roleTitle = trim((string) ($_POST['role_title'] ?? ''));
        $empStatus = in_array($_POST['employment_status'] ?? 'Employed', ['Employed', 'Self-Employed', 'Higher Studies', 'Seeking'], true) ? (string) $_POST['employment_status'] : 'Employed';
        $pkg = max(0.0, (float) ($_POST['package_monthly'] ?? 0));
        $city = trim((string) ($_POST['city'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $placedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['placed_date'] ?? '')) ? (string) $_POST['placed_date'] : '';
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($name === '' || $course === '') {
            flash('Graduate name and course are required.', 'warning');
            redirect('index.php?tab=alumni');
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE alumni SET student_id=?, name=?, course=?, graduation_year=?, employer=?, role_title=?, employment_status=?, package_monthly=?, city=?, phone=?, email=?, placed_date=?, notes=? WHERE id=?')
                ->execute([$sid, $name, $course, $year, $employer, $roleTitle, $empStatus, $pkg, $city, $phone, $email, $placedDate, $notes, $id]);
            flash('Alumni record updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO alumni (student_id, name, course, graduation_year, employer, role_title, employment_status, package_monthly, city, phone, email, placed_date, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$sid, $name, $course, $year, $employer, $roleTitle, $empStatus, $pkg, $city, $phone, $email, $placedDate, $notes]);
            log_activity("Added alumni profile: {$name} ({$year})", 'success');
            flash('Alumni record added.', 'success');
        }
        redirect('index.php?tab=alumni');
    }

    if ($action === 'import_completed_alumni' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $completed = $pdo->query("SELECT * FROM students WHERE status = 'Completed'")->fetchAll();
        $added = 0;
        $chk = $pdo->prepare('SELECT COUNT(*) FROM alumni WHERE student_id = ?');
        $ins = $pdo->prepare('INSERT INTO alumni (student_id, name, course, graduation_year, employer, role_title, employment_status, package_monthly, city, phone, email, placed_date, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($completed as $s) {
            $chk->execute([(int) $s['id']]);
            if ((int) $chk->fetchColumn() > 0) continue;
            $ins->execute([(int) $s['id'], $s['name'], $s['category'], date('Y'), '', '', 'Seeking', 0, '', $s['phone'], '', '', 'Imported from completed students.']);
            $added++;
        }
        log_activity("Imported {$added} completed student(s) into Alumni Tracker.", 'success');
        flash("Imported {$added} completed student(s) into the Alumni directory.", $added > 0 ? 'success' : 'info');
        redirect('index.php?tab=alumni');
    }

    if ($action === 'delete_alumni' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $pdo->prepare('DELETE FROM alumni WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Alumni record removed.', 'info');
        redirect('index.php?tab=alumni');
    }

    // --- EXAM SCHEDULES & DATE SHEETS ---
    if ($action === 'save_exam_schedule' && $user['role'] !== 'student') {
        require_perm('assessmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $course = trim((string) ($_POST['course'] ?? ''));
        $batch = in_array($_POST['batch'] ?? 'All', ['All', 'Morning', 'Afternoon', 'Evening', 'Weekend'], true) ? (string) $_POST['batch'] : 'All';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['exam_date'] ?? '')) ? (string) $_POST['exam_date'] : '';
        $start = trim((string) ($_POST['start_time'] ?? '09:00'));
        $end = trim((string) ($_POST['end_time'] ?? '11:00'));
        $room = trim((string) ($_POST['room'] ?? 'Hall A'));
        $invig = trim((string) ($_POST['invigilator'] ?? ''));
        $totalM = max(1, (int) ($_POST['total_marks'] ?? 100));
        $passM = max(0, min($totalM, (int) ($_POST['pass_marks'] ?? 50)));
        $status = in_array($_POST['status'] ?? 'Scheduled', ['Scheduled', 'Completed', 'Cancelled'], true) ? (string) $_POST['status'] : 'Scheduled';
        $instr = trim((string) ($_POST['instructions'] ?? ''));

        if ($title === '' || $course === '' || $date === '' || $end <= $start) {
            flash('Enter title, course, valid exam date, and ensure end time is after start time.', 'warning');
            redirect('index.php?tab=exams');
        }
        // Check room & invigilator conflicts on the same exam date
        if ($status !== 'Cancelled') {
            $exStmt = $pdo->prepare("SELECT * FROM exam_schedules WHERE exam_date = ? AND status != 'Cancelled'");
            $exStmt->execute([$date]);
            foreach ($exStmt->fetchAll() as $row) {
                if ((int) $row['id'] === $id) continue;
                if (time_overlap($start, $end, (string) $row['start_time'], (string) $row['end_time'])) {
                    if ($room !== '' && strcasecmp((string) $row['room'], $room) === 0) {
                        flash("Room conflict: {$room} is already booked on {$date} ({$row['start_time']}-{$row['end_time']}) for {$row['title']}.", 'error');
                        redirect('index.php?tab=exams');
                    }
                    if ($invig !== '' && strcasecmp((string) $row['invigilator'], $invig) === 0) {
                        flash("Invigilator conflict: {$invig} is already assigned on {$date} ({$row['start_time']}-{$row['end_time']}).", 'error');
                        redirect('index.php?tab=exams');
                    }
                }
            }
        }
        if ($id > 0) {
            ensure_record_branch($user, 'exam_schedules', $id, 'index.php?tab=exams');
            $pdo->prepare('UPDATE exam_schedules SET title=?, course=?, batch=?, exam_date=?, start_time=?, end_time=?, room=?, invigilator=?, total_marks=?, pass_marks=?, status=?, instructions=? WHERE id=?')
                ->execute([$title, $course, $batch, $date, $start, $end, $room, $invig, $totalM, $passM, $status, $instr, $id]);
            flash('Exam schedule updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO exam_schedules (title, course, batch, exam_date, start_time, end_time, room, invigilator, total_marks, pass_marks, status, instructions, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$title, $course, $batch, $date, $start, $end, $room, $invig, $totalM, $passM, $status, $instr, target_branch_for_insert($user)]);
            log_activity("Scheduled exam: {$title} ({$course} on {$date})", 'success');
            flash('Exam scheduled on date sheet.', 'success');
        }
        redirect('index.php?tab=exams');
    }

    if ($action === 'set_exam_status' && $user['role'] !== 'student') {
        require_perm('assessmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'exam_schedules', $id, 'index.php?tab=exams');
        $status = in_array($_POST['status'] ?? 'Scheduled', ['Scheduled', 'Completed', 'Cancelled'], true) ? (string) $_POST['status'] : 'Scheduled';
        $pdo->prepare('UPDATE exam_schedules SET status = ? WHERE id = ?')->execute([$status, $id]);
        flash('Exam status updated to ' . $status . '.', 'info');
        redirect('index.php?tab=exams');
    }

    if ($action === 'delete_exam_schedule' && $user['role'] !== 'student') {
        require_perm('assessmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'exam_schedules', $id, 'index.php?tab=exams');
        $pdo->prepare('DELETE FROM exam_schedules WHERE id = ?')->execute([$id]);
        flash('Exam schedule deleted.', 'info');
        redirect('index.php?tab=exams');
    }

    // --- GATE PASSES & CAMPUS EXIT LOG ---
    if ($action === 'issue_gate_pass' && $user['role'] !== 'student') {
        require_perm('attendanceWrite');
        $studentId = (int) ($_POST['student_id'] ?? 0);
        ensure_student_branch($user, $studentId, 'index.php?tab=gate_passes');
        $type = in_array($_POST['pass_type'] ?? 'Early Leave', ['Early Leave', 'Medical', 'Late Entry', 'Errand', 'Visitor'], true) ? (string) $_POST['pass_type'] : 'Early Leave';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['issued_date'] ?? '')) ? (string) $_POST['issued_date'] : today_iso();
        $outTime = trim((string) ($_POST['out_time'] ?? date('H:i')));
        $expRet = trim((string) ($_POST['expected_return'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $notified = !empty($_POST['guardian_notified']) ? 1 : 0;
        if ($studentId <= 0 || $reason === '') {
            flash('Select a student and provide a reason for the gate pass.', 'warning');
            redirect('index.php?tab=gate_passes');
        }
        $passNo = 'GP-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $pdo->prepare('INSERT INTO gate_passes (pass_no, student_id, pass_type, issued_date, out_time, expected_return, actual_return, reason, approved_by, guardian_notified, status, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$passNo, $studentId, $type, $date, $outTime, $expRet, '', $reason, $user['name'], $notified, 'Open', target_branch_for_insert($user)]);
        log_activity("Issued gate pass {$passNo} ({$type}) for student #{$studentId}", 'info');
        flash("Gate pass issued: {$passNo}", 'success');
        redirect('index.php?tab=gate_passes');
    }

    if ($action === 'update_gate_pass_status' && $user['role'] !== 'student') {
        require_perm('attendanceWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'gate_passes', $id, 'index.php?tab=gate_passes');
        $status = in_array($_POST['status'] ?? 'Returned', ['Open', 'Returned', 'Closed'], true) ? (string) $_POST['status'] : 'Returned';
        $actualRet = $status === 'Returned' ? date('H:i') : trim((string) ($_POST['actual_return'] ?? ''));
        $pdo->prepare('UPDATE gate_passes SET status = ?, actual_return = CASE WHEN ? != \'\' THEN ? ELSE actual_return END WHERE id = ?')
            ->execute([$status, $actualRet, $actualRet, $id]);
        flash("Gate pass marked {$status}.", 'info');
        redirect('index.php?tab=gate_passes');
    }

    if ($action === 'delete_gate_pass' && $user['role'] !== 'student') {
        require_perm('attendanceWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'gate_passes', $id, 'index.php?tab=gate_passes');
        $pdo->prepare('DELETE FROM gate_passes WHERE id = ?')->execute([$id]);
        flash('Gate pass deleted.', 'info');
        redirect('index.php?tab=gate_passes');
    }

    // --- TRANSPORT ROUTES & ALLOCATIONS ---
    if ($action === 'save_transport_route' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['route_name'] ?? ''));
        $vehicle = trim((string) ($_POST['vehicle_no'] ?? ''));
        $driver = trim((string) ($_POST['driver_name'] ?? ''));
        $dPhone = trim((string) ($_POST['driver_phone'] ?? ''));
        $dep = trim((string) ($_POST['departure_time'] ?? '08:00'));
        $fee = max(0.0, (float) ($_POST['monthly_fee'] ?? 0));
        $cap = max(1, min(100, (int) ($_POST['capacity'] ?? 18)));
        $stops = trim((string) ($_POST['stops'] ?? ''));
        $active = !empty($_POST['active']) ? 1 : 0;
        if ($name === '') {
            flash('Route name is required.', 'warning');
            redirect('index.php?tab=transport');
        }
        if ($id > 0) {
            ensure_record_branch($user, 'transport_routes', $id, 'index.php?tab=transport');
            $pdo->prepare('UPDATE transport_routes SET route_name=?, vehicle_no=?, driver_name=?, driver_phone=?, departure_time=?, monthly_fee=?, capacity=?, stops=?, active=? WHERE id=?')
                ->execute([$name, $vehicle, $driver, $dPhone, $dep, $fee, $cap, $stops, $active, $id]);
            flash('Transport route updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO transport_routes (route_name, vehicle_no, driver_name, driver_phone, departure_time, monthly_fee, capacity, stops, active, branch_id) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$name, $vehicle, $driver, $dPhone, $dep, $fee, $cap, $stops, $active, target_branch_for_insert($user)]);
            log_activity("Added transport route: {$name}", 'success');
            flash('Transport route created.', 'success');
        }
        redirect('index.php?tab=transport');
    }

    if ($action === 'delete_transport_route' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'transport_routes', $id, 'index.php?tab=transport');
        $cStmt = $pdo->prepare("SELECT COUNT(*) FROM transport_allocations WHERE route_id = ? AND status = 'Active'");
        $cStmt->execute([$id]);
        if ((int) $cStmt->fetchColumn() > 0) {
            flash('Remove or suspend active student seats before deleting this route.', 'warning');
            redirect('index.php?tab=transport');
        }
        $pdo->prepare('DELETE FROM transport_routes WHERE id = ?')->execute([$id]);
        flash('Transport route deleted.', 'info');
        redirect('index.php?tab=transport');
    }

    if ($action === 'assign_transport' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $routeId = (int) ($_POST['route_id'] ?? 0);
        $studentId = (int) ($_POST['student_id'] ?? 0);
        ensure_record_branch($user, 'transport_routes', $routeId, 'index.php?tab=transport&sub=allocations');
        ensure_student_branch($user, $studentId, 'index.php?tab=transport&sub=allocations');
        $stop = trim((string) ($_POST['stop_name'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        $rStmt = $pdo->prepare('SELECT * FROM transport_routes WHERE id = ? AND active = 1');
        $rStmt->execute([$routeId]);
        $route = $rStmt->fetch();
        if (!$route || $studentId <= 0) {
            flash('Select a valid active route and student.', 'warning');
            redirect('index.php?tab=transport&sub=allocations');
        }
        $dup = $pdo->prepare("SELECT COUNT(*) FROM transport_allocations WHERE student_id = ? AND status = 'Active'");
        $dup->execute([$studentId]);
        if ((int) $dup->fetchColumn() > 0) {
            flash('Student already has an active transport seat. Release it first.', 'warning');
            redirect('index.php?tab=transport&sub=allocations');
        }
        $usedStmt = $pdo->prepare("SELECT COUNT(*) FROM transport_allocations WHERE route_id = ? AND status = 'Active'");
        $usedStmt->execute([$routeId]);
        if ((int) $usedStmt->fetchColumn() >= (int) $route['capacity']) {
            flash('This vehicle is at full seat capacity.', 'error');
            redirect('index.php?tab=transport&sub=allocations');
        }
        $fee = $_POST['monthly_fee'] !== '' ? max(0.0, (float) $_POST['monthly_fee']) : (float) $route['monthly_fee'];
        $pdo->prepare('INSERT INTO transport_allocations (route_id, student_id, stop_name, monthly_fee, start_date, status, note) VALUES (?,?,?,?,?,?,?)')
            ->execute([$routeId, $studentId, $stop, $fee, today_iso(), 'Active', $note]);
        log_activity("Assigned student #{$studentId} to transport route {$route['route_name']}", 'success');
        flash('Seat allocated on ' . $route['route_name'] . '.', 'success');
        redirect('index.php?tab=transport&sub=allocations');
    }

    if ($action === 'release_transport' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $pdo->prepare("UPDATE transport_allocations SET status = 'Suspended' WHERE id = ?")->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Transport seat released.', 'info');
        redirect('index.php?tab=transport&sub=allocations');
    }

    // --- COURSE SYLLABUS & LESSON PLAN TRACKER ---
    if ($action === 'save_syllabus_unit' && $user['role'] !== 'student') {
        require_perm('assignmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $course = trim((string) ($_POST['course'] ?? ''));
        $unitNo = max(1, (int) ($_POST['unit_no'] ?? 1));
        $title = trim((string) ($_POST['title'] ?? ''));
        $topics = trim((string) ($_POST['topics'] ?? ''));
        $hours = max(0.5, (float) ($_POST['planned_hours'] ?? 4));
        $inst = trim((string) ($_POST['instructor'] ?? ''));
        $target = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['target_date'] ?? '')) ? (string) $_POST['target_date'] : '';
        $status = in_array($_POST['status'] ?? 'Pending', ['Pending', 'In Progress', 'Completed'], true) ? (string) $_POST['status'] : 'Pending';
        $compDate = $status === 'Completed' ? today_iso() : '';
        $url = safe_url((string) ($_POST['resources_url'] ?? ''));
        if ($course === '' || $title === '') {
            flash('Course and unit title are required.', 'warning');
            redirect('index.php?tab=syllabus');
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE syllabus_units SET course=?, unit_no=?, title=?, topics=?, planned_hours=?, instructor=?, target_date=?, status=?, completed_date=?, resources_url=? WHERE id=?')
                ->execute([$course, $unitNo, $title, $topics, $hours, $inst, $target, $status, $compDate, $url, $id]);
            flash('Syllabus unit updated.', 'success');
        } else {
            $pdo->prepare('INSERT INTO syllabus_units (course, unit_no, title, topics, planned_hours, instructor, target_date, status, completed_date, resources_url) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$course, $unitNo, $title, $topics, $hours, $inst, $target, $status, $compDate, $url]);
            log_activity("Added syllabus unit #{$unitNo} ({$course}): {$title}", 'success');
            flash('Syllabus unit added.', 'success');
        }
        redirect('index.php?tab=syllabus&course=' . rawurlencode($course));
    }

    if ($action === 'advance_syllabus_status' && $user['role'] !== 'student') {
        require_perm('assignmentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? 'Completed', ['Pending', 'In Progress', 'Completed'], true) ? (string) $_POST['status'] : 'Completed';
        $compDate = $status === 'Completed' ? today_iso() : '';
        $pdo->prepare('UPDATE syllabus_units SET status = ?, completed_date = ? WHERE id = ?')->execute([$status, $compDate, $id]);
        flash('Unit marked ' . $status . '.', 'success');
        redirect('index.php?tab=syllabus');
    }

    if ($action === 'delete_syllabus_unit' && $user['role'] !== 'student') {
        require_perm('assignmentsWrite');
        $pdo->prepare('DELETE FROM syllabus_units WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Syllabus unit removed.', 'info');
        redirect('index.php?tab=syllabus');
    }

    // --- CAMPUS STORE & STATIONERY INVENTORY ---
    if ($action === 'save_store_item' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $sku = strtoupper(trim((string) ($_POST['sku'] ?? '')));
        $name = trim((string) ($_POST['name'] ?? ''));
        $cat = in_array($_POST['category'] ?? 'Books', ['Books', 'Uniform', 'Stationery', 'Lab Supplies', 'Certificates', 'Other'], true) ? (string) $_POST['category'] : 'Books';
        $price = max(0.0, (float) ($_POST['unit_price'] ?? 0));
        $qty = max(0, (int) ($_POST['stock_qty'] ?? 0));
        $reorder = max(0, (int) ($_POST['reorder_level'] ?? 5));
        $sup = trim((string) ($_POST['supplier'] ?? ''));
        if ($sku === '' || $name === '') {
            flash('SKU and item name are required.', 'warning');
            redirect('index.php?tab=store');
        }
        try {
            if ($id > 0) {
                ensure_record_branch($user, 'store_items', $id, 'index.php?tab=store');
                $pdo->prepare('UPDATE store_items SET sku=?, name=?, category=?, unit_price=?, stock_qty=?, reorder_level=?, supplier=?, updated_at=? WHERE id=?')
                    ->execute([$sku, $name, $cat, $price, $qty, $reorder, $sup, date('Y-m-d H:i:s'), $id]);
                flash('Store item updated.', 'success');
            } else {
                $pdo->prepare('INSERT INTO store_items (sku, name, category, unit_price, stock_qty, reorder_level, supplier, updated_at, branch_id) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([$sku, $name, $cat, $price, $qty, $reorder, $sup, date('Y-m-d H:i:s'), target_branch_for_insert($user)]);
                log_activity("Added store item {$sku}: {$name}", 'success');
                flash('Store item added.', 'success');
            }
        } catch (Throwable) {
            flash('SKU already exists or invalid item data.', 'error');
        }
        redirect('index.php?tab=store');
    }

    if ($action === 'restock_store_item' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'store_items', $id, 'index.php?tab=store');
        $addQty = max(1, (int) ($_POST['add_qty'] ?? 0));
        $pdo->prepare('UPDATE store_items SET stock_qty = stock_qty + ?, updated_at = ? WHERE id = ?')
            ->execute([$addQty, date('Y-m-d H:i:s'), $id]);
        log_activity("Restocked store item #{$id} (+{$addQty} units)", 'info');
        flash("Added {$addQty} unit(s) to stock.", 'success');
        redirect('index.php?tab=store');
    }

    if ($action === 'sell_store_item' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $itemId = (int) ($_POST['item_id'] ?? 0);
        ensure_record_branch($user, 'store_items', $itemId, 'index.php?tab=store&sub=sales');
        $studentId = (int) ($_POST['student_id'] ?? 0) ?: null;
        if ($studentId !== null) {
            ensure_student_branch($user, $studentId, 'index.php?tab=store&sub=sales');
        }
        $qty = max(1, (int) ($_POST['qty'] ?? 1));
        $saleType = ($_POST['sale_type'] ?? 'Sale') === 'Issue' ? 'Issue' : 'Sale';
        $note = trim((string) ($_POST['note'] ?? ''));

        $pdo->beginTransaction();
        try {
            $iStmt = $pdo->prepare('SELECT * FROM store_items WHERE id = ?');
            $iStmt->execute([$itemId]);
            $item = $iStmt->fetch();
            if (!$item) {
                $pdo->rollBack();
                flash('Select a valid store item.', 'warning');
                redirect('index.php?tab=store&sub=sales');
            }
            if ((int) $item['stock_qty'] < $qty) {
                $pdo->rollBack();
                flash("Insufficient stock for {$item['name']} (only {$item['stock_qty']} available).", 'error');
                redirect('index.php?tab=store&sub=sales');
            }
            $unitPrice = $saleType === 'Sale' ? (float) $item['unit_price'] : 0.0;
            $total = $unitPrice * $qty;
            $recNo = 'STR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $today = today_iso();
            $itemBranch = (int) ($item['branch_id'] ?? target_branch_for_insert($user));
            if ($itemBranch <= 0) $itemBranch = default_branch_id();

            $pdo->prepare('UPDATE store_items SET stock_qty = stock_qty - ?, updated_at = ? WHERE id = ?')
                ->execute([$qty, date('Y-m-d H:i:s'), $itemId]);
            $pdo->prepare('INSERT INTO store_sales (receipt_no, item_id, student_id, qty, unit_price, total_amount, sale_type, sale_date, sold_by, note) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$recNo, $itemId, $studentId, $qty, $unitPrice, $total, $saleType, $today, $user['name'], $note]);
            if ($saleType === 'Sale' && $total > 0) {
                $pdo->prepare('INSERT INTO transactions (tx_type, amount, category, description, tx_date, reference_receipt, branch_id) VALUES (?,?,?,?,?,?,?)')
                    ->execute(['income', $total, 'Store Sales', "Store sale: {$item['name']} x{$qty} ({$recNo})", $today, $recNo, $itemBranch]);
            }
            $pdo->commit();
            log_activity("Store {$saleType}: {$item['name']} x{$qty} ({$recNo})", 'success');
            flash($saleType === 'Sale' ? "Sold {$qty} x {$item['name']} (" . fmt_rs($total) . "). Logged in Finances!" : "Issued {$qty} x {$item['name']}. Stock updated!", 'success');
        } catch (Throwable) {
            $pdo->rollBack();
            flash('Store transaction failed.', 'error');
        }
        redirect('index.php?tab=store&sub=sales');
    }

    if ($action === 'delete_store_item' && $user['role'] !== 'student') {
        require_perm('feesWrite');
        $id = (int) ($_POST['id'] ?? 0);
        ensure_record_branch($user, 'store_items', $id, 'index.php?tab=store');
        $pdo->prepare('DELETE FROM store_items WHERE id = ?')->execute([$id]);
        flash('Store item removed.', 'info');
        redirect('index.php?tab=store');
    }

    // --- PARENT / GUARDIAN COMMUNICATION LOG ---
    if ($action === 'save_guardian_log' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $sid = (int) ($_POST['student_id'] ?? 0);
        ensure_student_branch($user, $sid, 'index.php?tab=guardian_log');
        $person = trim((string) ($_POST['contact_person'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $channel = in_array($_POST['channel'] ?? 'Call', ['Call', 'WhatsApp', 'Meeting', 'SMS', 'Email'], true) ? (string) $_POST['channel'] : 'Call';
        $topic = in_array($_POST['topic'] ?? 'General', ['Attendance', 'Fees', 'Academics', 'Behavior', 'General'], true) ? (string) $_POST['topic'] : 'General';
        $summary = trim((string) ($_POST['summary'] ?? ''));
        $followUp = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['follow_up_date'] ?? '')) ? (string) $_POST['follow_up_date'] : '';
        $status = in_array($_POST['status'] ?? 'Open', ['Open', 'Followed Up', 'Closed'], true) ? (string) $_POST['status'] : 'Open';
        if ($sid <= 0 || $summary === '') {
            flash('Select a student and enter a call/meeting summary.', 'warning');
            redirect('index.php?tab=guardian_log');
        }
        if ($person === '') {
            $stP = $pdo->prepare('SELECT fname, guardian_phone, phone FROM students WHERE id = ?');
            $stP->execute([$sid]);
            $sr = $stP->fetch();
            $person = (string) ($sr['fname'] ?? 'Guardian');
            if ($phone === '') $phone = (string) ($sr['guardian_phone'] ?: ($sr['phone'] ?? ''));
        }
        $pdo->prepare('INSERT INTO guardian_logs (student_id, contact_person, phone, channel, topic, summary, follow_up_date, status, logged_by, log_date) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$sid, $person, $phone, $channel, $topic, $summary, $followUp, $status, $user['name'], today_iso()]);
        log_activity("Logged guardian {$channel} for student #{$sid} ({$topic})", 'info');
        flash('Guardian communication saved.', 'success');
        redirect('index.php?tab=guardian_log');
    }

    if ($action === 'update_guardian_log_status' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $id = (int) ($_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? 'Followed Up', ['Open', 'Followed Up', 'Closed'], true) ? (string) $_POST['status'] : 'Followed Up';
        $pdo->prepare('UPDATE guardian_logs SET status = ? WHERE id = ?')->execute([$status, $id]);
        flash('Communication status updated.', 'success');
        redirect('index.php?tab=guardian_log');
    }

    if ($action === 'delete_guardian_log' && $user['role'] !== 'student') {
        require_perm('studentsWrite');
        $pdo->prepare('DELETE FROM guardian_logs WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('Guardian log entry deleted.', 'info');
        redirect('index.php?tab=guardian_log');
    }

    // --- MULTI-BRANCH CAMPUS MANAGEMENT ---
    if ($action === 'switch_branch') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only administrators can switch branch views.', 'error');
            redirect($back);
        }
        $target = (int) ($_POST['branch_id'] ?? 0);
        if ($target > 0 && get_branch($target) === null) {
            flash('Selected branch was not found.', 'error');
            redirect($back);
        }
        $_SESSION['active_branch_id'] = $target;
        flash('Switched view to: ' . branch_name($target), 'info');
        redirect($back);
    }

    if ($action === 'save_branch') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only administrators can manage branches.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $code = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', trim((string) ($_POST['branch_code'] ?? ''))));
        $name = trim((string) ($_POST['name'] ?? ''));
        $city = trim((string) ($_POST['city'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $manager = trim((string) ($_POST['manager_name'] ?? ''));
        $hours = trim((string) ($_POST['opening_hours'] ?? 'Mon–Sat · 8:00 AM – 6:00 PM'));
        $status = in_array($_POST['status'] ?? 'Active', ['Active', 'Inactive'], true) ? (string) $_POST['status'] : 'Active';
        $target = max(0.0, (float) ($_POST['monthly_target_revenue'] ?? 0));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        $mgrUser = strtolower((string) preg_replace('/[^a-z0-9._-]/i', '', trim((string) ($_POST['manager_username'] ?? ''))));
        $mgrPass = trim((string) ($_POST['manager_password'] ?? ''));

        if ($code === '' || $name === '') {
            flash('Branch code and campus name are required.', 'warning');
            redirect('index.php?tab=branches&sub=manage');
        }
        try {
            if ($id > 0) {
                $existing = get_branch($id);
                if ($existing && (int) ($existing['is_head_office'] ?? 0) === 1) {
                    $status = 'Active'; // Head office must stay active
                }
                $pdo->prepare('UPDATE branches SET branch_code=?, name=?, city=?, address=?, phone=?, email=?, manager_name=?, opening_hours=?, status=?, monthly_target_revenue=?, notes=? WHERE id=?')
                    ->execute([$code, $name, $city, $address, $phone, $email, $manager, $hours, $status, $target, $notes, $id]);

                $mgrAcct = branch_manager_for_branch($id);
                $loginMsg = '';
                if ($mgrAcct) {
                    if ($mgrPass !== '') {
                        if (strlen($mgrPass) < 6) {
                            flash('Branch updated, but manager password must be at least 6 characters.', 'warning');
                            redirect('index.php?tab=branches&sub=manage&edit=' . $id);
                        }
                        $pdo->prepare('UPDATE users SET password_hash = ?, active = 1 WHERE id = ?')
                            ->execute([password_hash($mgrPass, PASSWORD_DEFAULT), (int) $mgrAcct['id']]);
                        $loginMsg = " Manager password reset for @{$mgrAcct['username']}.";
                    }
                } elseif ($mgrUser !== '' || $mgrPass !== '') {
                    if ($mgrUser === '' || strlen($mgrPass) < 6) {
                        flash('Branch updated, but to create a branch login enter both username and a password (min 6 chars).', 'warning');
                        redirect('index.php?tab=branches&sub=manage&edit=' . $id);
                    }
                    $chk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(username) = ?');
                    $chk->execute([$mgrUser]);
                    if ((int) $chk->fetchColumn() > 0) {
                        flash("Branch updated, but username \"{$mgrUser}\" is already taken.", 'error');
                        redirect('index.php?tab=branches&sub=manage&edit=' . $id);
                    }
                    $pdo->prepare('INSERT INTO users (username, password_hash, role, name, email, phone, active, branch_id, permissions_json) VALUES (?,?,?,?,?,?,1,?,NULL)')
                        ->execute([$mgrUser, password_hash($mgrPass, PASSWORD_DEFAULT), 'branch_manager', $manager !== '' ? $manager : "{$name} Manager", $email, $phone, $id]);
                    $loginMsg = " Branch login created: @{$mgrUser}.";
                }
                log_activity("Updated branch {$code} — {$name}{$loginMsg}", 'info');
                flash("Branch \"{$name}\" updated.{$loginMsg}", 'success');
            } else {
                if (($mgrUser !== '' || $mgrPass !== '') && ($mgrUser === '' || strlen($mgrPass) < 6)) {
                    flash('To create a branch login, enter both Manager Username and Password (min 6 characters).', 'warning');
                    redirect('index.php?tab=branches&sub=manage');
                }
                if ($mgrUser !== '') {
                    $chk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(username) = ?');
                    $chk->execute([$mgrUser]);
                    if ((int) $chk->fetchColumn() > 0) {
                        flash("Manager username \"{$mgrUser}\" is already taken. Choose another username.", 'error');
                        redirect('index.php?tab=branches&sub=manage');
                    }
                }
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO branches (branch_code, name, city, address, phone, email, manager_name, opening_hours, status, is_head_office, monthly_target_revenue, notes, created_at) VALUES (?,?,?,?,?,?,?,?,?,0,?,?,?)')
                    ->execute([$code, $name, $city, $address, $phone, $email, $manager, $hours, $status, $target, $notes, date('Y-m-d H:i:s')]);
                $newBranchId = (int) $pdo->lastInsertId();
                $loginMsg = '';
                if ($mgrUser !== '' && $mgrPass !== '') {
                    $pdo->prepare('INSERT INTO users (username, password_hash, role, name, email, phone, active, branch_id, permissions_json) VALUES (?,?,?,?,?,?,1,?,NULL)')
                        ->execute([$mgrUser, password_hash($mgrPass, PASSWORD_DEFAULT), 'branch_manager', $manager !== '' ? $manager : "{$name} Manager", $email, $phone, $newBranchId]);
                    $loginMsg = " Branch CMS Login: @{$mgrUser} | Password: {$mgrPass}";
                }
                $pdo->commit();
                log_activity("Created new branch {$code} — {$name}" . ($mgrUser !== '' ? " (login @{$mgrUser})" : ''), 'success');
                flash("Branch \"{$name}\" ({$code}) created.{$loginMsg}", 'success');
            }
        } catch (Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash("Branch code \"{$code}\" already exists or login username is taken.", 'error');
        }
        redirect('index.php?tab=branches&sub=manage');
    }

    if ($action === 'toggle_branch_status') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only administrators can change branch status.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $b = get_branch($id);
        if (!$b) {
            flash('Branch not found.', 'error');
            redirect('index.php?tab=branches&sub=manage');
        }
        if ((int) ($b['is_head_office'] ?? 0) === 1) {
            flash('Head Office branch cannot be deactivated.', 'warning');
            redirect('index.php?tab=branches&sub=manage');
        }
        $newStatus = ($b['status'] ?? 'Active') === 'Active' ? 'Inactive' : 'Active';
        $pdo->prepare('UPDATE branches SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
        log_activity("Set branch {$b['branch_code']} status to {$newStatus}", 'warning');
        flash("Branch \"{$b['name']}\" marked {$newStatus}.", 'success');
        redirect('index.php?tab=branches&sub=manage');
    }

    if ($action === 'set_head_office') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only administrators can designate Head Office.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $b = get_branch($id);
        if (!$b) {
            flash('Branch not found.', 'error');
            redirect('index.php?tab=branches&sub=manage');
        }
        $pdo->beginTransaction();
        try {
            $pdo->exec('UPDATE branches SET is_head_office = 0');
            $pdo->prepare("UPDATE branches SET is_head_office = 1, status = 'Active' WHERE id = ?")->execute([$id]);
            $pdo->commit();
            log_activity("Designated {$b['name']} ({$b['branch_code']}) as Head Office", 'warning');
            flash("\"{$b['name']}\" is now the Head Office campus.", 'success');
        } catch (Throwable) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Could not update Head Office designation.', 'error');
        }
        redirect('index.php?tab=branches&sub=manage');
    }

    if ($action === 'delete_branch') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only administrators can delete branches.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $b = get_branch($id);
        if (!$b) {
            flash('Branch not found.', 'error');
            redirect('index.php?tab=branches&sub=manage');
        }
        if ((int) ($b['is_head_office'] ?? 0) === 1) {
            flash('Head Office cannot be deleted. Transfer HQ designation first.', 'error');
            redirect('index.php?tab=branches&sub=manage');
        }
        $c1 = $pdo->prepare('SELECT COUNT(*) FROM students WHERE branch_id = ?');
        $c1->execute([$id]);
        $c2 = $pdo->prepare('SELECT COUNT(*) FROM users WHERE branch_id = ?');
        $c2->execute([$id]);
        $c3 = $pdo->prepare('SELECT COUNT(*) FROM staff_profiles WHERE branch_id = ?');
        $c3->execute([$id]);
        $linked = (int) $c1->fetchColumn() + (int) $c2->fetchColumn() + (int) $c3->fetchColumn();
        if ($linked > 0) {
            flash("Cannot delete \"{$b['name']}\": {$linked} student/staff/user record(s) are still assigned to it. Transfer or reassign them first.", 'error');
            redirect('index.php?tab=branches&sub=manage');
        }
        $pdo->prepare('DELETE FROM branches WHERE id = ?')->execute([$id]);
        if ((int) ($_SESSION['active_branch_id'] ?? 0) === $id) {
            $_SESSION['active_branch_id'] = 0;
        }
        log_activity("Deleted branch {$b['branch_code']} — {$b['name']}", 'warning');
        flash("Branch \"{$b['name']}\" deleted.", 'info');
        redirect('index.php?tab=branches&sub=manage');
    }

    if ($action === 'transfer_student_branch') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only Head Office administrators can transfer students between branches.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $toBranchId = (int) ($_POST['to_branch_id'] ?? 0);
        $transferDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['transfer_date'] ?? '')) ? (string) $_POST['transfer_date'] : today_iso();
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));

        $stQ = $pdo->prepare('SELECT * FROM students WHERE id = ? LIMIT 1');
        $stQ->execute([$studentId]);
        $student = $stQ->fetch();
        $toBranch = get_branch($toBranchId);

        if (!$student || !$toBranch) {
            flash('Please select a valid student and destination branch.', 'warning');
            redirect('index.php?tab=branches&sub=transfers');
        }
        $fromBranchId = (int) ($student['branch_id'] ?? default_branch_id());
        if ($fromBranchId <= 0) $fromBranchId = default_branch_id();
        if ($fromBranchId === $toBranchId) {
            flash('Student is already enrolled at that branch.', 'warning');
            redirect('index.php?tab=branches&sub=transfers');
        }
        if (($toBranch['status'] ?? 'Active') !== 'Active') {
            flash('Cannot transfer a student to an inactive branch.', 'error');
            redirect('index.php?tab=branches&sub=transfers');
        }

        $trfNo = 'TRF-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE students SET branch_id = ? WHERE id = ?')->execute([$toBranchId, $studentId]);
            $pdo->prepare("UPDATE users SET branch_id = ? WHERE student_id = ? AND role = 'student'")->execute([$toBranchId, $studentId]);
            $pdo->prepare('INSERT INTO branch_transfers (transfer_no, student_id, from_branch_id, to_branch_id, transfer_date, reason, transferred_by, status, note) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$trfNo, $studentId, $fromBranchId, $toBranchId, $transferDate, $reason, $user['name'], 'Completed', $note]);
            $pdo->commit();
            log_activity("Transferred {$student['name']} (#{$studentId}) from " . branch_name($fromBranchId) . " to {$toBranch['name']} ({$trfNo})", 'warning');
            flash("Transfer complete ({$trfNo}): {$student['name']} moved to {$toBranch['name']}.", 'success');
        } catch (Throwable) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Transfer failed. Please try again.', 'error');
        }
        redirect('index.php?tab=branches&sub=transfers');
    }

    if ($action === 'assign_user_branch') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only administrators can assign staff accounts to branches.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $uid = (int) ($_POST['user_id'] ?? 0);
        $bid = (int) ($_POST['branch_id'] ?? 0);
        $b = get_branch($bid);
        if ($uid <= 0 || !$b) {
            flash('Select a valid account and branch.', 'warning');
            redirect('index.php?tab=branches&sub=assignments');
        }
        $pdo->prepare('UPDATE users SET branch_id = ? WHERE id = ?')->execute([$bid, $uid]);
        log_activity("Assigned user #{$uid} to branch {$b['name']}", 'info');
        flash("Account assigned to {$b['name']}.", 'success');
        redirect('index.php?tab=branches&sub=assignments');
    }

    // --- RBAC ROLE MANAGEMENT (Super Admin Only) ---
    if ($action === 'save_role_permissions') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only Super Administrators can edit role permissions.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $slug = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string) ($_POST['role_slug'] ?? '')));
        $roleRow = get_role($slug);
        if (!$roleRow) {
            flash('Role not found.', 'error');
            redirect('index.php?tab=roles');
        }
        if ($slug === 'super_admin') {
            flash('Super Administrator always retains full locked access to prevent self-lockout.', 'warning');
            redirect('index.php?tab=roles&role=super_admin');
        }
        $postedPerms = (array) ($_POST['perms'] ?? []);
        $clean = [];
        foreach (all_permission_keys() as $k) {
            $clean[$k] = !empty($postedPerms[$k]);
        }
        $now = date('Y-m-d H:i:s');
        $pdo->prepare('UPDATE roles SET permissions_json = ?, updated_at = ? WHERE slug = ?')
            ->execute([json_encode($clean), $now, $slug]);

        $syncUsers = !empty($_POST['sync_users']);
        if ($syncUsers) {
            $pdo->prepare('UPDATE users SET permissions_json = NULL WHERE role = ?')->execute([$slug]);
        }
        $enabledCount = count(array_filter($clean));
        log_activity("Updated RBAC checkboxes for role '{$slug}' ({$enabledCount} permissions enabled" . ($syncUsers ? ', synced users' : '') . ')', 'warning');
        flash('Saved permissions for ' . $roleRow['name'] . " ({$enabledCount} features enabled" . ($syncUsers ? ' & synced to assigned accounts' : '') . ').', 'success');
        redirect('index.php?tab=roles&sub=matrix&role=' . urlencode($slug));
    }

    if ($action === 'create_role') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only Super Administrators can create roles.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $rawSlug = trim((string) ($_POST['slug'] ?? ''));
        $slug = strtolower((string) preg_replace('/[^a-z0-9_]+/', '_', $rawSlug !== '' ? $rawSlug : $name));
        $slug = trim($slug, '_');
        $desc = trim((string) ($_POST['description'] ?? ''));
        $cloneFrom = strtolower(trim((string) ($_POST['clone_from'] ?? '')));

        if ($name === '' || $slug === '' || strlen($slug) < 2) {
            flash('Role name and valid slug (letters, numbers, underscore) are required.', 'warning');
            redirect('index.php?tab=roles&sub=roles');
        }
        if (get_role($slug) !== null) {
            flash("A role with key \"{$slug}\" already exists.", 'error');
            redirect('index.php?tab=roles&sub=roles');
        }
        $startPerms = empty_permission_map();
        if ($cloneFrom !== '' && $cloneFrom !== 'super_admin' && get_role($cloneFrom) !== null) {
            $startPerms = get_role_permissions($cloneFrom);
        }
        $now = date('Y-m-d H:i:s');
        try {
            $pdo->prepare("INSERT INTO roles (slug, name, description, login_channel, is_system, permissions_json, created_at, updated_at) VALUES (?,?,?,'cms',0,?,?,?)")
                ->execute([$slug, $name, $desc, json_encode($startPerms), $now, $now]);
            log_activity("Created custom role '{$name}' ({$slug})", 'success');
            flash("Custom role \"{$name}\" created. Tick its permissions below!", 'success');
            redirect('index.php?tab=roles&sub=matrix&role=' . urlencode($slug));
        } catch (Throwable) {
            flash('Could not create role. Ensure the role key is unique.', 'error');
            redirect('index.php?tab=roles&sub=roles');
        }
    }

    if ($action === 'update_role_meta') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only Super Administrators can edit roles.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $slug = strtolower(trim((string) ($_POST['role_slug'] ?? '')));
        $name = trim((string) ($_POST['name'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        if ($slug === '' || $name === '' || get_role($slug) === null) {
            flash('Valid role and display name are required.', 'warning');
            redirect('index.php?tab=roles&sub=roles');
        }
        $pdo->prepare('UPDATE roles SET name = ?, description = ?, updated_at = ? WHERE slug = ?')
            ->execute([$name, $desc, date('Y-m-d H:i:s'), $slug]);
        log_activity("Updated role metadata for '{$slug}'", 'info');
        flash("Role \"{$name}\" updated.", 'success');
        redirect('index.php?tab=roles&sub=roles');
    }

    if ($action === 'reset_role_defaults') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only Super Administrators can reset role defaults.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $slug = strtolower(trim((string) ($_POST['role_slug'] ?? '')));
        $roleRow = get_role($slug);
        if (!$roleRow || $slug === 'super_admin') {
            flash('Cannot reset that role.', 'warning');
            redirect('index.php?tab=roles&sub=matrix');
        }
        $defaults = default_role_permissions($slug);
        $pdo->prepare('UPDATE roles SET permissions_json = ?, updated_at = ? WHERE slug = ?')
            ->execute([json_encode($defaults), date('Y-m-d H:i:s'), $slug]);
        $pdo->prepare('UPDATE users SET permissions_json = NULL WHERE role = ?')->execute([$slug]);
        log_activity("Reset role '{$slug}' to minimum default permissions", 'warning');
        flash("Reset \"{$roleRow['name']}\" to minimum-privilege default rules.", 'success');
        redirect('index.php?tab=roles&sub=matrix&role=' . urlencode($slug));
    }

    if ($action === 'delete_role') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only Super Administrators can delete roles.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $slug = strtolower(trim((string) ($_POST['role_slug'] ?? '')));
        $roleRow = get_role($slug);
        if (!$roleRow) {
            flash('Role not found.', 'error');
            redirect('index.php?tab=roles&sub=roles');
        }
        if ((int) ($roleRow['is_system'] ?? 0) === 1) {
            flash('System default roles cannot be deleted.', 'error');
            redirect('index.php?tab=roles&sub=roles');
        }
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = ?');
        $cntStmt->execute([$slug]);
        $assigned = (int) $cntStmt->fetchColumn();
        if ($assigned > 0) {
            flash("Cannot delete \"{$roleRow['name']}\": {$assigned} user(s) still use this role. Reassign them first.", 'error');
            redirect('index.php?tab=roles&sub=roles');
        }
        $pdo->prepare('DELETE FROM roles WHERE slug = ?')->execute([$slug]);
        log_activity("Deleted custom role '{$slug}'", 'warning');
        flash("Custom role \"{$roleRow['name']}\" deleted.", 'info');
        redirect('index.php?tab=roles&sub=roles');
    }

    if ($action === 'change_user_role') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only Super Administrators can reassign user roles.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $uid = (int) ($_POST['user_id'] ?? 0);
        $newRole = strtolower(trim((string) ($_POST['role'] ?? '')));
        $resetOverride = !empty($_POST['reset_override']);
        if ($uid === (int) $user['id'] && $newRole !== 'super_admin') {
            flash('You cannot remove your own Super Administrator role.', 'error');
            redirect('index.php?tab=roles&sub=users');
        }
        if ($uid <= 0 || $newRole === '' || $newRole === 'student' || get_role($newRole) === null) {
            flash('Please select a valid user and staff role.', 'warning');
            redirect('index.php?tab=roles&sub=users');
        }
        if ($resetOverride) {
            $pdo->prepare('UPDATE users SET role = ?, permissions_json = NULL WHERE id = ?')->execute([$newRole, $uid]);
        } else {
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$newRole, $uid]);
        }
        log_activity("Changed role of user #{$uid} to '{$newRole}'", 'warning');
        flash('User role updated to ' . role_label($newRole) . ($resetOverride ? ' (synced to role checkboxes).' : '.'), 'success');
        redirect('index.php?tab=roles&sub=users');
    }

    if ($action === 'reset_user_perm_override') {
        if (($user['role'] ?? '') !== 'super_admin') {
            flash('Only Super Administrators can reset user overrides.', 'error');
            redirect('index.php?tab=dashboard');
        }
        $uid = (int) ($_POST['user_id'] ?? 0);
        $pdo->prepare('UPDATE users SET permissions_json = NULL WHERE id = ?')->execute([$uid]);
        log_activity("Cleared custom permission override for user #{$uid}", 'info');
        flash('Account now inherits live from its role checkboxes.', 'success');
        redirect('index.php?tab=roles&sub=users');
    }

    flash('Action completed.', 'info');
    redirect($back);
}
