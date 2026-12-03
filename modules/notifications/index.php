<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('admin_dsa', 'dean');
$pdo = get_db();

if ($user['role'] === 'dean') {
    $stmt = $pdo->prepare(
        'SELECT n.*, vr.reference_no, u.full_name AS recipient_name
         FROM notifications n
         JOIN violation_reports vr ON vr.id = n.report_id
         JOIN users u ON u.id = n.recipient_user_id
         WHERE n.recipient_user_id = :uid
         ORDER BY n.created_at DESC'
    );
    $stmt->execute([':uid' => $user['id']]);
} else {
    $stmt = $pdo->query(
        'SELECT n.*, vr.reference_no, u.full_name AS recipient_name
         FROM notifications n
         JOIN violation_reports vr ON vr.id = n.report_id
         JOIN users u ON u.id = n.recipient_user_id
         ORDER BY FIELD(n.status, "failed", "unread", "read"), n.created_at DESC'
    );
}
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifications';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-bold text-navy"><?= $user['role'] === 'dean' ? 'My Verified Violation Alerts' : 'System Notification Log' ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Reference</th>
                    <?php if ($user['role'] === 'admin_dsa'): ?><th>Recipient</th><?php endif; ?>
                    <th>Message</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($notifications)): ?>
                <tr><td colspan="<?= $user['role'] === 'admin_dsa' ? 6 : 5 ?>" class="text-center text-muted py-4">No notifications recorded.</td></tr>
            <?php else: ?>
                <?php foreach ($notifications as $n): ?>
                    <tr class="<?= $n['status'] === 'unread' ? 'table-light fw-semibold' : '' ?>">
                        <td><?= format_dt($n['created_at']) ?></td>
                        <td><?= e($n['reference_no']) ?></td>
                        <?php if ($user['role'] === 'admin_dsa'): ?><td><?= e($n['recipient_name']) ?></td><?php endif; ?>
                        <td>
                            <?= e($n['message']) ?>
                            <?php if (!empty($n['error_message'])): ?>
                                <div class="text-danger small mt-1"><i class="bi bi-exclamation-triangle me-1"></i><?= e($n['error_message']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= status_badge($n['status']) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('modules/violations/view.php?id=' . (int) $n['report_id'] . '&notif_id=' . (int) $n['id'])) ?>" class="btn btn-sm btn-outline-navy">Open</a>
                            <?php if ($user['role'] === 'dean' && $n['status'] === 'unread'): ?>
                                <form method="post" action="<?= e(url('modules/notifications/mark_read.php')) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="notification_id" value="<?= (int) $n['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Mark Read</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($user['role'] === 'admin_dsa' && $n['status'] === 'failed'): ?>
                                <form method="post" action="<?= e(url('modules/notifications/retry.php')) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="notification_id" value="<?= (int) $n['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-warning">Retry Delivery</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
