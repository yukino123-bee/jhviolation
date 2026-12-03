<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Append an immutable audit log entry.
 * Never pass passwords, session IDs, or sensitive secrets into $details.
 */
function log_audit(
    ?int $userId,
    string $action,
    ?string $targetTable = null,
    int|string|null $targetId = null,
    string $status = 'success',
    ?string $details = null,
    ?PDO $pdo = null
): void {
    try {
        $db = $pdo ?? get_db();
        $stmt = $db->prepare(
            'INSERT INTO audit_logs (user_id, action, target_table, target_id, status, details, ip_address)
             VALUES (:user_id, :action, :target_table, :target_id, :status, :details, :ip_address)'
        );
        $stmt->execute([
            ':user_id'      => $userId,
            ':action'       => substr($action, 0, 80),
            ':target_table' => $targetTable !== null ? substr($targetTable, 0, 60) : null,
            ':target_id'    => $targetId !== null ? substr((string) $targetId, 0, 60) : null,
            ':status'       => $status === 'failed' ? 'failed' : 'success',
            ':details'      => $details,
            ':ip_address'   => client_ip(),
        ]);
    } catch (Throwable $e) {
        error_log('[AUDIT_LOG_ERROR] ' . $e->getMessage());
    }
}
