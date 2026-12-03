<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = current_user();
if ($user !== null) {
    redirect(role_dashboard_path($user['role']));
}
redirect('auth/login.php');
