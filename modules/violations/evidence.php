<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
$user = require_role('admin_dsa', 'faculty_staff', 'security', 'dean');
$pdo = get_db();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT vr.id, vr.reported_by, vr.status, vr.evidence_path, vr.evidence_original_name,
            s.department_id AS student_department_id, s.user_id AS student_user_id, s.portal_access_approved AS student_portal_approved
     FROM violation_reports vr
     JOIN students s ON s.id = vr.student_id
     WHERE vr.id = :id LIMIT 1'
);
$stmt->execute([':id' => $id]);
$report = $stmt->fetch();

if (!$report || !can_view_report($user, $report) || empty($report['evidence_path'])) {
    http_response_code(403);
    exit('Access denied or file not found.');
}

$safeFile = basename((string) $report['evidence_path']);
$fullPath = UPLOADS_PATH . DIRECTORY_SEPARATOR . $safeFile;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Evidence file not found.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($fullPath);
$downloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($report['evidence_original_name'] ?: $safeFile));

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
