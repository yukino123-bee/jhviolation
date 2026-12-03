<?php
declare(strict_types=1);

require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/csrf.php';

$currentUser = $user ?? require_login();
$pageTitle = $pageTitle ?? 'Dashboard';
$flashes = get_flashes();

$unreadNotifCount = 0;
if ($currentUser['role'] === 'dean') {
    $stmtN = get_db()->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_user_id = :uid AND status = "unread"');
    $stmtN->execute([':uid' => $currentUser['id']]);
    $unreadNotifCount = (int) $stmtN->fetchColumn();
}
$unreadMsgCount = 0;
if (in_array($currentUser['role'], ['admin_dsa', 'faculty_staff', 'security', 'dean'], true)) {
    try {
        $stmtM = get_db()->prepare('SELECT COUNT(*) FROM messages WHERE receiver_id = :uid AND read_at IS NULL');
        $stmtM->execute([':uid' => $currentUser['id']]);
        $unreadMsgCount = (int) $stmtM->fetchColumn();
    } catch (Throwable $e) {
        $unreadMsgCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body data-poll-url="<?= e(url('modules/notifications/poll.php')) ?>">
<div id="offlineBanner" class="d-none bg-danger text-white text-center small py-1 px-2">
    <i class="bi bi-wifi-off me-1"></i> Connection lost — please wait for connectivity before submitting forms.
</div>
<div class="app-wrapper">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div id="sidebarBackdrop" class="sidebar-backdrop"></div>
    <div class="app-main">
        <div class="app-utility-bar d-flex justify-content-between align-items-center">
            <span><?= date('F d, Y') ?> &middot; J.H. Cerilles State College, Zamboanga del Sur</span>
            <span class="d-none d-md-inline">Student Discipline Affairs &middot; Violation Alert System</span>
        </div>
        <header class="app-topbar d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <button type="button" id="sidebarToggle" class="btn btn-sm btn-outline-secondary d-lg-none" aria-label="Toggle Menu">
                    <i class="bi bi-list"></i>
                </button>
                <h1 class="h6 mb-0 fw-bold text-navy"><?= e($pageTitle) ?></h1>
            </div>
            <div class="d-flex align-items-center gap-3">
                <?php if ($currentUser['role'] === 'dean'): ?>
                    <a href="<?= e(url('modules/notifications/index.php')) ?>" class="btn btn-sm btn-outline-navy position-relative" title="Verified Violation Alerts">
                        <i class="bi bi-bell"></i>
                        <span id="liveAlertBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $unreadNotifCount > 0 ? '' : 'd-none' ?>"><?= $unreadNotifCount ?></span>
                    </a>
                <?php elseif ($currentUser['role'] === 'admin_dsa'): ?>
                    <a href="<?= e(url('modules/verification/index.php')) ?>" class="btn btn-sm btn-outline-navy position-relative" title="Pending DSA Verification">
                        <i class="bi bi-bell"></i>
                        <?php $dsaPend = (int) get_db()->query('SELECT COUNT(*) FROM violation_reports WHERE status = "pending_verification" AND is_archived = 0')->fetchColumn(); ?>
                        <span id="liveAlertBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $dsaPend > 0 ? '' : 'd-none' ?>"><?= $dsaPend ?></span>
                    </a>
                <?php endif; ?>
                <?php
                    $nameParts = preg_split('/\s+/', trim((string) $currentUser['full_name']));
                    $initials = strtoupper(substr($nameParts[0] ?? 'U', 0, 1) . substr($nameParts[1] ?? '', 0, 1));
                ?>
                <div class="dropdown">
                    <button type="button" class="btn btn-link text-decoration-none p-0 d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false">
                        <div class="text-end d-none d-sm-block lh-sm">
                            <div class="small fw-bold text-navy"><?= e($currentUser['full_name']) ?></div>
                            <div class="topbar-role-text"><?= e(strtoupper(str_replace('_', ' · ', $currentUser['role']))) ?></div>
                        </div>
                        <span class="user-avatar-chip"><?= e($initials) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border small mt-2" style="min-width: 230px;">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-bold text-navy"><?= e($currentUser['full_name']) ?></div>
                            <div class="text-muted" style="font-size: 0.78rem;"><?= e($currentUser['username']) ?> &middot; <?= e($currentUser['email']) ?></div>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item py-2" data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                                <i class="bi bi-key me-2 text-navy"></i>Change Password
                            </button>
                        </li>
                        <?php if ($currentUser['role'] === 'admin_dsa'): ?>
                            <li>
                                <a class="dropdown-item py-2" href="<?= e(url('admin/settings.php')) ?>">
                                    <i class="bi bi-sliders me-2 text-navy"></i>System Settings
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </header>
        <main class="app-content">
            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show py-2 small" role="alert">
                    <?= e($f['message']) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>
