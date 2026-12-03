<?php
declare(strict_types=1);

/**
 * Core application configuration and environment loader.
 * Never expose this file publicly (protected by config/.htaccess and router.php).
 */

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

/**
 * Load key=value pairs from .env into $_ENV without overriding existing server env vars.
 */
function load_env_file(string $path): void
{
    if (!is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $pos));
        $val = trim(substr($trimmed, $pos + 1));

        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }

        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $val;
        }
    }
}

load_env_file(APP_ROOT . DIRECTORY_SEPARATOR . '.env');

function env_val(string $key, string $default = ''): string
{
    if (array_key_exists($key, $_ENV)) {
        return (string) $_ENV[$key];
    }
    $v = getenv($key);
    return $v === false ? $default : (string) $v;
}

define('APP_NAME', env_val('APP_NAME', 'JHCSC Violation Alert System'));
define('APP_ENV', env_val('APP_ENV', 'local'));
define('APP_URL', rtrim(env_val('APP_URL', 'http://127.0.0.1:8080'), '/'));
define('APP_TIMEZONE', env_val('APP_TIMEZONE', 'Asia/Manila'));
define('SESSION_LIFETIME_SECONDS', max(300, (int) env_val('SESSION_LIFETIME_MINUTES', '30') * 60));

define('STORAGE_PATH', APP_ROOT . DIRECTORY_SEPARATOR . 'storage');
define('LOGS_PATH', STORAGE_PATH . DIRECTORY_SEPARATOR . 'logs');
define('BACKUPS_PATH', STORAGE_PATH . DIRECTORY_SEPARATOR . 'backups');
define('UPLOADS_PATH', STORAGE_PATH . DIRECTORY_SEPARATOR . 'uploads');

date_default_timezone_set(APP_TIMEZONE);

// Secure error handling: log to file, never leak internals to browser in production
ini_set('log_errors', '1');
ini_set('error_log', LOGS_PATH . DIRECTORY_SEPARATOR . 'php_errors.log');
ini_set('display_errors', APP_ENV === 'local' ? '0' : '0');
error_reporting(E_ALL);

/**
 * Configure and start a secure PHP session.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || str_starts_with(APP_URL, 'https://');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if ($isHttps || APP_ENV === 'production') {
        ini_set('session.cookie_secure', '1');
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps || APP_ENV === 'production',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    $sessDir = STORAGE_PATH . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessDir)) {
        @mkdir($sessDir, 0750, true);
    }
    if (is_dir($sessDir) && is_writable($sessDir)) {
        session_save_path($sessDir);
    }

    session_name('JHCSCSESSID');
    session_start();
}
