<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
$user = require_role('student');
$pdo = get_db();

$stmtStudent = $pdo->prepare(
    'SELECT s.*, d.code AS dept_code, d.name AS dept_name
     FROM students s
     JOIN departments d ON d.id = s.department_id
     WHERE s.user_id = :uid
     LIMIT 1'
);
$stmtStudent->execute([':uid' => $user['id']]);
$student = $stmtStudent->fetch();

$violations = [];
if ($student && (int) $student['portal_access_approved'] === 1) {
    $stmtV = $pdo->prepare(
        'SELECT vr.reference_no, vr.incident_datetime, vr.location, vr.status, vc.name AS category_name, vc.severity
         FROM violation_reports vr
         JOIN violation_categories vc ON vc.id = vr.category_id
         WHERE vr.student_id = :sid AND vr.status = "verified" AND vr.is_archived = 0
         ORDER BY vr.incident_datetime DESC'
    );
    $stmtV->execute([':sid' => $student['id']]);
    $violations = $stmtV->fetchAll();
}

$pageTitle = 'Student Portal';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<?php if (!$student): ?>
    <div class="alert alert-warning small">Your login account is not yet linked to a verified student record. Please contact the DSA Office.</div>
<?php else: ?>
    <?php
        $sParts = preg_split('/\s+/', trim((string) $student['full_name']));
        $sInit = strtoupper(substr($sParts[0] ?? 'S', 0, 1) . substr($sParts[1] ?? '', 0, 1));
        $vCount = count($violations);
    ?>

    <!-- Student Identity Banner -->
    <div class="student-hero-strip mb-3 mb-md-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <span class="student-hero-avatar"><?= e($sInit) ?></span>
            <div>
                <div class="h5 fw-bold mb-1 text-white"><?= e($student['full_name']) ?></div>
                <div class="small" style="color: #cfe8d4;">
                    <i class="bi bi-person-vcard me-1"></i><?= e($student['student_id_no']) ?>
                    &nbsp;&middot;&nbsp;
                    <?= e($student['course']) ?> (Year <?= (int) $student['year_level'] ?>)
                </div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-light text-dark"><?= e($student['dept_code']) ?></span>
            <?= status_badge($student['status']) ?>
        </div>
    </div>

    <!-- Compact Summary Row -->
    <div class="row g-3 mb-3 mb-md-4">
        <div class="col-6 col-md-4">
            <div class="stat-card">
                <div class="stat-label">Verified Violations</div>
                <div class="stat-value <?= $vCount > 0 ? 'text-danger' : 'text-success' ?>"><?= $vCount ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4">
            <div class="stat-card">
                <div class="stat-label">Disciplinary Standing</div>
                <div class="mt-1">
                    <?php if ($vCount === 0): ?>
                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Good Standing</span>
                    <?php else: ?>
                        <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle me-1"></i>Has Verified Record</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="stat-card">
                <div class="stat-label">College / Department</div>
                <div class="fw-bold text-navy mt-1 small"><?= e($student['dept_name']) ?> (<?= e($student['dept_code']) ?>)</div>
            </div>
        </div>
    </div>

    <!-- Verified Violation Status Table (Desktop) + Stacked Cards (Mobile) -->
    <div class="card border-0 shadow-sm">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h2 class="h6 mb-0 fw-bold text-navy"><i class="bi bi-shield-check me-1"></i> My Verified Violation Records</h2>
            <?php if ((int) $student['portal_access_approved'] === 1): ?>
                <span class="badge bg-navy"><?= $vCount ?> Record<?= $vCount === 1 ? '' : 's' ?></span>
            <?php endif; ?>
        </div>

        <?php if ((int) $student['portal_access_approved'] !== 1): ?>
            <div class="card-body p-4">
                <div class="alert alert-info small mb-0">
                    <i class="bi bi-lock me-1"></i> Disciplinary record viewing is restricted by default and requires institutional approval from the DSA Office.
                </div>
            </div>
        <?php else: ?>
            <!-- Desktop Enhanced Table -->
            <div class="table-responsive d-none d-md-block">
                <table class="table table-hover mb-0 small">
                    <thead>
                        <tr>
                            <th>Reference #</th>
                            <th>Violation Category</th>
                            <th>Severity</th>
                            <th>Incident Date &amp; Time</th>
                            <th>Location</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($violations)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5">
                                <i class="bi bi-patch-check-fill text-success fs-2 d-block mb-2"></i>
                                <div class="fw-bold text-navy">Good Standing</div>
                                <div class="text-muted small">You currently have no verified violation records on file.</div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($violations as $v): ?>
                            <tr>
                                <td class="fw-bold text-navy"><?= e($v['reference_no']) ?></td>
                                <td class="fw-semibold"><?= e($v['category_name']) ?></td>
                                <td><?= status_badge($v['severity']) ?></td>
                                <td><?= format_dt($v['incident_datetime']) ?></td>
                                <td><?= e($v['location']) ?></td>
                                <td><?= status_badge($v['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Stacked Cards -->
            <div class="d-md-none p-3 d-flex flex-column gap-3">
                <?php if (empty($violations)): ?>
                    <div class="text-center py-4 small">
                        <i class="bi bi-patch-check-fill text-success fs-2 d-block mb-2"></i>
                        <div class="fw-bold text-navy">Good Standing</div>
                        <div class="text-muted">You currently have no verified violation records on file.</div>
                    </div>
                <?php else: ?>
                    <?php foreach ($violations as $v): ?>
                        <div class="mobile-record-card p-3 small">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                <span class="fw-bold text-navy"><?= e($v['reference_no']) ?></span>
                                <div class="d-flex gap-1">
                                    <?= status_badge($v['severity']) ?>
                                    <?= status_badge($v['status']) ?>
                                </div>
                            </div>
                            <div class="fw-semibold mb-1"><?= e($v['category_name']) ?></div>
                            <div class="text-muted"><i class="bi bi-calendar-event me-1"></i><?= format_dt($v['incident_datetime']) ?></div>
                            <div class="text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($v['location']) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
