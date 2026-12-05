<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';

header('Content-Type: application/json; charset=UTF-8');
if (empty($_COOKIE['JHCSCSESSID'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthenticated']);
    exit;
}

$user = current_user();
if ($user === null) {
    // Never overwrite the browser's active session cookie (e.g. a fresh login page session)
    // when an in-flight background poll returns 401 after logout.
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
    header_remove('Set-Cookie');
    http_response_code(401);
    echo json_encode(['error' => 'Unauthenticated']);
    exit;
}

$pdo = get_db();
$role = $user['role'];
$data = ['alerts' => 0, 'messages' => 0];

if ($role === 'admin_dsa') {
    $data['alerts'] = (int) $pdo->query('SELECT COUNT(*) FROM violation_reports WHERE status = "pending_verification" AND is_archived = 0')->fetchColumn();
} elseif ($role === 'dean') {
    $st = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_user_id = :uid AND status = "unread"');
    $st->execute([':uid' => $user['id']]);
    $data['alerts'] = (int) $st->fetchColumn();
}

if (in_array($role, ['admin_dsa', 'faculty_staff', 'security', 'dean'], true)) {
    $stM = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE receiver_id = :uid AND read_at IS NULL');
    $stM->execute([':uid' => $user['id']]);
    $data['messages'] = (int) $stM->fetchColumn();
}

echo json_encode($data);
exit;
