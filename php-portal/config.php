<?php
declare(strict_types=1);

// Load simple .env file if present (server-side only; never exposed to browser)
(function (): void {
    $envPath = __DIR__ . '/.env';
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        if ($k !== '' && getenv($k) === false) {
            putenv("{$k}={$v}");
        }
    }
})();

function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    $xfp = (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');
    if ($xfp !== '') {
        $first = strtolower(trim(explode(',', $xfp)[0]));
        if ($first === 'https') {
            return true;
        }
    }
    $cfv = (string) ($_SERVER['HTTP_CF_VISITOR'] ?? '');
    if ($cfv !== '' && str_contains(strtolower($cfv), '"scheme":"https"')) {
        return true;
    }
    return false;
}

function app_cookie_path(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = dirname($script);
    if ($dir === '/' || $dir === '\\' || $dir === '.' || $dir === '') {
        return '/';
    }
    return '/' . trim($dir, '/') . '/';
}

function send_no_cache_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Pragma: no-cache');
    header('Expires: 0');
}

// Fall back to protected data/sessions folder if host default session path is missing or unwritable
if (session_status() !== PHP_SESSION_ACTIVE && strtolower((string) ini_get('session.save_handler')) === 'files') {
    $rawSave = (string) session_save_path();
    $saveDir = str_contains($rawSave, ';') ? substr($rawSave, (int) strrpos($rawSave, ';') + 1) : $rawSave;
    if ($saveDir === '' || !@is_dir($saveDir) || !@is_writable($saveDir)) {
        $fallbackSessions = __DIR__ . '/data/sessions';
        if (!is_dir($fallbackSessions)) {
            @mkdir($fallbackSessions, 0700, true);
        }
        if (@is_dir($fallbackSessions) && @is_writable($fallbackSessions)) {
            session_save_path($fallbackSessions);
        }
    }
}

// Secure session cookie configuration
$isHttps = is_https_request();
session_name('TCA_PORTAL_SESS');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => app_cookie_path(),
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Security headers
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

function env_val(string $key, string $default = ''): string
{
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $driver = strtolower(env_val('DB_DRIVER', 'sqlite'));
    if ($driver === 'mysql') {
        $host = env_val('DB_HOST', '127.0.0.1');
        $port = env_val('DB_PORT', '3306');
        $name = env_val('DB_NAME', 'charagh_academy');
        $user = env_val('DB_USER', '');
        $pass = env_val('DB_PASS', '');
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } else {
        $dataDir = __DIR__ . '/data';
        if (!is_dir($dataDir)) {
            mkdir($dataDir, 0750, true);
        }
        $relPath = ltrim(env_val('SQLITE_PATH', 'data/academy.sqlite'), '/\\');
        $fullPath = __DIR__ . '/' . $relPath;
        $realBase = realpath(__DIR__);
        $targetDir = realpath(dirname($fullPath));
        if ($realBase === false || $targetDir === false || !str_starts_with($targetDir . DIRECTORY_SEPARATOR, $realBase . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Invalid SQLite database path.');
        }
        $pdo = new PDO('sqlite:' . $fullPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
    }

    return $pdo;
}

function e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function safe_url(?string $url): string
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $url) || str_starts_with($url, '/')) {
        return $url;
    }
    return '';
}

function site_base_url(): string
{
    $configured = rtrim(trim(env_val('SITE_URL', '')), '/');
    if ($configured !== '' && preg_match('#^https?://[a-zA-Z0-9.-]+(?::\d+)?(?:/.*)?$#', $configured)) {
        return $configured;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || !preg_match('/^[a-zA-Z0-9.:-]+$/', $host)) {
        return '';
    }
    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    $dir = ($dir === '/' || $dir === '.' || $dir === '') ? '' : rtrim($dir, '/');
    return $scheme . '://' . $host . $dir;
}

function seo_canonical(string $relativePath = ''): string
{
    $base = site_base_url();
    if ($base === '') {
        return '';
    }
    $rel = ltrim($relativePath, '/');
    return $rel === '' ? $base . '/' : $base . '/' . $rel;
}

