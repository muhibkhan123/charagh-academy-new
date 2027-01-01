<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

$settings = get_settings();
$pdo = db();

if (($settings['site_published'] ?? '1') === '0' && !current_user()) {
    http_response_code(503);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Site Updating — ' . e($settings['name']) . '</title><style>body{font-family:system-ui,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#082740;color:#fff;text-align:center;padding:24px}</style></head><body><main><h1>' . e($settings['name']) . '</h1><p>Our public website is temporarily offline for updates. Please check back shortly.</p></main></body></html>';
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
    'navy' => ['#082740', '#0b3b60', '#b88614', '#e5b94a'],
    'emerald' => ['#064e3b', '#047857', '#c26d05', '#f59e0b'],
    'charcoal' => ['#0f172a', '#1e293b', '#b88614', '#eab308'],
];
[$pDark, $pMid, $pAccent, $pAccentLt] = $palettes[$theme] ?? $palettes['navy'];

$logoUrl = ($settings['logo'] === 'assets/logo.png' && is_file(__DIR__ . '/assets/logo-192.png'))
    ? 'assets/logo-192.png'
    : $settings['logo'];
$ogImgPath = is_file(__DIR__ . '/assets/logo.png') ? 'assets/logo.png' : $logoUrl;
$ogImgUrl = seo_canonical($ogImgPath);
$canonicalPath = $activePage ? ('website.php?page=' . rawurlencode((string) $activePage['slug'])) : '';
$canonicalUrl = seo_canonical($canonicalPath);
$siteRootUrl = seo_canonical('');

$pageTitle = $activePage
    ? ($activePage['title'] . ' | ' . $settings['name'])
    : ($settings['name'] . ' – ' . $settings['tagline']);
$rawDesc = $activePage && trim((string) $activePage['meta_description']) !== ''
    ? $activePage['meta_description']
    : ($activePage && trim((string) $activePage['subtitle']) !== '' ? $activePage['subtitle'] : $heroSub);
$metaDesc = seo_meta_desc((string) $rawDesc, 158);
$homePrefix = $activePage ? 'website.php' : '';

// Accurate Schema.org JSON-LD graph based strictly on live DB records
$ldGraph = [];
$orgNode = [
    '@type' => 'EducationalOrganization',
    'name' => $settings['name'],
    'description' => seo_meta_desc($heroSub, 220),
    'address' => [
        '@type' => 'PostalAddress',
        'streetAddress' => $settings['address'],
    ],
];
if ($siteRootUrl !== '') $orgNode['url'] = $siteRootUrl;
if ($ogImgUrl !== '') $orgNode['logo'] = $ogImgUrl;
if (!empty($settings['mobile'])) $orgNode['telephone'] = $settings['mobile'];
if (!empty($settings['email'])) $orgNode['email'] = $settings['email'];
if ($fbUrl !== '') $orgNode['sameAs'] = [$fbUrl];
$ldGraph[] = $orgNode;

if (!$activePage && $courses) {
    foreach (array_slice($courses, 0, 8) as $c) {
        $courseNode = [
            '@type' => 'Course',
            'name' => $c['name'],
            'description' => seo_meta_desc($c['description'] ?: ($c['duration'] . ' practical training program at ' . $settings['name']), 200),
            'provider' => ['@type' => 'EducationalOrganization', 'name' => $settings['name']],
        ];
        $ldGraph[] = $courseNode;
    }
}
if (!$activePage && $faqs) {
    $faqEntities = [];
    foreach ($faqs as $fq) {
        $faqEntities[] = [
            '@type' => 'Question',
            'name' => $fq['question'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $fq['answer']],
        ];
    }
    $ldGraph[] = ['@type' => 'FAQPage', 'mainEntity' => $faqEntities];
}
$jsonLd = json_encode(['@context' => 'https://schema.org', '@graph' => $ldGraph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($metaDesc) ?>">
  <meta name="theme-color" content="<?= e($pDark) ?>">
  <link rel="icon" type="image/png" href="<?= e($logoUrl) ?>">
  <link rel="apple-touch-icon" href="<?= e($logoUrl) ?>">
  <link rel="manifest" href="manifest.json">
  <?php if ($canonicalUrl !== ''): ?>
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
  <?php endif; ?>
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="<?= e($settings['name']) ?>">
  <meta property="og:title" content="<?= e($pageTitle) ?>">
  <meta property="og:description" content="<?= e($metaDesc) ?>">
  <?php if ($canonicalUrl !== ''): ?><meta property="og:url" content="<?= e($canonicalUrl) ?>"><?php endif; ?>
  <?php if ($ogImgUrl !== ''): ?><meta property="og:image" content="<?= e($ogImgUrl) ?>"><?php endif; ?>
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($pageTitle) ?>">
  <meta name="twitter:description" content="<?= e($metaDesc) ?>">
  <?php if ($ogImgUrl !== ''): ?><meta name="twitter:image" content="<?= e($ogImgUrl) ?>"><?php endif; ?>
  <?php if ($jsonLd !== false): ?>
    <script type="application/ld+json"><?= $jsonLd ?></script>
  <?php endif; ?>
  <style>
    :root{--p-dark:<?= e($pDark) ?>;--p-mid:<?= e($pMid) ?>;--accent:<?= e($pAccent) ?>;--accent-lt:<?= e($pAccentLt) ?>;--bg:#f8fafc;--card:#fff;--border:#e2e8f0;--text:#0f172a;--muted:#475569}
    *{box-sizing:border-box}
    html{scroll-behavior:smooth;overflow-x:clip}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.55;overflow-x:clip}
    img{max-width:100%;height:auto}
    a{color:var(--p-mid);text-decoration:none}
    :focus-visible{outline:3px solid var(--accent);outline-offset:2px;border-radius:6px}
    .skip-link{position:absolute;left:-9999px;top:0;z-index:100;background:var(--p-dark);color:#fff;padding:12px 18px;font-weight:700;border-radius:0 0 8px 0}
    .skip-link:focus{left:0}
    .wrap{max-width:1180px;margin:0 auto;padding:0 18px}
    .ann{background:var(--p-mid);color:#fff;text-align:center;font-size:13px;font-weight:700;padding:9px 16px;border-bottom:2px solid var(--accent-lt)}
    header{background:rgba(255,255,255,.97);backdrop-filter:blur(8px);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:40}
    .nav-bar{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:10px 0;position:relative}
    .brand{display:flex;align-items:center;gap:10px;color:var(--p-dark);min-width:0}
    .brand img{width:42px;height:42px;object-fit:contain;border-radius:8px;flex-shrink:0}
    .brand-n{font-weight:900;font-size:16px;line-height:1.15}
    .brand-t{font-size:12px;color:var(--muted)}
    .menu-toggle{display:none;align-items:center;justify-content:center;width:44px;height:44px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:var(--p-dark);cursor:pointer;flex-shrink:0}
    .nav-links{display:flex;gap:14px;align-items:center;flex-wrap:wrap;font-size:14px;font-weight:600}
    .nav-links a{color:#1e293b;padding:8px 2px;min-height:40px;display:inline-flex;align-items:center}.nav-links a:hover{color:var(--p-mid)}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 18px;min-height:44px;border-radius:9px;font-weight:700;font-size:14px;border:1px solid transparent;cursor:pointer;white-space:nowrap;transition:background .15s ease,filter .15s ease}
    .btn-accent{background:var(--accent);color:#fff}.btn-accent:hover{filter:brightness(.92)}
    .btn-dark{background:var(--p-mid);color:#fff}.btn-dark:hover{background:var(--p-dark)}
    .btn-ghost{background:#fff;color:var(--p-dark);border-color:#cbd5e1}.btn-ghost:hover{background:#f1f5f9}
    .btn-cms{background:#0f766e;color:#fff !important;box-shadow:0 2px 8px rgba(15,118,110,.26)}.btn-cms:hover{background:#115e59}
    .btn-sm{padding:8px 14px;min-height:40px;font-size:13px}
    .hero{background:linear-gradient(135deg,var(--p-dark) 0%,var(--p-mid) 100%);color:#fff;padding:clamp(36px,6vw,64px) 0}
    .hero-grid{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,.9fr);gap:32px;align-items:center}
    .hero h1{margin:0 0 14px;font-size:clamp(26px,4.4vw,46px);line-height:1.12;letter-spacing:-.02em}
    .hero p{margin:0 0 24px;color:rgba(255,255,255,.92);font-size:clamp(15px,1.8vw,17px);max-width:560px}
    .hero-actions{display:flex;gap:12px;flex-wrap:wrap}
    .hero-ghost{background:rgba(255,255,255,.14);color:#fff;border-color:rgba(255,255,255,.42)}
    .hero-ghost:hover{background:rgba(255,255,255,.22)}
    .stats-card{background:rgba(255,255,255,.11);border:1px solid rgba(255,255,255,.24);border-radius:16px;padding:22px;display:grid;grid-template-columns:1fr 1fr;gap:18px}
    .stat-v{font-size:clamp(24px,3vw,30px);font-weight:900;color:var(--accent-lt);line-height:1.1}
    .stat-l{font-size:13px;color:rgba(255,255,255,.9);margin-top:4px}
    section{padding:clamp(36px,5vw,54px) 0}
    .sec-head{margin-bottom:24px;display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap}
    .sec-head h2{margin:0;font-size:clamp(22px,3vw,28px);color:var(--p-dark)}
    .sec-head p{margin:4px 0 0;color:var(--muted);font-size:14.5px}
    .grid-3{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,275px),1fr));gap:18px}
    .grid-2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:22px}
    .card{background:var(--card);border:1px solid var(--border);border-radius:14px;padding:22px;min-width:0}
    .course-fee{font-size:20px;font-weight:900;color:var(--p-mid);margin:10px 0 4px}
    .tag{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;background:#f1f5f9;color:var(--p-dark)}
    .tag-gold{background:#fef3c7;color:#78350f}
    button.gal-card{overflow:hidden;padding:0;cursor:pointer;text-align:left;font:inherit;color:inherit;width:100%;display:block}
    .gal-card img{width:100%;aspect-ratio:5/3;object-fit:cover;display:block;background:#e2e8f0}
    .gal-meta{padding:12px 14px}
    .stars{color:#b45309;letter-spacing:1px;font-size:15px}
    details.faq{background:#fff;border:1px solid var(--border);border-radius:12px;padding:4px 18px;margin-bottom:10px}
    details.faq summary{font-weight:700;color:var(--p-dark);cursor:pointer;list-style:none;padding:12px 0;min-height:44px;display:flex;align-items:center;justify-content:space-between;gap:10px}
    details.faq summary::-webkit-details-marker{display:none}
    details.faq p{margin:0 0 14px;color:#334155;font-size:14.5px}
    label{display:flex;flex-direction:column;gap:5px;font-size:13px;font-weight:700;color:#1e293b}
    input,select,textarea{width:100%;padding:10px 12px;min-height:44px;border:1px solid #94a3b8;border-radius:8px;font-size:16px;font-family:inherit;background:#fff;color:var(--text)}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .full{grid-column:1/-1}
    .flash-ok{background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46;padding:12px;border-radius:8px;margin-bottom:12px;font-weight:600}
    .flash-err{background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;padding:12px;border-radius:8px;margin-bottom:12px;font-weight:600}
    footer{background:var(--p-dark);color:#e2e8f0;padding:40px 0 24px;margin-top:20px}
    footer a{color:#f1f5f9;display:inline-flex;align-items:center;min-height:36px}
    footer a:hover{text-decoration:underline}
    .foot-grid{display:grid;grid-template-columns:1.4fr 1fr 1fr;gap:24px;margin-bottom:24px}
    .foot-bottom{border-top:1px solid rgba(255,255,255,.16);padding-top:14px;font-size:13px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .foot-lock{display:inline-flex;align-items:center;justify-content:center;width:40px;height:40px;border-radius:8px;color:rgba(241,245,249,.55);border:1px solid transparent;transition:all .16s ease}
    .foot-lock:hover,.foot-lock:focus-visible{color:#fff;background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.26)}
    .lb{position:fixed;inset:0;background:rgba(0,0,0,.88);display:none;flex-direction:column;align-items:center;justify-content:center;z-index:99;padding:20px;gap:12px}
    .lb.open{display:flex}
    .lb img{max-width:92vw;max-height:78vh;border-radius:10px;background:#0f172a}
    .lb-close{position:fixed;top:16px;right:16px;width:44px;height:44px;border-radius:999px;border:1px solid rgba(255,255,255,.35);background:rgba(15,23,42,.85);color:#fff;font-size:22px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center}
    .lb-cap{color:#f8fafc;font-size:14px;text-align:center;max-width:640px}
    @media(max-width:900px){
      .menu-toggle{display:inline-flex}
      .nav-links{display:none;position:absolute;left:0;right:0;top:100%;background:#fff;border-top:1px solid var(--border);border-bottom:1px solid var(--border);padding:12px 18px 18px;flex-direction:column;align-items:stretch;gap:6px;box-shadow:0 14px 28px rgba(15,23,42,.12)}
      .nav-links.open{display:flex}
      .nav-links a{padding:10px 8px;min-height:44px;border-radius:8px}
      .nav-links .btn{width:100%;justify-content:center}
      .hero-grid,.grid-2,.foot-grid,.form-grid{grid-template-columns:1fr}
    }
    @media(max-width:420px){
      .stats-card{grid-template-columns:1fr 1fr;padding:16px;gap:12px}
      .card{padding:16px}
      .hero-actions .btn{width:100%}
    }
    @media(prefers-reduced-motion:reduce){
      html{scroll-behavior:auto}
      *,*::before,*::after{transition-duration:0.01ms !important;animation-duration:0.01ms !important}
    }
  </style>
</head>
<body>
  <a href="#main-content" class="skip-link">Skip to main content</a>

  <?php if ($announcement !== ''): ?>
    <div class="ann" role="status"><?= e($announcement) ?></div>
  <?php endif; ?>

  <header>
    <div class="wrap nav-bar">
      <a href="website.php" class="brand">
        <img src="<?= e($logoUrl) ?>" alt="<?= e($settings['name']) ?> logo" width="42" height="42" fetchpriority="high" decoding="async">
        <div>
          <div class="brand-n"><?= e($settings['name']) ?></div>
          <div class="brand-t"><?= e($settings['tagline']) ?></div>
        </div>
      </a>
      <button type="button" class="menu-toggle" id="menuToggle" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation menu">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
          <line x1="3" y1="6" x2="21" y2="6"></line>
          <line x1="3" y1="12" x2="21" y2="12"></line>
          <line x1="3" y1="18" x2="21" y2="18"></line>
        </svg>
      </button>
      <nav class="nav-links" id="mainNav" aria-label="Primary navigation">
        <a href="<?= e($homePrefix) ?>#courses">Courses</a>
        <?php foreach (array_slice($pages, 0, 3) as $navPg): ?>
          <a href="website.php?page=<?= e(rawurlencode((string) $navPg['slug'])) ?>"><?= e($navPg['title']) ?></a>
        <?php endforeach; ?>
        <?php if ($gallery): ?><a href="<?= e($homePrefix) ?>#gallery">Gallery</a><?php endif; ?>
        <?php if ($faqs): ?><a href="<?= e($homePrefix) ?>#faq">FAQ</a><?php endif; ?>
        <a href="<?= e($homePrefix) ?>#contact">Contact</a>
        <a href="verify.php">Verify Cert</a>
        <a href="apply.php" class="btn btn-accent btn-sm">Apply Online</a>
        <a href="index.php?login=cms" class="btn btn-cms btn-sm" title="Student and Teacher CMS Login">CMS Login</a>
      </nav>
    </div>
  </header>

  <main id="main-content">
    <?php if ($activePage): ?>
      <section class="hero" style="padding:44px 0">
        <div class="wrap">
          <a href="website.php" style="color:var(--accent-lt);font-size:14px;font-weight:700;display:inline-flex;align-items:center;min-height:36px">← Back to Home</a>
          <h1 style="margin-top:8px"><?= e($activePage['title']) ?></h1>
          <?php if ($activePage['subtitle'] !== ''): ?><p><?= e($activePage['subtitle']) ?></p><?php endif; ?>
        </div>
      </section>
      <section>
        <div class="wrap">
          <article class="card" style="max-width:860px">
            <div style="white-space:pre-line;font-size:16px;line-height:1.75;color:#1e293b"><?= e($activePage['body']) ?></div>
            <?php if ($activePage['cta_label'] !== '' && $activePage['cta_url'] !== ''): ?>
              <div style="margin-top:22px">
                <a href="<?= e($activePage['cta_url']) ?>" class="btn btn-accent"><?= e($activePage['cta_label']) ?></a>
              </div>
            <?php endif; ?>
          </article>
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
              <a href="#courses" class="btn hero-ghost">Explore Courses</a>
              <?php if ($waHref !== ''): ?><a href="<?= e($waHref) ?>" target="_blank" rel="noopener noreferrer" class="btn hero-ghost">WhatsApp Us</a><?php endif; ?>
            </div>
          </div>
          <div class="stats-card" aria-label="Academy highlights">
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
              <article class="card" style="display:flex;flex-direction:column;justify-content:space-between">
                <div>
                  <span class="tag"><?= e($c['duration']) ?></span>
                  <h3 style="margin:10px 0 4px;font-size:19px;color:var(--p-dark)"><?= e($c['name']) ?></h3>
                  <div style="font-size:13px;color:var(--muted)"><?= e($c['schedule']) ?><?= $c['instructor'] ? ' · ' . e($c['instructor']) : '' ?></div>
                  <p style="font-size:14px;color:#334155;margin:10px 0"><?= e($c['description'] ?: 'Hands-on training with assessments, projects, and completion certificate.') ?></p>
                </div>
                <div>
                  <div class="course-fee"><?= e(fmt_rs($c['default_fee'])) ?></div>
                  <a href="apply.php" class="btn btn-accent btn-sm" style="width:100%;margin-top:6px">Apply for <?= e($c['name']) ?></a>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <?php if (trim((string) ($settings['site_about'] ?? '')) !== '' || $upcomingEvents): ?>
        <section style="background:#fff;border-top:1px solid var(--border);border-bottom:1px solid var(--border)">
          <div class="wrap grid-2">
            <div>
              <h2 style="margin:0 0 10px;color:var(--p-dark);font-size:clamp(22px,3vw,26px)">Why Choose <?= e($settings['name']) ?>?</h2>
              <p style="color:#334155;white-space:pre-line"><?= e(trim((string) ($settings['site_about'] ?? '')) !== '' ? $settings['site_about'] : 'We combine structured curriculum, small interactive batches, modern computer labs, attendance & performance tracking, and serial-verified digital certificates.') ?></p>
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
                <p style="color:var(--muted);font-size:14px">Follow our campus notice board or contact admissions for upcoming batch dates.</p>
              <?php else: foreach ($upcomingEvents as $ev): ?>
                <div style="padding:10px 0;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                  <div><strong><?= e($ev['title']) ?></strong><div style="font-size:13px;color:var(--muted)"><?= e($ev['event_date']) ?> · <?= e($ev['course'] ?: 'All courses') ?></div></div>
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
                $altText = trim($g['title'] . ($g['caption'] !== '' ? ' — ' . $g['caption'] : ''));
              ?>
                <button type="button" class="card gal-card" data-full="<?= e($src) ?>" data-cap="<?= e($altText) ?>" aria-label="View larger image: <?= e($g['title']) ?>">
                  <img src="<?= e($src) ?>" alt="<?= e($altText) ?>" width="400" height="240" loading="lazy" decoding="async">
                  <div class="gal-meta">
                    <div style="font-weight:700;font-size:14.5px"><?= e($g['title']) ?></div>
                    <?php if ($g['caption'] !== ''): ?><div style="font-size:13px;color:var(--muted)"><?= e($g['caption']) ?></div><?php endif; ?>
                  </div>
                </button>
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
              <?php foreach ($testimonials as $tm):
                $rating = max(1, min(5, (int) $tm['rating']));
              ?>
                <article class="card">
                  <div class="stars" aria-label="<?= e($rating) ?> out of 5 stars"><?= str_repeat('★', $rating) ?></div>
                  <p style="font-style:italic;color:#334155;margin:10px 0 14px">"<?= e($tm['quote']) ?>"</p>
                  <div style="font-weight:800;font-size:14.5px"><?= e($tm['student_name']) ?></div>
                  <div style="font-size:13px;color:var(--muted)"><?= e($tm['course']) ?></div>
                </article>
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
                <summary>
                  <span><?= e($f['question']) ?></span>
                  <span class="tag"><?= e($f['category']) ?></span>
                </summary>
                <p><?= e($f['answer']) ?></p>
              </details>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <section id="contact" style="background:#fff;border-top:1px solid var(--border)">
        <div class="wrap grid-2">
          <div>
            <h2 style="margin:0 0 8px;color:var(--p-dark);font-size:clamp(22px,3vw,26px)">Get in Touch</h2>
            <p style="color:var(--muted);margin:0 0 18px">Have questions about fees, timings, or custom batches? Send us a message.</p>
            <div class="card" style="background:var(--bg)">
              <p style="margin:0 0 8px"><strong>Campus:</strong> <?= e($settings['address']) ?></p>
              <p style="margin:0 0 8px"><strong>Phone:</strong> <?= e($settings['mobile']) ?></p>
              <p style="margin:0 0 8px"><strong>Email:</strong> <?= e($settings['email']) ?></p>
              <p style="margin:0 0 14px"><strong>Hours:</strong> <?= e($hours) ?></p>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <?php if ($waHref !== ''): ?><a href="<?= e($waHref) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-accent btn-sm">WhatsApp Chat</a><?php endif; ?>
                <?php if ($mapUrl !== ''): ?><a href="<?= e($mapUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm">Open Map</a><?php endif; ?>
                <?php if ($fbUrl !== ''): ?><a href="<?= e($fbUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm">Facebook</a><?php endif; ?>
              </div>
            </div>
          </div>
          <div class="card">
            <h3 style="margin:0 0 12px;color:var(--p-dark)">Send a Message</h3>
            <?php if ($contactOk !== ''): ?><div class="flash-ok" role="status"><?= e($contactOk) ?></div><?php endif; ?>
            <?php if ($contactErr !== ''): ?><div class="flash-err" role="alert"><?= e($contactErr) ?></div><?php endif; ?>
            <form method="post" action="website.php#contact" class="form-grid">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="public_contact">
              <label>Your Name *<input type="text" name="name" autocomplete="name" required></label>
              <label>Phone / WhatsApp<input type="tel" name="phone" autocomplete="tel" placeholder="0300-0000000"></label>
              <label>Email<input type="email" name="email" autocomplete="email"></label>
              <label>Subject<input type="text" name="subject" placeholder="Course Info / Fee Details"></label>
              <label class="full">Message *<textarea name="message" rows="3" required></textarea></label>
              <div class="full"><button type="submit" class="btn btn-dark" style="width:100%">Send Message</button></div>
            </form>
          </div>
        </div>
      </section>
    <?php endif; ?>
  </main>

  <footer>
    <div class="wrap">
      <div class="foot-grid">
        <div>
          <strong style="font-size:17px;color:#fff"><?= e($settings['name']) ?></strong>
          <p style="font-size:13.5px;margin:8px 0 0;color:#cbd5e1"><?= e($settings['tagline']) ?><br><?= e($settings['address']) ?></p>
        </div>
        <div style="font-size:14px">
          <strong style="color:#fff;display:block;margin-bottom:4px">Quick Links</strong>
          <div><a href="apply.php">Online Admission Form</a></div>
          <div><a href="verify.php">Verify Certificate</a></div>
          <div><a href="kiosk.php">Campus Kiosk TV</a></div>
        </div>
        <div style="font-size:14px">
          <strong style="color:#fff;display:block;margin-bottom:4px">Portals</strong>
          <div><a href="index.php?login=cms">Student &amp; Teacher CMS Login</a></div>
          <div><a href="kiosk.php?mode=checkin">Attendance Kiosk</a></div>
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

  <div class="lb" id="lb" role="dialog" aria-modal="true" aria-labelledby="lbCap">
    <button type="button" class="lb-close" id="lbClose" aria-label="Close image preview">&times;</button>
    <img id="lbImg" src="" alt="">
    <div class="lb-cap" id="lbCap"></div>
  </div>
  <script>
    (function(){
      var btn=document.getElementById('menuToggle'),nav=document.getElementById('mainNav');
      if(btn&&nav){
        btn.addEventListener('click',function(){
          var open=nav.classList.toggle('open');
          btn.setAttribute('aria-expanded',open?'true':'false');
        });
        nav.querySelectorAll('a').forEach(function(a){
          a.addEventListener('click',function(){
            nav.classList.remove('open');
            btn.setAttribute('aria-expanded','false');
          });
        });
      }
      var lb=document.getElementById('lb'),im=document.getElementById('lbImg'),cap=document.getElementById('lbCap'),cls=document.getElementById('lbClose'),lastTrigger=null;
      function closeLb(){
        if(!lb||!lb.classList.contains('open'))return;
        lb.classList.remove('open');
        im.removeAttribute('src');
        if(lastTrigger){lastTrigger.focus();lastTrigger=null;}
      }
      document.querySelectorAll('.gal-card[data-full]').forEach(function(el){
        el.addEventListener('click',function(){
          lastTrigger=el;
          var text=el.getAttribute('data-cap')||'Gallery image';
          im.src=el.getAttribute('data-full');
          im.alt=text;
          cap.textContent=text;
          lb.classList.add('open');
          cls.focus();
        });
      });
      if(cls)cls.addEventListener('click',closeLb);
      if(lb)lb.addEventListener('click',function(e){if(e.target===lb)closeLb();});
      document.addEventListener('keydown',function(e){
        if(e.key==='Escape'){
          closeLb();
          if(nav&&nav.classList.contains('open')){nav.classList.remove('open');btn.setAttribute('aria-expanded','false');btn.focus();}
        }
      });
    })();
  </script>
</body>
</html>
