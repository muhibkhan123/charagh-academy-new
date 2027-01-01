<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
send_no_cache_headers();

$settings = get_settings();
$user = current_user();
$logoUrl = ($settings['logo'] === 'assets/logo.png' && is_file(__DIR__ . '/assets/logo-192.png'))
    ? 'assets/logo-192.png'
    : $settings['logo'];

if (!$user || ($user['role'] ?? '') !== 'super_admin') {
    http_response_code(403);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width,initial-scale=1">
      <meta name="robots" content="noindex, nofollow">
      <title>API Documentation — Restricted | <?= e($settings['name']) ?></title>
      <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:linear-gradient(145deg,#082740 0%,#0b3b60 100%);color:#0f172a}
        .card{max-width:460px;width:100%;background:#fff;border-radius:16px;padding:30px;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.3)}
        h1{margin:8px 0;font-size:21px;color:#082740}
        p{color:#475569;font-size:14px;line-height:1.55}
        .btns{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:18px}
        a{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:9px 18px;border-radius:8px;font-weight:700;font-size:13.5px;text-decoration:none}
        .primary{background:#0b3b60;color:#fff}
        .ghost{background:#f1f5f9;color:#0f172a}
      </style>
    </head>
    <body>
      <main class="card">
        <img src="<?= e($logoUrl) ?>" alt="<?= e($settings['name']) ?> logo" width="56" height="56">
        <h1>Administrator Sign-In Required</h1>
        <p>The internal PHP Backend API Reference is restricted to <strong>super_admin</strong> accounts to prevent exposing backend routes publicly.</p>
        <div class="btns">
          <a href="index.php?login=admin" class="primary">Admin Sign In</a>
          <a href="website.php" class="ghost">Back to Website</a>
        </div>
      </main>
    </body>
    </html>
    <?php
    exit;
}

$endpoints = [
    'auth' => [
        'title' => 'Authentication & RBAC',
        'desc' => 'Session authentication, strictly isolated CMS vs. Admin login gateways, brute-force lockout, profile management, and staff permission controls.',
        'items' => [
            [
                'id' => 'auth-setup',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'setup_admin',
                'perm' => 'First-Run Only',
                'perm_type' => 'gold',
                'summary' => 'Creates the initial super_admin account and optionally seeds sample data. Locks permanently once any super_admin row exists.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token from csrf_field().'],
                    ['action', 'string', 'Yes', 'Must equal "setup_admin".'],
                    ['name', 'string', 'No', 'Display name (defaults to "Administrator").'],
                    ['username', 'string', 'Yes', 'Lowercased unique admin username.'],
                    ['password', 'string', 'Yes', 'Minimum 6 characters. Stored via password_hash(PASSWORD_DEFAULT).'],
                    ['load_demo', 'flag', 'No', 'Send "1" to run seed_sample_data().'],
                ],
                'response' => '302 Redirect -> index.php?tab=dashboard (regenerates session ID, sets $_SESSION["user_id"], writes audit log).',
                'curl' => "curl -X POST https://[domain]/index.php \\\n  -b cookies.txt -c cookies.txt \\\n  -d \"csrf_token=TOKEN&action=setup_admin&name=Admin&username=admin&password=StrongPass1&load_demo=1\"",
            ],
            [
                'id' => 'auth-login-cms',
                'method' => 'POST',
                'route' => 'index.php?login=cms',
                'action' => 'login_cms',
                'perm' => 'Public (student, teacher)',
                'perm_type' => 'teal',
                'summary' => 'Dedicated login endpoint for students and teachers only. URL query (?login=cms) and POST action must match — blocks super_admin accounts and prevents hidden-field tampering.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', 'Must equal "login_cms" and URL must contain ?login=cms.'],
                    ['username', 'string', 'Yes', 'Case-insensitive active username. Locked 10 min after 5 failures.'],
                    ['password', 'string', 'Yes', 'Verified with password_verify().'],
                ],
                'response' => '302 Redirect -> index.php?tab=student_portal (student) or index.php?tab=dashboard (teacher). On failure: flash error & redirect to index.php?login=cms.',
                'curl' => "curl -X POST \"https://[domain]/index.php?login=cms\" \\\n  -b cookies.txt -c cookies.txt \\\n  -d \"csrf_token=TOKEN&action=login_cms&username=std_1&password=YOUR_PASSWORD\"",
            ],
            [
                'id' => 'auth-login-admin',
                'method' => 'POST',
                'route' => 'index.php?login=admin',
                'action' => 'login_admin',
                'perm' => 'Public (super_admin only)',
                'perm_type' => 'navy',
                'summary' => 'Hidden/noindex administrator gateway accessed from the footer lock icon. Strictly allows role="super_admin"; rejects students and teachers with anti-enumeration error handling.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', 'Must equal "login_admin" and URL must contain ?login=admin.'],
                    ['username', 'string', 'Yes', 'Active super_admin username. Rate-limited (5 fails / 10 min).'],
                    ['password', 'string', 'Yes', 'Verified with password_verify().'],
                ],
                'response' => '302 Redirect -> index.php?tab=dashboard. On failure: increments login_attempts & redirects back to index.php?login=admin.',
                'curl' => "curl -X POST \"https://[domain]/index.php?login=admin\" \\\n  -b cookies.txt -c cookies.txt \\\n  -d \"csrf_token=TOKEN&action=login_admin&username=admin&password=YOUR_PASSWORD\"",
            ],
            [
                'id' => 'auth-login-legacy',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'login',
                'perm' => 'Blocked',
                'perm_type' => 'red',
                'summary' => 'Legacy unscoped login action is explicitly rejected to guarantee role-route separation.',
                'params' => [
                    ['action', 'string', 'Yes', '"login" always fails with a flash error.'],
                ],
                'response' => '302 Redirect -> website.php with flash("Please use the CMS Login button or footer Admin lock icon to sign in.").',
                'curl' => "# Intentionally disabled — use login_cms or login_admin instead.",
            ],
            [
                'id' => 'auth-logout',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'logout',
                'perm' => 'Authenticated',
                'perm_type' => 'slate',
                'summary' => 'Writes audit log, empties $_SESSION, calls session_destroy(), and returns the visitor to the public website.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', 'Must equal "logout".'],
                ],
                'response' => '302 Redirect -> index.php (renders public website.php when logged out).',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=logout\"",
            ],
            [
                'id' => 'auth-update-profile',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'update_profile',
                'perm' => 'Authenticated',
                'perm_type' => 'slate',
                'summary' => 'Updates the current signed-in user\'s name, email, and phone fields.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"update_profile"'],
                    ['name', 'string', 'No', 'Defaults to existing name.'],
                    ['email', 'string', 'No', 'Contact email.'],
                    ['phone', 'string', 'No', 'Contact phone number.'],
                ],
                'response' => '302 Redirect -> index.php?tab=profile.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=update_profile&name=Updated+Name&phone=0300-1234567\"",
            ],
            [
                'id' => 'auth-change-password',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'change_password',
                'perm' => 'Authenticated',
                'perm_type' => 'slate',
                'summary' => 'Self-service password change requiring verification of the current password.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"change_password"'],
                    ['old_password', 'string', 'Yes', 'Must match existing password_hash.'],
                    ['new_password', 'string', 'Yes', 'Minimum 6 characters.'],
                ],
                'response' => '302 Redirect -> index.php?tab=profile (warning audit log recorded).',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=change_password&old_password=OLD&new_password=NEW_STRONG\"",
            ],
            [
                'id' => 'auth-create-staff',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'create_staff_user',
                'perm' => 'super_admin',
                'perm_type' => 'navy',
                'summary' => 'Creates a new teacher (with default RBAC permissions) or super_admin login account.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"create_staff_user"'],
                    ['username', 'string', 'Yes', 'Lowercased unique login name.'],
                    ['password', 'string', 'Yes', 'Minimum 6 characters.'],
                    ['name', 'string', 'No', 'Full display name.'],
                    ['role', 'enum', 'No', '"teacher" (default) or "super_admin".'],
                    ['category', 'string', 'No', 'Course scope applied to teacher accounts.'],
                ],
                'response' => '302 Redirect -> index.php?tab=settings.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=create_staff_user&username=ali_t&password=Pass123&name=Ali+Khan&role=teacher&category=English+Language\"",
            ],
            [
                'id' => 'auth-update-perms',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'update_staff_permissions',
                'perm' => 'super_admin',
                'perm_type' => 'navy',
                'summary' => 'Updates the JSON RBAC permissions map for a teacher account (only keys defined in default_teacher_permissions() are persisted).',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"update_staff_permissions"'],
                    ['user_id', 'int', 'Yes', 'Target teacher user ID.'],
                    ['perms[KEY]', 'bool', 'No', 'Checkbox flags such as studentsRead, studentsWrite, feesWrite, attendanceWrite, etc.'],
                ],
                'response' => '302 Redirect -> index.php?tab=settings&sub=staff.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=update_staff_permissions&user_id=2&perms[studentsRead]=1&perms[attendanceWrite]=1\"",
            ],
            [
                'id' => 'auth-toggle-staff',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'toggle_staff_active / reset_staff_password',
                'perm' => 'super_admin',
                'perm_type' => 'navy',
                'summary' => 'Activates/deactivates a non-student account (cannot deactivate self) or resets its password (min 6 chars).',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"toggle_staff_active" or "reset_staff_password".'],
                    ['user_id', 'int', 'Yes', 'Target staff user ID (role != student).'],
                    ['new_password', 'string', 'Cond.', 'Required for reset_staff_password (min 6 characters).'],
                ],
                'response' => '302 Redirect -> index.php?tab=settings&sub=staff.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=toggle_staff_active&user_id=2\"",
            ],
        ],
    ],
    'students' => [
        'title' => 'Student Management',
        'desc' => 'Full student lifecycle endpoints: enrollment with auto portal login, profile photo upload, CSV import, password resets, admissions conversion, remarks, batch graduation/promotion, and verified certificates.',
        'items' => [
            [
                'id' => 'std-save',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'save_student',
                'perm' => 'studentsWrite',
                'perm_type' => 'amber',
                'summary' => 'Creates a new student (when id omitted/0) or updates an existing record. On enroll: auto-creates std_{id} portal user, and if paid > 0 records initial fee_payments receipt + transactions income entry. Supports multipart photo upload.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"save_student"'],
                    ['id', 'int', 'No', 'Omit or 0 to enroll new student; > 0 to update.'],
                    ['name', 'string', 'Yes', 'Student full name.'],
                    ['fname', 'string', 'No', 'Father / Guardian name (default "Guardian").'],
                    ['phone / guardian_phone', 'string', 'No', 'Primary and guardian phone numbers.'],
                    ['cnic / address / notes', 'string', 'No', 'Optional identity, address, and admin notes.'],
                    ['gender', 'enum', 'No', 'Male | Female | Other (default Male).'],
                    ['category', 'string', 'No', 'Course name (default "Computer Science").'],
                    ['duration', 'string', 'No', 'e.g. "3 Months".'],
                    ['batch', 'enum', 'No', 'Morning | Afternoon | Evening | Weekend.'],
                    ['total_fee / discount / paid', 'float', 'No', 'Non-negative PKR amounts.'],
                    ['status', 'enum', 'No', 'Active | Completed | Suspended | Dropped.'],
                    ['enroll_date', 'date', 'No', 'YYYY-MM-DD (defaults to today).'],
                    ['portal_password', 'string', 'No', 'Optional initial login password on create (auto-generated hex if blank).'],
                    ['photo', 'file', 'No', 'multipart/form-data image upload (MIME validated, stored in uploads/).'],
                ],
                'response' => '302 Redirect -> index.php?tab=students. On create: flash displays generated std_{id} username and initial password.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -F \"csrf_token=TOKEN\" -F \"action=save_student\" \\\n  -F \"name=Ayesha Khan\" -F \"category=English Language\" -F \"batch=Morning\" \\\n  -F \"total_fee=18000\" -F \"paid=5000\" -F \"photo=@avatar.jpg\"",
            ],
            [
                'id' => 'std-delete',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'delete_student',
                'perm' => 'studentsDelete',
                'perm_type' => 'red',
                'summary' => 'Permanently removes a student record and its paired student portal user row.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"delete_student"'],
                    ['id', 'int', 'Yes', 'Student ID to remove.'],
                ],
                'response' => '302 Redirect -> index.php?tab=students (warning audit log recorded).',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=delete_student&id=12\"",
            ],
            [
                'id' => 'std-reset-pass',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'reset_student_password',
                'perm' => 'studentsWrite',
                'perm_type' => 'amber',
                'summary' => 'Resets (or creates if missing) the student\'s portal login password and ensures active = 1.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"reset_student_password"'],
                    ['student_id', 'int', 'Yes', 'Target student ID.'],
                    ['new_password', 'string', 'No', 'Min 6 chars. If omitted, generates random 8-hex-char password.'],
                ],
                'response' => '302 Redirect -> index.php?tab=students (flash shows @username & new password once).',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=reset_student_password&student_id=12&new_password=TempPass1\"",
            ],
            [
                'id' => 'std-import-csv',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'import_students_csv',
                'perm' => 'studentsWrite',
                'perm_type' => 'amber',
                'summary' => 'Bulk-imports students from an uploaded CSV (max 2 MB) and provisions randomized std_{id} portal logins for each imported row. Expected columns match GET ?export=csv&type=students_template.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"import_students_csv"'],
                    ['csv_file', 'file', 'Yes', 'CSV file <= 2 MB with header row: name, fname, phone, guardian_phone, gender, category, duration, batch, total_fee, discount, paid, enroll_date.'],
                ],
                'response' => '302 Redirect -> index.php?tab=students with imported/skipped counts.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -F \"csrf_token=TOKEN\" -F \"action=import_students_csv\" -F \"csv_file=@students.csv\"",
            ],
            [
                'id' => 'std-convert-inquiry',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'convert_inquiry',
                'perm' => 'inquiriesWrite + studentsWrite',
                'perm_type' => 'amber',
                'summary' => 'Converts an admissions inquiry into an active student using the matched course default fee/duration, creates a std_{id} account, and links converted_student_id.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"convert_inquiry"'],
                    ['id', 'int', 'Yes', 'Eligible inquiry ID (status != "Converted").'],
                ],
                'response' => '302 Redirect -> index.php?tab=inquiries with generated student login credentials.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=convert_inquiry&id=7\"",
            ],
            [
                'id' => 'std-bulk-promote',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'bulk_promote_students',
                'perm' => 'studentsWrite',
                'perm_type' => 'amber',
                'summary' => 'Batch-updates status (and optionally batch) for all currently Active students enrolled in a given course.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"bulk_promote_students"'],
                    ['from_course', 'string', 'Yes', 'Exact course name.'],
                    ['new_status', 'enum', 'No', 'Completed (default) | Active | Suspended.'],
                    ['new_batch', 'enum', 'No', 'Optional: Morning | Afternoon | Evening | Weekend.'],
                ],
                'response' => '302 Redirect -> index.php?tab=students showing affected student count.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=bulk_promote_students&from_course=Computer+Science&new_status=Completed\"",
            ],
            [
                'id' => 'std-remark',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'save_student_remark / delete_student_remark',
                'perm' => 'studentsWrite (non-student)',
                'perm_type' => 'amber',
                'summary' => 'Appends or deletes a behavior, warning, parent call, or achievement entry on a student\'s 360° dossier.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"save_student_remark" or "delete_student_remark".'],
                    ['student_id', 'int', 'Yes', 'Target student ID.'],
                    ['remark_type', 'enum', 'Cond.', 'Achievement | Warning | Parent Call | Note (save).'],
                    ['title / details', 'string', 'Cond.', 'Title required for save; details optional.'],
                    ['id', 'int', 'Cond.', 'Remark ID (required for delete).'],
                ],
                'response' => '302 Redirect -> index.php?tab=student_view&id={student_id}.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=save_student_remark&student_id=12&remark_type=Achievement&title=Top+Scorer\"",
            ],
            [
                'id' => 'std-cert',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'issue_certificate / toggle_certificate_status',
                'perm' => 'studentsWrite',
                'perm_type' => 'amber',
                'summary' => 'Computes aggregate quiz + speech percentage/grade, generates a unique serial TCA-CERT-YYYYMMDD-XXXXXX, or toggles Active/Revoked status.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"issue_certificate" or "toggle_certificate_status".'],
                    ['student_id', 'int', 'Cond.', 'Required for issue_certificate.'],
                    ['id', 'int', 'Cond.', 'Certificate record ID for toggle_certificate_status.'],
                ],
                'response' => '302 Redirect -> index.php?tab=certificates (verifiable publicly at verify.php?cert=SERIAL).',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=issue_certificate&student_id=12\"",
            ],
            [
                'id' => 'std-self-assign',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'student_submit_assignment',
                'perm' => 'student role only',
                'perm_type' => 'teal',
                'summary' => 'Allows a signed-in student to submit homework text and an optional HTTPS link.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"student_submit_assignment"'],
                    ['assignment_id', 'int', 'Yes', 'Target assignment ID.'],
                    ['content', 'string', 'Yes', 'Submission text body.'],
                    ['link_url', 'url', 'No', 'Filtered through safe_url().'],
                ],
                'response' => '302 Redirect -> index.php?tab=student_portal.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=student_submit_assignment&assignment_id=3&content=Completed+work\"",
            ],
            [
                'id' => 'std-self-quiz',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'student_submit_quiz',
                'perm' => 'student role only',
                'perm_type' => 'teal',
                'summary' => 'Grades a published MCQ assessment server-side, stores full question-by-question answer review JSON, and logs score.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"student_submit_quiz"'],
                    ['test_id', 'int', 'Yes', 'Published test ID (is_published = 1).'],
                    ['ans[INDEX]', 'int', 'No', 'Selected option index (0..3) per question index.'],
                ],
                'response' => '302 Redirect -> index.php?tab=student_portal with score summary flash.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=student_submit_quiz&test_id=1&ans[0]=2&ans[1]=0\"",
            ],
        ],
    ],
    'fees' => [
        'title' => 'Fee Collection & Receipts',
        'desc' => 'Tuition payment recording, automatic receipt generation, ledger synchronization, transactional receipt voiding, and individual/bulk installment scheduling.',
        'items' => [
            [
                'id' => 'fee-collect',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'collect_fee',
                'perm' => 'feesWrite',
                'perm_type' => 'amber',
                'summary' => 'Collects tuition against a student\'s remaining arrears (capped automatically at student_arrears()), updates students.paid, inserts fee_payments receipt (REC-XXXXXX), posts an income transaction to ledger, and optionally marks an installment Paid.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"collect_fee"'],
                    ['student_id', 'int', 'Yes', 'Existing student ID.'],
                    ['amount', 'float', 'Yes', '> 0 PKR. Automatically capped at remaining arrears.'],
                    ['method', 'string', 'No', 'Payment method (default "Cash", e.g. Bank, EasyPaisa, JazzCash).'],
                    ['pay_date', 'date', 'No', 'YYYY-MM-DD (default today).'],
                    ['note', 'string', 'No', 'Optional receipt note.'],
                    ['installment_id', 'int', 'No', 'Optional pending installment ID to mark Paid with the new receipt_no.'],
                ],
                'response' => '302 Redirect -> index.php?tab=fees with generated receipt number REC-XXXXXX.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=collect_fee&student_id=12&amount=5000&method=Cash&pay_date=2027-01-01\"",
            ],
            [
                'id' => 'fee-void',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'delete_receipt',
                'perm' => 'feesWrite',
                'perm_type' => 'red',
                'summary' => 'Atomically voids a fee receipt inside a database transaction: subtracts payment from students.paid (floored at 0), deletes paired ledger transaction, reverts linked installment back to Pending, and deletes the receipt.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"delete_receipt"'],
                    ['id', 'int', 'Yes', 'fee_payments.id to void.'],
                ],
                'response' => '302 Redirect -> index.php?tab=fees&sub=history (warning audit log recorded).',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=delete_receipt&id=4\"",
            ],
            [
                'id' => 'fee-add-inst',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'add_installment',
                'perm' => 'feesWrite',
                'perm_type' => 'amber',
                'summary' => 'Schedules a single pending tuition installment for a student.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"add_installment"'],
                    ['student_id', 'int', 'Yes', 'Target student ID.'],
                    ['label', 'string', 'No', 'Label (default "Installment").'],
                    ['amount', 'float', 'Yes', 'Minimum 1 PKR.'],
                    ['due_date', 'date', 'No', 'YYYY-MM-DD (default today).'],
                ],
                'response' => '302 Redirect -> index.php?tab=fees&sub=installments.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=add_installment&student_id=12&label=Feb+Tuition&amount=5000&due_date=2027-02-05\"",
            ],
            [
                'id' => 'fee-bulk-inst',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'bulk_generate_installments',
                'perm' => 'feesWrite',
                'perm_type' => 'amber',
                'summary' => 'Generates a pending installment for every Active student (optionally filtered by course). Skips students who already have an installment with the same label.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"bulk_generate_installments"'],
                    ['course', 'string', 'No', 'Empty = all Active students; otherwise exact course name.'],
                    ['label', 'string', 'No', 'Installment label (default "Monthly Tuition").'],
                    ['amount', 'float', 'Yes', 'Minimum 1 PKR.'],
                    ['due_date', 'date', 'No', 'YYYY-MM-DD (default today).'],
                ],
                'response' => '302 Redirect -> index.php?tab=fees&sub=installments showing count generated.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=bulk_generate_installments&course=English+Language&label=Jan+2027&amount=4000&due_date=2027-01-10\"",
            ],
            [
                'id' => 'fee-del-inst',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'delete_installment',
                'perm' => 'feesWrite',
                'perm_type' => 'red',
                'summary' => 'Removes a scheduled installment row by ID.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"delete_installment"'],
                    ['id', 'int', 'Yes', 'installments.id.'],
                ],
                'response' => '302 Redirect -> index.php?tab=fees&sub=installments.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=delete_installment&id=9\"",
            ],
            [
                'id' => 'fee-print',
                'method' => 'GET',
                'route' => 'print.php?doc={type}',
                'action' => 'receipt | demand | statement | pnl',
                'perm' => 'Authenticated',
                'perm_type' => 'slate',
                'summary' => 'Printable HTML documents for fee receipts, fee demand notices, full student fee account statements, and Profit & Loss statements.',
                'params' => [
                    ['doc', 'enum', 'Yes', 'receipt | demand | statement | pnl (also supports idcard, transcript, certificate, paper, salary, honorroll, notice, sheet, admit, batch_idcards).'],
                    ['id', 'int', 'Cond.', 'Receipt or student ID depending on doc type.'],
                ],
                'response' => '200 OK printable HTML document.',
                'curl' => "curl \"https://[domain]/print.php?doc=receipt&id=4\" -b cookies.txt",
            ],
        ],
    ],
    'attendance' => [
        'title' => 'Attendance & Leave Management',
        'desc' => 'Daily student register, self-service leave requests & approvals (auto-syncing attendance), staff attendance tied to payroll deductions, and lobby kiosk check-in terminal.',
        'items' => [
            [
                'id' => 'att-save',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'save_attendance',
                'perm' => 'attendanceWrite',
                'perm_type' => 'amber',
                'summary' => 'Upserts daily attendance rows using composite primary key {att_date}_{student_id} (MySQL REPLACE / SQLite INSERT OR REPLACE).',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"save_attendance"'],
                    ['att_date', 'date', 'No', 'YYYY-MM-DD (default today).'],
                    ['status[SID]', 'enum', 'Yes', 'Present | Absent | Late | Leave per student ID.'],
                    ['course[SID]', 'string', 'No', 'Course name mapped per student ID.'],
                    ['note[SID]', 'string', 'No', 'Optional remark per student ID.'],
                ],
                'response' => '302 Redirect -> index.php?tab=attendance&date={att_date}.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=save_attendance&att_date=2027-01-01&status[12]=Present&course[12]=English+Language\"",
            ],
            [
                'id' => 'att-leave-submit',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'student_submit_leave',
                'perm' => 'student role only',
                'perm_type' => 'teal',
                'summary' => 'Creates a Pending leave request for the currently authenticated student.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"student_submit_leave"'],
                    ['from_date / to_date', 'date', 'Yes', 'YYYY-MM-DD, with to_date >= from_date.'],
                    ['reason', 'string', 'Yes', 'Non-empty reason for absence.'],
                ],
                'response' => '302 Redirect -> index.php?tab=student_portal.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=student_submit_leave&from_date=2027-01-05&to_date=2027-01-06&reason=Family+event\"",
            ],
            [
                'id' => 'att-leave-review',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'review_leave_request',
                'perm' => 'attendanceWrite',
                'perm_type' => 'amber',
                'summary' => 'Approves or rejects a Pending leave request. When Approved, automatically upserts up to 31 days of Leave entries into the attendance table.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"review_leave_request"'],
                    ['id', 'int', 'Yes', 'leave_requests.id (must be Pending).'],
                    ['decision', 'enum', 'Yes', '"Approved" or "Rejected" (anything else maps to Rejected).'],
                    ['review_note', 'string', 'No', 'Optional reviewer note.'],
                ],
                'response' => '302 Redirect -> index.php?tab=attendance&sub=leaves.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=review_leave_request&id=3&decision=Approved&review_note=Granted\"",
            ],
            [
                'id' => 'att-staff-save',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'save_staff_attendance',
                'perm' => 'hrWrite',
                'perm_type' => 'amber',
                'summary' => 'Upserts daily staff attendance rows keyed by {att_date}_{staff_id}.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"save_staff_attendance"'],
                    ['att_date', 'date', 'No', 'YYYY-MM-DD (default today).'],
                    ['status[STAFF_ID]', 'enum', 'Yes', 'Present | Absent | Late | Leave.'],
                    ['note[STAFF_ID]', 'string', 'No', 'Optional note.'],
                ],
                'response' => '302 Redirect -> index.php?tab=hr_payroll&sub=attendance&date={att_date}.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=save_staff_attendance&att_date=2027-01-01&status[2]=Present\"",
            ],
            [
                'id' => 'att-payroll-sync',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'sync_payroll_attendance',
                'perm' => 'hrWrite',
                'perm_type' => 'amber',
                'summary' => 'Counts monthly Absent days from staff_attendance for every Pending payroll slip in the target month and recalculates net_salary (deducting base_salary / 30 per absent day).',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"sync_payroll_attendance"'],
                    ['pay_month', 'string', 'No', 'YYYY-MM (defaults to current month).'],
                ],
                'response' => '302 Redirect -> index.php?tab=hr_payroll&month={pay_month}.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=sync_payroll_attendance&pay_month=2027-01\"",
            ],
            [
                'id' => 'att-kiosk-checkin',
                'method' => 'POST',
                'route' => 'kiosk.php?mode=checkin',
                'action' => 'kiosk_checkin / kiosk_unlock / kiosk_lock',
                'perm' => 'PIN Optional (Lobby Terminal)',
                'perm_type' => 'teal',
                'summary' => 'Self-service lobby attendance check-in. When kiosk_pin_hash is set, terminal must be unlocked with kiosk_unlock first. Parses numeric ID or TCA-XXXX format and marks Present or Late based on kiosk_late_time.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"kiosk_unlock", "kiosk_lock", or "kiosk_checkin".'],
                    ['pin', 'string', 'Cond.', 'Required for kiosk_unlock (verified via password_verify).'],
                    ['reg_id', 'string', 'Cond.', 'Required for kiosk_checkin (e.g. "1" or "TCA-0001").'],
                ],
                'response' => '200 OK instant greeting card with student photo & Present/Late status.',
                'curl' => "curl -X POST \"https://[domain]/kiosk.php?mode=checkin\" -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=kiosk_checkin&reg_id=TCA-0001\"",
            ],
        ],
    ],
    'ajax' => [
        'title' => 'AJAX Search, Exports & Backups',
        'desc' => 'JSON live search API, UTF-8 CSV data exports (formula-injection protected via csv_cell()), full JSON backup export, and transactional restore.',
        'items' => [
            [
                'id' => 'ajax-search',
                'method' => 'GET',
                'route' => 'index.php?ajax=search&q={query}',
                'action' => 'JSON API',
                'perm' => 'Authenticated (non-student)',
                'perm_type' => 'slate',
                'summary' => 'Global Ctrl+K command palette search across students, inquiries, fee receipts, library books, and support tickets (scoped by RBAC permissions).',
                'params' => [
                    ['ajax', 'string', 'Yes', 'Must equal "search".'],
                    ['q', 'string', 'Yes', 'Search substring (min 1 char).'],
                ],
                'response' => '401 {"items":[]} if unauthenticated. 200 OK JSON: {"items":[{"group":"Student","label":"#1 Ali","sub":"English · 0300...","url":"index.php?tab=students&q=Ali"}]}.',
                'curl' => "curl \"https://[domain]/index.php?ajax=search&q=ali\" -b cookies.txt",
            ],
            [
                'id' => 'export-csv',
                'method' => 'GET',
                'route' => 'index.php?export=csv&type={type}',
                'action' => 'CSV Download',
                'perm' => 'reportsRead (+ module perm)',
                'perm_type' => 'amber',
                'summary' => 'Streams UTF-8 BOM-prefixed CSV exports for spreadsheets. Specific modules also check feesRead, viewRevenue, attendanceRead, or hrRead.',
                'params' => [
                    ['export', 'string', 'Yes', '"csv"'],
                    ['type', 'enum', 'Yes', 'students | students_template | fees | transactions | attendance | payroll | library | assets | tickets.'],
                ],
                'response' => '200 OK text/csv attachment (TCA_{type}_{YYYY-MM-DD}.csv).',
                'curl' => "curl -OJ \"https://[domain]/index.php?export=csv&type=fees\" -b cookies.txt",
            ],
            [
                'id' => 'export-backup',
                'method' => 'GET',
                'route' => 'index.php?export=backup_json',
                'action' => 'JSON Backup',
                'perm' => 'super_admin',
                'perm_type' => 'navy',
                'summary' => 'Exports all 36 academy, HR, library, asset, CMS, kiosk, and audit log tables as a single downloadable JSON snapshot.',
                'params' => [
                    ['export', 'string', 'Yes', '"backup_json"'],
                ],
                'response' => '200 OK application/json attachment (TCA_PHP_Backup_{YYYY-MM-DD}.json).',
                'curl' => "curl -OJ \"https://[domain]/index.php?export=backup_json\" -b cookies.txt",
            ],
            [
                'id' => 'import-backup',
                'method' => 'POST',
                'route' => 'index.php',
                'action' => 'import_backup_json',
                'perm' => 'super_admin',
                'perm_type' => 'navy',
                'summary' => 'Restores a previously exported JSON backup using a strict table/column whitelist inside a single database transaction (rolls back on any error). Preserves users table accounts.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"import_backup_json"'],
                    ['backup_file', 'file', 'Yes', 'Valid JSON backup upload (<= 10 MB).'],
                ],
                'response' => '302 Redirect -> index.php?tab=settings&sub=backup.',
                'curl' => "curl -X POST https://[domain]/index.php -b cookies.txt \\\n  -F \"csrf_token=TOKEN\" -F \"action=import_backup_json\" -F \"backup_file=@backup.json\"",
            ],
        ],
    ],
    'public' => [
        'title' => 'Public & Utility Endpoints',
        'desc' => 'Unauthenticated endpoints powering the public Academy Website, online admission intake, certificate verification, and SEO sitemap.',
        'items' => [
            [
                'id' => 'pub-contact',
                'method' => 'POST',
                'route' => 'website.php#contact',
                'action' => 'public_contact',
                'perm' => 'Public (Rate-limited)',
                'perm_type' => 'teal',
                'summary' => 'Submits a contact message into cms_messages. Protected by CSRF token and IP rate limit (6 messages / hour).',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['action', 'string', 'Yes', '"public_contact"'],
                    ['name / message', 'string', 'Yes', 'Sender name and inquiry body.'],
                    ['phone / email / subject', 'string', 'No', 'Optional contact metadata.'],
                ],
                'response' => '200 OK renders inline confirmation banner on website.php#contact.',
                'curl' => "curl -X POST \"https://[domain]/website.php\" -b cookies.txt \\\n  -d \"csrf_token=TOKEN&action=public_contact&name=Visitor&phone=0300-0000000&message=Course+timings?\"",
            ],
            [
                'id' => 'pub-apply',
                'method' => 'POST',
                'route' => 'apply.php',
                'action' => 'Admission Intake',
                'perm' => 'Public (Rate-limited)',
                'perm_type' => 'teal',
                'summary' => 'Creates a New inquiry in Admissions CRM and returns a unique TCA-APP-XXXX reference ID. IP rate limit: 5 submissions / hour.',
                'params' => [
                    ['csrf_token', 'string', 'Yes', 'Session CSRF token.'],
                    ['name / phone / course', 'string', 'Yes', 'Phone must be >= 7 characters.'],
                    ['guardian / email / notes', 'string', 'No', 'Optional metadata.'],
                    ['batch', 'enum', 'No', 'Morning | Afternoon | Evening | Weekend.'],
                ],
                'response' => '200 OK confirmation card with Reference ID TCA-APP-XXXX.',
                'curl' => "curl -X POST \"https://[domain]/apply.php\" -b cookies.txt \\\n  -d \"csrf_token=TOKEN&name=Zain&phone=03001234567&course=Computer+Science&batch=Morning\"",
            ],
            [
                'id' => 'pub-verify',
                'method' => 'GET',
                'route' => 'verify.php?cert={serial}',
                'action' => 'Certificate Lookup',
                'perm' => 'Public (noindex on lookup)',
                'perm_type' => 'teal',
                'summary' => 'Looks up a serial-tracked certificate in certificate_issues (case-insensitive) and displays Active, Revoked, or Not Found.',
                'params' => [
                    ['cert', 'string', 'No', 'Serial e.g. TCA-CERT-20270101-A1B2C3. Individual lookups send noindex, nofollow.'],
                ],
                'response' => '200 OK HTML verification result card.',
                'curl' => "curl \"https://[domain]/verify.php?cert=TCA-CERT-20270101-A1B2C3\"",
            ],
            [
                'id' => 'pub-sitemap',
                'method' => 'GET',
                'route' => 'sitemap.php',
                'action' => 'XML Sitemap',
                'perm' => 'Public',
                'perm_type' => 'slate',
                'summary' => 'Emits live application/xml sitemap containing /, apply.php, verify.php, and all published cms_pages.',
                'params' => [],
                'response' => '200 OK application/xml (uses SITE_URL from .env, else detected host or [domain]).',
                'curl' => "curl \"https://[domain]/sitemap.php\"",
            ],
        ],
    ],
];

