<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$pdo = db();

// Handle Contact Us form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_contact') {
    $contactName = trim((string)($_POST['contact_name'] ?? ''));
    $contactInfo = trim((string)($_POST['contact_info'] ?? ''));
    $contactSubject = trim((string)($_POST['contact_subject'] ?? ''));
    $contactMessage = trim((string)($_POST['contact_message'] ?? ''));

    $contactErrors = [];

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $contactErrors[] = 'Security token expired. Please refresh and try again.';
    }
    if ($contactName === '' || mb_strlen($contactName) < 2 || mb_strlen($contactName) > 120) {
        $contactErrors[] = 'Please enter your name (2 to 120 characters).';
    }

    $isValidEmail = filter_var($contactInfo, FILTER_VALIDATE_EMAIL) !== false;
    $digitsOnly = preg_replace('/\D+/', '', $contactInfo) ?? '';
    $isValidPhone = preg_match('/^[0-9+\-\s().]{7,25}$/', $contactInfo) === 1 && strlen($digitsOnly) >= 7;
    if ($contactInfo === '' || mb_strlen($contactInfo) > 160 || (!$isValidEmail && !$isValidPhone)) {
        $contactErrors[] = 'Please enter a valid email address or phone number.';
    }

    if ($contactSubject === '' || mb_strlen($contactSubject) < 2 || mb_strlen($contactSubject) > 160) {
        $contactErrors[] = 'Please enter a subject (2 to 160 characters).';
    }
    if ($contactMessage === '' || mb_strlen($contactMessage) < 5 || mb_strlen($contactMessage) > 2000) {
        $contactErrors[] = 'Please enter a message (at least 5 characters).';
    }

    if (!empty($contactErrors)) {
        $_SESSION['contact_form_state'] = [
            'type' => 'error',
            'errors' => $contactErrors,
            'old' => [
                'contact_name' => $contactName,
                'contact_info' => $contactInfo,
                'contact_subject' => $contactSubject,
                'contact_message' => $contactMessage,
            ],
        ];
    } else {
        try {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `contact_inquiries` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `name` VARCHAR(120) NOT NULL,
                    `contact_info` VARCHAR(160) NOT NULL,
                    `subject` VARCHAR(160) NOT NULL,
                    `message` TEXT NOT NULL,
                    `ip_address` VARCHAR(45) DEFAULT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_contact_created` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            $ins = $pdo->prepare(
                'INSERT INTO contact_inquiries (name, contact_info, subject, message, ip_address)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $contactName,
                $contactInfo,
                $contactSubject,
                $contactMessage,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        } catch (Throwable $e) {
            // Keep confirmation flow resilient even if DB table creation is restricted
        }

        $waText = "Hello AffiliateHub! Inquiry from {$contactName} ({$contactInfo})\nSubject: {$contactSubject}\nMessage: {$contactMessage}";
        $_SESSION['contact_form_state'] = [
            'type' => 'success',
            'message' => 'Thank you, ' . $contactName . '! Your message has been sent successfully. Our AffiliateHub team will reach out shortly.',
            'whatsapp_url' => 'https://wa.me/916351751677?text=' . rawurlencode($waText),
        ];
    }

    header('Location: ' . app_url('index.php#contact-section'));
    exit;
}

$contactState = $_SESSION['contact_form_state'] ?? null;
unset($_SESSION['contact_form_state']);
$contactOld = is_array($contactState['old'] ?? null) ? $contactState['old'] : [];

$agent = current_agent();
$pageTitle = 'Digital Platforms & Partner Marketplace';
$activeNav = 'home';

$selectedCategory = trim((string)($_GET['category'] ?? ''));
$searchQuery = trim((string)($_GET['q'] ?? ''));
$onlyFeatured = !empty($_GET['featured']);

// Fetch active banners
$banners = $pdo->query(
    'SELECT * FROM banners WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
)->fetchAll();

// Fetch active categories with active listing counts
$categories = $pdo->query(
    'SELECT c.*, COUNT(l.id) AS listing_count
     FROM categories c
     LEFT JOIN listings l ON l.category_id = c.id AND l.is_active = 1
     WHERE c.is_active = 1
     GROUP BY c.id
     ORDER BY c.sort_order ASC, c.id ASC'
)->fetchAll();

// Build listings query
$where = ['l.is_active = 1', 'c.is_active = 1'];
$params = [];

if ($selectedCategory !== '') {
    $where[] = 'c.slug = ?';
    $params[] = $selectedCategory;
}
if ($onlyFeatured) {
    $where[] = 'l.is_featured = 1';
}
if ($searchQuery !== '') {
    $where[] = '(l.title LIKE ? OR l.short_description LIKE ? OR l.description LIKE ? OR c.name LIKE ?)';
    $like = '%' . $searchQuery . '%';
    array_push($params, $like, $like, $like, $like);
}

$sql = 'SELECT l.*, c.name AS category_name, c.slug AS category_slug, c.icon_class AS category_icon
        FROM listings l
        INNER JOIN categories c ON c.id = l.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY l.sort_order ASC, l.is_featured DESC, l.id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listings = $stmt->fetchAll();

// Preload share counts for logged-in agent
$agentSharesByListing = [];
if ($agent) {
    $sStmt = $pdo->prepare('SELECT listing_id, share_count FROM affiliate_links WHERE agent_id = ?');
    $sStmt->execute([(int)$agent['id']]);
    foreach ($sStmt->fetchAll() as $row) {
        $agentSharesByListing[(int)$row['listing_id']] = (int)$row['share_count'];
    }
}

$heroEyebrow = setting('hero_eyebrow', 'Verified Digital Solutions');
$siteName = setting('site_name', 'AffiliateHub');
$supportEmail = setting('support_email', 'support@affiliatehub.local');

include __DIR__ . '/includes/public_header.php';
?>

<main>
  <!-- BAND 1: Moody Dark-Toned Hero Showcase -->
  <?php if (!empty($banners)): ?>
    <section class="ed-band-hero py-5 py-lg-6">
      <div class="container py-lg-4">
        <div id="heroBannerCarousel" class="carousel slide" data-bs-ride="carousel">
          <?php if (count($banners) > 1): ?>
            <div class="carousel-indicators position-static justify-content-start mt-4 mb-0">
              <?php foreach ($banners as $idx => $b): ?>
                <button type="button" data-bs-target="#heroBannerCarousel" data-bs-slide-to="<?= $idx ?>"
                        class="<?= $idx === 0 ? 'active' : '' ?>" aria-label="Slide <?= $idx + 1 ?>"></button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <div class="carousel-inner">
            <?php foreach ($banners as $idx => $banner): ?>
              <div class="carousel-item <?= $idx === 0 ? 'active' : '' ?>">
                <div class="row align-items-center g-4 g-lg-5">
                  <div class="col-lg-8">
                    <span class="ed-eyebrow mb-3" style="color: #E0F7FD;">
                      <?= e(!empty($banner['badge_text']) ? $banner['badge_text'] : $heroEyebrow) ?>
                    </span>
                    <h1 class="display-3 fw-bold mb-3 ed-serif" style="color: #ffffff; line-height: 1.06;">
                      <?= e($banner['title']) ?>
                    </h1>
                    <p class="lead mb-4" style="color: rgba(248, 250, 252, 0.9); max-width: 640px; font-size: 1.08rem;">
                      <?= e($banner['subtitle']) ?>
                    </p>
                    <div class="d-flex flex-wrap gap-3 pt-1">
                      <?php
                      $bannerCtaUrl = (string)($banner['cta_url'] ?? '');
                      $bannerCtaText = (string)($banner['cta_text'] ?? '');
                      $isPartnerBannerCta = stripos($bannerCtaUrl, 'agent-register') !== false
                          || preg_match('/become\s+an?\s+(partner|agent)|join\s+partner/i', $bannerCtaText) === 1;
                      ?>
                      <?php if (!$isPartnerBannerCta && $bannerCtaText !== '' && $bannerCtaUrl !== ''): ?>
                        <a href="<?= e(resolve_target_url($bannerCtaUrl)) ?>" class="btn btn-ed-cream">
                          <?= e($bannerCtaText) ?> <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                      <?php elseif ($isPartnerBannerCta): ?>
                        <a href="#listings-section" class="btn btn-ed-cream">
                          Browse Platforms <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                      <?php endif; ?>
                      <a href="https://wa.me/916351751677?text=<?= rawurlencode('Hello AffiliateHub! I would like to inquire about your listed digital platforms and solutions.') ?>"
                         target="_blank"
                         rel="noopener noreferrer"
                         class="btn btn-ed-whatsapp">
                        <i class="bi bi-whatsapp me-2"></i>WhatsApp
                      </a>
                      <?php if ($agent): ?>
                        <a href="<?= e(app_url('agent/dashboard.php')) ?>" class="btn btn-ed-outline-cream">
                          <i class="bi bi-graph-up-arrow me-1"></i>View My Earnings
                        </a>
                      <?php endif; ?>
                    </div>
                  </div>
                  <div class="col-lg-4 d-none d-lg-block">
                    <div class="ed-hero-panel p-4">
                      <div class="d-flex justify-content-between align-items-center pb-3 mb-3" style="border-bottom: 1px solid rgba(255,255,255,0.2);">
                        <span class="ed-eyebrow" style="color: rgba(248,250,252,0.85);">Curated Index</span>
                        <span class="small fw-semibold" style="color: #86EFAC;"><i class="bi bi-circle-fill me-1" style="font-size: 0.5rem;"></i>Live</span>
                      </div>
                      <div class="row g-3 text-center">
                        <div class="col-6">
                          <div class="p-3 rounded-2" style="background: rgba(255,255,255,0.08);">
                            <div class="display-6 fw-bold ed-serif" style="color: #ffffff;"><?= count($listings) ?></div>
                            <div class="small" style="color: rgba(248,250,252,0.75);">Listed Platforms</div>
                          </div>
                        </div>
                        <div class="col-6">
                          <div class="p-3 rounded-2" style="background: rgba(255,255,255,0.08);">
                            <div class="display-6 fw-bold ed-serif" style="color: #ffffff;"><?= count($categories) ?></div>
                            <div class="small" style="color: rgba(248,250,252,0.75);">Sectors</div>
                          </div>
                        </div>
                      </div>
                      <p class="small mt-3 mb-0 ed-quote" style="color: rgba(248,250,252,0.85);">
                        "CONNECT &bull; SHARE &bull; EARN — Every listing connects directly to verified portals, subscriptions, and partner attribution."
                      </p>
                    </div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <!-- Featured Directory / Listed Websites Showcase Band -->
  <section id="listings-section" class="ed-band-terracotta py-5">
    <div class="container py-lg-4">
      <div class="row g-3 align-items-end justify-content-between mb-4">
        <div class="col-md-6">
          <span class="ed-eyebrow mb-2" style="color: var(--primary-accent);">Featured Directory</span>
          <h2 class="display-5 fw-bold ed-serif mb-1" style="color: var(--primary-dark);">Listed Websites &amp; Digital Solutions</h2>
          <p class="small mb-0 fw-medium" style="color: var(--text-muted);">
            Explore verified platforms, jump directly to plans or menus, or share with your personalized partner link.
          </p>
        </div>
        <div class="col-md-6 col-lg-5">
          <form method="GET" action="<?= e(app_url('index.php')) ?>#listings-section" class="d-flex gap-2">
            <?php if ($selectedCategory !== ''): ?>
              <input type="hidden" name="category" value="<?= e($selectedCategory) ?>">
            <?php endif; ?>
            <div class="input-group shadow-sm rounded-2 overflow-hidden" style="background: var(--ed-ivory); border: 1px solid rgba(24,24,22,0.2);">
              <span class="input-group-text border-0 ps-3" style="background: var(--ed-ivory); color: var(--ed-muted);"><i class="bi bi-search"></i></span>
              <input type="search"
                     id="directorySearchInput"
                     name="q"
                     value="<?= e($searchQuery) ?>"
                     class="form-control border-0 shadow-none"
                     style="background: var(--ed-ivory); color: var(--ed-ink);"
                     placeholder="Search education, restaurants, stores, SaaS...">
              <button class="btn btn-ed-dark px-4 fw-semibold rounded-0" type="submit">Search</button>
            </div>
            <?php if ($searchQuery !== '' || $selectedCategory !== '' || $onlyFeatured): ?>
              <a href="<?= e(app_url('index.php')) ?>#listings-section" class="btn btn-ed-cream d-inline-flex align-items-center">Reset</a>
            <?php endif; ?>
          </form>
        </div>
      </div>

      <!-- Category Filter Pills -->
      <div class="nx-cat-pills mb-4">
        <a href="<?= e(app_url('index.php')) ?>#listings-section"
           class="nx-cat-pill <?= ($selectedCategory === '' && !$onlyFeatured) ? 'active' : '' ?>">
          <i class="bi bi-grid-fill me-1"></i>All Platforms
        </a>
        <a href="<?= e(app_url('index.php?featured=1')) ?>#listings-section"
           class="nx-cat-pill <?= $onlyFeatured ? 'active' : '' ?>">
          <i class="bi bi-star-fill me-1" style="color: var(--ed-terracotta);"></i>Featured
        </a>
        <?php foreach ($categories as $cat): ?>
          <a href="<?= e(app_url('index.php?category=' . urlencode($cat['slug']))) ?>#listings-section"
             class="nx-cat-pill <?= $selectedCategory === $cat['slug'] ? 'active' : '' ?>">
            <i class="bi <?= e($cat['icon_class']) ?> me-1"></i>
            <?= e($cat['name']) ?>
            <span class="opacity-75 ms-1">(<?= (int)$cat['listing_count'] ?>)</span>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- Listings Grid -->
      <?php if (empty($listings)): ?>
        <div class="p-5 text-center rounded-3" style="background: var(--ed-ivory); border: 1px solid rgba(24,24,22,0.16);">
          <i class="bi bi-search fs-1 text-muted d-block mb-3"></i>
          <h3 class="h4 ed-serif fw-bold">No matching platforms found</h3>
          <p class="small mb-3" style="color: var(--ed-muted);">Try clearing your search or selecting another category.</p>
          <a href="<?= e(app_url('index.php')) ?>#listings-section" class="btn btn-ed-dark px-4">Show All Platforms</a>
        </div>
      <?php else: ?>
        <div class="row g-4">
          <?php foreach ($listings as $item): ?>
            <?php
            $listingId = (int)$item['id'];
            $effectiveRule = $agent
                ? resolve_commission_rule($pdo, (int)$agent['id'], $listingId)
                : ['commission_type' => $item['commission_type'], 'commission_value' => (float)$item['commission_value']];
            $commissionLabel = format_commission_badge($effectiveRule['commission_type'], (float)$effectiveRule['commission_value']);
            $learnUrl = resolve_target_url($item['learn_more_url']);
            $buyUrl = resolve_target_url($item['buy_now_url']);
            $thumbUrl = !empty($item['image_url']) ? resolve_target_url($item['image_url']) : app_url('assets/img/listings/edusphere.svg');
            $agentShareCount = $agentSharesByListing[$listingId] ?? 0;
            ?>
            <div class="col-12 col-md-6 col-lg-4">
              <article class="nx-listing-card">
                <div class="nx-listing-thumb">
                  <img src="<?= e($thumbUrl) ?>" alt="<?= e($item['title']) ?>" loading="lazy">
                  <?php if (!empty($item['badge_text'])): ?>
                    <span class="nx-badge-float"><?= e($item['badge_text']) ?></span>
                  <?php endif; ?>
                  <span class="nx-commission-float">
                    <i class="bi bi-cash-coin me-1"></i><?= e($commissionLabel) ?>
                  </span>
                </div>

                <div class="p-4 d-flex flex-column flex-grow-1">
                  <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <span class="badge rounded-1 fw-semibold" style="background: var(--ed-cream-lime); color: var(--ed-ink); border: 1px solid var(--ed-border-light);">
                      <i class="bi <?= e($item['category_icon']) ?> me-1"></i><?= e($item['category_name']) ?>
                    </span>
                    <?php if ($agent): ?>
                      <span class="badge rounded-1 border" style="background: #fff; color: var(--ed-ink);" data-listing-share-count="<?= $listingId ?>">
                        <?= $agentShareCount ?> shares
                      </span>
                    <?php endif; ?>
                  </div>

                  <h3 class="h4 ed-serif fw-bold mb-2"><?= e($item['title']) ?></h3>
                  <p class="small mb-3 flex-grow-1" style="color: var(--ed-muted);"><?= e($item['short_description']) ?></p>

                  <div class="d-flex align-items-center justify-content-between rounded-2 px-3 py-2 mb-3 small" style="background: var(--ed-cream-lime); border: 1px solid var(--ed-border-light);">
                    <span style="color: var(--ed-muted);"><?= e($item['buy_now_context'] ?: 'Starting From') ?></span>
                    <span class="fw-bold" style="color: var(--ed-ink);"><?= e(format_money((float)$item['default_price'])) ?></span>
                  </div>

                  <!-- Three Required Action Buttons on Every Listed Item -->
                  <div class="nx-action-grid">
                    <a href="<?= e($learnUrl) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn btn-outline-dark btn-sm fw-semibold py-2 rounded-2">
                      <i class="bi bi-info-circle me-1"></i>Learn More
                    </a>

                    <a href="<?= e($buyUrl) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn btn-ah-buy btn-sm fw-semibold py-2">
                      <i class="bi bi-cart-check me-1"></i>Buy Now
                    </a>

                    <button type="button"
                            data-share-btn
                            data-listing-id="<?= $listingId ?>"
                            data-login-url="<?= e(app_url('agent-login.php')) ?>"
                            class="btn btn-ah-share btn-sm fw-semibold py-2 btn-share-full">
                      <i class="bi bi-share-fill me-1"></i>Share Link
                    </button>
                  </div>
                </div>
              </article>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Contact Us Section (Directly Below Listed Websites & Digital Solutions) -->
  <section id="contact-section" class="ed-band-cream py-5">
    <div class="container py-lg-4">
      <div class="row g-4 g-lg-5 align-items-start">
        <div class="col-lg-5">
          <span class="ed-eyebrow mb-2" style="color: var(--ed-terracotta-dark);">Get in Touch</span>
          <h2 class="display-5 fw-bold ed-serif mb-3" style="color: var(--ed-black);">Contact Us</h2>
          <p class="mb-4" style="color: var(--ed-muted);">
            Have questions about our listed websites, digital solutions, or custom inquiries? Send us a message and the AffiliateHub team will respond promptly.
          </p>

          <div class="d-grid gap-3">
            <div class="ed-surface-card p-3 d-flex align-items-center gap-3">
              <span class="nx-stat-icon" style="background: rgba(34, 197, 94, 0.14); color: var(--accent-green-dark);">
                <i class="bi bi-whatsapp"></i>
              </span>
              <div>
                <div class="small fw-bold" style="color: var(--ed-ink);">Quick WhatsApp Inquiry</div>
                <a href="https://wa.me/916351751677?text=<?= rawurlencode('Hello AffiliateHub! I have an inquiry regarding your listed digital solutions.') ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="small text-decoration-none fw-semibold"
                   style="color: var(--accent-green-dark);">
                  Chat on WhatsApp (+91 6351751677) <i class="bi bi-arrow-up-right ms-1"></i>
                </a>
              </div>
            </div>

            <div class="ed-surface-card p-3 d-flex align-items-center gap-3">
              <span class="nx-stat-icon" style="background: rgba(0, 168, 214, 0.14); color: var(--primary-accent-dark);">
                <i class="bi bi-telephone-fill"></i>
              </span>
              <div>
                <div class="small fw-bold" style="color: var(--ed-ink);">Direct Mobile</div>
                <a href="tel:6351751677" class="small text-decoration-none fw-semibold" style="color: var(--ed-muted);">
                  6351751677
                </a>
              </div>
            </div>

            <div class="ed-surface-card p-3 d-flex align-items-center gap-3">
              <span class="nx-stat-icon" style="background: rgba(24, 24, 22, 0.08); color: var(--ed-black);">
                <i class="bi bi-envelope-fill"></i>
              </span>
              <div>
                <div class="small fw-bold" style="color: var(--ed-ink);">Email Support</div>
                <a href="mailto:madhavnakum723@gmail.com" class="small text-decoration-none fw-semibold" style="color: var(--ed-muted);">
                  madhavnakum723@gmail.com
                </a>
              </div>
            </div>
          </div>
        </div>

        <div class="col-lg-7">
          <div class="ed-surface-card p-4 p-md-5 shadow-sm">
            <div class="mb-4">
              <h3 class="h4 ed-serif fw-bold mb-1" style="color: var(--ed-black);">Send Us a Message</h3>
              <p class="small mb-0" style="color: var(--ed-muted);">Fill in your details below and we will follow up via email, phone, or WhatsApp.</p>
            </div>

            <?php if (is_array($contactState) && ($contactState['type'] ?? '') === 'success'): ?>
              <div class="alert alert-success border-0 rounded-3 p-3 mb-4" role="alert">
                <div class="d-flex align-items-start gap-2">
                  <i class="bi bi-check-circle-fill fs-5 mt-1"></i>
                  <div>
                    <div class="fw-semibold mb-1"><?= e($contactState['message']) ?></div>
                    <?php if (!empty($contactState['whatsapp_url'])): ?>
                      <a href="<?= e($contactState['whatsapp_url']) ?>"
                         target="_blank"
                         rel="noopener noreferrer"
                         class="btn btn-sm btn-ed-whatsapp mt-2">
                        <i class="bi bi-whatsapp me-1"></i>Also Send on WhatsApp
                      </a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php elseif (is_array($contactState) && ($contactState['type'] ?? '') === 'error' && !empty($contactState['errors'])): ?>
              <div class="alert alert-danger border-0 rounded-3 p-3 mb-4" role="alert">
                <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Please check the following:</div>
                <ul class="small mb-0 ps-3">
                  <?php foreach ($contactState['errors'] as $err): ?>
                    <li><?= e($err) ?></li>
                  <?php endforeach; ?>
                </ul>
              </div>
            <?php endif; ?>

            <form id="contactUsForm" method="POST" action="<?= e(app_url('index.php#contact-section')) ?>" novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="submit_contact">

              <div class="row g-3">
                <div class="col-md-6">
                  <label for="contactName" class="form-label small fw-semibold">Full Name <span class="text-danger">*</span></label>
                  <input type="text"
                         id="contactName"
                         name="contact_name"
                         class="form-control bg-white"
                         value="<?= e((string)($contactOld['contact_name'] ?? '')) ?>"
                         placeholder="Enter your name"
                         minlength="2"
                         maxlength="120"
                         required>
                  <div class="invalid-feedback">Please enter your full name (at least 2 characters).</div>
                </div>

                <div class="col-md-6">
                  <label for="contactInfo" class="form-label small fw-semibold">Email or Phone <span class="text-danger">*</span></label>
                  <input type="text"
                         id="contactInfo"
                         name="contact_info"
                         class="form-control bg-white"
                         value="<?= e((string)($contactOld['contact_info'] ?? '')) ?>"
                         placeholder="email@example.com or 6351751677"
                         maxlength="160"
                         required>
                  <div class="invalid-feedback">Please enter a valid email address or phone number.</div>
                </div>

                <div class="col-12">
                  <label for="contactSubject" class="form-label small fw-semibold">Subject <span class="text-danger">*</span></label>
                  <input type="text"
                         id="contactSubject"
                         name="contact_subject"
                         class="form-control bg-white"
                         value="<?= e((string)($contactOld['contact_subject'] ?? '')) ?>"
                         placeholder="Platform inquiry, pricing, support..."
                         minlength="2"
                         maxlength="160"
                         required>
                  <div class="invalid-feedback">Please enter a subject for your inquiry.</div>
                </div>

                <div class="col-12">
                  <label for="contactMessage" class="form-label small fw-semibold">Message <span class="text-danger">*</span></label>
                  <textarea id="contactMessage"
                            name="contact_message"
                            rows="4"
                            class="form-control bg-white"
                            placeholder="Tell us how AffiliateHub can help you..."
                            minlength="5"
                            maxlength="2000"
                            required><?= e((string)($contactOld['contact_message'] ?? '')) ?></textarea>
                  <div class="invalid-feedback">Please enter your message (at least 5 characters).</div>
                </div>

                <div class="col-12 d-flex flex-wrap align-items-center justify-content-between gap-2 pt-1">
                  <button type="submit" class="btn btn-ed-dark px-4 py-2 fw-semibold">
                    <i class="bi bi-send-fill me-2"></i>Submit Message
                  </button>
                  <span class="small" style="color: var(--ed-muted);">
                    <i class="bi bi-shield-check me-1" style="color: var(--accent-green);"></i>Direct response from AffiliateHub
                  </span>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </section>
</main>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
