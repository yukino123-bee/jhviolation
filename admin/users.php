<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

$user = require_role('admin_dsa');
$pdo = get_db();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_user') {
        $fullName   = trim((string) ($_POST['full_name'] ?? ''));
        $employeeId = trim((string) ($_POST['employee_id'] ?? ''));
        $username   = trim((string) ($_POST['username'] ?? ''));
        $email      = trim((string) ($_POST['email'] ?? ''));
        $roleId     = (int) ($_POST['role_id'] ?? 0);
        $deptId     = (int) ($_POST['department_id'] ?? 0);
        $password   = (string) ($_POST['password'] ?? '');
        $status     = (string) ($_POST['status'] ?? 'pending');

        if (mb_strlen($fullName) < 3) {
            $errors[] = 'Full name is required.';
        }
        if ($employeeId !== '' && !preg_match('/^[A-Za-z0-9\-_]{3,50}$/', $employeeId)) {
            $errors[] = 'Employee / Student ID must be 3-50 letters, numbers, hyphens, or underscores.';
        }
        if (!preg_match('/^[A-Za-z0-9._-]{4,60}$/', $username)) {
            $errors[] = 'Username must be 4-60 alphanumeric characters (dots/underscores/hyphens allowed).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Valid email address is required.';
        }
        if ($roleId <= 0) {
            $errors[] = 'Please choose a role.';
        }
        // Require department for Dean role (id 3)
        if ($roleId === 3 && $deptId <= 0) {
            $errors[] = 'A department must be selected for a Dean account.';
        }
        if (!in_array($status, ['pending', 'active', 'inactive'], true)) {
            $status = 'pending';
        }
        $errors = array_merge($errors, validate_password_strength($password));

        if (empty($errors)) {
            $dup = $pdo->prepare('SELECT id FROM users WHERE username = :u OR email = :e OR (:eid <> "" AND employee_id = :eid2) LIMIT 1');
            $dup->execute([':u' => $username, ':e' => $email, ':eid' => $employeeId, ':eid2' => $employeeId]);
            if ($dup->fetch()) {
                $errors[] = 'Username, email, or Employee/Student ID is already in use.';
            }
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'INSERT INTO users (role_id, department_id, username, employee_id, email, full_name, password_hash, status, approved_by, approved_at)
                 VALUES (:rid, :did, :u, :eid, :e, :fn, :ph, :st, :aby, IF(:st2 = "active", NOW(), NULL))'
            );
            $stmt->execute([
                ':rid' => $roleId,
                ':did' => $deptId > 0 ? $deptId : null,
                ':u'   => $username,
                ':eid' => $employeeId !== '' ? $employeeId : null,
                ':e'   => $email,
                ':fn'  => $fullName,
                ':ph'  => password_hash($password, PASSWORD_DEFAULT),
                ':st'  => $status,
                ':aby' => $status === 'active' ? $user['id'] : null,
                ':st2' => $status,
            ]);
            $newId = (int) $pdo->lastInsertId();
            log_audit((int) $user['id'], 'USER_CREATED', 'users', $newId, 'success', "Created user {$username} with role #{$roleId} and status {$status}.");
            set_flash('success', "Account {$username} created successfully.");
            redirect('admin/users.php');
        }
    } elseif ($action === 'reset_password') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $newPass  = (string) ($_POST['new_password'] ?? '');
        $pwErrors = validate_password_strength($newPass);
        if ($targetId <= 0) {
            set_flash('danger', 'Invalid user account.');
        } elseif (!empty($pwErrors)) {
            set_flash('danger', implode(' ', $pwErrors));
        } else {
            $pdo->prepare('UPDATE users SET password_hash = :ph WHERE id = :id')
                ->execute([':ph' => password_hash($newPass, PASSWORD_DEFAULT), ':id' => $targetId]);
            log_audit((int) $user['id'], 'PASSWORD_RESET_BY_ADMIN', 'users', $targetId, 'success', "Reset password for account #{$targetId}.");
            set_flash('success', 'User password has been reset securely.');
        }
        redirect('admin/users.php');
    } elseif ($action === 'update_status') {
        $targetId  = (int) ($_POST['user_id'] ?? 0);
        $newStatus = (string) ($_POST['status'] ?? '');
        if ($targetId === (int) $user['id']) {
            set_flash('warning', 'You cannot deactivate your own active session account.');
            redirect('admin/users.php');
        }
        if (in_array($newStatus, ['active', 'inactive', 'pending'], true)) {
            $pdo->prepare('UPDATE users SET status = :st, approved_by = IF(:st2 = "active", :aby, approved_by), approved_at = IF(:st3 = "active", NOW(), approved_at) WHERE id = :id')
                ->execute([':st' => $newStatus, ':st2' => $newStatus, ':aby' => $user['id'], ':st3' => $newStatus, ':id' => $targetId]);

            // Auto-link student portal record if DSA approves a student account matching an unlinked student_id_no
            if ($newStatus === 'active') {
                $stuCheck = $pdo->prepare(
                    'SELECT u.id, u.employee_id, r.name AS role_name
                     FROM users u JOIN roles r ON r.id = u.role_id
                     WHERE u.id = :id LIMIT 1'
                );
                $stuCheck->execute([':id' => $targetId]);
                $approvedUser = $stuCheck->fetch();
                if ($approvedUser && $approvedUser['role_name'] === 'student' && !empty($approvedUser['employee_id'])) {
                    $pdo->prepare(
                        'UPDATE students SET user_id = :uid, portal_access_approved = 1
                         WHERE student_id_no = :sid AND (user_id IS NULL OR user_id = :uid2)'
                    )->execute([
                        ':uid'  => $targetId,
                        ':sid'  => $approvedUser['employee_id'],
                        ':uid2' => $targetId,
                    ]);
                }
            }

            log_audit((int) $user['id'], 'USER_STATUS_CHANGED', 'users', $targetId, 'success', "Changed account #{$targetId} status to {$newStatus}.");
            set_flash('success', 'User account status updated.');
        }
        redirect('admin/users.php');
    }
}

