<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$admin = require_admin();
$siteName = setting('site_name', 'AffiliateHub');
$adminTitle = $adminTitle ?? 'Master Admin Panel';
$adminNav = $adminNav ?? 'dashboard';
$flashes = get_flashes();

$pendingCount = (int)db()->query("SELECT COUNT(*) FROM agents WHERE status = 'pending'")->fetchColumn();

function render_admin_nav_links(string $adminNav, int $pendingCount): void
{
    $items = [
        ['key' => 'dashboard', 'url' => app_url('admin/index.php'), 'icon' => 'bi-speedometer2', 'label' => 'Overview'],
        ['key' => 'listings', 'url' => app_url('admin/listings.php'), 'icon' => 'bi-globe2', 'label' => 'Listed Websites'],
        ['key' => 'categories', 'url' => app_url('admin/categories.php'), 'icon' => 'bi-tags', 'label' => 'Categories'],
        ['key' => 'agents', 'url' => app_url('admin/agents.php'), 'icon' => 'bi-people-fill', 'label' => 'Agent Info', 'badge' => $pendingCount],
        ['key' => 'commissions', 'url' => app_url('admin/commissions.php'), 'icon' => 'bi-cash-coin', 'label' => 'Commissions'],
        ['key' => 'settings', 'url' => app_url('admin/settings.php'), 'icon' => 'bi-sliders', 'label' => 'Banners & Settings'],
    ];
    foreach ($items as $item) {
        $active = $adminNav === $item['key'] ? 'active' : '';
        echo '<a href="' . e($item['url']) . '" class="nav-link ' . $active . '">';
        echo '<i class="bi ' . e($item['icon']) . '"></i>';
        echo '<span class="flex-grow-1">' . e($item['label']) . '</span>';
        if (!empty($item['badge'])) {
            echo '<span class="badge bg-warning text-dark rounded-pill">' . (int)$item['badge'] . '</span>';
        }
        echo '</a>';
    }
}
?>
<!DOCTYPE html>
<html lang="en"
      data-sw-url="<?= e(app_url('sw.js')) ?>"
      data-sw-scope="<?= e(app_url('')) ?>"
      data-pwa-key="affiliatehub_admin_pwa">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#132644">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="<?= e($siteName) ?> Admin">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($adminTitle) ?> — <?= e($siteName) ?> Admin</title>
  <link rel="manifest" href="manifest.json?v=7">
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
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(rel_url('assets/css/app.css')) ?>?v=3" rel="stylesheet">
</head>
<body>
<div class="d-flex nx-admin-shell">
  <!-- Desktop Sidebar -->
  <aside class="nx-admin-sidebar d-none d-lg-flex flex-column p-3">
    <div class="mb-3 pb-3 border-bottom border-light border-opacity-25">
      <div class="ah-brand-lockup w-100">
        <span class="nx-brand-mark">
          <img src="<?= e(rel_url('assets/img/m1.png')) ?>?v=3" alt="<?= e($siteName) ?> Logo" width="40" height="40">
        </span>
        <div class="lh-1">
          <div class="fw-bold fs-6" style="font-family:var(--ed-font-sans);letter-spacing:-0.02em;"><?= render_brand_wordmark($siteName) ?></div>
          <small style="font-size:0.68rem;color:#64748B;font-weight:600;">Master Admin</small>
        </div>
      </div>
    </div>

    <nav class="nav flex-column flex-grow-1">
      <?php render_admin_nav_links($adminNav, $pendingCount); ?>
    </nav>

    <div class="pt-3 border-top border-secondary border-opacity-25 d-grid gap-2">
      <a href="<?= e(app_url('index.php')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-light btn-sm rounded-pill">
        <i class="bi bi-box-arrow-up-right me-1"></i>View Live Site
      </a>
      <a href="<?= e(app_url('admin/logout.php')) ?>" class="btn btn-danger btn-sm rounded-pill">
        <i class="bi bi-box-arrow-right me-1"></i>Sign Out
      </a>
    </div>
  </aside>

  <!-- Main Content Area -->
  <div class="flex-grow-1 d-flex flex-column min-w-0">
    <!-- Top Bar -->
    <header class="bg-white border-bottom px-3 px-lg-4 py-2 d-flex align-items-center justify-content-between gap-2 sticky-top">
      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-outline-dark btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminMobileSidebar">
          <i class="bi bi-list fs-5"></i>
        </button>
        <span class="nx-brand-mark d-lg-none" style="width:36px;height:36px;">
          <img src="<?= e(rel_url('assets/img/m1.png')) ?>?v=3" alt="<?= e($siteName) ?> Logo" width="36" height="36">
        </span>
        <h1 class="h5 fw-bold mb-0" style="color: var(--primary-dark);"><?= e($adminTitle) ?></h1>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button type="button"
                data-pwa-install-btn
                data-install-label="Install Admin App"
                data-installed-label="App Installed"
                class="btn btn-sm btn-install-cta rounded-pill px-3">
          <i data-pwa-icon class="bi bi-download me-1"></i>
          <span data-pwa-label>Install Admin App</span>
        </button>
        <span class="badge bg-light text-dark border d-none d-sm-inline-flex align-items-center py-2 px-3 rounded-pill">
          <i class="bi bi-person-circle me-1"></i><?= e($admin['name']) ?>
        </span>
      </div>
    </header>

    <!-- Mobile Sidebar Offcanvas -->
    <div class="offcanvas offcanvas-start text-white" style="background: var(--primary-dark);" tabindex="-1" id="adminMobileSidebar">
      <div class="offcanvas-header border-bottom border-light border-opacity-25">
        <div class="ah-brand-lockup">
          <span class="nx-brand-mark" style="width:36px;height:36px;">
            <img src="<?= e(rel_url('assets/img/m1.png')) ?>?v=3" alt="<?= e($siteName) ?> Logo" width="36" height="36">
          </span>
          <h5 class="offcanvas-title fw-bold mb-0 fs-6" style="font-family:var(--ed-font-sans);"><?= render_brand_wordmark($siteName) ?> <span style="color:#64748B;font-size:0.78rem;">Admin</span></h5>
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
      </div>
      <div class="offcanvas-body d-flex flex-column nx-admin-sidebar w-100 p-3">
        <nav class="nav flex-column flex-grow-1">
          <?php render_admin_nav_links($adminNav, $pendingCount); ?>
        </nav>
        <div class="d-grid gap-2 pt-3 border-top border-secondary border-opacity-25">
          <a href="<?= e(app_url('index.php')) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-light btn-sm rounded-pill">View Live Site</a>
          <a href="<?= e(app_url('admin/logout.php')) ?>" class="btn btn-danger btn-sm rounded-pill">Sign Out</a>
        </div>
      </div>
    </div>

    <div class="p-3 p-lg-4 flex-grow-1">
      <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
          <?= e($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endforeach; ?>
