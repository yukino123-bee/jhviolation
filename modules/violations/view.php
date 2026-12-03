<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('admin_dsa', 'faculty_staff', 'security', 'dean', 'student');
$pdo = get_db();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT vr.*, s.student_id_no, s.full_name AS student_name, s.course, s.year_level,
            s.department_id AS student_department_id, s.user_id AS student_user_id, s.portal_access_approved AS student_portal_approved,
            d.code AS dept_code, d.name AS dept_name,
            vc.name AS category_name, vc.severity, u.full_name AS reporter_name
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     JOIN departments d ON d.id = s.department_id
     JOIN violation_categories vc ON vc.id = vr.category_id
     JOIN users u ON u.id = vr.reported_by
     WHERE vr.id = :id LIMIT 1'
);
$stmt->execute([':id' => $id]);
$report = $stmt->fetch();

if (!$report || !can_view_report($user, $report)) {
    http_response_code(403);
    include dirname(__DIR__, 2) . '/includes/403.php';
    exit;
}

// Auto-mark Dean notification as read when opened from notification link
$notifId = (int) ($_GET['notif_id'] ?? 0);
if ($notifId > 0 && $user['role'] === 'dean') {
    $pdo->prepare('UPDATE notifications SET status = "read", read_at = NOW() WHERE id = :nid AND recipient_user_id = :uid AND status = "unread"')
        ->execute([':nid' => $notifId, ':uid' => $user['id']]);
}

// Handle soft-archive / restore (admin_dsa only, with confirmation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['archive', 'restore'], true)) {
    if ($user['role'] !== 'admin_dsa') {
        http_response_code(403);
        exit('Forbidden');
    }
    verify_csrf();
    $archVal = ($_POST['action'] === 'archive') ? 1 : 0;
    $pdo->prepare('UPDATE violation_reports SET is_archived = :a, archived_at = IF(:a2 = 1, NOW(), NULL), archived_by = IF(:a3 = 1, :uid, NULL) WHERE id = :id')
        ->execute([':a' => $archVal, ':a2' => $archVal, ':a3' => $archVal, ':uid' => $user['id'], ':id' => $id]);
    $actName = $archVal === 1 ? 'REPORT_ARCHIVED' : 'REPORT_RESTORED';
    log_audit((int) $user['id'], $actName, 'violation_reports', $id, 'success', "Report {$report['reference_no']} " . ($archVal === 1 ? 'archived' : 'restored') . '.');
    set_flash('success', "Report {$report['reference_no']} has been " . ($archVal === 1 ? 'archived' : 'restored') . '.');
    redirect('modules/violations/view.php?id=' . $id);
}

$stmtVerif = $pdo->prepare(
    'SELECT vv.*, u.full_name AS verifier_name
     FROM violation_verifications vv
     JOIN users u ON u.id = vv.verified_by
     WHERE vv.report_id = :rid
     ORDER BY vv.verified_at DESC'
);
$stmtVerif->execute([':rid' => $id]);
$verifications = $stmtVerif->fetchAll();

$auditTrail = [];
if ($user['role'] === 'admin_dsa') {
    $stmtAudit = $pdo->prepare(
        'SELECT al.*, u.username
         FROM audit_logs al
         LEFT JOIN users u ON u.id = al.user_id
         WHERE al.target_table = "violation_reports" AND al.target_id = :tid
         ORDER BY al.id DESC'
    );
    $stmtAudit->execute([':tid' => (string) $id]);
    $auditTrail = $stmtAudit->fetchAll();
}

