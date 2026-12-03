<?php
declare(strict_types=1);

$role = $currentUser['role'] ?? '';
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$navActive = static fn(string $needle): string => str_contains($currentPath, $needle) ? 'active' : '';
?>
<aside id="appSidebar" class="app-sidebar">
    <div class="sidebar-brand">
        <img src="<?= e(url('assets/images/jhcsc-logo.png')) ?>" alt="JHCSC Seal" class="sidebar-seal">
        <div>
            <div class="fw-bold small lh-sm font-serif">J.H. CERILLES</div>
            <div style="font-size: 0.7rem; color: #a7d7b0;">Violation Alert System</div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="sidebar-section-label">Main</div>
        <a class="sidebar-link <?= $navActive('/dashboard.php') ?>" href="<?= e(url(role_dashboard_path($role))) ?>">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>

        <?php if ($role === 'admin_dsa'): ?>
            <div class="sidebar-section-label">Discipline Operations</div>
            <a class="sidebar-link <?= $navActive('/modules/verification/') ?>" href="<?= e(url('modules/verification/index.php')) ?>">
                <i class="bi bi-check2-square"></i> Pending Verification
            </a>
            <a class="sidebar-link <?= $navActive('/modules/violations/') ?>" href="<?= e(url('modules/violations/index.php')) ?>">
                <i class="bi bi-folder2-open"></i> Violation Records
            </a>
            <a class="sidebar-link <?= $navActive('/modules/students/') ?>" href="<?= e(url('modules/students/index.php')) ?>">
                <i class="bi bi-people"></i> Students
            </a>
            <a class="sidebar-link <?= $navActive('/modules/notifications/') ?>" href="<?= e(url('modules/notifications/index.php')) ?>">
                <i class="bi bi-bell"></i> Notifications Log
            </a>
            <a class="sidebar-link <?= $navActive('/modules/reports/') ?>" href="<?= e(url('modules/reports/index.php')) ?>">
                <i class="bi bi-bar-chart"></i> Reports &amp; Analytics
            </a>

            <div class="sidebar-section-label">System Administration</div>
            <?php
            $pendingUsersCount = 0;
            try {
                $pendingUsersCount = (int) get_db()->query('SELECT COUNT(*) FROM users WHERE status = "pending"')->fetchColumn();
            } catch (Throwable $e) {
                $pendingUsersCount = 0;
            }
            ?>
            <a class="sidebar-link <?= $navActive('/admin/users.php') ?>" href="<?= e(url('admin/users.php')) ?>">
                <i class="bi bi-person-gear"></i> Users &amp; Roles
                <?php if ($pendingUsersCount > 0): ?>
                    <span class="badge bg-warning text-dark ms-auto"><?= $pendingUsersCount ?></span>
                <?php endif; ?>
            </a>
            <a class="sidebar-link <?= $navActive('/admin/audit_logs.php') ?>" href="<?= e(url('admin/audit_logs.php')) ?>">
                <i class="bi bi-journal-text"></i> Audit Logs
            </a>
            <a class="sidebar-link <?= $navActive('/admin/backups.php') ?>" href="<?= e(url('admin/backups.php')) ?>">
                <i class="bi bi-database-down"></i> Backup &amp; Recovery
            </a>
        <?php elseif (in_array($role, ['faculty_staff', 'security'], true)): ?>
            <div class="sidebar-section-label">Reporting</div>
            <a class="sidebar-link <?= $navActive('/modules/violations/create.php') ?>" href="<?= e(url('modules/violations/create.php')) ?>">
                <i class="bi bi-plus-circle"></i> Submit Report
            </a>
            <a class="sidebar-link <?= $navActive('/modules/violations/index.php') ?>" href="<?= e(url('modules/violations/index.php')) ?>">
                <i class="bi bi-list-check"></i> My Submissions
            </a>
        <?php elseif ($role === 'dean'): ?>
            <div class="sidebar-section-label">Department Oversight</div>
            <a class="sidebar-link <?= $navActive('/modules/notifications/') ?>" href="<?= e(url('modules/notifications/index.php')) ?>">
                <i class="bi bi-bell"></i> Notifications
                <span id="sidebarNotifBadge" class="badge bg-danger ms-auto <?= ($unreadNotifCount ?? 0) > 0 ? '' : 'd-none' ?>"><?= (int) ($unreadNotifCount ?? 0) ?></span>
            </a>
            <a class="sidebar-link <?= $navActive('/modules/violations/') ?>" href="<?= e(url('modules/violations/index.php')) ?>">
                <i class="bi bi-folder2-open"></i> Verified Violations
            </a>
            <a class="sidebar-link <?= $navActive('/modules/reports/') ?>" href="<?= e(url('modules/reports/index.php')) ?>">
                <i class="bi bi-bar-chart"></i> Department Analytics
            </a>
        <?php elseif ($role === 'student'): ?>
            <!-- Student portal content is shown directly on Dashboard -->
        <?php endif; ?>

        <?php if (in_array($role, ['admin_dsa', 'faculty_staff', 'security', 'dean'], true)): ?>
            <div class="sidebar-section-label">Communication</div>
            <a class="sidebar-link <?= $navActive('/modules/messages/') ?>" href="<?= e(url('modules/messages/index.php')) ?>">
                <i class="bi bi-chat-left-text"></i> Messages
                <span id="liveMsgBadge" class="badge bg-danger ms-auto <?= ($unreadMsgCount ?? 0) > 0 ? '' : 'd-none' ?>"><?= (int) ($unreadMsgCount ?? 0) ?></span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="m-0">
            <?= csrf_field() ?>
            <button type="submit" class="sidebar-logout-btn w-100">
                <i class="bi bi-box-arrow-right"></i>
                <span>Sign Out</span>
            </button>
        </form>
    </div>
</aside>
