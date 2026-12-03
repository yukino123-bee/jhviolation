<?php
declare(strict_types=1);

/**
 * Provisions individual accounts per campus office (Staff, Security)
 * and 3 enrolled SCS student accounts based on Student ID format 2023-42496.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/audit_logger.php';

$pdo = get_db();

$pdo->beginTransaction();

try {
    // 1. Ensure one individual account per office
    $officeAccounts = [
        [
            'role_id' => 2,
            'department_id' => 1,
            'username' => 'staff.scs',
            'employee_id' => 'STF-SCS-001',
            'email' => 'staff.scs@jhcsc.edu.ph',
            'full_name' => 'SCS Staff Office Reporter',
            'password' => 'StaffScs#2026!',
        ],
        [
            'role_id' => 2,
            'department_id' => 1,
            'username' => 'security.office',
            'employee_id' => 'SEC-001',
            'email' => 'security@jhcsc.edu.ph',
            'full_name' => 'Campus Security Office',
            'password' => 'Security#2026!',
        ],
    ];

    $insUser = $pdo->prepare(
        'INSERT INTO users (role_id, department_id, username, employee_id, email, full_name, password_hash, status, approved_at)
         VALUES (:rid, :did, :u, :eid, :e, :fn, :ph, "active", NOW())
         ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), status = "active"'
    );

    foreach ($officeAccounts as $a) {
        $insUser->execute([
            ':rid' => $a['role_id'],
            ':did' => $a['department_id'],
            ':u'   => $a['username'],
            ':eid' => $a['employee_id'],
            ':e'   => $a['email'],
            ':fn'  => $a['full_name'],
            ':ph'  => password_hash($a['password'], PASSWORD_DEFAULT),
        ]);
    }

    // 2. Provision 3 enrolled SCS student accounts (username = official Student ID)
    $enrolledStudents = [
        [
            'student_id_no' => '2023-42496',
            'full_name'     => 'Enrolled Student 2023-42496',
            'course'        => 'BS Information Technology',
            'year_level'    => 3,
            'email'         => '2023-42496@student.jhcsc.edu.ph',
            'contact'       => '0900-202-4961',
            'password'      => 'Jhcsc#42496!',
        ],
        [
            'student_id_no' => '2023-42497',
            'full_name'     => 'Enrolled Student 2023-42497',
            'course'        => 'BS Computer Science',
            'year_level'    => 3,
            'email'         => '2023-42497@student.jhcsc.edu.ph',
            'contact'       => '0900-202-4972',
            'password'      => 'Jhcsc#42497!',
        ],
        [
            'student_id_no' => '2023-42498',
            'full_name'     => 'Enrolled Student 2023-42498',
            'course'        => 'BS Information Systems',
            'year_level'    => 3,
            'email'         => '2023-42498@student.jhcsc.edu.ph',
            'contact'       => '0900-202-4983',
            'password'      => 'Jhcsc#42498!',
        ],
    ];

    $insStuUser = $pdo->prepare(
        'INSERT INTO users (role_id, department_id, username, employee_id, email, full_name, password_hash, status, approved_at)
         VALUES (4, 1, :u, :sid, :e, :fn, :ph, "active", NOW())
         ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), status = "active"'
    );

    $insStuRec = $pdo->prepare(
        'INSERT INTO students (user_id, student_id_no, full_name, course, year_level, department_id, contact_info_encrypted, status, portal_access_approved)
         VALUES (:uid, :sid, :fn, :course, :yr, 1, :contact, "active", 1)
         ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), full_name = VALUES(full_name), course = VALUES(course), portal_access_approved = 1'
    );

    foreach ($enrolledStudents as $st) {
        $insStuUser->execute([
            ':u'   => $st['student_id_no'],
            ':sid' => $st['student_id_no'],
            ':e'   => $st['email'],
            ':fn'  => $st['full_name'],
            ':ph'  => password_hash($st['password'], PASSWORD_DEFAULT),
        ]);
        $uidStmt = $pdo->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
        $uidStmt->execute([':u' => $st['student_id_no']]);
        $uid = (int) $uidStmt->fetchColumn();

        $insStuRec->execute([
            ':uid'     => $uid,
            ':sid'     => $st['student_id_no'],
            ':fn'      => $st['full_name'],
            ':course'  => $st['course'],
            ':yr'      => $st['year_level'],
            ':contact' => encrypt_sensitive($st['contact']),
        ]);
    }

    log_audit(1, 'OFFICE_ACCOUNTS_PROVISIONED', 'users', null, 'success', 'Provisioned office accounts (Staff, Security) and 3 enrolled student accounts (2023-42496 to 2023-42498).', $pdo);
    $pdo->commit();
    echo "Office and enrolled student accounts provisioned successfully.\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Provisioning failed: " . $e->getMessage() . "\n");
    exit(1);
}