$pageTitle = 'Violation Report — ' . $report['reference_no'];
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h6 mb-0 fw-bold text-navy"><?= e($report['reference_no']) ?> <?= (int) $report['is_archived'] === 1 ? '<span class="badge bg-dark ms-1">Archived</span>' : '' ?></h2>
        </div>
        <div class="d-flex gap-2">
            <?php if ($user['role'] === 'admin_dsa' && $report['status'] === 'pending_verification' && (int) $report['is_archived'] === 0): ?>
                <a href="<?= e(url('modules/verification/review.php?id=' . (int) $report['id'])) ?>" class="btn btn-sm btn-navy">Review &amp; Verify</a>
            <?php endif; ?>
            <?php if ($user['role'] === 'admin_dsa'): ?>
                <form method="post" class="m-0" data-confirm="<?= (int) $report['is_archived'] === 1 ? 'Restore this archived report?' : 'Archive this violation report? Original data will be preserved.' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= (int) $report['is_archived'] === 1 ? 'restore' : 'archive' ?>">
                    <button type="submit" class="btn btn-sm btn-outline-<?= (int) $report['is_archived'] === 1 ? 'success' : 'danger' ?>">
                        <?= (int) $report['is_archived'] === 1 ? 'Restore' : 'Archive Record' ?>
                    </button>
                </form>
            <?php endif; ?>
            <a href="<?= e(url('modules/violations/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
        </div>
    </div>
    <div class="card-body small">
        <div class="row g-3 mb-3">
            <div class="col-md-4"><span class="text-muted d-block">Status</span><?= status_badge($report['status']) ?></div>
            <div class="col-md-4"><span class="text-muted d-block">Student</span><strong><?= e($report['student_name']) ?> (<?= e($report['student_id_no']) ?>)</strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Department / Program</span><strong><?= e($report['dept_code']) ?> — <?= e($report['course']) ?> (Yr <?= (int) $report['year_level'] ?>)</strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Violation Category</span><strong><?= e($report['category_name']) ?></strong> <?= status_badge($report['severity']) ?></div>
            <div class="col-md-4"><span class="text-muted d-block">Incident Date &amp; Time</span><strong><?= format_dt($report['incident_datetime']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Location</span><strong><?= e($report['location']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Reporting Personnel</span><strong><?= e($report['reporter_name']) ?></strong></div>
            <div class="col-md-4"><span class="text-muted d-block">Submitted At</span><strong><?= format_dt($report['created_at']) ?></strong></div>
        </div>
        <div class="p-3 bg-light rounded border mb-3">
            <div class="text-muted fw-semibold mb-1">Original Submitted Incident Description</div>
            <div><?= nl2br(e($report['description'])) ?></div>
        </div>
        <?php if (!empty($report['evidence_path'])): ?>
            <a href="<?= e(url('modules/violations/evidence.php?id=' . (int) $report['id'])) ?>" class="btn btn-sm btn-outline-navy">
                <i class="bi bi-paperclip me-1"></i> Download Supporting Evidence (<?= e($report['evidence_original_name']) ?>)
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-bottom py-3">
        <h2 class="h6 mb-0 fw-bold text-navy">DSA Verification History</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 small">
            <thead>
                <tr>
                    <th>Decision</th>
                    <th>Verified By</th>
                    <th>Date &amp; Time</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($verifications)): ?>
                <tr><td colspan="4" class="text-center text-muted py-3">Pending DSA review. No verification actions recorded yet.</td></tr>
            <?php else: ?>
                <?php foreach ($verifications as $v): ?>
                    <tr>
                        <td><?= status_badge($v['decision']) ?></td>
                        <td><?= e($v['verifier_name']) ?></td>
                        <td><?= format_dt($v['verified_at']) ?></td>
                        <td><?= nl2br(e($v['remarks'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($user['role'] === 'admin_dsa'): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom py-3">
            <h2 class="h6 mb-0 fw-bold text-navy">Record Audit Trail</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 small">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($auditTrail as $a): ?>
                    <tr>
                        <td><?= format_dt($a['created_at']) ?></td>
                        <td><?= e($a['username'] ?? 'System') ?></td>
                        <td><code><?= e($a['action']) ?></code></td>
                        <td><?= e($a['details']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
