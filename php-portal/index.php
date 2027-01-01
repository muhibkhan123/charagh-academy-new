<?php
declare(strict_types=1);

require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/views_main.php';
require_once __DIR__ . '/views_ops.php';
require_once __DIR__ . '/views_adv.php';
require_once __DIR__ . '/views_ent.php';
require_once __DIR__ . '/views_cms.php';
require_once __DIR__ . '/views_pro.php';
require_once __DIR__ . '/views_suite.php';
require_once __DIR__ . '/views_branches.php';
require_once __DIR__ . '/views_roles.php';

handle_ajax_get();
handle_export_get();
if (($_POST['action'] ?? '') !== 'public_contact') {
    handle_post_action();
}

$settings = get_settings();
$user = current_user();
$flashes = pop_flashes();
$needsSetup = !has_admin_account();
$loginMode = (string) ($_GET['login'] ?? '');
if (!in_array($loginMode, ['cms', 'admin'], true)) {
    $loginMode = '';
}

$requestedTab = isset($_GET['tab']) && trim((string) $_GET['tab']) !== '';

// Show public website only on root visit when not logged in and no login/tab requested
if (!$needsSetup && !$user && $loginMode === '') {
    if ($requestedTab) {
        send_no_cache_headers();
        flash('Your session expired or was not found. Please sign in again (Admins: use the lock icon in the website footer).', 'warning');
        redirect('index.php?login=cms');
    }
    require __DIR__ . '/website.php';
    exit;
}

send_no_cache_headers();
if (!$needsSetup && !$user && $loginMode === 'admin') {
    header('X-Robots-Tag: noindex, nofollow');
}

$badges = ($user && $user['role'] !== 'student') ? get_pending_badges($user) : [];

$defaultTab = ($user && $user['role'] === 'student') ? 'student_portal' : 'dashboard';
$tab = preg_replace('/[^a-z_]/', '', (string) ($_GET['tab'] ?? $defaultTab));
if ($user && $user['role'] === 'student' && !in_array($tab, ['student_portal', 'profile'], true)) {
    $tab = 'student_portal';
}

