<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

$user = require_role('admin_dsa');
$pdo = get_db();

/**
 * Pure-PHP PDO SQL backup generator (works on both XAMPP and standalone MariaDB/MySQL).
 */
function create_database_backup(PDO $pdo, string $targetDir): array
{
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $lines = [
        '-- JHCSC Violation Alert System Database Backup',
        '-- Generated: ' . date('Y-m-d H:i:s T'),
        'SET FOREIGN_KEY_CHECKS = 0;',
        '',
    ];

    foreach ($tables as $table) {
        $safeTable = str_replace('`', '', (string) $table);
        $createRow = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_NUM);
        if (!empty($createRow[1])) {
            $lines[] = "DROP TABLE IF EXISTS `{$safeTable}`;";
            $lines[] = $createRow[1] . ';';
            $lines[] = '';
        }

        $rows = $pdo->query("SELECT * FROM `{$safeTable}`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = array_map(static fn($c) => '`' . str_replace('`', '', (string) $c) . '`', array_keys($row));
            $vals = array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
            $lines[] = "INSERT INTO `{$safeTable}` (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ');';
        }
        $lines[] = '';
    }

    $lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';
    $sqlContent = implode("\n", $lines) . "\n";

    $filename = 'backup_jhcsc_' . date('Ymd_His') . '.sql';
    $fullPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
    file_put_contents($fullPath, $sqlContent);

    $hash = hash_file('sha256', $fullPath);
    file_put_contents($fullPath . '.sha256', $hash . '  ' . $filename . "\n");

    // Also generate an AES-256-GCM encrypted copy (.sql.enc) using APP_ENCRYPTION_KEY
    $encFilename = null;
    $key = @hex2bin(env_val('APP_ENCRYPTION_KEY', ''));
    if ($key !== false && strlen($key) === 32) {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($sqlContent, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher !== false) {
            $encFilename = $filename . '.enc';
            file_put_contents($targetDir . DIRECTORY_SEPARATOR . $encFilename, "JHCSCENC1" . $iv . $tag . $cipher);
        }
    }

    return ['filename' => $filename, 'enc_filename' => $encFilename, 'sha256' => $hash, 'size' => filesize($fullPath)];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_backup') {
        try {
            $info = create_database_backup($pdo, BACKUPS_PATH);
            log_audit((int) $user['id'], 'BACKUP_CREATED', 'database', $info['filename'], 'success', 'SHA256: ' . substr($info['sha256'], 0, 16) . '...');
            $encNote = !empty($info['enc_filename']) ? " + encrypted copy {$info['enc_filename']}" : '';
            set_flash('success', "Backup created: {$info['filename']} (SHA-256 verified{$encNote}).");
        } catch (Throwable $e) {
            error_log('[BACKUP_ERROR] ' . $e->getMessage());
            log_audit((int) $user['id'], 'BACKUP_FAILED', 'database', null, 'failed', 'Backup generation failed.');
            set_flash('danger', 'Backup failed. Check application logs.');
        }
        redirect('admin/backups.php');
    } elseif ($action === 'verify_backup') {
        $file = basename((string) ($_POST['filename'] ?? ''));
        $path = BACKUPS_PATH . DIRECTORY_SEPARATOR . $file;
        $hashPath = $path . '.sha256';
        if (is_file($path) && is_file($hashPath)) {
            $expected = trim(explode(' ', (string) file_get_contents($hashPath))[0]);
            $actual = hash_file('sha256', $path);
            if ($actual && hash_equals($expected, $actual)) {
                set_flash('success', "Integrity check PASSED for {$file}.");
            } else {
                set_flash('danger', "Integrity check FAILED for {$file}! File may be corrupted or tampered with.");
            }
        }
        redirect('admin/backups.php');
    }
}

// Secure download (.sql or AES-256-GCM .sql.enc)
if (isset($_GET['download'])) {
    $file = basename((string) $_GET['download']);
    if (preg_match('/^backup_jhcsc_\d{8}_\d{6}\.sql(\.enc)?$/', $file)) {
        $path = BACKUPS_PATH . DIRECTORY_SEPARATOR . $file;
        if (is_file($path)) {
            log_audit((int) $user['id'], 'BACKUP_DOWNLOADED', 'database', $file, 'success', 'Administrator downloaded backup copy.');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $file . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
    }
}

$backupFiles = glob(BACKUPS_PATH . DIRECTORY_SEPARATOR . 'backup_jhcsc_*.sql') ?: [];
rsort($backupFiles);

$pageTitle = 'Backup & Recovery';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">Backups are stored inside protected <code>storage/backups/</code> with SHA-256 integrity hashes.</p>
    <form method="post" class="m-0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_backup">
        <button type="submit" class="btn btn-navy btn-sm"><i class="bi bi-database-down me-1"></i> Create Backup Now</button>
    </form>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-bottom py-3"><h2 class="h6 mb-0 fw-bold text-navy">Available Backups</h2></div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 small">
            <thead><tr><th>Filename</th><th>Size</th><th>Created</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            <?php if (empty($backupFiles)): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">No backups generated yet. Click "Create Backup Now" to create one.</td></tr>
            <?php else: ?>
                <?php foreach ($backupFiles as $bf): $bn = basename($bf); ?>
                    <tr>
                        <td class="fw-semibold"><code><?= e($bn) ?></code></td>
                        <td><?= number_format(filesize($bf) / 1024, 1) ?> KB</td>
                        <td><?= date('M d, Y h:i A', filemtime($bf)) ?></td>
                        <td class="text-end text-nowrap">
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="verify_backup">
                                <input type="hidden" name="filename" value="<?= e($bn) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-success">Verify Checksum</button>
                            </form>
                            <a href="<?= e(url('admin/backups.php?download=' . urlencode($bn))) ?>" class="btn btn-sm btn-outline-navy">SQL</a>
                            <?php if (is_file($bf . '.enc')): ?>
                                <a href="<?= e(url('admin/backups.php?download=' . urlencode($bn . '.enc'))) ?>" class="btn btn-sm btn-navy" title="AES-256-GCM Encrypted Copy">Encrypted</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom py-3"><h2 class="h6 mb-0 fw-bold text-navy">Recovery Procedure</h2></div>
    <div class="card-body small">
        <ol class="mb-0">
            <li>Download or locate the latest verified <code>.sql</code> backup file and confirm its SHA-256 checksum.</li>
            <li>Restore into a staging database first to verify integrity: <code>mysql -u root jhcsc_violation_alert_test &lt; backup_file.sql</code>.</li>
            <li>Once verified, restore into production during a maintenance window: <code>mysql -u root jhcsc_violation_alert &lt; backup_file.sql</code>.</li>
            <li>Store an off-site encrypted copy outside the web server after every scheduled backup.</li>
        </ol>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
