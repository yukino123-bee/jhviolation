<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
$user = require_role('admin_dsa', 'dean');
$pdo = get_db();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT s.*, d.code AS dept_code, d.name AS dept_name
     FROM students s
     JOIN departments d ON d.id = s.department_id
     WHERE s.id = :id LIMIT 1'
);
$stmt->execute([':id' => $id]);
$student = $stmt->fetch();

if (!$student) {
    set_flash('danger', 'Student not found.');
    redirect('modules/students/index.php');
}

if ($user['role'] === 'dean' && (int) $student['department_id'] !== (int) ($user['department_id'] ?? 0)) {
    http_response_code(403);
    include dirname(__DIR__, 2) . '/includes/403.php';
    exit;
}

$sqlHist = 'SELECT vr.id, vr.reference_no, vr.incident_datetime, vr.location, vr.status, vc.name AS category_name, vc.severity
            FROM violation_reports vr
            JOIN violation_categories vc ON vc.id = vr.category_id
            WHERE vr.student_id = :sid AND vr.is_archived = 0';
if ($user['role'] === 'dean') {
    $sqlHist .= ' AND vr.status = "verified"';
}
$sqlHist .= ' ORDER BY vr.incident_datetime DESC';

$stmtH = $pdo->prepare($sqlHist);
$stmtH->execute([':sid' => $id]);
$history = $stmtH->fetchAll();

$pageTitle = 'Student Profile — ' . $student['student_id_no'];
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-bold text-navy"><?= e($student['full_name']) ?> (<?= e($student['student_id_no']) ?>)</h2>
        <div class="d-flex gap-2">
            <?php if ($user['role'] === 'admin_dsa'): ?>
                <a href="<?= e(url('modules/students/edit.php?id=' . (int) $student['id'])) ?>" class="btn btn-sm btn-outline-navy">Edit</a>
            <?php endif; ?>
            <a href="<?= e(url('modules/students/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-md-4"><span class="text-muted d-block">Course / Program</span><strong><?= e($student['course']) ?></strong></div>
            <div class="col-md-2"><span class="text-muted d-block">Year Level</span><strong>Year <?= (int) $student['year_level'] ?></strong></div>
            <div class="col-md-3"><span class="text-muted d-block">Department</span><strong><?= e($student['dept_name']) ?> (<?= e($student['dept_code']) ?>)</strong></div>
            <div class="col-md-3"><span class="text-muted d-block">Status</span><?= status_badge($student['status']) ?></div>
            <?php if ($user['role'] === 'admin_dsa'): ?>
                <div class="col-md-4"><span class="text-muted d-block">Contact Info</span><strong><?= e(decrypt_sensitive($student['contact_info_encrypted']) ?: '—') ?></strong></div>
                <div class="col-md-4"><span class="text-muted d-block">Student Portal Access</span><strong><?= (int) $student['portal_access_approved'] === 1 ? 'Approved' : 'Restricted' ?></strong></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom py-3">
        <h2 class="h6 mb-0 fw-bold text-navy">Violation History</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Category</th>
                    <th>Severity</th>
                    <th>Incident Date</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($history)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No violation records found for this student.</td></tr>
            <?php else: ?>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($h['reference_no']) ?></td>
                        <td><?= e($h['category_name']) ?></td>
                        <td><?= status_badge($h['severity']) ?></td>
                        <td><?= format_dt($h['incident_datetime']) ?></td>
                        <td><?= e($h['location']) ?></td>
                        <td><?= status_badge($h['status']) ?></td>
                        <td class="text-end"><a href="<?= e(url('modules/violations/view.php?id=' . (int) $h['id'])) ?>" class="btn btn-sm btn-outline-navy">View</a></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
