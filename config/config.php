<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

// Database configuration (XAMPP MySQL `am` database)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'am');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Dedicated secret Admin login route (never rendered on public website)
define('ADMIN_SECRET_LOGIN_FILE', 'admin-secret-login.php');

// Detect app root filesystem & base URL path dynamically
define('APP_ROOT', realpath(__DIR__ . '/..') ?: dirname(__DIR__));

if (!defined('BASE_PATH')) {
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $appRootNorm = str_replace('\\', '/', APP_ROOT);
    $docRootNorm = rtrim(str_replace('\\', '/', $docRoot), '/');

    $basePath = '';
    if ($docRootNorm !== '' && stripos($appRootNorm, $docRootNorm) === 0) {
        $basePath = substr($appRootNorm, strlen($docRootNorm));
    } else {
        $basePath = '/am';
    }
    $basePath = '/' . trim($basePath, '/');
    if ($basePath === '/') {
        $basePath = '';
    }
    define('BASE_PATH', $basePath);
}

if (!defined('BASE_URL')) {
    $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)) ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    define('BASE_URL', $scheme . '://' . $host . BASE_PATH);
}
