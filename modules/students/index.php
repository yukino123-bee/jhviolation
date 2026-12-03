<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('admin_dsa', 'dean');
$pdo = get_db();

// Handle activate/deactivate toggle (admin_dsa only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
    if ($user['role'] !== 'admin_dsa') {
        http_response_code(403);
        exit('Forbidden');
    }
    verify_csrf();
    $sid = (int) ($_POST['student_id'] ?? 0);
    $stmtS = $pdo->prepare('SELECT id, student_id_no, status FROM students WHERE id = :id LIMIT 1');
    $stmtS->execute([':id' => $sid]);
    $st = $stmtS->fetch();
    if ($st) {
        $newStatus = $st['status'] === 'active' ? 'inactive' : 'active';
        $pdo->prepare('UPDATE students SET status = :s WHERE id = :id')->execute([':s' => $newStatus, ':id' => $sid]);
        log_audit((int) $user['id'], 'STUDENT_STATUS_CHANGED', 'students', $sid, 'success', "Set {$st['student_id_no']} status to {$newStatus}.");
        set_flash('success', "Student {$st['student_id_no']} marked as {$newStatus}.");
    }
    redirect('modules/students/index.php');
}

$search = trim((string) ($_GET['q'] ?? ''));
$deptFilter = (int) ($_GET['department_id'] ?? 0);
$statusFilter = (string) ($_GET['status'] ?? '');

$where = ['1=1'];
$params = [];

if ($user['role'] === 'dean') {
    $where[] = 's.department_id = :dean_dept';
    $params[':dean_dept'] = (int) ($user['department_id'] ?? 0);
} elseif ($deptFilter > 0) {
    $where[] = 's.department_id = :dept_id';
    $params[':dept_id'] = $deptFilter;
}

if ($search !== '') {
    $where[] = '(s.student_id_no LIKE :q1 OR s.full_name LIKE :q2 OR s.course LIKE :q3)';
    $like = '%' . $search . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}

if (in_array($statusFilter, ['active', 'inactive'], true)) {
    $where[] = 's.status = :st';
    $params[':st'] = $statusFilter;
}

$sql = 'SELECT s.id, s.student_id_no, s.full_name, s.course, s.year_level, s.status, s.portal_access_approved,
               d.code AS dept_code, d.name AS dept_name,
               (SELECT COUNT(*) FROM violation_reports vr WHERE vr.student_id = s.id AND vr.status = "verified" AND vr.is_archived = 0) AS verified_count
        FROM students s
        JOIN departments d ON d.id = s.department_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY s.full_name ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();
$departments = $pdo->query('SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();

$pageTitle = 'Student Management';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="row g-2 align-items-center justify-content-between mb-3">
    <div class="col-12 col-lg">
        <form class="row g-2" method="get" action="<?= e(url('modules/students/index.php')) ?>">
            <div class="col-12 col-sm-5 col-md-4">
                <input type="text" class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Search ID, name, course...">
            </div>
            <?php if ($user['role'] === 'admin_dsa'): ?>
                <div class="col-6 col-sm-3 col-md-3">
                    <select name="department_id" class="form-select form-select-sm">
                        <option value="0">All Departments</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int) $d['id'] ?>" <?= $deptFilter === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?> - <?= e($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-6 col-sm-2 col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-12 col-sm-2 col-md-auto">
                <button type="submit" class="btn btn-sm btn-outline-navy w-100">Filter</button>
            </div>
        </form>
    </div>
    <?php if ($user['role'] === 'admin_dsa'): ?>
        <div class="col-12 col-lg-auto">
            <a href="<?= e(url('modules/students/create.php')) ?>" class="btn btn-sm btn-navy w-100">
                <i class="bi bi-person-plus me-1"></i> Register Student
            </a>
        </div>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm">
    <!-- Desktop Table -->
    <div class="table-responsive d-none d-md-block">
        <table class="table table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Student ID</th>
                    <th>Full Name</th>
                    <th>Course &amp; Year</th>
                    <th>Department</th>
                    <th>Verified Violations</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($students)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No students found matching your filters.</td></tr>
            <?php else: ?>
                <?php foreach ($students as $s): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($s['student_id_no']) ?></td>
                        <td><?= e($s['full_name']) ?></td>
                        <td><?= e($s['course']) ?> — Year <?= (int) $s['year_level'] ?></td>
                        <td><?= e($s['dept_code']) ?></td>
                        <td><span class="badge bg-light text-dark border"><?= (int) $s['verified_count'] ?></span></td>
                        <td><?= status_badge($s['status']) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('modules/students/view.php?id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-outline-navy">Profile</a>
                            <?php if ($user['role'] === 'admin_dsa'): ?>
                                <a href="<?= e(url('modules/students/edit.php?id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <form method="post" class="d-inline" data-confirm="Change account status for <?= e($s['student_id_no']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="student_id" value="<?= (int) $s['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-<?= $s['status'] === 'active' ? 'warning' : 'success' ?>">
                                        <?= $s['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Mobile Stacked Cards -->
    <div class="d-md-none p-3 d-flex flex-column gap-3">
        <?php if (empty($students)): ?>
            <div class="text-center text-muted small py-3">No students found matching your filters.</div>
        <?php else: ?>
            <?php foreach ($students as $s): ?>
                <div class="mobile-record-card p-3 small">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <div>
                            <div class="fw-bold text-navy"><?= e($s['full_name']) ?></div>
                            <div class="text-muted"><?= e($s['student_id_no']) ?> &middot; <?= e($s['dept_code']) ?></div>
                        </div>
                        <?= status_badge($s['status']) ?>
                    </div>
                    <div class="mb-2"><?= e($s['course']) ?> — Year <?= (int) $s['year_level'] ?></div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top gap-2 flex-wrap">
                        <span class="text-muted">Verified Violations: <strong><?= (int) $s['verified_count'] ?></strong></span>
                        <div class="d-flex gap-1">
                            <a href="<?= e(url('modules/students/view.php?id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-outline-navy">Profile</a>
                            <?php if ($user['role'] === 'admin_dsa'): ?>
                                <a href="<?= e(url('modules/students/edit.php?id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                <form method="post" class="d-inline" data-confirm="Change account status for <?= e($s['student_id_no']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="student_id" value="<?= (int) $s['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-<?= $s['status'] === 'active' ? 'warning' : 'success' ?>">
                                        <?= $s['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
