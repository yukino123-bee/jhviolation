<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/**
 * Centralized server-side Role-Based Access Control (RBAC).
 */
function has_role(array $user, string ...$allowedRoles): bool
{
    return in_array($user['role'] ?? '', $allowedRoles, true);
}

function require_role(string ...$allowedRoles): array
{
    $user = require_login();
    if (!has_role($user, ...$allowedRoles)) {
        log_audit(
            (int) $user['id'],
            'UNAUTHORIZED_ACCESS',
            null,
            null,
            'failed',
            'Blocked access to ' . ($_SERVER['REQUEST_URI'] ?? 'unknown') . ' for role ' . $user['role']
        );
        http_response_code(403);
        include __DIR__ . '/403.php';
        exit;
    }
    return $user;
}

/**
 * Check if the current user is authorized to view a specific violation report row.
 * Expects $report to contain: reported_by, student_department_id, student_user_id, student_portal_approved, status.
 */
function can_view_report(array $user, array $report): bool
{
    $role = $user['role'] ?? '';

    if ($role === 'admin_dsa') {
        return true;
    }
    if (in_array($role, ['faculty_staff', 'security'], true)) {
        return (int) $report['reported_by'] === (int) $user['id'];
    }
    if ($role === 'dean') {
        return $report['status'] === 'verified'
            && $user['department_id'] !== null
            && (int) $report['student_department_id'] === (int) $user['department_id'];
    }
    if ($role === 'student') {
        return (int) ($report['student_user_id'] ?? 0) === (int) $user['id']
            && (int) ($report['student_portal_approved'] ?? 0) === 1
            && $report['status'] === 'verified';
    }
    return false;
}
