<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
$user = require_role('admin_dsa');
$pdo = get_db();

$actionFilter = trim((string) ($_GET['action_filter'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));

$where = ['1=1'];
$params = [];
if ($actionFilter !== '') {
    $where[] = 'al.action LIKE :act';
    $params[':act'] = '%' . $actionFilter . '%';
}
if (in_array($statusFilter, ['success', 'failed'], true)) {
    $where[] = 'al.status = :st';
    $params[':st'] = $statusFilter;
}

$stmt = $pdo->prepare(
    'SELECT al.*, u.username
     FROM audit_logs al
     LEFT JOIN users u ON u.id = al.user_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY al.id DESC
     LIMIT 200'
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'System & Security Audit Logs';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <form method="get" class="d-flex gap-2 small">
        <input type="text" class="form-control form-control-sm" name="action_filter" value="<?= e($actionFilter) ?>" placeholder="Filter by action (e.g. LOGIN, REPORT)">
        <select name="status" class="form-select form-select-sm" style="width: 130px;">
            <option value="">All Status</option>
            <option value="success" <?= $statusFilter === 'success' ? 'selected' : '' ?>>Success</option>
            <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
        </select>
        <button type="submit" class="btn btn-sm btn-navy">Filter</button>
    </form>
    <span class="text-muted small"><i class="bi bi-lock me-1"></i> Audit logs are immutable and protected at the database layer.</span>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 small">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Target</th>
                    <th>Status</th>
                    <th>IP</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $l): ?>
                <tr>
                    <td class="text-nowrap"><?= format_dt($l['created_at']) ?></td>
                    <td><?= e($l['username'] ?? 'System/Guest') ?></td>
                    <td><code><?= e($l['action']) ?></code></td>
                    <td><?= e(($l['target_table'] ?? '—') . ($l['target_id'] ? ' #' . $l['target_id'] : '')) ?></td>
                    <td><?= status_badge($l['status'] === 'success' ? 'active' : 'failed') ?></td>
                    <td><?= e($l['ip_address'] ?? '—') ?></td>
                    <td><?= e($l['details'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
