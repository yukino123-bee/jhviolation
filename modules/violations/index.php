<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
$user = require_role('admin_dsa', 'faculty_staff', 'security', 'dean');
$pdo = get_db();

$q          = trim((string) ($_GET['q'] ?? ''));
$deptFilter = (int) ($_GET['department_id'] ?? 0);
$catFilter  = (int) ($_GET['category_id'] ?? 0);
$status     = (string) ($_GET['status'] ?? '');
$dateFrom   = trim((string) ($_GET['date_from'] ?? ''));
$dateTo     = trim((string) ($_GET['date_to'] ?? ''));
$showArch   = ($user['role'] === 'admin_dsa' && ($_GET['archived'] ?? '') === '1') ? 1 : 0;

// Allowlist for dynamic sorting (SQL injection prevention)
$allowedSort = [
    'date_desc' => 'vr.incident_datetime DESC',
    'date_asc'  => 'vr.incident_datetime ASC',
    'ref_desc'  => 'vr.reference_no DESC',
    'ref_asc'   => 'vr.reference_no ASC',
];
$sortKey = (string) ($_GET['sort'] ?? 'date_desc');
$orderBy = $allowedSort[$sortKey] ?? $allowedSort['date_desc'];

$where = ['vr.is_archived = :arch'];
$params = [':arch' => $showArch];

if (in_array($user['role'], ['faculty_staff', 'security'], true)) {
    $where[] = 'vr.reported_by = :rep_id';
    $params[':rep_id'] = $user['id'];
} elseif ($user['role'] === 'dean') {
    $where[] = 's.department_id = :dean_dept AND vr.status = "verified"';
    $params[':dean_dept'] = (int) ($user['department_id'] ?? 0);
}

if ($q !== '') {
    $where[] = '(vr.reference_no LIKE :q1 OR s.student_id_no LIKE :q2 OR s.full_name LIKE :q3 OR vr.location LIKE :q4)';
    $like = '%' . $q . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
}
if ($user['role'] === 'admin_dsa' && $deptFilter > 0) {
    $where[] = 's.department_id = :did';
    $params[':did'] = $deptFilter;
}
if ($catFilter > 0) {
    $where[] = 'vr.category_id = :cid';
    $params[':cid'] = $catFilter;
}
if ($user['role'] !== 'dean' && in_array($status, ['pending_verification', 'verified', 'rejected'], true)) {
    $where[] = 'vr.status = :st';
    $params[':st'] = $status;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'DATE(vr.incident_datetime) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'DATE(vr.incident_datetime) <= :dt';
    $params[':dt'] = $dateTo;
}

$sql = 'SELECT vr.id, vr.reference_no, vr.incident_datetime, vr.location, vr.status, vr.is_archived,
               s.student_id_no, s.full_name AS student_name, d.code AS dept_code,
               vc.name AS category_name, vc.severity, u.full_name AS reporter_name
        FROM violation_reports vr
        JOIN students s ON s.id = vr.student_id
        JOIN departments d ON d.id = s.department_id
        JOIN violation_categories vc ON vc.id = vr.category_id
        JOIN users u ON u.id = vr.reported_by
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY ' . $orderBy;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$departments = $pdo->query('SELECT id, code, name FROM departments ORDER BY name')->fetchAll();
$categories  = $pdo->query('SELECT id, name FROM violation_categories ORDER BY name')->fetchAll();

$pageTitle = in_array($user['role'], ['faculty_staff', 'security'], true) ? 'My Submitted Reports' : 'Violation Records';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end small">
            <div class="col-md-3">
                <label class="form-label mb-1">Search</label>
                <input type="text" class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Ref #, Student ID/Name, Location">
            </div>
            <?php if ($user['role'] === 'admin_dsa'): ?>
                <div class="col-md-2">
                    <label class="form-label mb-1">Department</label>
                    <select class="form-select form-select-sm" name="department_id">
                        <option value="0">All</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int) $d['id'] ?>" <?= $deptFilter === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-md-2">
                <label class="form-label mb-1">Category</label>
                <select class="form-select form-select-sm" name="category_id">
                    <option value="0">All</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= $catFilter === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($user['role'] !== 'dean'): ?>
                <div class="col-md-2">
                    <label class="form-label mb-1">Status</label>
                    <select class="form-select form-select-sm" name="status">
                        <option value="">All</option>
                        <option value="pending_verification" <?= $status === 'pending_verification' ? 'selected' : '' ?>>Pending Verification</option>
                        <option value="verified" <?= $status === 'verified' ? 'selected' : '' ?>>Verified</option>
                        <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-md-2">
                <label class="form-label mb-1">From</label>
                <input type="date" class="form-control form-control-sm" name="date_from" value="<?= e($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label mb-1">To</label>
                <input type="date" class="form-control form-control-sm" name="date_to" value="<?= e($dateTo) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label mb-1">Sort</label>
                <select class="form-select form-select-sm" name="sort">
                    <option value="date_desc" <?= $sortKey === 'date_desc' ? 'selected' : '' ?>>Newest Incident</option>
                    <option value="date_asc" <?= $sortKey === 'date_asc' ? 'selected' : '' ?>>Oldest Incident</option>
                    <option value="ref_desc" <?= $sortKey === 'ref_desc' ? 'selected' : '' ?>>Ref # (Desc)</option>
                    <option value="ref_asc" <?= $sortKey === 'ref_asc' ? 'selected' : '' ?>>Ref # (Asc)</option>
                </select>
            </div>
            <?php if ($user['role'] === 'admin_dsa'): ?>
                <div class="col-md-2">
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" id="archived" name="archived" value="1" <?= $showArch === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="archived">Show Archived</label>
                    </div>
                </div>
            <?php endif; ?>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-navy">Apply</button>
                <a href="<?= e(url('modules/violations/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Student</th>
                    <th>Dept</th>
                    <th>Category</th>
                    <th>Incident Date</th>
                    <th>Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($records)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No violation records found.</td></tr>
            <?php else: ?>
                <?php foreach ($records as $r): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($r['reference_no']) ?></td>
                        <td><?= e($r['student_name']) ?> <span class="text-muted">(<?= e($r['student_id_no']) ?>)</span></td>
                        <td><?= e($r['dept_code']) ?></td>
                        <td><?= e($r['category_name']) ?></td>
                        <td><?= format_dt($r['incident_datetime']) ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('modules/violations/view.php?id=' . (int) $r['id'])) ?>" class="btn btn-sm btn-outline-navy">View</a>
                            <?php if ($user['role'] === 'admin_dsa' && $r['status'] === 'pending_verification' && (int) $r['is_archived'] === 0): ?>
                                <a href="<?= e(url('modules/verification/review.php?id=' . (int) $r['id'])) ?>" class="btn btn-sm btn-navy">Verify</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