$users = $pdo->query(
    'SELECT u.id, u.username, u.employee_id, u.valid_id_path, u.email, u.full_name, u.status, u.last_login_at, r.label AS role_label, d.code AS dept_code
     FROM users u
     JOIN roles r ON r.id = u.role_id
     LEFT JOIN departments d ON d.id = u.department_id
     ORDER BY FIELD(u.status, "pending", "active", "inactive"), u.id ASC'
)->fetchAll();

$roles = $pdo->query('SELECT id, label FROM roles ORDER BY id')->fetchAll();
$departments = $pdo->query('SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();

$pendingAccountCount = 0;
foreach ($users as $uRow) {
    if ($uRow['status'] === 'pending') {
        $pendingAccountCount++;
    }
}

$pageTitle = 'Users & Roles Management';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-bold text-navy">Admin Account Provisioning</h2>
            </div>
            <div class="card-body small">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>
                <form method="post" autocomplete="off">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_user">
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Full Name</label>
                        <input type="text" class="form-control form-control-sm" name="full_name" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Employee / Student ID (Optional)</label>
                        <input type="text" class="form-control form-control-sm" name="employee_id" placeholder="e.g. EMP-002 or 2023-42499">
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Username</label>
                        <input type="text" class="form-control form-control-sm" name="username" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Email</label>
                        <input type="email" class="form-control form-control-sm" name="email" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Role</label>
                        <select class="form-select form-select-sm" name="role_id" required>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= (int) $r['id'] ?>"><?= e($r['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Department (Required for Dean)</label>
                        <select class="form-select form-select-sm" name="department_id">
                            <option value="0">-- None / Institution-wide --</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int) $d['id'] ?>"><?= e($d['code']) ?> - <?= e($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Initial Status</label>
                        <select class="form-select form-select-sm" name="status">
                            <option value="active">Active (Verified)</option>
                            <option value="pending">Pending Approval</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Strong Password</label>
                        <input type="password" class="form-control form-control-sm" name="password" required>
                        <div class="form-text">Min 10 chars: upper, lower, number, symbol.</div>
                    </div>
                    <button type="submit" class="btn btn-navy btn-sm w-100">Create User</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-bold text-navy">Registered Accounts</h2>
                <?php if ($pendingAccountCount > 0): ?>
                    <span class="badge bg-warning text-dark"><?= $pendingAccountCount ?> Pending DSA Approval</span>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 small">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Role</th>
                            <th>Dept</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($u['full_name']) ?></div>
                                <div class="text-muted">
                                    <?= e($u['username']) ?> &middot; <?= e($u['email']) ?>
                                    <?php if (!empty($u['employee_id'])): ?> &middot; ID: <code><?= e($u['employee_id']) ?></code><?php endif; ?>
                                </div>
                                <?php if (!empty($u['valid_id_path'])): ?>
                                    <a href="<?= e(url('admin/view_valid_id.php?user_id=' . (int) $u['id'])) ?>" target="_blank" class="btn btn-sm btn-link p-0 small text-navy">
                                        <i class="bi bi-person-vcard me-1"></i>Review Valid ID
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td><?= e($u['role_label']) ?></td>
                            <td><?= e($u['dept_code'] ?? '—') ?></td>
                            <td><?= status_badge($u['status']) ?></td>
                            <td><?= format_dt($u['last_login_at']) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                                    <button type="button" class="btn btn-sm btn-outline-navy" data-bs-toggle="modal" data-bs-target="#resetPwModal" data-uid="<?= (int) $u['id'] ?>" data-uname="<?= e($u['username']) ?>">Reset PW</button>
                                    <form method="post" class="d-inline" data-confirm="Update status for <?= e($u['username']) ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <?php if ($u['status'] === 'pending'): ?>
                                            <button type="submit" name="status" value="active" class="btn btn-sm btn-success">Approve</button>
                                            <button type="submit" name="status" value="inactive" class="btn btn-sm btn-outline-danger">Reject</button>
                                        <?php elseif ($u['status'] !== 'active'): ?>
                                            <button type="submit" name="status" value="active" class="btn btn-sm btn-outline-success">Activate</button>
                                        <?php else: ?>
                                            <button type="submit" name="status" value="inactive" class="btn btn-sm btn-outline-warning">Deactivate</button>
                                        <?php endif; ?>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted">Current</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Admin Reset Password Modal -->
<div class="modal fade" id="resetPwModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header card-header py-3">
                <h2 class="modal-title h6 fw-bold text-navy mb-0">Reset Password — <span id="resetPwUserLabel"></span></h2>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" id="resetPwUserId" value="">
                <div class="modal-body small">
                    <label class="form-label fw-semibold">New Strong Password</label>
                    <input type="password" class="form-control form-control-sm" name="new_password" required>
                    <div class="form-text">Min 10 characters: uppercase, lowercase, number, and symbol.</div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-navy">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
document.getElementById('resetPwModal')?.addEventListener('show.bs.modal', function (e) {
    const btn = e.relatedTarget;
    if (!btn) return;
    document.getElementById('resetPwUserId').value = btn.getAttribute('data-uid') || '';
    document.getElementById('resetPwUserLabel').textContent = btn.getAttribute('data-uname') || '';
});
</script>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
