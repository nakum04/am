<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

if (current_agent()) {
    header('Location: ' . app_url('agent/dashboard.php'));
    exit;
}

$errors = [];
$registeredSuccess = false;
$form = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'company_name' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } else {
        $form['full_name'] = trim((string)($_POST['full_name'] ?? ''));
        $form['email'] = strtolower(trim((string)($_POST['email'] ?? '')));
        $form['phone'] = trim((string)($_POST['phone'] ?? ''));
        $form['company_name'] = trim((string)($_POST['company_name'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if ($form['full_name'] === '' || strlen($form['full_name']) < 2) {
            $errors[] = 'Please enter your full name.';
        }
        if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            $pdo = db();
            $chk = $pdo->prepare('SELECT id FROM agents WHERE email = ? LIMIT 1');
            $chk->execute([$form['email']]);
            if ($chk->fetch()) {
                $errors[] = 'An agent account with this email already exists.';
            } else {
                $agentCode = generate_agent_code($pdo);
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $ins = $pdo->prepare(
                    "INSERT INTO agents (agent_code, full_name, email, phone, company_name, password_hash, status, created_by_admin)
                     VALUES (?, ?, ?, ?, ?, ?, 'pending', 0)"
                );
                $ins->execute([
                    $agentCode,
                    $form['full_name'],
                    $form['email'],
                    $form['phone'] !== '' ? $form['phone'] : null,
                    $form['company_name'] !== '' ? $form['company_name'] : null,
                    $hash,
                ]);
                $registeredSuccess = true;
            }
        }
    }
}

$pageTitle = 'Partner Agent Registration';
$activeNav = 'register';
include __DIR__ . '/includes/public_header.php';
?>

<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
      <div class="ed-surface-card p-4 p-md-5 shadow-sm">
        <div class="text-center mb-4">
          <div class="d-inline-flex align-items-center justify-content-center rounded-3 overflow-hidden bg-white border shadow-sm mb-3" style="width:72px;height:72px;">
            <img src="<?= e(rel_url('assets/img/m1.png')) ?>?v=3" alt="AffiliateHub Logo" class="w-100 h-100" style="object-fit:contain;transform:scale(1.2);">
          </div>
          <div class="fw-bold fs-4 mb-1" style="letter-spacing:-0.02em;"><?= render_brand_wordmark(setting('site_name', 'AffiliateHub')) ?></div>
          <div><span class="ed-eyebrow mb-2" style="color: var(--primary-accent);">Partner Program</span></div>
          <h1 class="h2 ed-serif fw-bold mb-1">Apply as an Affiliate Agent</h1>
          <p class="small mb-0" style="color: var(--ed-muted);">Register to generate personalized tracking links and earn commissions on verified platforms.</p>
        </div>

        <?php if ($registeredSuccess): ?>
          <div class="alert alert-warning border-0 rounded-3 p-4 mb-4">
            <h2 class="h5 ed-serif fw-bold mb-2"><i class="bi bi-hourglass-split me-2"></i>Application Submitted — Pending Approval</h2>
            <p class="small mb-2">
              Thank you, <strong><?= e($form['full_name']) ?></strong>! Your partner agent account has been created with <strong>Pending</strong> status.
            </p>
            <p class="small mb-0">
              For marketplace quality, self-registered agents cannot sign in until an administrator reviews and approves your account.
            </p>
          </div>
          <div class="d-grid gap-2">
            <a href="<?= e(app_url('index.php')) ?>" class="btn btn-ed-dark fw-semibold">Browse Listed Platforms</a>
            <a href="<?= e(app_url('agent-login.php')) ?>" class="btn btn-outline-dark">Go to Agent Sign In</a>
          </div>
        <?php else: ?>
          <?php if (!empty($errors)): ?>
            <div class="alert alert-danger rounded-2">
              <ul class="mb-0 small ps-3">
                <?php foreach ($errors as $err): ?>
                  <li><?= e($err) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <form method="POST" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
              <label class="form-label fw-semibold small">Full Name <span class="text-danger">*</span></label>
              <input type="text" name="full_name" class="form-control bg-white" value="<?= e($form['full_name']) ?>" required>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold small">Email Address <span class="text-danger">*</span></label>
              <input type="email" name="email" class="form-control bg-white" value="<?= e($form['email']) ?>" required>
            </div>
            <div class="row g-3 mb-3">
              <div class="col-sm-6">
                <label class="form-label fw-semibold small">Phone / WhatsApp</label>
                <input type="text" name="phone" class="form-control bg-white" value="<?= e($form['phone']) ?>" placeholder="+1-555-0100">
              </div>
              <div class="col-sm-6">
                <label class="form-label fw-semibold small">Company / Channel</label>
                <input type="text" name="company_name" class="form-control bg-white" value="<?= e($form['company_name']) ?>" placeholder="Optional">
              </div>
            </div>
            <div class="row g-3 mb-4">
              <div class="col-sm-6">
                <label class="form-label fw-semibold small">Password <span class="text-danger">*</span></label>
                <input type="password" name="password" class="form-control bg-white" minlength="8" required>
              </div>
              <div class="col-sm-6">
                <label class="form-label fw-semibold small">Confirm Password <span class="text-danger">*</span></label>
                <input type="password" name="confirm_password" class="form-control bg-white" minlength="8" required>
              </div>
            </div>
            <button type="submit" class="btn btn-ed-terracotta btn-lg w-100 fw-semibold">
              <i class="bi bi-person-plus-fill me-1"></i>Submit Agent Application
            </button>
          </form>

          <p class="text-center small mt-4 mb-0" style="color: var(--ed-muted);">
            Already approved? <a href="<?= e(app_url('agent-login.php')) ?>" class="fw-semibold text-decoration-none" style="color: var(--ed-ink);">Sign in to Agent Dashboard</a>
          </p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
