        </main>
        <footer class="app-footer px-4 py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><strong>J.H. Cerilles State College</strong> &middot; <?= e(APP_NAME) ?></span>
            <span>&copy; <?= date('Y') ?> Student Discipline Affairs | All Rights Reserved</span>
        </footer>
    </div>
</div>

<!-- Profile Change Password Modal (Available from Top-Right Profile Menu on Every Page) -->
<div class="modal fade" id="changePasswordModal" tabindex="-1" aria-labelledby="changePasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header card-header py-3">
                <h2 class="modal-title h6 fw-bold text-navy mb-0" id="changePasswordModalLabel">
                    <i class="bi bi-key me-1"></i> Change Account Password
                </h2>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="<?= e(url('auth/change_password.php')) ?>" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                <div class="modal-body small">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="modal_current_password">Current Password</label>
                        <input type="password" class="form-control form-control-sm" id="modal_current_password" name="current_password" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="modal_new_password">New Password</label>
                        <input type="password" class="form-control form-control-sm" id="modal_new_password" name="new_password" required>
                        <div class="form-text">Min 10 characters: uppercase, lowercase, number, and symbol.</div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold" for="modal_confirm_password">Confirm New Password</label>
                        <input type="password" class="form-control form-control-sm" id="modal_confirm_password" name="confirm_password" required>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-navy">Update Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Global Custom Confirmation Modal (Replaces native browser confirm dialogs) -->
<div class="modal fade" id="appConfirmModal" tabindex="-1" aria-labelledby="appConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-header card-header py-3">
                <h2 class="modal-title h6 fw-bold text-navy mb-0" id="appConfirmModalLabel">
                    <i class="bi bi-question-circle me-1"></i> Confirm Action
                </h2>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body py-3">
                <p class="mb-0" id="appConfirmModalMessage">Are you sure you want to proceed?</p>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-navy" id="appConfirmModalOk">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= @filemtime(dirname(__DIR__) . '/assets/js/app.js') ?: 1 ?>"></script>
</body>
</html>
