<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
$user = require_role('admin_dsa');
$pdo = get_db();

$totalStudents = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$totalReports  = (int) $pdo->query('SELECT COUNT(*) FROM violation_reports WHERE is_archived = 0')->fetchColumn();
$pendingCount  = (int) $pdo->query('SELECT COUNT(*) FROM violation_reports WHERE status = "pending_verification" AND is_archived = 0')->fetchColumn();
$verifiedCount = (int) $pdo->query('SELECT COUNT(*) FROM violation_reports WHERE status = "verified" AND is_archived = 0')->fetchColumn();
$rejectedCount = (int) $pdo->query('SELECT COUNT(*) FROM violation_reports WHERE status = "rejected" AND is_archived = 0')->fetchColumn();
$failedNotifs  = (int) $pdo->query('SELECT COUNT(*) FROM notifications WHERE status = "failed"')->fetchColumn();

$catStats = $pdo->query(
    'SELECT vc.name, COUNT(vr.id) AS total
     FROM violation_categories vc
     JOIN violation_reports vr ON vr.category_id = vc.id AND vr.is_archived = 0
     GROUP BY vc.id, vc.name
     ORDER BY total DESC, vc.name ASC
     LIMIT 8'
)->fetchAll();

$recentPending = $pdo->query(
    'SELECT vr.id, vr.reference_no, vr.incident_datetime, vr.status,
            s.student_id_no, s.full_name AS student_name,
            vc.name AS category_name, u.full_name AS reporter_name
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     JOIN violation_categories vc ON vc.id = vr.category_id
     JOIN users u ON u.id = vr.reported_by
     WHERE vr.status = "pending_verification" AND vr.is_archived = 0
     ORDER BY vr.created_at DESC
     LIMIT 6'
)->fetchAll();

$recentAudit = $pdo->query(
    'SELECT al.action, al.target_table, al.target_id, al.status, al.created_at, u.username
     FROM audit_logs al
     LEFT JOIN users u ON u.id = al.user_id
     WHERE al.target_table IN ("violation_reports", "students", "notifications", "messages")
     ORDER BY al.id DESC
     LIMIT 8'
)->fetchAll();

$pageTitle = 'DSA / Administrator Dashboard';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card">
            <div class="stat-label">Students</div>
            <div class="stat-value"><?= $totalStudents ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card">
            <div class="stat-label">Total Reports</div>
            <div class="stat-value"><?= $totalReports ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card">
            <div class="stat-label">Pending</div>
            <div class="stat-value text-warning"><?= $pendingCount ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card">
            <div class="stat-label">Verified</div>
            <div class="stat-value text-success"><?= $verifiedCount ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card">
            <div class="stat-label">Rejected</div>
            <div class="stat-value text-danger"><?= $rejectedCount ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="stat-card">
            <div class="stat-label">Failed Alerts</div>
            <div class="stat-value <?= $failedNotifs > 0 ? 'text-danger' : '' ?>"><?= $failedNotifs ?></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
                <h2 class="h6 mb-0 fw-bold text-navy">Pending Verification Queue</h2>
                <a href="<?= e(url('modules/verification/index.php')) ?>" class="btn btn-sm btn-outline-navy">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 small">
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Student</th>
                            <th>Category</th>
                            <th>Reported By</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($recentPending)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No pending reports awaiting verification.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentPending as $row): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($row['reference_no']) ?></td>
                                <td><?= e($row['student_name']) ?> <span class="text-muted">(<?= e($row['student_id_no']) ?>)</span></td>
                                <td><?= e($row['category_name']) ?></td>
                                <td><?= e($row['reporter_name']) ?></td>
                                <td class="text-end">
                                    <a href="<?= e(url('modules/verification/review.php?id=' . (int) $row['id'])) ?>" class="btn btn-sm btn-navy">Review</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-bold text-navy">Reports by Category</h2>
            </div>
            <div class="card-body">
                <canvas id="dsaCategoryChart" height="220"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3">
        <h2 class="h6 mb-0 fw-bold text-navy">Recent System Activities</h2>
        <a href="<?= e(url('admin/audit_logs.php')) ?>" class="btn btn-sm btn-outline-navy">Full Audit Log</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Target</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recentAudit as $log): ?>
                <tr>
                    <td><?= format_dt($log['created_at']) ?></td>
                    <td><?= e($log['username'] ?? 'System/Guest') ?></td>
                    <td><code><?= e($log['action']) ?></code></td>
                    <td><?= e(($log['target_table'] ?? '—') . ($log['target_id'] ? ' #' . $log['target_id'] : '')) ?></td>
                    <td><?= status_badge($log['status'] === 'success' ? 'active' : 'failed') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const catLabels = <?= json_encode(array_column($catStats, 'name')) ?>;
const catValues = <?= json_encode(array_map('intval', array_column($catStats, 'total'))) ?>;
new Chart(document.getElementById('dsaCategoryChart'), {
    type: 'bar',
    data: {
        labels: catLabels,
        datasets: [{
            label: 'Reports',
            data: catValues,
            backgroundColor: '#168021',
            borderRadius: 4
        }]
    },
    options: {
        indexAxis: 'y',
        plugins: { legend: { display: false } },
        scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
    }
});
</script>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
