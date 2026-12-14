<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/categories.php'));
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_category') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $icon = trim((string)($_POST['icon_class'] ?? 'bi-grid'));
        $desc = trim((string)($_POST['description'] ?? ''));
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            set_flash('danger', 'Category name is required.');
            header('Location: ' . app_url('admin/categories.php'));
            exit;
        }

        if ($id > 0) {
            $pdo->prepare('UPDATE categories SET name = ?, icon_class = ?, description = ?, sort_order = ?, is_active = ? WHERE id = ?')
                ->execute([$name, $icon ?: 'bi-grid', $desc ?: null, $sortOrder, $isActive, $id]);
            set_flash('success', 'Category updated.');
        } else {
            $slug = slugify($name);
            $chk = $pdo->prepare('SELECT id FROM categories WHERE slug = ? LIMIT 1');
            $chk->execute([$slug]);
            if ($chk->fetch()) {
                $slug .= '-' . bin2hex(random_bytes(2));
            }
            if ($sortOrder === 0) {
                $sortOrder = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories')->fetchColumn();
            }
            $pdo->prepare('INSERT INTO categories (name, slug, icon_class, description, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$name, $slug, $icon ?: 'bi-grid', $desc ?: null, $sortOrder, $isActive]);
            set_flash('success', 'Category created.');
        }
        header('Location: ' . app_url('admin/categories.php'));
        exit;
    }

    if ($action === 'reorder_category') {
        $id = (int)($_POST['id'] ?? 0);
        $dir = $_POST['direction'] ?? 'up';
        $all = $pdo->query('SELECT id FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_COLUMN);
        $idx = array_search($id, $all, false);
        if ($idx !== false) {
            $swap = $dir === 'up' ? $idx - 1 : $idx + 1;
            if ($swap >= 0 && $swap < count($all)) {
                [$all[$idx], $all[$swap]] = [$all[$swap], $all[$idx]];
                $upd = $pdo->prepare('UPDATE categories SET sort_order = ? WHERE id = ?');
                foreach ($all as $pos => $cid) {
                    $upd->execute([$pos + 1, $cid]);
                }
                set_flash('success', 'Category order updated.');
            }
        }
        header('Location: ' . app_url('admin/categories.php'));
        exit;
    }

    if ($action === 'delete_category') {
        $id = (int)($_POST['id'] ?? 0);
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM listings WHERE category_id = ?');
        $countStmt->execute([$id]);
        if ((int)$countStmt->fetchColumn() > 0) {
            set_flash('warning', 'Cannot delete a category that still has listings. Reassign or delete its listings first.');
        } else {
            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            set_flash('success', 'Category deleted.');
        }
        header('Location: ' . app_url('admin/categories.php'));
        exit;
    }
}

$categories = $pdo->query(
    'SELECT c.*, COUNT(l.id) AS listing_count
     FROM categories c
     LEFT JOIN listings l ON l.category_id = c.id
     GROUP BY c.id
     ORDER BY c.sort_order ASC, c.id ASC'
)->fetchAll();

$editCat = null;
if (isset($_GET['edit'])) {
    foreach ($categories as $c) {
        if ((int)$c['id'] === (int)$_GET['edit']) {
            $editCat = $c;
            break;
        }
    }
}

$adminTitle = 'Manage Categories';
$adminNav = 'categories';
include __DIR__ . '/../includes/admin_layout.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="bg-white border rounded-4 p-4 shadow-sm">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 fw-bold mb-0"><?= $editCat ? 'Edit Category' : 'Add Category' ?></h2>
        <?php if ($editCat): ?>
          <a href="<?= e(app_url('admin/categories.php')) ?>" class="btn btn-sm btn-outline-secondary rounded-pill">Cancel</a>
        <?php endif; ?>
      </div>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_category">
        <input type="hidden" name="id" value="<?= (int)($editCat['id'] ?? 0) ?>">

        <div class="mb-2">
          <label class="form-label small fw-semibold">Category Name *</label>
          <input type="text" name="name" class="form-control form-control-sm" value="<?= e($editCat['name'] ?? '') ?>" required>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Bootstrap Icon Class</label>
          <input type="text" name="icon_class" class="form-control form-control-sm" value="<?= e($editCat['icon_class'] ?? 'bi-grid-fill') ?>">
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Description</label>
          <textarea name="description" rows="2" class="form-control form-control-sm"><?= e($editCat['description'] ?? '') ?></textarea>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Sort Order</label>
          <input type="number" name="sort_order" class="form-control form-control-sm" value="<?= e((string)($editCat['sort_order'] ?? '0')) ?>">
        </div>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="is_active" id="catActive" value="1"
                 <?= ($editCat === null || !empty($editCat['is_active'])) ? 'checked' : '' ?>>
          <label class="form-check-label small" for="catActive">Active on Live Site</label>
        </div>
        <button type="submit" class="btn btn-primary w-100 rounded-pill fw-semibold">
          <?= $editCat ? 'Update Category' : 'Create Category' ?>
        </button>
      </form>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
      <div class="px-4 py-3 border-bottom">
        <h2 class="h6 fw-bold mb-0">Categories (<?= count($categories) ?>)</h2>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>Order</th>
              <th>Category</th>
              <th class="text-center">Listings</th>
              <th>Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($categories as $c): ?>
              <tr>
                <td class="text-nowrap">
                  <form method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reorder_category">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <button type="submit" name="direction" value="up" class="btn btn-light btn-sm px-1"><i class="bi bi-arrow-up"></i></button>
                    <button type="submit" name="direction" value="down" class="btn btn-light btn-sm px-1"><i class="bi bi-arrow-down"></i></button>
                  </form>
                  <span class="ms-1 text-muted">#<?= (int)$c['sort_order'] ?></span>
                </td>
                <td>
                  <div class="fw-bold"><i class="bi <?= e($c['icon_class']) ?> me-1 text-primary"></i><?= e($c['name']) ?></div>
                  <div class="text-muted" style="font-size:0.75rem;"><?= e($c['description'] ?? '') ?></div>
                </td>
                <td class="text-center"><span class="badge bg-light text-dark border"><?= (int)$c['listing_count'] ?></span></td>
                <td>
                  <span class="badge rounded-pill <?= $c['is_active'] ? 'bg-success' : 'bg-secondary' ?>">
                    <?= $c['is_active'] ? 'Active' : 'Hidden' ?>
                  </span>
                </td>
                <td class="text-end text-nowrap">
                  <a href="<?= e(app_url('admin/categories.php?edit=' . (int)$c['id'])) ?>" class="btn btn-sm btn-outline-primary rounded-pill">Edit</a>
                  <form method="POST" class="d-inline" onsubmit="return confirm('Delete this category?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_category">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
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
