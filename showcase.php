<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$pdo = db();
$slug = trim((string)($_GET['slug'] ?? ''));
$mode = ($_GET['mode'] ?? 'learn') === 'buy' ? 'buy' : 'learn';

$stmt = $pdo->prepare(
    'SELECT l.*, c.name AS category_name, c.slug AS category_slug, c.icon_class AS category_icon
     FROM listings l
     INNER JOIN categories c ON c.id = l.category_id
     WHERE l.slug = ? AND l.is_active = 1
     LIMIT 1'
);
$stmt->execute([$slug]);
$listing = $stmt->fetch();

if (!$listing) {
    http_response_code(404);
    $pageTitle = 'Platform Not Found';
    include __DIR__ . '/includes/public_header.php';
    echo '<div class="container py-5 text-center"><h2>Listed platform not found</h2><a href="' . e(app_url('index.php')) . '" class="btn btn-primary mt-3 rounded-pill">Back to Directory</a></div>';
    include __DIR__ . '/includes/public_footer.php';
    exit;
}

// Persist affiliate click attribution if passed via query string
$clickToken = trim((string)($_GET['aff_click'] ?? ($_COOKIE['am_aff_ref'] ?? '')));
if (!empty($_GET['aff_click'])) {
    setcookie('am_aff_ref', $clickToken, time() + 86400 * 30, '/');
}

$orderSuccess = null;
$orderError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode === 'buy') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $orderError = 'Security token expired. Please try again.';
    } else {
        $selectedPrice = (float)($_POST['plan_price'] ?? $listing['default_price']);
        $planName = trim((string)($_POST['plan_name'] ?? $listing['buy_now_context']));
        $customerEmail = trim((string)($_POST['customer_email'] ?? ''));

        if ($selectedPrice <= 0) {
            $selectedPrice = (float)$listing['default_price'];
        }

        // Check affiliate attribution via click token
        $attributedAgentId = 0;
        $clickId = null;

        if ($clickToken !== '') {
            $cStmt = $pdo->prepare(
                'SELECT id, agent_id, listing_id FROM affiliate_clicks WHERE click_token = ? LIMIT 1'
            );
            $cStmt->execute([$clickToken]);
            $clickRow = $cStmt->fetch();
            if ($clickRow) {
                $clickId = (int)$clickRow['id'];
                $attributedAgentId = (int)$clickRow['agent_id'];
            }
        }

        if ($attributedAgentId > 0) {
            $conv = record_conversion($pdo, [
                'click_id' => $clickId,
                'agent_id' => $attributedAgentId,
                'listing_id' => (int)$listing['id'],
                'order_amount' => $selectedPrice,
                'status' => 'approved',
                'notes' => $planName . ($customerEmail !== '' ? ' (' . $customerEmail . ')' : ''),
            ]);
            $orderSuccess = [
                'order_id' => $conv['external_order_id'],
                'amount' => $selectedPrice,
                'plan' => $planName,
                'commission_attributed' => true,
                'commission_amount' => $conv['commission_amount'],
            ];
        } else {
            $orderSuccess = [
                'order_id' => 'DIR-' . strtoupper(bin2hex(random_bytes(4))),
                'amount' => $selectedPrice,
                'plan' => $planName,
                'commission_attributed' => false,
                'commission_amount' => 0,
            ];
        }
    }
}

$pageTitle = $listing['title'] . ($mode === 'buy' ? ' — ' . ($listing['buy_now_context'] ?: 'Buy Now') : ' — Overview');
$activeNav = 'listings';
include __DIR__ . '/includes/public_header.php';

$basePrice = (float)$listing['default_price'];
$plans = [
    ['name' => 'Starter / Standard (' . ($listing['buy_now_context'] ?: 'Option') . ')', 'price' => $basePrice],
    ['name' => 'Pro / Family Bundle', 'price' => round($basePrice * 1.8, 2)],
    ['name' => 'Enterprise / Annual Pack', 'price' => round($basePrice * 3.5, 2)],
];
?>