function seo_meta_desc(string $text, int $max = 158): string
{
    $clean = trim((string) preg_replace('/\s+/', ' ', strip_tags($text)));
    if (strlen($clean) <= $max) {
        return $clean;
    }
    $cut = substr($clean, 0, $max - 1);
    $sp = strrpos($cut, ' ');
    if ($sp !== false && $sp > 80) {
        $cut = substr($cut, 0, $sp);
    }
    return rtrim($cut, " ,.;:-") . '…';
}

function wa_link(?string $phone, string $message = ''): string
{
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if ($digits === '' || strlen($digits) < 7) {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        $digits = '92' . substr($digits, 1);
    }
    $url = 'https://wa.me/' . $digits;
    if ($message !== '') {
        $url .= '?text=' . rawurlencode($message);
    }
    return $url;
}

function safe_photo_path(?string $rel): string
{
    $rel = str_replace('\\', '/', trim((string) $rel));
    if ($rel === '') {
        return '';
    }
    if (preg_match('#^uploads/students/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$#', $rel)) {
        return $rel;
    }
    return '';
}

function upload_student_photo(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Photo upload failed.');
    }
    if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new RuntimeException('Photo must be 2 MB or smaller.');
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Invalid uploaded photo.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG, PNG, or WebP images are allowed.');
    }
    $dir = __DIR__ . '/uploads/students';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Could not save uploaded photo.');
    }
    return 'uploads/students/' . $filename;
}

function login_attempt_key(string $username): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'local');
    return hash('sha256', $ip . '|' . strtolower(trim($username)));
}

function is_login_locked(string $username): bool
{
    $cutoff = date('Y-m-d H:i:s', time() - 600);
    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE attempt_key = ? AND attempted_at >= ?');
    $stmt->execute([login_attempt_key($username), $cutoff]);
    return (int) $stmt->fetchColumn() >= 5;
}

function record_failed_login(string $username): void
{
    db()->prepare('INSERT INTO login_attempts (attempt_key, attempted_at) VALUES (?, ?)')
        ->execute([login_attempt_key($username), date('Y-m-d H:i:s')]);
}

function clear_failed_logins(string $username): void
{
    db()->prepare('DELETE FROM login_attempts WHERE attempt_key = ?')
        ->execute([login_attempt_key($username)]);
}

function apply_rate_key(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'local');
    return hash('sha256', 'apply|' . $ip);
}

function is_apply_limited(): bool
{
    $cutoff = date('Y-m-d H:i:s', time() - 3600);
    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE attempt_key = ? AND attempted_at >= ?');
    $stmt->execute([apply_rate_key(), $cutoff]);
    return (int) $stmt->fetchColumn() >= 5;
}

function record_apply_attempt(): void
{
    db()->prepare('INSERT INTO login_attempts (attempt_key, attempted_at) VALUES (?, ?)')
        ->execute([apply_rate_key(), date('Y-m-d H:i:s')]);
}

function safe_gallery_path(?string $rel): string
{
    $rel = str_replace('\\', '/', trim((string) $rel));
    if ($rel === '') {
        return '';
    }
    if (preg_match('#^uploads/gallery/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$#', $rel)) {
        return $rel;
    }
    if (preg_match('#^https?://#i', $rel)) {
        return $rel;
    }
    return '';
}

function upload_gallery_photo(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed.');
    }
    if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
        throw new RuntimeException('Gallery image must be 3 MB or smaller.');
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Invalid uploaded image.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG, PNG, or WebP images are allowed.');
    }
    $dir = __DIR__ . '/uploads/gallery';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $dest = $dir . '/' . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('Could not save gallery image.');
    }
    return 'uploads/gallery/' . $filename;
}

function contact_rate_key(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'local');
    return hash('sha256', 'contact|' . $ip);
}

function is_contact_limited(): bool
{
    $cutoff = date('Y-m-d H:i:s', time() - 3600);
    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE attempt_key = ? AND attempted_at >= ?');
    $stmt->execute([contact_rate_key(), $cutoff]);
    return (int) $stmt->fetchColumn() >= 6;
}

function record_contact_attempt(): void
{
    db()->prepare('INSERT INTO login_attempts (attempt_key, attempted_at) VALUES (?, ?)')
        ->execute([contact_rate_key(), date('Y-m-d H:i:s')]);
}

