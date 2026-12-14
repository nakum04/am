<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

unset($_SESSION['agent_id']);
set_flash('info', 'You have signed out of your partner agent account.');
header('Location: ' . app_url('agent-login.php'));
exit;
