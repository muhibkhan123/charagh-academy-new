<?php
declare(strict_types=1);

function render_cms(array $user): void
{
    $pdo = db();
    $settings = get_settings();
    $canWrite = has_perm($user, 'noticesWrite');
    $canInq = has_perm($user, 'inquiriesWrite');
    $sub = preg_replace('/[^a-z]/', '', (string) ($_GET['sub'] ?? 'site'));
    if (!in_array($sub, ['site', 'pages', 'testimonials', 'gallery', 'faqs', 'messages'], true)) {
        $sub = 'site';
    }
    $editId = (int) ($_GET['edit'] ?? 0);

    $cntPages = (int) $pdo->query('SELECT COUNT(*) FROM cms_pages WHERE published = 1')->fetchColumn();
    $cntTest = (int) $pdo->query('SELECT COUNT(*) FROM cms_testimonials WHERE approved = 1')->fetchColumn();
    $cntGal = (int) $pdo->query('SELECT COUNT(*) FROM cms_gallery WHERE published = 1')->fetchColumn();
    $cntFaq = (int) $pdo->query('SELECT COUNT(*) FROM cms_faqs WHERE published = 1')->fetchColumn();
    $cntNewMsg = (int) $pdo->query("SELECT COUNT(*) FROM cms_messages WHERE status = 'New'")->fetchColumn();
    $sitePublished = ($settings['site_published'] ?? '1') === '1';
    ?>
    <div class="page-head">
      <div>
        <h1>Public Website CMS</h1>
        <p class="muted">Manage hero content, custom pages, photo gallery, testimonials, FAQs &amp; contact inbox for <code>website.php</code></p>
      </div>
      <div class="head-actions">
        <a href="website.php" target="_blank" rel="noopener" class="btn btn-gold">Open Live Website</a>
        <a href="index.php?tab=kiosk_mgr" class="btn btn-outline">Kiosk Manager</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card">
        <div class="kpi-label">Website Status</div>
        <div class="kpi-value <?= $sitePublished ? 'text-green' : 'text-amber' ?>"><?= $sitePublished ? 'Live' : 'Draft' ?></div>
      </div>
      <div class="card kpi-card"><div class="kpi-label">Published Pages</div><div class="kpi-value"><?= e($cntPages) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Gallery Photos</div><div class="kpi-value"><?= e($cntGal) ?></div></div>
      <div class="card kpi-card"><div class="kpi-label">Testimonials / FAQs</div><div class="kpi-value"><?= e($cntTest) ?> / <?= e($cntFaq) ?></div></div>
      <div class="card kpi-card">
        <div class="kpi-label">Unread Messages</div>
        <div class="kpi-value <?= $cntNewMsg > 0 ? 'text-red' : 'muted' ?>"><?= e($cntNewMsg) ?></div>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=cms&sub=site" class="<?= $sub === 'site' ? 'active' : '' ?>">Site Setup &amp; Hero</a>
      <a href="index.php?tab=cms&sub=pages" class="<?= $sub === 'pages' ? 'active' : '' ?>">Pages (<?= e($cntPages) ?>)</a>
      <a href="index.php?tab=cms&sub=testimonials" class="<?= $sub === 'testimonials' ? 'active' : '' ?>">Testimonials</a>
      <a href="index.php?tab=cms&sub=gallery" class="<?= $sub === 'gallery' ? 'active' : '' ?>">Gallery (<?= e($cntGal) ?>)</a>
      <a href="index.php?tab=cms&sub=faqs" class="<?= $sub === 'faqs' ? 'active' : '' ?>">FAQs</a>
      <a href="index.php?tab=cms&sub=messages" class="<?= $sub === 'messages' ? 'active' : '' ?>">
        Inbox<?php if ($cntNewMsg > 0): ?> <span class="tag tag-red"><?= e($cntNewMsg) ?></span><?php endif; ?>
      </a>
    </div>

    <?php if ($sub === 'site'): ?>
      <div class="card">
        <div class="row-between" style="margin-bottom:14px;flex-wrap:wrap;gap:8px">
          <div>
            <h2 style="margin:0">Homepage &amp; Branding Configuration</h2>
            <p class="muted sm" style="margin:4px 0 0">Changes reflect immediately on the public Academy Website.</p>
          </div>
          <span class="tag <?= $sitePublished ? 'tag-green' : 'tag-amber' ?>"><?= $sitePublished ? 'Published Live' : 'Maintenance Mode' ?></span>
        </div>
        <form method="post" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_cms_settings">

          <div class="form-grid">
            <label>Hero Headline
              <input type="text" name="site_hero_title" value="<?= e($settings['site_hero_title'] ?? '') ?>" placeholder="Build Your Future in English & IT" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label>Hero CTA Button Text
              <input type="text" name="site_hero_cta" value="<?= e($settings['site_hero_cta'] ?? '') ?>" placeholder="Apply Online Now" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label class="full">Hero Subtitle
              <input type="text" name="site_hero_subtitle" value="<?= e($settings['site_hero_subtitle'] ?? '') ?>" placeholder="Practical training, experienced instructors, and verified certification." <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label class="full">Top Announcement Banner (leave empty to hide)
              <input type="text" name="site_announcement" value="<?= e($settings['site_announcement'] ?? '') ?>" placeholder="Admissions Open for New Session — Limited Seats Available!" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label class="full">About Academy Text
              <textarea name="site_about" rows="4" placeholder="Write a concise introduction about the academy..." <?= $canWrite ? '' : 'disabled' ?>><?= e($settings['site_about'] ?? '') ?></textarea>
            </label>

            <label>Stat: Students Trained
              <input type="text" name="site_stats_students" value="<?= e($settings['site_stats_students'] ?? '1,200+') ?>" placeholder="1,200+" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label>Stat: Courses Offered
              <input type="text" name="site_stats_courses" value="<?= e($settings['site_stats_courses'] ?? '10+') ?>" placeholder="10+" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label>Stat: Success / Placement Rate
              <input type="text" name="site_stats_rate" value="<?= e($settings['site_stats_rate'] ?? '96%') ?>" placeholder="96%" <?= $canWrite ? '' : 'disabled' ?>>
            </label>

            <label>Office / Campus Hours
              <input type="text" name="site_hours" value="<?= e($settings['site_hours'] ?? '') ?>" placeholder="Mon – Sat · 8:30 AM – 8:00 PM" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label>WhatsApp Number (with country code)
              <input type="text" name="site_whatsapp" value="<?= e($settings['site_whatsapp'] ?? '') ?>" placeholder="923001234567" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label>Facebook Page URL (https://)
              <input type="url" name="site_facebook" value="<?= e($settings['site_facebook'] ?? '') ?>" placeholder="https://facebook.com/yourpage" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label class="full">Google Maps Link URL (https://)
              <input type="url" name="site_map_url" value="<?= e($settings['site_map_url'] ?? '') ?>" placeholder="https://maps.google.com/?q=..." <?= $canWrite ? '' : 'disabled' ?>>
            </label>

            <label>Website Color Theme
              <select name="site_theme" <?= $canWrite ? '' : 'disabled' ?>>
                <?php $curTheme = $settings['site_theme'] ?? 'navy'; ?>
                <option value="navy" <?= $curTheme === 'navy' ? 'selected' : '' ?>>Royal Navy &amp; Gold</option>
                <option value="emerald" <?= $curTheme === 'emerald' ? 'selected' : '' ?>>Academic Emerald &amp; Gold</option>
                <option value="charcoal" <?= $curTheme === 'charcoal' ? 'selected' : '' ?>>Modern Charcoal &amp; Gold</option>
              </select>
            </label>
            <label class="radio-opt" style="align-self:end;padding-bottom:8px">
              <input type="checkbox" name="site_published" value="1" <?= $sitePublished ? 'checked' : '' ?> <?= $canWrite ? '' : 'disabled' ?>>
              <span>Publish public website (uncheck for maintenance mode)</span>
            </label>
          </div>

          <?php if ($canWrite): ?>
            <div class="row-end">
              <a href="website.php" target="_blank" rel="noopener" class="btn btn-outline">Preview Website</a>
              <button type="submit" class="btn btn-primary">Save Website Settings</button>
            </div>
          <?php else: ?>
            <p class="muted sm">Read-only access. Notice/CMS write permission is required to save changes.</p>
          <?php endif; ?>
        </form>
      </div>

    <?php elseif ($sub === 'pages'):
      $pages = $pdo->query('SELECT * FROM cms_pages ORDER BY sort_order ASC, id DESC')->fetchAll();
      $editPage = null;
      if ($editId > 0) {
          foreach ($pages as $p) {
              if ((int) $p['id'] === $editId) { $editPage = $p; break; }
          }
      }
      ?>
      <?php if ($canWrite): ?>
        <details class="card collapsible" <?= $editPage || empty($pages) ? 'open' : '' ?>>
          <summary><?= $editPage ? 'Edit Page: ' . e($editPage['title']) : '+ Create Custom CMS Page' ?></summary>
          <form method="post" class="stack" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_cms_page">
            <input type="hidden" name="id" value="<?= e($editPage['id'] ?? 0) ?>">
            <div class="form-grid">
              <label>Page Title *
                <input type="text" name="title" required value="<?= e($editPage['title'] ?? '') ?>" placeholder="About Our Academy">
              </label>
              <label>URL Slug (auto-generated if blank)
                <input type="text" name="slug" value="<?= e($editPage['slug'] ?? '') ?>" placeholder="about-us">
              </label>
              <label class="full">Subtitle
                <input type="text" name="subtitle" value="<?= e($editPage['subtitle'] ?? '') ?>" placeholder="Short intro shown beneath the title">
              </label>
              <label class="full">Page Content * (blank lines create paragraphs)
                <textarea name="body" rows="6" required placeholder="Write the full page content here..."><?= e($editPage['body'] ?? '') ?></textarea>
              </label>
              <label>CTA Button Label (optional)
                <input type="text" name="cta_label" value="<?= e($editPage['cta_label'] ?? '') ?>" placeholder="Apply Online">
              </label>
              <label>CTA Link (https:// or apply.php)
                <input type="text" name="cta_url" value="<?= e($editPage['cta_url'] ?? '') ?>" placeholder="apply.php">
              </label>
              <label class="full">SEO Meta Description
                <input type="text" name="meta_description" maxlength="260" value="<?= e($editPage['meta_description'] ?? '') ?>" placeholder="Concise summary for search engines">
              </label>
              <label>Sort Order
                <input type="number" name="sort_order" value="<?= e($editPage['sort_order'] ?? 0) ?>">
              </label>
              <label class="radio-opt" style="align-self:end;padding-bottom:8px">
                <input type="checkbox" name="published" value="1" <?= !isset($editPage['published']) || (int) $editPage['published'] === 1 ? 'checked' : '' ?>>
                <span>Published (top 3 published pages appear in navbar)</span>
              </label>
            </div>
            <div class="row-end">
              <?php if ($editPage): ?><a href="index.php?tab=cms&sub=pages" class="btn btn-outline">Cancel Edit</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editPage ? 'Update Page' : 'Create Page' ?></button>
            </div>
          </form>
        </details>
      <?php endif; ?>

      <div class="card">
        <h2 style="margin:0 0 12px">Custom Pages</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr><th>Title</th><th>Slug</th><th>Order</th><th>Status</th><th>Updated</th><th>Actions</th></tr>
            </thead>
            <tbody>
              <?php if (!$pages): ?>
                <tr><td colspan="6" class="muted center">No custom pages created yet.</td></tr>
              <?php endif; ?>
              <?php foreach ($pages as $p): ?>
                <tr>
                  <td>
                    <strong><?= e($p['title']) ?></strong>
                    <?php if (!empty($p['subtitle'])): ?><div class="muted xs"><?= e($p['subtitle']) ?></div><?php endif; ?>
                  </td>
                  <td class="mono xs">website.php?page=<?= e($p['slug']) ?></td>
                  <td><?= e($p['sort_order']) ?></td>
                  <td><span class="tag <?= (int) $p['published'] === 1 ? 'tag-green' : 'tag-slate' ?>"><?= (int) $p['published'] === 1 ? 'Published' : 'Draft' ?></span></td>
                  <td class="xs muted"><?= e($p['updated_at']) ?></td>
                  <td>
                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                      <a href="website.php?page=<?= e($p['slug']) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-outline">Preview</a>
                      <?php if ($canWrite): ?>
                        <a href="index.php?tab=cms&sub=pages&edit=<?= e($p['id']) ?>" class="btn btn-xs btn-gold">Edit</a>
                        <form method="post" data-confirm="Delete page &quot;<?= e($p['title']) ?>&quot;?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_cms_page">
                          <input type="hidden" name="id" value="<?= e($p['id']) ?>">
                          <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($sub === 'testimonials'):
      $rows = $pdo->query('SELECT * FROM cms_testimonials ORDER BY sort_order ASC, id DESC')->fetchAll();
      $editRow = null;
      if ($editId > 0) {
          foreach ($rows as $r) {
              if ((int) $r['id'] === $editId) { $editRow = $r; break; }
          }
      }
      ?>
      <?php if ($canWrite): ?>
        <details class="card collapsible" <?= $editRow || empty($rows) ? 'open' : '' ?>>
          <summary><?= $editRow ? 'Edit Testimonial: ' . e($editRow['student_name']) : '+ Add Student Testimonial' ?></summary>
          <form method="post" class="stack" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_cms_testimonial">
            <input type="hidden" name="id" value="<?= e($editRow['id'] ?? 0) ?>">
            <div class="form-grid">
              <label>Student Name *
                <input type="text" name="student_name" required value="<?= e($editRow['student_name'] ?? '') ?>">
              </label>
              <label>Course Completed
                <input type="text" name="course" value="<?= e($editRow['course'] ?? '') ?>" placeholder="English Language">
              </label>
              <label>Star Rating (1–5)
                <select name="rating">
                  <?php $curRate = (int) ($editRow['rating'] ?? 5); ?>
                  <?php for ($s = 5; $s >= 1; $s--): ?>
                    <option value="<?= $s ?>" <?= $curRate === $s ? 'selected' : '' ?>><?= $s ?> Star<?= $s > 1 ? 's' : '' ?></option>
                  <?php endfor; ?>
                </select>
              </label>
              <label>Sort Order
                <input type="number" name="sort_order" value="<?= e($editRow['sort_order'] ?? 0) ?>">
              </label>
              <label class="full">Student Quote *
                <textarea name="quote" rows="3" required placeholder="What did the student love about the academy?"><?= e($editRow['quote'] ?? '') ?></textarea>
              </label>
              <label class="radio-opt">
                <input type="checkbox" name="approved" value="1" <?= !isset($editRow['approved']) || (int) $editRow['approved'] === 1 ? 'checked' : '' ?>>
                <span>Approved &amp; visible on public website</span>
              </label>
            </div>
            <div class="row-end">
              <?php if ($editRow): ?><a href="index.php?tab=cms&sub=testimonials" class="btn btn-outline">Cancel Edit</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editRow ? 'Update Testimonial' : 'Add Testimonial' ?></button>
            </div>
          </form>
        </details>
      <?php endif; ?>

      <div class="card">
        <h2 style="margin:0 0 12px">Testimonials</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr><th>Student</th><th>Course</th><th>Rating</th><th>Quote</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
              <?php if (!$rows): ?>
                <tr><td colspan="6" class="muted center">No testimonials yet.</td></tr>
              <?php endif; ?>
              <?php foreach ($rows as $r):
                $stars = str_repeat('★', max(1, min(5, (int) $r['rating']))) . str_repeat('☆', max(0, 5 - max(1, min(5, (int) $r['rating']))));
              ?>
                <tr>
                  <td><strong><?= e($r['student_name']) ?></strong><div class="xs muted"><?= e($r['created_date']) ?></div></td>
                  <td><?= e($r['course'] ?: '—') ?></td>
                  <td style="color:#d97706;letter-spacing:1px"><?= e($stars) ?></td>
                  <td class="sm" style="max-width:340px"><?= e($r['quote']) ?></td>
                  <td><span class="tag <?= (int) $r['approved'] === 1 ? 'tag-green' : 'tag-amber' ?>"><?= (int) $r['approved'] === 1 ? 'Approved' : 'Hidden' ?></span></td>
                  <td>
                    <?php if ($canWrite): ?>
                      <div style="display:flex;gap:6px;flex-wrap:wrap">
                        <form method="post">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_testimonial_approved">
                          <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                          <button type="submit" class="btn btn-xs btn-outline"><?= (int) $r['approved'] === 1 ? 'Hide' : 'Approve' ?></button>
                        </form>
                        <a href="index.php?tab=cms&sub=testimonials&edit=<?= e($r['id']) ?>" class="btn btn-xs btn-gold">Edit</a>
                        <form method="post" data-confirm="Delete this testimonial?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_cms_testimonial">
                          <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                          <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                        </form>
                      </div>
                    <?php else: ?>—<?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($sub === 'gallery'):
      $photos = $pdo->query('SELECT * FROM cms_gallery ORDER BY sort_order ASC, id DESC')->fetchAll();
      ?>
      <?php if ($canWrite): ?>
        <details class="card collapsible" open>
          <summary>+ Upload Photo or Add External Image</summary>
          <form method="post" enctype="multipart/form-data" class="stack" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_cms_gallery">
            <div class="form-grid">
              <label>Photo Title *
                <input type="text" name="title" required placeholder="Computer Lab Session">
              </label>
              <label>Category
                <select name="category">
                  <option value="Campus">Campus</option>
                  <option value="Classes">Classes</option>
                  <option value="Computer Lab">Computer Lab</option>
                  <option value="Events">Events</option>
                  <option value="Ceremony">Ceremony</option>
                </select>
              </label>
              <label>Upload Image (JPG / PNG / WebP, max 3 MB)
                <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp">
              </label>
              <label>OR External HTTPS Image URL
                <input type="url" name="image_url" placeholder="https://...">
              </label>
              <label class="full">Caption (optional)
                <input type="text" name="caption" placeholder="Short description shown in lightbox">
              </label>
              <label>Sort Order
                <input type="number" name="sort_order" value="0">
              </label>
              <label class="radio-opt" style="align-self:end;padding-bottom:8px">
                <input type="checkbox" name="published" value="1" checked>
                <span>Show on public website gallery</span>
              </label>
            </div>
            <div class="row-end">
              <button type="submit" class="btn btn-primary">Add to Gallery</button>
            </div>
          </form>
        </details>
      <?php endif; ?>

      <div class="card">
        <h2 style="margin:0 0 12px">Campus Gallery (<?= e(count($photos)) ?>)</h2>
        <?php if (!$photos): ?>
          <p class="muted sm">No gallery images added yet. Upload a campus photo or paste an HTTPS URL above.</p>
        <?php else: ?>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px">
            <?php foreach ($photos as $g):
              $src = safe_gallery_path((string) $g['image_path']);
            ?>
              <div class="card" style="padding:10px;display:flex;flex-direction:column;gap:8px;margin:0">
                <?php if ($src !== ''): ?>
                  <img src="<?= e($src) ?>" alt="<?= e($g['title']) ?>" style="width:100%;height:140px;object-fit:cover;border-radius:8px;background:#e2e8f0">
                <?php else: ?>
                  <div class="muted xs center" style="height:140px;display:flex;align-items:center;justify-content:center;background:#f1f5f9;border-radius:8px">Invalid Image</div>
                <?php endif; ?>
                <div>
                  <div style="font-weight:700;font-size:13px"><?= e($g['title']) ?></div>
                  <div class="xs muted"><?= e($g['category']) ?> · Order <?= e($g['sort_order']) ?></div>
                  <?php if (!empty($g['caption'])): ?><div class="xs muted" style="margin-top:2px"><?= e($g['caption']) ?></div><?php endif; ?>
                </div>
                <div class="row-between" style="margin-top:auto">
                  <span class="tag <?= (int) $g['published'] === 1 ? 'tag-green' : 'tag-slate' ?>"><?= (int) $g['published'] === 1 ? 'Live' : 'Hidden' ?></span>
                  <?php if ($canWrite): ?>
                    <div style="display:flex;gap:4px">
                      <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_gallery_published">
                        <input type="hidden" name="id" value="<?= e($g['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-outline"><?= (int) $g['published'] === 1 ? 'Hide' : 'Show' ?></button>
                      </form>
                      <form method="post" data-confirm="Delete this gallery photo?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_cms_gallery">
                        <input type="hidden" name="id" value="<?= e($g['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-danger">Del</button>
                      </form>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    <?php elseif ($sub === 'faqs'):
      $faqs = $pdo->query('SELECT * FROM cms_faqs ORDER BY sort_order ASC, id DESC')->fetchAll();
      $editFaq = null;
      if ($editId > 0) {
          foreach ($faqs as $fq) {
              if ((int) $fq['id'] === $editId) { $editFaq = $fq; break; }
          }
      }
      ?>
      <?php if ($canWrite): ?>
        <details class="card collapsible" <?= $editFaq || empty($faqs) ? 'open' : '' ?>>
          <summary><?= $editFaq ? 'Edit FAQ' : '+ Add Frequently Asked Question' ?></summary>
          <form method="post" class="stack" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_cms_faq">
            <input type="hidden" name="id" value="<?= e($editFaq['id'] ?? 0) ?>">
            <div class="form-grid">
              <label class="full">Question *
                <input type="text" name="question" required value="<?= e($editFaq['question'] ?? '') ?>" placeholder="What are the class timings and batch options?">
              </label>
              <label class="full">Answer *
                <textarea name="answer" rows="3" required placeholder="Provide a clear, helpful answer..."><?= e($editFaq['answer'] ?? '') ?></textarea>
              </label>
              <label>Category
                <select name="category">
                  <?php $fCat = $editFaq['category'] ?? 'General'; ?>
                  <?php foreach (['General', 'Admissions', 'Fees', 'Courses', 'Certificates', 'Timings'] as $c): ?>
                    <option value="<?= e($c) ?>" <?= $fCat === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label>Sort Order
                <input type="number" name="sort_order" value="<?= e($editFaq['sort_order'] ?? 0) ?>">
              </label>
              <label class="radio-opt">
                <input type="checkbox" name="published" value="1" <?= !isset($editFaq['published']) || (int) $editFaq['published'] === 1 ? 'checked' : '' ?>>
                <span>Published on website</span>
              </label>
            </div>
            <div class="row-end">
              <?php if ($editFaq): ?><a href="index.php?tab=cms&sub=faqs" class="btn btn-outline">Cancel Edit</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editFaq ? 'Update FAQ' : 'Add FAQ' ?></button>
            </div>
          </form>
        </details>
      <?php endif; ?>

      <div class="card">
        <h2 style="margin:0 0 12px">FAQs</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr><th>Category</th><th>Question &amp; Answer</th><th>Order</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
              <?php if (!$faqs): ?>
                <tr><td colspan="5" class="muted center">No FAQs added yet.</td></tr>
              <?php endif; ?>
              <?php foreach ($faqs as $fq): ?>
                <tr>
                  <td><span class="tag tag-navy"><?= e($fq['category']) ?></span></td>
                  <td style="max-width:420px">
                    <strong><?= e($fq['question']) ?></strong>
                    <div class="muted xs" style="margin-top:3px"><?= e($fq['answer']) ?></div>
                  </td>
                  <td><?= e($fq['sort_order']) ?></td>
                  <td><span class="tag <?= (int) $fq['published'] === 1 ? 'tag-green' : 'tag-slate' ?>"><?= (int) $fq['published'] === 1 ? 'Published' : 'Draft' ?></span></td>
                  <td>
                    <?php if ($canWrite): ?>
                      <div style="display:flex;gap:6px">
                        <a href="index.php?tab=cms&sub=faqs&edit=<?= e($fq['id']) ?>" class="btn btn-xs btn-gold">Edit</a>
                        <form method="post" data-confirm="Delete this FAQ?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_cms_faq">
                          <input type="hidden" name="id" value="<?= e($fq['id']) ?>">
                          <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                        </form>
                      </div>
                    <?php else: ?>—<?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($sub === 'messages'):
      $stFilter = trim((string) ($_GET['status'] ?? ''));
      if ($stFilter !== '' && in_array($stFilter, ['New', 'Read', 'Replied'], true)) {
          $ms = $pdo->prepare('SELECT * FROM cms_messages WHERE status = ? ORDER BY id DESC');
          $ms->execute([$stFilter]);
          $msgs = $ms->fetchAll();
      } else {
          $msgs = $pdo->query('SELECT * FROM cms_messages ORDER BY id DESC')->fetchAll();
      }
      ?>
      <div class="card">
        <div class="row-between" style="margin-bottom:12px;flex-wrap:wrap;gap:8px">
          <h2 style="margin:0">Website Contact Messages</h2>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <?php foreach (['' => 'All', 'New' => 'New', 'Read' => 'Read', 'Replied' => 'Replied'] as $sv => $sl): ?>
              <a href="index.php?tab=cms&sub=messages<?= $sv !== '' ? '&status=' . e($sv) : '' ?>" class="btn btn-xs <?= $stFilter === $sv ? 'btn-primary' : 'btn-outline' ?>"><?= e($sl) ?></a>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr><th>Sender</th><th>Subject &amp; Message</th><th>Received</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
              <?php if (!$msgs): ?>
                <tr><td colspan="5" class="muted center">No website contact messages found.</td></tr>
              <?php endif; ?>
              <?php foreach ($msgs as $m):
                $tagCls = $m['status'] === 'New' ? 'tag-red' : ($m['status'] === 'Replied' ? 'tag-green' : 'tag-slate');
                $waDigits = preg_replace('/\D+/', '', (string) $m['phone']);
                if (str_starts_with($waDigits, '0') && strlen($waDigits) === 11) {
                    $waDigits = '92' . substr($waDigits, 1);
                }
                $waText = rawurlencode('Assalam-o-Alaikum ' . $m['name'] . ', regarding your message on our website:');
              ?>
                <tr>
                  <td>
                    <strong><?= e($m['name']) ?></strong>
                    <?php if (!empty($m['phone'])): ?><div class="xs mono"><?= e($m['phone']) ?></div><?php endif; ?>
                    <?php if (!empty($m['email'])): ?><div class="xs muted"><?= e($m['email']) ?></div><?php endif; ?>
                  </td>
                  <td style="max-width:380px">
                    <?php if (!empty($m['subject'])): ?><strong><?= e($m['subject']) ?></strong><br><?php endif; ?>
                    <span class="sm"><?= nl2br(e($m['message'])) ?></span>
                  </td>
                  <td class="xs muted"><?= e($m['created_at']) ?></td>
                  <td><span class="tag <?= $tagCls ?>"><?= e($m['status']) ?></span></td>
                  <td>
                    <div style="display:flex;gap:5px;flex-wrap:wrap">
                      <?php if ($waDigits !== ''): ?>
                        <a href="https://wa.me/<?= e($waDigits) ?>?text=<?= e($waText) ?>" target="_blank" rel="noopener" class="btn btn-xs btn-gold">WA</a>
                      <?php endif; ?>
                      <?php if ($canWrite && $m['status'] === 'New'): ?>
                        <form method="post">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="mark_cms_message">
                          <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                          <input type="hidden" name="status" value="Read">
                          <button type="submit" class="btn btn-xs btn-outline">Mark Read</button>
                        </form>
                      <?php endif; ?>
                      <?php if ($canWrite && $m['status'] !== 'Replied'): ?>
                        <form method="post">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="mark_cms_message">
                          <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                          <input type="hidden" name="status" value="Replied">
                          <button type="submit" class="btn btn-xs btn-outline">Replied</button>
                        </form>
                      <?php endif; ?>
                      <?php if ($canInq): ?>
                        <form method="post" data-confirm="Convert this message into an Admissions CRM inquiry?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="convert_cms_message_to_inquiry">
                          <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                          <button type="submit" class="btn btn-xs btn-primary">To Inquiry</button>
                        </form>
                      <?php endif; ?>
                      <?php if ($canWrite): ?>
                        <form method="post" data-confirm="Delete this message permanently?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_cms_message">
                          <input type="hidden" name="id" value="<?= e($m['id']) ?>">
                          <button type="submit" class="btn btn-xs btn-danger">Del</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
    <?php
}

function render_kiosk_mgr(array $user): void
{
    $pdo = db();
    $settings = get_settings();
    $canWrite = has_perm($user, 'noticesWrite');
    $sub = preg_replace('/[^a-z]/', '', (string) ($_GET['sub'] ?? 'slides'));
    if (!in_array($sub, ['slides', 'settings'], true)) {
        $sub = 'slides';
    }
    $editId = (int) ($_GET['edit'] ?? 0);

    $slides = $pdo->query('SELECT * FROM kiosk_slides ORDER BY sort_order ASC, id DESC')->fetchAll();
    $activeSlides = 0;
    $today = today_iso();
    foreach ($slides as $sl) {
        if ((int) $sl['active'] !== 1) continue;
        if ($sl['start_date'] !== '' && $sl['start_date'] > $today) continue;
        if ($sl['end_date'] !== '' && $sl['end_date'] < $today) continue;
        $activeSlides++;
    }
    $kioskEnabled = ($settings['kiosk_enabled'] ?? '1') === '1';
    $checkinEnabled = ($settings['kiosk_checkin_enabled'] ?? '1') === '1';
    $pinConfigured = ($settings['kiosk_pin_hash'] ?? '') !== '';
    ?>
    <div class="page-head">
      <div>
        <h1>Campus Kiosk Manager</h1>
        <p class="muted">Control lobby TV digital signage slides, ticker alerts &amp; student self check-in terminal</p>
      </div>
      <div class="head-actions">
        <a href="kiosk.php" target="_blank" rel="noopener" class="btn btn-gold">Launch TV Signage</a>
        <a href="kiosk.php?mode=checkin" target="_blank" rel="noopener" class="btn btn-primary">Launch Check-In Terminal</a>
      </div>
    </div>

    <div class="kpi-grid">
      <div class="card kpi-card">
        <div class="kpi-label">TV Signage</div>
        <div class="kpi-value <?= $kioskEnabled ? 'text-green' : 'text-red' ?>"><?= $kioskEnabled ? 'Enabled' : 'Disabled' ?></div>
      </div>
      <div class="card kpi-card">
        <div class="kpi-label">Self Check-In</div>
        <div class="kpi-value <?= $checkinEnabled ? 'text-green' : 'text-amber' ?>"><?= $checkinEnabled ? 'Enabled' : 'Paused' ?></div>
      </div>
      <div class="card kpi-card">
        <div class="kpi-label">Live Slides / Total</div>
        <div class="kpi-value"><?= e($activeSlides) ?> / <?= e(count($slides)) ?></div>
      </div>
      <div class="card kpi-card">
        <div class="kpi-label">Check-In PIN Lock</div>
        <div class="kpi-value <?= $pinConfigured ? 'text-green' : 'text-amber' ?>"><?= $pinConfigured ? 'Protected' : 'Open' ?></div>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=kiosk_mgr&sub=slides" class="<?= $sub === 'slides' ? 'active' : '' ?>">Digital Signage Slides</a>
      <a href="index.php?tab=kiosk_mgr&sub=settings" class="<?= $sub === 'settings' ? 'active' : '' ?>">Terminal Settings &amp; PIN</a>
    </div>

    <?php if ($sub === 'slides'):
      $editSlide = null;
      if ($editId > 0) {
          foreach ($slides as $sl) {
              if ((int) $sl['id'] === $editId) { $editSlide = $sl; break; }
          }
      }
      ?>
      <?php if ($canWrite): ?>
        <details class="card collapsible" <?= $editSlide || empty($slides) ? 'open' : '' ?>>
          <summary><?= $editSlide ? 'Edit Slide: ' . e($editSlide['title']) : '+ Create Kiosk Signage Slide' ?></summary>
          <form method="post" class="stack" style="margin-top:14px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_kiosk_slide">
            <input type="hidden" name="id" value="<?= e($editSlide['id'] ?? 0) ?>">
            <div class="form-grid">
              <label class="full">Slide Headline *
                <input type="text" name="title" required value="<?= e($editSlide['title'] ?? '') ?>" placeholder="Admissions Open — New Batch Starting Monday">
              </label>
              <label class="full">Slide Message / Body *
                <textarea name="body" rows="3" required placeholder="Short, punchy message readable from across the lobby..."><?= e($editSlide['body'] ?? '') ?></textarea>
              </label>
              <label>Slide Type
                <select name="slide_type">
                  <?php $curType = $editSlide['slide_type'] ?? 'Announcement'; ?>
                  <?php foreach (['Announcement', 'Highlight', 'Course', 'Event', 'Quote'] as $st): ?>
                    <option value="<?= e($st) ?>" <?= $curType === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label>Accent Theme
                <select name="accent_color">
                  <?php $curAcc = $editSlide['accent_color'] ?? 'navy'; ?>
                  <option value="navy" <?= $curAcc === 'navy' ? 'selected' : '' ?>>Navy Blue</option>
                  <option value="gold" <?= $curAcc === 'gold' ? 'selected' : '' ?>>Academy Gold</option>
                  <option value="green" <?= $curAcc === 'green' ? 'selected' : '' ?>>Emerald Green</option>
                  <option value="red" <?= $curAcc === 'red' ? 'selected' : '' ?>>Urgent Red</option>
                </select>
              </label>
              <label>Display Duration (seconds, 5–120)
                <input type="number" name="duration_sec" min="5" max="120" value="<?= e($editSlide['duration_sec'] ?? 10) ?>">
              </label>
              <label>Sort Order
                <input type="number" name="sort_order" value="<?= e($editSlide['sort_order'] ?? 0) ?>">
              </label>
              <label>Start Date (optional)
                <input type="date" name="start_date" value="<?= e($editSlide['start_date'] ?? '') ?>">
              </label>
              <label>End Date (optional)
                <input type="date" name="end_date" value="<?= e($editSlide['end_date'] ?? '') ?>">
              </label>
              <label class="radio-opt">
                <input type="checkbox" name="active" value="1" <?= !isset($editSlide['active']) || (int) $editSlide['active'] === 1 ? 'checked' : '' ?>>
                <span>Active in TV slideshow rotation</span>
              </label>
            </div>
            <div class="row-end">
              <?php if ($editSlide): ?><a href="index.php?tab=kiosk_mgr&sub=slides" class="btn btn-outline">Cancel Edit</a><?php endif; ?>
              <button type="submit" class="btn btn-primary"><?= $editSlide ? 'Update Slide' : 'Create Slide' ?></button>
            </div>
          </form>
        </details>
      <?php endif; ?>

      <div class="card">
        <h2 style="margin:0 0 12px">Signage Slide Queue</h2>
        <p class="muted xs" style="margin:-6px 0 12px">Note: <code>kiosk.php</code> automatically mixes active slides below with pinned Notice Board announcements and upcoming Calendar events.</p>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr><th>Slide</th><th>Type / Color</th><th>Duration</th><th>Schedule Window</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
              <?php if (!$slides): ?>
                <tr><td colspan="6" class="muted center">No custom signage slides yet.</td></tr>
              <?php endif; ?>
              <?php foreach ($slides as $sl):
                $accentTag = match ($sl['accent_color']) {
                    'gold' => 'tag-amber',
                    'green' => 'tag-green',
                    'red' => 'tag-red',
                    default => 'tag-navy',
                };
                if ((int) $sl['active'] !== 1) {
                    $statLabel = 'Hidden';
                    $statCls = 'tag-slate';
                } elseif ($sl['start_date'] !== '' && $sl['start_date'] > $today) {
                    $statLabel = 'Scheduled';
                    $statCls = 'tag-amber';
                } elseif ($sl['end_date'] !== '' && $sl['end_date'] < $today) {
                    $statLabel = 'Expired';
                    $statCls = 'tag-red';
                } else {
                    $statLabel = 'Live';
                    $statCls = 'tag-green';
                }
                $win = ($sl['start_date'] !== '' || $sl['end_date'] !== '')
                    ? (($sl['start_date'] ?: 'Any') . ' → ' . ($sl['end_date'] ?: 'No end'))
                    : 'Always';
              ?>
                <tr>
                  <td style="max-width:340px">
                    <strong><?= e($sl['title']) ?></strong>
                    <div class="muted xs" style="margin-top:2px"><?= e($sl['body']) ?></div>
                  </td>
                  <td>
                    <span class="tag <?= $accentTag ?>"><?= e($sl['slide_type']) ?></span>
                    <div class="xs muted" style="margin-top:2px">Order <?= e($sl['sort_order']) ?></div>
                  </td>
                  <td><?= e($sl['duration_sec']) ?>s</td>
                  <td class="xs muted"><?= e($win) ?></td>
                  <td><span class="tag <?= $statCls ?>"><?= e($statLabel) ?></span></td>
                  <td>
                    <?php if ($canWrite): ?>
                      <div style="display:flex;gap:5px;flex-wrap:wrap">
                        <form method="post">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_kiosk_slide">
                          <input type="hidden" name="id" value="<?= e($sl['id']) ?>">
                          <button type="submit" class="btn btn-xs btn-outline"><?= (int) $sl['active'] === 1 ? 'Disable' : 'Enable' ?></button>
                        </form>
                        <a href="index.php?tab=kiosk_mgr&sub=slides&edit=<?= e($sl['id']) ?>" class="btn btn-xs btn-gold">Edit</a>
                        <form method="post" data-confirm="Delete this signage slide?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_kiosk_slide">
                          <input type="hidden" name="id" value="<?= e($sl['id']) ?>">
                          <button type="submit" class="btn btn-xs btn-danger">Del</button>
                        </form>
                      </div>
                    <?php else: ?>—<?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php else: ?>
      <div class="card">
        <h2 style="margin:0 0 12px">Kiosk Display &amp; Self Check-In Settings</h2>
        <form method="post" class="stack">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_kiosk_settings">

          <div class="form-grid">
            <label class="radio-opt">
              <input type="checkbox" name="kiosk_enabled" value="1" <?= $kioskEnabled ? 'checked' : '' ?> <?= $canWrite ? '' : 'disabled' ?>>
              <span>Enable Campus TV Digital Signage (<code>kiosk.php</code>)</span>
            </label>
            <label class="radio-opt">
              <input type="checkbox" name="kiosk_checkin_enabled" value="1" <?= $checkinEnabled ? 'checked' : '' ?> <?= $canWrite ? '' : 'disabled' ?>>
              <span>Enable Student Self Check-In (<code>kiosk.php?mode=checkin</code>)</span>
            </label>

            <label>Display Theme
              <select name="kiosk_theme" <?= $canWrite ? '' : 'disabled' ?>>
                <option value="dark" <?= ($settings['kiosk_theme'] ?? 'dark') === 'dark' ? 'selected' : '' ?>>Dark Lobby TV (High Contrast)</option>
                <option value="light" <?= ($settings['kiosk_theme'] ?? 'dark') === 'light' ? 'selected' : '' ?>>Light Reception Screen</option>
              </select>
            </label>
            <label>Auto-Refresh Interval (seconds, 15–600)
              <input type="number" name="kiosk_refresh_sec" min="15" max="600" value="<?= e($settings['kiosk_refresh_sec'] ?? 60) ?>" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label>Late Arrival Cutoff Time (24h HH:MM)
              <input type="time" name="kiosk_late_time" value="<?= e($settings['kiosk_late_time'] ?? '09:30') ?>" <?= $canWrite ? '' : 'disabled' ?>>
            </label>
            <label>Set / Change Check-In Terminal PIN (min 4 chars)
              <input type="password" name="kiosk_pin" autocomplete="new-password" placeholder="<?= $pinConfigured ? 'PIN active — leave blank to keep' : 'Optional PIN to unlock check-in' ?>" <?= $canWrite ? '' : 'disabled' ?>>
            </label>

            <label class="full">Scrolling Bottom Ticker Text
              <input type="text" name="kiosk_ticker" value="<?= e($settings['kiosk_ticker'] ?? '') ?>" placeholder="Welcome to The Charagh Academy · Keep phones on silent · New batches start every Monday" <?= $canWrite ? '' : 'disabled' ?>>
            </label>

            <?php if ($pinConfigured && $canWrite): ?>
              <label class="radio-opt full">
                <input type="checkbox" name="clear_kiosk_pin" value="1">
                <span>Remove existing Check-In PIN lock (allow open check-in without PIN)</span>
              </label>
            <?php endif; ?>
          </div>

          <?php if ($canWrite): ?>
            <div class="row-end">
              <button type="submit" class="btn btn-primary">Save Kiosk Settings</button>
            </div>
          <?php else: ?>
            <p class="muted sm">Read-only access. Notice/CMS write permission is required to save kiosk settings.</p>
          <?php endif; ?>
        </form>
      </div>

      <div class="card">
        <h3 style="margin:0 0 8px">Terminal Quick Links &amp; Lobby TV Setup</h3>
        <div class="stack-sm sm">
          <div><strong>Lobby TV Signage URL:</strong> <code>kiosk.php</code> — <a href="kiosk.php" target="_blank" rel="noopener" class="link-sm">Open in New Tab</a></div>
          <div><strong>Student Check-In URL:</strong> <code>kiosk.php?mode=checkin</code> — <a href="kiosk.php?mode=checkin" target="_blank" rel="noopener" class="link-sm">Open in New Tab</a></div>
          <div class="muted">Students can enter either their numeric Student ID (e.g. <code>1</code>) or full Reg ID (e.g. <code>TCA-0001</code>) to clock in. Arrivals after the cutoff time are automatically marked <strong>Late</strong>. Press <strong>F11</strong> (or click the Fullscreen button) on your reception display for edge-to-edge signage.</div>
        </div>
      </div>
    <?php endif; ?>
    <?php
}
