<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

/**
 * Generate or return the current session's CSRF token.
 */
function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Check whether the submitted POST CSRF token matches the current session token.
 */
function is_valid_csrf(): bool
{
    start_secure_session();
    $submitted = $_POST['csrf_token'] ?? '';
    $expected  = $_SESSION['csrf_token'] ?? '';

    return is_string($submitted) && is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
}

/**
 * Verify CSRF token on state-changing POST requests.
 */
function verify_csrf(): void
{
    if (!is_valid_csrf()) {
        http_response_code(403);
        exit('Invalid or expired security token (CSRF check failed). Please go back and try again.');
    }
}
