<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/listings.php'));
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_listing') {
        $id = (int)($_POST['id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $shortDesc = trim((string)($_POST['short_description'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $learnUrl = trim((string)($_POST['learn_more_url'] ?? ''));
        $buyUrl = trim((string)($_POST['buy_now_url'] ?? ''));
        $buyContext = trim((string)($_POST['buy_now_context'] ?? 'Direct Purchase'));
        $defaultPrice = (float)($_POST['default_price'] ?? 0);
        $commType = ($_POST['commission_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
        $commVal = (float)($_POST['commission_value'] ?? 10);
        $badgeText = trim((string)($_POST['badge_text'] ?? ''));
        $imageUrl = trim((string)($_POST['image_url'] ?? ''));
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $isFeatured = !empty($_POST['is_featured']) ? 1 : 0;
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        try {
            if (!empty($_FILES['image_file']['tmp_name'])) {
                $uploaded = handle_image_upload($_FILES['image_file'], 'listings');
                if ($uploaded !== null) {
                    $imageUrl = $uploaded;
                }
            }
        } catch (Throwable $e) {
            set_flash('danger', $e->getMessage());
            header('Location: ' . app_url('admin/listings.php' . ($id ? '?edit=' . $id : '')));
            exit;
        }

        if ($title === '' || $categoryId <= 0 || $learnUrl === '' || $buyUrl === '') {
            set_flash('danger', 'Title, Category, Learn More URL, and Buy Now URL are required.');
            header('Location: ' . app_url('admin/listings.php' . ($id ? '?edit=' . $id : '')));
            exit;
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE listings
                 SET category_id = ?, title = ?, short_description = ?, description = ?, image_url = ?, badge_text = ?,
                     learn_more_url = ?, buy_now_url = ?, buy_now_context = ?, default_price = ?,
                     commission_type = ?, commission_value = ?, sort_order = ?, is_featured = ?, is_active = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $categoryId, $title, $shortDesc, $desc, $imageUrl ?: null, $badgeText ?: null,
                $learnUrl, $buyUrl, $buyContext ?: null, $defaultPrice,
                $commType, $commVal, $sortOrder, $isFeatured, $isActive, $id,
            ]);
            set_flash('success', 'Listing updated and live on website.');
        } else {
            $baseSlug = slugify($title);
            $slug = $baseSlug;
            $chk = $pdo->prepare('SELECT id FROM listings WHERE slug = ? LIMIT 1');
            $chk->execute([$slug]);
            if ($chk->fetch()) {
                $slug = $baseSlug . '-' . bin2hex(random_bytes(2));
            }
            if ($sortOrder === 0) {
                $maxSort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM listings')->fetchColumn();
                $sortOrder = $maxSort + 1;
            }
            $stmt = $pdo->prepare(
                'INSERT INTO listings
                 (category_id, title, slug, short_description, description, image_url, badge_text,
                  learn_more_url, buy_now_url, buy_now_context, default_price, commission_type, commission_value,
                  sort_order, is_featured, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $categoryId, $title, $slug, $shortDesc, $desc, $imageUrl ?: null, $badgeText ?: null,
                $learnUrl, $buyUrl, $buyContext ?: null, $defaultPrice, $commType, $commVal,
                $sortOrder, $isFeatured, $isActive,
            ]);
            set_flash('success', 'New listed website published live!');
        }
        header('Location: ' . app_url('admin/listings.php'));
        exit;
    }

    if ($action === 'reorder_listing') {
        $id = (int)($_POST['id'] ?? 0);
        $dir = $_POST['direction'] ?? 'up';
        $all = $pdo->query('SELECT id, sort_order FROM listings ORDER BY sort_order ASC, id ASC')->fetchAll();
        $ids = array_column($all, 'id');
        $idx = array_search($id, $ids, false);
        if ($idx !== false) {
            $swapIdx = $dir === 'up' ? $idx - 1 : $idx + 1;
            if ($swapIdx >= 0 && $swapIdx < count($ids)) {
                $tmp = $ids[$idx];
                $ids[$idx] = $ids[$swapIdx];
                $ids[$swapIdx] = $tmp;
                $upd = $pdo->prepare('UPDATE listings SET sort_order = ? WHERE id = ?');
                foreach ($ids as $pos => $lid) {
                    $upd->execute([$pos + 1, $lid]);
                }
                set_flash('success', 'Listing order updated live.');
            }
        }
        header('Location: ' . app_url('admin/listings.php'));
        exit;
    }

    if ($action === 'toggle_active') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE listings SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        set_flash('success', 'Listing visibility updated.');
        header('Location: ' . app_url('admin/listings.php'));
        exit;
    }

    if ($action === 'delete_listing') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM listings WHERE id = ?')->execute([$id]);
        set_flash('success', 'Listing deleted.');
        header('Location: ' . app_url('admin/listings.php'));
        exit;
    }
}

