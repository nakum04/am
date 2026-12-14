<?php
declare(strict_types=1);

$agent = current_agent();
$activeNav = $activeNav ?? 'home';
$siteName = setting('site_name', 'AffiliateHub');
$footerText = setting('footer_text', 'AffiliateHub — Connect, share, and earn with verified digital platforms and partner programs.');
$supportEmail = setting('support_email', 'support@affiliatehub.local');
?>
<footer class="ed-band-black pt-5 pb-4" style="border-top: 1px solid rgba(255, 255, 255, 0.14);">
  <div class="container">
    <div class="row g-4 align-items-start">
      <div class="col-lg-5">
        <div class="mb-3">
          <span class="ah-brand-lockup">
            <span class="nx-brand-mark"><img src="<?= e(rel_url('assets/img/m1.png')) ?>?v=3" alt="<?= e($siteName) ?> Logo" width="40" height="40"></span>
            <span class="fs-5 fw-bold" style="font-family:var(--ed-font-sans);letter-spacing:-0.02em;"><?= render_brand_wordmark($siteName) ?></span>
          </span>
        </div>
        <p class="small mb-2" style="color: rgba(248, 250, 252, 0.78); max-width: 400px;"><?= e($footerText) ?></p>
        <p class="small mb-0" style="color: var(--primary-accent);">
          <i class="bi bi-envelope me-1"></i><?= e($supportEmail) ?>
        </p>
      </div>
      <div class="col-6 col-lg-3">
        <h6 class="ed-eyebrow mb-3" style="color: var(--ed-cream);">Marketplace</h6>
        <ul class="list-unstyled small d-grid gap-2">
          <li><a class="text-decoration-none" style="color: rgba(238, 242, 211, 0.72);" href="<?= e(app_url('index.php')) ?>">Home</a></li>
          <li><a class="text-decoration-none" style="color: rgba(238, 242, 211, 0.72);" href="<?= e(app_url('index.php#listings-section')) ?>">All Platforms</a></li>
          <li><a class="text-decoration-none" style="color: rgba(238, 242, 211, 0.72);" href="<?= e(app_url('index.php?featured=1#listings-section')) ?>">Featured Solutions</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-4">
        <h6 class="ed-eyebrow mb-3" style="color: var(--ed-cream);">Partner Agents</h6>
        <ul class="list-unstyled small d-grid gap-2">
          <?php if ($agent): ?>
            <li><a class="text-decoration-none" style="color: rgba(238, 242, 211, 0.72);" href="<?= e(app_url('agent/dashboard.php')) ?>">Agent Dashboard &amp; Earnings</a></li>
            <li><a class="text-decoration-none" style="color: rgba(238, 242, 211, 0.72);" href="<?= e(app_url('agent/dashboard.php#shared-websites')) ?>">My Shared Websites</a></li>
            <li><a class="text-decoration-none" style="color: rgba(238, 242, 211, 0.72);" href="<?= e(app_url('agent/logout.php')) ?>">Sign Out</a></li>
          <?php else: ?>
            <li><a class="text-decoration-none" style="color: rgba(238, 242, 211, 0.72);" href="<?= e(app_url('agent-login.php')) ?>">Partner Agent Sign In</a></li>
            <li><a class="text-decoration-none" style="color: rgba(238, 242, 211, 0.72);" href="<?= e(app_url('agent-register.php')) ?>">Apply as Affiliate Agent</a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
    <hr class="my-4" style="border-color: rgba(238, 242, 211, 0.14);">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3 small" style="color: rgba(238, 242, 211, 0.56);">
      <div class="d-flex flex-wrap justify-content-center justify-content-md-start align-items-center gap-2">
        <span>&copy; <?= date('Y') ?> <?= e($siteName) ?>. All rights reserved.</span>
        <span class="d-none d-sm-inline">&bull;</span>
        <span>CONNECT &bull; SHARE &bull; EARN &bull; Progressive Web App</span>
      </div>
      <div class="d-flex flex-wrap justify-content-center align-items-center gap-3">
        <a href="tel:6351751677" class="text-decoration-none fw-medium d-inline-flex align-items-center" style="color: var(--ed-cream);">
          <i class="bi bi-telephone-fill me-1" style="color: var(--ed-terracotta);"></i>Mobile: 6351751677
        </a>
        <span style="color: rgba(238, 242, 211, 0.35);">&bull;</span>
        <a href="mailto:madhavnakum723@gmail.com" class="text-decoration-none fw-medium d-inline-flex align-items-center" style="color: var(--ed-cream);">
          <i class="bi bi-envelope-fill me-1" style="color: var(--ed-terracotta);"></i>Email: madhavnakum723@gmail.com
        </a>
      </div>
    </div>
  </div>
</footer>

