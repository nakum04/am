<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return BASE_PATH . ($path !== '' ? '/' . $path : '/');
}

function rel_url(string $path = ''): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = rtrim(BASE_PATH, '/');
    $sub = '';
    if ($base === '') {
        $sub = trim($scriptDir, '/');
    } elseif (stripos($scriptDir, $base) === 0) {
        $sub = trim(substr($scriptDir, strlen($base)), '/');
    }
    $depth = $sub === '' ? 0 : count(explode('/', $sub));
    $prefix = str_repeat('../', $depth);
    return $prefix . ltrim($path, '/');
}

function full_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return rtrim(BASE_URL, '/') . ($path !== '' ? '/' . $path : '/');
}

function resolve_target_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '#';
    }
    if (preg_match('#^https?://#i', $url) || str_starts_with($url, '#')) {
        return $url;
    }
    return app_url($url);
}

function append_query_params(string $url, array $params): string
{
    if (empty($params)) {
        return $url;
    }
    $separator = str_contains($url, '?') ? '&' : '?';
    return $url . $separator . http_build_query($params);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

function get_site_settings(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $defaults = [
        'site_name' => 'AffiliateHub',
        'site_tagline' => 'CONNECT • SHARE • EARN',
        'hero_eyebrow' => 'Verified Digital Solutions',
        'footer_text' => 'AffiliateHub — Connect, share, and earn with verified digital platforms and partner programs.',
        'support_email' => 'support@affiliatehub.local',
        'currency_symbol' => '₹',
        'webhook_secret' => 'affiliatehub_wh_secret_2026',
    ];
    try {
        $rows = db()->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        // Fallback to defaults if table is unavailable
    }
    $cache = $defaults;
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    $all = get_site_settings();
    return $all[$key] ?? $default;
}

function render_brand_wordmark(string $siteName): string
{
    if (strcasecmp(trim($siteName), 'AffiliateHub') === 0) {
        return '<span style="color:#132644;">Affiliate</span><span style="color:#00A8D6;">Hub</span>';
    }
    return '<span style="color:#132644;">' . e($siteName) . '</span>';
}

function format_money(float $amount): string
{
    $symbol = setting('currency_symbol', '₹');
    if ($symbol === '$' || strtoupper($symbol) === 'USD') {
        $symbol = '₹';
    }
    $isNegative = $amount < 0;
    $rounded = round(abs($amount), 2);
    $formattedRaw = number_format($rounded, 2, '.', '');
    [$intPart, $decPart] = explode('.', $formattedRaw);

    if (strlen($intPart) > 3) {
        $lastThree = substr($intPart, -3);
        $rest = substr($intPart, 0, -3);
        $restGrouped = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
        $intPart = $restGrouped . ',' . $lastThree;
    }

    $numberStr = $decPart === '00' ? $intPart : ($intPart . '.' . $decPart);
    return ($isNegative ? '-' : '') . $symbol . $numberStr;
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    $text = trim($text, '-');
    return $text !== '' ? $text : 'item-' . bin2hex(random_bytes(3));
}

function generate_agent_code(PDO $pdo): string
{
    for ($i = 0; $i < 10; $i++) {
        $code = 'AGT' . random_int(1000, 99999);
        $stmt = $pdo->prepare('SELECT id FROM agents WHERE agent_code = ? LIMIT 1');
        $stmt->execute([$code]);
        if (!$stmt->fetch()) {
            return $code;
        }
    }
    return 'AGT' . strtoupper(bin2hex(random_bytes(4)));
}

function current_agent(): ?array
{
    if (empty($_SESSION['agent_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM agents WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['agent_id']]);
    $agent = $stmt->fetch();
    if (!$agent || $agent['status'] !== 'active') {
        unset($_SESSION['agent_id']);
        return null;
    }
    return $agent;
}

function require_agent(): array
{
    $agent = current_agent();
    if (!$agent) {
        set_flash('warning', 'Please sign in with an approved partner agent account to continue.');
        header('Location: ' . app_url('agent-login.php'));
        exit;
    }
    return $agent;
}

function current_admin(): ?array
{
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, name, email, username, created_at FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['admin_id']]);
    $admin = $stmt->fetch();
    if (!$admin) {
        unset($_SESSION['admin_id']);
        return null;
    }
    return $admin;
}

function require_admin(): array
{
    $admin = current_admin();
    if (!$admin) {
        header('Location: ' . app_url(ADMIN_SECRET_LOGIN_FILE));
        exit;
    }
    return $admin;
}

/**
 * Commission resolution priority:
 * 1. Per-agent + per-listing override (`agent_listing_commissions`)
 * 2. Per-agent override (`agents.commission_override_type` != 'default')
 * 3. Listing default commission (`listings.commission_type/value`)
 */
function resolve_commission_rule(PDO $pdo, int $agentId, int $listingId): array
{
    $stmt = $pdo->prepare(
        'SELECT commission_type, commission_value FROM agent_listing_commissions WHERE agent_id = ? AND listing_id = ? LIMIT 1'
    );
    $stmt->execute([$agentId, $listingId]);
    if ($row = $stmt->fetch()) {
        return [
            'commission_type' => $row['commission_type'],
            'commission_value' => (float)$row['commission_value'],
            'source' => 'agent_listing_override',
        ];
    }

    $stmt = $pdo->prepare(
        'SELECT commission_override_type, commission_override_value FROM agents WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$agentId]);
    if ($agent = $stmt->fetch()) {
        if ($agent['commission_override_type'] !== 'default' && $agent['commission_override_value'] !== null) {
            return [
                'commission_type' => $agent['commission_override_type'],
                'commission_value' => (float)$agent['commission_override_value'],
                'source' => 'agent_override',
            ];
        }
    }

    $stmt = $pdo->prepare('SELECT commission_type, commission_value FROM listings WHERE id = ? LIMIT 1');
    $stmt->execute([$listingId]);
    $listing = $stmt->fetch();

    return [
        'commission_type' => $listing['commission_type'] ?? 'percentage',
        'commission_value' => (float)($listing['commission_value'] ?? 10.00),
        'source' => 'listing_default',
    ];
}

function calculate_commission_amount(string $type, float $rate, float $orderAmount): float
{
    if ($type === 'fixed') {
        return round(max(0.0, $rate), 2);
    }
    return round(max(0.0, ($orderAmount * $rate) / 100), 2);
}

function record_conversion(PDO $pdo, array $params): array
{
    $agentId = (int)($params['agent_id'] ?? 0);
    $listingId = (int)($params['listing_id'] ?? 0);
    $clickId = !empty($params['click_id']) ? (int)$params['click_id'] : null;
    $orderAmount = (float)($params['order_amount'] ?? 0);
    $externalOrderId = trim((string)($params['external_order_id'] ?? ''));
    $status = in_array(($params['status'] ?? 'approved'), ['approved', 'paid', 'pending', 'cancelled'], true)
        ? $params['status']
        : 'approved';
    $notes = trim((string)($params['notes'] ?? ''));
    $convertedAt = $params['converted_at'] ?? date('Y-m-d H:i:s');

    if ($agentId <= 0 || $listingId <= 0) {
        throw new InvalidArgumentException('Valid agent_id and listing_id are required.');
    }

    if ($orderAmount <= 0) {
        $stmt = $pdo->prepare('SELECT default_price FROM listings WHERE id = ? LIMIT 1');
        $stmt->execute([$listingId]);
        $orderAmount = (float)($stmt->fetchColumn() ?: 0);
    }

    if ($externalOrderId === '') {
        $externalOrderId = 'ORD-' . strtoupper(bin2hex(random_bytes(4)));
    }

    $rule = resolve_commission_rule($pdo, $agentId, $listingId);
    $commissionAmount = calculate_commission_amount(
        $rule['commission_type'],
        $rule['commission_value'],
        $orderAmount
    );

    $stmt = $pdo->prepare(
        'INSERT INTO conversions
         (click_id, agent_id, listing_id, external_order_id, order_amount, commission_type, commission_rate, commission_amount, status, notes, converted_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $clickId,
        $agentId,
        $listingId,
        $externalOrderId,
        $orderAmount,
        $rule['commission_type'],
        $rule['commission_value'],
        $commissionAmount,
        $status,
        $notes !== '' ? $notes : null,
        $convertedAt,
    ]);

    return [
        'conversion_id' => (int)$pdo->lastInsertId(),
        'external_order_id' => $externalOrderId,
        'order_amount' => $orderAmount,
        'commission_type' => $rule['commission_type'],
        'commission_rate' => $rule['commission_value'],
        'commission_amount' => $commissionAmount,
        'rule_source' => $rule['source'],
    ];
}

function get_agent_earnings_summary(PDO $pdo, int $agentId): array
{
    $sql = "
        SELECT
            COALESCE(SUM(CASE WHEN status IN ('approved','paid') AND converted_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) THEN commission_amount ELSE 0 END), 0) AS last_day,
            COALESCE(SUM(CASE WHEN status IN ('approved','paid') AND converted_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH) THEN commission_amount ELSE 0 END), 0) AS last_month,
            COALESCE(SUM(CASE WHEN status IN ('approved','paid') AND converted_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR) THEN commission_amount ELSE 0 END), 0) AS last_year,
            COALESCE(SUM(CASE WHEN status IN ('approved','paid') THEN commission_amount ELSE 0 END), 0) AS from_beginning,
            COUNT(CASE WHEN status IN ('approved','paid') AND converted_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) THEN 1 END) AS count_day,
            COUNT(CASE WHEN status IN ('approved','paid') AND converted_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH) THEN 1 END) AS count_month,
            COUNT(CASE WHEN status IN ('approved','paid') AND converted_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR) THEN 1 END) AS count_year,
            COUNT(CASE WHEN status IN ('approved','paid') THEN 1 END) AS count_all
        FROM conversions
        WHERE agent_id = ?
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$agentId]);
    $row = $stmt->fetch();
    return $row ?: [
        'last_day' => 0, 'last_month' => 0, 'last_year' => 0, 'from_beginning' => 0,
        'count_day' => 0, 'count_month' => 0, 'count_year' => 0, 'count_all' => 0,
    ];
}

function format_commission_badge(string $type, float $value): string
{
    if ($type === 'fixed') {
        return format_money($value) . ' / sale';
    }
    return rtrim(rtrim(number_format($value, 2), '0'), '.') . '% commission';
}

function handle_image_upload(array $file, string $subdir = 'listings'): ?string
{
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        throw new RuntimeException('Uploaded image must be 3 MB or smaller.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg',
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Unsupported image format. Allowed: JPG, PNG, WEBP, GIF, SVG.');
    }

    $targetDir = APP_ROOT . '/assets/img/uploads/' . $subdir;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }

    $filename = bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $dest = $targetDir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Failed to save uploaded image.');
    }

    return 'assets/img/uploads/' . $subdir . '/' . $filename;
}
