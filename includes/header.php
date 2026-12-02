<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Base URL handling
if (!defined('BASE_URL')) {
    $isProduction = (getenv('APP_ENV') === 'production' || (getenv('RAILWAY_ENVIRONMENT') !== false && getenv('RAILWAY_ENVIRONMENT') !== ''));
    if ($isProduction) {
        define('BASE_URL', '');
    } else {
        $folderName = basename(dirname(__DIR__)); // Go up one level from includes/
        define('BASE_URL', '/' . rawurlencode($folderName)); // No trailing slash
    }
}
?>
<?php
// Enforce Module Access Control
if (isset($_SESSION['user_id']) && function_exists('canAccessModule')) {
    $current_uri = $_SERVER['REQUEST_URI'];
    // Parse URL to find module name
    // Matches /modules/{module_name}/
    if (preg_match('/\/modules\/([a-zA-Z0-9_-]+)\//', $current_uri, $matches)) {
        $module = $matches[1];

        // Special case: Settings (Admin only, not in permissions list)
        if ($module === 'settings') {
            if ($_SESSION['role'] !== 'admin') {
                header("Location: " . BASE_URL);
                exit;
            }
        }
        // Special case: Supervisor Approval (Admin/Supervisor role only, not in per-user module list)
        elseif ($module === 'supervisor_approval') {
            if (!in_array($_SESSION['role'] ?? '', ['admin', 'supervisor'])) {
                header("Location: " . BASE_URL);
                exit;
            }
        }
        // Special case: Trash (admin and editor can access)
        elseif ($module === 'trash') {
            if (!in_array($_SESSION['role'] ?? '', ['admin', 'editor'])) {
                header("Location: " . BASE_URL);
                exit;
            }
        }
        // IP Address sub-modules inherit 'ips' permission
        elseif (in_array($module, ['ips_dhcp', 'ips_outsourced', 'ips_jasmc_st', 'ips_jasmc_vt', 'ips_doh_jbl_cmc'])) {
            if (!canAccessModule('ips')) {
                header("Location: " . BASE_URL);
                exit;
            }
        }
        // Standard modules
        elseif (!canAccessModule($module)) {
            header("Location: " . BASE_URL);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="dark">

<head>
    <!-- CRITICAL: Apply theme & block transitions BEFORE any CSS renders to prevent FOUC -->
    <script>
        (function () {
            try {
                var t = localStorage.getItem('theme') || 'dark';
                if (t === 'light') document.documentElement.classList.remove('dark');
                else document.documentElement.classList.add('dark');
            } catch (e) {}
            document.documentElement.classList.add('no-transition');
        })();
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= isset($page_title) ? $page_title . ' - ' : '' ?>HSNM
    </title>
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/favicon.svg">

    <!-- Tailwind CSS (Offline / Local Intranet) -->
    <script src="<?= BASE_URL ?>/assets/js/tailwind.js"></script>

    <!-- Local Fonts (Inter & Material Symbols Outlined) -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/fonts.css">

    <!-- Custom Config -->
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        // Legacy aliases (mapped to new palette for smooth compatibility)
                        primary: '#10B981',
                        'primary-hover': '#059669',
                        'background-dark': '#0D141E',
                        'background-light': '#151C26',
                        'border-dark': '#3C4A42',
                        // HSNM Design System Tokens
                        'light-primary': '#006C49',
                        'light-on-primary': '#FFFFFF',
                        'light-primary-container': '#10B981',
                        'light-on-primary-container': '#00422B',
                        'light-secondary': '#376850',
                        'light-on-secondary': '#FFFFFF',
                        'light-secondary-container': '#B7EBCE',
                        'light-on-secondary-container': '#3C6C54',
                        'light-tertiary': '#A43A3A',
                        'light-on-tertiary': '#FFFFFF',
                        'light-tertiary-container': '#FC7C78',
                        'light-on-tertiary-container': '#711419',
                        'light-error': '#BA1A1A',
                        'light-on-error': '#FFFFFF',
                        'light-error-container': '#FFDAD6',
                        'light-on-error-container': '#93000A',
                        'light-background': '#F8F9FF',
                        'light-on-background': '#151C26',
                        'light-surface': '#F8F9FF',
                        'light-surface-dim': '#D4DAE8',
                        'light-surface-bright': '#F8F9FF',
                        'light-surface-container-lowest': '#FFFFFF',
                        'light-surface-container-low': '#EFF4FF',
                        'light-surface-container': '#E7EEFD',
                        'light-surface-container-high': '#E2E8F7',
                        'light-surface-container-highest': '#DCE3F1',
                        'light-on-surface': '#151C26',
                        'light-surface-variant': '#D7E6DB',
                        'light-on-surface-variant': '#3C4A42',
                        'light-outline': '#6C7A71',
                        'light-outline-variant': '#BBCABF',
                        'light-inverse-surface': '#2A313C',
                        'light-inverse-on-surface': '#EBF1FF',
                        'light-inverse-primary': '#4EDEA3',
                        'dark-primary': '#4EDEA3',
                        'dark-on-primary': '#003824',
                        'dark-primary-container': '#10B981',
                        'dark-on-primary-container': '#00422B',
                        'dark-secondary': '#9ED2B5',
                        'dark-on-secondary': '#013824',
                        'dark-secondary-container': '#21523C',
                        'dark-on-secondary-container': '#91C4A8',
                        'dark-tertiary': '#FFB3AF',
                        'dark-on-tertiary': '#650911',
                        'dark-tertiary-container': '#FC7C78',
                        'dark-on-tertiary-container': '#711419',
                        'dark-error': '#FFB4AB',
                        'dark-on-error': '#690005',
                        'dark-error-container': '#93000A',
                        'dark-on-error-container': '#FFDAD6',
                        'dark-background': '#0D141E',
                        'dark-on-background': '#DCE3F1',
                        'dark-surface': '#0D141E',
                        'dark-surface-dim': '#0D141E',
                        'dark-surface-bright': '#333A45',
                        'dark-surface-container-lowest': '#080F18',
                        'dark-surface-container-low': '#151C26',
                        'dark-surface-container': '#19202A',
                        'dark-surface-container-high': '#232A35',
                        'dark-surface-container-highest': '#2E3540',
                        'dark-on-surface': '#DCE3F1',
                        'dark-surface-variant': '#3C4A42',
                        'dark-on-surface-variant': '#BBCABF',
                        'dark-outline': '#86948A',
                        'dark-outline-variant': '#3C4A42',
                        'dark-inverse-surface': '#DCE3F1',
                        'dark-inverse-on-surface': '#2A313C',
                        'dark-inverse-primary': '#006C49',
                    },
                    borderRadius: {
                        'sm': '4px',
                        'DEFAULT': '8px',
                        'md': '12px',
                        'lg': '16px',
                        'xl': '24px',
                        'full': '9999px',
                    },
                    spacing: {
                        'gutter-xs': '4px',
                        'gutter-sm': '8px',
                        'gutter-md': '16px',
                        'gutter-lg': '24px',
                        'gutter-xl': '32px',
                        'section': '40px',
                        'page-margin': '24px',
                    },
                    fontFamily: {
                        'sans': ['Inter', 'sans-serif'],
                        'display': ['Inter', 'sans-serif'],
                        'headline': ['Inter', 'sans-serif'],
                        'title': ['Inter', 'sans-serif'],
                        'body': ['Inter', 'sans-serif'],
                        'label': ['Inter', 'sans-serif'],
                        'mono': ['ui-monospace', 'SFMono-Regular', 'Menlo', 'Monaco', 'Consolas', 'monospace'],
                    },
                    fontSize: {
                        'display-lg': ['36px', { lineHeight: '44px', letterSpacing: '-0.5px', fontWeight: '700' }],
                        'display-lg-mobile': ['28px', { lineHeight: '36px', letterSpacing: '-0.25px', fontWeight: '700' }],
                        'headline-md': ['24px', { lineHeight: '32px', letterSpacing: '-0.2px', fontWeight: '600' }],
                        'title-md': ['18px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '600' }],
                        'title-sm': ['15px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '600' }],
                        'body-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
                        'body-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.1px', fontWeight: '400' }],
                        'label-lg': ['14px', { lineHeight: '20px', letterSpacing: '0.1px', fontWeight: '600' }],
                        'label-md': ['13px', { lineHeight: '18px', letterSpacing: '0.1px', fontWeight: '500' }],
                        'label-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '500' }],
                        'mono-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
                    },
                    transitionDuration: {
                        'state-change': '100ms',
                        'surface-enter': '200ms',
                        'surface-exit': '150ms',
                    },
                    transitionTimingFunction: {
                        'state-change': 'ease-out',
                        'surface-enter': 'cubic-bezier(0.2, 0, 0, 1)',
                        'surface-exit': 'cubic-bezier(0.3, 0, 1, 1)',
                    },
                }
            }
        }
    </script>
    <style>
        /* Smooth transitions for theme switching */
        *,
        *::before,
        *::after {
            transition: background-color 0.25s ease,
                color 0.25s ease,
                border-color 0.25s ease,
                box-shadow 0.25s ease;
        }

        /* Suppress ALL transitions on initial page load to prevent FOUC */
        html.no-transition *,
        html.no-transition *::before,
        html.no-transition *::after {
            transition: none !important;
            animation: none !important;
        }

        /* Immediate body background via CSS var — does NOT wait for Tailwind CDN */
        body {
            background-color: var(--bg-primary, #0D141E);
            font-family: 'Inter', sans-serif;
        }

        /* Light Mode Variables */
        html:not(.dark) {
            --bg-primary: #F8F9FF;
            --bg-secondary: #EFF4FF;
            --bg-tertiary: #E2E8F7;
            --text-primary: #151C26;
            --text-secondary: #3C4A42;
            --text-tertiary: #6C7A71;
            --border-color: #BBCABF;
            --hover-bg: #E2E8F7;
            --scrollbar-track: #EFF4FF;
            --scrollbar-thumb: #BBCABF;
            --scrollbar-hover: #006C49;
        }

        /* Dark Mode Variables */
        html.dark {
            --bg-primary: #0D141E;
            --bg-secondary: #151C26;
            --bg-tertiary: #232A35;
            --text-primary: #DCE3F1;
            --text-secondary: #BBCABF;
            --text-tertiary: #86948A;
            --border-color: #3C4A42;
            --hover-bg: #232A35;
            --scrollbar-track: #0D141E;
            --scrollbar-thumb: #2E3540;
            --scrollbar-hover: #4EDEA3;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: var(--scrollbar-track);
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: var(--scrollbar-thumb);
            border-radius: 10px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: var(--scrollbar-hover);
        }

        .material-symbols-outlined {
            line-height: 1 !important;
            vertical-align: middle;
        }

        /* ── Mobile Sidebar ── */
        #mobile-sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
            z-index: 30;
            backdrop-filter: blur(2px);
        }

        #mobile-sidebar-overlay.open {
            display: block;
        }

        /* Mobile sidebar slide-in */
        @media (max-width: 1023px) {

            /* The aside starts off-screen */
            aside#main-sidebar {
                position: fixed !important;
                top: 56px;
                left: 0;
                bottom: 0;
                z-index: 40;
                transform: translateX(-100%);
                transition: transform 0.28s cubic-bezier(0.4, 0, 0.2, 1);
                width: 72vw;
                max-width: 280px;
                height: calc(100vh - 56px) !important;
            }

            aside#main-sidebar.sidebar-open {
                transform: translateX(0);
            }

            /* Top bar space */
            #main-layout-wrapper {
                padding-top: 56px;
            }
        }

        /* ── Mobile Top Bar ── */
        #mobile-topbar {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 56px;
            z-index: 50;
            align-items: center;
            justify-content: space-between;
            padding: 0 16px;
            background: #151C26;
            border-bottom: 1px solid #3C4A42;
            box-shadow: 0 1px 8px rgba(0, 0, 0, 0.35);
        }

        html:not(.dark) #mobile-topbar {
            background: #EFF4FF;
            border-bottom-color: #BBCABF;
        }

        @media (max-width: 1023px) {
            #mobile-topbar {
                display: flex;
            }
        }

        /* Touch-friendly inputs on mobile */
        @media (max-width: 767px) {

            input,
            select,
            textarea {
                font-size: 16px !important;
            }

            .fixed.inset-0.z-50>.flex {
                align-items: flex-start !important;
                padding-top: 16px;
                padding-bottom: 16px;
            }
        }

        /* Focus mode: hide filter bar, table/grid, pagination, and bulk-edit bar while an Add/Edit/Import inline panel is open */
        body.hsnm-panel-open [data-hsnm-refresh="table"],
        body.hsnm-panel-open [data-hsnm-pagination],
        body.hsnm-panel-open .hsnm-filter-bar-box,
        body.hsnm-panel-open #bulk-edit-bar {
            display: none !important;
        }
    </style>

    <!-- Theme Initialization Script (runs before page render) -->
    <script>
            // Theme already applied by the early blocking script above.
            // Remove no-transition after two rAF cycles so future theme-toggle
            // animations remain smooth but initial page load shows no flash.
            (function () {
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        document.documentElement.classList.remove('no-transition');
                    });
                });
            })();

        // Theme toggle function
        function toggleTheme() {
            const html = document.documentElement;
            const isDark = html.classList.contains('dark');

            if (isDark) {
                html.classList.remove('dark');
                localStorage.setItem('theme', 'light');
            } else {
                html.classList.add('dark');
                localStorage.setItem('theme', 'dark');
            }
        }

        // Global Modal & Inline Panel Dirty Form Handling
        window.isFormDirty = false;

        document.addEventListener('input', (e) => {
            const form = e.target.closest('form');
            if (form && (form.closest('.fixed.inset-0.z-50') || form.closest('.hsnm-inline-panel'))) {
                window.isFormDirty = true;
            }
        });

        document.addEventListener('change', (e) => {
            const form = e.target.closest('form');
            if (form && (form.closest('.fixed.inset-0.z-50') || form.closest('.hsnm-inline-panel'))) {
                window.isFormDirty = true;
            }
        });

        function resetDirtyState() {
            window.isFormDirty = false;
        }
        window.resetDirtyState = resetDirtyState;

        /**
         * Sync visibility of workspace filter bar & table when any focus inline panel is open
         */
        function syncInlineWorkspaceVisibility() {
            const root = document.querySelector('[data-hsnm-workspace]') || document.body;
            const openFocusPanel = document.querySelector('.hsnm-inline-panel:not(.hidden):not([data-keep-table="true"])');
            document.body.classList.toggle('hsnm-panel-open', !!openFocusPanel);
            if (openFocusPanel) {
                root.querySelectorAll('form[method="GET"], form[method="get"]').forEach(function (gf) {
                    const box = gf.parentElement;
                    if (box && box !== root && !box.hasAttribute('data-hsnm-workspace') && box.className.indexOf('max-w-[1680px]') === -1) {
                        box.classList.add('hsnm-filter-bar-box');
                    } else {
                        gf.classList.add('hsnm-filter-bar-box');
                    }
                });
            }
        }
        window.syncInlineWorkspaceVisibility = syncInlineWorkspaceVisibility;

        /**
         * Inline Collapsible AJAX Panel Toggle
         * Closes sibling panels in the same group when opening, tracks aria-expanded.
         */
        window.toggleInlinePanel = function (id, force = false, options = {}) {
            const panel = document.getElementById(id);
            if (!panel) return false;

            const isHidden = panel.classList.contains('hidden');
            const shouldOpen = typeof options.open === 'boolean' ? options.open : isHidden;

            if (shouldOpen && isHidden) {
                if (!options.keepOthers) {
                    const group = panel.getAttribute('data-panel-group');
                    const selector = group
                        ? '.hsnm-inline-panel[data-panel-group="' + group + '"]:not(.hidden)'
                        : '.hsnm-inline-panel:not(.hidden)';
                    document.querySelectorAll(selector).forEach(function (other) {
                        if (other.id !== id) {
                            other.classList.add('hidden');
                            document.querySelectorAll('[aria-controls="' + other.id + '"]').forEach(function (btn) {
                                btn.setAttribute('aria-expanded', 'false');
                            });
                        }
                    });
                }
                resetDirtyState();
                panel.classList.remove('hidden');
                document.querySelectorAll('[aria-controls="' + id + '"]').forEach(function (btn) {
                    btn.setAttribute('aria-expanded', 'true');
                });
                syncInlineWorkspaceVisibility();
                if (!options.noScroll) {
                    requestAnimationFrame(function () {
                        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    });
                }
                return true;
            } else if (!shouldOpen && !isHidden) {
                if (force || !window.isFormDirty || confirm("You have unsaved changes. Are you sure you want to discard them?")) {
                    panel.classList.add('hidden');
                    document.querySelectorAll('[aria-controls="' + id + '"]').forEach(function (btn) {
                        btn.setAttribute('aria-expanded', 'false');
                    });
                    resetDirtyState();
                    syncInlineWorkspaceVisibility();
                    return true;
                }
                return false;
            }
            syncInlineWorkspaceVisibility();
            return true;
        };

        /**
         * System-wide Safe Modal / Inline Panel Toggle
         * Automatically handles both .hsnm-inline-panel and legacy .fixed.inset-0 modals
         */
        window.toggleModal = function (id, force = false) {
            const el = document.getElementById(id);
            if (!el) return;

            if (el.classList.contains('hsnm-inline-panel')) {
                return window.toggleInlinePanel(id, force);
            }

            const isHidden = el.classList.contains('hidden');
            if (isHidden) {
                resetDirtyState();
                el.classList.remove('hidden');
            } else {
                if (force || !window.isFormDirty || confirm("You have unsaved changes. Are you sure you want to discard them?")) {
                    el.classList.add('hidden');
                    resetDirtyState();
                }
            }
        };

        // Escape key handler for both modals and open inline panels
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                const activeModals = document.querySelectorAll('.fixed.inset-0.z-50:not(.hidden)');
                if (activeModals.length > 0) {
                    const targetModal = activeModals[activeModals.length - 1];
                    window.toggleModal(targetModal.id);
                    return;
                }
                const activePanels = document.querySelectorAll('.hsnm-inline-panel:not(.hidden)');
                if (activePanels.length > 0) {
                    const targetPanel = activePanels[activePanels.length - 1];
                    window.toggleInlinePanel(targetPanel.id);
                }
            }
        });

        // Auto-Fit Tables on Orientation/Resize
        (function () {
            function fitTables() {
                const tables = document.querySelectorAll('.overflow-x-auto table, table.w-full');

                tables.forEach(table => {
                    const container = table.closest('.overflow-x-auto') || table.parentElement;
                    if (!container) return;

                    table.querySelectorAll('th, td').forEach(c => {
                        c.style.fontSize = '';
                        c.style.padding = '';
                    });

                    if (table.scrollWidth > container.clientWidth) {
                        const ratio = container.clientWidth / table.scrollWidth;
                        let newSize = Math.max(9, Math.floor(11 * ratio));

                        if (ratio < 1) {
                            table.querySelectorAll('th, td').forEach(cell => {
                                cell.style.fontSize = newSize + 'px';
                                cell.style.lineHeight = '1.2';
                                cell.style.padding = ratio < 0.8 ? '2px 2px' : '3px 4px';
                            });
                        }
                    }
                });
            }

            window.fitHsnmTables = fitTables;
            window.addEventListener('resize', () => requestAnimationFrame(fitTables));
            window.addEventListener('orientationchange', () => setTimeout(fitTables, 100));
            document.addEventListener('DOMContentLoaded', fitTables);
            window.addEventListener('load', fitTables);
        })();

        // ── Mobile Sidebar Toggle ──
        let _sidebarOpen = false;

        function openSidebar() {
            const sidebar  = document.getElementById('main-sidebar');
            const overlay  = document.getElementById('mobile-sidebar-overlay');
            const icon     = document.getElementById('hamburger-icon');
            if (!sidebar) return;
            sidebar.classList.add('sidebar-open');
            if (overlay) overlay.classList.add('open');
            if (icon) icon.textContent = 'close';
            _sidebarOpen = true;
            document.body.style.overflow = 'hidden';
        }

        function closeSidebar() {
            const sidebar  = document.getElementById('main-sidebar');
            const overlay  = document.getElementById('mobile-sidebar-overlay');
            const icon     = document.getElementById('hamburger-icon');
            if (!sidebar) return;
            sidebar.classList.remove('sidebar-open');
            if (overlay) overlay.classList.remove('open');
            if (icon) icon.textContent = 'menu';
            _sidebarOpen = false;
            document.body.style.overflow = '';
        }

        function toggleSidebar() {
            _sidebarOpen ? closeSidebar() : openSidebar();
        }

        document.addEventListener('DOMContentLoaded', function () {
            const sidebar = document.getElementById('main-sidebar');
            if (!sidebar) return;
            sidebar.querySelectorAll('nav a').forEach(function (link) {
                link.addEventListener('click', function () {
                    if (window.innerWidth < 1024) closeSidebar();
                });
            });

            let touchStartX = 0;
            sidebar.addEventListener('touchstart', function (e) {
                touchStartX = e.touches[0].clientX;
            }, { passive: true });
            sidebar.addEventListener('touchend', function (e) {
                const dx = e.changedTouches[0].clientX - touchStartX;
                if (dx < -60) closeSidebar();
            }, { passive: true });
        });
    </script>
