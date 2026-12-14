<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$siteName = setting('site_name', 'AffiliateHub');
$siteTagline = setting('site_tagline', 'CONNECT • SHARE • EARN');
$agent = current_agent();
$pageTitle = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — ' . $siteName : $siteName . ' — ' . $siteTagline;
$activeNav = $activeNav ?? 'home';
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en"
      data-sw-url="<?= e(app_url('sw.js')) ?>"
      data-sw-scope="<?= e(app_url('')) ?>"
      data-pwa-key="affiliatehub_public_pwa"
      data-share-api="<?= e(app_url('api/share-link.php')) ?>"
      data-agent-logged-in="<?= $agent ? '1' : '0' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#132644">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="<?= e($siteName) ?>">
  <title><?= e($pageTitle) ?></title>
  <link rel="manifest" href="<?= e(rel_url('manifest.json')) ?>?v=3">
  <link rel="icon" type="image/png" href="<?= e(rel_url('assets/icons/m1.png')) ?>?v=3">
  <link rel="shortcut icon" href="<?= e(rel_url('assets/icons/m1.png')) ?>?v=3">
  <link rel="apple-touch-icon" href="<?= e(rel_url('assets/icons/m1.png')) ?>?v=3">
  <script>
    window.deferredPrompt = null;
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      window.deferredPrompt = e;
    });
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,400;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="preconnect" href="https://cdn.jsdelivr.net">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(rel_url('assets/css/app.css')) ?>?v=3" rel="stylesheet">
</head>
<body class="has-mobile-nav">

<nav class="navbar navbar-expand-lg sticky-top nx-navbar py-2">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center fw-bold text-decoration-none" href="<?= e(app_url('index.php')) ?>">
      <span class="ah-brand-lockup">
        <span class="nx-brand-mark"><img src="<?= e(rel_url('assets/img/m1.png')) ?>?v=3" alt="<?= e($siteName) ?> Logo" width="40" height="40"></span>
        <span class="d-flex flex-column lh-1">
          <span class="fs-5 fw-bold" style="font-family:var(--ed-font-sans);letter-spacing:-0.02em;"><?= render_brand_wordmark($siteName) ?></span>
          <small class="fw-semibold d-none d-sm-inline" style="font-size: 0.62rem; color: #64748B; letter-spacing: 0.08em;"><?= e($siteTagline) ?></small>
        </span>
      </span>
    </a>

    <div class="d-flex align-items-center gap-2 order-lg-3">
      <!-- PWA Install App Button (visible on mobile & desktop) -->
      <button type="button"
              id="pwaInstallBtn"
              data-pwa-install-btn
              data-install-label="Install App"
              data-installed-label="App Installed"
              class="btn btn-sm btn-install-cta px-3 py-2 d-inline-flex align-items-center">
        <i data-pwa-icon class="bi bi-download me-1"></i>
        <span data-pwa-label>Install App</span>
      </button>

      <button class="navbar-toggler shadow-none d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#publicMainNav" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
    </div>

    <div class="collapse navbar-collapse order-lg-2" id="publicMainNav">
      <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-3">
        <li class="nav-item">
          <a class="nav-link fw-semibold <?= $activeNav === 'home' ? 'ed-nav-active' : '' ?>" href="<?= e(app_url('index.php')) ?>">Home</a>
        </li>
        <li class="nav-item">
          <a class="nav-link fw-semibold <?= $activeNav === 'listings' ? 'ed-nav-active' : '' ?>" href="<?= e(app_url('index.php#listings-section')) ?>">Directory</a>
        </li>
        <?php if ($agent): ?>
          <li class="nav-item">
            <a class="nav-link fw-semibold <?= $activeNav === 'dashboard' ? 'ed-nav-active' : '' ?>" href="<?= e(app_url('agent/dashboard.php')) ?>">
              <i class="bi bi-speedometer2 me-1"></i>Agent Dashboard
            </a>
          </li>
        <?php else: ?>
          <li class="nav-item">
            <a class="nav-link fw-semibold <?= $activeNav === 'login' ? 'ed-nav-active' : '' ?>" href="<?= e(app_url('agent-login.php')) ?>">Agent Login</a>
          </li>
          <li class="nav-item">
            <a class="nav-link fw-semibold <?= $activeNav === 'register' ? 'ed-nav-active' : '' ?>" href="<?= e(app_url('agent-register.php')) ?>">Become an Agent</a>
          </li>
        <?php endif; ?>
      </ul>

      <?php if ($agent): ?>
        <div class="d-flex align-items-center gap-2 me-lg-2 pb-2 pb-lg-0">
          <span class="badge rounded-1 px-3 py-2" style="background: rgba(238,242,211,0.12); color: var(--ed-cream); border: 1px solid rgba(238,242,211,0.2);">
            <i class="bi bi-person-check-fill me-1" style="color: var(--ed-terracotta);"></i><?= e($agent['full_name']) ?> (<?= e($agent['agent_code']) ?>)
          </span>
          <a href="<?= e(app_url('agent/logout.php')) ?>" class="btn btn-sm btn-ed-outline-cream py-1 px-3">Sign Out</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</nav>

<?php if (!empty($flashes)): ?>
  <div class="container mt-3">
    <?php foreach ($flashes as $flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