$categories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll();
$listings = $pdo->query(
    'SELECT l.*, c.name AS category_name
     FROM listings l
     INNER JOIN categories c ON c.id = l.category_id
     ORDER BY l.sort_order ASC, l.id ASC'
)->fetchAll();

$editItem = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    foreach ($listings as $l) {
        if ((int)$l['id'] === $editId) {
            $editItem = $l;
            break;
        }
    }
}

$adminTitle = 'Listed Websites & Solutions';
$adminNav = 'listings';
include __DIR__ . '/../includes/admin_layout.php';
?>

<div class="row g-4">
  <!-- Add / Edit Form -->
  <div class="col-xl-4">
    <div class="bg-white border rounded-4 p-4 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 fw-bold mb-0"><?= $editItem ? 'Edit Listed Website' : 'Add New Listed Website' ?></h2>
        <?php if ($editItem): ?>
          <a href="<?= e(app_url('admin/listings.php')) ?>" class="btn btn-sm btn-outline-secondary rounded-pill">Cancel Edit</a>
        <?php endif; ?>
      </div>

      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_listing">
        <input type="hidden" name="id" value="<?= (int)($editItem['id'] ?? 0) ?>">

        <div class="mb-2">
          <label class="form-label small fw-semibold">Platform / Website Title *</label>
          <input type="text" name="title" class="form-control form-control-sm" value="<?= e($editItem['title'] ?? '') ?>" required>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-7">
            <label class="form-label small fw-semibold">Category *</label>
            <select name="category_id" class="form-select form-select-sm" required>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" <?= ((int)($editItem['category_id'] ?? 0) === (int)$cat['id']) ? 'selected' : '' ?>>
                  <?= e($cat['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-5">
            <label class="form-label small fw-semibold">Badge Label</label>
            <input type="text" name="badge_text" class="form-control form-control-sm" value="<?= e($editItem['badge_text'] ?? '') ?>" placeholder="Top Partner">
          </div>
        </div>

        <div class="mb-2">
          <label class="form-label small fw-semibold">Short Summary *</label>
          <textarea name="short_description" rows="2" class="form-control form-control-sm" required><?= e($editItem['short_description'] ?? '') ?></textarea>
        </div>

        <div class="mb-2">
          <label class="form-label small fw-semibold">Full Description *</label>
          <textarea name="description" rows="3" class="form-control form-control-sm" required><?= e($editItem['description'] ?? '') ?></textarea>
        </div>

        <div class="mb-2">
          <label class="form-label small fw-semibold">Learn More URL (Original Site) *</label>
          <input type="text" name="learn_more_url" class="form-control form-control-sm"
                 value="<?= e($editItem['learn_more_url'] ?? '') ?>"
                 placeholder="https://platform.com or showcase.php?slug=..." required>
        </div>

        <div class="mb-2">
          <label class="form-label small fw-semibold">Buy Now URL (Plans / Menu / Store) *</label>
          <input type="text" name="buy_now_url" class="form-control form-control-sm"
                 value="<?= e($editItem['buy_now_url'] ?? '') ?>"
                 placeholder="https://platform.com/plans or showcase.php?..." required>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-7">
            <label class="form-label small fw-semibold">Buy Now Context Label</label>
            <input type="text" name="buy_now_context" class="form-control form-control-sm"
                   value="<?= e($editItem['buy_now_context'] ?? 'Subscription Plans') ?>"
                   placeholder="Order Menu / Plans / Store">
          </div>
          <div class="col-5">
            <label class="form-label small fw-semibold">Reference Price (₹)</label>
            <input type="number" step="0.01" min="0" name="default_price" class="form-control form-control-sm"
                   value="<?= e((string)($editItem['default_price'] ?? '499.00')) ?>">
          </div>
        </div>

        <div class="row g-2 mb-2">
          <div class="col-6">
            <label class="form-label small fw-semibold">Commission Type</label>
            <select name="commission_type" class="form-select form-select-sm">
              <option value="percentage" <?= (($editItem['commission_type'] ?? '') === 'percentage') ? 'selected' : '' ?>>Percentage (%)</option>
              <option value="fixed" <?= (($editItem['commission_type'] ?? '') === 'fixed') ? 'selected' : '' ?>>Fixed Amount (₹)</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Commission Value</label>
            <input type="number" step="0.01" min="0" name="commission_value" class="form-control form-control-sm"
                   value="<?= e((string)($editItem['commission_value'] ?? '15.00')) ?>" required>
          </div>
        </div>

        <div class="mb-2">
          <label class="form-label small fw-semibold">Image URL (or Upload below)</label>
          <input type="text" name="image_url" class="form-control form-control-sm" value="<?= e($editItem['image_url'] ?? '') ?>" placeholder="assets/img/listings/edusphere.svg">
        </div>

        <div class="row g-2 mb-3">
          <div class="col-8">
            <label class="form-label small fw-semibold">Upload Image</label>
            <input type="file" name="image_file" accept="image/*" class="form-control form-control-sm">
          </div>
          <div class="col-4">
            <label class="form-label small fw-semibold">Sort Order</label>
            <input type="number" name="sort_order" class="form-control form-control-sm" value="<?= e((string)($editItem['sort_order'] ?? '0')) ?>">
          </div>
        </div>

        <div class="d-flex gap-3 mb-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_featured" id="isFeaturedChk" value="1"
                   <?= !empty($editItem['is_featured']) ? 'checked' : '' ?>>
            <label class="form-check-label small" for="isFeaturedChk">Featured</label>
          </div>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_active" id="isActiveChk" value="1"
                   <?= ($editItem === null || !empty($editItem['is_active'])) ? 'checked' : '' ?>>
            <label class="form-check-label small" for="isActiveChk">Active on Live Site</label>
          </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 rounded-pill fw-semibold">
          <i class="bi bi-check2-circle me-1"></i><?= $editItem ? 'Update Listing' : 'Publish Listing' ?>
        </button>
      </form>
    </div>
  </div>

  <!-- Listings Table -->
  <div class="col-xl-8">
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
      <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">All Listed Websites (<?= count($listings) ?>)</h2>
        <span class="small text-muted">Changes reflect live immediately</span>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>Order</th>
              <th>Website &amp; URLs</th>
              <th>Commission</th>
              <th>Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($listings as $item): ?>
              <tr>
                <td class="text-nowrap">
                  <form method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reorder_listing">
                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                    <button type="submit" name="direction" value="up" class="btn btn-light btn-sm px-1" title="Move Up"><i class="bi bi-arrow-up"></i></button>
                    <button type="submit" name="direction" value="down" class="btn btn-light btn-sm px-1" title="Move Down"><i class="bi bi-arrow-down"></i></button>
                  </form>
                  <span class="ms-1 text-muted">#<?= (int)$item['sort_order'] ?></span>
                </td>
                <td>
                  <div class="fw-bold">
                    <?= e($item['title']) ?>
                    <?php if ($item['is_featured']): ?>
                      <span class="badge bg-warning text-dark ms-1">Featured</span>
                    <?php endif; ?>
                  </div>
                  <div class="text-muted" style="font-size:0.75rem;"><?= e($item['category_name']) ?> &bull; <?= e($item['buy_now_context']) ?></div>
                  <div class="mt-1 d-flex flex-wrap gap-2" style="font-size:0.72rem;">
                    <a href="<?= e(resolve_target_url($item['learn_more_url'])) ?>" target="_blank" class="text-decoration-none">
                      <i class="bi bi-box-arrow-up-right"></i> Learn More
                    </a>
                    <a href="<?= e(resolve_target_url($item['buy_now_url'])) ?>" target="_blank" class="text-decoration-none text-success">
                      <i class="bi bi-cart"></i> Buy Now
                    </a>
                  </div>
                </td>
                <td>
                  <span class="badge bg-success-subtle text-success rounded-pill">
                    <?= e(format_commission_badge($item['commission_type'], (float)$item['commission_value'])) ?>
                  </span>
                </td>
                <td>
                  <form method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                    <button type="submit" class="btn btn-sm rounded-pill <?= $item['is_active'] ? 'btn-success' : 'btn-outline-secondary' ?>">
                      <?= $item['is_active'] ? 'Live' : 'Hidden' ?>
                    </button>
                  </form>
                </td>
                <td class="text-end text-nowrap">
                  <a href="<?= e(app_url('admin/listings.php?edit=' . (int)$item['id'])) ?>" class="btn btn-sm btn-outline-primary rounded-pill">Edit</a>
                  <form method="POST" class="d-inline" onsubmit="return confirm('Delete this listing permanently?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_listing">
                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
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
