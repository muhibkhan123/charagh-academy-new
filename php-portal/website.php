<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

$settings = get_settings();
$pdo = db();

if (($settings['site_published'] ?? '1') === '0' && !current_user()) {
    http_response_code(503);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Site Updating</title><style>body{font-family:system-ui,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#082740;color:#fff;text-align:center;padding:24px}</style></head><body><div><h1>' . e($settings['name']) . '</h1><p>Our public website is temporarily offline for updates. Please check back shortly.</p></div></body></html>';
    exit;
}

$contactOk = '';
$contactErr = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'public_contact') {
    verify_csrf();
    if (is_contact_limited()) {
        $contactErr = 'Too many messages sent from your connection. Please wait an hour and try again.';
    } else {
        $cName = trim((string) ($_POST['name'] ?? ''));
        $cPhone = trim((string) ($_POST['phone'] ?? ''));
        $cEmail = trim((string) ($_POST['email'] ?? ''));
        $cSubject = trim((string) ($_POST['subject'] ?? 'General Inquiry'));
        $cMsg = trim((string) ($_POST['message'] ?? ''));
        if ($cName === '' || $cMsg === '') {
            $contactErr = 'Please enter your name and message.';
        } else {
            record_contact_attempt();
            $pdo->prepare('INSERT INTO cms_messages (name, phone, email, subject, message, status, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$cName, $cPhone, $cEmail, $cSubject, $cMsg, 'New', date('Y-m-d H:i:s')]);
            log_activity("Website contact message from {$cName}: {$cSubject}", 'info', 'website');
            $contactOk = 'Thank you! Your message has been received. Our team will respond shortly.';
        }
    }
}

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_GET['page'] ?? '')));
$pages = $pdo->query('SELECT * FROM cms_pages WHERE published = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$activePage = null;
if ($slug !== '') {
    foreach ($pages as $pg) {
        if ($pg['slug'] === $slug) {
            $activePage = $pg;
            break;
        }
    }
}

$courses = $pdo->query('SELECT * FROM courses ORDER BY name ASC')->fetchAll();
$testimonials = $pdo->query('SELECT * FROM cms_testimonials WHERE approved = 1 ORDER BY sort_order ASC, id DESC LIMIT 6')->fetchAll();
$faqs = $pdo->query('SELECT * FROM cms_faqs WHERE published = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$gallery = $pdo->query('SELECT * FROM cms_gallery WHERE published = 1 ORDER BY sort_order ASC, id DESC LIMIT 12')->fetchAll();
$eventsStmt = $pdo->prepare('SELECT * FROM calendar_events WHERE event_date >= ? ORDER BY event_date ASC LIMIT 4');
$eventsStmt->execute([today_iso()]);
$upcomingEvents = $eventsStmt->fetchAll();

$liveStudents = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$statStudents = trim((string) ($settings['site_stats_students'] ?? '')) !== '' ? $settings['site_stats_students'] : max(100, $liveStudents) . '+';
$statCourses = trim((string) ($settings['site_stats_courses'] ?? '')) !== '' ? $settings['site_stats_courses'] : count($courses) . '+';
$statRate = trim((string) ($settings['site_stats_rate'] ?? '')) !== '' ? $settings['site_stats_rate'] : '96%';

$heroTitle = trim((string) ($settings['site_hero_title'] ?? '')) !== '' ? $settings['site_hero_title'] : 'Build Practical Skills for a Brighter Career';
$heroSub = trim((string) ($settings['site_hero_subtitle'] ?? '')) !== '' ? $settings['site_hero_subtitle'] : ($settings['tagline'] . ' — hands-on labs, expert instructors, flexible timings, and online-verifiable certificates.');
$heroCta = trim((string) ($settings['site_hero_cta'] ?? '')) !== '' ? $settings['site_hero_cta'] : 'Apply for Admission';
$announcement = trim((string) ($settings['site_announcement'] ?? ''));
$hours = trim((string) ($settings['site_hours'] ?? 'Mon–Sat · 8:30 AM – 6:00 PM'));
$waNum = trim((string) ($settings['site_whatsapp'] ?? $settings['mobile']));
$waHref = wa_link($waNum, 'Assalam-o-Alaikum, I would like information about courses at ' . $settings['name'] . '.');
$fbUrl = safe_url($settings['site_facebook'] ?? '');
$mapUrl = safe_url($settings['site_map_url'] ?? '');

$theme = $settings['site_theme'] ?? 'navy';
$palettes = [
    'navy' => ['#082740', '#0b3b60', '#c8961e', '#dfb13f'],
    'emerald' => ['#064e3b', '#047857', '#d97706', '#f59e0b'],
    'charcoal' => ['#0f172a', '#1e293b', '#c8961e', '#eab308'],
];
[$pDark, $pMid, $pAccent, $pAccentLt] = $palettes[$theme] ?? $palettes['navy'];
$pageTitle = $activePage ? ($activePage['title'] . ' — ' . $settings['name']) : ($settings['name'] . ' — ' . $settings['tagline']);
$metaDesc = $activePage && $activePage['meta_description'] !== '' ? $activePage['meta_description'] : $heroSub;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($metaDesc) ?>">
  <style>
    :root{--p-dark:<?= e($pDark) ?>;--p-mid:<?= e($pMid) ?>;--accent:<?= e($pAccent) ?>;--accent-lt:<?= e($pAccentLt) ?>;--bg:#f8fafc;--card:#fff;--border:#e2e8f0;--text:#0f172a;--muted:#64748b}
    *{box-sizing:border-box}
    html{scroll-behavior:smooth}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.55}
    a{color:var(--p-mid);text-decoration:none}
    .wrap{max-width:1180px;margin:0 auto;padding:0 20px}
    .ann{background:var(--accent);color:#fff;text-align:center;font-size:13px;font-weight:700;padding:8px 16px}
    header{background:rgba(255,255,255,.96);backdrop-filter:blur(8px);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:40}
    .nav-bar{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:12px 0;flex-wrap:wrap}
    .brand{display:flex;align-items:center;gap:10px;color:var(--p-dark)}
    .brand img{width:42px;height:42px;object-fit:contain;border-radius:8px}
    .brand-n{font-weight:900;font-size:16px;line-height:1.15}
    .brand-t{font-size:11px;color:var(--muted)}
    .nav-links{display:flex;gap:16px;align-items:center;flex-wrap:wrap;font-size:13.5px;font-weight:600}
    .nav-links a{color:#334155}.nav-links a:hover{color:var(--p-mid)}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 18px;border-radius:9px;font-weight:700;font-size:13.5px;border:1px solid transparent;cursor:pointer;white-space:nowrap}
    .btn-accent{background:var(--accent);color:#fff}.btn-accent:hover{filter:brightness(.93)}
    .btn-dark{background:var(--p-mid);color:#fff}.btn-dark:hover{background:var(--p-dark)}
    .btn-ghost{background:#fff;color:var(--p-dark);border-color:#cbd5e1}
    .btn-cms{background:#0d9488;color:#fff;box-shadow:0 2px 8px rgba(13,148,136,.28)}.btn-cms:hover{background:#0f766e}
    .btn-sm{padding:7px 13px;font-size:12.5px}
    .hero{background:linear-gradient(135deg,var(--p-dark) 0%,var(--p-mid) 100%);color:#fff;padding:64px 0 56px}
    .hero-grid{display:grid;grid-template-columns:1.3fr .9fr;gap:36px;align-items:center}
    .hero h1{margin:0 0 14px;font-size:clamp(28px,4.4vw,46px);line-height:1.12;letter-spacing:-.02em}
    .hero p{margin:0 0 24px;color:rgba(255,255,255,.86);font-size:16.5px;max-width:560px}
    .hero-actions{display:flex;gap:12px;flex-wrap:wrap}
    .stats-card{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);border-radius:16px;padding:24px;display:grid;grid-template-columns:1fr 1fr;gap:18px}
    .stat-v{font-size:30px;font-weight:900;color:var(--accent-lt);line-height:1.1}
    .stat-l{font-size:12px;color:rgba(255,255,255,.8);margin-top:4px}
    section{padding:52px 0}
    .sec-head{margin-bottom:26px;display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap}
    .sec-head h2{margin:0;font-size:26px;color:var(--p-dark)}
    .sec-head p{margin:4px 0 0;color:var(--muted);font-size:14px}
    .grid-3{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:18px}
    .grid-2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:22px}
    .card{background:var(--card);border:1px solid var(--border);border-radius:14px;padding:22px}
    .course-fee{font-size:20px;font-weight:900;color:var(--p-mid);margin:10px 0 4px}
    .tag{display:inline-block;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#f1f5f9;color:var(--p-dark)}
    .tag-gold{background:#fef3c7;color:#92400e}
    .gal-card{overflow:hidden;padding:0;cursor:pointer}
    .gal-card img{width:100%;height:190px;object-fit:cover;display:block}
    .gal-meta{padding:12px 14px}
    .stars{color:#f59e0b;letter-spacing:1px;font-size:14px}
    details.faq{background:#fff;border:1px solid var(--border);border-radius:12px;padding:14px 18px;margin-bottom:10px}
    details.faq summary{font-weight:700;color:var(--p-dark);cursor:pointer;list-style:none}
    details.faq p{margin:10px 0 0;color:#475569;font-size:14px}
    label{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;color:#334155}
    input,select,textarea{width:100%;padding:9px 11px;border:1px solid #cbd5e1;border-radius:8px;font-size:13.5px;font-family:inherit}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .full{grid-column:1/-1}
    .flash-ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:12px;border-radius:8px;margin-bottom:12px;font-weight:600}
    .flash-err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:12px;border-radius:8px;margin-bottom:12px;font-weight:600}
    footer{background:var(--p-dark);color:#cbd5e1;padding:42px 0 28px;margin-top:20px}
    footer a{color:#e2e8f0}
    .foot-grid{display:grid;grid-template-columns:1.4fr 1fr 1fr;gap:24px;margin-bottom:24px}
    .foot-bottom{border-top:1px solid rgba(255,255,255,.12);padding-top:16px;font-size:12px;display:flex;align-items:center;justify-content:space-between;gap:12px}
    .foot-lock{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:7px;color:rgba(226,232,240,.42);border:1px solid transparent;transition:all .18s ease}
    .foot-lock:hover{color:#fff;background:rgba(255,255,255,.1);border-color:rgba(255,255,255,.18)}
    .lb{position:fixed;inset:0;background:rgba(0,0,0,.85);display:none;align-items:center;justify-content:center;z-index:99;padding:24px}
    .lb img{max-width:92vw;max-height:84vh;border-radius:10px}
    @media(max-width:860px){.hero-grid,.grid-2,.foot-grid,.form-grid{grid-template-columns:1fr}}
  </style>
</head>
<body>
  <?php if ($announcement !== ''): ?>
    <div class="ann"><?= e($announcement) ?></div>
  <?php endif; ?>

  <header>
    <div class="wrap nav-bar">
      <a href="website.php" class="brand">
        <img src="<?= e($settings['logo']) ?>" alt="Logo">
        <div>
          <div class="brand-n"><?= e($settings['name']) ?></div>
          <div class="brand-t"><?= e($settings['tagline']) ?></div>
        </div>
      </a>
      <nav class="nav-links">
        <a href="website.php#courses">Courses</a>
        <?php foreach (array_slice($pages, 0, 3) as $navPg): ?>
          <a href="website.php?page=<?= e(rawurlencode((string) $navPg['slug'])) ?>"><?= e($navPg['title']) ?></a>
        <?php endforeach; ?>
        <?php if ($gallery): ?><a href="website.php#gallery">Gallery</a><?php endif; ?>
        <?php if ($faqs): ?><a href="website.php#faq">FAQ</a><?php endif; ?>
        <a href="website.php#contact">Contact</a>
        <a href="verify.php">Verify Cert</a>
        <a href="apply.php" class="btn btn-accent btn-sm">Apply Online</a>
        <a href="index.php?login=cms" class="btn btn-cms btn-sm" title="Student & Teacher CMS Login">CMS Login</a>
      </nav>
    </div>
  </header>

  <?php if ($activePage): ?>
    <section class="hero" style="padding:44px 0">
      <div class="wrap">
        <a href="website.php" style="color:var(--accent-lt);font-size:13px;font-weight:700">← Back to Home</a>
        <h1 style="margin-top:8px"><?= e($activePage['title']) ?></h1>
        <?php if ($activePage['subtitle'] !== ''): ?><p><?= e($activePage['subtitle']) ?></p><?php endif; ?>
      </div>
    </section>
    <section>
      <div class="wrap">
        <div class="card" style="max-width:860px">
          <div style="white-space:pre-line;font-size:15.5px;line-height:1.75;color:#1e293b"><?= e($activePage['body']) ?></div>
          <?php if ($activePage['cta_label'] !== '' && $activePage['cta_url'] !== ''): ?>
            <div style="margin-top:22px">
              <a href="<?= e($activePage['cta_url']) ?>" class="btn btn-accent"><?= e($activePage['cta_label']) ?></a>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </section>
  <?php else: ?>
    <section class="hero">
      <div class="wrap hero-grid">
        <div>
          <span class="tag tag-gold" style="margin-bottom:12px">Admissions Open · <?= e(date('Y')) ?></span>
          <h1><?= e($heroTitle) ?></h1>
          <p><?= e($heroSub) ?></p>
          <div class="hero-actions">
            <a href="apply.php" class="btn btn-accent"><?= e($heroCta) ?></a>
            <a href="#courses" class="btn btn-ghost" style="background:rgba(255,255,255,.12);color:#fff;border-color:rgba(255,255,255,.3)">Explore Courses</a>
            <?php if ($waHref !== ''): ?><a href="<?= e($waHref) ?>" target="_blank" rel="noopener" class="btn btn-ghost" style="background:rgba(255,255,255,.12);color:#fff;border-color:rgba(255,255,255,.3)">WhatsApp Us</a><?php endif; ?>
          </div>
        </div>
        <div class="stats-card">
          <div><div class="stat-v"><?= e($statStudents) ?></div><div class="stat-l">Graduates &amp; Students</div></div>
          <div><div class="stat-v"><?= e($statCourses) ?></div><div class="stat-l">Career Programs</div></div>
          <div><div class="stat-v"><?= e($statRate) ?></div><div class="stat-l">Completion Rate</div></div>
          <div><div class="stat-v">24/7</div><div class="stat-l">Online Cert Verification</div></div>
        </div>
      </div>
    </section>

    <section id="courses">
      <div class="wrap">
        <div class="sec-head">
          <div><h2>Featured Courses</h2><p>Practical programs updated regularly by our faculty</p></div>
          <a href="apply.php" class="btn btn-dark btn-sm">Start Application</a>
        </div>
        <div class="grid-3">
          <?php foreach ($courses as $c): ?>
            <div class="card" style="display:flex;flex-direction:column;justify-content:space-between">
              <div>
                <span class="tag"><?= e($c['duration']) ?></span>
                <h3 style="margin:10px 0 4px;font-size:19px;color:var(--p-dark)"><?= e($c['name']) ?></h3>
                <div style="font-size:12.5px;color:var(--muted)"><?= e($c['schedule']) ?><?= $c['instructor'] ? ' · ' . e($c['instructor']) : '' ?></div>
                <p style="font-size:13.5px;color:#475569;margin:10px 0"><?= e($c['description'] ?: 'Hands-on training with assessments, projects, and completion certificate.') ?></p>
              </div>
              <div>
                <div class="course-fee"><?= e(fmt_rs($c['default_fee'])) ?></div>
                <a href="apply.php" class="btn btn-accent btn-sm" style="width:100%;margin-top:6px">Apply for <?= e($c['name']) ?></a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <?php if (trim((string) ($settings['site_about'] ?? '')) !== '' || $upcomingEvents): ?>
      <section style="background:#fff;border-top:1px solid var(--border);border-bottom:1px solid var(--border)">
        <div class="wrap grid-2">
          <div>
            <h2 style="margin:0 0 10px;color:var(--p-dark)">Why Choose <?= e($settings['name']) ?>?</h2>
            <p style="color:#475569;white-space:pre-line"><?= e(trim((string) ($settings['site_about'] ?? '')) !== '' ? $settings['site_about'] : 'We combine structured curriculum, small interactive batches, modern computer labs, attendance & performance tracking, and serial-verified digital certificates.') ?></p>
            <?php if ($pages): ?>
              <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
                <?php foreach ($pages as $pg): ?>
                  <a href="website.php?page=<?= e(rawurlencode((string) $pg['slug'])) ?>" class="btn btn-ghost btn-sm"><?= e($pg['title']) ?> →</a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
          <div class="card" style="background:var(--bg)">
            <h3 style="margin:0 0 12px;color:var(--p-dark)">Upcoming Campus Events</h3>
            <?php if (!$upcomingEvents): ?>
              <p style="color:var(--muted);font-size:13.5px">Follow our campus notice board or contact admissions for upcoming batch dates.</p>
            <?php else: foreach ($upcomingEvents as $ev): ?>
              <div style="padding:10px 0;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;gap:12px">
                <div><strong><?= e($ev['title']) ?></strong><div style="font-size:12px;color:var(--muted)"><?= e($ev['event_date']) ?> · <?= e($ev['course'] ?: 'All courses') ?></div></div>
                <span class="tag tag-gold" style="align-self:center"><?= e($ev['event_type']) ?></span>
              </div>
            <?php endforeach; endif; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($gallery): ?>
      <section id="gallery">
        <div class="wrap">
          <div class="sec-head"><div><h2>Campus Gallery</h2><p>Labs, classrooms, seminars &amp; student highlights</p></div></div>
          <div class="grid-3">
            <?php foreach ($gallery as $g):
              $src = safe_gallery_path($g['image_path']);
              if ($src === '') continue;
            ?>
              <div class="card gal-card" data-full="<?= e($src) ?>">
                <img src="<?= e($src) ?>" alt="<?= e($g['title']) ?>" loading="lazy">
                <div class="gal-meta">
                  <div style="font-weight:700;font-size:14px"><?= e($g['title']) ?></div>
                  <?php if ($g['caption'] !== ''): ?><div style="font-size:12px;color:var(--muted)"><?= e($g['caption']) ?></div><?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($testimonials): ?>
      <section style="background:#fff;border-top:1px solid var(--border);border-bottom:1px solid var(--border)">
        <div class="wrap">
          <div class="sec-head"><div><h2>Student Success Stories</h2><p>What our learners say about us</p></div></div>
          <div class="grid-3">
            <?php foreach ($testimonials as $tm): ?>
              <div class="card">
                <div class="stars"><?= str_repeat('★', max(1, min(5, (int) $tm['rating']))) ?></div>
                <p style="font-style:italic;color:#334155;margin:10px 0 14px">"<?= e($tm['quote']) ?>"</p>
                <div style="font-weight:800;font-size:14px"><?= e($tm['student_name']) ?></div>
                <div style="font-size:12px;color:var(--muted)"><?= e($tm['course']) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($faqs): ?>
      <section id="faq">
        <div class="wrap" style="max-width:860px">
          <div class="sec-head"><div><h2>Frequently Asked Questions</h2><p>Quick answers about admissions, timings &amp; certificates</p></div></div>
          <?php foreach ($faqs as $f): ?>
            <details class="faq">
              <summary><?= e($f['question']) ?> <span class="tag" style="margin-left:8px"><?= e($f['category']) ?></span></summary>
              <p><?= e($f['answer']) ?></p>
            </details>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <section id="contact" style="background:#fff;border-top:1px solid var(--border)">
      <div class="wrap grid-2">
        <div>
          <h2 style="margin:0 0 8px;color:var(--p-dark)">Get in Touch</h2>
          <p style="color:var(--muted);margin:0 0 18px">Have questions about fees, timings, or custom batches? Send us a message.</p>
          <div class="card" style="background:var(--bg)">
            <p style="margin:0 0 8px"><strong>Campus:</strong> <?= e($settings['address']) ?></p>
            <p style="margin:0 0 8px"><strong>Phone:</strong> <?= e($settings['mobile']) ?></p>
            <p style="margin:0 0 8px"><strong>Email:</strong> <?= e($settings['email']) ?></p>
            <p style="margin:0 0 12px"><strong>Hours:</strong> <?= e($hours) ?></p>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
              <?php if ($waHref !== ''): ?><a href="<?= e($waHref) ?>" target="_blank" rel="noopener" class="btn btn-accent btn-sm">WhatsApp Chat</a><?php endif; ?>
              <?php if ($mapUrl !== ''): ?><a href="<?= e($mapUrl) ?>" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Open Map</a><?php endif; ?>
              <?php if ($fbUrl !== ''): ?><a href="<?= e($fbUrl) ?>" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Facebook</a><?php endif; ?>
            </div>
          </div>
        </div>
        <div class="card">
          <h3 style="margin:0 0 12px;color:var(--p-dark)">Send a Message</h3>
          <?php if ($contactOk !== ''): ?><div class="flash-ok"><?= e($contactOk) ?></div><?php endif; ?>
          <?php if ($contactErr !== ''): ?><div class="flash-err"><?= e($contactErr) ?></div><?php endif; ?>
          <form method="post" action="website.php#contact" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="public_contact">
            <label>Your Name *<input type="text" name="name" required></label>
            <label>Phone / WhatsApp<input type="text" name="phone" placeholder="0300-0000000"></label>
            <label>Email<input type="email" name="email"></label>
            <label>Subject<input type="text" name="subject" placeholder="Course Info / Fee Details"></label>
            <label class="full">Message *<textarea name="message" rows="3" required></textarea></label>
            <div class="full"><button type="submit" class="btn btn-dark" style="width:100%">Send Message</button></div>
          </form>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <footer>
    <div class="wrap">
      <div class="foot-grid">
        <div>
          <strong style="font-size:17px;color:#fff"><?= e($settings['name']) ?></strong>
          <p style="font-size:13px;margin:8px 0 0"><?= e($settings['tagline']) ?><br><?= e($settings['address']) ?></p>
        </div>
        <div style="font-size:13px;line-height:2">
          <strong style="color:#fff">Quick Links</strong><br>
          <a href="apply.php">Online Admission Form</a><br>
          <a href="verify.php">Verify Certificate</a><br>
          <a href="kiosk.php">Campus Kiosk TV</a>
        </div>
        <div style="font-size:13px;line-height:2">
          <strong style="color:#fff">Portals</strong><br>
          <a href="index.php?login=cms">Student &amp; Teacher CMS Login</a><br>
          <a href="kiosk.php?mode=checkin">Attendance Kiosk</a>
        </div>
      </div>
      <div class="foot-bottom">
        <span>© <?= e(date('Y')) ?> <?= e($settings['name']) ?>. All rights reserved.</span>
        <a href="index.php?login=admin" class="foot-lock" title="Admin Sign In" aria-label="Admin Sign In" rel="nofollow">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
          </svg>
        </a>
      </div>
    </div>
  </footer>

  <div class="lb" id="lb" onclick="this.style.display='none'"><img id="lbImg" src="" alt=""></div>
  <script>
    document.querySelectorAll('.gal-card[data-full]').forEach(function(el){
      el.addEventListener('click',function(){
        var lb=document.getElementById('lb');
        var im=document.getElementById('lbImg');
        im.src=el.getAttribute('data-full');
        lb.style.display='flex';
      });
    });
  </script>
</body>
</html>