function get_pending_badges(array $user): array
{
    $badges = ['inquiries' => 0, 'attendance' => 0, 'fees' => 0, 'assignments' => 0, 'tickets' => 0, 'library' => 0, 'cms' => 0];
    if (($user['role'] ?? '') === 'student') {
        return $badges;
    }
    $pdo = db();
    $today = today_iso();
    $bScope = branch_scope_sql($user);
    $bsScope = branch_scope_sql($user, 's');
    if (has_perm($user, 'inquiriesRead')) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM inquiries WHERE status NOT IN ('Converted', 'Lost') AND follow_up_date <= ?{$bScope['sql']}");
        $s->execute(array_merge([$today], $bScope['params']));
        $badges['inquiries'] = (int) $s->fetchColumn();
    }
    if (has_perm($user, 'attendanceRead')) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM leave_requests lr JOIN students s ON s.id = lr.student_id WHERE lr.status = 'Pending'{$bsScope['sql']}");
        $s->execute($bsScope['params']);
        $badges['attendance'] = (int) $s->fetchColumn();
    }
    if (has_perm($user, 'feesRead')) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM installments i JOIN students s ON s.id = i.student_id WHERE i.status = 'Pending' AND i.due_date < ?{$bsScope['sql']}");
        $s->execute(array_merge([$today], $bsScope['params']));
        $badges['fees'] = (int) $s->fetchColumn();
        $badges['reminders'] = (int) $badges['fees'];
    }
    if (has_perm($user, 'assignmentsRead')) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM submissions sub JOIN students s ON s.id = sub.student_id WHERE sub.status = 'Submitted'{$bsScope['sql']}");
        $s->execute($bsScope['params']);
        $badges['assignments'] = (int) $s->fetchColumn();
    }
    try {
        $ts = $pdo->prepare("SELECT COUNT(*) FROM tickets t JOIN students s ON s.id = t.student_id WHERE t.status IN ('Open', 'In Progress'){$bsScope['sql']}");
        $ts->execute($bsScope['params']);
        $badges['tickets'] = (int) $ts->fetchColumn();
        $ls = $pdo->prepare("SELECT COUNT(*) FROM library_issues li JOIN students s ON s.id = li.student_id WHERE li.status = 'Issued' AND li.due_date < ?{$bsScope['sql']}");
        $ls->execute(array_merge([$today], $bsScope['params']));
        $badges['library'] = (int) $ls->fetchColumn();
        $badges['cms'] = (int) $pdo->query("SELECT COUNT(*) FROM cms_messages WHERE status = 'New'")->fetchColumn();
        if (has_perm($user, 'attendanceRead')) {
            $gs = $pdo->prepare("SELECT COUNT(*) FROM gate_passes WHERE status = 'Open'{$bScope['sql']}");
            $gs->execute($bScope['params']);
            $badges['gate_passes'] = (int) $gs->fetchColumn();
        }
        if (has_perm($user, 'feesRead')) {
            $ss = $pdo->prepare("SELECT COUNT(*) FROM store_items WHERE stock_qty <= reorder_level{$bScope['sql']}");
            $ss->execute($bScope['params']);
            $badges['store'] = (int) $ss->fetchColumn();
        }
    } catch (Throwable) {
        // Ignore if tables not initialized yet
    }
    return $badges;
}

function fmt_rs(float|int|string $amount): string
{
    return 'Rs. ' . number_format((float) $amount, 0, '.', ',');
}

function today_iso(): string
{
    return date('Y-m-d');
}

function current_month(): string
{
    return date('Y-m');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = (string) ($_POST['csrf_token'] ?? '');
    $real = (string) ($_SESSION['csrf_token'] ?? '');
    if ($sent === '' || $real === '' || !hash_equals($real, $sent)) {
        flash('Session check failed. Please refresh and try again.', 'error');
        $u = current_user();
        if ($u) {
            redirect('index.php?tab=' . (($u['role'] ?? '') === 'student' ? 'student_portal' : 'dashboard'));
        }
        $loginRoute = ($_GET['login'] ?? '') === 'admin' ? 'admin' : 'cms';
        if (($_POST['action'] ?? '') === 'public_contact') {
            redirect('website.php#contact');
        }
        redirect('index.php?login=' . $loginRoute);
    }
}

function flash(string $message, string $type = 'info'): void
{
    $_SESSION['flash'][] = ['text' => $message, 'type' => $type];
}

function pop_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($items) ? $items : [];
}

function redirect(string $url): never
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Location: ' . $url);
    exit;
}

