<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/permissions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

$user = require_role('admin_dsa');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $allowedKeys = [
            'in_system_notifications_enabled',
            'evidence_uploads_enabled',
            'max_login_attempts',
            'lockout_minutes',
        ];
        $upd = $pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value, updated_by)
             VALUES (:k, :v, :u)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        foreach ($allowedKeys as $k) {
            $val = trim((string) ($_POST[$k] ?? '0'));
            if ($k === 'max_login_attempts') {
                $val = (string) max(3, min(10, (int) $val));
            } elseif ($k === 'lockout_minutes') {
                $val = (string) max(5, min(60, (int) $val));
            } else {
                $val = $val === '1' ? '1' : '0';
            }
            $upd->execute([':k' => $k, ':v' => $val, ':u' => $user['id']]);
        }
        log_audit((int) $user['id'], 'SETTINGS_UPDATED', 'system_settings', null, 'success', 'Updated system security/notification settings.');
        set_flash('success', 'System settings saved.');
        redirect('admin/settings.php');
    } elseif ($action === 'toggle_department') {
        $did = (int) ($_POST['department_id'] ?? 0);
        if ($did > 0) {
            $pdo->prepare('UPDATE departments SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id')->execute([':id' => $did]);
            log_audit((int) $user['id'], 'DEPARTMENT_STATUS_CHANGED', 'departments', $did, 'success', "Toggled active status for department #{$did}.");
            set_flash('success', 'Department status updated.');
        }
        redirect('admin/settings.php');
    } elseif ($action === 'add_department') {
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $name = trim((string) ($_POST['name'] ?? ''));
        if (preg_match('/^[A-Z0-9_-]{2,20}$/', $code) && mb_strlen($name) >= 3) {
            try {
                $pdo->prepare('INSERT INTO departments (code, name, is_active) VALUES (:c, :n, 1)')
                    ->execute([':c' => $code, ':n' => $name]);
                log_audit((int) $user['id'], 'DEPARTMENT_CREATED', 'departments', $pdo->lastInsertId(), 'success', "Added department {$code} - {$name}.");
                set_flash('success', "Department {$code} added.");
            } catch (Throwable $e) {
                set_flash('danger', 'Department code already exists.');
            }
        } else {
            set_flash('danger', 'Please provide a valid department code and name.');
        }
        redirect('admin/settings.php');
    }
}

$settings = [];
foreach ($pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll() as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$departments = $pdo->query('SELECT * FROM departments ORDER BY code')->fetchAll();

$pageTitle = 'System Settings';
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3"><h2 class="h6 mb-0 fw-bold text-navy">Security &amp; Notification Settings</h2></div>
            <div class="card-body small">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_settings">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">In-System Notifications</label>
                        <select class="form-select form-select-sm" name="in_system_notifications_enabled">
                            <option value="1" <?= ($settings['in_system_notifications_enabled'] ?? '1') === '1' ? 'selected' : '' ?>>Enabled (Required)</option>
                            <option value="0" <?= ($settings['in_system_notifications_enabled'] ?? '1') === '0' ? 'selected' : '' ?>>Disabled</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Supporting Evidence File Uploads</label>
                        <select class="form-select form-select-sm" name="evidence_uploads_enabled">
                            <option value="1" <?= ($settings['evidence_uploads_enabled'] ?? '1') === '1' ? 'selected' : '' ?>>Enabled (JPG/PNG/PDF, max 5MB)</option>
                            <option value="0" <?= ($settings['evidence_uploads_enabled'] ?? '1') === '0' ? 'selected' : '' ?>>Disabled</option>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Max Failed Logins</label>
                            <input type="number" min="3" max="10" class="form-control form-control-sm" name="max_login_attempts" value="<?= e($settings['max_login_attempts'] ?? '5') ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Lockout Window (Minutes)</label>
                            <input type="number" min="5" max="60" class="form-control form-control-sm" name="lockout_minutes" value="<?= e($settings['lockout_minutes'] ?? '15') ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-navy btn-sm">Save Settings</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3"><h2 class="h6 mb-0 fw-bold text-navy">Departments / Colleges</h2></div>
            <div class="card-body small">
                <ul class="list-group list-group-flush mb-3">
                    <?php foreach ($departments as $d): ?>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <span><strong><?= e($d['code']) ?></strong> — <?= e($d['name']) ?></span>
                            <div class="d-flex align-items-center gap-2">
                                <?= status_badge($d['is_active'] ? 'active' : 'inactive') ?>
                                <form method="post" class="m-0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_department">
                                    <input type="hidden" name="department_id" value="<?= (int) $d['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2"><?= $d['is_active'] ? 'Disable' : 'Enable' ?></button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <form method="post" class="row g-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_department">
                    <div class="col-4"><input type="text" class="form-control form-control-sm" name="code" placeholder="Code (e.g. SET)" required></div>
                    <div class="col-6"><input type="text" class="form-control form-control-sm" name="name" placeholder="Department Full Name" required></div>
                    <div class="col-2"><button type="submit" class="btn btn-outline-navy btn-sm w-100">Add</button></div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