<main class="container py-4">
  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small">
      <li class="breadcrumb-item"><a href="<?= e(app_url('index.php')) ?>">Directory</a></li>
      <li class="breadcrumb-item"><?= e($listing['category_name']) ?></li>
      <li class="breadcrumb-item active"><?= e($listing['title']) ?></li>
    </ol>
  </nav>

  <?php if ($clickToken !== ''): ?>
    <div class="alert alert-info border-0 shadow-sm rounded-4 d-flex align-items-center gap-2 mb-4">
      <i class="bi bi-link-45deg fs-4"></i>
      <div class="small">
        <strong>Partner Referral Active:</strong> Purchases completed on this page will automatically calculate and credit the referring agent's commission.
      </div>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="ed-surface-card overflow-hidden shadow-sm">
        <div class="ratio ratio-16x9 bg-dark">
          <img src="<?= e(resolve_target_url($listing['image_url'] ?: 'assets/img/listings/edusphere.svg')) ?>"
               alt="<?= e($listing['title']) ?>"
               class="object-fit-cover w-100 h-100">
        </div>
        <div class="p-4">
          <div class="d-flex flex-wrap gap-2 mb-2">
            <span class="badge rounded-1 px-3 py-2" style="background: var(--ed-cream-lime); color: var(--ed-ink); border: 1px solid var(--ed-border-light);">
              <i class="bi <?= e($listing['category_icon']) ?> me-1"></i><?= e($listing['category_name']) ?>
            </span>
            <?php if (!empty($listing['badge_text'])): ?>
              <span class="badge rounded-1 px-3 py-2" style="background: var(--ed-black); color: var(--ed-cream);"><?= e($listing['badge_text']) ?></span>
            <?php endif; ?>
          </div>
          <h1 class="h2 ed-serif fw-bold mb-3"><?= e($listing['title']) ?></h1>
          <p class="lead fs-6 mb-3" style="color: var(--ed-muted);"><?= e($listing['short_description']) ?></p>
          <p class="mb-4" style="color: var(--ed-ink);"><?= nl2br(e($listing['description'])) ?></p>

          <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(app_url('showcase.php?slug=' . urlencode($listing['slug']) . '&mode=learn' . ($clickToken ? '&aff_click=' . urlencode($clickToken) : ''))) ?>"
               class="btn <?= $mode === 'learn' ? 'btn-ed-dark' : 'btn-outline-dark' ?> px-4">
              <i class="bi bi-info-circle me-1"></i>Learn More View
            </a>
            <a href="<?= e(app_url('showcase.php?slug=' . urlencode($listing['slug']) . '&mode=buy' . ($clickToken ? '&aff_click=' . urlencode($clickToken) : ''))) ?>"
               class="btn <?= $mode === 'buy' ? 'btn-ah-buy' : 'btn-outline-dark' ?> px-4">
              <i class="bi bi-cart-check me-1"></i>Buy Now (<?= e($listing['buy_now_context'] ?: 'Order') ?>)
            </a>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <?php if ($mode === 'buy'): ?>
        <div class="ed-surface-card p-4 shadow-sm">
          <span class="ed-eyebrow mb-2" style="color: var(--ed-terracotta-dark);">Direct Action Portal</span>
          <h2 class="h3 ed-serif fw-bold mb-1"><?= e($listing['buy_now_context'] ?: 'Select Plan / Order') ?></h2>
          <p class="small mb-4" style="color: var(--ed-muted);">Complete a direct purchase or subscription on <?= e($listing['title']) ?>.</p>

          <?php if ($orderError): ?>
            <div class="alert alert-danger"><?= e($orderError) ?></div>
          <?php endif; ?>

          <?php if ($orderSuccess): ?>
            <div class="alert alert-success border-0 rounded-3 p-4">
              <h3 class="h5 ed-serif fw-bold mb-2"><i class="bi bi-check-circle-fill me-2"></i>Order Confirmed!</h3>
              <p class="mb-2 small">Order Reference: <strong><?= e($orderSuccess['order_id']) ?></strong></p>
              <p class="mb-2 small">Selection: <strong><?= e($orderSuccess['plan']) ?></strong></p>
              <p class="mb-0 small">Total Paid: <strong><?= e(format_money((float)$orderSuccess['amount'])) ?></strong></p>
              <?php if ($orderSuccess['commission_attributed']): ?>
                <hr>
                <p class="mb-0 small text-success-emphasis">
                  <i class="bi bi-award-fill me-1"></i>Affiliate conversion recorded! Partner commission credited:
                  <strong><?= e(format_money((float)$orderSuccess['commission_amount'])) ?></strong>
                </p>
              <?php endif; ?>
            </div>
            <a href="<?= e(app_url('index.php')) ?>" class="btn btn-ed-dark w-100 mt-2">Return to Directory</a>
          <?php else: ?>
            <form method="POST">
              <?= csrf_field() ?>
              <div class="mb-3">
                <label class="form-label fw-semibold small">Choose Option / Package</label>
                <div class="d-grid gap-2">
                  <?php foreach ($plans as $idx => $plan): ?>
                    <label class="border rounded-2 p-3 d-flex justify-content-between align-items-center bg-white" style="cursor:pointer;">
                      <span class="d-flex align-items-center gap-2">
                        <input class="form-check-input mt-0" type="radio" name="plan_choice"
                               value="<?= $idx ?>" <?= $idx === 0 ? 'checked' : '' ?>
                               onclick="document.getElementById('planPriceInput').value='<?= e((string)$plan['price']) ?>'; document.getElementById('planNameInput').value='<?= e($plan['name']) ?>';">
                        <span class="small fw-semibold"><?= e($plan['name']) ?></span>
                      </span>
                      <span class="fw-bold" style="color: var(--ed-terracotta-dark);"><?= e(format_money((float)$plan['price'])) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
                <input type="hidden" id="planPriceInput" name="plan_price" value="<?= e((string)$plans[0]['price']) ?>">
                <input type="hidden" id="planNameInput" name="plan_name" value="<?= e($plans[0]['name']) ?>">
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold small">Customer Email</label>
                <input type="email" name="customer_email" class="form-control bg-white" placeholder="you@example.com" required>
              </div>

              <button type="submit" class="btn btn-ah-buy btn-lg w-100 fw-semibold">
                <i class="bi bi-bag-check-fill me-1"></i>Complete Purchase Now
              </button>
            </form>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="ed-surface-card p-4 shadow-sm">
          <h2 class="h4 ed-serif fw-bold mb-3">Platform Highlights</h2>
          <ul class="list-unstyled d-grid gap-3 small mb-4" style="color: var(--ed-muted);">
            <li><i class="bi bi-check-circle-fill text-success me-2"></i>Verified listing in <strong><?= e($listing['category_name']) ?></strong></li>
            <li><i class="bi bi-check-circle-fill text-success me-2"></i>Direct destination: <strong><?= e($listing['buy_now_context'] ?: 'Instant Access') ?></strong></li>
            <li><i class="bi bi-check-circle-fill text-success me-2"></i>Reference pricing starting at <strong><?= e(format_money($basePrice)) ?></strong></li>
            <li><i class="bi bi-check-circle-fill text-success me-2"></i>Partner affiliate rate: <strong><?= e(format_commission_badge($listing['commission_type'], (float)$listing['commission_value'])) ?></strong></li>
          </ul>
          <a href="<?= e(app_url('showcase.php?slug=' . urlencode($listing['slug']) . '&mode=buy' . ($clickToken ? '&aff_click=' . urlencode($clickToken) : ''))) ?>"
             class="btn btn-ah-buy btn-lg w-100 fw-semibold mb-2">
            Proceed to Buy Now <i class="bi bi-arrow-right ms-1"></i>
          </a>
          <a href="<?= e(app_url('index.php')) ?>" class="btn btn-outline-dark w-100">Back to Marketplace</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
