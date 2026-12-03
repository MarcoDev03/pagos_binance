document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('adminSidebar');
    const main = document.getElementById('adminMain');
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    const mobileToggleBtn = document.getElementById('mobileSidebarToggleBtn');
    const backdrop = document.getElementById('sidebarBackdrop');

    const STORAGE_KEY = 'bn_admin_sidebar_collapsed';

    if (sidebar && main && localStorage.getItem(STORAGE_KEY) === '1' && window.innerWidth >= 992) {
        sidebar.classList.add('collapsed');
        main.classList.add('sidebar-collapsed');
    }

    if (toggleBtn && sidebar && main) {
        toggleBtn.addEventListener('click', () => {
            if (window.innerWidth < 992) {
                sidebar.classList.toggle('mobile-open');
                backdrop?.classList.toggle('show');
                return;
            }
            const collapsed = sidebar.classList.toggle('collapsed');
            main.classList.toggle('sidebar-collapsed', collapsed);
            localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
        });
    }

    if (mobileToggleBtn && sidebar) {
        mobileToggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('mobile-open');
            backdrop?.classList.toggle('show');
        });
    }

    backdrop?.addEventListener('click', () => {
        sidebar?.classList.remove('mobile-open');
        backdrop.classList.remove('show');
    });
});
