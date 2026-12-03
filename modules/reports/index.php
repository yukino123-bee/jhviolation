<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
$user = require_role('admin_dsa', 'dean');
$pdo = get_db();

$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo   = trim((string) ($_GET['date_to'] ?? ''));

$where = ['vr.is_archived = 0'];
$params = [];

if ($user['role'] === 'dean') {
    $where[] = 's.department_id = :dean_dept AND vr.status = "verified"';
    $params[':dean_dept'] = (int) ($user['department_id'] ?? 0);
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'DATE(vr.incident_datetime) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'DATE(vr.incident_datetime) <= :dt';
    $params[':dt'] = $dateTo;
}

$whereSql = implode(' AND ', $where);

$stmtSum = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            SUM(vr.status = 'verified') AS verified,
            SUM(vr.status = 'pending_verification') AS pending,
            SUM(vr.status = 'rejected') AS rejected
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     WHERE {$whereSql}"
);
$stmtSum->execute($params);
$summary = $stmtSum->fetch() ?: ['total' => 0, 'verified' => 0, 'pending' => 0, 'rejected' => 0];

$stmtCat = $pdo->prepare(
    "SELECT vc.name, COUNT(vr.id) AS total
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     JOIN violation_categories vc ON vc.id = vr.category_id
     WHERE {$whereSql}
     GROUP BY vc.id, vc.name
     ORDER BY total DESC"
);
$stmtCat->execute($params);
$byCategory = $stmtCat->fetchAll();

$stmtDept = $pdo->prepare(
    "SELECT d.code, COUNT(vr.id) AS total
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     JOIN departments d ON d.id = s.department_id
     WHERE {$whereSql}
     GROUP BY d.id, d.code
     ORDER BY total DESC"
);
$stmtDept->execute($params);
$byDept = $stmtDept->fetchAll();

$stmtMonth = $pdo->prepare(
    "SELECT DATE_FORMAT(vr.incident_datetime, '%Y-%m') AS ym, COUNT(vr.id) AS total
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     WHERE {$whereSql}
     GROUP BY ym
     ORDER BY ym ASC"
);
$stmtMonth->execute($params);
$byMonth = $stmtMonth->fetchAll();

$stmtStudents = $pdo->prepare(
    "SELECT s.id, s.student_id_no, s.full_name, d.code AS dept_code, COUNT(vr.id) AS report_count
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     JOIN departments d ON d.id = s.department_id
     WHERE {$whereSql}
     GROUP BY s.id, s.student_id_no, s.full_name, d.code
     ORDER BY report_count DESC, s.full_name ASC
     LIMIT 15"
);
$stmtStudents->execute($params);
$studentSummary = $stmtStudents->fetchAll();

$exportQuery = http_build_query(['date_from' => $dateFrom, 'date_to' => $dateTo]);

$pageTitle = 'Reports & Analytics';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <form method="get" class="d-flex flex-wrap gap-2 align-items-end small">
        <div>
            <label class="form-label mb-1">From Date</label>
            <input type="date" class="form-control form-control-sm" name="date_from" value="<?= e($dateFrom) ?>">
        </div>
        <div>
            <label class="form-label mb-1">To Date</label>
            <input type="date" class="form-control form-control-sm" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <button type="submit" class="btn btn-sm btn-navy">Apply Filter</button>
        <a href="<?= e(url('modules/reports/index.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
    </form>
    <a href="<?= e(url('modules/reports/export.php?' . $exportQuery)) ?>" class="btn btn-sm btn-outline-navy">
        <i class="bi bi-download me-1"></i> Export CSV
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-label">Total in Scope</div><div class="stat-value"><?= (int) $summary['total'] ?></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-label">Verified</div><div class="stat-value text-success"><?= (int) $summary['verified'] ?></div></div></div>
    <?php if ($user['role'] === 'admin_dsa'): ?>
        <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-label">Pending</div><div class="stat-value text-warning"><?= (int) $summary['pending'] ?></div></div></div>
        <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-label">Rejected</div><div class="stat-value text-danger"><?= (int) $summary['rejected'] ?></div></div></div>
    <?php endif; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3"><h2 class="h6 mb-0 fw-bold text-navy">Violations by Category</h2></div>
            <div class="card-body"><canvas id="chartCategory" height="210"></canvas></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3"><h2 class="h6 mb-0 fw-bold text-navy">Monthly Trend</h2></div>
            <div class="card-body"><canvas id="chartMonth" height="210"></canvas></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3"><h2 class="h6 mb-0 fw-bold text-navy">By Department</h2></div>
            <div class="card-body"><canvas id="chartDept" height="200"></canvas></div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3"><h2 class="h6 mb-0 fw-bold text-navy">Student Violation Summary</h2></div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 small">
                    <thead><tr><th>Student ID</th><th>Full Name</th><th>Department</th><th>Records</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($studentSummary)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No records in selected range.</td></tr>
                    <?php else: ?>
                        <?php foreach ($studentSummary as $st): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($st['student_id_no']) ?></td>
                                <td><?= e($st['full_name']) ?></td>
                                <td><?= e($st['dept_code']) ?></td>
                                <td><span class="badge bg-navy"><?= (int) $st['report_count'] ?></span></td>
                                <td class="text-end"><a href="<?= e(url('modules/students/view.php?id=' . (int) $st['id'])) ?>" class="btn btn-sm btn-outline-navy">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('chartCategory'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($byCategory, 'name')) ?>,
        datasets: [{ label: 'Count', data: <?= json_encode(array_map('intval', array_column($byCategory, 'total'))) ?>, backgroundColor: '#168021', borderRadius: 4 }]
    },
    options: { indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
});

new Chart(document.getElementById('chartMonth'), {
    type: 'line',
    data: {
        labels: <?= json_encode(array_column($byMonth, 'ym')) ?>,
        datasets: [{ label: 'Reports', data: <?= json_encode(array_map('intval', array_column($byMonth, 'total'))) ?>, borderColor: '#084217', backgroundColor: 'rgba(22,128,33,0.12)', fill: true, tension: 0.2 }]
    },
    options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});

new Chart(document.getElementById('chartDept'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode(array_column($byDept, 'code')) ?>,
        datasets: [{ data: <?= json_encode(array_map('intval', array_column($byDept, 'total'))) ?>, backgroundColor: ['#084217', '#168021', '#4caf50', '#c62828'] }]
    },
    options: { plugins: { legend: { position: 'bottom' } } }
});
</script>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
