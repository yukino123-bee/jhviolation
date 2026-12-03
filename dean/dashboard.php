<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
$user = require_role('dean');
$pdo = get_db();

$deptId = (int) ($user['department_id'] ?? 0);

$stmtDept = $pdo->prepare('SELECT code, name FROM departments WHERE id = :id');
$stmtDept->execute([':id' => $deptId]);
$dept = $stmtDept->fetch() ?: ['code' => 'N/A', 'name' => 'Unassigned Department'];

$stmtUnread = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_user_id = :uid AND status = "unread"');
$stmtUnread->execute([':uid' => $user['id']]);
$unreadCount = (int) $stmtUnread->fetchColumn();

$stmtVerified = $pdo->prepare(
    'SELECT COUNT(*) FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     WHERE s.department_id = :did AND vr.status = "verified" AND vr.is_archived = 0'
);
$stmtVerified->execute([':did' => $deptId]);
$verifiedTotal = (int) $stmtVerified->fetchColumn();

$stmtStudents = $pdo->prepare('SELECT COUNT(*) FROM students WHERE department_id = :did AND status = "active"');
$stmtStudents->execute([':did' => $deptId]);
$deptStudents = (int) $stmtStudents->fetchColumn();

$stmtNotifs = $pdo->prepare(
    'SELECT n.id, n.report_id, n.title, n.message, n.status, n.created_at, vr.reference_no
     FROM notifications n
     JOIN violation_reports vr ON vr.id = n.report_id
     WHERE n.recipient_user_id = :uid
     ORDER BY n.created_at DESC
     LIMIT 8'
);
$stmtNotifs->execute([':uid' => $user['id']]);
$notifs = $stmtNotifs->fetchAll();

$pageTitle = 'Dean Dashboard — ' . $dept['code'];
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="mb-3">
    <p class="text-muted small mb-0">Department: <strong><?= e($dept['name']) ?> (<?= e($dept['code']) ?>)</strong> — Showing verified violation alerts assigned to your department.</p>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-label">Unread Alerts</div>
            <div class="stat-value text-primary"><?= $unreadCount ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-label">Verified Violations (<?= e($dept['code']) ?>)</div>
            <div class="stat-value text-success"><?= $verifiedTotal ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-label">Active Students (<?= e($dept['code']) ?>)</div>
            <div class="stat-value"><?= $deptStudents ?></div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
        <h2 class="h6 mb-0 fw-bold text-navy">Recent Verified Violation Notifications</h2>
        <a href="<?= e(url('modules/notifications/index.php')) ?>" class="btn btn-sm btn-outline-navy">All Notifications</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Reference</th>
                    <th>Notification</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($notifs)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">No verified violation notifications yet.</td></tr>
            <?php else: ?>
                <?php foreach ($notifs as $n): ?>
                    <tr class="<?= $n['status'] === 'unread' ? 'table-light fw-semibold' : '' ?>">
                        <td><?= format_dt($n['created_at']) ?></td>
                        <td><?= e($n['reference_no']) ?></td>
                        <td><?= e($n['message']) ?></td>
                        <td><?= status_badge($n['status']) ?></td>
                        <td class="text-end">
                            <a href="<?= e(url('modules/violations/view.php?id=' . (int) $n['report_id'] . '&notif_id=' . (int) $n['id'])) ?>" class="btn btn-sm btn-navy">Open Report</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
