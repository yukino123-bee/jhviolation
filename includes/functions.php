<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

/**
 * HTML-escape any untrusted output to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build an application-relative URL cleanly (works in XAMPP subdirectory or built-in server).
 */
function base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $root   = str_replace('\\', '/', realpath(APP_ROOT) ?: APP_ROOT);
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');

    if ($docRoot !== '' && str_starts_with(strtolower($root), strtolower($docRoot))) {
        $rel = substr($root, strlen($docRoot));
        return rtrim($rel, '/');
    }
    return '';
}

function url(string $path = ''): string
{
    $base = base_path();
    $clean = '/' . ltrim($path, '/');
    return $base . $clean;
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    start_secure_session();
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
}

/**
 * AES-256-GCM encryption at rest for sensitive fields (e.g., student contact info).
 */
function encrypt_sensitive(?string $plaintext): ?string
{
    if ($plaintext === null || $plaintext === '') {
        return null;
    }
    $keyHex = env_val('APP_ENCRYPTION_KEY', '');
    $key = @hex2bin($keyHex);
    if ($key === false || strlen($key) !== 32) {
        return $plaintext;
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return $plaintext;
    }
    return 'enc:v1:' . base64_encode($iv . $tag . $cipher);
}

function decrypt_sensitive(?string $stored): string
{
    if ($stored === null || $stored === '') {
        return '';
    }
    if (!str_starts_with($stored, 'enc:v1:')) {
        return $stored;
    }
    $keyHex = env_val('APP_ENCRYPTION_KEY', '');
    $key = @hex2bin($keyHex);
    if ($key === false || strlen($key) !== 32) {
        return '[Encrypted]';
    }
    $raw = base64_decode(substr($stored, 7), true);
    if ($raw === false || strlen($raw) < 28) {
        return '[Encrypted]';
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return $plain === false ? '[Encrypted]' : $plain;
}

/**
 * Strong password policy: min 10 chars, upper, lower, digit, special char.
 */
function validate_password_strength(string $password): array
{
    $errors = [];
    if (strlen($password) < 10) {
        $errors[] = 'Password must be at least 10 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must contain at least one special character.';
    }
    return $errors;
}

function get_setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $stmt = get_db()->query('SELECT setting_key, setting_value FROM system_settings');
            foreach ($stmt->fetchAll() as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            error_log('[SETTINGS_LOAD_ERROR] ' . $e->getMessage());
        }
    }
    return $cache[$key] ?? $default;
}

function generate_report_reference(PDO $pdo): string
{
    $year = date('Y');
    $prefix = "VLR-{$year}-";
    $stmt = $pdo->prepare('SELECT reference_no FROM violation_reports WHERE reference_no LIKE :p ORDER BY id DESC LIMIT 1');
    $stmt->execute([':p' => $prefix . '%']);
    $last = $stmt->fetchColumn();
    $nextNum = 1;
    if (is_string($last) && preg_match('/-(\d+)$/', $last, $m)) {
        $nextNum = ((int) $m[1]) + 1;
    }
    return sprintf('%s%04d', $prefix, $nextNum);
}

function status_badge(string $status): string
{
    return match ($status) {
        'pending_verification', 'pending' => '<span class="badge bg-warning text-dark">Pending Verification</span>',
        'verified'                        => '<span class="badge bg-success">Verified</span>',
        'rejected'                        => '<span class="badge bg-danger">Rejected</span>',
        'active'                          => '<span class="badge bg-success">Active</span>',
        'inactive'                        => '<span class="badge bg-secondary">Inactive</span>',
        'unread'                          => '<span class="badge bg-primary">Unread</span>',
        'read'                            => '<span class="badge bg-secondary">Read</span>',
        'failed'                          => '<span class="badge bg-danger">Failed</span>',
        'minor'                           => '<span class="badge bg-info text-dark">Minor</span>',
        'major'                           => '<span class="badge bg-warning text-dark">Major</span>',
        'grave'                           => '<span class="badge bg-danger">Grave</span>',
        default                           => '<span class="badge bg-secondary">' . e($status) . '</span>',
    };
}

function format_dt(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    $ts = strtotime($dt);
    return $ts ? date('M d, Y h:i A', $ts) : e($dt);
}
