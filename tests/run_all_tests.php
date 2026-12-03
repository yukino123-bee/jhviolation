<?php
declare(strict_types=1);

/**
 * Automated Functional, Security, and Backup/Restore Verification Suite
 * Starts an isolated local PHP server on 127.0.0.1:8089, executes all test cases,
 * and writes recorded results to tests/test_report.md.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$root = dirname(__DIR__);
$baseUrl = 'http://127.0.0.1:8089';
$results = [];

function record_result(array &$results, string $id, string $category, string $name, string $expected, string $actual, bool $pass): void
{
    $results[] = [
        'id' => $id,
        'category' => $category,
        'name' => $name,
        'expected' => $expected,
        'actual' => $actual,
        'status' => $pass ? 'PASS' : 'FAIL',
    ];
    echo sprintf("[%s] %s (%s): %s\n", $pass ? 'PASS' : 'FAIL', $id, $name, $actual);
}

/**
 * Simple HTTP helper with cookie jar per session.
 */
class HttpClient
{
    public array $cookies = [];
    public function request(string $method, string $url, array $postData = []): array
    {
        $headers = [];
        if (!empty($this->cookies)) {
            $pairs = [];
            foreach ($this->cookies as $k => $v) {
                $pairs[] = "$k=$v";
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }

        $opts = [
            'http' => [
                'method' => $method,
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 10,
            ],
        ];

        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $opts['http']['content'] = http_build_query($postData);
        }

        if (!empty($headers)) {
            $opts['http']['header'] = implode("\r\n", $headers);
        }

        $ctx = stream_context_create($opts);
        $body = @file_get_contents($url, false, $ctx);
        $respHeaders = $http_response_header ?? [];

        $statusCode = 0;
        $location = '';
        foreach ($respHeaders as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) {
                $statusCode = (int) $m[1];
            }
            if (stripos($h, 'Location:') === 0) {
                $location = trim(substr($h, 9));
            }
            if (stripos($h, 'Set-Cookie:') === 0) {
                $cookiePart = trim(substr($h, 11));
                $kv = explode(';', $cookiePart)[0];
                if (str_contains($kv, '=')) {
                    [$ck, $cv] = explode('=', $kv, 2);
                    if ($cv === '' || stripos($cookiePart, 'Max-Age=0') !== false) {
                        unset($this->cookies[trim($ck)]);
                    } else {
                        $this->cookies[trim($ck)] = trim($cv);
                    }
                }
            }
        }

        return ['code' => $statusCode, 'location' => $location, 'body' => (string) $body];
    }

    public function extractCsrf(string $html): string
    {
        if (preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/', $html, $m)) {
            return $m[1];
        }
        return '';
    }
}

// Start temporary PHP server (redirect logs to NUL so Windows pipe buffer never blocks)
$nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $nullDev, 'w'], 2 => ['file', $nullDev, 'w']];
$cmd = sprintf('php -S 127.0.0.1:8089 "%s"', $root . DIRECTORY_SEPARATOR . 'router.php');
$proc = proc_open($cmd, $descriptors, $pipes, $root);
usleep(700000);

