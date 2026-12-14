<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        $keys = ['site_name', 'site_tagline', 'hero_eyebrow', 'footer_text', 'support_email', 'currency_symbol', 'webhook_secret'];
        $stmt = $pdo->prepare(
            'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($keys as $k) {
            $val = trim((string)($_POST[$k] ?? ''));
            $stmt->execute([$k, $val]);
        }
        set_flash('success', 'Website settings saved and live immediately.');
        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }

    if ($action === 'save_banner') {
        $id = (int)($_POST['id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $subtitle = trim((string)($_POST['subtitle'] ?? ''));
        $ctaText = trim((string)($_POST['cta_text'] ?? 'Explore Directory'));
        $ctaUrl = trim((string)($_POST['cta_url'] ?? '#listings-section'));
        $badgeText = trim((string)($_POST['badge_text'] ?? ''));
        $bgGradient = trim((string)($_POST['bg_gradient'] ?? 'linear-gradient(135deg, #132644 0%, #00A8D6 60%, #22C55E 100%)'));
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        if ($title === '' || $subtitle === '') {
            set_flash('danger', 'Banner title and subtitle are required.');
            header('Location: ' . app_url('admin/settings.php'));
            exit;
        }

        if ($id > 0) {
            $pdo->prepare(
                'UPDATE banners SET title = ?, subtitle = ?, cta_text = ?, cta_url = ?, badge_text = ?, bg_gradient = ?, sort_order = ?, is_active = ? WHERE id = ?'
            )->execute([$title, $subtitle, $ctaText, $ctaUrl, $badgeText ?: null, $bgGradient, $sortOrder, $isActive, $id]);
            set_flash('success', 'Banner updated live.');
        } else {
            if ($sortOrder === 0) {
                $sortOrder = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM banners')->fetchColumn();
            }
            $pdo->prepare(
                'INSERT INTO banners (title, subtitle, cta_text, cta_url, badge_text, bg_gradient, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$title, $subtitle, $ctaText, $ctaUrl, $badgeText ?: null, $bgGradient, $sortOrder, $isActive]);
            set_flash('success', 'Banner created live.');
        }
        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }

    if ($action === 'reorder_banner') {
        $id = (int)($_POST['id'] ?? 0);
        $dir = $_POST['direction'] ?? 'up';
        $all = $pdo->query('SELECT id FROM banners ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_COLUMN);
        $idx = array_search($id, $all, false);
        if ($idx !== false) {
            $swap = $dir === 'up' ? $idx - 1 : $idx + 1;
            if ($swap >= 0 && $swap < count($all)) {
                [$all[$idx], $all[$swap]] = [$all[$swap], $all[$idx]];
                $upd = $pdo->prepare('UPDATE banners SET sort_order = ? WHERE id = ?');
                foreach ($all as $pos => $bid) {
                    $upd->execute([$pos + 1, $bid]);
                }
                set_flash('success', 'Banner order updated.');
            }
        }
        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }

    if ($action === 'delete_banner') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM banners WHERE id = ?')->execute([$id]);
        set_flash('success', 'Banner deleted.');
        header('Location: ' . app_url('admin/settings.php'));
        exit;
    }
}

$settings = get_site_settings();
$banners = $pdo->query('SELECT * FROM banners ORDER BY sort_order ASC, id ASC')->fetchAll();

$editBanner = null;
if (isset($_GET['edit_banner'])) {
    foreach ($banners as $b) {
        if ((int)$b['id'] === (int)$_GET['edit_banner']) {
            $editBanner = $b;
            break;
        }
    }
}

$adminTitle = 'Banners & Live Site Settings';
$adminNav = 'settings';
include __DIR__ . '/../includes/admin_layout.php';
?>

<div class="row g-4">
  <!-- Live Site Settings -->
  <div class="col-lg-5">
    <div class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <h2 class="h6 fw-bold mb-3">Live Website Configuration</h2>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_settings">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Website Name</label>
          <input type="text" name="site_name" class="form-control form-control-sm" value="<?= e($settings['site_name']) ?>" required>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Tagline</label>
          <input type="text" name="site_tagline" class="form-control form-control-sm" value="<?= e($settings['site_tagline']) ?>">
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Hero Eyebrow Badge</label>
          <input type="text" name="hero_eyebrow" class="form-control form-control-sm" value="<?= e($settings['hero_eyebrow']) ?>">
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Footer Description</label>
          <textarea name="footer_text" rows="2" class="form-control form-control-sm"><?= e($settings['footer_text']) ?></textarea>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-8">
            <label class="form-label small fw-semibold">Support Email</label>
            <input type="email" name="support_email" class="form-control form-control-sm" value="<?= e($settings['support_email']) ?>">
          </div>
          <div class="col-4">
            <label class="form-label small fw-semibold">Currency (INR)</label>
            <input type="text" name="currency_symbol" class="form-control form-control-sm" value="<?= e($settings['currency_symbol']) ?>">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Conversion Webhook Secret</label>
          <input type="text" name="webhook_secret" class="form-control form-control-sm" value="<?= e($settings['webhook_secret']) ?>">
        </div>
        <button type="submit" class="btn btn-dark w-100 rounded-pill fw-semibold">Save Live Settings</button>
      </form>
    </div>

    <!-- Add / Edit Banner -->
    <div class="bg-white border rounded-4 p-4 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 fw-bold mb-0"><?= $editBanner ? 'Edit Hero Banner' : 'Add Hero Banner' ?></h2>
        <?php if ($editBanner): ?>
          <a href="<?= e(app_url('admin/settings.php')) ?>" class="btn btn-sm btn-outline-secondary rounded-pill">Cancel</a>
        <?php endif; ?>
      </div>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_banner">
        <input type="hidden" name="id" value="<?= (int)($editBanner['id'] ?? 0) ?>">

        <div class="mb-2">
          <label class="form-label small fw-semibold">Banner Title *</label>
          <input type="text" name="title" class="form-control form-control-sm" value="<?= e($editBanner['title'] ?? '') ?>" required>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Subtitle *</label>
          <textarea name="subtitle" rows="2" class="form-control form-control-sm" required><?= e($editBanner['subtitle'] ?? '') ?></textarea>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-6">
            <label class="form-label small fw-semibold">CTA Button Text</label>
            <input type="text" name="cta_text" class="form-control form-control-sm" value="<?= e($editBanner['cta_text'] ?? 'Explore Directory') ?>">
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">CTA URL</label>
            <input type="text" name="cta_url" class="form-control form-control-sm" value="<?= e($editBanner['cta_url'] ?? '#listings-section') ?>">
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-7">
            <label class="form-label small fw-semibold">Badge Text</label>
            <input type="text" name="badge_text" class="form-control form-control-sm" value="<?= e($editBanner['badge_text'] ?? 'Featured') ?>">
          </div>
          <div class="col-5">
            <label class="form-label small fw-semibold">Sort Order</label>
            <input type="number" name="sort_order" class="form-control form-control-sm" value="<?= e((string)($editBanner['sort_order'] ?? '0')) ?>">
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Background CSS Gradient</label>
          <input type="text" name="bg_gradient" class="form-control form-control-sm"
                 value="<?= e($editBanner['bg_gradient'] ?? 'linear-gradient(135deg, #132644 0%, #00A8D6 60%, #22C55E 100%)') ?>">
        </div>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="is_active" id="bannerActive" value="1"
                 <?= ($editBanner === null || !empty($editBanner['is_active'])) ? 'checked' : '' ?>>
          <label class="form-check-label small" for="bannerActive">Active on Live Homepage</label>
        </div>
        <button type="submit" class="btn btn-primary w-100 rounded-pill fw-semibold">
          <?= $editBanner ? 'Update Banner' : 'Add Banner' ?>
        </button>
      </form>
    </div>
  </div>

  <!-- Banners List -->
  <div class="col-lg-7">
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
      <div class="px-4 py-3 border-bottom">
        <h2 class="h6 fw-bold mb-0">Homepage Hero Banners (<?= count($banners) ?>)</h2>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>Order</th>
              <th>Banner Preview</th>
              <th>Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($banners as $b): ?>
              <tr>
                <td class="text-nowrap">
                  <form method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reorder_banner">
                    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                    <button type="submit" name="direction" value="up" class="btn btn-light btn-sm px-1"><i class="bi bi-arrow-up"></i></button>
                    <button type="submit" name="direction" value="down" class="btn btn-light btn-sm px-1"><i class="bi bi-arrow-down"></i></button>
                  </form>
                </td>
                <td>
                  <div class="rounded-3 text-white p-2 mb-1" style="background: <?= e($b['bg_gradient']) ?>;">
                    <div class="fw-bold"><?= e($b['title']) ?></div>
                  </div>
                  <div class="text-muted" style="font-size:0.75rem;">CTA: <?= e($b['cta_text']) ?> &rarr; <?= e($b['cta_url']) ?></div>
                </td>
                <td>
                  <span class="badge rounded-pill <?= $b['is_active'] ? 'bg-success' : 'bg-secondary' ?>">
                    <?= $b['is_active'] ? 'Live' : 'Hidden' ?>
                  </span>
                </td>
                <td class="text-end text-nowrap">
                  <a href="<?= e(app_url('admin/settings.php?edit_banner=' . (int)$b['id'])) ?>" class="btn btn-sm btn-outline-primary rounded-pill">Edit</a>
                  <form method="POST" class="d-inline" onsubmit="return confirm('Delete this banner?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_banner">
                    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