function csv_cell(mixed $val): string
{
    $s = (string) ($val ?? '');
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        $s = "'" . $s;
    }
    return $s;
}

function rbac_permission_catalog(): array
{
    return [
        'Admissions & Students' => [
            'inquiriesRead' => 'View Admissions / Inquiries',
            'inquiriesWrite' => 'Add, Edit & Convert Inquiries',
            'studentsRead' => 'View Students Directory & 360°',
            'studentsWrite' => 'Enroll, Edit & Promote Students',
            'studentsDelete' => 'Delete Student Records',
            'batchesRead' => 'View Batches & Capacity',
            'batchesWrite' => 'Create, Edit & Rollover Batches',
            'guardianLogRead' => 'View Guardian Call Logs',
            'guardianLogWrite' => 'Log Guardian Calls & Follow-Ups',
        ],
        'Attendance & Campus Ops' => [
            'attendanceRead' => 'View Attendance & Leaves',
            'attendanceWrite' => 'Mark Attendance & Approve Leaves',
            'gatePassesRead' => 'View Gate Passes',
            'gatePassesWrite' => 'Issue & Close Gate Passes',
            'transportRead' => 'View Transport Routes',
            'transportWrite' => 'Manage Routes & Allocations',
        ],
        'Timetable & Academics' => [
            'timetableRead' => 'View Class Timetable',
            'timetableWrite' => 'Create & Edit Timetable Slots',
            'assignmentsRead' => 'View Assignments & Materials',
            'assignmentsWrite' => 'Post & Grade Assignments',
            'syllabusRead' => 'View Syllabus Plan',
            'syllabusWrite' => 'Manage Syllabus Units',
        ],
        'Assessments, Exams & Alumni' => [
            'assessmentsRead' => 'View Quizzes, MCQs & Results',
            'assessmentsWrite' => 'Create Tests & Grade Speech',
            'examsRead' => 'View Exam Date Sheet',
            'examsWrite' => 'Schedule & Edit Exams',
            'certificatesRead' => 'View Issued Certificates',
            'certificatesWrite' => 'Issue & Revoke Certificates',
            'alumniRead' => 'View Alumni Directory',
            'alumniWrite' => 'Add & Update Alumni Records',
        ],
        'Fees, Store & Finances' => [
            'feesRead' => 'View Fees & Installments',
            'feesWrite' => 'Collect Fees & Void Receipts',
            'scholarshipsRead' => 'View Scholarships',
            'scholarshipsWrite' => 'Manage & Award Scholarships',
            'remindersRead' => 'View Fee Defaulters Queue',
            'remindersWrite' => 'Send Reminders & Log Promises',
            'storeRead' => 'View Campus Store Stock',
            'storeWrite' => 'Restock & Record Store Sales',
            'viewRevenue' => 'View Finances, Ledger & Revenue',
        ],
        'HR & Payroll' => [
            'hrRead' => 'View Staff Profiles & Payroll',
            'hrWrite' => 'Manage Staff, Att. & Pay Salaries',
        ],
        'Support, Library & Assets' => [
            'ticketsRead' => 'View Helpdesk Tickets',
            'ticketsWrite' => 'Reply & Update Ticket Status',
            'libraryRead' => 'View Library Catalog & Issues',
            'libraryWrite' => 'Add Books & Issue/Return',
            'assetsRead' => 'View Campus Assets & Labs',
            'assetsWrite' => 'Add, Edit & Assign Assets',
        ],
        'Website, Kiosk & Notices' => [
            'calendarRead' => 'View Academic Calendar',
            'calendarWrite' => 'Add & Edit Calendar Events',
            'noticesRead' => 'View Notice Board',
            'noticesWrite' => 'Publish, Pin & Delete Notices',
            'cmsRead' => 'View Website CMS & Inbox',
            'cmsWrite' => 'Edit Pages, Gallery & FAQs',
            'kioskRead' => 'View Kiosk Manager',
            'kioskWrite' => 'Manage Kiosk Slides & Ticker',
        ],
        'Reports & Multi-Branch' => [
            'reportsRead' => 'View & Export Reports (CSV)',
            'branchesView' => 'View Branch Summary Overview',
        ],
    ];
}

