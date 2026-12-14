<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
$admin = require_admin();
$pdo = db();

// Quick approve/reject from dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quick_agent_id'], $_POST['quick_status'])) {
    if (verify_csrf($_POST['csrf_token'] ?? null)) {
        $aid = (int)$_POST['quick_agent_id'];
        $newStatus = $_POST['quick_status'] === 'active' ? 'active' : 'rejected';
        $stmt = $pdo->prepare('UPDATE agents SET status = ?, approved_at = IF(? = "active", NOW(), NULL) WHERE id = ?');
        $stmt->execute([$newStatus, $newStatus, $aid]);
        set_flash('success', 'Agent status updated to ' . $newStatus . '.');
    }
    header('Location: ' . app_url('admin/index.php'));
    exit;
}

$stats = [
    'active_listings' => (int)$pdo->query('SELECT COUNT(*) FROM listings WHERE is_active = 1')->fetchColumn(),
    'active_agents' => (int)$pdo->query("SELECT COUNT(*) FROM agents WHERE status = 'active'")->fetchColumn(),
    'pending_agents' => (int)$pdo->query("SELECT COUNT(*) FROM agents WHERE status = 'pending'")->fetchColumn(),
    'total_shares' => (int)$pdo->query('SELECT COALESCE(SUM(share_count), 0) FROM affiliate_links')->fetchColumn(),
    'total_clicks' => (int)$pdo->query('SELECT COUNT(*) FROM affiliate_clicks')->fetchColumn(),
    'total_commissions' => (float)$pdo->query("SELECT COALESCE(SUM(commission_amount), 0) FROM conversions WHERE status IN ('approved','paid')")->fetchColumn(),
];

$pendingAgents = $pdo->query("SELECT * FROM agents WHERE status = 'pending' ORDER BY created_at DESC")->fetchAll();

$topListings = $pdo->query(
    "SELECT l.id, l.title, c.name AS category_name,
            COALESCE(SUM(al.share_count), 0) AS shares,
            (SELECT COUNT(*) FROM affiliate_clicks ac WHERE ac.listing_id = l.id) AS clicks,
            (SELECT COALESCE(SUM(cv.commission_amount), 0) FROM conversions cv WHERE cv.listing_id = l.id AND cv.status IN ('approved','paid')) AS commissions
     FROM listings l
     INNER JOIN categories c ON c.id = l.category_id
     LEFT JOIN affiliate_links al ON al.listing_id = l.id
     GROUP BY l.id
     ORDER BY shares DESC, clicks DESC
     LIMIT 6"
)->fetchAll();

$recentShares = $pdo->query(
    "SELECT sl.shared_at, sl.channel, a.full_name, a.agent_code, l.title AS listing_title
     FROM share_logs sl
     INNER JOIN agents a ON a.id = sl.agent_id
     INNER JOIN listings l ON l.id = sl.listing_id
     ORDER BY sl.shared_at DESC
     LIMIT 8"
)->fetchAll();

$adminTitle = 'Dashboard Overview';
$adminNav = 'dashboard';
include __DIR__ . '/../includes/admin_layout.php';
?>

<!-- KPI Row -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-2">
    <div class="nx-stat-card h-100">
      <div class="small text-muted fw-semibold mb-1">Active Listings</div>
      <div class="h3 fw-bold mb-0"><?= $stats['active_listings'] ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="nx-stat-card h-100">
      <div class="small text-muted fw-semibold mb-1">Active Agents</div>
      <div class="h3 fw-bold text-primary mb-0"><?= $stats['active_agents'] ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="nx-stat-card h-100">
      <div class="small text-muted fw-semibold mb-1">Pending Approvals</div>
      <div class="h3 fw-bold text-warning mb-0"><?= $stats['pending_agents'] ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="nx-stat-card h-100">
      <div class="small text-muted fw-semibold mb-1">Total Shares</div>
      <div class="h3 fw-bold mb-0"><?= $stats['total_shares'] ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="nx-stat-card h-100">
      <div class="small text-muted fw-semibold mb-1">Total Clicks</div>
      <div class="h3 fw-bold mb-0"><?= $stats['total_clicks'] ?></div>
    </div>
  </div>
  <div class="col-6 col-xl-2">
    <div class="nx-stat-card h-100">
      <div class="small text-muted fw-semibold mb-1">Total Commissions</div>
      <div class="h3 fw-bold text-success mb-0"><?= e(format_money($stats['total_commissions'])) ?></div>
    </div>
  </div>
