<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

$agent = require_agent();
$pdo = db();
$agentId = (int)$agent['id'];

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Security token mismatch.');
    } else {
        $phone = trim((string)($_POST['phone'] ?? ''));
        $company = trim((string)($_POST['company_name'] ?? ''));
        $upd = $pdo->prepare('UPDATE agents SET phone = ?, company_name = ? WHERE id = ?');
        $upd->execute([$phone !== '' ? $phone : null, $company !== '' ? $company : null, $agentId]);
        set_flash('success', 'Profile details updated.');
        header('Location: ' . app_url('agent/dashboard.php'));
        exit;
    }
}

$period = $_GET['period'] ?? 'all';
if (!in_array($period, ['day', 'month', 'year', 'all'], true)) {
    $period = 'all';
}

$earnings = get_agent_earnings_summary($pdo, $agentId);

$dateFilterSql = '';
$periodLabel = 'From Beginning (All-Time)';
if ($period === 'day') {
    $dateFilterSql = ' AND c.converted_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)';
    $periodLabel = 'Last Day (24 Hours)';
} elseif ($period === 'month') {
    $dateFilterSql = ' AND c.converted_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)';
    $periodLabel = 'Last Month (30 Days)';
} elseif ($period === 'year') {
    $dateFilterSql = ' AND c.converted_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)';
    $periodLabel = 'Last Year (365 Days)';
}

// Conversion ledger for selected period
$convStmt = $pdo->prepare(
    "SELECT c.*, l.title AS listing_title, l.slug AS listing_slug
     FROM conversions c
     INNER JOIN listings l ON l.id = c.listing_id
     WHERE c.agent_id = ? {$dateFilterSql}
     ORDER BY c.converted_at DESC
     LIMIT 100"
);
$convStmt->execute([$agentId]);
$conversions = $convStmt->fetchAll();

// Exact shared websites & share counts for this agent
$sharedStmt = $pdo->prepare(
    "SELECT al.id AS affiliate_link_id, al.listing_id, al.share_token, al.share_count, al.last_shared_at,
            l.title AS listing_title, l.slug AS listing_slug, l.commission_type, l.commission_value,
            cat.name AS category_name,
            (SELECT COUNT(*) FROM affiliate_clicks ac WHERE ac.affiliate_link_id = al.id) AS total_clicks,
            (SELECT COUNT(*) FROM conversions cv WHERE cv.agent_id = al.agent_id AND cv.listing_id = al.listing_id AND cv.status IN ('approved','paid')) AS total_conversions,
            (SELECT COALESCE(SUM(cv.commission_amount), 0) FROM conversions cv WHERE cv.agent_id = al.agent_id AND cv.listing_id = al.listing_id AND cv.status IN ('approved','paid')) AS total_earned
     FROM affiliate_links al
     INNER JOIN listings l ON l.id = al.listing_id
     INNER JOIN categories cat ON cat.id = l.category_id
     WHERE al.agent_id = ?
     ORDER BY al.share_count DESC, al.last_shared_at DESC"
);
$sharedStmt->execute([$agentId]);
$sharedWebsites = $sharedStmt->fetchAll();

// Active listings available to share right from dashboard
$allListings = $pdo->query(
    'SELECT l.id, l.title, l.commission_type, l.commission_value, c.name AS category_name
     FROM listings l
     INNER JOIN categories c ON c.id = l.category_id
     WHERE l.is_active = 1
     ORDER BY l.sort_order ASC, l.id DESC'
)->fetchAll();

$totalSharesAll = array_sum(array_map(fn($r) => (int)$r['share_count'], $sharedWebsites));
$totalClicksAll = array_sum(array_map(fn($r) => (int)$r['total_clicks'], $sharedWebsites));

$pageTitle = 'Agent Dashboard & Earnings';
$activeNav = 'dashboard';
include __DIR__ . '/../includes/public_header.php';
?>

