<?php
declare(strict_types=1);
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied - <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="portal-login-body">
    <header class="jhcsc-banner py-2 px-3">
        <div class="container d-flex align-items-center gap-3" style="max-width: 1220px;">
            <img src="<?= e(url('assets/images/jhcsc-logo.png')) ?>" alt="JHCSC Official Seal" class="portal-header-seal">
            <div>
                <div class="font-serif fs-5 fw-bold lh-sm" style="letter-spacing: 0.08em;">J.H. CERILLES STATE COLLEGE</div>
                <div class="small" style="color: #cfe4d3;">Violation Alert &amp; Campus Safety Portal</div>
            </div>
        </div>
    </header>
    <div class="flex-grow-1 d-flex align-items-center justify-content-center p-3">
        <div class="card portal-panel p-4 text-center" style="max-width: 440px;">
            <h1 class="h4 text-navy fw-bold mb-2">403 — Access Denied</h1>
            <p class="text-muted small mb-4">You do not have permission to view this page or perform this action.</p>
            <?php if ($user): ?>
                <a href="<?= e(url(role_dashboard_path($user['role']))) ?>" class="btn btn-navy btn-sm">Return to Dashboard</a>
            <?php else: ?>
                <a href="<?= e(url('auth/login.php')) ?>" class="btn btn-navy btn-sm">Go to Login</a>
            <?php endif; ?>
        </div>
    </div>
    <footer class="portal-footer text-center py-3 small">
        Copyright &copy; <?= date('Y') ?> <strong>J.H. Cerilles State College</strong> | All Rights Reserved
    </footer>
</body>
</html>
