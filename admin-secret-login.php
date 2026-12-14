<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

if (current_admin()) {
    header('Location: ' . app_url('admin/index.php'));
    exit;
}

$error = '';
$identity = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $identity = trim((string)($_POST['identity'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $stmt = db()->prepare('SELECT * FROM admins WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$identity, strtolower($identity)]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$admin['id'];
            header('Location: ' . app_url('admin/index.php'));
            exit;
        }
        $error = 'Invalid administrator credentials.';
    }
}

$siteName = setting('site_name', 'AffiliateHub');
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
  <meta name="robots" content="noindex, nofollow">
  <title>Admin Access — <?= e($siteName) ?></title>
  <link rel="icon" type="image/png" href="<?= e(rel_url('assets/icons/m1.png')) ?>?v=3">
  <link rel="shortcut icon" href="<?= e(rel_url('assets/icons/m1.png')) ?>?v=3">
  <link rel="apple-touch-icon" href="<?= e(rel_url('assets/icons/m1.png')) ?>?v=3">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body {
      min-height: 100vh;
      display: grid;
      place-items: center;
      background: linear-gradient(135deg, #132644 0%, #00A8D6 60%, #22C55E 100%);
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
      padding: 20px;
    }
    .ed-serif { font-family: 'Cormorant Garamond', Georgia, serif; }
  </style>
</head>
<body>
  <div class="card border-0 shadow-lg rounded-3 p-4 p-md-5" style="max-width: 430px; width: 100%; background: #FFFFFF; color: #132644;">
    <div class="text-center mb-4">
      <div class="d-inline-flex align-items-center justify-content-center rounded-3 overflow-hidden bg-white border shadow-sm mb-3"
           style="width:76px;height:76px;">
        <img src="<?= e(rel_url('assets/img/m1.png')) ?>?v=3" alt="<?= e($siteName) ?> Logo" class="w-100 h-100" style="object-fit:contain;transform:scale(1.2);">
      </div>
      <div class="fw-bold fs-4 mb-1" style="letter-spacing:-0.02em;"><?= render_brand_wordmark($siteName) ?></div>
      <h1 class="h4 ed-serif fw-bold mb-1" style="color: #132644;">Master Admin Access</h1>
      <p class="small mb-0" style="color: #64748B;">Authorized administrators only</p>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger small py-2"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Username or Email</label>
        <input type="text" name="identity" class="form-control form-control-lg bg-white" value="<?= e($identity) ?>" required autofocus>
      </div>
      <div class="mb-4">
        <label class="form-label small fw-semibold">Password</label>
        <input type="password" name="password" class="form-control form-control-lg bg-white" required>
      </div>
      <button type="submit" class="btn btn-lg w-100 fw-semibold" style="background:#00A8D6;color:#fff;border-radius:8px;">
        <i class="bi bi-box-arrow-in-right me-1"></i>Sign In to Admin Panel
      </button>
    </form>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= e(rel_url('assets/js/pwa.js')) ?>?v=9"></script>
</body>
</html>