<main class="container py-4">
  <!-- Agent Header Banner -->
  <div class="ed-band-gradient rounded-3 p-4 p-md-5 mb-4 shadow-sm" style="border: 1px solid rgba(255,255,255,0.18);">
    <div class="row align-items-center g-3">
      <div class="col-md-8">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
          <span class="badge rounded-1 px-3 py-2" style="background: var(--accent-green); color: #fff;">
            <i class="bi bi-patch-check-fill me-1"></i>Approved Partner Agent
          </span>
          <span class="badge rounded-1 px-3 py-2" style="background: rgba(255,255,255,0.16); color: #fff; border: 1px solid rgba(255,255,255,0.28);">
            Agent Code: <strong><?= e($agent['agent_code']) ?></strong>
          </span>
          <?php if ($agent['commission_override_type'] !== 'default' && $agent['commission_override_value'] !== null): ?>
            <span class="badge rounded-1 px-3 py-2" style="background: var(--accent-gold); color: #132644;">
              Custom Agent Rate: <?= e(format_commission_badge($agent['commission_override_type'], (float)$agent['commission_override_value'])) ?>
            </span>
          <?php endif; ?>
        </div>
        <h1 class="display-6 ed-serif fw-bold mb-1" style="color: #fff;">Welcome, <?= e($agent['full_name']) ?></h1>
        <p class="small mb-0" style="color: rgba(248, 250, 252, 0.88);">
          Track your commissions across Last Day, Last Month, Last Year, and From Beginning, and monitor exact share counts per listed website.
        </p>
      </div>
      <div class="col-md-4 text-md-end">
        <a href="<?= e(app_url('index.php#listings-section')) ?>" class="btn btn-ed-cream fw-semibold">
          <i class="bi bi-share-fill me-1"></i>Browse &amp; Share Websites
        </a>
      </div>
    </div>
  </div>

  <!-- Earnings Section -->
  <section id="earnings-section" class="mb-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
      <div>
        <h2 class="h3 ed-serif fw-bold mb-0"><i class="bi bi-cash-stack me-2" style="color: var(--ed-terracotta-dark);"></i>Earnings Analytics</h2>
        <p class="small mb-0" style="color: var(--ed-muted);">Showing conversion commissions for: <strong><?= e($periodLabel) ?></strong></p>
      </div>
      <div class="btn-group flex-wrap shadow-sm" role="group" aria-label="Earnings period filter">
        <a href="?period=day#earnings-section" class="btn btn-sm <?= $period === 'day' ? 'btn-ed-dark' : 'btn-outline-dark bg-white' ?>">
          Last Day
        </a>
        <a href="?period=month#earnings-section" class="btn btn-sm <?= $period === 'month' ? 'btn-ed-dark' : 'btn-outline-dark bg-white' ?>">
          Last Month
        </a>
        <a href="?period=year#earnings-section" class="btn btn-sm <?= $period === 'year' ? 'btn-ed-dark' : 'btn-outline-dark bg-white' ?>">
          Last Year
        </a>
        <a href="?period=all#earnings-section" class="btn btn-sm <?= $period === 'all' ? 'btn-ed-dark' : 'btn-outline-dark bg-white' ?>">
          From Beginning
        </a>
      </div>
    </div>

    <!-- 4 Period Summary Cards -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3">
        <a href="?period=day#earnings-section" class="text-decoration-none">
          <div class="nx-stat-card h-100 <?= $period === 'day' ? 'border-dark shadow-sm' : '' ?>">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="small fw-semibold" style="color: var(--ed-muted);">Last Day</span>
              <span class="nx-stat-icon" style="background: var(--ed-cream-lime); color: var(--ed-ink);"><i class="bi bi-clock-history"></i></span>
            </div>
            <div class="h3 ed-serif fw-bold mb-1" style="color: var(--ed-ink);"><?= e(format_money((float)$earnings['last_day'])) ?></div>
            <div class="small" style="color: var(--ed-muted);"><?= (int)$earnings['count_day'] ?> conversions (24h)</div>
          </div>
        </a>
      </div>
      <div class="col-6 col-lg-3">
        <a href="?period=month#earnings-section" class="text-decoration-none">
          <div class="nx-stat-card h-100 <?= $period === 'month' ? 'border-dark shadow-sm' : '' ?>">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="small fw-semibold" style="color: var(--ed-muted);">Last Month</span>
              <span class="nx-stat-icon" style="background: var(--ed-cream-lime); color: var(--ed-ink);"><i class="bi bi-calendar3"></i></span>
            </div>
            <div class="h3 ed-serif fw-bold mb-1" style="color: var(--ed-ink);"><?= e(format_money((float)$earnings['last_month'])) ?></div>
            <div class="small" style="color: var(--ed-muted);"><?= (int)$earnings['count_month'] ?> conversions (30d)</div>
          </div>
        </a>
      </div>
      <div class="col-6 col-lg-3">
        <a href="?period=year#earnings-section" class="text-decoration-none">
          <div class="nx-stat-card h-100 <?= $period === 'year' ? 'border-dark shadow-sm' : '' ?>">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="small fw-semibold" style="color: var(--ed-muted);">Last Year</span>
              <span class="nx-stat-icon" style="background: var(--ed-cream-lime); color: var(--ed-ink);"><i class="bi bi-calendar-range"></i></span>
            </div>
            <div class="h3 ed-serif fw-bold mb-1" style="color: var(--ed-ink);"><?= e(format_money((float)$earnings['last_year'])) ?></div>
            <div class="small" style="color: var(--ed-muted);"><?= (int)$earnings['count_year'] ?> conversions (12m)</div>
          </div>
        </a>
      </div>
      <div class="col-6 col-lg-3">
        <a href="?period=all#earnings-section" class="text-decoration-none">
          <div class="nx-stat-card h-100 <?= $period === 'all' ? 'border-dark shadow-sm' : '' ?>" style="background: var(--brand-gradient); color: #ffffff; border: 0;">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="small fw-semibold" style="color: #E0F7FD;">From Beginning</span>
              <span class="nx-stat-icon" style="background: rgba(255,255,255,0.18); color: #ffffff;"><i class="bi bi-trophy-fill"></i></span>
            </div>
            <div class="h3 ed-serif fw-bold mb-1" style="color: #ffffff;"><?= e(format_money((float)$earnings['from_beginning'])) ?></div>
            <div class="small" style="color: rgba(255,255,255,0.86);"><?= (int)$earnings['count_all'] ?> all-time conversions</div>
          </div>
        </a>
      </div>
    </div>

    <!-- Filtered Commission Ledger -->
    <div class="ed-surface-card shadow-sm overflow-hidden">
      <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center" style="border-color: var(--ed-border-light) !important;">
        <h3 class="h6 fw-bold mb-0">Commission Ledger — <?= e($periodLabel) ?></h3>
        <span class="badge bg-white text-dark border"><?= count($conversions) ?> entries</span>
      </div>
      <?php if (empty($conversions)): ?>
        <div class="p-4 text-center small" style="color: var(--ed-muted);">
          No conversions recorded in this period yet. Share your personalized affiliate links to start earning!
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
              <tr>
                <th>Date</th>
                <th>Listed Website</th>
                <th>Order Ref</th>
                <th>Order Amount</th>
                <th>Rate Applied</th>
                <th>Commission</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($conversions as $cv): ?>
                <tr>
                  <td class="text-nowrap"><?= e(date('M d, Y H:i', strtotime($cv['converted_at']))) ?></td>
                  <td class="fw-semibold"><?= e($cv['listing_title']) ?></td>
                  <td><code><?= e($cv['external_order_id'] ?: '-') ?></code></td>
                  <td><?= e(format_money((float)$cv['order_amount'])) ?></td>
                  <td><?= e(format_commission_badge($cv['commission_type'], (float)$cv['commission_rate'])) ?></td>
                  <td class="fw-bold text-success"><?= e(format_money((float)$cv['commission_amount'])) ?></td>
                  <td>
                    <?php
                    $badge = match ($cv['status']) {
                        'paid' => 'bg-success',
                        'approved' => 'bg-dark',
                        'pending' => 'bg-warning text-dark',
                        default => 'bg-secondary',
                    };
                    ?>
                    <span class="badge <?= $badge ?> rounded-1 text-capitalize"><?= e($cv['status']) ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Shared Websites & Exact Share Counts -->
  <section id="shared-websites" class="mb-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
      <div>
        <h2 class="h3 ed-serif fw-bold mb-0"><i class="bi bi-share-fill me-2" style="color: var(--ed-terracotta-dark);"></i>Shared Websites &amp; Exact Share Counts</h2>
        <p class="small mb-0" style="color: var(--ed-muted);">
          Total Shares: <strong><?= $totalSharesAll ?></strong> &bull; Total Referral Clicks: <strong><?= $totalClicksAll ?></strong>
        </p>
      </div>
    </div>

    <div class="ed-surface-card shadow-sm overflow-hidden mb-4">
      <?php if (empty($sharedWebsites)): ?>
        <div class="p-4 text-center small" style="color: var(--ed-muted);">
          You have not shared any listed websites yet. Use the quick-share panel below or visit the main directory and click <strong>Share Link</strong>.
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
              <tr>
                <th>Listed Website</th>
                <th>Category</th>
                <th class="text-center">Exact Share Count</th>
                <th class="text-center">Clicks</th>
                <th class="text-center">Conversions</th>
                <th>Total Earned</th>
                <th>Last Shared</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($sharedWebsites as $sw): ?>
                <?php $rule = resolve_commission_rule($pdo, $agentId, (int)$sw['listing_id']); ?>
                <tr>
                  <td>
                    <div class="fw-bold"><?= e($sw['listing_title']) ?></div>
                    <div style="font-size: 0.75rem; color: var(--ed-muted);">
                      Rate: <?= e(format_commission_badge($rule['commission_type'], (float)$rule['commission_value'])) ?>
                    </div>
                  </td>
                  <td><span class="badge bg-white text-dark border"><?= e($sw['category_name']) ?></span></td>
                  <td class="text-center">
                    <span class="badge rounded-1 px-3 py-2 fs-6" style="background: var(--ed-black); color: var(--ed-cream);" data-listing-share-count="<?= (int)$sw['listing_id'] ?>">
                      <?= (int)$sw['share_count'] ?> shares
                    </span>
                  </td>
                  <td class="text-center fw-semibold"><?= (int)$sw['total_clicks'] ?></td>
                  <td class="text-center fw-semibold"><?= (int)$sw['total_conversions'] ?></td>
                  <td class="fw-bold text-success"><?= e(format_money((float)$sw['total_earned'])) ?></td>
                  <td class="text-nowrap" style="color: var(--ed-muted);">
                    <?= $sw['last_shared_at'] ? e(date('M d, Y H:i', strtotime($sw['last_shared_at']))) : '—' ?>
                  </td>
                  <td class="text-end">
                    <button type="button"
                            data-share-btn
                            data-listing-id="<?= (int)$sw['listing_id'] ?>"
                            class="btn btn-sm btn-ed-terracotta fw-semibold">
                      <i class="bi bi-share me-1"></i>Share Link
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- Quick Share Any Active Listing -->
    <div class="row g-4">
      <div class="col-lg-7">
        <div class="ed-surface-card p-4 shadow-sm h-100">
          <h3 class="h5 ed-serif fw-bold mb-3">Quick-Share Any Listed Website</h3>
          <div class="list-group list-group-flush">
            <?php foreach ($allListings as $al): ?>
              <?php $r = resolve_commission_rule($pdo, $agentId, (int)$al['id']); ?>
              <div class="list-group-item bg-transparent px-0 d-flex justify-content-between align-items-center gap-2">
                <div>
                  <div class="fw-semibold small"><?= e($al['title']) ?></div>
                  <div style="font-size:0.75rem; color: var(--ed-muted);">
                    <?= e($al['category_name']) ?> &bull; <?= e(format_commission_badge($r['commission_type'], (float)$r['commission_value'])) ?>
                  </div>
                </div>
                <button type="button"
                        data-share-btn
                        data-listing-id="<?= (int)$al['id'] ?>"
                        class="btn btn-sm btn-ed-dark fw-semibold">
                  <i class="bi bi-link-45deg me-1"></i>Share Link
                </button>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Agent Profile Card -->
      <div class="col-lg-5">
        <div class="ed-surface-card p-4 shadow-sm h-100">
          <h3 class="h5 ed-serif fw-bold mb-3"><i class="bi bi-person-lines-fill me-2" style="color: var(--ed-terracotta-dark);"></i>Agent Profile</h3>
          <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">
            <div class="mb-2">
              <label class="form-label small text-muted mb-1">Full Name</label>
              <input type="text" class="form-control form-control-sm bg-light" value="<?= e($agent['full_name']) ?>" readonly>
            </div>
            <div class="mb-2">
              <label class="form-label small text-muted mb-1">Email</label>
              <input type="text" class="form-control form-control-sm bg-light" value="<?= e($agent['email']) ?>" readonly>
            </div>
            <div class="mb-2">
              <label class="form-label small text-muted mb-1">Phone / WhatsApp</label>
              <input type="text" name="phone" class="form-control form-control-sm bg-white" value="<?= e($agent['phone'] ?? '') ?>">
            </div>
            <div class="mb-3">
              <label class="form-label small text-muted mb-1">Company / Channel</label>
              <input type="text" name="company_name" class="form-control form-control-sm bg-white" value="<?= e($agent['company_name'] ?? '') ?>">
            </div>
            <button type="submit" class="btn btn-ed-dark btn-sm px-4 fw-semibold">Save Profile</button>
          </form>
        </div>
      </div>
    </div>
  </section>
</main>

<?php include __DIR__ . '/../includes/public_footer.php'; ?>
