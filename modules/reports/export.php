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

$sql = 'SELECT vr.reference_no, s.student_id_no, s.full_name AS student_name, d.code AS dept_code,
               vc.name AS category_name, vc.severity, vr.incident_datetime, vr.location, vr.status, u.full_name AS reporter_name
        FROM violation_reports vr
        JOIN students s ON s.id = vr.student_id
        JOIN departments d ON d.id = s.department_id
        JOIN violation_categories vc ON vc.id = vr.category_id
        JOIN users u ON u.id = vr.reported_by
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY vr.incident_datetime DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

log_audit((int) $user['id'], 'REPORT_EXPORTED', 'violation_reports', null, 'success', 'Exported ' . count($rows) . ' violation rows to CSV.');

// Prevent CSV formula injection
$safeCell = static function (string $val): string {
    if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $val;
    }
    return $val;
};

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="jhcsc_violation_report_' . date('Ymd_His') . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Reference No', 'Student ID', 'Student Name', 'Department', 'Category', 'Severity', 'Incident Date/Time', 'Location', 'Status', 'Reported By']);
foreach ($rows as $r) {
    fputcsv($out, [
        $safeCell($r['reference_no']),
        $safeCell($r['student_id_no']),
        $safeCell($r['student_name']),
        $safeCell($r['dept_code']),
        $safeCell($r['category_name']),
        $safeCell($r['severity']),
        $safeCell($r['incident_datetime']),
        $safeCell($r['location']),
        $safeCell($r['status']),
        $safeCell($r['reporter_name']),
    ]);
}
fclose($out);
exit;
