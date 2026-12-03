<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('admin_dsa');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('modules/notifications/index.php');
}
verify_csrf();

$pdo = get_db();
$nid = (int) ($_POST['notification_id'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT n.*, vr.reference_no, s.department_id, d.code AS dept_code
     FROM notifications n
     JOIN violation_reports vr ON vr.id = n.report_id
     JOIN students s ON s.id = vr.student_id
     JOIN departments d ON d.id = s.department_id
     WHERE n.id = :id AND n.status = "failed"
     LIMIT 1'
);
$stmt->execute([':id' => $nid]);
$failed = $stmt->fetch();

if (!$failed) {
    set_flash('warning', 'Failed notification not found.');
    redirect('modules/notifications/index.php');
}

$stmtDeans = $pdo->prepare(
    'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
     WHERE r.name = "dean" AND u.status = "active" AND u.department_id = :did'
);
$stmtDeans->execute([':did' => $failed['department_id']]);
$deans = $stmtDeans->fetchAll();

if (empty($deans)) {
    set_flash('danger', "Retry failed: No active Dean is assigned to {$failed['dept_code']}.");
    redirect('modules/notifications/index.php');
}

$pdo->beginTransaction();
try {
    $firstDean = (int) $deans[0]['id'];
    $pdo->prepare(
        'UPDATE notifications SET recipient_user_id = :uid, status = "unread", error_message = NULL WHERE id = :id'
    )->execute([':uid' => $firstDean, ':id' => $nid]);
    log_audit((int) $user['id'], 'NOTIFICATION_RETRIED', 'notifications', $nid, 'success', "Delivered retried notification for {$failed['reference_no']} to Dean user #{$firstDean}.", $pdo);
    $pdo->commit();
    set_flash('success', 'Notification successfully delivered to the concerned Dean.');
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('[NOTIF_RETRY_ERROR] ' . $e->getMessage());
    set_flash('danger', 'Error retrying notification.');
}

redirect('modules/notifications/index.php');