function all_permission_keys(): array
{
    $keys = [];
    foreach (rbac_permission_catalog() as $group) {
        foreach ($group as $k => $_label) {
            $keys[] = $k;
        }
    }
    return $keys;
}

function empty_permission_map(): array
{
    $map = [];
    foreach (all_permission_keys() as $k) {
        $map[$k] = false;
    }
    return $map;
}

function full_permission_map(): array
{
    $map = [];
    foreach (all_permission_keys() as $k) {
        $map[$k] = true;
    }
    return $map;
}

function make_perm_map(array $grantedKeys): array
{
    $map = empty_permission_map();
    foreach ($grantedKeys as $k) {
        if (array_key_exists($k, $map)) {
            $map[$k] = true;
        }
    }
    return $map;
}

function default_role_definitions(): array
{
    return [
        [
            'slug' => 'super_admin',
            'name' => 'Super Administrator',
            'description' => 'Full unrestricted Head Office access (including Role Management, Settings & Admin Lock Login).',
            'login_channel' => 'admin',
            'is_system' => 1,
            'permissions' => full_permission_map(),
        ],
        [
            'slug' => 'branch_manager',
            'name' => 'Branch Manager',
            'description' => 'Runs daily branch operations, admissions, fees, academics & staff attendance without deleting students or editing system settings.',
            'login_channel' => 'cms',
            'is_system' => 1,
            'permissions' => make_perm_map([
                'inquiriesRead', 'inquiriesWrite', 'studentsRead', 'studentsWrite',
                'batchesRead', 'batchesWrite', 'guardianLogRead', 'guardianLogWrite',
                'attendanceRead', 'attendanceWrite', 'gatePassesRead', 'gatePassesWrite',
                'transportRead', 'transportWrite', 'timetableRead', 'timetableWrite',
                'assignmentsRead', 'syllabusRead', 'assessmentsRead', 'examsRead', 'examsWrite',
                'certificatesRead', 'certificatesWrite', 'alumniRead', 'alumniWrite',
                'feesRead', 'feesWrite', 'scholarshipsRead', 'scholarshipsWrite',
                'remindersRead', 'remindersWrite', 'storeRead', 'storeWrite', 'viewRevenue',
                'hrRead', 'ticketsRead', 'ticketsWrite', 'libraryRead', 'assetsRead',
                'calendarRead', 'calendarWrite', 'noticesRead', 'noticesWrite',
                'kioskRead', 'reportsRead', 'branchesView',
            ]),
        ],
        [
            'slug' => 'accountant',
            'name' => 'Accountant / Cashier',
            'description' => 'Minimum-privilege finance role: fee collection, receipts, reminders, store, ledger, payroll view & financial exports.',
            'login_channel' => 'cms',
            'is_system' => 1,
            'permissions' => make_perm_map([
                'studentsRead', 'feesRead', 'feesWrite', 'scholarshipsRead', 'scholarshipsWrite',
                'remindersRead', 'remindersWrite', 'storeRead', 'storeWrite', 'viewRevenue',
                'hrRead', 'noticesRead', 'calendarRead', 'reportsRead',
            ]),
        ],
        [
            'slug' => 'teacher',
            'name' => 'Teacher / Faculty',
            'description' => 'Minimum-privilege teaching role: attendance, assignments, syllabus, quizzes & student progress. No fees, revenue, or deletes.',
            'login_channel' => 'cms',
            'is_system' => 1,
            'permissions' => make_perm_map([
                'studentsRead', 'batchesRead', 'guardianLogRead', 'attendanceRead', 'attendanceWrite',
                'timetableRead', 'assignmentsRead', 'assignmentsWrite', 'syllabusRead', 'syllabusWrite',
                'assessmentsRead', 'assessmentsWrite', 'examsRead', 'certificatesRead',
                'libraryRead', 'calendarRead', 'noticesRead', 'ticketsRead', 'reportsRead',
            ]),
        ],
        [
            'slug' => 'receptionist',
            'name' => 'Front Desk / Receptionist',
            'description' => 'Handles inquiries, gate passes, guardian logs, student lookup, helpdesk tickets & timetable view.',
            'login_channel' => 'cms',
            'is_system' => 1,
            'permissions' => make_perm_map([
                'inquiriesRead', 'inquiriesWrite', 'studentsRead', 'studentsWrite', 'batchesRead',
                'guardianLogRead', 'guardianLogWrite', 'gatePassesRead', 'gatePassesWrite',
                'transportRead', 'timetableRead', 'remindersRead', 'ticketsRead', 'ticketsWrite',
                'calendarRead', 'noticesRead',
            ]),
        ],
        [
            'slug' => 'librarian',
            'name' => 'Librarian / Lab In-Charge',
            'description' => 'Minimum-privilege resource role: library catalog, book issue/return, and lab/asset inventory.',
            'login_channel' => 'cms',
            'is_system' => 1,
            'permissions' => make_perm_map([
                'studentsRead', 'libraryRead', 'libraryWrite', 'assetsRead', 'assetsWrite',
                'calendarRead', 'noticesRead',
            ]),
        ],
        [
            'slug' => 'student',
            'name' => 'Student',
            'description' => 'Student self-service portal access only (quizzes, attendance, fees, assignments & certificates).',
            'login_channel' => 'cms',
            'is_system' => 1,
            'permissions' => empty_permission_map(),
        ],
    ];
}