<!-- Mobile Fixed Bottom Navigation Bar -->
<nav class="nx-mobile-bottom-nav d-md-none" aria-label="Mobile navigation">
  <a href="<?= e(app_url('index.php')) ?>" class="nx-mobile-nav-item <?= $activeNav === 'home' ? 'active' : '' ?>">
    <i class="bi bi-house-door-fill"></i>
    <span>Home</span>
  </a>
  <a href="<?= e(app_url('index.php#listings-section')) ?>" class="nx-mobile-nav-item <?= $activeNav === 'listings' ? 'active' : '' ?>">
    <i class="bi bi-grid-fill"></i>
    <span>Listings</span>
  </a>
  <button type="button" class="nx-mobile-nav-item" data-mobile-search-trigger data-home-url="<?= e(app_url('index.php#directorySearchInput')) ?>">
    <i class="bi bi-search"></i>
    <span>Search</span>
  </button>
  <a href="<?= e($agent ? app_url('agent/dashboard.php') : app_url('agent-login.php')) ?>"
     class="nx-mobile-nav-item <?= in_array($activeNav, ['dashboard', 'login', 'register'], true) ? 'active' : '' ?>">
    <i class="bi bi-person-badge-fill"></i>
    <span><?= $agent ? 'Dashboard' : 'Agent' ?></span>
  </a>
</nav>

<!-- Share Link Modal (for approved logged-in agents) -->
<div class="modal fade" id="shareLinkModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-3" style="background: var(--ed-ivory); color: var(--ed-ink);">
      <div class="modal-header border-bottom pb-3" style="border-color: var(--ed-border-light) !important;">
        <div>
          <span class="badge rounded-1 mb-1" style="background: var(--accent-green); color: #fff;" data-share-commission></span>
          <h5 class="modal-title fw-bold ed-serif fs-4" data-share-title>Share Affiliate Link</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        <p class="small mb-3" style="color: var(--ed-muted);">
          Share your personalized affiliate link below. Every visitor click and conversion is attributed to your partner account.
        </p>

        <label class="form-label ed-eyebrow text-muted mb-1">Your Tracking Link</label>
        <div class="input-group mb-3">
          <input type="text" class="form-control bg-white border-dark-subtle" data-share-url-input readonly>
          <button class="btn btn-ed-dark fw-semibold px-3" type="button" data-share-copy>
            <i class="bi bi-clipboard-check me-1"></i>Copy
          </button>
        </div>

        <div class="d-flex align-items-center justify-content-between rounded-2 px-3 py-2 mb-3 small" style="background: var(--ed-cream-lime); border: 1px solid var(--ed-border-light);">
          <span style="color: var(--ed-muted);">Exact Shares for this Website</span>
          <span class="fw-bold fs-6" data-share-count>0</span>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-ed-terracotta btn-sm d-none" data-share-native>
            <i class="bi bi-share-fill me-1"></i>Device Share
          </button>
          <button type="button" class="btn btn-outline-success btn-sm" data-share-channel="whatsapp">
            <i class="bi bi-whatsapp me-1"></i>WhatsApp
          </button>
          <button type="button" class="btn btn-outline-dark btn-sm" data-share-channel="twitter">
            <i class="bi bi-twitter-x me-1"></i>Post on X
          </button>
          <button type="button" class="btn btn-outline-secondary btn-sm" data-share-channel="email">
            <i class="bi bi-envelope me-1"></i>Email
          </button>
          <a href="#" target="_blank" rel="noopener noreferrer" class="btn btn-outline-dark btn-sm ms-auto" data-share-test-link>
            <i class="bi bi-box-arrow-up-right me-1"></i>Test Link
          </a>
        </div>

        <div class="d-none" data-share-feedback></div>
      </div>
    </div>
  </div>
</div>

<!-- Prompt Modal when non-logged-in visitor clicks Share Link -->
<div class="modal fade" id="agentAuthPromptModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-3" style="background: var(--ed-ivory); color: var(--ed-ink);">
      <div class="modal-header border-0">
        <h5 class="modal-title fw-bold ed-serif fs-4"><i class="bi bi-person-badge me-2" style="color: var(--ed-terracotta);"></i>Partner Agent Access Required</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body pt-0 p-4">
        <p style="color: var(--ed-muted);" class="small">
          To generate personalized tracking links and earn commissions on listed websites, please sign in with an approved Partner Agent account or apply for a new account.
        </p>
        <div class="d-grid gap-2 mt-3">
          <a href="<?= e(app_url('agent-login.php')) ?>" class="btn btn-ed-dark fw-semibold py-2">
            <i class="bi bi-box-arrow-in-right me-1"></i>Agent Sign In
          </a>
          <a href="<?= e(app_url('agent-register.php')) ?>" class="btn btn-ed-terracotta fw-semibold py-2">
            <i class="bi bi-person-plus me-1"></i>Register as Partner Agent
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- PWA Install Help / Uninstall Reset Modal -->
<div class="modal fade" id="pwaInstallHelpModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-3" style="background: var(--ed-ivory); color: var(--ed-ink);">
      <div class="modal-header border-0">
        <h5 class="modal-title fw-bold ed-serif fs-4" data-pwa-modal-title data-default-title="Install App"><i data-pwa-modal-icon data-default-icon="bi bi-phone me-2" class="bi bi-phone me-2" style="color: var(--ed-terracotta);"></i><span data-pwa-modal-title-text>Install App</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body pt-0 p-4">
        <p class="small mb-3" style="color: var(--ed-muted);" data-pwa-help-text></p>
        <div class="d-flex justify-content-end gap-2">
          <button type="button" class="btn btn-outline-dark btn-sm d-none" data-pwa-reset-btn>
            Reset Install Status
          </button>
          <button type="button" class="btn btn-ed-dark btn-sm px-3" data-bs-dismiss="modal">Got It</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(rel_url('assets/js/pwa.js')) ?>?v=9"></script>
<script src="<?= e(rel_url('assets/js/app.js')) ?>"></script>
</body>
</html>
