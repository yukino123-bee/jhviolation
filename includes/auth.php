<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/audit_logger.php';

function current_user(): ?array
{
    start_secure_session();
    if (empty($_SESSION['user']['id'])) {
        return null;
    }

    // Enforce session inactivity timeout
    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) > SESSION_LIFETIME_SECONDS) {
        $uid = (int) $_SESSION['user']['id'];
        log_audit($uid, 'SESSION_EXPIRED', 'users', $uid, 'success', 'Session expired due to inactivity.');
        destroy_session_completely();
        set_flash('warning', 'Your session expired due to inactivity. Please log in again.');
        return null;
    }

    $_SESSION['last_activity'] = time();
    return $_SESSION['user'];
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect('auth/login.php');
    }

    // Re-check account is still active in DB (prevents deactivated users keeping old sessions)
    $stmt = get_db()->prepare(
        'SELECT u.id, u.status, r.name AS role_name, u.department_id, u.full_name, u.username, u.email
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $user['id']]);
    $fresh = $stmt->fetch();

    if (!$fresh || $fresh['status'] !== 'active') {
        destroy_session_completely();
        set_flash('danger', 'Your account is no longer active. Please contact DSA/Admin.');
        redirect('auth/login.php');
    }

    $_SESSION['user'] = [
        'id'            => (int) $fresh['id'],
        'username'      => $fresh['username'],
        'email'         => $fresh['email'],
        'full_name'     => $fresh['full_name'],
        'role'          => $fresh['role_name'],
        'department_id' => $fresh['department_id'] !== null ? (int) $fresh['department_id'] : null,
    ];

    return $_SESSION['user'];
}

function is_login_locked_out(string $identifier, string $ip): bool
{
    $maxAttempts = max(3, (int) get_setting('max_login_attempts', '5'));
    $lockMinutes = max(5, (int) get_setting('lockout_minutes', '15'));

    $stmt = get_db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE (identifier = :ident OR ip_address = :ip)
           AND success = 0
           AND attempted_at >= (NOW() - INTERVAL :mins MINUTE)'
    );
    $stmt->bindValue(':ident', strtolower($identifier));
    $stmt->bindValue(':ip', $ip);
    $stmt->bindValue(':mins', $lockMinutes, PDO::PARAM_INT);
    $stmt->execute();

    return ((int) $stmt->fetchColumn()) >= $maxAttempts;
}

function record_login_attempt(string $identifier, string $ip, bool $success): void
{
    $stmt = get_db()->prepare(
        'INSERT INTO login_attempts (identifier, ip_address, attempted_at, success)
         VALUES (:ident, :ip, NOW(), :success)'
    );
    $stmt->execute([
        ':ident'   => strtolower(substr($identifier, 0, 120)),
        ':ip'      => $ip,
        ':success' => $success ? 1 : 0,
    ]);
}

/**
 * Authenticate a user by username or email + password.
 * Returns [bool $ok, string $errorMessage].
 */
function attempt_login(string $identifier, string $password): array
{
    $identifier = trim($identifier);
    $ip = client_ip();

    if ($identifier === '' || $password === '') {
        return [false, 'Please enter both your username/email and password.'];
    }

    if (is_login_locked_out($identifier, $ip)) {
        log_audit(null, 'LOGIN_BLOCKED', 'users', null, 'failed', 'Too many failed login attempts for identifier.');
        return [false, 'Too many failed login attempts. Please wait before trying again.'];
    }

    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT u.id, u.username, u.email, u.full_name, u.password_hash, u.status, u.department_id, r.name AS role_name
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.username = :u OR u.email = :e
         LIMIT 1'
    );
    $stmt->execute([':u' => $identifier, ':e' => $identifier]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        record_login_attempt($identifier, $ip, false);
        log_audit($user ? (int) $user['id'] : null, 'LOGIN_FAILED', 'users', $user['id'] ?? null, 'failed', 'Invalid credentials.');
        return [false, 'Invalid username/email or password.'];
    }

    if ($user['status'] !== 'active') {
        record_login_attempt($identifier, $ip, false);
        log_audit((int) $user['id'], 'LOGIN_DENIED_STATUS', 'users', (int) $user['id'], 'failed', 'Account status is ' . $user['status'] . '.');
        return [false, 'Your account is not active or is awaiting administrator approval.'];
    }

    // Rehash password transparently if PHP's PASSWORD_DEFAULT cost/algo upgraded
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
            ->execute([':h' => $newHash, ':id' => $user['id']]);
    }

    record_login_attempt($identifier, $ip, true);
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
        ->execute([':id' => $user['id']]);

    start_secure_session();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'            => (int) $user['id'],
        'username'      => $user['username'],
        'email'         => $user['email'],
        'full_name'     => $user['full_name'],
        'role'          => $user['role_name'],
        'department_id' => $user['department_id'] !== null ? (int) $user['department_id'] : null,
    ];
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    log_audit((int) $user['id'], 'LOGIN_SUCCESS', 'users', (int) $user['id'], 'success', 'User logged in.');

    return [true, ''];
}

function destroy_session_completely(): void
{
    start_secure_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();
}

function role_dashboard_path(string $role): string
{
    return match ($role) {
        'admin_dsa'     => 'dsa/dashboard.php',
        'faculty_staff' => 'faculty/dashboard.php',
        'security'      => 'faculty/dashboard.php',
        'dean'          => 'dean/dashboard.php',
        'student'       => 'student/dashboard.php',
        default         => 'auth/login.php',
    };
}