</div>

<!-- Pending Agent Approvals -->
<?php if (!empty($pendingAgents)): ?>
  <div class="bg-white border border-warning rounded-4 shadow-sm mb-4 overflow-hidden">
    <div class="px-4 py-3 bg-warning-subtle d-flex justify-content-between align-items-center">
      <h2 class="h6 fw-bold mb-0"><i class="bi bi-hourglass-split me-2"></i>Pending Self-Registered Agents (Awaiting Approval)</h2>
      <a href="<?= e(app_url('admin/agents.php')) ?>" class="btn btn-sm btn-dark rounded-pill">Manage All Agents</a>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small">
        <thead class="table-light">
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Company / Channel</th>
            <th>Applied</th>
            <th class="text-end">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pendingAgents as $pa): ?>
            <tr>
              <td class="fw-semibold"><?= e($pa['full_name']) ?> <span class="text-muted">(<?= e($pa['agent_code']) ?>)</span></td>
              <td><?= e($pa['email']) ?></td>
              <td><?= e($pa['company_name'] ?: '—') ?></td>
              <td><?= e(date('M d, Y H:i', strtotime($pa['created_at']))) ?></td>
              <td class="text-end text-nowrap">
                <form method="POST" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="quick_agent_id" value="<?= (int)$pa['id'] ?>">
                  <button type="submit" name="quick_status" value="active" class="btn btn-sm btn-success rounded-pill px-3">Approve</button>
                  <button type="submit" name="quick_status" value="rejected" class="btn btn-sm btn-outline-danger rounded-pill px-3">Reject</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="row g-4">
  <!-- Top Shared Platforms -->
  <div class="col-lg-7">
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden h-100">
      <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Website Share &amp; Commission Performance</h2>
        <a href="<?= e(app_url('admin/listings.php')) ?>" class="btn btn-sm btn-outline-primary rounded-pill">Manage Listings</a>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>Listed Website</th>
              <th class="text-center">Shares</th>
              <th class="text-center">Clicks</th>
              <th class="text-end">Commissions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topListings as $tl): ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($tl['title']) ?></div>
                  <div class="text-muted" style="font-size:0.75rem;"><?= e($tl['category_name']) ?></div>
                </td>
                <td class="text-center"><span class="badge bg-primary-subtle text-primary rounded-pill px-2"><?= (int)$tl['shares'] ?></span></td>
                <td class="text-center"><?= (int)$tl['clicks'] ?></td>
                <td class="text-end fw-bold text-success"><?= e(format_money((float)$tl['commissions'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Recent Share Logs -->
  <div class="col-lg-5">
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden h-100">
      <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Recent Share Activity</h2>
        <a href="<?= e(app_url('admin/agents.php')) ?>" class="btn btn-sm btn-outline-secondary rounded-pill">Agent Logs</a>
      </div>
      <div class="list-group list-group-flush small">
        <?php foreach ($recentShares as $rs): ?>
          <div class="list-group-item px-4 py-3">
            <div class="d-flex justify-content-between">
              <span class="fw-semibold"><?= e($rs['full_name']) ?> <code class="text-muted"><?= e($rs['agent_code']) ?></code></span>
              <span class="badge bg-light text-dark border"><?= e($rs['channel']) ?></span>
            </div>
            <div class="text-muted mt-1">
              Shared <strong><?= e($rs['listing_title']) ?></strong> &bull; <?= e(date('M d, H:i', strtotime($rs['shared_at']))) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
