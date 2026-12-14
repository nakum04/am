<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';

$pdo = db();
$ref = trim((string)($_GET['ref'] ?? ''));
$code = trim((string)($_GET['code'] ?? ''));
$itemId = (int)($_GET['item'] ?? 0);
$dest = ($_GET['dest'] ?? 'buy') === 'learn' ? 'learn' : 'buy';

$linkRow = null;

if ($ref !== '') {
    $stmt = $pdo->prepare(
        'SELECT al.id AS affiliate_link_id, al.agent_id, al.listing_id, al.share_token,
                a.agent_code, a.status AS agent_status,
                l.learn_more_url, l.buy_now_url, l.is_active AS listing_active
         FROM affiliate_links al
         INNER JOIN agents a ON a.id = al.agent_id
         INNER JOIN listings l ON l.id = al.listing_id
         WHERE al.share_token = ?
         LIMIT 1'
    );
    $stmt->execute([$ref]);
    $linkRow = $stmt->fetch();
} elseif ($code !== '' && $itemId > 0) {
    $stmt = $pdo->prepare(
        'SELECT a.id AS agent_id, a.agent_code, a.status AS agent_status,
                l.id AS listing_id, l.learn_more_url, l.buy_now_url, l.is_active AS listing_active
         FROM agents a
         INNER JOIN listings l ON l.id = ?
         WHERE a.agent_code = ?
         LIMIT 1'
    );
    $stmt->execute([$itemId, $code]);
    $row = $stmt->fetch();
    if ($row) {
        $shareToken = $row['agent_code'] . '-L' . (int)$row['listing_id'];
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO affiliate_links (agent_id, listing_id, share_token, share_count) VALUES (?, ?, ?, 0)'
        );
        $ins->execute([(int)$row['agent_id'], (int)$row['listing_id'], $shareToken]);

        $fetchLink = $pdo->prepare('SELECT id FROM affiliate_links WHERE agent_id = ? AND listing_id = ? LIMIT 1');
        $fetchLink->execute([(int)$row['agent_id'], (int)$row['listing_id']]);
        $row['affiliate_link_id'] = (int)$fetchLink->fetchColumn();
        $row['share_token'] = $shareToken;
        $linkRow = $row;
    }
}

if (!$linkRow || $linkRow['agent_status'] !== 'active' || (int)$linkRow['listing_active'] !== 1) {
    header('Location: ' . app_url('index.php'));
    exit;
}

$clickToken = 'clk_' . bin2hex(random_bytes(12));
$ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
$referrer = substr((string)($_SERVER['HTTP_REFERER'] ?? ''), 0, 500);

$cStmt = $pdo->prepare(
    'INSERT INTO affiliate_clicks (affiliate_link_id, agent_id, listing_id, click_token, ip_address, user_agent, referrer)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);
$cStmt->execute([
    (int)$linkRow['affiliate_link_id'],
    (int)$linkRow['agent_id'],
    (int)$linkRow['listing_id'],
    $clickToken,
    $ip !== '' ? $ip : null,
    $ua !== '' ? $ua : null,
    $referrer !== '' ? $referrer : null,
]);

setcookie('am_aff_ref', $clickToken, [
    'expires' => time() + 86400 * 30,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);

$rawTarget = $dest === 'learn' ? $linkRow['learn_more_url'] : $linkRow['buy_now_url'];
$targetUrl = resolve_target_url($rawTarget);
$finalUrl = append_query_params($targetUrl, [
    'aff_click' => $clickToken,
    'ref' => $linkRow['agent_code'],
]);

header('Location: ' . $finalUrl);
exit;
