<?php
declare(strict_types=1);

/**
 * Password change handler (invoked via the Profile dropdown modal on any page).
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(role_dashboard_path($user['role']));
}

verify_csrf();

// Safe local return URL only (prevents open redirect)
$returnTo = trim((string) ($_POST['return_to'] ?? ''));
if ($returnTo === '' || !str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
    $returnTo = url(role_dashboard_path($user['role']));
}

$current = (string) ($_POST['current_password'] ?? '');
$new     = (string) ($_POST['new_password'] ?? '');
$confirm = (string) ($_POST['confirm_password'] ?? '');

$errors = [];
$pdo = get_db();
$stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $user['id']]);
$hash = (string) $stmt->fetchColumn();

if (!password_verify($current, $hash)) {
    $errors[] = 'Current password is incorrect.';
}
if ($new !== $confirm) {
    $errors[] = 'New password and confirmation do not match.';
}
if ($current === $new && $new !== '') {
    $errors[] = 'New password must be different from your current password.';
}
$errors = array_merge($errors, validate_password_strength($new));

if (empty($errors)) {
    $newHash = password_hash($new, PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
        ->execute([':h' => $newHash, ':id' => $user['id']]);
    session_regenerate_id(true);
    log_audit((int) $user['id'], 'PASSWORD_CHANGED', 'users', (int) $user['id'], 'success', 'User changed own password.');
    set_flash('success', 'Your password has been updated securely.');
} else {
    log_audit((int) $user['id'], 'PASSWORD_CHANGE_FAILED', 'users', (int) $user['id'], 'failed', 'Validation or current password check failed.');
    set_flash('danger', implode(' ', $errors));
}

header('Location: ' . $returnTo);
exit;