function default_role_permissions(string $slug): array
{
    foreach (default_role_definitions() as $def) {
        if ($def['slug'] === $slug) {
            return $def['permissions'];
        }
    }
    return empty_permission_map();
}

function default_teacher_permissions(): array
{
    return default_role_permissions('teacher');
}

function all_roles(bool $excludeStudent = false): array
{
    static $cache = [];
    $ck = $excludeStudent ? 'nostd' : 'all';
    if (isset($cache[$ck])) {
        return $cache[$ck];
    }
    try {
        $sql = $excludeStudent
            ? "SELECT * FROM roles WHERE slug != 'student' ORDER BY is_system DESC, CASE slug WHEN 'super_admin' THEN 1 WHEN 'branch_manager' THEN 2 WHEN 'accountant' THEN 3 WHEN 'teacher' THEN 4 WHEN 'receptionist' THEN 5 WHEN 'librarian' THEN 6 ELSE 99 END, name ASC"
            : "SELECT * FROM roles ORDER BY is_system DESC, CASE slug WHEN 'super_admin' THEN 1 WHEN 'branch_manager' THEN 2 WHEN 'accountant' THEN 3 WHEN 'teacher' THEN 4 WHEN 'receptionist' THEN 5 WHEN 'librarian' THEN 6 WHEN 'student' THEN 98 ELSE 99 END, name ASC";
        $rows = db()->query($sql)->fetchAll();
        $cache[$ck] = $rows ?: [];
    } catch (Throwable) {
        $cache[$ck] = [];
    }
    if (empty($cache[$ck])) {
        $fallback = [];
        foreach (default_role_definitions() as $d) {
            if ($excludeStudent && $d['slug'] === 'student') continue;
            $fallback[] = [
                'id' => 0,
                'slug' => $d['slug'],
                'name' => $d['name'],
                'description' => $d['description'],
                'login_channel' => $d['login_channel'],
                'is_system' => $d['is_system'],
                'permissions_json' => json_encode($d['permissions']),
            ];
        }
        $cache[$ck] = $fallback;
    }
    return $cache[$ck];
}

function get_role(string $slug): ?array
{
    $slug = strtolower(trim($slug));
    foreach (all_roles(false) as $r) {
        if (($r['slug'] ?? '') === $slug) {
            return $r;
        }
    }
    return null;
}

function role_label(string $slug): string
{
    $r = get_role($slug);
    return $r ? (string) $r['name'] : ucfirst(str_replace('_', ' ', $slug));
}

function get_role_permissions(string $slug): array
{
    if ($slug === 'super_admin') {
        return full_permission_map();
    }
    $base = default_role_permissions($slug);
    $r = get_role($slug);
    if ($r && !empty($r['permissions_json'])) {
        $decoded = json_decode((string) $r['permissions_json'], true);
        if (is_array($decoded)) {
            foreach ($decoded as $k => $v) {
                if (array_key_exists($k, $base)) {
                    $base[$k] = (bool) $v;
                }
            }
        }
    }
    return $base;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? AND active = 1 LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $u = $stmt->fetch();
    if (!$u) {
        unset($_SESSION['user_id']);
        $cached = null;
        return null;
    }
    $u['permissions'] = !empty($u['permissions_json']) ? (json_decode((string) $u['permissions_json'], true) ?: []) : [];
    $cached = $u;
    return $u;
}

