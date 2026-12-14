<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid CSRF token.');
        header('Location: ' . app_url('admin/agents.php'));
        exit;
    }

    $action = $_POST['action'] ?? '';

    // 1. Admin directly creates a new agent (active immediately!)
    if ($action === 'create_agent') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $company = trim((string)($_POST['company_name'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $overrideType = in_array($_POST['commission_override_type'] ?? '', ['default', 'percentage', 'fixed'], true)
            ? $_POST['commission_override_type']
            : 'default';
        $overrideValue = $_POST['commission_override_value'] !== '' ? (float)$_POST['commission_override_value'] : null;

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            set_flash('danger', 'Valid Full Name, Email, and Password (min 6 chars) are required.');
            header('Location: ' . app_url('admin/agents.php'));
            exit;
        }

        $chk = $pdo->prepare('SELECT id FROM agents WHERE email = ? LIMIT 1');
        $chk->execute([$email]);
        if ($chk->fetch()) {
            set_flash('danger', 'An agent with this email already exists.');
            header('Location: ' . app_url('admin/agents.php'));
            exit;
        }

        $code = generate_agent_code($pdo);
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare(
            "INSERT INTO agents
             (agent_code, full_name, email, phone, company_name, password_hash, status,
              commission_override_type, commission_override_value, created_by_admin, approved_at)
             VALUES (?, ?, ?, ?, ?, ?, 'active', ?, ?, 1, NOW())"
        );
        $stmt->execute([
            $code,
            $fullName,
            $email,
            $phone ?: null,
            $company ?: null,
            $hash,
            $overrideType,
            $overrideType === 'default' ? null : $overrideValue,
        ]);
        set_flash('success', "Agent {$fullName} ({$code}) created with immediate active login access.");
        header('Location: ' . app_url('admin/agents.php'));
        exit;
    }

    // 2. Update agent status (Approve / Reject / Suspend / Activate)
    if ($action === 'update_status') {
        $agentId = (int)($_POST['agent_id'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        if (in_array($status, ['pending', 'active', 'rejected', 'suspended'], true)) {
            $pdo->prepare(
                'UPDATE agents SET status = ?, approved_at = IF(? = "active" AND approved_at IS NULL, NOW(), approved_at) WHERE id = ?'
            )->execute([$status, $status, $agentId]);
            set_flash('success', "Agent status updated to {$status}.");
        }
        header('Location: ' . app_url('admin/agents.php' . (!empty($_POST['return_detail']) ? '?agent_id=' . $agentId : '')));
        exit;
    }

    // 3. Update agent-level commission rate
    if ($action === 'update_agent_commission') {
        $agentId = (int)($_POST['agent_id'] ?? 0);
        $type = in_array($_POST['commission_override_type'] ?? '', ['default', 'percentage', 'fixed'], true)
            ? $_POST['commission_override_type']
            : 'default';
        $val = $type === 'default' ? null : (float)($_POST['commission_override_value'] ?? 0);
        $pdo->prepare('UPDATE agents SET commission_override_type = ?, commission_override_value = ? WHERE id = ?')
            ->execute([$type, $val, $agentId]);
        set_flash('success', 'Agent commission configuration updated.');
        header('Location: ' . app_url('admin/agents.php?agent_id=' . $agentId));
        exit;
    }

    // 4. Set or clear per-agent + per-listing commission override
    if ($action === 'save_agent_listing_commission') {
        $agentId = (int)($_POST['agent_id'] ?? 0);
        $listingId = (int)($_POST['listing_id'] ?? 0);
        $mode = $_POST['mode'] ?? 'set';

        if ($mode === 'clear') {
            $pdo->prepare('DELETE FROM agent_listing_commissions WHERE agent_id = ? AND listing_id = ?')
                ->execute([$agentId, $listingId]);
            set_flash('info', 'Listing-specific override removed; agent/listing default applies.');
        } else {
            $type = ($_POST['commission_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
            $val = (float)($_POST['commission_value'] ?? 0);
            $pdo->prepare(
                'INSERT INTO agent_listing_commissions (agent_id, listing_id, commission_type, commission_value)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE commission_type = VALUES(commission_type), commission_value = VALUES(commission_value)'
            )->execute([$agentId, $listingId, $type, $val]);
            set_flash('success', 'Custom per-listing commission saved for this agent.');
        }
        header('Location: ' . app_url('admin/agents.php?agent_id=' . $agentId));
        exit;
    }
}

$statusFilter = trim((string)($_GET['status'] ?? ''));
$where = '';
$params = [];
if (in_array($statusFilter, ['pending', 'active', 'rejected', 'suspended'], true)) {
    $where = 'WHERE a.status = ?';
    $params[] = $statusFilter;
}

$agentsStmt = $pdo->prepare(
    "SELECT a.*,
            COALESCE((SELECT SUM(al.share_count) FROM affiliate_links al WHERE al.agent_id = a.id), 0) AS total_shares,
            COALESCE((SELECT COUNT(*) FROM affiliate_clicks ac WHERE ac.agent_id = a.id), 0) AS total_clicks,
            COALESCE((SELECT SUM(cv.commission_amount) FROM conversions cv WHERE cv.agent_id = a.id AND cv.status IN ('approved','paid')), 0) AS total_earned
     FROM agents a
     {$where}
     ORDER BY FIELD(a.status, 'pending', 'active', 'suspended', 'rejected'), a.created_at DESC"
);
$agentsStmt->execute($params);
$agentsList = $agentsStmt->fetchAll();

// Detailed Agent Info view
$selectedAgent = null;
$selectedEarnings = null;
$selectedShareSummary = [];
$selectedShareLogs = [];
$allListings = $pdo->query('SELECT id, title, commission_type, commission_value FROM listings ORDER BY sort_order ASC, id ASC')->fetchAll();

if (!empty($_GET['agent_id'])) {
    $aid = (int)$_GET['agent_id'];
    $s = $pdo->prepare('SELECT * FROM agents WHERE id = ? LIMIT 1');
    $s->execute([$aid]);
    $selectedAgent = $s->fetch();
    if ($selectedAgent) {
        $selectedEarnings = get_agent_earnings_summary($pdo, $aid);

        $ss = $pdo->prepare(
            "SELECT l.id AS listing_id, l.title AS listing_title, l.commission_type AS listing_comm_type, l.commission_value AS listing_comm_val,
                    al.share_token, al.share_count, al.last_shared_at,
                    alc.commission_type AS override_type, alc.commission_value AS override_val,
                    (SELECT COUNT(*) FROM affiliate_clicks ac WHERE ac.agent_id = al.agent_id AND ac.listing_id = al.listing_id) AS click_count,
                    (SELECT COALESCE(SUM(cv.commission_amount), 0) FROM conversions cv WHERE cv.agent_id = al.agent_id AND cv.listing_id = al.listing_id AND cv.status IN ('approved','paid')) AS earned
             FROM affiliate_links al
             INNER JOIN listings l ON l.id = al.listing_id
             LEFT JOIN agent_listing_commissions alc ON alc.agent_id = al.agent_id AND alc.listing_id = al.listing_id
             WHERE al.agent_id = ?
             ORDER BY al.share_count DESC, al.last_shared_at DESC"
        );
        $ss->execute([$aid]);
        $selectedShareSummary = $ss->fetchAll();

        $sl = $pdo->prepare(
            "SELECT sl.shared_at, sl.channel, sl.ip_address, l.title AS listing_title
             FROM share_logs sl
             INNER JOIN listings l ON l.id = sl.listing_id
             WHERE sl.agent_id = ?
             ORDER BY sl.shared_at DESC
             LIMIT 50"
        );
        $sl->execute([$aid]);
        $selectedShareLogs = $sl->fetchAll();
    }
}

$adminTitle = 'Agent Info, Approvals & Share Logs';
$adminNav = 'agents';
include __DIR__ . '/../includes/admin_layout.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div class="btn-group btn-group-sm">
    <a href="<?= e(app_url('admin/agents.php')) ?>" class="btn <?= $statusFilter === '' ? 'btn-dark' : 'btn-outline-dark bg-white' ?>">All Agents</a>
    <a href="<?= e(app_url('admin/agents.php?status=pending')) ?>" class="btn <?= $statusFilter === 'pending' ? 'btn-warning' : 'btn-outline-dark bg-white' ?>">Pending</a>
    <a href="<?= e(app_url('admin/agents.php?status=active')) ?>" class="btn <?= $statusFilter === 'active' ? 'btn-success' : 'btn-outline-dark bg-white' ?>">Active</a>
    <a href="<?= e(app_url('admin/agents.php?status=suspended')) ?>" class="btn <?= $statusFilter === 'suspended' ? 'btn-secondary' : 'btn-outline-dark bg-white' ?>">Suspended</a>
  </div>

  <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#addAgentModal">
    <i class="bi bi-person-plus-fill me-1"></i>Add New Agent (Instant Active)
  </button>
</div>

<?php if ($selectedAgent): ?>
  <!-- Detailed Agent Info Panel -->
  <div class="bg-white border border-primary rounded-4 p-4 shadow-sm mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
      <div>
        <span class="badge bg-primary-subtle text-primary-emphasis rounded-pill mb-1">Agent Info Detail</span>
        <h2 class="h4 fw-bold mb-1">
          <?= e($selectedAgent['full_name']) ?>
          <code class="fs-6 text-muted ms-1"><?= e($selectedAgent['agent_code']) ?></code>
        </h2>
        <div class="small text-muted">
          <?= e($selectedAgent['email']) ?>
          <?= $selectedAgent['phone'] ? ' &bull; ' . e($selectedAgent['phone']) : '' ?>
          <?= $selectedAgent['company_name'] ? ' &bull; ' . e($selectedAgent['company_name']) : '' ?>
          &bull; Source: <strong><?= $selectedAgent['created_by_admin'] ? 'Created by Admin' : 'Self-Registered' ?></strong>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <form method="POST" class="d-flex gap-1">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_status">
          <input type="hidden" name="agent_id" value="<?= (int)$selectedAgent['id'] ?>">
          <input type="hidden" name="return_detail" value="1">
          <?php if ($selectedAgent['status'] !== 'active'): ?>
            <button type="submit" name="status" value="active" class="btn btn-sm btn-success rounded-pill px-3">Approve / Activate</button>
          <?php endif; ?>
          <?php if ($selectedAgent['status'] === 'active'): ?>
            <button type="submit" name="status" value="suspended" class="btn btn-sm btn-outline-warning rounded-pill px-3">Suspend</button>
          <?php endif; ?>
          <?php if ($selectedAgent['status'] === 'pending'): ?>
            <button type="submit" name="status" value="rejected" class="btn btn-sm btn-outline-danger rounded-pill px-3">Reject</button>
          <?php endif; ?>
        </form>
        <a href="<?= e(app_url('admin/agents.php')) ?>" class="btn btn-sm btn-outline-secondary rounded-pill">Close Detail</a>
      </div>
    </div>

    <!-- Period Earnings for this Agent -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-md-3">
        <div class="bg-light rounded-3 p-3">
          <div class="small text-muted">Last Day</div>
          <div class="h5 fw-bold mb-0"><?= e(format_money((float)$selectedEarnings['last_day'])) ?></div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="bg-light rounded-3 p-3">
          <div class="small text-muted">Last Month</div>
          <div class="h5 fw-bold mb-0"><?= e(format_money((float)$selectedEarnings['last_month'])) ?></div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="bg-light rounded-3 p-3">
          <div class="small text-muted">Last Year</div>
          <div class="h5 fw-bold mb-0"><?= e(format_money((float)$selectedEarnings['last_year'])) ?></div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="bg-success-subtle rounded-3 p-3">
          <div class="small text-success-emphasis fw-semibold">From Beginning</div>
          <div class="h5 fw-bold text-success mb-0"><?= e(format_money((float)$selectedEarnings['from_beginning'])) ?></div>
        </div>
      </div>
    </div>

    <!-- Agent-level Commission Override + Per-Listing Override -->
    <div class="row g-3 mb-4">
      <div class="col-md-6">
        <form method="POST" class="border rounded-3 p-3 h-100">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_agent_commission">
          <input type="hidden" name="agent_id" value="<?= (int)$selectedAgent['id'] ?>">
          <h3 class="h6 fw-bold mb-2">Agent-Level Commission Rule</h3>
          <div class="row g-2 align-items-end">
            <div class="col-5">
              <label class="form-label small mb-1">Rule Mode</label>
              <select name="commission_override_type" class="form-select form-select-sm">
                <option value="default" <?= $selectedAgent['commission_override_type'] === 'default' ? 'selected' : '' ?>>Use Listing Default</option>
                <option value="percentage" <?= $selectedAgent['commission_override_type'] === 'percentage' ? 'selected' : '' ?>>Custom %</option>
                <option value="fixed" <?= $selectedAgent['commission_override_type'] === 'fixed' ? 'selected' : '' ?>>Custom Fixed (₹)</option>
              </select>
            </div>
            <div class="col-4">
              <label class="form-label small mb-1">Rate Value</label>
              <input type="number" step="0.01" min="0" name="commission_override_value" class="form-control form-control-sm"
                     value="<?= e((string)($selectedAgent['commission_override_value'] ?? '')) ?>" placeholder="e.g. 20">
            </div>
            <div class="col-3">
              <button type="submit" class="btn btn-dark btn-sm w-100">Save</button>
            </div>
          </div>
        </form>
      </div>

      <div class="col-md-6">
        <form method="POST" class="border rounded-3 p-3 h-100">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_agent_listing_commission">
          <input type="hidden" name="agent_id" value="<?= (int)$selectedAgent['id'] ?>">
          <input type="hidden" name="mode" value="set">
          <h3 class="h6 fw-bold mb-2">Per-Website Commission Override (Highest Priority)</h3>
          <div class="row g-2 align-items-end">
            <div class="col-5">
              <label class="form-label small mb-1">Listed Website</label>
              <select name="listing_id" class="form-select form-select-sm">
                <?php foreach ($allListings as $al): ?>
                  <option value="<?= (int)$al['id'] ?>"><?= e($al['title']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-3">
              <label class="form-label small mb-1">Type</label>
              <select name="commission_type" class="form-select form-select-sm">
                <option value="percentage">%</option>
                <option value="fixed">Fixed (₹)</option>
              </select>
            </div>
            <div class="col-2">
              <label class="form-label small mb-1">Val</label>
              <input type="number" step="0.01" min="0" name="commission_value" class="form-control form-control-sm" value="25" required>
            </div>
            <div class="col-2">
              <button type="submit" class="btn btn-primary btn-sm w-100">Set</button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <!-- Exact Share Counts per Listed Website -->
    <h3 class="h6 fw-bold mb-2">Websites Shared by <?= e($selectedAgent['full_name']) ?> &amp; Exact Share Counts</h3>
    <div class="table-responsive border rounded-3 mb-4">
      <table class="table table-sm table-hover align-middle mb-0 small">
        <thead class="table-light">
          <tr>
            <th>Listed Website</th>
            <th class="text-center">Exact Share Count</th>
            <th class="text-center">Clicks</th>
            <th>Effective Commission Rate</th>
            <th>Earned</th>
            <th>Last Shared</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($selectedShareSummary)): ?>
            <tr><td colspan="6" class="text-center text-muted py-3">This agent has not shared any listed websites yet.</td></tr>
          <?php else: ?>
            <?php foreach ($selectedShareSummary as $ss): ?>
              <?php $eff = resolve_commission_rule($pdo, (int)$selectedAgent['id'], (int)$ss['listing_id']); ?>
              <tr>
                <td class="fw-semibold"><?= e($ss['listing_title']) ?></td>
                <td class="text-center"><span class="badge bg-primary rounded-pill px-3"><?= (int)$ss['share_count'] ?> shares</span></td>
                <td class="text-center"><?= (int)$ss['click_count'] ?></td>
                <td>
                  <span class="badge bg-success-subtle text-success"><?= e(format_commission_badge($eff['commission_type'], (float)$eff['commission_value'])) ?></span>
                  <small class="text-muted ms-1">(<?= e($eff['source']) ?>)</small>
                </td>
                <td class="fw-bold text-success"><?= e(format_money((float)$ss['earned'])) ?></td>
                <td class="text-muted"><?= $ss['last_shared_at'] ? e(date('M d, Y H:i', strtotime($ss['last_shared_at']))) : '—' ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Timestamped Share Log -->
    <h3 class="h6 fw-bold mb-2">Timestamped Share Audit Log (Latest 50)</h3>
    <div class="table-responsive border rounded-3" style="max-height: 260px;">
      <table class="table table-sm align-middle mb-0 small">
        <thead class="table-light">
          <tr>
            <th>Timestamp</th>
            <th>Listed Website</th>
            <th>Channel</th>
            <th>IP Address</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($selectedShareLogs)): ?>
            <tr><td colspan="4" class="text-center text-muted py-3">No share log entries recorded yet.</td></tr>
          <?php else: ?>
            <?php foreach ($selectedShareLogs as $log): ?>
              <tr>
                <td><?= e(date('M d, Y H:i:s', strtotime($log['shared_at']))) ?></td>
                <td class="fw-semibold"><?= e($log['listing_title']) ?></td>
                <td><span class="badge bg-light text-dark border"><?= e($log['channel']) ?></span></td>
                <td class="text-muted"><?= e($log['ip_address'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- All Agents Directory -->
<div class="bg-white border rounded-4 shadow-sm overflow-hidden">
  <div class="px-4 py-3 border-bottom d-flex justify-content-between align-items-center">
    <h2 class="h6 fw-bold mb-0">Partner Agents Directory (<?= count($agentsList) ?>)</h2>
    <span class="small text-muted">Click "Agent Info &amp; Logs" to inspect commission rates, period earnings, and share counts</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead class="table-light">
        <tr>
          <th>Agent</th>
          <th>Status</th>
          <th>Commission Rate</th>
          <th class="text-center">Total Shares</th>
          <th class="text-center">Clicks</th>
          <th>All-Time Earned</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($agentsList as $ag): ?>
          <tr>
            <td>
              <div class="fw-bold"><?= e($ag['full_name']) ?> <code class="text-muted"><?= e($ag['agent_code']) ?></code></div>
              <div class="text-muted" style="font-size:0.75rem;"><?= e($ag['email']) ?><?= $ag['company_name'] ? ' &bull; ' . e($ag['company_name']) : '' ?></div>
            </td>
            <td>
              <?php
              $stBadge = match ($ag['status']) {
                  'active' => 'bg-success',
                  'pending' => 'bg-warning text-dark',
                  'suspended' => 'bg-secondary',
                  default => 'bg-danger',
              };
              ?>
              <span class="badge <?= $stBadge ?> rounded-pill text-capitalize"><?= e($ag['status']) ?></span>
            </td>
            <td>
              <?php if ($ag['commission_override_type'] !== 'default' && $ag['commission_override_value'] !== null): ?>
                <span class="badge bg-info-subtle text-info-emphasis">
                  <?= e(format_commission_badge($ag['commission_override_type'], (float)$ag['commission_override_value'])) ?>
                </span>
              <?php else: ?>
                <span class="text-muted">Per-Listing Default</span>
              <?php endif; ?>
            </td>
            <td class="text-center fw-bold"><?= (int)$ag['total_shares'] ?></td>
            <td class="text-center"><?= (int)$ag['total_clicks'] ?></td>
            <td class="fw-bold text-success"><?= e(format_money((float)$ag['total_earned'])) ?></td>
            <td class="text-end text-nowrap">
              <a href="<?= e(app_url('admin/agents.php?agent_id=' . (int)$ag['id'])) ?>" class="btn btn-sm btn-outline-primary rounded-pill">
                Agent Info &amp; Logs
              </a>
              <?php if ($ag['status'] === 'pending'): ?>
                <form method="POST" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_status">
                  <input type="hidden" name="agent_id" value="<?= (int)$ag['id'] ?>">
                  <button type="submit" name="status" value="active" class="btn btn-sm btn-success rounded-pill">Approve</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add New Agent Modal (Immediate Active Access) -->
<div class="modal fade" id="addAgentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4">
      <div class="modal-header border-0">
        <h5 class="modal-title fw-bold"><i class="bi bi-person-plus-fill text-primary me-2"></i>Add New Agent (Active Immediately)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_agent">
        <div class="modal-body pt-0">
          <div class="mb-2">
            <label class="form-label small fw-semibold">Full Name *</label>
            <input type="text" name="full_name" class="form-control" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Email Address *</label>
            <input type="email" name="email" class="form-control" required>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Phone</label>
              <input type="text" name="phone" class="form-control">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Company / Channel</label>
              <input type="text" name="company_name" class="form-control">
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Login Password * (min 6 chars)</label>
            <input type="password" name="password" class="form-control" minlength="6" required>
          </div>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Commission Override</label>
              <select name="commission_override_type" class="form-select">
                <option value="default">Listing Default</option>
                <option value="percentage">Custom %</option>
                <option value="fixed">Custom Fixed (₹)</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Override Value</label>
              <input type="number" step="0.01" min="0" name="commission_override_value" class="form-control" placeholder="Optional">
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-light rounded-pill" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary rounded-pill px-4 fw-semibold">Create Active Agent</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