$totalEndpoints = 0;
foreach ($endpoints as $grp) {
    $totalEndpoints += count($grp['items']);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>PHP Backend API Documentation | <?= e($settings['name']) ?></title>
  <link rel="icon" type="image/png" href="<?= e($logoUrl) ?>">
  <style>
    :root{
      --navy:#082740;--navy2:#0b3b60;--gold:#c8961e;--teal:#0f766e;--red:#b91c1c;
      --bg:#f8fafc;--surface:#ffffff;--surface2:#f1f5f9;--border:#e2e8f0;
      --text:#0f172a;--muted:#475569;--code-bg:#0f172a;--code-fg:#e2e8f0;
    }
    body.dark{
      --bg:#0b1220;--surface:#111a2e;--surface2:#19253f;--border:#263554;
      --text:#f1f5f9;--muted:#94a3b8;--code-bg:#060a14;--code-fg:#e2e8f0;
    }
    *{box-sizing:border-box}
    html{scroll-behavior:smooth}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.5;overflow-x:clip}
    code,pre,.mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
    a{color:var(--navy2);text-decoration:none}
    body.dark a{color:#7dd3fc}
    :focus-visible{outline:3px solid var(--gold);outline-offset:2px;border-radius:6px}
    .skip{position:absolute;left:-9999px;top:0;z-index:100;background:var(--navy);color:#fff;padding:12px 16px;font-weight:700}
    .skip:focus{left:0}
    .topbar{position:sticky;top:0;z-index:50;background:var(--navy);color:#fff;border-bottom:2px solid var(--gold);padding:10px 18px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .brand{display:flex;align-items:center;gap:10px;color:#fff;min-width:0}
    .brand img{width:34px;height:34px;border-radius:7px;background:#fff;padding:2px;flex-shrink:0}
    .brand strong{font-size:15px;display:block;line-height:1.15}
    .brand span{font-size:11.5px;color:#cbd5e1}
    .top-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
    .search-box{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.26);color:#fff;border-radius:8px;padding:7px 12px;min-height:38px;font-size:14px;width:230px;max-width:100%}
    .search-box::placeholder{color:#cbd5e1}
    .tbtn{background:rgba(255,255,255,.12);color:#fff;border:1px solid rgba(255,255,255,.24);border-radius:8px;padding:7px 12px;min-height:38px;font-size:13px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center}
    .tbtn:hover{background:rgba(255,255,255,.22)}
    .layout{display:grid;grid-template-columns:264px minmax(0,1fr);max-width:1400px;margin:0 auto}
    aside{position:sticky;top:60px;height:calc(100vh - 60px);overflow-y:auto;border-right:1px solid var(--border);background:var(--surface);padding:16px 14px}
    .toc-group{margin-bottom:14px}
    .toc-head{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);padding:4px 8px}
    .toc-link{display:flex;align-items:center;justify-content:space-between;gap:6px;padding:7px 8px;border-radius:7px;font-size:13px;color:var(--text);font-weight:600}
    .toc-link:hover{background:var(--surface2)}
    .toc-sub{display:block;padding:4px 8px 4px 16px;font-size:12px;color:var(--muted);border-radius:6px}
    .toc-sub:hover{background:var(--surface2);color:var(--text)}
    .cnt{background:var(--surface2);color:var(--muted);padding:1px 7px;border-radius:999px;font-size:11px}
    main{padding:26px clamp(16px,3vw,36px) 60px;min-width:0}
    .hero{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:24px;margin-bottom:22px}
    .hero h1{margin:0 0 8px;font-size:clamp(22px,3vw,30px);color:var(--text)}
    .hero p{margin:0;color:var(--muted);max-width:780px;font-size:14.5px}
    .meta-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-top:18px}
    .meta-card{background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:12px 14px}
    .meta-card .k{font-size:11px;font-weight:700;text-transform:uppercase;color:var(--muted)}
    .meta-card .v{font-size:14px;font-weight:800;margin-top:2px}
    .sec{margin-top:34px;scroll-margin-top:78px}
    .sec > h2{margin:0 0 4px;font-size:22px;border-bottom:2px solid var(--border);padding-bottom:8px}
    .sec > p{margin:6px 0 16px;color:var(--muted);font-size:14px}
    .ep{background:var(--surface);border:1px solid var(--border);border-radius:12px;margin-bottom:16px;overflow:hidden;scroll-margin-top:78px}
    .ep-head{padding:14px 18px;border-bottom:1px solid var(--border);background:var(--surface2);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
    .ep-title{display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:0}
    .method{display:inline-block;padding:3px 9px;border-radius:6px;font-size:11.5px;font-weight:800;letter-spacing:.03em;color:#fff}
    .m-POST{background:#0f766e}
    .m-GET{background:#1d4ed8}
    .route{font-size:13.5px;font-weight:700;color:var(--text)}
    .act{font-size:12.5px;font-weight:700;color:var(--gold);background:rgba(200,150,30,.12);padding:2px 8px;border-radius:6px}
    .perm{font-size:11.5px;font-weight:700;padding:3px 9px;border-radius:999px;white-space:nowrap}
    .p-navy{background:#dbeafe;color:#1e3a8a}
    .p-teal{background:#ccfbf1;color:#115e59}
    .p-amber{background:#fef3c7;color:#92400e}
    .p-red{background:#fee2e2;color:#991b1b}
    .p-gold{background:#fef9c3;color:#854d0e}
    .p-slate{background:#e2e8f0;color:#334155}
    .ep-body{padding:16px 18px}
    .ep-body > p{margin:0 0 12px;font-size:14px;color:var(--text)}
    .tbl-wrap{overflow-x:auto;border:1px solid var(--border);border-radius:8px;margin-bottom:12px}
    table{width:100%;border-collapse:collapse;font-size:13px;min-width:540px}
    th{text-align:left;background:var(--surface2);padding:8px 10px;font-size:11.5px;text-transform:uppercase;color:var(--muted);border-bottom:1px solid var(--border)}
    td{padding:8px 10px;border-bottom:1px solid var(--border);vertical-align:top}
    tr:last-child td{border-bottom:0}
    .req-y{color:#b91c1c;font-weight:700}
    .req-n{color:var(--muted)}
    .resp{background:var(--surface2);border-left:3px solid var(--navy2);padding:9px 12px;border-radius:0 8px 8px 0;font-size:13px;margin-bottom:12px}
    .code-wrap{position:relative}
    pre{margin:0;background:var(--code-bg);color:var(--code-fg);padding:12px 54px 12px 14px;border-radius:8px;font-size:12.5px;overflow-x:auto;line-height:1.45}
    .copy-btn{position:absolute;top:8px;right:8px;background:#334155;color:#fff;border:0;border-radius:6px;padding:4px 9px;font-size:11.5px;font-weight:700;cursor:pointer}
    .copy-btn:hover{background:#475569}
    .hidden{display:none !important}
    .empty-msg{display:none;background:var(--surface);border:1px dashed var(--border);border-radius:12px;padding:28px;text-align:center;color:var(--muted);margin-top:20px}
    .mob-toc{display:none}
    @media(max-width:960px){
      .layout{grid-template-columns:1fr}
      aside{position:fixed;top:0;left:-280px;width:270px;height:100vh;z-index:80;transition:left .2s ease;box-shadow:10px 0 30px rgba(0,0,0,.25)}
      aside.open{left:0}
      .mob-toc{display:inline-flex}
      .search-box{width:170px}
    }
    @media print{
      .topbar,aside,.copy-btn,.mob-toc{display:none !important}
      .layout{display:block}
      .ep{break-inside:avoid}
    }
    @media(prefers-reduced-motion:reduce){
      html{scroll-behavior:auto}
      *{transition-duration:0.01ms !important}
    }
  </style>
</head>
<body>
  <a href="#main" class="skip">Skip to API reference</a>
  <header class="topbar">
    <a href="index.php?tab=settings" class="brand">
      <img src="<?= e($logoUrl) ?>" alt="<?= e($settings['name']) ?> logo" width="34" height="34">
      <div>
        <strong><?= e($settings['name']) ?></strong>
        <span>PHP Backend API Reference · <?= e($totalEndpoints) ?> Endpoints</span>
      </div>
    </a>
    <div class="top-actions">
      <button type="button" class="tbtn mob-toc" id="tocToggle" aria-expanded="false" aria-controls="tocNav">Sections</button>
      <input type="search" id="apiSearch" class="search-box" placeholder="Search endpoint or param..." aria-label="Search API endpoints">
      <button type="button" class="tbtn" id="themeBtn">Dark Mode</button>
      <a href="index.php?tab=dashboard" class="tbtn">← Portal</a>
    </div>
  </header>

  <div class="layout">
    <aside id="tocNav" aria-label="API sections navigation">
      <div class="toc-group">
        <div class="toc-head">Reference</div>
        <a href="#overview" class="toc-link"><span>Overview &amp; Security</span></a>
      </div>
      <?php foreach ($endpoints as $key => $grp): ?>
        <div class="toc-group">
          <a href="#sec-<?= e($key) ?>" class="toc-link">
            <span><?= e($grp['title']) ?></span>
            <span class="cnt"><?= count($grp['items']) ?></span>
          </a>
          <?php foreach ($grp['items'] as $item): ?>
            <a href="#<?= e($item['id']) ?>" class="toc-sub mono"><?= e($item['action']) ?></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </aside>

    <main id="main">
      <section id="overview" class="hero">
        <h1>PHP Backend API Documentation</h1>
        <p>Complete developer reference for the standalone <strong>PHP 8+ (PDO)</strong> backend of <?= e($settings['name']) ?>. All state-changing endpoints use session cookies + CSRF protection (<code>csrf_token</code>) with strict role/RBAC enforcement (<code>super_admin</code>, <code>teacher</code>, <code>student</code>), while search, exports, verification, and sitemap routes serve JSON, CSV, HTML, or XML.</p>
        <div class="meta-grid">
          <div class="meta-card"><div class="k">Base URL</div><div class="v mono">https://[domain]/</div></div>
          <div class="meta-card"><div class="k">Auth Mechanism</div><div class="v">PHPSESSID + CSRF Token</div></div>
          <div class="meta-card"><div class="k">Login Rate Limit</div><div class="v">5 failures / 10 min</div></div>
          <div class="meta-card"><div class="k">Public Form Limits</div><div class="v">Apply: 5/hr · Contact: 6/hr</div></div>
        </div>
      </section>

      <div id="emptyState" class="empty-msg">No endpoints match your search query. Try clearing the search box.</div>

      <?php foreach ($endpoints as $key => $grp): ?>
        <section id="sec-<?= e($key) ?>" class="sec" data-group>
          <h2><?= e($grp['title']) ?></h2>
          <p><?= e($grp['desc']) ?></p>

          <?php foreach ($grp['items'] as $item):
            $permCls = 'p-' . ($item['perm_type'] ?? 'slate');
            $searchBlob = strtolower($item['method'] . ' ' . $item['route'] . ' ' . $item['action'] . ' ' . $item['perm'] . ' ' . $item['summary'] . ' ' . implode(' ', array_column($item['params'], 0)));
          ?>
            <article id="<?= e($item['id']) ?>" class="ep" data-search="<?= e($searchBlob) ?>">
              <div class="ep-head">
                <div class="ep-title">
                  <span class="method m-<?= e($item['method']) ?>"><?= e($item['method']) ?></span>
                  <span class="route mono"><?= e($item['route']) ?></span>
                  <span class="act mono"><?= e($item['action']) ?></span>
                </div>
                <span class="perm <?= e($permCls) ?>"><?= e($item['perm']) ?></span>
              </div>
              <div class="ep-body">
                <p><?= e($item['summary']) ?></p>
                <?php if (!empty($item['params'])): ?>
                  <div class="tbl-wrap">
                    <table>
                      <thead>
                        <tr><th>Parameter</th><th>Type</th><th>Required</th><th>Description / Constraints</th></tr>
                      </thead>
                      <tbody>
                        <?php foreach ($item['params'] as [$pName, $pType, $pReq, $pDesc]): ?>
                          <tr>
                            <td class="mono"><strong><?= e($pName) ?></strong></td>
                            <td class="mono"><?= e($pType) ?></td>
                            <td class="<?= str_starts_with($pReq, 'Yes') ? 'req-y' : 'req-n' ?>"><?= e($pReq) ?></td>
                            <td><?= e($pDesc) ?></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
                <div class="resp"><strong>Response / Side Effects:</strong> <?= e($item['response']) ?></div>
                <div class="code-wrap">
                  <button type="button" class="copy-btn" data-copy>Copy</button>
                  <pre><code><?= e($item['curl']) ?></code></pre>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </section>
      <?php endforeach; ?>
    </main>
  </div>

  <script>
    (function(){
      var search=document.getElementById('apiSearch');
      var cards=Array.prototype.slice.call(document.querySelectorAll('.ep'));
      var groups=Array.prototype.slice.call(document.querySelectorAll('[data-group]'));
      var empty=document.getElementById('emptyState');
      if(search){
        search.addEventListener('input',function(){
          var q=search.value.trim().toLowerCase(),shown=0;
          cards.forEach(function(c){
            var ok=!q||c.getAttribute('data-search').indexOf(q)!==-1;
            c.classList.toggle('hidden',!ok);
            if(ok)shown++;
          });
          groups.forEach(function(g){
            var vis=g.querySelectorAll('.ep:not(.hidden)').length;
            g.classList.toggle('hidden',vis===0);
          });
          empty.style.display=shown===0?'block':'none';
        });
      }
      document.querySelectorAll('[data-copy]').forEach(function(b){
        b.addEventListener('click',function(){
          var code=b.parentElement.querySelector('code');
          if(!code||!navigator.clipboard)return;
          navigator.clipboard.writeText(code.textContent).then(function(){
            var old=b.textContent;b.textContent='Copied!';
            setTimeout(function(){b.textContent=old;},1200);
          });
        });
      });
      var themeBtn=document.getElementById('themeBtn');
      if(localStorage.getItem('api_docs_dark')==='1'){document.body.classList.add('dark');themeBtn.textContent='Light Mode';}
      themeBtn.addEventListener('click',function(){
        var d=document.body.classList.toggle('dark');
        themeBtn.textContent=d?'Light Mode':'Dark Mode';
        localStorage.setItem('api_docs_dark',d?'1':'0');
      });
      var tocBtn=document.getElementById('tocToggle'),toc=document.getElementById('tocNav');
      if(tocBtn&&toc){
        tocBtn.addEventListener('click',function(){
          var o=toc.classList.toggle('open');
          tocBtn.setAttribute('aria-expanded',o?'true':'false');
        });
        toc.querySelectorAll('a').forEach(function(a){
          a.addEventListener('click',function(){toc.classList.remove('open');tocBtn.setAttribute('aria-expanded','false');});
        });
      }
    })();
  </script>
</body>
</html>