function has_perm(?array $user, string $perm): bool
{
    if (!$user) {
        return false;
    }
    $role = strtolower(trim((string) ($user['role'] ?? '')));
    if ($role === 'super_admin') {
        return true;
    }
    if ($role === 'student' || $role === '') {
        return false;
    }
    // User-level override takes precedence ONLY for keys explicitly stored on the user record
    $userPerms = $user['permissions'] ?? [];
    if (is_array($userPerms) && array_key_exists($perm, $userPerms)) {
        return (bool) $userPerms[$perm];
    }
    // Otherwise inherit live from the Role's checkbox matrix in `roles` table
    $rolePerms = get_role_permissions($role);
    return (bool) ($rolePerms[$perm] ?? false);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('Please sign in first (Admins: use the lock icon in the website footer).', 'warning');
        redirect('index.php?login=cms');
    }
    return $u;
}

function require_perm(string $perm): array
{
    $u = require_login();
    if (!has_perm($u, $perm)) {
        flash('You do not have permission for that action.', 'error');
        redirect('index.php?tab=' . (($u['role'] ?? '') === 'student' ? 'student_portal' : 'dashboard'));
    }
    return $u;
}

function log_activity(string $action, string $type = 'info', ?string $username = null): void
{
    $u = current_user();
    $actor = $username ?? ($u['username'] ?? 'System');
    $stmt = db()->prepare('INSERT INTO audit_logs (action, actor, log_time, log_type) VALUES (?, ?, ?, ?)');
    $stmt->execute([$action, $actor, date('Y-m-d H:i:s'), $type]);
}

function get_settings(): array
{
    $defaults = [
        'name' => 'The Charagh Academy',
        'tagline' => 'English Language & Computer Academy',
        'address' => 'Main Campus, Bannu',
        'email' => 'info@charaghacademy.edu.pk',
        'mobile' => '0300-0000000',
        'logo' => 'assets/logo.png',
    ];
    try {
        $rows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable) {
        // Table may not exist yet during install
    }
    return $defaults;
}

function student_net_fee(array $s): float
{
    return max(0.0, (float) $s['total_fee'] - (float) $s['discount']);
}

function student_arrears(array $s): float
{
    return max(0.0, student_net_fee($s) - (float) $s['paid']);
}

function grade_for_pct(float $pct): array
{
    if ($pct >= 90) return ['A+', 'Distinction', 'text-green'];
    if ($pct >= 80) return ['A', 'Excellent', 'text-green'];
    if ($pct >= 70) return ['B', 'Good', 'text-navy'];
    if ($pct >= 60) return ['C', 'Satisfactory', 'text-amber'];
    if ($pct >= 50) return ['D', 'Pass', 'text-amber'];
    return ['F', 'Fail', 'text-red'];
}

function time_overlap(string $s1, string $e1, string $s2, string $e2): bool
{
    return $s1 < $e2 && $s2 < $e1;
}

// --- MULTI-BRANCH CONTEXT & RBAC SCOPING ENGINE ---

function all_branches(bool $onlyActive = false): array
{
    static $cache = [];
    $key = $onlyActive ? 'active' : 'all';
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    try {
        $sql = $onlyActive
            ? "SELECT * FROM branches WHERE status = 'Active' ORDER BY is_head_office DESC, name ASC, id ASC"
            : 'SELECT * FROM branches ORDER BY is_head_office DESC, name ASC, id ASC';
        $cache[$key] = db()->query($sql)->fetchAll();
    } catch (Throwable) {
        $cache[$key] = [];
    }
    return $cache[$key];
}

function default_branch_id(): int
{
    $branches = all_branches(false);
    foreach ($branches as $b) {
        if ((int) ($b['is_head_office'] ?? 0) === 1) {
            return (int) $b['id'];
        }
    }
    return !empty($branches[0]['id']) ? (int) $branches[0]['id'] : 1;
}

function get_branch(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    foreach (all_branches(false) as $b) {
        if ((int) $b['id'] === $id) {
            return $b;
        }
    }
    return null;
}

function branch_name(int $id): string
{
    if ($id <= 0) {
        return 'All Branches (HQ)';
    }
    $b = get_branch($id);
    return $b ? (string) $b['name'] : 'Main Campus';
}

