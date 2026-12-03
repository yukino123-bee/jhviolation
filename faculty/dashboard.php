<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
$user = require_role('faculty_staff', 'security');
$pdo = get_db();

$stmtCounts = $pdo->prepare(
    'SELECT
        COUNT(*) AS total,
        SUM(status = "pending_verification") AS pending,
        SUM(status = "verified") AS verified,
        SUM(status = "rejected") AS rejected
     FROM violation_reports
     WHERE reported_by = :uid AND is_archived = 0'
);
$stmtCounts->execute([':uid' => $user['id']]);
$counts = $stmtCounts->fetch() ?: ['total' => 0, 'pending' => 0, 'verified' => 0, 'rejected' => 0];

$stmtRecent = $pdo->prepare(
    'SELECT vr.id, vr.reference_no, vr.incident_datetime, vr.status, vr.created_at,
            s.student_id_no, s.full_name AS student_name, vc.name AS category_name
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     JOIN violation_categories vc ON vc.id = vr.category_id
     WHERE vr.reported_by = :uid AND vr.is_archived = 0
     ORDER BY vr.created_at DESC
     LIMIT 10'
);
$stmtRecent->execute([':uid' => $user['id']]);
$recent = $stmtRecent->fetchAll();

$pageTitle = $user['role'] === 'security' ? 'Security Dashboard' : 'Faculty Dashboard';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">Submit student violation reports and track DSA verification status.</p>
    <a href="<?= e(url('modules/violations/create.php')) ?>" class="btn btn-navy btn-sm">
        <i class="bi bi-plus-circle me-1"></i> Submit Violation Report
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-label">My Submissions</div>
            <div class="stat-value"><?= (int) $counts['total'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-label">Pending DSA Review</div>
            <div class="stat-value text-warning"><?= (int) $counts['pending'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-label">Verified</div>
            <div class="stat-value text-success"><?= (int) $counts['verified'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-label">Rejected</div>
            <div class="stat-value text-danger"><?= (int) $counts['rejected'] ?></div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
        <h2 class="h6 mb-0 fw-bold text-navy">Recent Submissions</h2>
        <a href="<?= e(url('modules/violations/index.php')) ?>" class="btn btn-sm btn-outline-navy">All My Reports</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Student</th>
                    <th>Category</th>
                    <th>Incident Date</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($recent)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">You have not submitted any violation reports yet.</td></tr>
            <?php else: ?>
                <?php foreach ($recent as $row): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($row['reference_no']) ?></td>
                        <td><?= e($row['student_name']) ?> <span class="text-muted">(<?= e($row['student_id_no']) ?>)</span></td>
                        <td><?= e($row['category_name']) ?></td>
                        <td><?= format_dt($row['incident_datetime']) ?></td>
                        <td><?= status_badge($row['status']) ?></td>
                        <td class="text-end">
                            <a href="<?= e(url('modules/violations/view.php?id=' . (int) $row['id'])) ?>" class="btn btn-sm btn-outline-navy">View</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
