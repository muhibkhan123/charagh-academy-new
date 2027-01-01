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

// Secure session cookie configuration
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

session_name('TCA_PORTAL_SESS');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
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
        redirect('index.php');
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

function default_teacher_permissions(): array
{
    return [
        'viewRevenue' => false,
        'studentsRead' => true,
        'studentsWrite' => true,
        'studentsDelete' => false,
        'inquiriesRead' => true,
        'inquiriesWrite' => false,
        'attendanceRead' => true,
        'attendanceWrite' => true,
        'timetableRead' => true,
        'timetableWrite' => false,
        'feesRead' => false,
        'feesWrite' => false,
        'hrRead' => false,
        'hrWrite' => false,
        'assessmentsRead' => true,
        'assessmentsWrite' => true,
        'assignmentsRead' => true,
        'assignmentsWrite' => true,
        'noticesRead' => true,
        'noticesWrite' => true,
        'reportsRead' => true,
    ];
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
    $u['permissions'] = $u['permissions_json'] ? (json_decode((string) $u['permissions_json'], true) ?: []) : [];
    $cached = $u;
    return $u;
}

function has_perm(?array $user, string $perm): bool
{
    if (!$user) {
        return false;
    }
    if (($user['role'] ?? '') === 'super_admin') {
        return true;
    }
    $perms = $user['permissions'] ?? [];
    if (array_key_exists($perm, $perms)) {
        return (bool) $perms[$perm];
    }
    $defaults = default_teacher_permissions();
    return (bool) ($defaults[$perm] ?? false);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('Please sign in first.', 'warning');
        redirect('index.php');
    }
    return $u;
}

function require_perm(string $perm): array
{
    $u = require_login();
    if (!has_perm($u, $perm)) {
        flash('You do not have permission for that action.', 'error');
        redirect('index.php');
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
