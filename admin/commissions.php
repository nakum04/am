<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/commissions.php'));
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'update_listing_rule') {
        $lid = (int)($_POST['listing_id'] ?? 0);
        $type = ($_POST['commission_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
        $val = (float)($_POST['commission_value'] ?? 0);
        $pdo->prepare('UPDATE listings SET commission_type = ?, commission_value = ? WHERE id = ?')
            ->execute([$type, $val, $lid]);
        set_flash('success', 'Listing commission rule updated.');
        header('Location: ' . app_url('admin/commissions.php'));
        exit;
    }

    if ($action === 'record_conversion') {
        $agentId = (int)($_POST['agent_id'] ?? 0);
        $listingId = (int)($_POST['listing_id'] ?? 0);
        $amount = (float)($_POST['order_amount'] ?? 0);
        $orderId = trim((string)($_POST['external_order_id'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? 'Recorded by Admin'));

        try {
            $res = record_conversion($pdo, [
                'agent_id' => $agentId,
                'listing_id' => $listingId,
                'order_amount' => $amount,
                'external_order_id' => $orderId,
                'status' => 'approved',
                'notes' => $notes,
            ]);
            set_flash('success', 'Conversion ' . $res['external_order_id'] . ' recorded! Calculated commission: ' . format_money((float)$res['commission_amount']));
        } catch (Throwable $e) {
            set_flash('danger', $e->getMessage());
        }
        header('Location: ' . app_url('admin/commissions.php'));
        exit;
    }

    if ($action === 'update_conversion_status') {
        $cid = (int)($_POST['conversion_id'] ?? 0);
        $status = $_POST['status'] ?? 'approved';
        if (in_array($status, ['approved', 'paid', 'pending', 'cancelled'], true)) {
            $pdo->prepare('UPDATE conversions SET status = ? WHERE id = ?')->execute([$status, $cid]);
            set_flash('success', 'Conversion status updated.');
        }
        header('Location: ' . app_url('admin/commissions.php'));
        exit;
    }
}

$listings = $pdo->query('SELECT id, title, default_price, commission_type, commission_value FROM listings ORDER BY sort_order ASC, id ASC')->fetchAll();
$activeAgents = $pdo->query("SELECT id, full_name, agent_code FROM agents WHERE status = 'active' ORDER BY full_name ASC")->fetchAll();
$conversions = $pdo->query(
    "SELECT cv.*, a.full_name AS agent_name, a.agent_code, l.title AS listing_title
     FROM conversions cv
     INNER JOIN agents a ON a.id = cv.agent_id
     INNER JOIN listings l ON l.id = cv.listing_id
     ORDER BY cv.converted_at DESC
     LIMIT 100"
)->fetchAll();

$overrides = $pdo->query(
    "SELECT alc.*, a.full_name AS agent_name, a.agent_code, l.title AS listing_title
     FROM agent_listing_commissions alc
     INNER JOIN agents a ON a.id = alc.agent_id
     INNER JOIN listings l ON l.id = alc.listing_id
     ORDER BY alc.updated_at DESC"
)->fetchAll();

$adminTitle = 'Commissions & Conversions';
$adminNav = 'commissions';
include __DIR__ . '/../includes/admin_layout.php';
?>

<div class="row g-4 mb-4">
  <!-- Per-Listing Commission Rules -->
  <div class="col-lg-7">
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden h-100">
      <div class="px-4 py-3 border-bottom">
        <h2 class="h6 fw-bold mb-0">Listing Commission Rules (Quick Edit)</h2>
      </div>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>Listed Website</th>
              <th>Type</th>
              <th>Value</th>
              <th class="text-end">Update</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($listings as $l): ?>
              <tr>
                <form method="POST">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_listing_rule">
                  <input type="hidden" name="listing_id" value="<?= (int)$l['id'] ?>">
                  <td class="fw-semibold"><?= e($l['title']) ?></td>
                  <td>
                    <select name="commission_type" class="form-select form-select-sm">
                      <option value="percentage" <?= $l['commission_type'] === 'percentage' ? 'selected' : '' ?>>%</option>
                      <option value="fixed" <?= $l['commission_type'] === 'fixed' ? 'selected' : '' ?>>Fixed (₹)</option>
                    </select>
                  </td>
                  <td style="max-width:110px;">
                    <input type="number" step="0.01" min="0" name="commission_value" class="form-control form-control-sm" value="<?= e((string)$l['commission_value']) ?>">
                  </td>
                  <td class="text-end">
                    <button type="submit" class="btn btn-sm btn-outline-primary rounded-pill">Save</button>
                  </td>
                </form>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Record / Attribute Conversion -->
  <div class="col-lg-5">
    <div class="bg-white border rounded-4 p-4 shadow-sm h-100">
      <h2 class="h6 fw-bold mb-2">Record / Verify Affiliate Conversion</h2>
      <p class="text-muted small mb-3">
        Automatically applies the highest-priority commission rule (Agent+Listing Override &rarr; Agent Override &rarr; Listing Default).
      </p>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="record_conversion">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Partner Agent</label>
          <select name="agent_id" class="form-select form-select-sm" required>
            <?php foreach ($activeAgents as $aa): ?>
              <option value="<?= (int)$aa['id'] ?>"><?= e($aa['full_name']) ?> (<?= e($aa['agent_code']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Listed Website</label>
          <select name="listing_id" class="form-select form-select-sm" required>
            <?php foreach ($listings as $l): ?>
              <option value="<?= (int)$l['id'] ?>"><?= e($l['title']) ?> (Default <?= e(format_money((float)$l['default_price'])) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-6">
            <label class="form-label small fw-semibold">Order Amount (₹)</label>
            <input type="number" step="0.01" min="0" name="order_amount" class="form-control form-control-sm" placeholder="0 = listing default">
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Order Reference</label>
            <input type="text" name="external_order_id" class="form-control form-control-sm" placeholder="Auto if empty">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Notes</label>
          <input type="text" name="notes" class="form-control form-control-sm" placeholder="Subscription / Menu / Store Order">
        </div>
        <button type="submit" class="btn btn-success w-100 rounded-pill fw-semibold">
          <i class="bi bi-check-circle me-1"></i>Calculate &amp; Record Commission
        </button>
      </form>
    </div>
  </div>
</div>

<!-- Active Agent+Listing Overrides -->
<?php if (!empty($overrides)): ?>
  <div class="bg-white border rounded-4 shadow-sm overflow-hidden mb-4">
    <div class="px-4 py-3 border-bottom">
      <h2 class="h6 fw-bold mb-0">Agent + Website Custom Commission Overrides</h2>
    </div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0 small">
        <thead class="table-light">
          <tr>
            <th>Agent</th>
            <th>Listed Website</th>
            <th>Override Rate</th>
            <th class="text-end">Manage</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($overrides as $ov): ?>
            <tr>
              <td class="fw-semibold"><?= e($ov['agent_name']) ?> (<?= e($ov['agent_code']) ?>)</td>
              <td><?= e($ov['listing_title']) ?></td>
              <td><span class="badge bg-info-subtle text-info-emphasis"><?= e(format_commission_badge($ov['commission_type'], (float)$ov['commission_value'])) ?></span></td>
              <td class="text-end">
                <a href="<?= e(app_url('admin/agents.php?agent_id=' . (int)$ov['agent_id'])) ?>" class="btn btn-sm btn-outline-primary rounded-pill">Edit in Agent Info</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- Conversions Ledger -->
<div class="bg-white border rounded-4 shadow-sm overflow-hidden">
  <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center">
    <h2 class="h6 fw-bold mb-0">Conversions &amp; Commissions Ledger</h2>
    <span class="small text-muted">Webhook Endpoint: <code><?= e(full_url('api/conversion-webhook.php')) ?></code></span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead class="table-light">
        <tr>
          <th>Date</th>
          <th>Agent</th>
          <th>Listed Website</th>
          <th>Order ID</th>
          <th>Order Amt</th>
          <th>Commission</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($conversions as $cv): ?>
          <tr>
            <td class="text-nowrap"><?= e(date('M d, Y H:i', strtotime($cv['converted_at']))) ?></td>
            <td><?= e($cv['agent_name']) ?> <code class="text-muted"><?= e($cv['agent_code']) ?></code></td>
            <td class="fw-semibold"><?= e($cv['listing_title']) ?></td>
            <td><code><?= e($cv['external_order_id'] ?: '-') ?></code></td>
            <td><?= e(format_money((float)$cv['order_amount'])) ?></td>
            <td class="fw-bold text-success">
              <?= e(format_money((float)$cv['commission_amount'])) ?>
              <small class="text-muted fw-normal">(<?= e(format_commission_badge($cv['commission_type'], (float)$cv['commission_rate'])) ?>)</small>
            </td>
            <td>
              <form method="POST" class="d-flex gap-1">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_conversion_status">
                <input type="hidden" name="conversion_id" value="<?= (int)$cv['id'] ?>">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                  <?php foreach (['approved', 'paid', 'pending', 'cancelled'] as $st): ?>
                    <option value="<?= $st ?>" <?= $cv['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
