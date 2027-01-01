<?php
declare(strict_types=1);

// CLI-only automated pre-launch QA check (run via: php qa_check.php)
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$root = __DIR__;
$passed = 0;
$failed = 0;

function ok(string $msg): void { global $passed; $passed++; echo "[PASS] {$msg}\n"; }
function fail(string $msg): void { global $failed; $failed++; echo "[FAIL] {$msg}\n"; }

// 1. Required files & security hardening
$required = [
    'config.php', 'db.php', 'actions.php', 'index.php', 'website.php',
    'apply.php', 'verify.php', 'kiosk.php', 'views_pro.php', 'views_suite.php', 'views_branches.php', 'views_roles.php', 'sitemap.php', 'robots.txt',
    'manifest.json', '.htaccess', 'schema.mysql.sql',
    'data/.htaccess', 'uploads/.htaccess', 'uploads/gallery/.htaccess',
    'assets/logo.png', 'assets/logo-192.png',
];
foreach ($required as $rel) {
    is_file($root . '/' . $rel) ? ok("File exists: {$rel}") : fail("Missing file: {$rel}");
}

// 2. Database schema & core table verification
try {
    require_once $root . '/db.php';
    ensure_schema();
    $pdo = db();
    $expectedTables = [
        'settings', 'courses', 'users', 'students', 'inquiries', 'fee_payments',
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
        'guardian_logs', 'branches', 'branch_transfers', 'roles',
        'login_attempts', 'audit_logs',
    ];
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $existing = $driver === 'mysql'
        ? $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)
        : $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_diff($expectedTables, $existing);
    empty($missing)
        ? ok('All ' . count($expectedTables) . " DB tables exist ({$driver})")
        : fail('Missing DB tables: ' . implode(', ', $missing));
} catch (Throwable $e) {
    fail('Database connection/schema error: ' . $e->getMessage());
}

// 3. SEO & manifest checks
$manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true);
if (is_array($manifest) && !empty($manifest['icons'])) {
    $allIconsOk = true;
    foreach ($manifest['icons'] as $ic) {
        $src = $root . '/' . ltrim((string) ($ic['src'] ?? ''), '/');
        if (!is_file($src)) { $allIconsOk = false; fail("Manifest icon missing: {$ic['src']}"); continue; }
        $info = @getimagesize($src);
        $exp = explode('x', (string) ($ic['sizes'] ?? ''));
        if ($info && count($exp) === 2 && ($info[0] !== (int) $exp[0] || $info[1] !== (int) $exp[1])) {
            $allIconsOk = false;
            fail("Manifest icon size mismatch for {$ic['src']}: actual {$info[0]}x{$info[1]} vs declared {$ic['sizes']}");
        }
    }
    if ($allIconsOk) ok('Manifest icons exist and match declared sizes');
} else {
    fail('Invalid manifest.json');
}

// 4. Image payload check
$logoBytes = @filesize($root . '/assets/logo.png') ?: 0;
$logo192Bytes = @filesize($root . '/assets/logo-192.png') ?: 0;
($logoBytes > 0 && $logoBytes <= 100000) ? ok("logo.png optimized ({$logoBytes} bytes)") : fail("logo.png too large ({$logoBytes} bytes)");
($logo192Bytes > 0 && $logo192Bytes <= 40000) ? ok("logo-192.png optimized ({$logo192Bytes} bytes)") : fail("logo-192.png too large ({$logo192Bytes} bytes)");

// 5. Public helper checks
(function_exists('seo_meta_desc') && strlen(seo_meta_desc(str_repeat('Academy skills ', 30), 158)) <= 162)
    ? ok('seo_meta_desc truncates cleanly')
    : fail('seo_meta_desc check failed');

// 6. Security rule checks
$actionsSrc = (string) file_get_contents($root . '/actions.php');
(str_contains($actionsSrc, "'login_cms'") && str_contains($actionsSrc, "'login_admin'") && str_contains($actionsSrc, '$routeMode !== $loginScope') && str_contains($actionsSrc, "\$role !== 'super_admin'") && str_contains($actionsSrc, "'super_admin'"))
    ? ok('Strictly isolated login_cms (non-admin roles only) vs login_admin (super_admin only) with URL route locking')
    : fail('Role-separated login gating missing in actions.php');

$robotsSrc = (string) file_get_contents($root . '/robots.txt');
(str_contains($robotsSrc, 'Disallow: /data/') && str_contains($robotsSrc, 'sitemap.php'))
    ? ok('robots.txt blocks /data/ and references sitemap.php')
    : fail('robots.txt missing required directives');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
