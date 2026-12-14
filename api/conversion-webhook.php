<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '{}', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$expectedSecret = setting('webhook_secret', '');
$providedSecret = (string)($_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? ($payload['webhook_secret'] ?? ''));

if ($expectedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid webhook secret']);
    exit;
}

$pdo = db();
$clickToken = trim((string)($payload['click_token'] ?? ''));
$agentCode = trim((string)($payload['agent_code'] ?? ''));
$listingId = (int)($payload['listing_id'] ?? 0);
$listingSlug = trim((string)($payload['listing_slug'] ?? ''));
$orderAmount = (float)($payload['order_amount'] ?? 0);
$externalOrderId = trim((string)($payload['external_order_id'] ?? ''));
$notes = trim((string)($payload['notes'] ?? 'Webhook conversion'));

$clickId = null;
$agentId = 0;

if ($clickToken !== '') {
    $cStmt = $pdo->prepare('SELECT id, agent_id, listing_id FROM affiliate_clicks WHERE click_token = ? LIMIT 1');
    $cStmt->execute([$clickToken]);
    if ($click = $cStmt->fetch()) {
        $clickId = (int)$click['id'];
        $agentId = (int)$click['agent_id'];
        if ($listingId <= 0) {
            $listingId = (int)$click['listing_id'];
        }
    }
}

if ($agentId <= 0 && $agentCode !== '') {
    $aStmt = $pdo->prepare("SELECT id FROM agents WHERE agent_code = ? AND status = 'active' LIMIT 1");
    $aStmt->execute([$agentCode]);
    $agentId = (int)($aStmt->fetchColumn() ?: 0);
}

if ($listingId <= 0 && $listingSlug !== '') {
    $lStmt = $pdo->prepare('SELECT id FROM listings WHERE slug = ? LIMIT 1');
    $lStmt->execute([$listingSlug]);
    $listingId = (int)($lStmt->fetchColumn() ?: 0);
}

if ($agentId <= 0 || $listingId <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Could not resolve active agent or listing from click_token / agent_code / listing_id']);
    exit;
}

try {
    $result = record_conversion($pdo, [
        'click_id' => $clickId,
        'agent_id' => $agentId,
        'listing_id' => $listingId,
        'order_amount' => $orderAmount,
        'external_order_id' => $externalOrderId,
        'status' => 'approved',
        'notes' => $notes,
    ]);
    http_response_code(201);
    echo json_encode(['ok' => true] + $result);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to record conversion']);
}