function active_branch_id(array $user): int
{
    if (($user['role'] ?? '') === 'super_admin') {
        $sess = (int) ($_SESSION['active_branch_id'] ?? 0);
        if ($sess > 0 && get_branch($sess) !== null) {
            return $sess;
        }
        return 0; // 0 = consolidated view across all branches
    }
    $assigned = (int) ($user['branch_id'] ?? 0);
    if ($assigned > 0 && get_branch($assigned) !== null) {
        return $assigned;
    }
    return default_branch_id();
}

function target_branch_for_insert(array $user): int
{
    $aid = active_branch_id($user);
    return $aid > 0 ? $aid : default_branch_id();
}

function branch_scope_sql(array $user, string $alias = ''): array
{
    $aid = active_branch_id($user);
    if ($aid <= 0) {
        return ['sql' => '', 'params' => []];
    }
    $col = $alias !== '' ? $alias . '.branch_id' : 'branch_id';
    return ['sql' => " AND {$col} = ?", 'params' => [$aid]];
}

function can_access_branch(array $user, int $recordBranchId): bool
{
    if (($user['role'] ?? '') === 'super_admin') {
        return true;
    }
    $aid = active_branch_id($user);
    if ($aid <= 0) {
        return false;
    }
    return $recordBranchId === $aid;
}

function ensure_record_branch(array $user, string $table, int $id, string $redirectUrl = 'index.php?tab=dashboard'): void
{
    if ($id <= 0 || ($user['role'] ?? '') === 'super_admin') {
        return;
    }
    $allowed = [
        'students', 'inquiries', 'fee_payments', 'transactions',
        'staff_profiles', 'payroll_records', 'batches', 'assets',
        'store_items', 'transport_routes', 'gate_passes', 'exam_schedules',
    ];
    if (!in_array($table, $allowed, true)) {
        flash('Invalid resource scope.', 'error');
        redirect($redirectUrl);
    }
    $stmt = db()->prepare("SELECT branch_id FROM {$table} WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        flash('Record not found in your branch.', 'error');
        redirect($redirectUrl);
    }
    $recBranch = (int) ($row['branch_id'] ?? 0);
    if (!can_access_branch($user, $recBranch)) {
        flash('Access denied: this record belongs to another branch.', 'error');
        redirect($redirectUrl);
    }
}

function ensure_student_branch(array $user, int $studentId, string $redirectUrl = 'index.php?tab=dashboard'): void
{
    ensure_record_branch($user, 'students', $studentId, $redirectUrl);
}

function branch_manager_for_branch(int $branchId): ?array
{
    if ($branchId <= 0) {
        return null;
    }
    try {
        $stmt = db()->prepare("SELECT id, username, name, active FROM users WHERE branch_id = ? AND role = 'branch_manager' ORDER BY id ASC LIMIT 1");
        $stmt->execute([$branchId]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable) {
        return null;
    }
}

function unique_portal_username(string $base): string
{
    $clean = strtolower((string) preg_replace('/[^a-z0-9._-]/i', '', trim($base)));
    $clean = trim($clean, '._-');
    if ($clean === '') {
        $clean = 'student';
    }
    $candidate = $clean;
    $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE LOWER(username) = ?');
    $n = 2;
    while ($n < 500) {
        $stmt->execute([strtolower($candidate)]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $candidate;
        }
        $candidate = $clean . '_' . $n;
        $n++;
    }
    return $clean . '_' . substr(bin2hex(random_bytes(2)), 0, 4);
}

function build_student_credentials(string $fullName, string $customUser = '', string $customPass = ''): array
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: [];
    $parts = array_values(array_filter($parts, static fn($p) => $p !== ''));
    $rawFirst = (string) ($parts[0] ?? 'student');
    $first = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $rawFirst));
    if ($first === '') {
        $first = 'student';
    }
    $rawLast = count($parts) > 1 ? (string) $parts[count($parts) - 1] : $rawFirst;
    $last = strtolower((string) preg_replace('/\s+/', '', trim($rawLast)));
    if ($last === '') {
        $last = $first;
    }

    $baseUser = trim($customUser) !== '' ? trim($customUser) : $first;
    $username = unique_portal_username($baseUser);
    $password = trim($customPass) !== '' ? trim($customPass) : $last;

    return ['username' => $username, 'password' => $password];
}


