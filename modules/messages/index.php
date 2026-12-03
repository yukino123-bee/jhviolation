<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('admin_dsa', 'faculty_staff', 'security', 'dean');
$pdo = get_db();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'send_message') {
        $receiverId = (int) ($_POST['receiver_id'] ?? 0);
        $reportId   = (int) ($_POST['report_id'] ?? 0);
        $subject    = trim((string) ($_POST['subject'] ?? ''));
        $body       = trim((string) ($_POST['body'] ?? ''));

        if ($receiverId <= 0 || $receiverId === (int) $user['id']) {
            $errors[] = 'Please select a valid recipient.';
        }
        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 150) {
            $errors[] = 'Subject must be between 3 and 150 characters.';
        }
        if (mb_strlen($body) < 5) {
            $errors[] = 'Message body must be at least 5 characters.';
        }

        if (empty($errors)) {
            // Confirm recipient is an active non-student user
            $chkR = $pdo->prepare(
                'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.id = :id AND u.status = "active" AND r.name IN ("admin_dsa", "faculty_staff", "security", "dean") LIMIT 1'
            );
            $chkR->execute([':id' => $receiverId]);
            if (!$chkR->fetch()) {
                $errors[] = 'Selected recipient is not an active authorized personnel account.';
            }
        }

        if (empty($errors)) {
            $pdo->prepare(
                'INSERT INTO messages (report_id, sender_id, receiver_id, subject, body)
                 VALUES (:rid, :sid, :rec, :subj, :body)'
            )->execute([
                ':rid'  => $reportId > 0 ? $reportId : null,
                ':sid'  => $user['id'],
                ':rec'  => $receiverId,
                ':subj' => $subject,
                ':body' => $body,
            ]);
            $mid = (int) $pdo->lastInsertId();
            log_audit((int) $user['id'], 'MESSAGE_SENT', 'messages', $mid, 'success', "Sent internal message to user #{$receiverId}.");
            set_flash('success', 'Message sent securely.');
            redirect('modules/messages/index.php');
        }
    } elseif ($action === 'mark_read') {
        $mid = (int) ($_POST['message_id'] ?? 0);
        $pdo->prepare('UPDATE messages SET read_at = NOW() WHERE id = :id AND receiver_id = :uid AND read_at IS NULL')
            ->execute([':id' => $mid, ':uid' => $user['id']]);
        redirect('modules/messages/index.php');
    }
}

$recipientsStmt = $pdo->prepare(
    'SELECT u.id, u.full_name, r.label AS role_label, d.code AS dept_code
     FROM users u
     JOIN roles r ON r.id = u.role_id
     LEFT JOIN departments d ON d.id = u.department_id
     WHERE u.status = "active" AND r.name IN ("admin_dsa", "faculty_staff", "security", "dean") AND u.id <> :me
     ORDER BY r.id ASC, u.full_name ASC'
);
$recipientsStmt->execute([':me' => $user['id']]);
$recipients = $recipientsStmt->fetchAll();

// Scoped report list for optional reference attachment
if ($user['role'] === 'admin_dsa') {
    $reports = $pdo->query('SELECT id, reference_no FROM violation_reports WHERE is_archived = 0 ORDER BY id DESC LIMIT 50')->fetchAll();
} elseif ($user['role'] === 'dean') {
    $stRep = $pdo->prepare(
        'SELECT vr.id, vr.reference_no FROM violation_reports vr
         JOIN students s ON s.id = vr.student_id
         WHERE vr.is_archived = 0 AND vr.status = "verified" AND s.department_id = :did
         ORDER BY vr.id DESC LIMIT 50'
    );
    $stRep->execute([':did' => (int) ($user['department_id'] ?? 0)]);
    $reports = $stRep->fetchAll();
} else {
    $stRep = $pdo->prepare('SELECT id, reference_no FROM violation_reports WHERE is_archived = 0 AND reported_by = :uid ORDER BY id DESC LIMIT 50');
    $stRep->execute([':uid' => $user['id']]);
    $reports = $stRep->fetchAll();
}

