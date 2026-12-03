<?php
declare(strict_types=1);

/**
 * Public Account Registration with Valid ID Upload.
 * All self-registered accounts are created as 'pending' and require DSA approval before login.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

$existing = current_user();
if ($existing !== null) {
    redirect(role_dashboard_path($existing['role']));
}

$pdo = get_db();

// Only non-admin roles are allowed for public self-registration
$allowedRoles = $pdo->query(
    "SELECT id, name, label FROM roles WHERE name IN ('faculty_staff', 'security', 'dean', 'student') ORDER BY FIELD(name, 'faculty_staff', 'security', 'dean', 'student')"
)->fetchAll();
$allowedRoleMap = [];
foreach ($allowedRoles as $r) {
    $allowedRoleMap[(int) $r['id']] = $r['name'];
}

$departments = $pdo->query('SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();

$errors = [];
$form = [
    'full_name'     => '',
    'employee_id'   => '',
    'username'      => '',
    'email'         => '',
    'role_id'       => (string) ($allowedRoles[0]['id'] ?? ''),
    'department_id' => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach (array_keys($form) as $k) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $roleId          = (int) $form['role_id'];
    $deptId          = (int) $form['department_id'];
    $roleName        = $allowedRoleMap[$roleId] ?? '';

    if (mb_strlen($form['full_name']) < 3) {
        $errors[] = 'Full name is required (at least 3 characters).';
    }
    if ($form['employee_id'] === '' || !preg_match('/^[A-Za-z0-9\-_]{3,50}$/', $form['employee_id'])) {
        $errors[] = 'Valid Employee / Student ID is required (3-50 letters, numbers, hyphens, or underscores).';
    }
    if (!preg_match('/^[A-Za-z0-9._-]{4,60}$/', $form['username'])) {
        $errors[] = 'Username must be 4-60 alphanumeric characters (dots, underscores, or hyphens allowed).';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }
    if ($roleName === '') {
        $errors[] = 'Please select a valid account role.';
    }
    if ($roleName === 'dean' && $deptId <= 0) {
        $errors[] = 'Please select your department for a Dean account.';
    }
    if ($deptId > 0) {
        $chkDept = $pdo->prepare('SELECT id FROM departments WHERE id = :id AND is_active = 1 LIMIT 1');
        $chkDept->execute([':id' => $deptId]);
        if (!$chkDept->fetch()) {
            $errors[] = 'Selected department is invalid.';
        }
    }

    $errors = array_merge($errors, validate_password_strength($password));
    if ($password !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    // Validate Valid ID upload (required)
    $validIdFile = $_FILES['valid_id'] ?? null;
    $allowedMimes = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'application/pdf' => 'pdf',
    ];
    $detectedExt = '';
    $originalName = '';
    if (!$validIdFile || ($validIdFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errors[] = 'Please upload a clear photo or PDF of your valid JHCSC ID for DSA verification.';
    } else {
        $maxBytes = 5 * 1024 * 1024; // 5 MB
        if ((int) $validIdFile['size'] <= 0 || (int) $validIdFile['size'] > $maxBytes) {
            $errors[] = 'Valid ID file must be between 1 byte and 5 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($validIdFile['tmp_name']);
            if (!isset($allowedMimes[$mime])) {
                $errors[] = 'Valid ID must be a JPG, PNG, or PDF file.';
            } else {
                $detectedExt  = $allowedMimes[$mime];
                $originalName = substr(basename((string) $validIdFile['name']), 0, 255);
            }
        }
    }

    // Check duplicates
    if (empty($errors)) {
        $dup = $pdo->prepare(
            'SELECT id FROM users WHERE username = :u OR email = :e OR employee_id = :eid LIMIT 1'
        );
        $dup->execute([
            ':u'   => $form['username'],
            ':e'   => $form['email'],
            ':eid' => $form['employee_id'],
        ]);
        if ($dup->fetch()) {
            $errors[] = 'Username, email, or Employee/Student ID is already registered.';
        }
    }

    if (empty($errors)) {
        $validIdsDir = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'valid_ids';
        if (!is_dir($validIdsDir)) {
            @mkdir($validIdsDir, 0750, true);
        }
        $storedFileName = 'id_' . bin2hex(random_bytes(16)) . '.' . $detectedExt;
        $destPath = $validIdsDir . DIRECTORY_SEPARATOR . $storedFileName;

        if (!move_uploaded_file($validIdFile['tmp_name'], $destPath)) {
            $errors[] = 'Unable to save your Valid ID file. Please try again.';
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO users
                    (role_id, department_id, username, employee_id, valid_id_path, valid_id_original_name, email, full_name, password_hash, status, approved_by, approved_at)
                 VALUES
                    (:rid, :did, :u, :eid, :vpath, :vorig, :e, :fn, :ph, "pending", NULL, NULL)'
            );
            $stmt->execute([
                ':rid'   => $roleId,
                ':did'   => $deptId > 0 ? $deptId : null,
                ':u'     => $form['username'],
                ':eid'   => $form['employee_id'],
                ':vpath' => $storedFileName,
                ':vorig' => $originalName,
                ':e'     => $form['email'],
                ':fn'    => $form['full_name'],
                ':ph'    => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $newId = (int) $pdo->lastInsertId();
            log_audit(
                $newId,
                'USER_SELF_REGISTERED',
                'users',
                $newId,
                'success',
                "Self-registered {$form['username']} ({$roleName}) awaiting DSA approval."
            );
            set_flash('success', 'Registration submitted! Your account is now pending review and approval by the JHCSC DSA Office.');
            redirect('auth/login.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Account - <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="portal-login-body">
    <header class="jhcsc-banner py-2 px-3">
        <div class="container d-flex align-items-center justify-content-between gap-3" style="max-width: 1220px;">
            <div class="d-flex align-items-center gap-3">
                <img src="<?= e(url('assets/images/jhcsc-logo.png')) ?>" alt="JHCSC Official Seal" class="portal-header-seal">
                <div>
                    <div class="font-serif fs-5 fw-bold lh-sm" style="letter-spacing: 0.08em;">J.H. CERILLES STATE COLLEGE</div>
                    <div class="small" style="color: #cfe4d3;">Violation Alert &amp; Campus Safety Portal &middot; Zamboanga del Sur</div>
                </div>
            </div>
            <a href="<?= e(url('auth/login.php')) ?>" class="btn btn-sm btn-outline-light">
                <i class="bi bi-arrow-left me-1"></i>Back to Sign In
            </a>
        </div>
    </header>

    <main class="flex-grow-1 d-flex align-items-center justify-content-center py-4 py-md-5 px-3">
        <div class="card portal-panel w-100" style="max-width: 720px;">
            <div class="card-header portal-panel-header d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 px-4">
                <span class="fs-6 fw-bold"><i class="bi bi-person-plus-fill text-success me-2"></i>Request a JHCSC Portal Account</span>
                <span class="badge bg-warning text-dark px-2 py-1" style="font-size: 0.8rem;">DSA Approval Required</span>
            </div>
            <div class="card-body p-4 p-md-5">
                <p class="text-secondary mb-4" style="font-size: 0.95rem; line-height: 1.55;">
                    Complete the form below and attach a valid JHCSC ID. Your account will be activated once verified and approved by the Office of Student Discipline Affairs (DSA).
                </p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger py-2 px-3 mb-4" style="font-size: 0.92rem;">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('auth/register.php')) ?>" enctype="multipart/form-data" autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="row g-3 g-md-4">
                        <div class="col-md-7">
                            <label for="full_name" class="form-label fw-semibold text-navy mb-1">Full Name</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" placeholder="e.g. Juan Dela Cruz" required>
                        </div>
                        <div class="col-md-5">
                            <label for="employee_id" class="form-label fw-semibold text-navy mb-1">Employee / Student ID</label>
                            <input type="text" class="form-control" id="employee_id" name="employee_id" value="<?= e($form['employee_id']) ?>" placeholder="e.g. SCS-2026-0004" required>
                        </div>
                        <div class="col-md-6">
                            <label for="username" class="form-label fw-semibold text-navy mb-1">Username</label>
                            <input type="text" class="form-control" id="username" name="username" value="<?= e($form['username']) ?>" placeholder="4-60 chars (letters, numbers, ._-)" required>
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label fw-semibold text-navy mb-1">Email Address</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= e($form['email']) ?>" placeholder="name@jhcsc.edu.ph" required>
                        </div>
                        <div class="col-md-6">
                            <label for="role_id" class="form-label fw-semibold text-navy mb-1">Account Role</label>
                            <select class="form-select" id="role_id" name="role_id" required>
                                <?php foreach ($allowedRoles as $r): ?>
                                    <option value="<?= (int) $r['id'] ?>" data-role-name="<?= e($r['name']) ?>" <?= (string) $r['id'] === $form['role_id'] ? 'selected' : '' ?>>
                                        <?= e($r['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="department_id" class="form-label fw-semibold text-navy mb-1">
                                Department <span id="deptReqNote" class="text-secondary fw-normal">(Optional)</span>
                            </label>
                            <select class="form-select" id="department_id" name="department_id">
                                <option value="0">-- Select Department --</option>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= (int) $d['id'] ?>" <?= (string) $d['id'] === $form['department_id'] ? 'selected' : '' ?>>
                                        <?= e($d['code']) ?> - <?= e($d['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="valid_id" class="form-label fw-semibold text-navy mb-1">Valid JHCSC ID (JPG, PNG, or PDF, max 5 MB)</label>
                            <input type="file" class="form-control" id="valid_id" name="valid_id" accept=".jpg,.jpeg,.png,.pdf" required>
                            <div class="form-text text-secondary mt-1" style="font-size: 0.875rem;">
                                Only the DSA Office can review your uploaded ID to verify your identity.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="password" class="form-label fw-semibold text-navy mb-1">Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="password" name="password" required>
                                <button type="button" class="btn btn-outline-secondary toggle-pw" data-target="password" aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div class="form-text text-secondary mt-1" style="font-size: 0.875rem;">
                                At least 10 characters with uppercase, lowercase, number, and symbol.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label fw-semibold text-navy mb-1">Confirm Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                <button type="button" class="btn btn-outline-secondary toggle-pw" data-target="confirm_password" aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mt-4 pt-3 border-top">
                        <a href="<?= e(url('auth/login.php')) ?>" class="text-decoration-none fw-semibold text-navy" style="font-size: 0.95rem;">
                            Already have an account? <span class="text-decoration-underline">Sign in</span>
                        </a>
                        <button type="submit" class="btn btn-navy px-4 py-2 fw-semibold">
                            <i class="bi bi-send-check me-2"></i>Submit for DSA Approval
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <footer class="portal-footer text-center py-3 small">
        Copyright &copy; <?= date('Y') ?> <strong>J.H. Cerilles State College</strong> | All Rights Reserved
    </footer>

    <script>
    (function () {
        const roleSelect = document.getElementById('role_id');
        const deptSelect = document.getElementById('department_id');
        const deptNote = document.getElementById('deptReqNote');
        function syncDeptReq() {
            const opt = roleSelect.options[roleSelect.selectedIndex];
            const isDean = opt && opt.getAttribute('data-role-name') === 'dean';
            deptSelect.required = isDean;
            deptNote.textContent = isDean ? '(Required for Dean)' : '(Optional)';
        }
        roleSelect.addEventListener('change', syncDeptReq);
        syncDeptReq();

        document.querySelectorAll('.toggle-pw').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const input = document.getElementById(btn.getAttribute('data-target'));
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.classList.toggle('bi-eye', !show);
                    icon.classList.toggle('bi-eye-slash', show);
                }
            });
        });
    })();
    </script>
</body>
</html>
