<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
$user = require_role('admin_dsa');
$pdo = get_db();

$pending = $pdo->query(
    'SELECT vr.id, vr.reference_no, vr.incident_datetime, vr.location, vr.created_at,
            s.student_id_no, s.full_name AS student_name, d.code AS dept_code,
            vc.name AS category_name, vc.severity, u.full_name AS reporter_name
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     JOIN departments d ON d.id = s.department_id
     JOIN violation_categories vc ON vc.id = vr.category_id
     JOIN users u ON u.id = vr.reported_by
     WHERE vr.status = "pending_verification" AND vr.is_archived = 0
     ORDER BY vr.created_at ASC'
)->fetchAll();

$pageTitle = 'Pending DSA Verification';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-bold text-navy">Reports Awaiting DSA Verification (<?= count($pending) ?>)</h2>
        <a href="<?= e(url('modules/violations/index.php')) ?>" class="btn btn-sm btn-outline-navy">All Violation Records</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Student</th>
                    <th>Dept</th>
                    <th>Category</th>
                    <th>Severity</th>
                    <th>Reported By</th>
                    <th>Submitted</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($pending)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">All submitted reports have been reviewed.</td></tr>
            <?php else: ?>
                <?php foreach ($pending as $row): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($row['reference_no']) ?></td>
                        <td><?= e($row['student_name']) ?> <span class="text-muted">(<?= e($row['student_id_no']) ?>)</span></td>
                        <td><?= e($row['dept_code']) ?></td>
                        <td><?= e($row['category_name']) ?></td>
                        <td><?= status_badge($row['severity']) ?></td>
                        <td><?= e($row['reporter_name']) ?></td>
                        <td><?= format_dt($row['created_at']) ?></td>
                        <td class="text-end">
                            <a href="<?= e(url('modules/verification/review.php?id=' . (int) $row['id'])) ?>" class="btn btn-sm btn-navy">Review</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
