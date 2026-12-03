<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('admin_dsa');
$pdo = get_db();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT vr.*, s.student_id_no, s.full_name AS student_name, s.course, s.year_level,
            s.department_id AS student_department_id, d.code AS dept_code, d.name AS dept_name,
            vc.name AS category_name, vc.severity, u.full_name AS reporter_name, u.username AS reporter_username
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     JOIN departments d ON d.id = s.department_id
     JOIN violation_categories vc ON vc.id = vr.category_id
     JOIN users u ON u.id = vr.reported_by
     WHERE vr.id = :id AND vr.is_archived = 0
     LIMIT 1'
);
$stmt->execute([':id' => $id]);
$report = $stmt->fetch();

if (!$report) {
    set_flash('danger', 'Violation report not found.');
    redirect('modules/verification/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $decision = (string) ($_POST['decision'] ?? '');
    $remarks  = trim((string) ($_POST['remarks'] ?? ''));

    if ($report['status'] !== 'pending_verification') {
        $errors[] = 'This report has already been processed.';
    }
    if (!in_array($decision, ['verified', 'rejected'], true)) {
        $errors[] = 'Invalid verification decision.';
    }
    if ($remarks === '' || mb_strlen($remarks) < 5) {
        $errors[] = 'Verification remarks are required (at least 5 characters).';
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            // 1. Update report status (preserving original submitted description/details)
            $pdo->prepare('UPDATE violation_reports SET status = :st WHERE id = :id')
                ->execute([':st' => $decision, ':id' => $id]);

            // 2. Record verification history entry
            $pdo->prepare(
                'INSERT INTO violation_verifications (report_id, verified_by, decision, remarks, verified_at)
                 VALUES (:rid, :vby, :dec, :rem, NOW())'
            )->execute([
                ':rid' => $id,
                ':vby' => $user['id'],
                ':dec' => $decision,
                ':rem' => $remarks,
            ]);

            // 3. Audit log entry for verification/rejection
            $action = $decision === 'verified' ? 'REPORT_VERIFIED' : 'REPORT_REJECTED';
            log_audit((int) $user['id'], $action, 'violation_reports', $id, 'success', "Report {$report['reference_no']} marked {$decision}.", $pdo);

            // 4. If verified, notify the active Dean(s) of the student's department
            $notifNotice = '';
            if ($decision === 'verified') {
                $stmtDeans = $pdo->prepare(
                    'SELECT u.id, u.full_name
                     FROM users u
                     JOIN roles r ON r.id = u.role_id
                     WHERE r.name = "dean" AND u.status = "active" AND u.department_id = :did'
                );
                $stmtDeans->execute([':did' => $report['student_department_id']]);
                $deans = $stmtDeans->fetchAll();

                $title = 'Verified Violation Report: ' . $report['reference_no'];
                // Minimal message without exposing sensitive student details publicly
                $msg = "A violation report (Ref: {$report['reference_no']}) under {$report['dept_code']} has been verified by DSA and is ready for review.";

                if (!empty($deans)) {
                    $insNotif = $pdo->prepare(
                        'INSERT INTO notifications (report_id, recipient_user_id, title, message, status)
                         VALUES (:rid, :uid, :title, :msg, "unread")'
                    );
                    foreach ($deans as $dean) {
                        $insNotif->execute([
                            ':rid'   => $id,
                            ':uid'   => $dean['id'],
                            ':title' => $title,
                            ':msg'   => $msg,
                        ]);
                        $notifId = (int) $pdo->lastInsertId();
                        log_audit((int) $user['id'], 'NOTIFICATION_CREATED', 'notifications', $notifId, 'success', "Notified Dean user #{$dean['id']} for {$report['reference_no']}.", $pdo);
                    }
                    $notifNotice = ' Concerned Dean has been notified.';
                } else {
                    // Record failed notification assigned to DSA for administrative handling
                    $pdo->prepare(
                        'INSERT INTO notifications (report_id, recipient_user_id, title, message, status, error_message)
                         VALUES (:rid, :uid, :title, :msg, "failed", :err)'
                    )->execute([
                        ':rid'   => $id,
                        ':uid'   => $user['id'],
                        ':title' => $title,
                        ':msg'   => $msg,
                        ':err'   => 'No active Dean assigned to department ' . $report['dept_code'] . '.',
                    ]);
                    $notifId = (int) $pdo->lastInsertId();
                    log_audit((int) $user['id'], 'NOTIFICATION_FAILED', 'notifications', $notifId, 'failed', "No active Dean found for department {$report['dept_code']}.", $pdo);
                    $notifNotice = ' Warning: No active Dean is assigned to ' . $report['dept_code'] . ' (logged in Notifications for retry).';
                }
            }

            $pdo->commit();
            set_flash('success', "Report {$report['reference_no']} has been {$decision}." . $notifNotice);
            redirect('modules/violations/view.php?id=' . $id);
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('[VERIFICATION_ERROR] ' . $e->getMessage());
            $errors[] = 'Failed to process verification. Please try again.';
        }
    }
}

