<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

if (current_agent()) {
    header('Location: ' . app_url('agent/dashboard.php'));
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');

        $stmt = db()->prepare('SELECT * FROM agents WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $agentRow = $stmt->fetch();

        if (!$agentRow || !password_verify($password, $agentRow['password_hash'])) {
            $error = 'Invalid email address or password.';
        } elseif ($agentRow['status'] === 'pending') {
            $error = 'Your agent account is currently pending administrator approval. You cannot sign in until your account is approved.';
        } elseif ($agentRow['status'] === 'rejected') {
            $error = 'Your agent application was not approved. Please contact support for details.';
        } elseif ($agentRow['status'] === 'suspended') {
            $error = 'Your agent account is currently suspended. Please contact support.';
        } else {
            session_regenerate_id(true);
            $_SESSION['agent_id'] = (int)$agentRow['id'];
            set_flash('success', 'Welcome back, ' . $agentRow['full_name'] . '!');
            header('Location: ' . app_url('agent/dashboard.php'));
            exit;
        }
    }
}

$pageTitle = 'Partner Agent Sign In';
$activeNav = 'login';
include __DIR__ . '/includes/public_header.php';
?>

<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-7 col-lg-5">
      <div class="ed-surface-card p-4 p-md-5 shadow-sm">
        <div class="text-center mb-4">
          <div class="d-inline-flex align-items-center justify-content-center rounded-3 overflow-hidden bg-white border shadow-sm mb-3" style="width:72px;height:72px;">
            <img src="<?= e(rel_url('assets/img/m1.png')) ?>?v=3" alt="AffiliateHub Logo" class="w-100 h-100" style="object-fit:contain;transform:scale(1.2);">
          </div>
          <div class="fw-bold fs-4 mb-1" style="letter-spacing:-0.02em;"><?= render_brand_wordmark(setting('site_name', 'AffiliateHub')) ?></div>
          <div><span class="ed-eyebrow mb-2" style="color: var(--primary-accent);">Partner Access</span></div>
          <h1 class="h2 ed-serif fw-bold mb-1">Partner Agent Sign In</h1>
          <p class="small mb-0" style="color: var(--ed-muted);">Access your affiliate tracking links, share analytics, and commission earnings.</p>
        </div>

        <?php if ($error !== ''): ?>
          <div class="alert alert-danger small rounded-2">
            <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($error) ?>
          </div>
        <?php endif; ?>

        <form method="POST">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Email Address</label>
            <input type="email" name="email" class="form-control form-control-lg bg-white" value="<?= e($email) ?>" required autofocus>
          </div>
          <div class="mb-4">
            <label class="form-label fw-semibold small">Password</label>
            <input type="password" name="password" class="form-control form-control-lg bg-white" required>
          </div>
          <button type="submit" class="btn btn-ed-dark btn-lg w-100 fw-semibold">
            Sign In to Dashboard
          </button>
        </form>

        <div class="text-center mt-4 pt-3 border-top">
          <p class="small mb-2" style="color: var(--ed-muted);">New to our partner network?</p>
          <a href="<?= e(app_url('agent-register.php')) ?>" class="btn btn-ed-terracotta btn-sm px-4 fw-semibold">
            Register as Partner Agent
          </a>
        </div>
      </div>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