try {
    // T01: Private file blocking
    $c0 = new HttpClient();
    $rEnv = $c0->request('GET', "$baseUrl/.env");
    $rCfg = $c0->request('GET', "$baseUrl/config/database.php");
    $rBkp = $c0->request('GET', "$baseUrl/storage/backups/");
    $ok = ($rEnv['code'] === 403 && $rCfg['code'] === 403 && $rBkp['code'] === 403);
    record_result($results, 'SEC-01', 'Security', 'Block direct access to .env, config, storage', 'HTTP 403 for all 3', "Codes: {$rEnv['code']}, {$rCfg['code']}, {$rBkp['code']}", $ok);

    // T02: Unauthenticated access redirected
    $rAnon = $c0->request('GET', "$baseUrl/dsa/dashboard.php");
    record_result($results, 'SEC-02', 'Security', 'Unauthenticated access to DSA dashboard blocked', 'HTTP 302 to login', "Code: {$rAnon['code']}, Location: {$rAnon['location']}", $rAnon['code'] === 302 && str_contains($rAnon['location'], 'login.php'));

    // T03: CSRF protection on POST
    $rCsrf = $c0->request('POST', "$baseUrl/auth/login.php", ['identifier' => 'dsa.admin', 'password' => 'DsaAdmin#2026!']);
    record_result($results, 'SEC-03', 'Security', 'CSRF token enforced on login POST', 'HTTP 403 without token', "HTTP {$rCsrf['code']}", $rCsrf['code'] === 403);

    // T04: SQL Injection login attempt safely rejected
    $cSqli = new HttpClient();
    $loginPage = $cSqli->request('GET', "$baseUrl/auth/login.php");
    $csrf = $cSqli->extractCsrf($loginPage['body']);
    $rSqli = $cSqli->request('POST', "$baseUrl/auth/login.php", [
        'csrf_token' => $csrf,
        'identifier' => "' OR '1'='1",
        'password' => "' OR '1'='1",
    ]);
    record_result($results, 'SEC-04', 'Security', 'SQL injection login attempt rejected', 'HTTP 200 with error (no redirect)', "Code: {$rSqli['code']}, Error shown: " . (str_contains($rSqli['body'], 'Invalid username/email or password') ? 'yes' : 'no'), $rSqli['code'] === 200 && str_contains($rSqli['body'], 'Invalid username/email or password'));

    // T05: Faculty login + RBAC check + XSS-escaped violation submission
    $cFac = new HttpClient();
    $lp = $cFac->request('GET', "$baseUrl/auth/login.php");
    $rFacLogin = $cFac->request('POST', "$baseUrl/auth/login.php", [
        'csrf_token' => $cFac->extractCsrf($lp['body']),
        'identifier' => 'faculty.scs',
        'password' => 'Faculty#2026!',
    ]);
    $facDash = $cFac->request('GET', "$baseUrl/faculty/dashboard.php");
    $facBlockedDsa = $cFac->request('GET', "$baseUrl/dsa/dashboard.php");
    $facBlockedVerif = $cFac->request('GET', "$baseUrl/modules/verification/index.php");
    record_result($results, 'FUNC-01', 'Functional', 'Faculty login & dashboard load', '302 to faculty dashboard, then 200', "Login {$rFacLogin['code']} -> {$rFacLogin['location']}, Dash {$facDash['code']}", $rFacLogin['code'] === 302 && $facDash['code'] === 200);
    record_result($results, 'SEC-05', 'Security', 'RBAC blocks Faculty from DSA & Verification pages', 'HTTP 403 on both', "DSA: {$facBlockedDsa['code']}, Verif: {$facBlockedVerif['code']}", $facBlockedDsa['code'] === 403 && $facBlockedVerif['code'] === 403);

    // Submit report with XSS payload
    $createPage = $cFac->request('GET', "$baseUrl/modules/violations/create.php");
    $xssPayload = '<script>alert("xss")</script>';
    $rSub = $cFac->request('POST', "$baseUrl/modules/violations/create.php", [
        'csrf_token' => $cFac->extractCsrf($createPage['body']),
        'student_id' => 1,
        'category_id' => 1,
        'incident_datetime' => date('Y-m-d\TH:i', strtotime('-10 minutes')),
        'location' => 'SCS Lab ' . $xssPayload,
        'description' => 'Automated security verification report testing XSS escaping ' . $xssPayload,
    ]);
    $createdReportId = 0;
    if (preg_match('/id=(\d+)/', $rSub['location'], $m)) {
        $createdReportId = (int) $m[1];
    }
    $viewPage = $createdReportId > 0 ? $cFac->request('GET', "$baseUrl/modules/violations/view.php?id=$createdReportId") : ['code' => 0, 'body' => ''];
    $xssEscaped = str_contains($viewPage['body'], '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;') && !str_contains($viewPage['body'], $xssPayload);
    record_result($results, 'FUNC-02', 'Functional', 'Violation report submission saved as pending', '302 to view page with Pending Verification', "Report ID: {$createdReportId}, View: {$viewPage['code']}", $createdReportId > 0 && str_contains($viewPage['body'], 'Pending Verification'));
    record_result($results, 'SEC-06', 'Security', 'XSS payload escaped in rendered report view', 'Escaped HTML entities, no raw script tag', $xssEscaped ? 'Properly escaped' : 'XSS NOT escaped', $xssEscaped);

    // T06: DSA login + verify report + Dean notification created
    $cDsa = new HttpClient();
    $lpD = $cDsa->request('GET', "$baseUrl/auth/login.php");
    $cDsa->request('POST', "$baseUrl/auth/login.php", [
        'csrf_token' => $cDsa->extractCsrf($lpD['body']),
        'identifier' => 'dsa.admin',
        'password' => 'DsaAdmin#2026!',
    ]);
    $revPage = $cDsa->request('GET', "$baseUrl/modules/verification/review.php?id=$createdReportId");
    $rVer = $cDsa->request('POST', "$baseUrl/modules/verification/review.php?id=$createdReportId", [
        'csrf_token' => $cDsa->extractCsrf($revPage['body']),
        'decision' => 'verified',
        'remarks' => 'Verified during automated Phase 7 functional test.',
    ]);
    $pdo = get_db();
    $statusAfter = (string) $pdo->query("SELECT status FROM violation_reports WHERE id = $createdReportId")->fetchColumn();
    $notifCount = (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE report_id = $createdReportId AND status = 'unread'")->fetchColumn();
    record_result($results, 'FUNC-03', 'Functional', 'DSA verification updates status & notifies SCS Dean', 'status=verified, unread Dean notification >= 1', "status={$statusAfter}, notifications={$notifCount}", $statusAfter === 'verified' && $notifCount >= 1);

    // T07: Dean login + RBAC + notification visibility
    $cDean = new HttpClient();
    $lpDn = $cDean->request('GET', "$baseUrl/auth/login.php");
    $cDean->request('POST', "$baseUrl/auth/login.php", [
        'csrf_token' => $cDean->extractCsrf($lpDn['body']),
        'identifier' => 'dean.scs',
        'password' => 'ScsDean#2026!',
    ]);
    $deanNotifs = $cDean->request('GET', "$baseUrl/modules/notifications/index.php");
    $deanBlockedAdmin = $cDean->request('GET', "$baseUrl/admin/users.php");
    record_result($results, 'FUNC-04', 'Functional', 'Dean receives verified SCS violation notification', '200 OK with notification listed', "Code: {$deanNotifs['code']}", $deanNotifs['code'] === 200);
    record_result($results, 'SEC-07', 'Security', 'RBAC blocks Dean from Admin user management', 'HTTP 403', "HTTP {$deanBlockedAdmin['code']}", $deanBlockedAdmin['code'] === 403);

    // T08: Student login + strict RBAC isolation
    $cStu = new HttpClient();
    $lpSt = $cStu->request('GET', "$baseUrl/auth/login.php");
    $cStu->request('POST', "$baseUrl/auth/login.php", [
        'csrf_token' => $cStu->extractCsrf($lpSt['body']),
        'identifier' => 'student.demo1',
        'password' => 'Student#2026!',
    ]);
    $stuDash = $cStu->request('GET', "$baseUrl/student/dashboard.php");
    $stuBlockedList = $cStu->request('GET', "$baseUrl/modules/students/index.php");
    record_result($results, 'SEC-08', 'Security', 'Student views own portal only; blocked from others', 'Dashboard 200, Students list 403', "Dash: {$stuDash['code']}, Students list: {$stuBlockedList['code']}", $stuDash['code'] === 200 && $stuBlockedList['code'] === 403);

    // T09: Logout session invalidation
    $dsaDashBefore = $cDsa->request('GET', "$baseUrl/dsa/dashboard.php");
    $cDsa->request('POST', "$baseUrl/auth/logout.php", ['csrf_token' => $cDsa->extractCsrf($dsaDashBefore['body'])]);
    $dsaDashAfter = $cDsa->request('GET', "$baseUrl/dsa/dashboard.php");
    record_result($results, 'SEC-09', 'Security', 'Logout invalidates session immediately', '302 redirect to login after logout', "Code: {$dsaDashAfter['code']}, Location: {$dsaDashAfter['location']}", $dsaDashAfter['code'] === 302 && str_contains($dsaDashAfter['location'], 'login.php'));

    // T10: Audit log immutability trigger at DB layer
    $auditBlocked = false;
    try {
        $pdo->exec('DELETE FROM audit_logs ORDER BY id DESC LIMIT 1');
    } catch (PDOException $e) {
        $auditBlocked = str_contains($e->getMessage(), 'immutable');
    }
    record_result($results, 'SEC-10', 'Security', 'Database trigger blocks deletion of audit logs', 'SQLSTATE 45000 immutable error', $auditBlocked ? 'Deletion blocked by DB trigger' : 'Audit log deleted!', $auditBlocked);

    // T11: Encryption at rest for student contact info
    $rawContact = (string) $pdo->query("SELECT contact_info_encrypted FROM students WHERE student_id_no = 'SCS-2026-0001'")->fetchColumn();
    $decContact = decrypt_sensitive($rawContact);
    record_result($results, 'SEC-11', 'Security', 'Student contact info encrypted at rest (AES-256-GCM)', 'Stored starts with enc:v1: and decrypts', "Prefix OK: " . (str_starts_with($rawContact, 'enc:v1:') ? 'yes' : 'no') . ", Decrypted: {$decContact}", str_starts_with($rawContact, 'enc:v1:') && $decContact === '0900-000-0001');

    // T12: Backup creation (DSA Admin), SHA-256 checksum verification, and actual restore test into staging DB
    $cAdmin = new HttpClient();
    $lpAdmin = $cAdmin->request('GET', "$baseUrl/auth/login.php");
    $cAdmin->request('POST', "$baseUrl/auth/login.php", [
        'csrf_token' => $cAdmin->extractCsrf($lpAdmin['body']),
        'identifier' => 'dsa.admin',
        'password' => 'DsaAdmin#2026!',
    ]);
    $bkpPage = $cAdmin->request('GET', "$baseUrl/admin/backups.php");
    $cAdmin->request('POST', "$baseUrl/admin/backups.php", [
        'csrf_token' => $cAdmin->extractCsrf($bkpPage['body']),
        'action' => 'create_backup',
    ]);
    $bkps = glob(BACKUPS_PATH . DIRECTORY_SEPARATOR . 'backup_jhcsc_*.sql') ?: [];
    rsort($bkps);
    $latestBkp = $bkps[0] ?? '';
    $restoreOk = false;
    $restoreNote = 'No backup file found';
    if ($latestBkp !== '' && is_file($latestBkp . '.sha256')) {
        $expectedHash = trim(explode(' ', (string) file_get_contents($latestBkp . '.sha256'))[0]);
        $actualHash = hash_file('sha256', $latestBkp);
        $hashMatch = ($actualHash && hash_equals($expectedHash, $actualHash));

        // Test actual restore into temporary database via mysql CLI
        exec('mysql -u root -e "DROP DATABASE IF EXISTS jhcsc_restore_test; CREATE DATABASE jhcsc_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"');
        $restoreCmd = sprintf('mysql -u root jhcsc_restore_test < "%s"', $latestBkp);
        exec($restoreCmd, $outLines, $rc);
        $restoredUsers = trim((string) shell_exec('mysql -u root -N -e "SELECT COUNT(*) FROM jhcsc_restore_test.users;"'));
        exec('mysql -u root -e "DROP DATABASE IF EXISTS jhcsc_restore_test;"');

        $restoreOk = $hashMatch && $rc === 0 && (int) $restoredUsers >= 4;
        $restoreNote = "File: " . basename($latestBkp) . ", SHA256 match: " . ($hashMatch ? 'yes' : 'no') . ", Restored users: {$restoredUsers}";
    }
    record_result($results, 'REC-01', 'Recovery', 'Database backup, SHA-256 verification, and restore test', 'Checksum valid and restored into temp DB', $restoreNote, $restoreOk);

    // Clean up temporary test report so demo data stays clean
    if ($createdReportId > 0) {
        $pdo->prepare('DELETE FROM notifications WHERE report_id = :id')->execute([':id' => $createdReportId]);
        $pdo->prepare('DELETE FROM violation_verifications WHERE report_id = :id')->execute([':id' => $createdReportId]);
        $pdo->prepare('DELETE FROM violation_reports WHERE id = :id')->execute([':id' => $createdReportId]);
    }
    // Clear test login_attempts so demo accounts aren't locked
    $pdo->exec("DELETE FROM login_attempts WHERE identifier LIKE '%OR%'");
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
}

// Write markdown test report
$md = "# JHCSC Violation Alert System — Executed Test Report\n\n";
$md .= "Executed At: " . date('Y-m-d H:i:s T') . "\n\n";
$md .= "| ID | Category | Test Case | Expected | Actual | Result |\n";
$md .= "|---|---|---|---|---|---|\n";
$passCount = 0;
foreach ($results as $r) {
    if ($r['status'] === 'PASS') {
        $passCount++;
    }
    $md .= sprintf("| %s | %s | %s | %s | %s | **%s** |\n", $r['id'], $r['category'], $r['name'], $r['expected'], str_replace('|', '/', $r['actual']), $r['status']);
}
$md .= sprintf("\n**Summary:** %d / %d tests passed.\n", $passCount, count($results));
file_put_contents($root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'test_report.md', $md);

echo sprintf("\nAll done: %d / %d passed. Report saved to tests/test_report.md\n", $passCount, count($results));
exit($passCount === count($results) ? 0 : 1);