$inboxStmt = $pdo->prepare(
    'SELECT m.*, u.full_name AS sender_name, r.label AS sender_role, vr.reference_no
     FROM messages m
     JOIN users u ON u.id = m.sender_id
     JOIN roles r ON r.id = u.role_id
     LEFT JOIN violation_reports vr ON vr.id = m.report_id
     WHERE m.receiver_id = :uid
     ORDER BY m.read_at IS NOT NULL, m.created_at DESC
     LIMIT 50'
);
$inboxStmt->execute([':uid' => $user['id']]);
$inbox = $inboxStmt->fetchAll();

$sentStmt = $pdo->prepare(
    'SELECT m.*, u.full_name AS receiver_name, vr.reference_no
     FROM messages m
     JOIN users u ON u.id = m.receiver_id
     LEFT JOIN violation_reports vr ON vr.id = m.report_id
     WHERE m.sender_id = :uid
     ORDER BY m.created_at DESC
     LIMIT 30'
);
$sentStmt->execute([':uid' => $user['id']]);
$sent = $sentStmt->fetchAll();

$pageTitle = 'Internal Messages';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-bold text-navy">Compose Internal Message</h2>
            </div>
            <div class="card-body small">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>
                <form method="post" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="send_message">
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Recipient</label>
                        <select class="form-select form-select-sm" name="receiver_id" required>
                            <option value="">-- Select Personnel --</option>
                            <?php foreach ($recipients as $rc): ?>
                                <option value="<?= (int) $rc['id'] ?>">
                                    <?= e($rc['full_name']) ?> (<?= e($rc['role_label']) ?><?= $rc['dept_code'] ? ' - ' . e($rc['dept_code']) : '' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Related Report (Optional)</label>
                        <select class="form-select form-select-sm" name="report_id">
                            <option value="0">-- None --</option>
                            <?php foreach ($reports as $rp): ?>
                                <option value="<?= (int) $rp['id'] ?>"><?= e($rp['reference_no']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Subject</label>
                        <input type="text" class="form-control form-control-sm" name="subject" required maxlength="150">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Message</label>
                        <textarea class="form-control form-control-sm" name="body" rows="4" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-navy btn-sm w-100"><i class="bi bi-send me-1"></i> Send Message</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-bold text-navy">Inbox (<?= count($inbox) ?>)</h2>
            </div>
            <div class="list-group list-group-flush small">
                <?php if (empty($inbox)): ?>
                    <div class="p-4 text-center text-muted">Your inbox is empty.</div>
                <?php else: ?>
                    <?php foreach ($inbox as $m): ?>
                        <div class="list-group-item <?= $m['read_at'] === null ? 'bg-light' : '' ?>">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-bold text-navy">
                                        <?= e($m['subject']) ?>
                                        <?php if ($m['read_at'] === null): ?><span class="badge bg-navy ms-1">New</span><?php endif; ?>
                                        <?php if (!empty($m['reference_no'])): ?>
                                            <a href="<?= e(url('modules/violations/view.php?id=' . (int) $m['report_id'])) ?>" class="badge bg-light text-dark border text-decoration-none ms-1"><?= e($m['reference_no']) ?></a>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-muted mb-1">From: <?= e($m['sender_name']) ?> (<?= e($m['sender_role']) ?>) &middot; <?= format_dt($m['created_at']) ?></div>
                                    <div><?= nl2br(e($m['body'])) ?></div>
                                </div>
                                <?php if ($m['read_at'] === null): ?>
                                    <form method="post" class="m-0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Mark Read</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-bold text-navy">Sent Messages</h2>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 small">
                    <thead><tr><th>To</th><th>Subject</th><th>Ref</th><th>Sent</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (empty($sent)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No sent messages yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sent as $s): ?>
                            <tr>
                                <td><?= e($s['receiver_name']) ?></td>
                                <td><?= e($s['subject']) ?></td>
                                <td><?= e($s['reference_no'] ?? '—') ?></td>
                                <td><?= format_dt($s['created_at']) ?></td>
                                <td><?= $s['read_at'] ? '<span class="badge bg-secondary">Read</span>' : '<span class="badge bg-light text-dark border">Delivered</span>' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
