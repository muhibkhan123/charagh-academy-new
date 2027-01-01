<?php
declare(strict_types=1);

require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/views_main.php';
require_once __DIR__ . '/views_ops.php';

handle_export_get();
handle_post_action();

$settings = get_settings();
$user = current_user();
$flashes = pop_flashes();
$needsSetup = !has_admin_account();

// Determine active tab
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
        if (has_perm($user, 'inquiriesRead')) $navItems[] = ['inquiries', 'Admissions'];
        if (has_perm($user, 'studentsRead')) $navItems[] = ['students', 'Students'];
        if (has_perm($user, 'attendanceRead')) $navItems[] = ['attendance', 'Attendance'];
        if (has_perm($user, 'timetableRead')) $navItems[] = ['timetable', 'Timetable'];
        if (has_perm($user, 'feesRead')) $navItems[] = ['fees', 'Fee Management'];
        if (has_perm($user, 'viewRevenue')) $navItems[] = ['finances', 'Finances'];
        if (has_perm($user, 'hrRead')) $navItems[] = ['hr_payroll', 'HR & Payroll'];
        if (has_perm($user, 'assignmentsRead')) $navItems[] = ['assignments', 'Assignments'];
        if (has_perm($user, 'assessmentsRead')) $navItems[] = ['assessments', 'Assessments'];
        if (has_perm($user, 'noticesRead')) $navItems[] = ['notices', 'Notice Board'];
        if (has_perm($user, 'reportsRead')) $navItems[] = ['reports', 'Reports'];
        if ($user['role'] === 'super_admin') {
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
  <title><?= e($settings['name']) ?> — PHP Portal</title>
  <style>
    :root{
      --navy-950:#082740;--navy-900:#0b3b60;--navy-800:#114d7b;
      --gold-500:#c8961e;--gold-400:#dfb13f;--gold-50:#fdf8eb;
      --bg:#f8fafc;--card:#ffffff;--border:#e2e8f0;--text:#0f172a;--muted:#64748b;
    }
    *{box-sizing:border-box}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);font-size:14px;line-height:1.45}
    a{color:var(--navy-900);text-decoration:none}
    .shell{display:flex;min-height:100vh}
    .sidebar{width:248px;background:var(--navy-950);color:#e2e8f0;display:flex;flex-direction:column;flex-shrink:0;position:sticky;top:0;height:100vh;overflow-y:auto}
    .brand{display:flex;align-items:center;gap:11px;padding:18px 16px;border-bottom:1px solid rgba(255,255,255,.08)}
    .brand img{width:40px;height:40px;background:#fff;border-radius:8px;padding:2px;object-fit:contain}
    .brand-title{font-weight:800;font-size:14px;color:#fff}
    .brand-sub{font-size:11px;color:var(--gold-400)}
    .nav{padding:12px 10px;display:flex;flex-direction:column;gap:3px;flex:1}
    .nav a{color:#cbd5e1;padding:9px 12px;border-radius:8px;font-weight:600;font-size:13px;transition:.15s}
    .nav a:hover{background:rgba(255,255,255,.07);color:#fff}
    .nav a.active{background:var(--navy-800);color:#fff;box-shadow:inset 3px 0 0 var(--gold-400)}
    .side-foot{padding:14px 16px;border-top:1px solid rgba(255,255,255,.08);font-size:12px}
    .main{flex:1;min-width:0;padding:22px 26px 40px;max-width:1320px;margin:0 auto;width:100%}
    .mobile-bar{display:none;background:var(--navy-950);color:#fff;padding:10px 14px;align-items:center;justify-content:space-between}
    .page-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:18px;flex-wrap:wrap}
    .page-head h1{margin:0;font-size:22px;color:var(--navy-950)}
    .head-actions{display:flex;gap:8px;flex-wrap:wrap}
    .card{background:var(--card);border:1px solid var(--border);border-radius:12px;padding:18px;margin-bottom:18px}
    .card h2{margin:0 0 10px;font-size:16px;color:var(--navy-950)}
    .card h3{margin:0 0 8px;font-size:14px}
    .card-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}
    .card-head h2{margin:0}
    .kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:14px;margin-bottom:18px}
    .kpi-card{margin-bottom:0}
    .kpi-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted)}
    .kpi-value{font-size:24px;font-weight:800;margin:6px 0 2px;font-variant-numeric:tabular-nums;color:var(--navy-950)}
    .kpi-sub{font-size:12px;color:var(--muted)}
    .grid-2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:4px}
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
    input[type=text],input[type=email],input[type=password],input[type=number],input[type=date],input[type=time],input[type=month],input[type=url],select,textarea{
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
    .confirm-backdrop{position:fixed;inset:0;background:rgba(8,39,64,.5);display:none;align-items:center;justify-content:center;z-index:99;padding:16px}
    .confirm-box{background:#fff;border-radius:12px;max-width:380px;width:100%;padding:22px;box-shadow:0 20px 50px rgba(0,0,0,.25)}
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
  <div class="auth-wrap">
    <div class="auth-card">
      <div class="auth-brand">
        <img src="<?= e($settings['logo']) ?>" alt="Academy Logo">
        <h1><?= e($settings['name']) ?></h1>
        <p class="muted sm"><?= e($settings['tagline']) ?></p>
      </div>
      <?php foreach ($flashes as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['text']) ?></div>
      <?php endforeach; ?>
      <form method="post" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="login">
        <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700">
          Username
          <input type="text" name="username" required autofocus placeholder="admin or std_1">
        </label>
        <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700">
          Password
          <input type="password" name="password" required>
        </label>
        <button type="submit" class="btn btn-primary" style="justify-content:center;padding:11px">Sign In</button>
      </form>
      <p class="muted xs center" style="margin-top:14px">PHP 8+ Edition · Prepared PDO (SQLite / MySQL)</p>
    </div>
  </div>
<?php else: ?>
  <div class="mobile-bar">
    <strong><?= e($settings['name']) ?></strong>
    <button type="button" class="btn btn-xs btn-gold" onclick="document.getElementById('sidebar').classList.toggle('open')">Menu</button>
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
      <nav class="nav">
        <?php foreach ($navItems as [$key, $label]): ?>
          <a href="index.php?tab=<?= e($key) ?>" class="<?= $tab === $key ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <div class="side-foot">
        <div style="font-weight:700;color:#fff"><?= e($user['name']) ?></div>
        <div class="xs" style="color:#94a3b8;margin-bottom:8px">@<?= e($user['username']) ?></div>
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
          case 'notices':
              if (has_perm($user, 'noticesRead')) render_notices($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
          case 'reports':
              if (has_perm($user, 'reportsRead')) render_reports($user);
              else echo '<div class="card muted">Permission required.</div>';
              break;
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
  <script>
    (function(){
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
    })();
  </script>
<?php endif; ?>
</body>
</html>
