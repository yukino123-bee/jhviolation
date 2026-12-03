<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('admin_dsa');
$pdo = get_db();

$departments = $pdo->query('SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();
$errors = [];
$form = [
    'student_id_no' => '',
    'full_name' => '',
    'course' => '',
    'year_level' => '1',
    'department_id' => (string) ($departments[0]['id'] ?? ''),
    'contact_info' => '',
    'portal_access_approved' => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (array_keys($form) as $k) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $form['portal_access_approved'] = isset($_POST['portal_access_approved']) ? '1' : '0';

    if ($form['student_id_no'] === '' || !preg_match('/^[A-Za-z0-9\-]{4,40}$/', $form['student_id_no'])) {
        $errors[] = 'Valid Student ID is required (4-40 letters, numbers, or hyphens).';
    }
    if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 3) {
        $errors[] = 'Full name is required (at least 3 characters).';
    }
    if ($form['course'] === '') {
        $errors[] = 'Course / program is required.';
    }
    $year = (int) $form['year_level'];
    if ($year < 1 || $year > 6) {
        $errors[] = 'Year level must be between 1 and 6.';
    }
    $deptId = (int) $form['department_id'];
    if ($deptId <= 0) {
        $errors[] = 'Please select a valid department.';
    }

    if (empty($errors)) {
        $dup = $pdo->prepare('SELECT id FROM students WHERE student_id_no = :sid LIMIT 1');
        $dup->execute([':sid' => $form['student_id_no']]);
        if ($dup->fetch()) {
            $errors[] = 'A student with that Student ID is already registered.';
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'INSERT INTO students (student_id_no, full_name, course, year_level, department_id, contact_info_encrypted, status, portal_access_approved)
             VALUES (:sid, :name, :course, :yr, :dept, :contact, "active", :portal)'
        );
        $stmt->execute([
            ':sid'     => $form['student_id_no'],
            ':name'    => $form['full_name'],
            ':course'  => $form['course'],
            ':yr'      => $year,
            ':dept'    => $deptId,
            ':contact' => encrypt_sensitive($form['contact_info']),
            ':portal'  => (int) $form['portal_access_approved'],
        ]);
        $newId = (int) $pdo->lastInsertId();
        log_audit((int) $user['id'], 'STUDENT_CREATED', 'students', $newId, 'success', "Registered student {$form['student_id_no']}.");
        set_flash('success', "Student {$form['student_id_no']} registered successfully.");
        redirect('modules/students/index.php');
    }
}

$pageTitle = 'Register Student';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-bold text-navy">Register New Student</h2>
                <a href="<?= e(url('modules/students/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger small"><ul class="mb-0 ps-3"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>
                <form method="post" autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold" for="student_id_no">Student ID</label>
                            <input type="text" class="form-control" id="student_id_no" name="student_id_no" value="<?= e($form['student_id_no']) ?>" required placeholder="e.g. SCS-2026-0004">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold" for="full_name">Full Name</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="course">Course / Program</label>
                            <input type="text" class="form-control" id="course" name="course" value="<?= e($form['course']) ?>" required placeholder="e.g. BS Information Technology">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="year_level">Year Level</label>
                            <select class="form-select" id="year_level" name="year_level">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <option value="<?= $i ?>" <?= (int) $form['year_level'] === $i ? 'selected' : '' ?>>Year <?= $i ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold" for="department_id">Department</label>
                            <select class="form-select" id="department_id" name="department_id" required>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= (int) $d['id'] ?>" <?= (int) $form['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold" for="contact_info">Contact Information (Optional, Encrypted at Rest)</label>
                            <input type="text" class="form-control" id="contact_info" name="contact_info" value="<?= e($form['contact_info']) ?>" placeholder="Phone or institutional email">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="portal_access_approved" name="portal_access_approved" value="1" <?= $form['portal_access_approved'] === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="portal_access_approved">
                                    Approve student portal visibility for own verified violation status (restricted by default)
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4">
                        <button type="submit" class="btn btn-navy">Save Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
