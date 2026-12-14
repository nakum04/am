<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$agent = current_agent();
if (!$agent) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Partner agent sign-in required']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '{}', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($payload['csrf_token'] ?? null);
if (!verify_csrf(is_string($csrf) ? $csrf : null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$listingId = (int)($payload['listing_id'] ?? 0);
$channel = preg_replace('/[^a-z0-9_\-]/i', '', (string)($payload['channel'] ?? 'direct'));
if ($channel === '') {
    $channel = 'direct';
}
$logEvent = !isset($payload['log_event']) || (bool)$payload['log_event'];

$pdo = db();
$stmt = $pdo->prepare('SELECT id, title, commission_type, commission_value FROM listings WHERE id = ? AND is_active = 1 LIMIT 1');
$stmt->execute([$listingId]);
$listing = $stmt->fetch();

if (!$listing) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Listing not found or inactive']);
    exit;
}

$agentId = (int)$agent['id'];
$shareToken = $agent['agent_code'] . '-L' . $listingId;

$pdo->beginTransaction();
try {
    $findStmt = $pdo->prepare('SELECT id, share_token, share_count FROM affiliate_links WHERE agent_id = ? AND listing_id = ? LIMIT 1');
    $findStmt->execute([$agentId, $listingId]);
    $link = $findStmt->fetch();

    if (!$link) {
        $insStmt = $pdo->prepare(
            'INSERT INTO affiliate_links (agent_id, listing_id, share_token, share_count, last_shared_at)
             VALUES (?, ?, ?, 0, NULL)'
        );
        $insStmt->execute([$agentId, $listingId, $shareToken]);
        $linkId = (int)$pdo->lastInsertId();
        $shareCount = 0;
    } else {
        $linkId = (int)$link['id'];
        $shareToken = $link['share_token'];
        $shareCount = (int)$link['share_count'];
    }

    if ($logEvent) {
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $logStmt = $pdo->prepare(
            'INSERT INTO share_logs (affiliate_link_id, agent_id, listing_id, channel, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $logStmt->execute([$linkId, $agentId, $listingId, $channel, $ip ?: null, $ua ?: null]);

        $updStmt = $pdo->prepare(
            'UPDATE affiliate_links SET share_count = share_count + 1, last_shared_at = NOW() WHERE id = ?'
        );
        $updStmt->execute([$linkId]);
        $shareCount++;
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to generate share link']);
    exit;
}

$rule = resolve_commission_rule($pdo, $agentId, $listingId);
$commissionLabel = format_commission_badge($rule['commission_type'], (float)$rule['commission_value']);

echo json_encode([
    'ok' => true,
    'listing_id' => $listingId,
    'listing_title' => $listing['title'],
    'share_token' => $shareToken,
    'share_url' => full_url('go.php?ref=' . urlencode($shareToken)),
    'share_count' => $shareCount,
    'commission_label' => $commissionLabel,
]);
