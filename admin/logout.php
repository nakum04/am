<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

unset($_SESSION['admin_id']);
header('Location: ' . app_url(ADMIN_SECRET_LOGIN_FILE));
exit;
