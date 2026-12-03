<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
$user = require_role('admin_dsa');
$pdo = get_db();

$targetId = (int) ($_GET['user_id'] ?? 0);
$stmt = $pdo->prepare('SELECT id, username, valid_id_path, valid_id_original_name FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $targetId]);
$row = $stmt->fetch();

if (!$row || empty($row['valid_id_path'])) {
    http_response_code(404);
    exit('Valid ID file not found.');
}

$safeFile = basename((string) $row['valid_id_path']);
$fullPath = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'valid_ids' . DIRECTORY_SEPARATOR . $safeFile;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Valid ID file missing on storage.');
}

log_audit((int) $user['id'], 'VALID_ID_VIEWED', 'users', $targetId, 'success', "DSA reviewed Valid ID for {$row['username']}.");

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($fullPath);
$downloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($row['valid_id_original_name'] ?: $safeFile));

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
