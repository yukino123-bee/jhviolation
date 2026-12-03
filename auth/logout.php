<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    redirect('index.php');
}

verify_csrf();
$user = current_user();
if ($user !== null) {
    log_audit((int) $user['id'], 'LOGOUT', 'users', (int) $user['id'], 'success', 'User logged out.');
}

destroy_session_completely();
set_flash('success', 'You have been securely logged out.');
redirect('auth/login.php');