$navItems = [];
if ($user) {
    if ($user['role'] === 'student') {
        $navItems[] = ['student_portal', 'My Portal'];
        $navItems[] = ['profile', 'My Profile'];
    } else {
        $navItems[] = ['dashboard', 'Dashboard'];
        if ($user['role'] === 'super_admin' || has_perm($user, 'branchesView')) $navItems[] = ['branches', 'Branches'];
        if (has_perm($user, 'inquiriesRead')) $navItems[] = ['inquiries', 'Admissions'];
        if (has_perm($user, 'studentsRead')) $navItems[] = ['students', 'Students'];
        if (has_perm($user, 'batchesRead')) $navItems[] = ['batches', 'Batches'];
        if (has_perm($user, 'guardianLogRead')) $navItems[] = ['guardian_log', 'Guardian Log'];
        if (has_perm($user, 'attendanceRead')) $navItems[] = ['attendance', 'Attendance'];
        if (has_perm($user, 'gatePassesRead')) $navItems[] = ['gate_passes', 'Gate Passes'];
        if (has_perm($user, 'timetableRead')) $navItems[] = ['timetable', 'Timetable'];
        if (has_perm($user, 'feesRead')) $navItems[] = ['fees', 'Fee Management'];
        if (has_perm($user, 'scholarshipsRead')) $navItems[] = ['scholarships', 'Scholarships'];
        if (has_perm($user, 'remindersRead')) $navItems[] = ['reminders', 'Fee Reminders'];
        if (has_perm($user, 'storeRead')) $navItems[] = ['store', 'Campus Store'];
        if (has_perm($user, 'viewRevenue')) $navItems[] = ['finances', 'Finances'];
        if (has_perm($user, 'hrRead')) $navItems[] = ['hr_payroll', 'HR & Payroll'];
        if (has_perm($user, 'assignmentsRead')) $navItems[] = ['assignments', 'Assignments'];
        if (has_perm($user, 'syllabusRead')) $navItems[] = ['syllabus', 'Syllabus Plan'];
        if (has_perm($user, 'assessmentsRead')) $navItems[] = ['assessments', 'Assessments'];
        if (has_perm($user, 'examsRead')) $navItems[] = ['exams', 'Exam Date Sheet'];
        if (has_perm($user, 'certificatesRead')) $navItems[] = ['certificates', 'Certificates'];
        if (has_perm($user, 'alumniRead')) $navItems[] = ['alumni', 'Alumni'];
        if (has_perm($user, 'transportRead')) $navItems[] = ['transport', 'Transport'];
        if (has_perm($user, 'ticketsRead')) $navItems[] = ['tickets', 'Helpdesk'];
        if (has_perm($user, 'libraryRead')) $navItems[] = ['library', 'Library'];
        if (has_perm($user, 'assetsRead')) $navItems[] = ['assets', 'Assets / Labs'];
        if (has_perm($user, 'calendarRead')) $navItems[] = ['calendar', 'Calendar'];
        if (has_perm($user, 'noticesRead')) $navItems[] = ['notices', 'Notice Board'];
        if (has_perm($user, 'cmsRead')) $navItems[] = ['cms', 'Website CMS'];
        if (has_perm($user, 'kioskRead')) $navItems[] = ['kiosk_mgr', 'Kiosk Manager'];
        if (has_perm($user, 'reportsRead')) $navItems[] = ['reports', 'Reports'];
        if ($user['role'] === 'super_admin') {
            $navItems[] = ['roles', 'Roles & RBAC'];
            $navItems[] = ['settings', 'Settings'];
            $navItems[] = ['logs', 'Activity Logs'];
        }
        $navItems[] = ['profile', 'My Profile'];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#082740">
  <?php if (!$user && in_array($loginMode, ['cms', 'admin'], true)): ?>
    <meta name="robots" content="noindex, nofollow">
  <?php endif; ?>
  <link rel="manifest" href="manifest.json">
  <link rel="icon" type="image/png" href="<?= e(is_file(__DIR__ . '/assets/logo-192.png') && $settings['logo'] === 'assets/logo.png' ? 'assets/logo-192.png' : $settings['logo']) ?>">
  <title><?= e($settings['name']) ?> — <?= !$user ? ($loginMode === 'admin' ? 'Admin Sign In' : 'CMS Login') : 'Portal' ?></title>
  <style>
    :root{
      --navy-950:#082740;--navy-900:#0b3b60;--navy-800:#114d7b;
      --gold-500:#c8961e;--gold-400:#dfb13f;--gold-50:#fdf8eb;
      --bg:#f8fafc;--card:#ffffff;--border:#e2e8f0;--text:#0f172a;--muted:#64748b;
    }
    *{box-sizing:border-box}
    :focus-visible{outline:3px solid var(--gold-500);outline-offset:2px;border-radius:6px}
    @media(prefers-reduced-motion:reduce){*,*::before,*::after{transition-duration:0.01ms !important;animation-duration:0.01ms !important}}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);font-size:14px;line-height:1.45}
    a{color:var(--navy-900);text-decoration:none}
    .shell{display:flex;min-height:100vh}
    .sidebar{width:248px;background:var(--navy-950);color:#e2e8f0;display:flex;flex-direction:column;flex-shrink:0;position:sticky;top:0;height:100vh;overflow-y:auto}
    .brand{display:flex;align-items:center;gap:11px;padding:18px 16px;border-bottom:1px solid rgba(255,255,255,.08)}
    .brand img{width:40px;height:40px;background:#fff;border-radius:8px;padding:2px;object-fit:contain}
    .brand-title{font-weight:800;font-size:14px;color:#fff}
    .brand-sub{font-size:11px;color:var(--gold-400)}
    .nav{padding:12px 10px;display:flex;flex-direction:column;gap:3px;flex:1}
    .nav a{color:#cbd5e1;padding:9px 12px;border-radius:8px;font-weight:600;font-size:13px;transition:.15s;display:flex;justify-content:space-between;align-items:center;gap:6px}
    .nav a:hover{background:rgba(255,255,255,.07);color:#fff}
    .nav a.active{background:var(--navy-800);color:#fff;box-shadow:inset 3px 0 0 var(--gold-400)}
    .nav-badge{background:var(--gold-500);color:#fff;font-size:10.5px;font-weight:800;padding:1px 6px;border-radius:999px;line-height:1.4}
    .avatar-xs{width:24px;height:24px;border-radius:6px;object-fit:cover;border:1px solid var(--border)}
    .avatar-sm{width:34px;height:34px;border-radius:8px;object-fit:cover;border:1px solid var(--border);flex-shrink:0}
    .avatar-lg{width:56px;height:56px;border-radius:12px;object-fit:cover;border:2px solid var(--gold-400);flex-shrink:0}
    body.dark{--bg:#0b1220;--card:#111b2e;--border:#223047;--text:#e2e8f0;--muted:#94a3b8;--gold-50:#2c2512}
    body.dark .page-head h1,body.dark .card h2,body.dark .kpi-value,body.dark .collapsible summary,body.dark .link-sm,body.dark a{color:#e2e8f0}
    body.dark .tbl th{background:#162238;color:#94a3b8}
    body.dark .tbl td,body.dark .tbl th{border-bottom-color:#1e293b}
    body.dark .tbl tr.sub-row td,body.dark .list-item,body.dark .perm-grid,body.dark .quiz-q{background:#0f172a;border-color:#223047}
    body.dark input[type=text],body.dark input[type=email],body.dark input[type=password],body.dark input[type=number],body.dark input[type=date],body.dark input[type=time],body.dark input[type=month],body.dark input[type=url],body.dark input[type=file],body.dark select,body.dark textarea{background:#0b1220;color:#e2e8f0;border-color:#334155}
    body.dark .btn-outline{background:#162238;color:#e2e8f0;border-color:#334155}
    body.dark .btn-outline:hover{background:#1e2f4a}
    body.dark .prog-track{background:#1e293b}
    body.dark .alert-strip{background:#2a2210;border-color:#806019;color:#fde68a}
    body.dark .alert-chip{background:#111b2e;color:#fbbf24}
    body.dark .confirm-box{background:#111b2e;color:#e2e8f0;border:1px solid #223047}
    body.dark .cmd-item{border-color:#223047;color:#e2e8f0}
    body.dark .cmd-item:hover{background:#162238}
    body.dark .tag-slate{background:#1e293b;color:#cbd5e1}
    body.dark .tag-navy{background:#172554;color:#93c5fd}
    body.dark .tag-green{background:#052e16;color:#6ee7b7}
    body.dark .tag-red{background:#450a0a;color:#fca5a5}
    .theme-btn{background:rgba(255,255,255,.08);color:#e2e8f0;border:1px solid rgba(255,255,255,.16);border-radius:6px;padding:4px 9px;font-size:11.5px;font-weight:700;cursor:pointer;width:100%;margin-bottom:7px}
    .cmd-trigger{margin:10px 10px 0;background:rgba(255,255,255,.08);color:#e2e8f0;border:1px solid rgba(255,255,255,.14);border-radius:8px;padding:7px 10px;display:flex;justify-content:space-between;align-items:center;font-size:12px;cursor:pointer}
    .cmd-trigger kbd{background:rgba(0,0,0,.28);padding:1px 6px;border-radius:4px;font-size:10px}
    .branch-box{padding:10px 12px 0}
    .branch-box label{display:block;font-size:10px;text-transform:uppercase;letter-spacing:.06em;color:var(--gold-400);font-weight:700;margin-bottom:4px}
    .branch-box select{width:100%;background:rgba(255,255,255,.09);color:#fff;border:1px solid rgba(255,255,255,.18);border-radius:7px;padding:6px 8px;font-size:12px;font-weight:600;cursor:pointer}
    .branch-box select option{color:#0f172a;background:#fff}
    .branch-pill{background:rgba(200,150,30,.16);border:1px solid rgba(223,177,63,.35);color:#fde68a;border-radius:7px;padding:6px 9px;font-size:11.5px;font-weight:700;display:flex;align-items:center;gap:6px}
    .side-foot{padding:14px 16px;border-top:1px solid rgba(255,255,255,.08);font-size:12px}
    .main{flex:1;min-width:0;padding:22px 26px 40px;max-width:1320px;margin:0 auto;width:100%}
    .mobile-bar{display:none;background:var(--navy-950);color:#fff;padding:10px 14px;align-items:center;justify-content:space-between;gap:8px}
    .page-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:18px;flex-wrap:wrap}
    .page-head h1{margin:0;font-size:22px;color:var(--navy-950)}
    .head-actions{display:flex;gap:8px;flex-wrap:wrap}
    .card{background:var(--card);border:1px solid var(--border);border-radius:12px;padding:18px;margin-bottom:18px}
    .card h2{margin:0 0 10px;font-size:16px;color:var(--navy-950)}
    .card h3{margin:0 0 8px;font-size:14px}
    .card-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}
    .card-head h2{margin:0}
    .kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:18px}
    .kpi-card{margin-bottom:0}
    .kpi-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted)}
    .kpi-value{font-size:24px;font-weight:800;margin:6px 0 2px;font-variant-numeric:tabular-nums;color:var(--navy-950)}
    .kpi-sub{font-size:12px;color:var(--muted)}
    .grid-2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:4px}
    .bar-chart{display:flex;align-items:flex-end;justify-content:space-between;gap:10px;height:140px;padding-top:12px;border-bottom:1px solid var(--border)}
    .bar-col{flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;height:100%}
    .bar-pair{flex:1;display:flex;align-items:flex-end;gap:4px;width:100%;justify-content:center}
    .bar-fill{width:14px;border-radius:4px 4px 0 0;min-height:2px}
    .bar-inc{background:#059669}.bar-exp{background:#dc2626}
    .prog-track{height:8px;background:#f1f5f9;border-radius:999px;overflow:hidden}
    .prog-fill{height:100%;background:linear-gradient(90deg,var(--navy-900),var(--gold-500));border-radius:999px}
    .perm-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:8px;background:#f8fafc;border:1px solid var(--border);padding:12px;border-radius:8px}
    .alert-strip{background:var(--gold-50);border:1px solid #eed283;border-radius:10px;padding:10px 14px;margin-bottom:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-size:13px}
    .alert-chip{background:#fff;border:1px solid #e5b84b;color:#92680b;padding:3px 10px;border-radius:999px;font-weight:700;font-size:12px}
    .alert-red{border-color:#fca5a5;color:#b91c1c}
    .subtabs{display:flex;gap:6px;margin-bottom:14px;flex-wrap:wrap;border-bottom:1px solid var(--border);padding-bottom:8px}
    .subtabs a{padding:7px 14px;border-radius:8px;font-size:13px;font-weight:600;color:var(--muted)}
    .subtabs a.active{background:var(--navy-900);color:#fff}
    .table-wrap{overflow-x:auto}
    .tbl{width:100%;border-collapse:collapse;font-size:13px}
    .tbl th,.tbl td{padding:9px 10px;border-bottom:1px solid #f1f5f9;text-align:left;vertical-align:top}
    .tbl th{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);background:#f8fafc;white-space:nowrap}
    .tbl tr.sub-row td{background:#f8fafc;padding:6px 10px}
    .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
    .center{text-align:center}
    .mono{font-family:ui-monospace,SFMono-Regular,Consolas,monospace}
    .muted{color:var(--muted)}
    .sm{font-size:12px}.xs{font-size:11px}
    .text-green{color:#047857}.text-red{color:#b91c1c}.text-amber{color:#b45309}.text-navy{color:var(--navy-900)}
    .tag{display:inline-block;padding:2px 8px;border-radius:6px;font-size:11px;font-weight:700;white-space:nowrap}
    .tag-green{background:#ecfdf5;color:#047857}.tag-red{background:#fef2f2;color:#b91c1c}.tag-gold{background:var(--gold-50);color:#92680b}.tag-navy{background:#eff6ff;color:var(--navy-900)}.tag-slate{background:#f1f5f9;color:#475569}
    .btn{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;font-weight:700;font-size:12.5px;border:1px solid transparent;cursor:pointer;white-space:nowrap}
    .btn-primary{background:var(--navy-900);color:#fff}.btn-primary:hover{background:var(--navy-800)}
    .btn-gold{background:var(--gold-500);color:#fff}.btn-gold:hover{background:#b08318}
    .btn-outline{background:#fff;border-color:#cbd5e1;color:#0f172a}.btn-outline:hover{background:#f8fafc}
    .btn-danger{background:#fef2f2;border-color:#fecaca;color:#b91c1c}
    .btn-xs{padding:4px 8px;font-size:11.5px;border-radius:6px}
    .inline{display:inline}
    .actions-cell{display:flex;gap:5px;justify-content:flex-end;flex-wrap:wrap}
    .form-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
    .form-grid label,.label-text{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:600;color:#334155}
    .span-2{grid-column:span 2}.span-full{grid-column:1/-1}
    input[type=text],input[type=email],input[type=password],input[type=number],input[type=date],input[type=time],input[type=month],input[type=url],input[type=file],select,textarea{
      width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;font-family:inherit;background:#fff;color:var(--text)
    }
    .filter-bar{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap}
    .filter-bar input,.filter-bar select{width:auto;min-width:170px}
    .row-between{display:flex;justify-content:space-between;align-items:center;gap:10px}
    .row-end{display:flex;justify-content:flex-end;gap:8px}
    .stack{display:flex;flex-direction:column;gap:12px}.stack-sm{display:flex;flex-direction:column;gap:8px}
    .list-item{border:1px solid #f1f5f9;background:#fcfdff;padding:10px 12px;border-radius:8px}
    .meta-line{font-size:11px;color:var(--muted);margin-top:4px}
    .link-sm{font-size:12px;font-weight:700;color:var(--navy-900)}
    .link-card{display:flex;flex-direction:column;gap:4px;margin-bottom:0;border:1px solid var(--border);transition:.15s}
    .link-card:hover{border-color:var(--gold-400)}
    .collapsible summary{font-weight:800;color:var(--navy-900);cursor:pointer;list-style:none}
    .radio-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
    .radio-opt{display:inline-flex !important;flex-direction:row !important;align-items:center;gap:5px;font-weight:500 !important;cursor:pointer}
    .radio-opt input{width:auto}
    .inline-adjust{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
    .inline-adjust input{padding:4px 6px}
    .flash{padding:11px 14px;border-radius:10px;margin-bottom:14px;font-weight:600;font-size:13px;border:1px solid}
    .flash-success{background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
    .flash-error{background:#fef2f2;border-color:#fecaca;color:#991b1b}
    .flash-warning{background:#fffbeb;border-color:#fde68a;color:#92400e}
    .flash-info{background:#eff6ff;border-color:#bfdbfe;color:#1e40af}
    .auth-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:linear-gradient(145deg,#082740 0%,#0b3b60 65%,#114d7b 100%)}
    .auth-card{width:100%;max-width:440px;background:#fff;border-radius:16px;padding:30px;box-shadow:0 24px 60px rgba(0,0,0,.28)}
    .auth-brand{text-align:center;margin-bottom:20px}
    .auth-brand img{width:64px;height:64px;object-fit:contain;margin-bottom:8px}
    .auth-brand h1{margin:0;font-size:20px;color:var(--navy-950)}
    .quiz-q{padding:10px;border:1px solid var(--border);border-radius:8px;background:#fff}
    .quiz-timer{background:var(--gold-50);border:1px solid #eed283;color:#92680b;padding:5px 10px;border-radius:6px;display:inline-block}
    .confirm-backdrop{position:fixed;inset:0;background:rgba(8,39,64,.55);display:none;align-items:center;justify-content:center;z-index:99;padding:16px}
    .confirm-box{background:#fff;border-radius:12px;max-width:420px;width:100%;padding:22px;box-shadow:0 20px 50px rgba(0,0,0,.28)}
    .cmd-results{max-height:280px;overflow-y:auto;margin-top:10px;display:flex;flex-direction:column;gap:4px}
    .cmd-item{display:flex;justify-content:space-between;align-items:center;padding:8px 10px;border-radius:8px;border:1px solid #f1f5f9;color:var(--text)}
    .cmd-item:hover{background:#f8fafc;border-color:var(--gold-400)}
    @media(max-width:900px){
      .shell{flex-direction:column}
      .mobile-bar{display:flex}
      .sidebar{display:none;width:100%;height:auto;position:static}
      .sidebar.open{display:flex}
      .grid-2,.form-grid{grid-template-columns:1fr}
      .span-2{grid-column:1}
      .main{padding:16px}
    }
  </style>
</head>
<body>
<?php if ($needsSetup): ?>
  <div class="auth-wrap">
    <div class="auth-card">
      <div class="auth-brand">
        <img src="<?= e($settings['logo']) ?>" alt="Academy Logo">
        <h1><?= e($settings['name']) ?></h1>
        <p class="muted sm">First-Time PHP Portal Setup</p>
      </div>
      <?php foreach ($flashes as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['text']) ?></div>
      <?php endforeach; ?>
      <form method="post" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="setup_admin">
        <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700">
          Administrator Name
          <input type="text" name="name" required value="Academy Administrator">
        </label>
        <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700">
          Admin Username
          <input type="text" name="username" required value="admin">
        </label>
        <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700">
          Admin Password (min 6 characters)
          <input type="password" name="password" minlength="6" required>
        </label>
        <label class="radio-opt">
          <input type="checkbox" name="load_demo" value="1" checked>
          <span class="sm">Load sample courses, students, timetable &amp; quiz</span>
        </label>
        <button type="submit" class="btn btn-primary" style="justify-content:center;padding:11px">Create Admin Account &amp; Start</button>
      </form>
    </div>
  </div>
<?php elseif (!$user): ?>
  <?php
  $isAdminLogin = ($loginMode === 'admin');
  $loginLogo = (is_file(__DIR__ . '/assets/logo-192.png') && $settings['logo'] === 'assets/logo.png') ? 'assets/logo-192.png' : $settings['logo'];
  ?>
  <div class="auth-wrap">
    <div class="auth-card">
      <div class="auth-brand">
        <img src="<?= e($loginLogo) ?>" alt="<?= e($settings['name']) ?> logo" width="64" height="64" fetchpriority="high" decoding="async">
        <h1><?= e($settings['name']) ?></h1>
        <p class="muted sm"><?= $isAdminLogin ? 'Administrator Access Only' : 'Student &amp; Teacher CMS Login' ?></p>
      </div>
      <?php foreach ($flashes as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>" role="alert"><?= e($f['text']) ?></div>
      <?php endforeach; ?>
      <form method="post" action="index.php?login=<?= $isAdminLogin ? 'admin' : 'cms' ?>" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $isAdminLogin ? 'login_admin' : 'login_cms' ?>">
        <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700">
          <?= $isAdminLogin ? 'Admin Username' : 'Student / Teacher Username' ?>
          <input type="text" name="username" required autofocus autocomplete="username" placeholder="<?= $isAdminLogin ? 'Enter admin username' : 'e.g. std_1 or teacher username' ?>">
        </label>
        <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700">
          Password
          <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button type="submit" class="btn <?= $isAdminLogin ? 'btn-primary' : '' ?>" style="justify-content:center;padding:11px<?= $isAdminLogin ? '' : ';background:#0f766e;color:#fff' ?>"><?= $isAdminLogin ? 'Secure Admin Sign In' : 'Sign In to CMS Portal' ?></button>
      </form>
      <p class="muted xs center" style="margin-top:14px">
        <a href="website.php" class="link-sm">← Back to Website</a>
        <?php if ($isAdminLogin): ?>
          &nbsp;·&nbsp; <a href="kiosk.php" class="link-sm">Campus Kiosk</a>
        <?php else: ?>
          &nbsp;·&nbsp; <a href="apply.php" class="link-sm">Apply Online</a>
          &nbsp;·&nbsp; <a href="verify.php" class="link-sm">Verify Certificate</a>
        <?php endif; ?>
      </p>
      <p class="muted xs center" style="margin-top:6px"><?= $isAdminLogin ? 'Protected Admin Gateway · Brute-Force Lockout Enabled' : 'For Students &amp; Teachers Only · Encrypted Sign In' ?></p>
    </div>
  </div>
<?php else: ?>
  <div class="mobile-bar">
    <strong><?= e($settings['name']) ?></strong>
    <div>
      <?php if ($user['role'] !== 'student'): ?>
        <button type="button" class="btn btn-xs btn-outline" onclick="window.openCmd && window.openCmd()">Search</button>
      <?php endif; ?>
      <button type="button" class="btn btn-xs btn-outline" id="themeToggleMob" onclick="window.toggleTheme && window.toggleTheme()">Theme</button>
      <button type="button" class="btn btn-xs btn-gold" onclick="document.getElementById('sidebar').classList.toggle('open')">Menu</button>
    </div>
  </div>
  <div class="shell">
    <aside class="sidebar" id="sidebar">
      <div class="brand">
        <img src="<?= e($settings['logo']) ?>" alt="Logo">
        <div>
          <div class="brand-title"><?= e($settings['name']) ?></div>
          <div class="brand-sub"><?= e(ucfirst(str_replace('_', ' ', (string) $user['role']))) ?></div>
        </div>
      </div>
      <?php
      $sbBranches = all_branches(false);
      $sbActiveBranch = active_branch_id($user);
      if ($sbBranches):
      ?>
        <div class="branch-box">
          <label for="branchSwitcher">Active Campus</label>
          <?php if ($user['role'] === 'super_admin'): ?>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="switch_branch">
              <input type="hidden" name="return_tab" value="<?= e($tab) ?>">
              <select id="branchSwitcher" name="branch_id" onchange="this.form.submit()">
                <option value="0" <?= $sbActiveBranch === 0 ? 'selected' : '' ?>>All Branches (HQ)</option>
                <?php foreach ($sbBranches as $sb): ?>
                  <option value="<?= e($sb['id']) ?>" <?= $sbActiveBranch === (int) $sb['id'] ? 'selected' : '' ?>>
                    <?= e($sb['name']) ?><?= (int) ($sb['is_head_office'] ?? 0) === 1 ? ' ★' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </form>
          <?php else: ?>
            <div class="branch-pill"><?= e(branch_name($sbActiveBranch)) ?></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if ($user['role'] !== 'student'): ?>
        <button type="button" class="cmd-trigger" onclick="window.openCmd && window.openCmd()">
          <span>Quick Search...</span><kbd>Ctrl+K</kbd>
        </button>
      <?php endif; ?>
      <nav class="nav">
        <?php foreach ($navItems as [$key, $label]):
          $bCount = (int) ($badges[$key] ?? 0);
        ?>
          <a href="index.php?tab=<?= e($key) ?>" class="<?= $tab === $key ? 'active' : '' ?>">
            <span><?= e($label) ?></span>
            <?php if ($bCount > 0): ?><span class="nav-badge"><?= e($bCount) ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="side-foot">
        <div style="font-weight:700;color:#fff"><?= e($user['name']) ?></div>
        <div class="xs" style="color:#94a3b8;margin-bottom:8px">@<?= e($user['username']) ?></div>
        <button type="button" class="theme-btn" id="themeToggleBtn" onclick="window.toggleTheme && window.toggleTheme()">Dark Mode</button>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="logout">
          <button type="submit" class="btn btn-xs btn-gold" style="width:100%;justify-content:center">Sign Out</button>
        </form>
      </div>
    </aside>

    <main class="main">
      <?php foreach ($flashes as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['text']) ?></div>
      <?php endforeach; ?>

      <?php
      switch ($tab) {
          case 'student_portal': render_student_portal($user); break;
          case 'inquiries':
              if (has_perm($user, 'inquiriesRead')) render_inquiries($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'students':
              if (has_perm($user, 'studentsRead')) render_students($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'attendance':
              if (has_perm($user, 'attendanceRead')) render_attendance($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'timetable':
              if (has_perm($user, 'timetableRead')) render_timetable($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'fees':
              if (has_perm($user, 'feesRead')) render_fees($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'finances':
              if (has_perm($user, 'viewRevenue')) render_finances($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'hr_payroll':
              if (has_perm($user, 'hrRead')) render_hr_payroll($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'assignments':
              if (has_perm($user, 'assignmentsRead')) render_assignments($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'assessments':
              if (has_perm($user, 'assessmentsRead')) render_assessments($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'certificates':
              if (has_perm($user, 'certificatesRead')) render_certificates($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'batches':
              if (has_perm($user, 'batchesRead')) render_batches($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'scholarships':
              if (has_perm($user, 'scholarshipsRead')) render_scholarships($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'reminders':
              if (has_perm($user, 'remindersRead')) render_reminders($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'exams':
              if (has_perm($user, 'examsRead')) render_exams($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'alumni':
              if (has_perm($user, 'alumniRead')) render_alumni($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'gate_passes':
              if (has_perm($user, 'gatePassesRead')) render_gate_passes($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'transport':
              if (has_perm($user, 'transportRead')) render_transport($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'syllabus':
              if (has_perm($user, 'syllabusRead')) render_syllabus($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'store':
              if (has_perm($user, 'storeRead')) render_store($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'guardian_log':
              if (has_perm($user, 'guardianLogRead')) render_guardian_log($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'tickets':
              if (has_perm($user, 'ticketsRead')) render_tickets($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'library':
              if (has_perm($user, 'libraryRead')) render_library($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'assets':
              if (has_perm($user, 'assetsRead')) render_assets($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'student_view':
              if (has_perm($user, 'studentsRead')) render_student_view($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'calendar':
              if (has_perm($user, 'calendarRead')) render_calendar($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'notices':
              if (has_perm($user, 'noticesRead')) render_notices($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'cms':
              if (has_perm($user, 'cmsRead')) render_cms($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'kiosk_mgr':
              if (has_perm($user, 'kioskRead')) render_kiosk_mgr($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'reports':
              if (has_perm($user, 'reportsRead')) render_reports($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'branches': render_branches($user); break;
          case 'roles': render_roles($user); break;
          case 'settings': render_settings($user); break;
          case 'logs': render_logs($user); break;
          case 'profile': render_profile($user); break;
          default: render_dashboard($user); break;
      }
      ?>
    </main>
  </div>

  <div class="confirm-backdrop" id="confirmModal">
    <div class="confirm-box">
      <h3 style="margin:0 0 8px">Please Confirm</h3>
      <p id="confirmMsg" class="muted" style="margin:0 0 18px"></p>
      <div class="row-end">
        <button type="button" class="btn btn-outline" id="confirmCancel">Cancel</button>
        <button type="button" class="btn btn-danger" id="confirmOk">Confirm</button>
      </div>
    </div>
  </div>

  <?php if ($user['role'] !== 'student'): ?>
    <div class="confirm-backdrop" id="cmdModal">
      <div class="confirm-box" style="max-width:520px">
        <input type="text" id="cmdInput" placeholder="Search students, inquiries, receipts, or jump to a module..." autocomplete="off">
        <div class="cmd-results" id="cmdResults">
          <?php foreach ($navItems as [$key, $label]): ?>
            <a href="index.php?tab=<?= e($key) ?>" class="cmd-item"><span><?= e($label) ?></span><span class="tag tag-slate">Module</span></a>
          <?php endforeach; ?>
        </div>
        <div class="row-end" style="margin-top:10px">
          <button type="button" class="btn btn-xs btn-outline" id="cmdClose">Close (Esc)</button>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <script>
    (function(){
      var themeBtn=document.getElementById('themeToggleBtn');
      function applyTheme(dark){
        document.body.classList.toggle('dark',dark);
        if(themeBtn)themeBtn.textContent=dark?'Light Mode':'Dark Mode';
      }
      var savedDark=false;
      try{savedDark=localStorage.getItem('tca_theme')==='dark';}catch(e){}
      applyTheme(savedDark);
      window.toggleTheme=function(){
        var next=!document.body.classList.contains('dark');
        applyTheme(next);
        try{localStorage.setItem('tca_theme',next?'dark':'light');}catch(e){}
      };

      var modal=document.getElementById('confirmModal');
      var msg=document.getElementById('confirmMsg');
      var pending=null;
      document.addEventListener('submit',function(e){
        var f=e.target;
        if(f.dataset && f.dataset.confirm && !f.dataset.confirmed){
          e.preventDefault();
          pending=f;
          msg.textContent=f.dataset.confirm;
          modal.style.display='flex';
        }
      });
      document.getElementById('confirmCancel').onclick=function(){modal.style.display='none';pending=null;};
      document.getElementById('confirmOk').onclick=function(){
        modal.style.display='none';
        if(pending){pending.dataset.confirmed='1';pending.submit();}
      };

      // Ctrl+K Command Palette with live PHP search
      var cmd=document.getElementById('cmdModal');
      if(cmd){
        var cmdInput=document.getElementById('cmdInput');
        var cmdResults=document.getElementById('cmdResults');
        var defaultHtml=cmdResults.innerHTML;
        window.openCmd=function(){cmd.style.display='flex';cmdInput.value='';cmdResults.innerHTML=defaultHtml;setTimeout(function(){cmdInput.focus();},20);};
        document.getElementById('cmdClose').onclick=function(){cmd.style.display='none';};
        cmd.addEventListener('click',function(e){if(e.target===cmd)cmd.style.display='none';});
        document.addEventListener('keydown',function(e){
          if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();window.openCmd();}
          if(e.key==='Escape'){cmd.style.display='none';modal.style.display='none';}
        });
        var timer=null;
        cmdInput.addEventListener('input',function(){
          clearTimeout(timer);
          var q=cmdInput.value.trim();
          if(!q){cmdResults.innerHTML=defaultHtml;return;}
          timer=setTimeout(function(){
            fetch('index.php?ajax=search&q='+encodeURIComponent(q))
              .then(function(r){return r.json();})
              .then(function(data){
                cmdResults.innerHTML='';
                var items=(data&&data.items)||[];
                if(!items.length){
                  var empty=document.createElement('div');
                  empty.className='muted sm center';
                  empty.style.padding='14px';
                  empty.textContent='No matching records.';
                  cmdResults.appendChild(empty);
                  return;
                }
                items.forEach(function(it){
                  var a=document.createElement('a');
                  a.className='cmd-item';
                  a.href=it.url;
                  var left=document.createElement('div');
                  var title=document.createElement('strong');
                  title.textContent=it.label;
                  var sub=document.createElement('div');
                  sub.className='xs muted';
                  sub.textContent=it.sub;
                  left.appendChild(title);left.appendChild(sub);
                  var badge=document.createElement('span');
                  badge.className='tag tag-navy';
                  badge.textContent=it.group;
                  a.appendChild(left);a.appendChild(badge);
                  cmdResults.appendChild(a);
                });
              });
          },180);
        });
      }

      // Timed quiz countdown inside Student Portal
      document.querySelectorAll('details[data-quiz-seconds]').forEach(function(det){
        var started=false;
        det.addEventListener('toggle',function(){
          if(det.open&&!started){
            started=true;
            var left=parseInt(det.getAttribute('data-quiz-seconds')||'60',10);
            var out=det.querySelector('.timer-val');
            var form=det.querySelector('.quiz-form');
            var iv=setInterval(function(){
              left--;
              if(left<=0){
                clearInterval(iv);
                if(out)out.textContent='00:00';
                if(form){form.dataset.confirmed='1';form.submit();}
                return;
              }
              var m=String(Math.floor(left/60)).padStart(2,'0');
              var s=String(left%60).padStart(2,'0');
              if(out)out.textContent=m+':'+s;
            },1000);
          }
        });
      });
    })();
  </script>
<?php endif; ?>
</body>
</html>
