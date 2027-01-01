<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
ensure_schema();

$base = site_base_url();
if ($base === '') {
    $base = 'https://[domain]';
}
$today = today_iso();

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$urls = [
    ['loc' => $base . '/', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '1.0'],
    ['loc' => $base . '/apply.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.9'],
    ['loc' => $base . '/verify.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.6'],
];

$pages = db()->query('SELECT slug, updated_at FROM cms_pages WHERE published = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
foreach ($pages as $pg) {
    $slug = rawurlencode((string) $pg['slug']);
    $mod = substr((string) ($pg['updated_at'] ?? $today), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $mod)) {
        $mod = $today;
    }
    $urls[] = [
        'loc' => $base . '/website.php?page=' . $slug,
        'lastmod' => $mod,
        'changefreq' => 'monthly',
        'priority' => '0.8',
    ];
}

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</loc>\n";
    echo '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</lastmod>\n";
    echo '    <changefreq>' . htmlspecialchars($u['changefreq'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</changefreq>\n";
    echo '    <priority>' . htmlspecialchars($u['priority'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . "</priority>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