</head>

<body class="bg-light-background dark:bg-dark-background text-light-on-background dark:text-dark-on-background font-body antialiased custom-scrollbar">

    <!-- Mobile Top Bar -->
    <div id="mobile-topbar">
        <button onclick="toggleSidebar()" id="hamburger-btn"
            class="size-10 flex items-center justify-center rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high transition-colors"
            aria-label="Open navigation">
            <span class="material-symbols-outlined text-[24px]" id="hamburger-icon">menu</span>
        </button>
        <div class="flex items-center gap-2">
            <div class="w-8 h-8 rounded bg-light-surface-container-high dark:bg-dark-surface-container-high border border-light-outline-variant dark:border-dark-outline-variant flex items-center justify-center text-light-primary dark:text-dark-primary">
                <span class="material-symbols-outlined text-[18px]">hub</span>
            </div>
            <span class="text-light-on-surface dark:text-dark-on-surface text-title-sm font-headline"><?= defined('APP_NAME') ? APP_NAME : 'HSNM' ?></span>
        </div>
        <div class="flex items-center gap-1">
            <button onclick="toggleTheme()"
                class="size-10 flex items-center justify-center rounded text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high dark:hover:bg-dark-surface-container-high transition-colors"
                aria-label="Toggle theme">
                <span class="material-symbols-outlined text-[20px] dark:block hidden text-light-primary dark:text-dark-primary">light_mode</span>
                <span class="material-symbols-outlined text-[20px] dark:hidden block text-light-primary dark:text-dark-primary">dark_mode</span>
            </button>
        </div>
    </div>

    <!-- Sidebar Overlay (mobile) -->
    <div id="mobile-sidebar-overlay" onclick="closeSidebar()"></div>

    <div id="main-layout-wrapper" class="flex h-screen overflow-hidden">