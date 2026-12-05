<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

$existing = current_user();
if ($existing !== null) {
    redirect(role_dashboard_path($existing['role']));
}

$error = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');

    if (!is_valid_csrf()) {
        http_response_code(403);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $error = 'Your session expired or the page was outdated. Please try signing in again.';
    } else {
        [$ok, $msg] = attempt_login($identifier, $password);
        if ($ok) {
            $u = current_user();
            redirect(role_dashboard_path($u['role']));
        }
        $error = $msg;
    }
}

$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="portal-login-body">
    <!-- Top JHCSC Institutional Header -->
    <header class="jhcsc-banner py-2 px-3">
        <div class="container d-flex align-items-center justify-content-between gap-3" style="max-width: 1220px;">
            <div class="d-flex align-items-center gap-3">
                <img src="<?= e(url('assets/images/jhcsc-logo.png')) ?>" alt="JHCSC Official Seal" class="portal-header-seal">
                <div>
                    <div class="font-serif fs-5 fw-bold lh-sm" style="letter-spacing: 0.08em;">J.H. CERILLES STATE COLLEGE</div>
                    <div class="small" style="color: #cfe4d3;">Violation Alert &amp; Campus Safety Portal &middot; Zamboanga del Sur</div>
                </div>
            </div>
            <div class="d-none d-md-block small fst-italic" style="color: #d7ebd9;">
                Stronger &amp; Bolder <span style="color: #ff8a80; font-style: normal; font-weight: 700;">JHCSC</span> for Quality Tertiary Education
            </div>
        </div>
    </header>

    <!-- Main 2-Column Portal Layout -->
    <main class="flex-grow-1 d-flex align-items-center py-3">
        <div class="container" style="max-width: 1220px;">
            <div class="row g-4 align-items-center">
                <!-- Left Column: Awareness & Help Slider -->
                <div class="col-lg-8">
                    <div id="campusCarousel" class="carousel slide portal-carousel shadow-sm" data-bs-ride="carousel" data-bs-interval="6000">
                        <div class="carousel-indicators">
                            <button type="button" data-bs-target="#campusCarousel" data-bs-slide-to="0" class="active" aria-current="true" aria-label="Anti-Violence Awareness"></button>
                            <button type="button" data-bs-target="#campusCarousel" data-bs-slide-to="1" aria-label="How to Find Help"></button>
                            <button type="button" data-bs-target="#campusCarousel" data-bs-slide-to="2" aria-label="DSA Support"></button>
                        </div>

                        <div class="carousel-inner">
                            <div class="carousel-item active">
                                <img src="<?= e(url('assets/images/slide-1-safe-campus.jpg')) ?>" class="d-block w-100 portal-slide-img" alt="Stand Against Campus Violence">
                                <div class="portal-slide-overlay">
                                    <div class="portal-caption-card">
                                        <span class="portal-slide-kicker"><i class="bi bi-shield-check"></i> Campus Safety &amp; Anti-Violence</span>
                                        <h2 class="h5 fw-bold mb-1">Stand Against Violence, Bullying &amp; Harassment</h2>
                                        <p class="small mb-0" style="color: #e2f1e5;">Every JHCSC student deserves a safe, respectful campus. Report physical altercations, threats, bullying, or harassment immediately — speaking up protects our community.</p>
                                    </div>
                                </div>
                            </div>

                            <div class="carousel-item">
                                <img src="<?= e(url('assets/images/slide-2-how-to-report.jpg')) ?>" class="d-block w-100 portal-slide-img" alt="How to Find Help Using This System">
                                <div class="portal-slide-overlay">
                                    <div class="portal-caption-card">
                                        <span class="portal-slide-kicker"><i class="bi bi-life-preserver"></i> How to Find Help Using This System</span>
                                        <h2 class="h5 fw-bold mb-1">3 Simple Steps to Report &amp; Get Immediate Action</h2>
                                        <div class="portal-step-pills">
                                            <span class="portal-step-pill"><strong>1. Report</strong> via Faculty or Security</span>
                                            <span class="portal-step-pill"><strong>2. Verify</strong> by DSA Office</span>
                                            <span class="portal-step-pill"><strong>3. Alert</strong> sent to Concerned Dean</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="carousel-item">
                                <img src="<?= e(url('assets/images/slide-3-dsa-support.jpg')) ?>" class="d-block w-100 portal-slide-img" alt="Confidential DSA Support">
                                <div class="portal-slide-overlay">
                                    <div class="portal-caption-card">
                                        <span class="portal-slide-kicker"><i class="bi bi-lock-fill"></i> Confidential Student Support</span>
                                        <h2 class="h5 fw-bold mb-1">Protected Records, Verified Action, Real Help</h2>
                                        <p class="small mb-0" style="color: #e2f1e5;">All reports are protected by strict role-based access, encrypted student contact records, and immutable audit trails. Visit the DSA Office or any campus personnel anytime you need help.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button class="carousel-control-prev" type="button" data-bs-target="#campusCarousel" data-bs-slide="prev">
                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Previous</span>
                        </button>
                        <button class="carousel-control-next" type="button" data-bs-target="#campusCarousel" data-bs-slide="next">
                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                            <span class="visually-hidden">Next</span>
                        </button>
                    </div>
                </div>

                <!-- Right Column: Login Card + Contact & Help Card -->
                <div class="col-lg-4 d-flex flex-column gap-3">
                    <!-- Login Panel -->
                    <div class="card portal-panel">
                        <div class="card-header portal-panel-header">
                            <i class="bi bi-shield-lock-fill text-success"></i>
                            <span>JHCSC Violation Alert Login</span>
                        </div>
                        <div class="card-body p-3 p-md-4">
                            <?php foreach ($flashes as $f): ?>
                                <div class="alert alert-<?= e($f['type']) ?> py-2 small mb-2"><?= e($f['message']) ?></div>
                            <?php endforeach; ?>

                            <?php if ($error !== ''): ?>
                                <div class="alert alert-danger py-2 small mb-2" role="alert">
                                    <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
                                </div>
                            <?php endif; ?>

                            <form method="post" action="<?= e(url('auth/login.php')) ?>" autocomplete="off" novalidate>
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label for="identifier" class="form-label small fw-semibold text-navy mb-1">Username or ID</label>
                                    <div class="input-group input-group-sm portal-input-group">
                                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                                        <input type="text" class="form-control" id="identifier" name="identifier" placeholder="Enter username or email" value="<?= e($identifier) ?>" required autofocus>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="password" class="form-label small fw-semibold text-navy mb-1">Password</label>
                                    <div class="input-group input-group-sm portal-input-group">
                                        <span class="input-group-text"><i class="bi bi-key"></i></span>
                                        <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" required>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center justify-content-between gap-2 pt-1">
                                    <a href="<?= e(url('auth/register.php')) ?>" class="small text-navy fw-semibold text-decoration-none">
                                        <i class="bi bi-person-plus me-1"></i>Register Account
                                    </a>
                                    <button type="submit" class="btn btn-navy btn-sm px-4">
                                        <i class="bi bi-box-arrow-in-right me-1"></i>LOGIN
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Contact & Help Information Panel -->
                    <div class="card portal-panel flex-grow-1">
                        <div class="card-header portal-panel-header">
                            <i class="bi bi-headset text-success"></i>
                            <span>Contact &amp; Help Information</span>
                        </div>
                        <ul class="list-group list-group-flush small portal-contact-list">
                            <li class="list-group-item">
                                <span class="contact-icon-badge"><i class="bi bi-person-badge"></i></span>
                                <div>
                                    <div class="fw-bold text-navy lh-sm">Account Registration &amp; Approval (DSA)</div>
                                    <div class="text-muted">Register online with a valid ID; accounts activate after DSA approval</div>
                                </div>
                            </li>
                            <li class="list-group-item">
                                <span class="contact-icon-badge"><i class="bi bi-shield-check"></i></span>
                                <div>
                                    <div class="fw-bold text-navy lh-sm">DSA Office</div>
                                    <div class="text-muted">Student Affairs &amp; Services Building</div>
                                </div>
                            </li>
                            <li class="list-group-item">
                                <span class="contact-icon-badge"><i class="bi bi-telephone"></i></span>
                                <div>
                                    <div class="fw-bold text-navy lh-sm">Campus Help Desk</div>
                                    <div class="text-muted">Report to any Faculty or Security Guard on duty</div>
                                </div>
                            </li>
                            <li class="list-group-item">
                                <span class="contact-icon-badge"><i class="bi bi-envelope"></i></span>
                                <div>
                                    <div class="fw-bold text-navy lh-sm">Email Support</div>
                                    <div class="text-muted">support@jhcsc.edu.ph</div>
                                </div>
                            </li>
                            <li class="list-group-item">
                                <span class="contact-icon-badge"><i class="bi bi-geo-alt"></i></span>
                                <div>
                                    <div class="fw-bold text-navy lh-sm">Postal Address</div>
                                    <div class="text-muted">National Highway, Brgy. Mati, San Miguel, Zamboanga del Sur</div>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Bottom Copyright Bar -->
    <footer class="portal-footer text-center py-3 small">
        Copyright &copy; <?= date('Y') ?> <strong>J.H. Cerilles State College</strong> | All Rights Reserved
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
