document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    if (toggleBtn && sidebar && backdrop) {
        const closeMenu = () => {
            sidebar.classList.remove('open');
            backdrop.classList.remove('show');
        };
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            backdrop.classList.toggle('show');
        });
        backdrop.addEventListener('click', closeMenu);
    }

    const confirmModalEl = document.getElementById('appConfirmModal');
    const confirmMsgEl = document.getElementById('appConfirmModalMessage');
    const confirmOkBtn = document.getElementById('appConfirmModalOk');
    let pendingConfirmAction = null;

    if (confirmModalEl && confirmOkBtn && typeof bootstrap !== 'undefined') {
        const confirmModal = new bootstrap.Modal(confirmModalEl);

        confirmOkBtn.addEventListener('click', function () {
            const action = pendingConfirmAction;
            pendingConfirmAction = null;
            confirmModal.hide();
            if (typeof action === 'function') {
                action();
            }
        });

        confirmModalEl.addEventListener('hidden.bs.modal', function () {
            pendingConfirmAction = null;
        });

        document.querySelectorAll('form[data-confirm]').forEach((form) => {
            form.addEventListener('submit', function (e) {
                if (form.dataset.confirmed === '1') {
                    delete form.dataset.confirmed;
                    return;
                }
                e.preventDefault();
                const submitter = e.submitter || null;
                const msg = (submitter && submitter.getAttribute('data-confirm'))
                    || form.getAttribute('data-confirm')
                    || 'Are you sure you want to proceed?';
                if (confirmMsgEl) {
                    confirmMsgEl.textContent = msg;
                }

                // Style confirm button to match destructive / approve actions when obvious
                confirmOkBtn.className = 'btn btn-sm btn-navy';
                const btnText = submitter ? submitter.textContent.trim() : '';
                if (submitter && (submitter.classList.contains('btn-danger') || submitter.classList.contains('btn-outline-danger'))) {
                    confirmOkBtn.className = 'btn btn-sm btn-danger';
                } else if (submitter && (submitter.classList.contains('btn-success') || submitter.classList.contains('btn-outline-success'))) {
                    confirmOkBtn.className = 'btn btn-sm btn-success';
                }
                confirmOkBtn.textContent = btnText || 'Confirm';

                pendingConfirmAction = function () {
                    form.dataset.confirmed = '1';
                    if (submitter && typeof form.requestSubmit === 'function') {
                        form.requestSubmit(submitter);
                    } else {
                        if (submitter && submitter.name) {
                            const hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = submitter.name;
                            hidden.value = submitter.value || '';
                            form.appendChild(hidden);
                        }
                        form.submit();
                    }
                };
                confirmModal.show();
            });
        });
    }

    // Connectivity / outage banner (addresses Internet Dependency gap)
    const banner = document.getElementById('offlineBanner');
    const syncOnline = () => {
        if (banner) {
            banner.classList.toggle('d-none', navigator.onLine);
        }
    };
    window.addEventListener('online', syncOnline);
    window.addEventListener('offline', syncOnline);
    syncOnline();

    // Real-time alert & message badge polling (every 10 seconds)
    const pollUrl = document.body.getAttribute('data-poll-url');
    if (pollUrl) {
        let pollTimer = null;
        const poll = () => {
            if (!navigator.onLine) return;
            fetch(pollUrl, { credentials: 'same-origin' })
                .then((r) => {
                    if (r.status === 401 && pollTimer !== null) {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        return null;
                    }
                    return r.ok ? r.json() : null;
                })
                .then((data) => {
                    if (!data) return;
                    const alertBadge = document.getElementById('liveAlertBadge');
                    if (alertBadge) {
                        alertBadge.textContent = String(data.alerts || 0);
                        alertBadge.classList.toggle('d-none', !(data.alerts > 0));
                    }
                    const sidebarNotifBadge = document.getElementById('sidebarNotifBadge');
                    if (sidebarNotifBadge) {
                        sidebarNotifBadge.textContent = String(data.alerts || 0);
                        sidebarNotifBadge.classList.toggle('d-none', !(data.alerts > 0));
                    }
                    const msgBadge = document.getElementById('liveMsgBadge');
                    if (msgBadge) {
                        msgBadge.textContent = String(data.messages || 0);
                        msgBadge.classList.toggle('d-none', !(data.messages > 0));
                    }
                })
                .catch(() => {});
        };
        pollTimer = setInterval(poll, 10000);
    }
});
