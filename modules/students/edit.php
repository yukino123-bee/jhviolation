<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('admin_dsa');
$pdo = get_db();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM students WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$student = $stmt->fetch();

if (!$student) {
    set_flash('danger', 'Student record not found.');
    redirect('modules/students/index.php');
}

$departments = $pdo->query('SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();
$errors = [];

$form = [
    'student_id_no' => $student['student_id_no'],
    'full_name' => $student['full_name'],
    'course' => $student['course'],
    'year_level' => (string) $student['year_level'],
    'department_id' => (string) $student['department_id'],
    'contact_info' => decrypt_sensitive($student['contact_info_encrypted']),
    'status' => $student['status'],
    'portal_access_approved' => (string) $student['portal_access_approved'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (['student_id_no', 'full_name', 'course', 'year_level', 'department_id', 'contact_info', 'status'] as $k) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $form['portal_access_approved'] = isset($_POST['portal_access_approved']) ? '1' : '0';

    if ($form['student_id_no'] === '' || !preg_match('/^[A-Za-z0-9\-]{4,40}$/', $form['student_id_no'])) {
        $errors[] = 'Valid Student ID is required.';
    }
    if ($form['full_name'] === '' || mb_strlen($form['full_name']) < 3) {
        $errors[] = 'Full name is required.';
    }
    if ($form['course'] === '') {
        $errors[] = 'Course is required.';
    }
    $year = (int) $form['year_level'];
    if ($year < 1 || $year > 6) {
        $errors[] = 'Invalid year level.';
    }
    if (!in_array($form['status'], ['active', 'inactive'], true)) {
        $errors[] = 'Invalid status.';
    }

    if (empty($errors)) {
        $dup = $pdo->prepare('SELECT id FROM students WHERE student_id_no = :sid AND id <> :id LIMIT 1');
        $dup->execute([':sid' => $form['student_id_no'], ':id' => $id]);
        if ($dup->fetch()) {
            $errors[] = 'Another student already uses that Student ID.';
        }
    }

    if (empty($errors)) {
        $pdo->prepare(
            'UPDATE students
             SET student_id_no = :sid, full_name = :name, course = :course, year_level = :yr,
                 department_id = :dept, contact_info_encrypted = :contact, status = :status, portal_access_approved = :portal
             WHERE id = :id'
        )->execute([
            ':sid'     => $form['student_id_no'],
            ':name'    => $form['full_name'],
            ':course'  => $form['course'],
            ':yr'      => $year,
            ':dept'    => (int) $form['department_id'],
            ':contact' => encrypt_sensitive($form['contact_info']),
            ':status'  => $form['status'],
            ':portal'  => (int) $form['portal_access_approved'],
            ':id'      => $id,
        ]);
        log_audit((int) $user['id'], 'STUDENT_UPDATED', 'students', $id, 'success', "Updated student record {$form['student_id_no']}.");
        set_flash('success', 'Student record updated.');
        redirect('modules/students/view.php?id=' . $id);
    }
}

$pageTitle = 'Edit Student';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-bold text-navy">Edit Student — <?= e($student['student_id_no']) ?></h2>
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
                            <label class="form-label small fw-semibold">Student ID</label>
                            <input type="text" class="form-control" name="student_id_no" value="<?= e($form['student_id_no']) ?>" required>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Full Name</label>
                            <input type="text" class="form-control" name="full_name" value="<?= e($form['full_name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Course / Program</label>
                            <input type="text" class="form-control" name="course" value="<?= e($form['course']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Year Level</label>
                            <select class="form-select" name="year_level">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <option value="<?= $i ?>" <?= (int) $form['year_level'] === $i ? 'selected' : '' ?>>Year <?= $i ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Department</label>
                            <select class="form-select" name="department_id">
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= (int) $d['id'] ?>" <?= (int) $form['department_id'] === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Contact Info (Encrypted)</label>
                            <input type="text" class="form-control" name="contact_info" value="<?= e($form['contact_info']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Status</label>
                            <select class="form-select" name="status">
                                <option value="active" <?= $form['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="portal_access_approved" name="portal_access_approved" value="1" <?= $form['portal_access_approved'] === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="portal_access_approved">
                                    Approve student portal visibility for own verified violation status
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4">
                        <button type="submit" class="btn btn-navy">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
