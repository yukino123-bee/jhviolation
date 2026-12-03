<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('dean');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('modules/notifications/index.php');
}
verify_csrf();

$nid = (int) ($_POST['notification_id'] ?? 0);
$stmt = get_db()->prepare(
    'UPDATE notifications SET status = "read", read_at = NOW()
     WHERE id = :id AND recipient_user_id = :uid AND status = "unread"'
);
$stmt->execute([':id' => $nid, ':uid' => $user['id']]);
set_flash('success', 'Notification marked as read.');
redirect('modules/notifications/index.php');