$pageTitle = 'Verify Report — ' . $report['reference_no'];
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-bold text-navy">Report Details — <?= e($report['reference_no']) ?></h2>
                <?= status_badge($report['status']) ?>
            </div>
            <div class="card-body small">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><span class="text-muted d-block">Student</span><strong><?= e($report['student_name']) ?> (<?= e($report['student_id_no']) ?>)</strong></div>
                    <div class="col-md-6"><span class="text-muted d-block">Department / Course</span><strong><?= e($report['dept_code']) ?> — <?= e($report['course']) ?> (Yr <?= (int) $report['year_level'] ?>)</strong></div>
                    <div class="col-md-6"><span class="text-muted d-block">Category</span><strong><?= e($report['category_name']) ?></strong> <?= status_badge($report['severity']) ?></div>
                    <div class="col-md-6"><span class="text-muted d-block">Incident Date &amp; Location</span><strong><?= format_dt($report['incident_datetime']) ?></strong><br><?= e($report['location']) ?></div>
                    <div class="col-md-6"><span class="text-muted d-block">Reporting Personnel</span><strong><?= e($report['reporter_name']) ?> (<?= e($report['reporter_username']) ?>)</strong></div>
                    <div class="col-md-6"><span class="text-muted d-block">Submitted At</span><strong><?= format_dt($report['created_at']) ?></strong></div>
                </div>
                <div class="p-3 bg-light rounded border mb-3">
                    <div class="text-muted mb-1 fw-semibold">Incident Description</div>
                    <div><?= nl2br(e($report['description'])) ?></div>
                </div>
                <?php if (!empty($report['evidence_path'])): ?>
                    <a href="<?= e(url('modules/violations/evidence.php?id=' . (int) $report['id'])) ?>" class="btn btn-sm btn-outline-navy">
                        <i class="bi bi-paperclip me-1"></i> Download Evidence (<?= e($report['evidence_original_name']) ?>)
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-bold text-navy">DSA Verification Decision</h2>
            </div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger small"><ul class="mb-0 ps-3"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <?php if ($report['status'] !== 'pending_verification'): ?>
                    <div class="alert alert-info small mb-0">This report has already been marked as <strong><?= e($report['status']) ?></strong>.</div>
                <?php else: ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="remarks">Verification Remarks</label>
                            <textarea class="form-control" id="remarks" name="remarks" rows="4" required placeholder="State findings, confirmation notes, or reason for rejection..."></textarea>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" name="decision" value="verified" class="btn btn-success flex-fill">
                                <i class="bi bi-check-circle me-1"></i> Verify &amp; Notify Dean
                            </button>
                            <button type="submit" name="decision" value="rejected" class="btn btn-outline-danger flex-fill">
                                <i class="bi bi-x-circle me-1"></i> Reject Report
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
