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

    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('submit', function (e) {
            const msg = el.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            if (!window.confirm(msg)) {
                e.preventDefault();
            }
        });
    });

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
        const poll = () => {
            if (!navigator.onLine) return;
            fetch(pollUrl, { credentials: 'same-origin' })
                .then((r) => (r.ok ? r.json() : null))
                .then((data) => {
                    if (!data) return;
                    const alertBadge = document.getElementById('liveAlertBadge');
                    if (alertBadge) {
                        alertBadge.textContent = String(data.alerts || 0);
                        alertBadge.classList.toggle('d-none', !(data.alerts > 0));
                    }
                    const msgBadge = document.getElementById('liveMsgBadge');
                    if (msgBadge) {
                        msgBadge.textContent = String(data.messages || 0);
                        msgBadge.classList.toggle('d-none', !(data.messages > 0));
                    }
                })
                .catch(() => {});
        };
        setInterval(poll, 10000);
    }
});
