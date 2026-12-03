<?php
declare(strict_types=1);

/**
 * Synthetic Demo Seeder (CLI only)
 * Populates demo accounts using PHP password_hash() and synthetic SCS test records.
 * Never inserts real student data.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/config/database.php';

$pdo = get_db();

function seed_encrypt_contact(string $plain): string
{
    $keyHex = env_val('APP_ENCRYPTION_KEY', '');
    $key = hex2bin($keyHex);
    if ($key === false || strlen($key) !== 32) {
        return $plain;
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return $plain;
    }
    return 'enc:v1:' . base64_encode($iv . $tag . $cipher);
}

$pdo->beginTransaction();

try {
    // 1. Create synthetic demo users (one per role)
    $users = [
        [
            'role_id' => 1,
            'department_id' => null,
            'username' => 'dsa.admin',
            'email' => 'dsa.admin@jhcsc.demo.local',
            'full_name' => 'DSA Officer Demo',
            'password' => 'DsaAdmin#2026!',
            'status' => 'active',
        ],
        [
            'role_id' => 2,
            'department_id' => 1,
            'username' => 'faculty.scs',
            'email' => 'faculty.scs@jhcsc.demo.local',
            'full_name' => 'Faculty Reporter Demo',
            'password' => 'Faculty#2026!',
            'status' => 'active',
        ],
        [
            'role_id' => 3,
            'department_id' => 1,
            'username' => 'dean.scs',
            'email' => 'dean.scs@jhcsc.demo.local',
            'full_name' => 'SCS Dean Demo',
            'password' => 'ScsDean#2026!',
            'status' => 'active',
        ],
        [
            'role_id' => 4,
            'department_id' => 1,
            'username' => 'student.demo1',
            'email' => 'student.demo1@jhcsc.demo.local',
            'full_name' => 'Sample Student One',
            'password' => 'Student#2026!',
            'status' => 'active',
        ],
    ];

    $userIds = [];
    $insertUser = $pdo->prepare(
        'INSERT INTO users (role_id, department_id, username, email, full_name, password_hash, status, approved_at)
         VALUES (:role_id, :department_id, :username, :email, :full_name, :password_hash, :status, NOW())
         ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), status = VALUES(status)'
    );

    foreach ($users as $u) {
        $insertUser->execute([
            ':role_id' => $u['role_id'],
            ':department_id' => $u['department_id'],
            ':username' => $u['username'],
            ':email' => $u['email'],
            ':full_name' => $u['full_name'],
            ':password_hash' => password_hash($u['password'], PASSWORD_DEFAULT),
            ':status' => $u['status'],
        ]);
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :u');
        $stmt->execute([':u' => $u['username']]);
        $userIds[$u['username']] = (int) $stmt->fetchColumn();
    }

    // 2. Create synthetic SCS students (fictional names & IDs only)
    $students = [
        [
            'user_id' => $userIds['student.demo1'],
            'student_id_no' => 'SCS-2026-0001',
            'full_name' => 'Sample Student One',
            'course' => 'BS Information Technology',
            'year_level' => 3,
            'department_id' => 1,
            'contact' => '0900-000-0001',
            'portal_access_approved' => 1,
        ],
        [
            'user_id' => null,
            'student_id_no' => 'SCS-2026-0002',
            'full_name' => 'Sample Student Two',
            'course' => 'BS Computer Science',
            'year_level' => 2,
            'department_id' => 1,
            'contact' => '0900-000-0002',
            'portal_access_approved' => 0,
        ],
        [
            'user_id' => null,
            'student_id_no' => 'SCS-2026-0003',
            'full_name' => 'Sample Student Three',
            'course' => 'BS Information Systems',
            'year_level' => 1,
            'department_id' => 1,
            'contact' => '0900-000-0003',
            'portal_access_approved' => 0,
        ],
    ];

    $studentIds = [];
    $insertStudent = $pdo->prepare(
        'INSERT INTO students (user_id, student_id_no, full_name, course, year_level, department_id, contact_info_encrypted, status, portal_access_approved)
         VALUES (:user_id, :student_id_no, :full_name, :course, :year_level, :department_id, :contact, "active", :portal_access_approved)
         ON DUPLICATE KEY UPDATE full_name = VALUES(full_name)'
    );

    foreach ($students as $s) {
        $insertStudent->execute([
            ':user_id' => $s['user_id'],
            ':student_id_no' => $s['student_id_no'],
            ':full_name' => $s['full_name'],
            ':course' => $s['course'],
            ':year_level' => $s['year_level'],
            ':department_id' => $s['department_id'],
            ':contact' => seed_encrypt_contact($s['contact']),
            ':portal_access_approved' => $s['portal_access_approved'],
        ]);
        $stmt = $pdo->prepare('SELECT id FROM students WHERE student_id_no = :sid');
        $stmt->execute([':sid' => $s['student_id_no']]);
        $studentIds[$s['student_id_no']] = (int) $stmt->fetchColumn();
    }

    // 3. Create 3 synthetic violation reports (1 verified, 1 pending, 1 rejected)
    $existingCount = (int) $pdo->query('SELECT COUNT(*) FROM violation_reports')->fetchColumn();
    if ($existingCount === 0) {
        $insReport = $pdo->prepare(
            'INSERT INTO violation_reports (reference_no, student_id, category_id, reported_by, incident_datetime, location, description, status)
             VALUES (:ref, :student_id, :category_id, :reported_by, :dt, :loc, :desc, :status)'
        );

        // Verified report + verification + Dean notification
        $insReport->execute([
            ':ref' => 'VLR-2026-0001',
            ':student_id' => $studentIds['SCS-2026-0001'],
            ':category_id' => 2,
            ':reported_by' => $userIds['faculty.scs'],
            ':dt' => date('Y-m-d 09:15:00', strtotime('-2 days')),
            ':loc' => 'SCS Computer Laboratory 1',
            ':desc' => 'Synthetic test entry: student entered the laboratory without wearing a visible school ID.',
            ':status' => 'verified',
        ]);
        $verifiedReportId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO violation_verifications (report_id, verified_by, decision, remarks, verified_at)
             VALUES (:rid, :vby, "verified", :remarks, NOW())'
        )->execute([
            ':rid' => $verifiedReportId,
            ':vby' => $userIds['dsa.admin'],
            ':remarks' => 'Verified by DSA after reviewing the submitted report details.',
        ]);

        $pdo->prepare(
            'INSERT INTO notifications (report_id, recipient_user_id, title, message, status)
             VALUES (:rid, :uid, :title, :msg, "unread")'
        )->execute([
            ':rid' => $verifiedReportId,
            ':uid' => $userIds['dean.scs'],
            ':title' => 'Verified Violation Report: VLR-2026-0001',
            ':msg' => 'A violation report (Ref: VLR-2026-0001) under SCS has been verified by DSA and is ready for your review.',
        ]);

        // Pending report
        $insReport->execute([
            ':ref' => 'VLR-2026-0002',
            ':student_id' => $studentIds['SCS-2026-0002'],
            ':category_id' => 1,
            ':reported_by' => $userIds['faculty.scs'],
            ':dt' => date('Y-m-d 13:30:00', strtotime('-1 day')),
            ':loc' => 'SCS Building Hallway',
            ':desc' => 'Synthetic test entry: student observed not wearing prescribed campus uniform during class hours.',
            ':status' => 'pending_verification',
        ]);

        // Rejected report
        $insReport->execute([
            ':ref' => 'VLR-2026-0003',
            ':student_id' => $studentIds['SCS-2026-0003'],
            ':category_id' => 3,
            ':reported_by' => $userIds['faculty.scs'],
            ':dt' => date('Y-m-d 10:00:00', strtotime('-3 days')),
            ':loc' => 'SCS Lecture Room 204',
            ':desc' => 'Synthetic test entry: incomplete incident report submitted for verification workflow testing.',
            ':status' => 'rejected',
        ]);
        $rejectedReportId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO violation_verifications (report_id, verified_by, decision, remarks, verified_at)
             VALUES (:rid, :vby, "rejected", :remarks, NOW())'
        )->execute([
            ':rid' => $rejectedReportId,
            ':vby' => $userIds['dsa.admin'],
            ':remarks' => 'Rejected due to insufficient incident details.',
        ]);

        // Initial audit log entry
        $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, target_table, target_id, status, details, ip_address)
             VALUES (:uid, "SYSTEM_SEED", "database", "initial", "success", "Loaded synthetic SCS demo records.", "127.0.0.1")'
        )->execute([':uid' => $userIds['dsa.admin']]);
    }

    $pdo->commit();
    echo "Demo seed completed successfully.\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Seed failed: " . $e->getMessage() . "\n");
    exit(1);
}
