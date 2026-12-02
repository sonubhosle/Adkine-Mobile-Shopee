        </main>
    </div>

    <?php require __DIR__ . '/language-script.php'; ?>
    <script>
        function syncDesktopSidebarIcon(isCollapsed) {
            const topBtn = document.getElementById('desktopSidebarToggle');
            if (topBtn) {
                const icon = topBtn.querySelector('i, svg');
                if (icon) {
                    icon.setAttribute('data-lucide', isCollapsed ? 'panel-left-open' : 'panel-left-close');
                }
                topBtn.setAttribute('title', isCollapsed ? 'Open Full Sidebar' : 'Close to Icons');
            }
            const innerBtn = document.getElementById('sidebarInnerToggle');
            if (innerBtn) {
                const innerIcon = innerBtn.querySelector('i, svg');
                if (innerIcon) {
                    innerIcon.setAttribute('data-lucide', isCollapsed ? 'chevrons-right' : 'chevrons-left');
                }
                innerBtn.setAttribute('title', isCollapsed ? 'Open Sidebar' : 'Close Sidebar');
            }
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function toggleSidebar() {
            const sidebar = document.getElementById('adminSidebar');
            const backdrop = document.getElementById('mobileSidebarBackdrop');
            if (!sidebar) return;

            if (window.innerWidth >= 1024) {
                toggleDesktopSidebar();
            } else {
                const isHidden = sidebar.classList.toggle('-translate-x-full');
                if (backdrop) backdrop.classList.toggle('hidden', isHidden);
            }
        }

        function toggleDesktopSidebar() {
            const sidebar = document.getElementById('adminSidebar');
            if (!sidebar) return;
            const collapsed = sidebar.classList.toggle('sidebar-collapsed');
            try { localStorage.setItem('adminSidebarCollapsed', collapsed ? '1' : '0'); } catch (e) {}
            syncDesktopSidebarIcon(collapsed);
        }

        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('adminSidebar');
            try {
                if (sidebar && window.innerWidth >= 1024 && localStorage.getItem('adminSidebarCollapsed') === '1') {
                    sidebar.classList.add('sidebar-collapsed');
                    syncDesktopSidebarIcon(true);
                }
            } catch (e) {}
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
    </script>
</body>
</html>

